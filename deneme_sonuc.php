<?php
require 'db.php';
require 'functions.php';
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];

// Yalnızca öğrencinin kendi denemesi; başkasınınki ya da olmayan id deneme sayfasına döner
$stmt = $pdo->prepare("SELECT * FROM mock_exams WHERE id = ? AND user_id = ?");
$stmt->execute([(int) ($_GET['id'] ?? 0), $user_id]);
$exam = $stmt->fetch();
if (!$exam) {
    header("Location: deneme.php");
    exit;
}
if ($exam['finished_at'] === null) {
    header("Location: deneme_coz.php");
    exit;
}

$questions = mockExamQuestions($pdo, $exam);
$answers = mockExamAnswers($exam);
$label = MOCK_EXAM_TYPES[$exam['exam_type']]['label'] ?? 'Deneme';

// Ders bazında döküm ve soru dökümü, saklanan cevaplardan yeniden kurulur (kayıt değişmez)
$by_lang = [];
$review = [];
foreach ($questions as $q) {
    $given = normalizeAnswer($q, $answers[(int) $q['id']] ?? null);
    $item = buildReviewItem($q, $given);
    $review[$q['lang_name']][] = $item;
    $row = $by_lang[$q['lang_name']] ?? ['total' => 0, 'correct' => 0, 'wrong' => 0, 'blank' => 0];
    $row['total']++;
    $row[$given === null ? 'blank' : ($item['ok'] ? 'correct' : 'wrong')]++;
    $by_lang[$q['lang_name']] = $row;
}
$pool_count = getWrongAnswerCount($pdo, $user_id);
$tools = questionToolState($pdo, $user_id);
$used_sec = min((int) $exam['duration_sec'], max(0, strtotime($exam['finished_at']) - strtotime($exam['started_at'])));

$page_title = $label . ' sonucu';
$active_nav = 'exam';
$extra_css = ['css/pages/odak.css', 'css/pages/sinav.css', 'css/pages/ders.css', 'css/pages/deneme.css', 'css/pages/soru-arac.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body class="odak odak--dar">
<header class="odak-bar">
    <div class="odak-bar__ic">
        <a class="geri" href="deneme.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Denemeler</a>
        <span class="odak-bar__baslik"><?= e($label) ?></span>
    </div>
</header>
<main class="icerik icerik--dar"><div class="icerik__sinir">
    <?= flash_render() ?>

    <section class="sonuc">
        <h1><?= e($label) ?> sonucu</h1>
        <div class="puan" aria-label="Net: <?= e(formatNet($exam['net'])) ?>"><?= e(formatNet($exam['net'])) ?><small> net</small></div>
        <p><?= (int) $exam['correct_count'] ?> doğru, <?= (int) $exam['wrong_count'] ?> yanlış, <?= (int) $exam['blank_count'] ?> boş. Net = doğru − yanlış / 4. Kullandığın süre: <?= e(formatDuration($used_sec)) ?> (verilen <?= e(formatDuration($exam['duration_sec'])) ?>).</p>
        <div class="sonuc__eylem">
            <?php if ($pool_count > 0): ?>
                <a class="dugme dugme--ana dugme--buyuk" href="yanlislarim.php"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>Yanlışlarını çöz (<?= $pool_count ?> soru)</a>
            <?php endif; ?>
            <a class="dugme" href="deneme.php">Denemelere dön</a>
        </div>
    </section>

    <section class="bolum">
        <h2>Ders bazında</h2>
        <div class="tablo-sar"><table class="tablo">
            <thead><tr><th>Ders</th><th class="sag">Soru</th><th class="sag">Doğru</th><th class="sag">Yanlış</th><th class="sag">Boş</th><th class="sag">Net</th></tr></thead>
            <tbody>
                <?php foreach ($by_lang as $name => $row): ?>
                    <tr>
                        <td><?= e($name) ?></td>
                        <td class="sag sayi"><?= $row['total'] ?></td>
                        <td class="sag sayi"><?= $row['correct'] ?></td>
                        <td class="sag sayi"><?= $row['wrong'] ?></td>
                        <td class="sag sayi"><?= $row['blank'] ?></td>
                        <td class="sag sayi"><strong><?= e(formatNet($row['correct'] - $row['wrong'] / 4)) ?></strong></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>

    <section class="bolum">
        <h2>Sorular ve çözümler</h2>
        <?php $no = 0; ?>
        <?php foreach ($review as $name => $items): ?>
            <h3 class="deneme-alt-baslik"><?= e($name) ?></h3>
            <ol class="dokum">
                <?php foreach ($items as $item): ?>
                    <?= renderReviewItem($item, ++$no, $tools) ?>
                <?php endforeach; ?>
            </ol>
        <?php endforeach; ?>
    </section>
</div></main>
<?= renderQuestionToolsDialog() ?>
</body>
</html>
