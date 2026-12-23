<?php
require 'db.php';
require 'functions.php';
require 'ai_config.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];

// ------------------------------------------------------------------
// POST: sınavı puanla, sonucu oturuma yaz ve GET görünümüne yönlendir.
// Sayfa yenilendiğinde yeniden puanlama ya da yapay zeka çağrısı olmaz.
// ------------------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $chapter_id = (int) ($_POST['chapter_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT c.id, c.language_id, c.title, l.name AS lang_name
                           FROM chapters c JOIN languages l ON l.id = c.language_id WHERE c.id = ?");
    $stmt->execute([$chapter_id]);
    $chapter = $stmt->fetch();
    if (!$chapter) {
        header("Location: index.php");
        exit;
    }
    $back_url = 'index.php?lang_id=' . (int) $chapter['language_id'];

    // Yalnızca quiz.php'nin bu oturumda sunduğu soru kümesi puanlanır.
    $pending = $_SESSION['quiz_pending'][$chapter_id] ?? null;
    unset($_SESSION['quiz_pending'][$chapter_id]);

    if (!is_array($pending) || empty($pending['ids'])) {
        // Aynı form ikinci kez gönderildiyse mevcut sonucu göster
        if ((int) ($_SESSION['quiz_result']['chapter_id'] ?? 0) === $chapter_id) {
            header("Location: result.php");
            exit;
        }
        flash_set('error', 'Geçerli bir test oturumu bulunamadı. Testi yeniden başlat.');
        header("Location: $back_url");
        exit;
    }
    if (!canOpenChapter($pdo, $user_id, $chapter_id)) {
        flash_set('error', 'Bu konu kilitli. Önce önceki konuların testini geç.');
        header("Location: $back_url");
        exit;
    }

    $ids = array_map('intval', $pending['ids']);
    $mode = ($pending['mode'] ?? 'full') === 'retry' ? 'retry' : 'full';
    $last = $_SESSION['quiz_last'][$chapter_id] ?? null;
    if ($mode === 'retry' && (!is_array($last) || empty($last['total']))) {
        flash_set('error', 'Tekrar çözülecek bir deneme bulunamadı. Testi yeniden başlat.');
        header("Location: $back_url");
        exit;
    }

    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, question_text, code_snippet, image_url, option_a, option_b, option_c, option_d, option_e, correct_option, explanation FROM questions
                           WHERE chapter_id = ? AND id IN ($placeholders) ORDER BY id");
    $stmt->execute(array_merge([$chapter_id], $ids));
    $questions = $stmt->fetchAll();
    if (!$questions) {
        flash_set('error', 'Bu testin soruları artık mevcut değil.');
        header("Location: $back_url");
        exit;
    }

    $answers = is_array($_POST['cevap'] ?? null) ? $_POST['cevap'] : [];
    $asked_correct = 0;
    $wrong_ids = [];
    $mistakes = [];
    $review = [];
    $blank_count = 0;
    foreach ($questions as $q) {
        $answer = normalizeAnswer($q, $answers[$q['id']] ?? null);
        $given = $answer ?? 'boş';
        if ($answer === null) {
            $blank_count++;
        }
        $item = buildReviewItem($q, $answer);
        $is_correct = $item['ok'];
        $review[] = $item;
        // Yanlış cevap yanlış havuzuna girer, doğru cevap havuzdan çıkarır; boş dokunmaz
        recordWrongAnswer($pdo, $user_id, (int) $q['id'], $answer, $is_correct);
        if ($is_correct) {
            $asked_correct++;
        } else {
            $wrong_ids[] = (int) $q['id'];
            $right = strtolower($q['correct_option']);
            $mistakes[] = "- Soru: " . $q['question_text']
                . " | Adayın cevabı: " . ($given === 'boş' ? 'boş bıraktı' : strtoupper($given) . ') ' . $q['option_' . $given])
                . " | Doğru cevap: " . strtoupper($right) . ') ' . ($q['option_' . $right] ?? '');
        }
    }

    // Telafi denemesinin puanı dürüstçe birleştirilir:
    // (ilk denemede doğru yapılanlar + telafide düzeltilenler) / bölümün toplam sorusu
    if ($mode === 'retry') {
        $total = (int) $last['total'];
        $correct = min($total, (int) $last['right'] + $asked_correct);
    } else {
        $total = count($questions);
        $correct = $asked_correct;
    }
    $score = (int) round($correct / $total * 100);

    $stmt = $pdo->prepare("SELECT score FROM user_progress WHERE user_id = ? AND chapter_id = ?");
    $stmt->execute([$user_id, $chapter_id]);
    $was_passed = (int) $stmt->fetchColumn() >= PASS_SCORE;

    $badge_stmt = $pdo->prepare("SELECT badge_id FROM user_badges WHERE user_id = ?");
    $badge_stmt->execute([$user_id]);
    $badges_before = $badge_stmt->fetchAll(PDO::FETCH_COLUMN);

    $xp_gained = recordChapterScore($pdo, $user_id, $chapter_id, $score);

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM quiz_attempts WHERE user_id = ? AND chapter_id = ?");
    $stmt->execute([$user_id, $chapter_id]);
    $attempt_number = (int) $stmt->fetchColumn() + 1;
    $pdo->prepare("INSERT INTO quiz_attempts (user_id, chapter_id, score, correct_count, total_questions, attempt_number, is_first_attempt) VALUES (?, ?, ?, ?, ?, ?, ?)")
        ->execute([$user_id, $chapter_id, $score, $correct, $total, $attempt_number, $attempt_number === 1 ? 1 : 0]);

    // Rozetler geçilen bölümlere bakar; tam puan rozeti telafi denemesiyle kazanılamaz.
    checkLanguageBadges($pdo, $user_id, $chapter_id);
    if ($mode === 'full') {
        checkPerfectScore($pdo, $user_id, $score);
    }
    checkAndAwardBadges($pdo, $user_id);

    $_SESSION['quiz_last'][$chapter_id] = ['wrong' => $wrong_ids, 'right' => $correct, 'total' => $total];

    // Bu denemeyle kazanılan rozetler
    $badge_stmt->execute([$user_id]);
    $new_badge_ids = array_values(array_diff($badge_stmt->fetchAll(PDO::FETCH_COLUMN), $badges_before));
    $new_badges = [];
    if ($new_badge_ids) {
        $in = implode(',', array_fill(0, count($new_badge_ids), '?'));
        $stmt = $pdo->prepare("SELECT name, icon, xp_reward FROM badges WHERE id IN ($in) ORDER BY id");
        $stmt->execute($new_badge_ids);
        $new_badges = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Yapay zeka analizi deneme başına bir kez istenir.
    $ai_message = '';
    $ai_failed = false;
    if ($mistakes) {
        $wrong_count = count($mistakes) - $blank_count;
        $prompt = "Sen KPSS (Lisans, Genel Yetenek ve Genel Kültür) sınavına hazırlanan adaylara yol gösteren bir öğretmensin.\n"
            . "Aday \"" . $chapter['lang_name'] . "\" dersinin \"" . $chapter['title'] . "\" konusunun testini çözdü.\n"
            . "Bu denemede " . count($questions) . " sorudan " . $asked_correct . " doğru, " . $wrong_count . " yanlış, " . $blank_count . " boş yaptı.\n"
            . "Yanlış yaptığı ya da boş bıraktığı sorular:\n" . implode("\n", $mistakes) . "\n\n"
            . "Görevin: Her soru için doğru cevabın neden doğru olduğunu bir iki cümleyle açıkla. Ardından adayın bu konuda hangi alt başlıkları "
            . "tekrar etmesi gerektiğini ve nasıl çalışması gerektiğini en çok üç maddelik somut bir öneri listesiyle yaz. "
            . "Kısa ve sade yaz, Türkçe yaz, ikinci tekil kişiyle hitap et, övgü ve giriş cümlesi kullanma. Markdown biçiminde yaz.";
        $ai_message = (string) askGemini($prompt);
        // askGemini hata durumunda da metin döndürür; ham hata öğrenciye gösterilmez
        if ($ai_message === '' || preg_match('/^(API Hatası|Bağlantı Hatası|AI yanıt veremedi|Yapay zeka analizi şu an kullanılamıyor)/u', $ai_message)) {
            error_log('Yapay zeka değerlendirmesi alınamadı: ' . $ai_message);
            $ai_message = '';
            $ai_failed = true;
        }
    }

    $_SESSION['quiz_result'] = [
        'chapter_id' => $chapter_id,
        'language_id' => (int) $chapter['language_id'],
        'score' => $score,
        'correct' => $correct,
        'wrong' => $total - $correct,
        'can_retry' => !empty($wrong_ids),
        'mode' => $mode,
        'xp_gained' => $xp_gained,
        'first_pass' => !$was_passed && $score >= PASS_SCORE,
        'new_badges' => $new_badges,
        'review' => $review,
        'ai_message' => $ai_message,
        'ai_failed' => $ai_failed,
    ];

    header("Location: result.php");
    exit;
}

// ------------------------------------------------------------------
// GET: son sınavın sonucunu göster
// ------------------------------------------------------------------
$result = $_SESSION['quiz_result'] ?? null;
if (!is_array($result)) {
    header("Location: index.php");
    exit;
}

$chapter_id = (int) $result['chapter_id'];
$score = (int) $result['score'];
$passed = $score >= PASS_SCORE;
$back_url = 'index.php?lang_id=' . (int) $result['language_id'];
$review = is_array($result['review'] ?? null) ? $result['review'] : [];
$new_badges = is_array($result['new_badges'] ?? null) ? $result['new_badges'] : [];
$wrong_count = (int) $result['wrong'];
$pool_count = getWrongAnswerCount($pdo, $user_id);
$tools = questionToolState($pdo, $user_id);

// Bu dersin sırası ve ardından gelen ders
$stmt = $pdo->prepare("SELECT id, title FROM chapters WHERE language_id = ? ORDER BY list_order ASC, id ASC");
$stmt->execute([(int) $result['language_id']]);
$chapter_title = '';
$next = null;      // ['id', 'title', 'no']
$found = false;
foreach ($stmt->fetchAll() as $i => $row) {
    if ($found) {
        $next = ['id' => (int) $row['id'], 'title' => $row['title'], 'no' => $i + 1];
        break;
    }
    if ((int) $row['id'] === $chapter_id) {
        $chapter_title = $row['title'];
        $found = true;
    }
}
$next_open = $next !== null && canOpenChapter($pdo, $user_id, $next['id']);

if (!$passed) {
    $sentence = 'Geçmek için ' . PASS_SCORE . ' gerekiyor. Yanlışlarını tekrar çözersen düzelttiklerin puanına eklenir.';
} elseif (!empty($result['first_pass']) && $next_open) {
    $sentence = 'Konuyu geçtin. ' . $next['no'] . '. konu açıldı.';
} elseif ($next === null) {
    $sentence = 'Konuyu geçtin. Bu, dersin son konusuydu.';
} else {
    $sentence = 'Konuyu geçtin.';
}

$page_title = 'Test sonucu';
$extra_css = ['css/pages/odak.css', 'css/pages/sinav.css', 'css/pages/ders.css', 'css/pages/soru-arac.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body class="odak odak--dar">
<header class="odak-bar">
    <div class="odak-bar__ic">
        <a class="geri" href="<?= e($back_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Konulara dön</a>
        <span class="odak-bar__baslik"><?= e($chapter_title) ?></span>
    </div>
</header>
<main class="icerik icerik--dar"><div class="icerik__sinir">
    <section class="sonuc <?= $passed ? 'sonuc--gecti' : 'sonuc--kaldi' ?>">
        <h1>Test sonucu<?= $result['mode'] === 'retry' ? ' (tekrar çözümle birlikte)' : '' ?></h1>
        <div class="puan" aria-label="Puan: 100 üzerinden <?= $score ?>"><?= $score ?><small> / 100</small></div>
        <p class="sonuc__durum"><i class="fa-solid <?= $passed ? 'fa-circle-check' : 'fa-circle-xmark' ?>" aria-hidden="true"></i><?= $passed ? 'Geçildi' : 'Geçilemedi' ?> · <?= (int) $result['correct'] ?> doğru, <?= $wrong_count ?> yanlış</p>
        <p><?= e($sentence) ?></p>
        <?php if ((int) $result['xp_gained'] > 0): ?>
            <span class="etiketcik etiketcik--pirinc"><i class="fa-solid fa-star" aria-hidden="true"></i>+<?= (int) $result['xp_gained'] ?> XP kazandın</span>
        <?php endif; ?>

        <div class="sonuc__eylem">
            <?php if ($passed && $next_open): ?>
                <a class="dugme dugme--ana dugme--buyuk" href="lesson.php?chapter_id=<?= $next['id'] ?>">Sonraki konuya geç<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            <?php endif; ?>
            <?php if ($result['can_retry']): ?>
                <a class="dugme<?= $passed ? '' : ' dugme--ana dugme--buyuk' ?>" href="quiz.php?chapter_id=<?= $chapter_id ?>&amp;retry=1"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>Yanlışlarını tekrar çöz</a>
            <?php endif; ?>
            <?php if (!$passed): ?>
                <a class="dugme" href="lesson.php?chapter_id=<?= $chapter_id ?>">Konuyu yeniden oku</a>
            <?php endif; ?>
            <a class="dugme<?= $passed && !$next_open ? ' dugme--ana' : '' ?>" href="<?= e($back_url) ?>">Konulara dön</a>
        </div>
    </section>

    <?php if ($new_badges): ?>
        <section class="bolum">
            <h2>Yeni rozet<?= count($new_badges) > 1 ? 'ler' : '' ?></h2>
            <div class="pano pano--siki yeni-rozetler">
                <?php foreach ($new_badges as $badge): ?>
                    <div class="rozet">
                        <span class="yildiz" aria-hidden="true"><i class="<?= e(getBadgeIconClass($badge['icon'])) ?>"></i></span>
                        <strong><?= e($badge['name']) ?></strong>
                        <?php if ((int) $badge['xp_reward'] > 0): ?><span>+<?= (int) $badge['xp_reward'] ?> XP</span><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($review): ?>
        <section class="bolum">
            <div class="bolum__bas"><h2>Sorular ve çözümler</h2><?php if ($result['mode'] === 'retry'): ?><span class="soluk kucuk">Yalnızca bu denemede yeniden çözdüklerin</span><?php endif; ?></div>
            <ol class="dokum">
                <?php foreach ($review as $i => $item): ?>
                    <?= renderReviewItem($item + ['correct' => '', 'explanation' => ''], $i + 1, $tools) ?>
                <?php endforeach; ?>
            </ol>
            <?php if ($pool_count > 0): ?>
                <p class="dokum__son">Yanlış havuzunda <?= $pool_count ?> soru var. <a href="yanlislarim.php">Yanlışlarım sayfasında çöz</a></p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($result['ai_message'] !== '' || !empty($result['ai_failed'])): ?>
        <section class="bolum">
            <h2>Yanlışların üzerine</h2>
            <div class="pano">
                <?php if ($result['ai_message'] !== ''): ?>
                    <p class="soluk kucuk">Bu açıklamayı yapay zekâ yazdı; hata içerebilir.</p>
                    <?php // Ham metin kaçırılarak yazılır; betik çalışmazsa da düz metin olarak okunur. ?>
                    <div class="yazi" id="ai-cikti"><div class="duz-metin" id="ai-ham"><?= e($result['ai_message']) ?></div></div>
                <?php else: ?>
                    <p>Yapay zekâ değerlendirmesi şu an alınamadı. Yanlış yaptığın soruları yukarıdaki listeden görebilirsin.</p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>
</div></main>

<?php if ($result['ai_message'] !== ''): ?>
<script src="https://cdn.jsdelivr.net/npm/marked@12.0.2/marked.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3.1.6/dist/purify.min.js"></script>
<script>
    // Yapay zekâ çıktısı güvenilmez içeriktir: Markdown'dan üretilen HTML temizlenmeden basılmaz.
    (function () {
        var ham = document.getElementById('ai-ham');
        if (!ham || typeof marked === 'undefined' || typeof DOMPurify === 'undefined') return;
        document.getElementById('ai-cikti').innerHTML = DOMPurify.sanitize(marked.parse(ham.textContent));
    })();
</script>
<?php endif; ?>
<?= $review ? renderQuestionToolsDialog() : '' ?>
</body>
</html>
