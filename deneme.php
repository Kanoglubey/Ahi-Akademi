<?php
require 'db.php';
require 'functions.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];

// Süresi dolmuş açık deneme, kayıtlı cevaplarla kapatılır
$open = mockExamOpen($pdo, $user_id);
if ($open && (int) $open['elapsed_sec'] > (int) $open['duration_sec'] + MOCK_EXAM_GRACE_SEC) {
    mockExamFinish($pdo, (int) $open['id'], $user_id);
    $open = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $type = (string) ($_POST['tur'] ?? '');
    if ($open) {
        // Aynı anda tek açık deneme olur
        header("Location: deneme_coz.php");
        exit;
    }
    $exam_id = mockExamCreate($pdo, $user_id, $type);
    if ($exam_id === null) {
        flash_set('error', 'Bu deneme şu an başlatılamıyor: soru havuzu yeterli değil.');
        header("Location: deneme.php");
        exit;
    }
    header("Location: deneme_coz.php");
    exit;
}

$lang_names = $pdo->query("SELECT id, name FROM languages ORDER BY list_order ASC, id ASC")->fetchAll(PDO::FETCH_KEY_PAIR);

$types = [];
foreach (MOCK_EXAM_TYPES as $key => $def) {
    $availability = mockExamAvailability($pdo, $key);
    $types[$key] = $def + [
        'availability' => $availability,
        'can_start' => mockExamCanStart($key, $availability),
        'my_best' => null,
        'finishers' => 0,
    ];
}
// Bu öğrencinin her türdeki en iyi neti
$stmt = $pdo->prepare("SELECT exam_type, MAX(net) FROM mock_exams WHERE user_id = ? AND finished_at IS NOT NULL GROUP BY exam_type");
$stmt->execute([$user_id]);
foreach ($stmt->fetchAll(PDO::FETCH_KEY_PAIR) as $key => $best) {
    if (isset($types[$key])) {
        $types[$key]['my_best'] = (float) $best;
    }
}
// Türe göre deneme bitiren öğrenci sayısı; sıralama yalnızca bitireni olan türlerde gösterilir
$rows = $pdo->query("SELECT m.exam_type, COUNT(DISTINCT m.user_id) FROM mock_exams m JOIN users u ON u.id = m.user_id
                     WHERE m.finished_at IS NOT NULL AND u.role = 'student' GROUP BY m.exam_type")->fetchAll(PDO::FETCH_KEY_PAIR);
foreach ($rows as $key => $n) {
    if (isset($types[$key])) {
        $types[$key]['finishers'] = (int) $n;
    }
}
// Dağılım tablosu: aynı soru sayısına sahip türler tek sütunda toplanır
$dist_columns = ['Mini deneme' => MOCK_EXAM_TYPES['mini']['dist'], 'Tam ve ÖSYM tarzı' => MOCK_EXAM_FULL_DIST];
$groups = [
    ['title' => 'ÖSYM tarzı', 'note' => 'Gerçek sınavın kalıpları ve konu ağırlıklarıyla yazıldı: paragraf, öncüllü ve çıkarım soruları. Her denemenin soruları sabittir, herkes aynı soruları çözer. Hepsi özgündür, çıkmış soru değildir.',
     'keys' => array_keys(array_filter(MOCK_EXAM_TYPES, fn($t) => isOsymStyle($t['style'])))],
    ['title' => 'Karışık deneme', 'note' => 'Sorular her seferinde konu testlerinin havuzundan rastgele seçilir.',
     'keys' => array_keys(array_filter(MOCK_EXAM_TYPES, fn($t) => !isOsymStyle($t['style'])))],
];
$ranked = array_keys(array_filter($types, fn($t) => $t['finishers'] > 0));
$rank_type = (string) ($_GET['sira'] ?? '');
if (!in_array($rank_type, $ranked, true)) {
    $rank_type = $ranked[0] ?? '';
}
$ranking = [];
if ($rank_type !== '') {
    $stmt = $pdo->prepare("
        SELECT u.id, u.username, MAX(m.net) AS best_net
        FROM mock_exams m JOIN users u ON u.id = m.user_id
        WHERE m.exam_type = ? AND m.finished_at IS NOT NULL AND u.role = 'student'
        GROUP BY u.id, u.username
        ORDER BY best_net DESC, u.id ASC
        LIMIT 10
    ");
    $stmt->execute([$rank_type]);
    $ranking = $stmt->fetchAll();
}

$stmt = $pdo->prepare("SELECT id, exam_type, started_at, finished_at, correct_count, wrong_count, blank_count, net
                       FROM mock_exams WHERE user_id = ? AND finished_at IS NOT NULL ORDER BY finished_at DESC, id DESC LIMIT 20");
$stmt->execute([$user_id]);
$history = $stmt->fetchAll();

$months = [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
$fmt_date = function ($datetime) use ($months) {
    $t = strtotime((string) $datetime);
    return (int) date('j', $t) . ' ' . $months[(int) date('n', $t)] . ' ' . date('Y H:i', $t);
};

$page_title = 'Deneme';
$active_nav = 'exam';
$extra_css = ['css/pages/deneme.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <header class="sayfa-bas">
            <div>
                <h1>Deneme</h1>
                <p>Net, doğru sayısından yanlışların dörtte biri düşülerek hesaplanır. Deneme XP vermez; yanlışların Yanlışlarım sayfasına eklenir.</p>
            </div>
        </header>

        <?= flash_render() ?>

        <?php if ($open): ?>
            <div class="uyari uyari--bilgi deneme-acik">
                <i class="fa-solid fa-stopwatch" aria-hidden="true"></i>
                <span><strong><?= e(MOCK_EXAM_TYPES[$open['exam_type']]['label'] ?? 'Deneme') ?></strong> sürüyor. Kalan süre: <?= e(formatDuration((int) $open['duration_sec'] - (int) $open['elapsed_sec'])) ?>. Süre sen yokken de işler; yeni deneme bunu bitirince başlar.</span>
                <a class="dugme dugme--ana" href="deneme_coz.php">Denemeye dön</a>
            </div>
        <?php endif; ?>

        <?php foreach ($groups as $gi => $g): ?>
            <section<?= $gi > 0 ? ' class="bolum"' : '' ?>>
                <h2><?= e($g['title']) ?></h2>
                <p class="deneme-not"><?= e($g['note']) ?></p>
                <div class="deneme-izgara">
                    <?php foreach ($g['keys'] as $key): $t = $types[$key]; $av = $t['availability']; ?>
                        <div class="pano deneme-tur">
                            <h3><?= e($t['label']) ?></h3>
                            <p class="deneme-tur__olcu"><?= $av['need'] ?> soru · <?= (int) $t['minutes'] ?> dakika</p>
                            <p class="deneme-tur__durum">
                                <?php if ($av['have'] < $av['need'] && $key !== 'mini'): ?>
                                    Hazırlanıyor: <?= $av['need'] ?> sorudan <?= $av['have'] ?> tanesi var.
                                <?php elseif ($av['have'] < $av['need']): ?>
                                    Havuzda <?= $av['have'] ?> soru var; deneme <?= $av['have'] ?> soru ve <?= e(formatDuration($av['duration_sec'])) ?> ile başlar.
                                <?php elseif ($t['my_best'] !== null): ?>
                                    En iyi netin <strong class="sayi"><?= e(formatNet($t['my_best'])) ?></strong>
                                <?php else: ?>
                                    Henüz çözmedin
                                <?php endif; ?>
                            </p>
                            <?php if (!$open): ?>
                                <form method="post" action="deneme.php" class="deneme-tur__eylem" data-onay="<?= e($t['label']) ?> başlasın mı? Süre hemen işlemeye başlar ve durdurulamaz.">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="tur" value="<?= e($key) ?>">
                                    <button class="dugme dugme--ana" type="submit" aria-label="<?= e($t['label']) ?>: başlat"<?= $t['can_start'] ? '' : ' disabled' ?>><?= $t['my_best'] !== null ? 'Yeniden çöz' : 'Başlat' ?></button>
                                </form>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>

        <div class="izgara izgara--2 bolum deneme-ikili">
            <section>
                <h2>Soru dağılımı</h2>
                <div class="tablo-sar"><table class="tablo">
                    <thead><tr><th scope="col">Ders</th><?php foreach ($dist_columns as $name => $_): ?><th scope="col" class="sag"><?= e($name) ?></th><?php endforeach; ?></tr></thead>
                    <tbody>
                        <?php foreach (MOCK_EXAM_FULL_DIST as $lang_id => $_): ?>
                            <tr>
                                <td><?= e($lang_names[$lang_id] ?? 'Ders ' . $lang_id) ?></td>
                                <?php foreach ($dist_columns as $dist): ?><td class="sag sayi"><?= (int) ($dist[$lang_id] ?? 0) ?></td><?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                        <tr class="deneme-toplam"><td>Toplam</td><?php foreach ($dist_columns as $dist): ?><td class="sag sayi"><?= array_sum($dist) ?></td><?php endforeach; ?></tr>
                    </tbody>
                </table></div>
            </section>
            <section id="en-iyi">
                <h2>En iyi netler</h2>
                <?php if (!$ranking): ?>
                    <div class="bos"><h3>Henüz deneme bitiren yok</h3><p>İlk denemeyi bitiren öğrenci burada görünür.</p></div>
                <?php else: ?>
                    <?php if (count($ranked) > 1): ?>
                        <nav class="haplar deneme-haplar" aria-label="Deneme türü">
                            <?php foreach ($ranked as $key): ?>
                                <a class="hap" href="deneme.php?sira=<?= e($key) ?>#en-iyi"<?= $key === $rank_type ? ' aria-current="true"' : '' ?>><?= e(str_replace(' deneme', '', $types[$key]['label'])) ?></a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>
                    <div class="tablo-sar"><table class="tablo">
                        <caption class="gorunmez"><?= e($types[$rank_type]['label']) ?>: en iyi netler</caption>
                        <thead><tr><th scope="col">Sıra</th><th scope="col">Öğrenci</th><th scope="col" class="sag">Net</th></tr></thead>
                        <tbody>
                            <?php foreach ($ranking as $i => $row): ?>
                                <tr>
                                    <td class="sayi"><?= $i + 1 ?></td>
                                    <td><?= e($row['username']) ?><?= (int) $row['id'] === $user_id ? ' (sen)' : '' ?></td>
                                    <td class="sag sayi"><?= e(formatNet($row['best_net'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table></div>
                <?php endif; ?>
            </section>
        </div>

        <section class="bolum">
            <h2>Geçmiş denemelerin</h2>
            <?php if (!$history): ?>
                <div class="bos"><h3>Henüz deneme bitirmedin</h3><p>Bitirdiğin denemeler, netleriyle birlikte burada listelenir.</p></div>
            <?php else: ?>
                <div class="tablo-sar"><table class="tablo gecmis-tablo">
                    <thead><tr><th>Tarih</th><th>Tür</th><th class="sag">Doğru</th><th class="sag">Yanlış</th><th class="sag">Boş</th><th class="sag">Net</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($history as $h): ?>
                            <tr>
                                <td class="tek-satir"><?= e($fmt_date($h['finished_at'])) ?></td>
                                <td class="tek-satir"><?= e(MOCK_EXAM_TYPES[$h['exam_type']]['label'] ?? $h['exam_type']) ?></td>
                                <td class="sag sayi"><?= (int) $h['correct_count'] ?></td>
                                <td class="sag sayi"><?= (int) $h['wrong_count'] ?></td>
                                <td class="sag sayi"><?= (int) $h['blank_count'] ?></td>
                                <td class="sag sayi"><strong><?= e(formatNet($h['net'])) ?></strong></td>
                                <td><div class="tablo__eylem"><a class="dugme dugme--kucuk deneme-dugme" href="deneme_sonuc.php?id=<?= (int) $h['id'] ?>">Sonucu gör</a></div></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endif; ?>
        </section>
    </div></main>
</div>
</body>
</html>
