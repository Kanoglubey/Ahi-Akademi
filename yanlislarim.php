<?php
require 'db.php';
require 'functions.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];
$lang_filter = (int) ($_REQUEST['ders'] ?? 0);
$solve_url = 'yanlislarim.php?coz=1' . ($lang_filter ? '&ders=' . $lang_filter : '');

// Havuzdaki bir soruyu (yalnızca bu öğrencinin havuzundaysa) getirir
$find_in_pool = function (int $question_id) use ($pdo, $user_id) {
    $stmt = $pdo->prepare("SELECT q.*, c.title AS chapter_title, l.name AS lang_name, w.wrong_count
                           FROM wrong_answers w
                           JOIN questions q ON q.id = w.question_id
                           JOIN chapters c ON c.id = q.chapter_id
                           JOIN languages l ON l.id = c.language_id
                           WHERE w.user_id = ? AND w.question_id = ?");
    $stmt->execute([$user_id, $question_id]);
    return $stmt->fetch() ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $question_id = (int) ($_POST['soru_id'] ?? 0);
    // Yalnızca bu oturumda en son sunulan ve hâlâ havuzda olan soru cevaplanabilir
    $served = (int) ($_SESSION['yanlis_soru'] ?? 0);
    $q = ($question_id > 0 && $question_id === $served) ? $find_in_pool($question_id) : null;
    if (!$q) {
        flash_set('error', 'Bu soru yanlış havuzunda değil ya da cevabı zaten gönderildi.');
        header("Location: $solve_url");
        exit;
    }
    $given = normalizeAnswer($q, $_POST['cevap'] ?? null);
    if ($given === null) {
        flash_set('error', 'Bir şık seç. Emin değilsen soruyu geçebilirsin.');
        header("Location: $solve_url");
        exit;
    }
    unset($_SESSION['yanlis_soru']);
    $item = buildReviewItem($q, $given);
    recordWrongAnswer($pdo, $user_id, $question_id, $given, $item['ok']);
    $_SESSION['yanlis_sonuc'] = $item + ['lang_name' => $q['lang_name'], 'chapter_title' => $q['chapter_title']];
    header("Location: $solve_url&sonuc=1");
    exit;
}

// Derse göre sayılar
$stmt = $pdo->prepare("SELECT l.id, l.name, l.icon_class, COUNT(*) AS n
                       FROM wrong_answers w
                       JOIN questions q ON q.id = w.question_id
                       JOIN chapters c ON c.id = q.chapter_id
                       JOIN languages l ON l.id = c.language_id
                       WHERE w.user_id = ?
                       GROUP BY l.id, l.name, l.icon_class, l.list_order
                       ORDER BY l.list_order ASC, l.id ASC");
$stmt->execute([$user_id]);
$groups = $stmt->fetchAll();
$pool_total = array_sum(array_column($groups, 'n'));
$filter_name = '';
$filter_count = $pool_total;
foreach ($groups as $g) {
    if ((int) $g['id'] === $lang_filter) {
        $filter_name = $g['name'];
        $filter_count = (int) $g['n'];
    }
}
if ($lang_filter && $filter_name === '') {
    $filter_count = 0;
}

$solving = isset($_GET['coz']);
$feedback = null;
$question = null;
if ($solving && isset($_GET['sonuc']) && is_array($_SESSION['yanlis_sonuc'] ?? null)) {
    // Az önce verilen cevabın sonucu; sayfa yenilenince yeniden puanlanmaz
    $feedback = $_SESSION['yanlis_sonuc'];
} elseif ($solving) {
    unset($_SESSION['yanlis_sonuc']);
    // En uzun süredir bekleyen soru öne gelir; yanlış cevaplanan soru sıranın sonuna düşer.
    // "Geç" denirse o an sunulan soru atlanır.
    // Geçilen sorular bu oturumda sona kalır; hepsi geçildiyse liste sıfırlanıp baştan başlanır.
    $skipped = array_values(array_unique(array_map('intval', (array) ($_SESSION['yanlis_gecilen'] ?? []))));
    if (isset($_GET['gec']) && !empty($_SESSION['yanlis_soru'])) {
        $skipped[] = (int) $_SESSION['yanlis_soru'];
        $skipped = array_slice(array_values(array_unique($skipped)), -1000);
    }
    $pick = function (array $except) use ($pdo, $user_id, $lang_filter) {
        $sql = "SELECT w.question_id FROM wrong_answers w
                JOIN questions q ON q.id = w.question_id JOIN chapters c ON c.id = q.chapter_id
                WHERE w.user_id = ?" . ($lang_filter ? " AND c.language_id = ?" : "")
                . ($except ? " AND w.question_id NOT IN (" . implode(',', $except) . ")" : "") . "
                ORDER BY w.last_wrong_at ASC, w.question_id ASC LIMIT 1";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($lang_filter ? [$user_id, $lang_filter] : [$user_id]);
        return (int) $stmt->fetchColumn();
    };
    $next_id = $pick($skipped);
    if (!$next_id && $skipped) {
        $skipped = [];
        $next_id = $pick([]);
    }
    $_SESSION['yanlis_gecilen'] = $skipped;
    $question = $next_id ? $find_in_pool($next_id) : null;
    if ($question) {
        $_SESSION['yanlis_soru'] = $next_id;
    } else {
        unset($_SESSION['yanlis_soru']);
    }
}

$page_title = 'Yanlışlarım';
$active_nav = 'mistakes';
$extra_css = ['css/pages/sinav.css', 'css/pages/ders.css', 'css/pages/yanlis.css', 'css/pages/soru-arac.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik<?= $solving ? ' icerik--dar' : '' ?>"><div class="icerik__sinir">
        <?php if ($solving): ?>
            <a class="geri" href="yanlislarim.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Yanlışlarım</a>
            <header class="sayfa-bas">
                <div>
                    <h1>Yanlışlarını çöz</h1>
                    <p><?= $filter_name !== '' ? e($filter_name) . ' dersinde ' : 'Havuzda ' ?><?= $filter_count ?> soru kaldı. Doğru cevapladığın soru havuzdan çıkar.</p>
                </div>
            </header>

            <?= flash_render() ?>

            <?php if ($feedback): ?>
                <div class="uyari <?= $feedback['ok'] ? 'uyari--basari' : 'uyari--hata' ?>" role="status">
                    <i class="fa-solid <?= $feedback['ok'] ? 'fa-circle-check' : 'fa-circle-xmark' ?>" aria-hidden="true"></i>
                    <span><?= $feedback['ok'] ? 'Doğru. Bu soru yanlış havuzundan çıkarıldı.' : 'Yanlış. Soru havuzda kaldı; sıranın sonunda yeniden gelecek.' ?></span>
                </div>
                <p class="soluk kucuk yanlis-konu"><?= e($feedback['lang_name']) ?> · <?= e($feedback['chapter_title']) ?></p>
                <ol class="dokum">
                    <?= renderReviewItem($feedback, 1, questionToolState($pdo, $user_id), true) ?>
                </ol>
                <div class="sinav-alt">
                    <a class="dugme" href="yanlislarim.php">Bitir</a>
                    <?php if ($filter_count > 0): ?>
                        <a class="dugme dugme--ana" href="<?= e($solve_url) ?>">Sonraki soru<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </div>
                <?php if ($filter_count === 0): ?>
                    <p class="yanlis-bitti"><?= $filter_name !== '' ? 'Bu dersteki' : 'Havuzdaki' ?> bütün yanlışlarını çözdün.</p>
                <?php endif; ?>
            <?php elseif ($question): ?>
                <form method="post" action="<?= e($solve_url) ?>">
                    <?= csrf_field() ?>
                    <input type="hidden" name="soru_id" value="<?= (int) $question['id'] ?>">
                    <fieldset class="soru">
                        <legend><span class="soru__no"><?= e($question['lang_name']) ?> · <?= e($question['chapter_title']) ?> · <?= (int) $question['wrong_count'] ?> kez yanlış yaptın</span></legend>
                        <?php if (trim((string) $question['code_snippet']) !== ''): ?>
                            <?php // Ek metin / öncül: öğretmenin yazdığı HTML'dir; bilerek ham basılır. ?>
                            <div class="yazi soru__kod"><?= e($question["code_snippet"]) ?></div>
                        <?php endif; ?>
                        <p class="soru__kok"><?= e($question['question_text']) ?></p>
                        <?php if (!empty($question['image_url'])): ?>
                            <img class="soru__gorsel" src="<?= e($question['image_url']) ?>" alt="Soruya ait görsel">
                        <?php endif; ?>
                        <div class="soru__secenekler">
                            <?php foreach (['a', 'b', 'c', 'd', 'e'] as $opt): ?>
                                <?php if ($opt === 'e' && trim((string) $question['option_e']) === '') { continue; } ?>
                                <label class="secenek">
                                    <input type="radio" name="cevap" value="<?= $opt ?>" required>
                                    <span class="secenek__kutu"><span class="secenek__harf" aria-hidden="true"><?= strtoupper($opt) ?></span><span><?= e($question['option_' . $opt]) ?></span></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <div class="sinav-alt">
                        <?php if ($filter_count > 1): ?>
                            <a class="dugme" href="<?= e($solve_url) ?>&amp;gec=1">Bu soruyu geç</a>
                        <?php endif; ?>
                        <button class="dugme dugme--ana" type="submit">Cevabı gönder</button>
                    </div>
                </form>
            <?php else: ?>
                <div class="bos">
                    <h3><?= $filter_name !== '' || $lang_filter ? 'Bu derste yanlışın kalmadı' : 'Yanlışın kalmadı' ?></h3>
                    <p>Konu testlerinde ve denemelerde yanlış yaptığın sorular buraya eklenir.</p>
                    <a class="dugme" href="yanlislarim.php">Yanlışlarım sayfasına dön</a>
                </div>
            <?php endif; ?>
        <?php else: ?>
            <header class="sayfa-bas">
                <div>
                    <h1>Yanlışlarım</h1>
                    <p><?php if ($pool_total > 0): ?>Havuzda <?= $pool_total ?> soru var. Bir soruyu doğru cevapladığında havuzdan çıkar; bu çalışma XP vermez.<?php else: ?>Konu testlerinde ve denemelerde yanlış yaptığın sorular burada toplanır.<?php endif; ?></p>
                </div>
                <?php if ($pool_total > 0): ?>
                    <div class="sayfa-bas__eylem">
                        <a class="dugme dugme--ana" href="yanlislarim.php?coz=1">Hepsini çöz<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                <?php endif; ?>
            </header>

            <?= flash_render() ?>

            <?php if ($pool_total === 0): ?>
                <div class="bos">
                    <h3>Henüz yanlışın yok</h3>
                    <p>Bir konu testi ya da deneme çöz; yanlış cevapladığın sorular çözümleriyle birlikte buraya eklenir.</p>
                    <div class="sira">
                        <a class="dugme dugme--ana" href="landing.php">Derslere git</a>
                        <a class="dugme" href="deneme.php">Deneme çöz</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="pano">
                    <ul class="liste">
                        <?php foreach ($groups as $g): ?>
                            <li class="liste__satir liste__satir--sar">
                                <span class="kurs__simge" aria-hidden="true"><i class="<?= e(safe_icon_class($g['icon_class'])) ?>"></i></span>
                                <div class="liste__govde">
                                    <strong><?= e($g['name']) ?></strong>
                                    <span><?= (int) $g['n'] ?> yanlış soru</span>
                                </div>
                                <a class="dugme" href="yanlislarim.php?coz=1&amp;ders=<?= (int) $g['id'] ?>" aria-label="<?= e($g['name']) ?> yanlışlarını çöz">Çöz</a>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div></main>
</div>
<?= $feedback ? renderQuestionToolsDialog() : '' ?>
</body>
</html>
