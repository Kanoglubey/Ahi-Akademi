<?php
require 'db.php';
require 'functions.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];
$chapter_id = (int) ($_GET['chapter_id'] ?? 0);

$stmt = $pdo->prepare("SELECT c.*, l.name AS lang_name, l.color_primary
                       FROM chapters c JOIN languages l ON l.id = c.language_id WHERE c.id = ?");
$stmt->execute([$chapter_id]);
$chapter = $stmt->fetch();
if (!$chapter) {
    header("Location: index.php");
    exit;
}
$back_url = 'index.php?lang_id=' . (int) $chapter['language_id'];

// Konunun sıradaki yeri, dersin ilerlemesi ve bir sonraki konu
$status = getChapterAccessMap($pdo, $user_id, (int) $chapter['language_id']);
$stmt = $pdo->prepare("SELECT id, title FROM chapters WHERE language_id = ? ORDER BY list_order ASC, id ASC");
$stmt->execute([(int) $chapter['language_id']]);
$siblings = $stmt->fetchAll();
$total_chapters = count($siblings);
$position = 1;
$next = null;
foreach ($siblings as $i => $row) {
    if ((int) $row['id'] === $chapter_id) {
        $position = $i + 1;
        $next = $siblings[$i + 1] ?? null;
    }
}
// Konu anlatımı herkese açık; yalnızca test sırayla açılır. Testi kilitleyen ilk konu:
$blocker = null;
foreach ($siblings as $i => $row) {
    $st = $status[(int) $row['id']] ?? null;
    if ($blocker === null && $st && $st['has_questions'] && !$st['passed']) {
        $blocker = ['id' => (int) $row['id'], 'title' => $row['title'], 'no' => $i + 1];
    }
}
$test_locked = !empty($status[$chapter_id]['locked']);
$passed_count = count(array_filter($status, fn($st) => $st['passed']));
$course_percent = $total_chapters > 0 ? (int) floor($passed_count / $total_chapters * 100) : 0;

$current = $status[$chapter_id] ?? ['score' => 0, 'passed' => false, 'has_questions' => false];
$current_score = (int) $current['score'];

// Konu açıldığında "başladı" kaydı at
$pdo->prepare("INSERT IGNORE INTO chapter_starts (user_id, chapter_id) VALUES (?, ?)")
    ->execute([$user_id, $chapter_id]);

// Konu anlatımı öğretmen/yönetici tarafından yazılan HTML'dir; bilerek ham basılır.
$content = sanitizeContentHtml(str_replace(['[container]', '[/container]'], ['<div class="content-container">', '</div>'], (string) $chapter['content']));
$has_content = trim(strip_tags($content, '<img><table><iframe><video>')) !== '';

// Tahmini okuma süresi (200 kelime/dakika). str_word_count Türkçe harflerde kelimeyi böldüğü için boşluğa göre sayılır.
$word_count = count(preg_split('/\s+/u', trim(strip_tags($content)), -1, PREG_SPLIT_NO_EMPTY));
$reading_time = max(1, (int) ceil($word_count / 200));

$page_title = $chapter['title'];
$extra_css = ['css/pages/odak.css', 'css/pages/ders.css', 'css/pages/okuma.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body class="odak">
<header class="odak-bar">
    <div class="odak-bar__ic">
        <a class="geri" href="<?= e($back_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><?= e($chapter['lang_name']) ?> konuları</a>
        <span class="odak-bar__konum">Konu <?= $position ?> / <?= $total_chapters ?></span>
        <div class="ilerleme ilerleme--ince" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $course_percent ?>" aria-label="<?= e($chapter['lang_name']) ?>: <?= $passed_count ?> / <?= $total_chapters ?> konu geçildi"><span style="width:<?= $course_percent ?>%"></span></div>
    </div>
</header>
<main class="icerik"><div class="icerik__sinir">
    <div class="izgara izgara--yan okuma">
        <header class="okuma__bas">
            <h1><?= e($chapter['title']) ?></h1>
            <p class="soluk"><?php if ($has_content): ?>Yaklaşık <?= $reading_time ?> dakikalık okuma<?php else: ?>Anlatım hazırlanıyor<?php endif; ?><?php if ($current['passed']): ?> · geçildi, en iyi puanın <?= $current_score ?><?php endif; ?></p>
        </header>

        <aside class="okuma__yan yapisik">
            <details class="notlar" id="notlar">
                <summary><span><i class="fa-regular fa-note-sticky" aria-hidden="true"></i>Notlarım</span><span class="soluk kucuk" id="notDurum" role="status"></span></summary>
                <div class="notlar__govde">
                    <label class="gorunmez" for="dersNotu">Bu konuyla ilgili notların</label>
                    <textarea class="metin" id="dersNotu" rows="10" placeholder="Bu konudan aklında kalsın istediklerini yaz."></textarea>
                    <p class="alan__ipucu">Notlar yalnızca bu tarayıcıda saklanır.</p>
                </div>
            </details>
        </aside>

        <?php if ($has_content): ?>
            <article class="yazi okuma__metin" id="dersMetni">
                <?= $content ?>
            </article>
        <?php else: ?>
            <div class="bos okuma__metin">
                <h2>Bu konunun anlatımı henüz yazılmadı</h2>
                <p><?= $current['has_questions'] ? 'Anlatım eklendiğinde burada görünür. Konunun testi hazır; istersen şimdi çözebilirsin.' : 'Anlatım ve test eklendiğinde burada görünür.' ?></p>
            </div>
        <?php endif; ?>

        <footer class="okuma__son">
            <?php if ($current['has_questions']): ?>
                <?php if ($current['passed']): ?>
                    <p>Bu konunun testini <?= $current_score ?> puanla geçtin.</p>
                    <div class="sira">
                        <?php if ($next): ?>
                            <a class="dugme dugme--ana dugme--buyuk" href="lesson.php?chapter_id=<?= (int) $next['id'] ?>">Sonraki konu: <?= e($next['title']) ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                        <?php endif; ?>
                        <a class="dugme<?= $next ? '' : ' dugme--ana' ?> dugme--buyuk" href="quiz.php?chapter_id=<?= $chapter_id ?>">Testi yeniden çöz</a>
                    </div>
                <?php elseif ($test_locked && $blocker): ?>
                    <p>Bu konunun testi, önceki konuların testini geçince açılır. Sıradaki test: <?= $blocker['no'] ?>. konu, “<?= e($blocker['title']) ?>”.</p>
                    <div class="sira">
                        <a class="dugme dugme--ana dugme--buyuk" href="quiz.php?chapter_id=<?= $blocker['id'] ?>"><?= $blocker['no'] ?>. konunun testini çöz</a>
                        <?php if ($next): ?>
                            <a class="dugme dugme--buyuk" href="lesson.php?chapter_id=<?= (int) $next['id'] ?>">Sonraki konuyu oku</a>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <p><?php if ($current_score > 0): ?>En iyi puanın <?= $current_score ?>. Geçmek için <?= PASS_SCORE ?> gerekiyor.<?php else: ?>Konuyu bitirdiysen teste gir. Geçmek için <?= PASS_SCORE ?> puan gerekiyor; geçince sonraki konunun testi açılır.<?php endif; ?></p>
                    <div class="sira">
                        <a class="dugme dugme--ana dugme--buyuk" href="quiz.php?chapter_id=<?= $chapter_id ?>">Teste başla<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <p>Bu konunun testi henüz hazırlanmadı. Testi olmayan konu sonraki konuları kilitlemez.</p>
                <div class="sira">
                    <?php if ($next): ?>
                        <a class="dugme dugme--ana dugme--buyuk" href="lesson.php?chapter_id=<?= (int) $next['id'] ?>">Sonraki konu: <?= e($next['title']) ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <?php else: ?>
                        <a class="dugme dugme--ana dugme--buyuk" href="<?= e($back_url) ?>">Konulara dön</a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </footer>
    </div>
</div></main>

<script>
(function () {
    // Notlar: tarayıcıda, kullanıcıya özel anahtarla saklanır (ortak bilgisayarda karışmasın)
    var anahtar = 'konu_notu_u<?= $user_id ?>_<?= $chapter_id ?>';
    var alan = document.getElementById('dersNotu');
    var durum = document.getElementById('notDurum');
    var kutu = document.getElementById('notlar');
    var zamanlayici, durumZamanlayici;
    try {
        var kayitli = localStorage.getItem(anahtar);
        if (kayitli) alan.value = kayitli;
    } catch (hata) { }

    alan.addEventListener('input', function () {
        clearTimeout(zamanlayici);
        zamanlayici = setTimeout(function () {
            try {
                localStorage.setItem(anahtar, alan.value);
                durum.textContent = 'Kaydedildi';
            } catch (hata) {
                durum.textContent = 'Kaydedilemedi';
            }
            clearTimeout(durumZamanlayici);
            durumZamanlayici = setTimeout(function () { durum.textContent = ''; }, 2500);
        }, 500);
    });

    // Geniş ekranda notlar hep açık bir yan sütundur; dar ekranda başlığın altında açılır-kapanır
    var genis = window.matchMedia('(min-width: 981px)');
    function yerlestir() { if (genis.matches) kutu.open = true; else if (!alan.value) kutu.open = false; }
    yerlestir();
    genis.addEventListener('change', yerlestir);
    kutu.querySelector('summary').addEventListener('click', function (e) { if (genis.matches) e.preventDefault(); });
})();
</script>
</body>
</html>
