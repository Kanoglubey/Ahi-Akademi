<?php
require 'db.php';
require 'functions.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: welcome.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$lang_id = isset($_GET['lang_id']) ? (int) $_GET['lang_id'] : (int) ($_SESSION['current_lang'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM languages WHERE id = ?");
$stmt->execute([$lang_id]);
$current_lang = $stmt->fetch();
if (!$current_lang) {
    // Geçersiz ya da seçilmemiş dil: sıradaki ilk dile, o da yoksa dil seçimine
    $first = $pdo->query("SELECT id FROM languages ORDER BY list_order ASC, id ASC LIMIT 1")->fetchColumn();
    unset($_SESSION['current_lang']);
    header("Location: " . ($first && (int) $first !== $lang_id ? "index.php?lang_id=" . (int) $first : "landing.php"));
    exit;
}
$_SESSION['current_lang'] = $lang_id;

$lang_name = $current_lang['name'];

$stmt = $pdo->prepare("SELECT id, title, xp_reward FROM chapters WHERE language_id = ? ORDER BY list_order ASC, id ASC");
$stmt->execute([$lang_id]);
$chapters = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Kilit ve geçme durumu, ders/sınav sayfalarının kullandığı aynı kuraldan gelir.
$chapter_status = getChapterAccessMap($pdo, $user_id, $lang_id);
$next_id = getNextChapterId($pdo, $user_id, $lang_id, $chapter_status);

$total_chapters = count($chapters);
$passed_count = count(array_filter($chapter_status, fn($st) => $st['passed']));
$percent = $total_chapters > 0 ? (int) floor($passed_count / $total_chapters * 100) : 0;

$next_title = null;
foreach ($chapters as $row) {
    if ((int) $row['id'] === $next_id) {
        $next_title = $row['title'];
    }
}

// "18 konunun 3'ünü geçtin": sayıya gelen belirtme eki
$accusative = function (int $n): string {
    $ones = [1 => "'ini", 2 => "'sini", 3 => "'ünü", 4 => "'ünü", 5 => "'ini", 6 => "'sını", 7 => "'sini", 8 => "'ini", 9 => "'unu"];
    $tens = [10 => "'unu", 20 => "'sini", 30 => "'unu", 40 => "'ını", 50 => "'sini", 60 => "'ını", 70 => "'ini", 80 => "'ini", 90 => "'ını"];
    if ($n % 10 !== 0) {
        return $n . $ones[$n % 10];
    }
    return $n . ($tens[$n % 100] ?? "'ünü");
};

$page_title = $lang_name;
$active_nav = 'learn';
$extra_css = ['css/pages/ogren.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <a class="geri" href="landing.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Dersler</a>
        <header class="sayfa-bas">
            <div>
                <div class="dil-bas">
                    <span class="kurs__simge" aria-hidden="true"><i class="<?= e(safe_icon_class($current_lang['icon_class'])) ?>"></i></span>
                    <h1><?= e($lang_name) ?></h1>
                </div>
                <p><?php if ($total_chapters === 0): ?>Bu derse henüz konu eklenmedi.<?php elseif ($passed_count === 0): ?><?= $total_chapters ?> konu var; henüz hiçbirini geçmedin.<?php elseif ($passed_count >= $total_chapters): ?><?= $total_chapters ?> konunun hepsini geçtin.<?php else: ?><?= $total_chapters ?> konunun <?= $accusative($passed_count) ?> geçtin.<?php endif; ?></p>
            </div>
            <div class="sayfa-bas__eylem">
                <?php if ($next_id !== null): ?>
                    <a class="dugme dugme--ana" href="lesson.php?chapter_id=<?= $next_id ?>">“<?= e($next_title) ?>” konusuna devam et</a>
                <?php endif; ?>
            </div>
        </header>

        <?= flash_render() ?>

        <?php if (!$chapters): ?>
            <div class="bos">
                <h3>Bu derste henüz konu yok</h3>
                <p>Konular eklendiğinde burada görünür. O zamana kadar başka bir derse bakabilirsin.</p>
                <a class="dugme" href="landing.php">Derslere dön</a>
            </div>
        <?php else: ?>
            <section aria-labelledby="duvarBaslik">
                <div class="bolum__bas"><h2 id="duvarBaslik">Konular</h2><span class="soluk kucuk">Bütün konuları okuyabilirsin; testler sırayla açılır.</span></div>
                <div class="duvar-ozet">
                    <span class="kucuk sayi"><?= $passed_count ?> / <?= $total_chapters ?> konu geçildi</span>
                    <div class="ilerleme" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $percent ?>" aria-label="<?= e($lang_name) ?> ilerlemesi"><span style="width:<?= $percent ?>%"></span></div>
                </div>
                <ol class="cini-duvar">
                    <?php
                    $no = 0;
                    $blocker_no = null; // testi geçilmemiş ilk konunun sırası: sonrakileri o kilitler
                    foreach ($chapters as $row):
                        $no++;
                        $id = (int) $row['id'];
                        $st = $chapter_status[$id] ?? ['passed' => false, 'locked' => false, 'score' => 0, 'has_questions' => false];
                        $xp = (int) $row['xp_reward'];
                        ?>
                        <li>
                            <?php if ($st['passed']): ?>
                                <a class="cini cini--sirli" href="lesson.php?chapter_id=<?= $id ?>">
                                    <div class="cini__ust"><span class="yildiz" aria-hidden="true"><?= $no ?></span><i class="fa-solid fa-check" aria-hidden="true"></i></div>
                                    <div class="cini__baslik"><span class="gorunmez"><?= $no ?>. konu: </span><?= e($row['title']) ?></div>
                                    <div class="cini__alt"><span>Geçildi · <?= (int) $st['score'] ?></span><span>+<?= $xp ?> XP</span></div>
                                </a>
                            <?php elseif ($st['locked']): ?>
                                <a class="cini cini--kilitli" href="lesson.php?chapter_id=<?= $id ?>">
                                    <div class="cini__ust"><span class="yildiz" aria-hidden="true"><?= $no ?></span><i class="fa-solid fa-lock" aria-hidden="true"></i></div>
                                    <div class="cini__baslik"><span class="gorunmez"><?= $no ?>. konu: </span><?= e($row['title']) ?></div>
                                    <div class="cini__alt"><span>Test için <?= (int) $blocker_no ?>. konuyu geç</span><span><?= $xp ?> XP</span></div>
                                </a>
                            <?php else: ?>
                                <a class="cini<?= $id === $next_id ? ' cini--sirada' : '' ?>" href="lesson.php?chapter_id=<?= $id ?>">
                                    <div class="cini__ust"><span class="yildiz<?= $id === $next_id ? '' : ' yildiz--bos' ?>" aria-hidden="true"><?= $no ?></span><?php if ($id === $next_id): ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i><?php endif; ?></div>
                                    <div class="cini__baslik"><span class="gorunmez"><?= $no ?>. konu: </span><?= e($row['title']) ?></div>
                                    <div class="cini__alt">
                                        <?php if (!$st['has_questions']): ?>
                                            <span>Testi henüz yok</span><span>Okumaya açık</span>
                                        <?php elseif ($st['score'] > 0): ?>
                                            <span><?= $id === $next_id ? 'Sıradaki konu · ' : '' ?>en iyi puan <?= (int) $st['score'] ?></span><span><?= $xp ?> XP</span>
                                        <?php else: ?>
                                            <span><?= $id === $next_id ? 'Sıradaki konu' : 'Açık' ?></span><span><?= $xp ?> XP</span>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            <?php endif; ?>
                        </li>
                        <?php
                        if ($blocker_no === null && $st['has_questions'] && !$st['passed']) {
                            $blocker_no = $no;
                        }
                    endforeach; ?>
                </ol>
            </section>
        <?php endif; ?>

        <?php if (trim((string) $current_lang['long_description']) !== ''): ?>
            <section class="bolum">
                <h2><?= e($lang_name) ?> dersi hakkında</h2>
                <div class="yazi">
                    <?php // Yönetici tarafından yazılan tanıtım metni (HTML içerebilir, bilerek ham basılır) ?>
                    <?= sanitizeContentHtml($current_lang['long_description']) ?>
                </div>
            </section>
        <?php endif; ?>
    </div></main>
</div>
</body>
</html>
