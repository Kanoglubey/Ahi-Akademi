<?php
require 'db.php';
require 'functions.php';
require __DIR__ . '/view_helpers.php';
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];

$month = (int) ($_GET['month'] ?? date('n'));
$year = (int) ($_GET['year'] ?? date('Y'));
if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
    $month = (int) date('n');
    $year = (int) date('Y');
}

$prevM = $month - 1;
$prevY = $year;
if ($prevM < 1) {
    $prevM = 12;
    $prevY--;
}
$nextM = $month + 1;
$nextY = $year;
if ($nextM > 12) {
    $nextM = 1;
    $nextY++;
}

$stmt = $pdo->prepare("
    SELECT DATE(up.completed_at) as act_date, c.title, l.id as lang_id, l.name as lang_name, l.icon_class, l.color_primary 
    FROM user_progress up 
    JOIN chapters c ON up.chapter_id = c.id 
    JOIN languages l ON c.language_id = l.id
    WHERE up.user_id = ? AND up.score >= ? AND MONTH(up.completed_at) = ? AND YEAR(up.completed_at) = ?
");
// Takvimde yalnızca geçilen bölümler, geçildikleri günde görünür
$stmt->execute([$user_id, PASS_SCORE, $month, $year]);
$acts = [];
foreach ($stmt->fetchAll() as $r) {
    $date = $r['act_date'];
    $lang_id = (int) $r['lang_id'];

    // Yalnızca her bir gün için o dildeki dersleri dizileyeceğiz. Aynı zamanda dil bilgilerini de saklıyoruz.
    if (!isset($acts[$date])) {
        $acts[$date] = ['details' => [], 'summary' => []];
    }

    // Modalda gösterilecek detaylı başlıklar
    $acts[$date]['details'][] = [
        'title' => $r['title'],
        'lang_name' => $r['lang_name'],
        'icon' => $r['icon_class'],
        'color' => safe_color($r['color_primary'])
    ];

    // Takvim kutucuğunda gösterilecek özet (dil başına kaç ders)
    if (!isset($acts[$date]['summary'][$lang_id])) {
        $acts[$date]['summary'][$lang_id] = [
            'count' => 0,
            'icon' => $r['icon_class'],
            'color' => safe_color($r['color_primary']),
            'lang_name' => $r['lang_name']
        ];
    }
    $acts[$date]['summary'][$lang_id]['count']++;
}

$daysInMonth = cal_days_in_month(CAL_GREGORIAN, $month, $year);
$firstDay = (int) date('w', mktime(0, 0, 0, $month, 1, $year));
$firstDay = ($firstDay == 0) ? 6 : $firstDay - 1;
$trM = [1 => "Ocak", 2 => "Şubat", 3 => "Mart", 4 => "Nisan", 5 => "Mayıs", 6 => "Haziran", 7 => "Temmuz", 8 => "Ağustos", 9 => "Eylül", 10 => "Ekim", 11 => "Kasım", 12 => "Aralık"];

$month_logins = getMonthlyLoginDates($pdo, $user_id, $month, $year);
$current_streak = getCurrentStreak($pdo, $user_id);
$today = date('Y-m-d');
$is_current_month = ($month === (int) date('n') && $year === (int) date('Y'));
ksort($acts);
$passed_in_month = 0;
foreach ($acts as $day) {
    $passed_in_month += count($day['details']);
}

// Haftalar: her biri 7 hücre (null = ayın dışında)
$cells = array_merge(array_fill(0, $firstDay, null), range(1, $daysInMonth));
while (count($cells) % 7 !== 0) {
    $cells[] = null;
}
$weeks = array_chunk($cells, 7);
$weekdays = ['Pzt' => 'Pazartesi', 'Sal' => 'Salı', 'Çar' => 'Çarşamba', 'Per' => 'Perşembe', 'Cum' => 'Cuma', 'Cmt' => 'Cumartesi', 'Paz' => 'Pazar'];

$page_title = 'Takvim';
$active_nav = 'calendar';
$extra_css = ['css/pages/takvim.css'];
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
                <h1>Takvim</h1>
                <p>
                    <?= $trM[$month] ?> <?= $year ?>: <?= count($month_logins) ?> gün giriş yaptın, <?= $passed_in_month ?> konu geçtin.
                    <?php if ($current_streak > 0): ?>Şu an <?= (int) $current_streak ?> günlük serin var.<?php endif; ?>
                </p>
            </div>
            <nav class="sayfa-bas__eylem" aria-label="Ay seçimi">
                <a class="dugme" href="?month=<?= $prevM ?>&amp;year=<?= $prevY ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i><?= $trM[$prevM] ?></a>
                <?php if (!$is_current_month): ?>
                    <a class="dugme" href="calendar.php">Bu ay</a>
                <?php endif; ?>
                <a class="dugme" href="?month=<?= $nextM ?>&amp;year=<?= $nextY ?>"><?= $trM[$nextM] ?><i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </nav>
        </header>

        <div class="takvim-sar">
            <table class="takvim">
                <caption><?= $trM[$month] ?> <?= $year ?></caption>
                <thead>
                    <tr>
                        <?php foreach ($weekdays as $short => $long): ?>
                            <th scope="col" abbr="<?= $long ?>"><span aria-hidden="true"><?= $short ?></span><span class="gorunmez"><?= $long ?></span></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($weeks as $week): ?>
                        <tr>
                            <?php foreach ($week as $d): ?>
                                <?php if ($d === null): ?>
                                    <td class="takvim__bos"></td>
                                    <?php continue; ?>
                                <?php endif; ?>
                                <?php
                                $date = sprintf('%04d-%02d-%02d', $year, $month, $d);
                                $is_today = $date === $today;
                                $is_login = in_array($date, $month_logins, true);
                                $lessons = $acts[$date]['details'] ?? [];
                                ?>
                                <td class="<?= $is_today ? 'takvim__bugun' : '' ?>">
                                    <div class="takvim__ust">
                                        <span class="takvim__gun"><?= $d ?><?php if ($is_today): ?><span class="gorunmez"> (bugün)</span><?php endif; ?></span>
                                        <?php if ($is_login): ?>
                                            <span class="yildiz yildiz--firuze" aria-hidden="true"></span><span class="gorunmez">Giriş yaptın.</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($lessons): ?>
                                        <ul class="takvim__dersler" aria-label="Geçilen konular">
                                            <?php foreach ($lessons as $item): ?>
                                                <li title="<?= e($item['lang_name'] . ': ' . $item['title']) ?>"><?= e($item['title']) ?></li>
                                            <?php endforeach; ?>
                                        </ul>
                                        <a class="takvim__sayi" href="#gun-<?= $d ?>"><?= count($lessons) ?> konu<span class="gorunmez"> geçtin, listeye git</span></a>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="takvim-aciklama" aria-hidden="true">
            <span><span class="yildiz yildiz--firuze"></span>Giriş yaptığın gün</span>
            <span><span class="takvim-aciklama__bugun"></span>Bugün</span>
        </div>

        <section class="bolum" aria-labelledby="gecilen-baslik">
            <h2 id="gecilen-baslik"><?= $trM[$month] ?> ayında geçtiğin konular</h2>
            <?php if (!$acts): ?>
                <div class="bos">
                    <h3>Bu ay geçilen konu yok</h3>
                    <p>Bir konunun testinden %<?= PASS_SCORE ?> ve üzeri aldığında o gün burada ve takvimde görünür.</p>
                    <a class="dugme dugme--ana" href="index.php">Derslere git</a>
                </div>
            <?php else: ?>
                <div class="pano">
                    <ul class="liste">
                        <?php foreach ($acts as $date => $day): ?>
                            <li class="liste__satir liste__satir--sar takvim-gun" id="gun-<?= (int) substr($date, 8, 2) ?>">
                                <strong class="takvim-gun__tarih sayi"><?= e(ahi_tarih($date)) ?></strong>
                                <ul class="liste__govde takvim-gun__dersler">
                                    <?php foreach ($day['details'] as $item): ?>
                                        <li><?= e($item['title']) ?> <span><?= e($item['lang_name']) ?></span></li>
                                    <?php endforeach; ?>
                                </ul>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </section>

    </div></main>
</div>
</body>
</html>
