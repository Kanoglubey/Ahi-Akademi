<?php
require 'db.php';
require 'functions.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT daily_goal FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$daily_goal = $stmt->fetchColumn();
if ($daily_goal === false) {
    session_destroy();
    header("Location: login.php");
    exit;
}
$daily_goal = max(0, (int) $daily_goal);

$months = [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
$short_date = fn($ts) => (int) date('j', $ts) . ' ' . $months[(int) date('n', $ts)];
$percent_text = fn($value) => str_replace('.', ',', (string) round($value, 1));

// --- Genel toplamlar: konu testleri + bitmiş denemeler ---
$stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(total_questions), 0) AS total, COALESCE(SUM(correct_count), 0) AS correct
                       FROM quiz_attempts WHERE user_id = ?");
$stmt->execute([$user_id]);
$quiz = $stmt->fetch();
$stmt = $pdo->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(correct_count), 0) AS correct, COALESCE(SUM(wrong_count), 0) AS wrong, COALESCE(SUM(blank_count), 0) AS blank
                       FROM mock_exams WHERE user_id = ? AND finished_at IS NOT NULL");
$stmt->execute([$user_id]);
$mock = $stmt->fetch();

$quiz_count = (int) $quiz['n'];
$mock_count = (int) $mock['n'];
$solved = (int) $quiz['total'] + (int) $mock['correct'] + (int) $mock['wrong'];
$correct = min($solved, (int) $quiz['correct'] + (int) $mock['correct']);
$wrong = $solved - $correct;
$success = $solved > 0 ? (int) round($correct / $solved * 100) : 0;
$has_data = $quiz_count > 0 || $mock_count > 0;

// --- Son 14 gün ---
$daily = getDailySolvedCounts($pdo, $user_id, 14);
$today_solved = (int) end($daily);
$daily_max = max(1, max($daily), $daily_goal);
$daily_total = array_sum($daily);
$active_days = count(array_filter($daily));

// --- Ders bazında: geçilen konu / toplam konu, test ortalaması (konuların en yüksek puanlarının ortalaması) ---
$stmt = $pdo->prepare("SELECT l.id, l.name,
                              (SELECT COUNT(*) FROM chapters c WHERE c.language_id = l.id) AS total,
                              COALESCE(SUM(up.score >= ?), 0) AS passed,
                              COUNT(up.id) AS tested,
                              AVG(up.score) AS avg_score
                       FROM languages l
                       LEFT JOIN chapters c2 ON c2.language_id = l.id
                       LEFT JOIN user_progress up ON up.chapter_id = c2.id AND up.user_id = ?
                            AND EXISTS (SELECT 1 FROM quiz_attempts qa WHERE qa.user_id = up.user_id AND qa.chapter_id = up.chapter_id)
                       GROUP BY l.id, l.name, l.list_order
                       ORDER BY l.list_order ASC, l.id ASC");
$stmt->execute([PASS_SCORE, $user_id]);
$lessons = $stmt->fetchAll();

// --- En çok zorlanılan konular: test ortalaması en düşük olanlar ---
$stmt = $pdo->prepare("SELECT c.id, c.title, l.name AS lang_name, AVG(qa.score) AS avg_score, COUNT(*) AS attempts,
                              (SELECT COUNT(*) FROM wrong_answers w JOIN questions q ON q.id = w.question_id
                               WHERE w.user_id = qa.user_id AND q.chapter_id = c.id) AS pool
                       FROM quiz_attempts qa
                       JOIN chapters c ON c.id = qa.chapter_id
                       JOIN languages l ON l.id = c.language_id
                       WHERE qa.user_id = ?
                       GROUP BY c.id, c.title, l.name, qa.user_id
                       HAVING avg_score < 100 OR pool > 0
                       ORDER BY avg_score ASC, pool DESC, c.id ASC
                       LIMIT 5");
$stmt->execute([$user_id]);
$hard_topics = $stmt->fetchAll();

// --- Deneme netleri: tür başına ayrı çizilir (mini ve tam denemenin soru sayısı farklıdır) ---
$stmt = $pdo->prepare("SELECT exam_type, COUNT(*) AS n, MAX(finished_at) AS last_at
                       FROM mock_exams WHERE user_id = ? AND finished_at IS NOT NULL GROUP BY exam_type");
$stmt->execute([$user_id]);
$exam_types = [];
foreach ($stmt->fetchAll() as $row) {
    if (isset(MOCK_EXAM_TYPES[$row['exam_type']])) {
        $exam_types[$row['exam_type']] = $row;
    }
}
$exam_type = is_string($_GET['deneme'] ?? null) ? $_GET['deneme'] : '';
if (!isset($exam_types[$exam_type])) {
    // Varsayılan: en son çözülen tür
    $exam_type = '';
    foreach ($exam_types as $key => $row) {
        if ($exam_type === '' || $row['last_at'] > $exam_types[$exam_type]['last_at']) {
            $exam_type = $key;
        }
    }
}
$exams = [];
if ($exam_type !== '') {
    $stmt = $pdo->prepare("SELECT id, net, correct_count, wrong_count, blank_count, finished_at
                           FROM mock_exams WHERE user_id = ? AND exam_type = ? AND finished_at IS NOT NULL
                           ORDER BY finished_at DESC, id DESC LIMIT 10");
    $stmt->execute([$user_id, $exam_type]);
    $exams = array_reverse($stmt->fetchAll());
}

// Grafik ölçeği: yatay konum yüzde, dikey konum piksel (yazı ekran boyutundan bağımsız 13px kalır)
$chart = null;
if (count($exams) >= 2) {
    $nets = array_map(fn($x) => (float) $x['net'], $exams);
    $lo = min(0, (float) floor(min($nets)));
    $hi = max(1, max($nets));
    $step = 1;
    foreach ([1, 2, 5, 10, 20, 25, 50] as $candidate) {
        $step = $candidate;
        if (($hi - $lo) / $candidate <= 5) {
            break;
        }
    }
    $lo = floor($lo / $step) * $step;
    $hi = ceil($hi / $step) * $step;
    if ($hi <= max($nets)) {
        $hi += $step; // en yüksek noktanın değer etiketi için yer
    }
    $height = 240;
    $top = 30;
    $bottom = 34;
    $plot_h = $height - $top - $bottom;
    $y_of = fn($v) => round($top + (1 - ($v - $lo) / ($hi - $lo)) * $plot_h, 1);
    $n = count($exams);
    $points = [];
    foreach ($exams as $i => $x) {
        $ts = strtotime($x['finished_at']);
        $points[] = [
            'x' => round(14 + $i * (78 / ($n - 1)), 2),
            'y' => $y_of((float) $x['net']),
            'net' => formatNet($x['net']),
            'date' => $short_date($ts),
            'row' => $x,
        ];
    }
    $ticks = [];
    for ($v = $lo; $v <= $hi + 0.001; $v += $step) {
        $ticks[] = ['v' => (int) $v, 'y' => $y_of($v)];
    }
    $first_net = (float) $exams[0]['net'];
    $last_net = (float) $exams[$n - 1]['net'];
    $chart = [
        'height' => $height, 'points' => $points, 'ticks' => $ticks, 'min_width' => max(280, $n * 58),
        'summary' => $n . ' denemenin neti. İlk: ' . formatNet($first_net) . ', son: ' . formatNet($last_net) . ', en yüksek: ' . formatNet(max($nets)) . '.',
        'trend' => $last_net - $first_net,
        'base_y' => $y_of($lo),
    ];
}

$page_title = 'İstatistik';
$active_nav = 'stats';
$extra_css = ['css/pages/istatistik.css'];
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
                <h1>İstatistik</h1>
                <p><?= $has_data ? 'Konu testlerinden ve denemelerden çıkan çalışma özetin.' : 'Çözdüğün konu testleri ve denemeler burada özetlenir.' ?></p>
            </div>
        </header>

        <?php if (!$has_data): ?>
            <div class="bos">
                <h3>Henüz gösterecek veri yok</h3>
                <p>Bir konu testi ya da deneme çözdüğünde başarı yüzden, deneme netlerin ve zorlandığın konular burada görünür.</p>
                <div class="sira">
                    <a class="dugme dugme--ana" href="landing.php">Derslere git</a>
                    <a class="dugme" href="deneme.php">Deneme çöz</a>
                </div>
            </div>
        <?php else: ?>
            <section class="pano" aria-label="Genel özet">
                <dl class="olcu-sirasi">
                    <div class="olcu"><dt>Çözülen soru</dt><dd><?= $solved ?></dd></div>
                    <div class="olcu"><dt>Doğru</dt><dd class="ist-dogru"><?= $correct ?></dd></div>
                    <div class="olcu"><dt>Yanlış</dt><dd class="ist-yanlis"><?= $wrong ?></dd></div>
                    <div class="olcu ist-basari">
                        <dt>Genel başarı</dt>
                        <dd>%<?= $success ?></dd>
                        <dd class="olcu__ek"><div class="ilerleme" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $success ?>" aria-label="Genel başarı yüzdesi"><span style="width:<?= $success ?>%"></span></div></dd>
                    </div>
                </dl>
                <p class="soluk kucuk ist-not"><?= $quiz_count ?> konu testi ve <?= $mock_count ?> deneme çözdün.<?php if ($quiz_count > 0): ?> Konu testinde boş bıraktığın sorular yanlış sayılır.<?php endif; ?><?php if ((int) $mock['blank'] > 0): ?> Denemelerde boş bıraktığın <?= (int) $mock['blank'] ?> soru bu sayılara girmez.<?php endif; ?></p>
            </section>

            <div class="izgara izgara--2 bolum">
                <section class="pano" aria-labelledby="gunluk-baslik">
                    <div class="pano__bas">
                        <h2 id="gunluk-baslik">Son 14 gün</h2>
                        <span class="soluk kucuk"><?= $daily_total ?> soru · <?= $active_days ?> gün çalıştın</span>
                    </div>
                    <ol class="gunluk">
                        <?php foreach ($daily as $date => $count): ?>
                            <?php $ts = strtotime($date); $is_today = $date === date('Y-m-d'); ?>
                            <li class="gunluk__gun<?= $is_today ? ' gunluk__gun--bugun' : '' ?>">
                                <span class="gunluk__deger" aria-hidden="true"><?= $count > 0 ? $count : '' ?></span>
                                <span class="gunluk__cubuk<?= $count === 0 ? ' gunluk__cubuk--bos' : '' ?>" aria-hidden="true"><span style="height:<?= $count > 0 ? max(4, (int) round($count / $daily_max * 100)) : 0 ?>%"></span></span>
                                <span class="gunluk__ad" aria-hidden="true"><?= (int) date('j', $ts) ?></span>
                                <span class="gorunmez"><?= e($short_date($ts)) ?><?= $is_today ? ' (bugün)' : '' ?>: <?= $count ?> soru</span>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <p class="soluk kucuk ist-not">
                        <?= e($short_date(strtotime(array_key_first($daily)))) ?> – <?= e($short_date(time())) ?>.
                        <?php if ($daily_goal > 0): ?>
                            Bugün <?= $today_solved ?> / <?= $daily_goal ?> soru<?= $today_solved >= $daily_goal ? '; günlük hedefini tamamladın.' : '; hedefe ' . ($daily_goal - $today_solved) . ' soru kaldı.' ?>
                        <?php else: ?>
                            Bugün <?= $today_solved ?> soru çözdün.
                        <?php endif; ?>
                        <a href="profile.php#gunluk-hedef">Hedefi değiştir</a>
                    </p>
                </section>

                <section class="pano" aria-labelledby="net-baslik">
                    <div class="pano__bas">
                        <h2 id="net-baslik">Deneme netleri</h2>
                        <?php if ($chart): ?>
                            <span class="soluk kucuk"><?= $chart['trend'] > 0 ? 'İlk denemeden bu yana +' . e(formatNet($chart['trend'])) . ' net' : ($chart['trend'] < 0 ? 'İlk denemeden bu yana ' . e(formatNet($chart['trend'])) . ' net' : 'İlk denemeyle aynı net') ?></span>
                        <?php endif; ?>
                    </div>
                    <?php if (count($exam_types) > 1): ?>
                        <nav class="haplar ist-haplar" aria-label="Deneme türü">
                            <?php foreach ($exam_types as $key => $row): ?>
                                <a class="hap" href="istatistik.php?deneme=<?= e($key) ?>#net-baslik"<?= $key === $exam_type ? ' aria-current="true"' : '' ?>><?= e(MOCK_EXAM_TYPES[$key]['label']) ?> (<?= (int) $row['n'] ?>)</a>
                            <?php endforeach; ?>
                        </nav>
                    <?php endif; ?>

                    <?php if ($chart): ?>
                        <div class="grafik-sar">
                        <div class="grafik" tabindex="0" role="group" aria-label="Deneme netleri grafiği; dar ekranda yana kaydırılır">
                            <svg class="grafik__cizim" role="img" aria-label="<?= e(MOCK_EXAM_TYPES[$exam_type]['label'] . ' netleri çizgi grafiği. ' . $chart['summary']) ?>" width="100%" height="<?= $chart['height'] ?>" style="min-width:<?= (int) $chart['min_width'] ?>px">
                                <?php foreach ($chart['ticks'] as $tick): ?>
                                    <line class="grafik__izgara<?= $tick['v'] === 0 ? ' grafik__izgara--sifir' : '' ?>" x1="0" x2="100%" y1="<?= $tick['y'] ?>" y2="<?= $tick['y'] ?>"/>
                                <?php endforeach; ?>
                                <?php foreach ($chart['points'] as $i => $p): ?>
                                    <?php if ($i > 0): $prev = $chart['points'][$i - 1]; ?>
                                        <line class="grafik__cizgi" x1="<?= $prev['x'] ?>%" y1="<?= $prev['y'] ?>" x2="<?= $p['x'] ?>%" y2="<?= $p['y'] ?>"/>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php foreach ($chart['points'] as $p): ?>
                                    <circle class="grafik__nokta" cx="<?= $p['x'] ?>%" cy="<?= $p['y'] ?>" r="4.5"/>
                                    <text class="grafik__deger" x="<?= $p['x'] ?>%" y="<?= $p['y'] - 11 ?>" text-anchor="middle"><?= e($p['net']) ?></text>
                                    <text class="grafik__eksen" x="<?= $p['x'] ?>%" y="<?= $chart['height'] - 8 ?>" text-anchor="middle"><?= e($p['date']) ?></text>
                                <?php endforeach; ?>
                            </svg>
                        </div>
                        <?php // Dar ekranda grafik yana kayar; en son denemeler görünsün diye sona kaydırılır. ?>
                        <script>(function (g) { g.scrollLeft = g.scrollWidth; })(document.currentScript.previousElementSibling);</script>
                        <?php // Dikey eksen etiketleri kaydırılan alanın dışında durur; grafik kayınca yerinde kalır. ?>
                        <ol class="grafik__dikey" aria-hidden="true">
                            <?php foreach ($chart['ticks'] as $tick): ?>
                                <li style="top:<?= $tick['y'] ?>px"><?= $tick['v'] ?></li>
                            <?php endforeach; ?>
                        </ol>
                        </div>
                        <p class="soluk kucuk ist-not">Dikey eksen net, yatay eksen denemenin bittiği gün. Son <?= count($exams) ?> <?= e(mb_strtolower(MOCK_EXAM_TYPES[$exam_type]['label'])) ?> gösterilir.</p>
                        <table class="gorunmez">
                            <caption><?= e(MOCK_EXAM_TYPES[$exam_type]['label']) ?> netleri</caption>
                            <thead><tr><th scope="col">Tarih</th><th scope="col">Net</th><th scope="col">Doğru</th><th scope="col">Yanlış</th><th scope="col">Boş</th></tr></thead>
                            <tbody>
                                <?php foreach ($chart['points'] as $p): ?>
                                    <tr><th scope="row"><?= e($p['date']) ?></th><td><?= e($p['net']) ?></td><td><?= (int) $p['row']['correct_count'] ?></td><td><?= (int) $p['row']['wrong_count'] ?></td><td><?= (int) $p['row']['blank_count'] ?></td></tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php elseif (count($exams) === 1): ?>
                        <div class="bos bos--duz ist-bos">
                            <p class="ist-tek"><strong><?= e(formatNet($exams[0]['net'])) ?></strong> net</p>
                            <p><?= e($short_date(strtotime($exams[0]['finished_at']))) ?> tarihli ilk <?= e(mb_strtolower(MOCK_EXAM_TYPES[$exam_type]['label'])) ?>. Bir deneme daha çözdüğünde netlerinin değişimi burada çizilir.</p>
                            <a class="dugme" href="deneme.php">Deneme çöz</a>
                        </div>
                    <?php else: ?>
                        <div class="bos bos--duz ist-bos">
                            <h3>Henüz deneme çözmedin</h3>
                            <p>Süreli bir deneme bitirdiğinde netin burada görünür; ikinci denemeden sonra değişimi çizilir.</p>
                            <a class="dugme" href="deneme.php">Deneme çöz</a>
                        </div>
                    <?php endif; ?>
                </section>
            </div>

            <div class="izgara izgara--2 bolum">
                <section class="pano" aria-labelledby="ders-baslik">
                    <div class="pano__bas"><h2 id="ders-baslik">Ders bazında</h2></div>
                    <?php if (!$lessons): ?>
                        <p class="soluk">Henüz ders eklenmemiş.</p>
                    <?php else: ?>
                        <ul class="ders-ozet">
                            <?php foreach ($lessons as $l): ?>
                                <?php
                                $total = (int) $l['total'];
                                $passed = min($total, (int) $l['passed']);
                                $pct = $total > 0 ? (int) round($passed / $total * 100) : 0;
                                ?>
                                <li>
                                    <div class="ders-ozet__ust">
                                        <a href="index.php?lang_id=<?= (int) $l['id'] ?>"><?= e($l['name']) ?></a>
                                        <span class="sayi"><?= $passed ?> / <?= $total ?> konu</span>
                                    </div>
                                    <div class="ilerleme" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $pct ?>" aria-label="<?= e($l['name']) ?>: geçilen konular"><span style="width:<?= $pct ?>%"></span></div>
                                    <span class="soluk ders-ozet__alt"><?= (int) $l['tested'] > 0 ? 'Test ortalaması %' . e($percent_text((float) $l['avg_score'])) . ' · ' . (int) $l['tested'] . ' konuda test çözdün' : 'Bu derste henüz test çözmedin' ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>

                <section class="pano" aria-labelledby="zor-baslik">
                    <div class="pano__bas"><h2 id="zor-baslik">En çok zorlandığın konular</h2></div>
                    <?php if (!$hard_topics): ?>
                        <div class="bos bos--duz ist-bos">
                            <?php if ($quiz_count > 0): ?>
                                <h3>Zorlandığın konu görünmüyor</h3>
                                <p>Çözdüğün bütün konu testlerinde tam puan aldın.</p>
                            <?php else: ?>
                                <h3>Henüz konu testi çözmedin</h3>
                                <p>Konu testi çözdükçe ortalaması en düşük beş konu burada listelenir.</p>
                                <a class="dugme" href="landing.php">Derslere git</a>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <ol class="liste">
                            <?php foreach ($hard_topics as $t): ?>
                                <li>
                                    <a class="liste__satir" href="lesson.php?chapter_id=<?= (int) $t['id'] ?>">
                                        <div class="liste__govde">
                                            <strong><?= e($t['title']) ?></strong>
                                            <span><?= e($t['lang_name']) ?> · <?= (int) $t['attempts'] ?> test<?= (int) $t['pool'] > 0 ? ' · yanlış havuzunda ' . (int) $t['pool'] . ' soru' : '' ?></span>
                                        </div>
                                        <span class="etiketcik<?= (float) $t['avg_score'] < PASS_SCORE ? ' etiketcik--kiremit' : '' ?>">Ortalama %<?= e($percent_text((float) $t['avg_score'])) ?></span>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ol>
                        <p class="soluk kucuk ist-not">Konu adına basınca konu sayfası açılır.</p>
                    <?php endif; ?>
                </section>
            </div>
        <?php endif; ?>
    </div></main>
</div>
</body>
</html>
