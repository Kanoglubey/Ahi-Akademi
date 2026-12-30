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

    // Her öğrencinin bu türdeki en yüksek neti
    $stmt = $pdo->prepare("
        SELECT u.id, u.username, u.full_name, MAX(m.net) AS best_net
        FROM mock_exams m JOIN users u ON u.id = m.user_id
        WHERE m.exam_type = ? AND m.finished_at IS NOT NULL AND u.role = 'student'
        GROUP BY u.id, u.username, u.full_name
        ORDER BY best_net DESC, u.id ASC
        LIMIT 10
    ");
    $stmt->execute([$key]);

    $mine = $pdo->prepare("SELECT MAX(net) FROM mock_exams WHERE user_id = ? AND exam_type = ? AND finished_at IS NOT NULL");
    $mine->execute([$user_id, $key]);
    $best = $mine->fetchColumn();

    $types[$key] = $def + [
        'availability' => $availability,
        'can_start' => mockExamCanStart($key, $availability),
        'ranking' => $stmt->fetchAll(),
        'my_best' => $best === null || $best === false ? null : (float) $best,
    ];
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
                <p>Süreli, karışık sorulu deneme. Net, doğru sayısından yanlışların dörtte biri düşülerek hesaplanır. Deneme XP vermez; yanlışların Yanlışlarım sayfasına eklenir.</p>
            </div>
        </header>

        <?= flash_render() ?>

        <?php if ($open): ?>
            <div class="uyari uyari--bilgi deneme-acik">
                <i class="fa-solid fa-stopwatch" aria-hidden="true"></i>
                <span>Devam eden bir <?= e(mb_strtolower(MOCK_EXAM_TYPES[$open['exam_type']]['label'] ?? 'deneme')) ?> var. Kalan süre: <?= e(formatDuration((int) $open['duration_sec'] - (int) $open['elapsed_sec'])) ?>. Süre sen yokken de işler.</span>
                <a class="dugme dugme--ana" href="deneme_coz.php">Denemeye dön</a>
            </div>
        <?php endif; ?>

        <div class="izgara izgara--2">
            <?php foreach ($types as $key => $t): ?>
                <?php $av = $t['availability']; ?>
                <section class="pano deneme-tur">
                    <div class="pano__bas"><h2><?= e($t['label']) ?></h2><?php if ($t['my_best'] !== null): ?><span class="etiketcik etiketcik--firuze">En iyi netin <?= e(formatNet($t['my_best'])) ?></span><?php endif; ?></div>
                    <p><?= $av['need'] ?> soru, <?= (int) $t['minutes'] ?> dakika.<?= isset($t['note']) ? ' ' . e($t['note']) : '' ?></p>
                    <ul class="deneme-dagilim">
                        <?php foreach ($av['per_lang'] as $lang_id => $info): ?>
                            <li><span><?= e($lang_names[$lang_id] ?? 'Ders ' . $lang_id) ?></span><span class="sayi"><?= $info['have'] < $info['need'] ? $info['have'] . ' / ' . $info['need'] : $info['need'] ?> soru</span></li>
                        <?php endforeach; ?>
                    </ul>

                    <?php if ($av['have'] < $av['need']): ?>
                        <p class="deneme-eksik"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>
                            <?php if ($key !== 'mini'): ?>
                                <?= e($t['label']) ?> için soru havuzu henüz yeterli değil: <?= $av['need'] ?> sorudan <?= $av['have'] ?> tanesi var. Havuz tamamlanınca açılır.
                            <?php elseif ($t['can_start']): ?>
                                Havuzda <?= $av['need'] ?> sorudan <?= $av['have'] ?> tanesi var. Deneme <?= $av['have'] ?> soruyla ve <?= e(formatDuration($av['duration_sec'])) ?> süreyle başlar.
                            <?php else: ?>
                                Havuzda henüz soru yok.
                            <?php endif; ?>
                        </span></p>
                    <?php endif; ?>

                    <?php if ($t['can_start'] && !$open): ?>
                        <form method="post" action="deneme.php" data-onay="<?= e($t['label']) ?> başlasın mı? Süre hemen işlemeye başlar ve durdurulamaz.">
                            <?= csrf_field() ?>
                            <input type="hidden" name="tur" value="<?= e($key) ?>">
                            <button class="dugme dugme--ana dugme--buyuk" type="submit"><?= e($t['label']) ?>yi başlat</button>
                        </form>
                    <?php elseif ($t['can_start']): ?>
                        <p class="soluk kucuk">Yeni deneme başlatmak için önce devam eden denemeyi bitir.</p>
                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>

        <section class="bolum">
            <h2>En iyi netler</h2>
            <div class="izgara izgara--2">
                <?php foreach ($types as $key => $t): ?>
                    <div>
                        <h3 class="deneme-alt-baslik"><?= e($t['label']) ?></h3>
                        <?php if (!$t['ranking']): ?>
                            <p class="soluk">Henüz bu türde deneme bitiren yok.</p>
                        <?php else: ?>
                            <div class="tablo-sar"><table class="tablo">
                                <thead><tr><th>Sıra</th><th>Öğrenci</th><th class="sag">En iyi net</th></tr></thead>
                                <tbody>
                                    <?php foreach ($t['ranking'] as $i => $row): ?>
                                        <tr>
                                            <td class="sayi"><?= $i + 1 ?></td>
                                            <td><?= e($row['full_name'] ?: $row['username']) ?><?= (int) $row['id'] === $user_id ? ' (sen)' : '' ?></td>
                                            <td class="sag sayi"><?= e(formatNet($row['best_net'])) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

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
