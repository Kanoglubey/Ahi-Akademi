<?php
require 'db.php';
require 'functions.php';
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
$asked_count = count((array) json_decode((string) $exam['question_ids'], true));
$removed_count = max(0, $asked_count - count($questions)); // deneme çözüldükten sonra silinen sorular
$answers = mockExamAnswers($exam);
$label = MOCK_EXAM_TYPES[$exam['exam_type']]['label'] ?? 'Deneme';

// Ders bazında döküm ve soru dökümü, saklanan cevaplardan yeniden kurulur (kayıt değişmez)
$by_lang = [];
$by_chapter = [];
$review = [];
foreach ($questions as $q) {
    $given = normalizeAnswer($q, $answers[(int) $q['id']] ?? null);
    $item = buildReviewItem($q, $given);
    $review[$q['lang_name']][] = $item;
    $state = $given === null ? 'blank' : ($item['ok'] ? 'correct' : 'wrong');
    $row = $by_lang[$q['lang_name']] ?? ['total' => 0, 'correct' => 0, 'wrong' => 0, 'blank' => 0];
    $row['total']++;
    $row[$state]++;
    $by_lang[$q['lang_name']] = $row;

    $cid = (int) $q['chapter_id'];
    $crow = $by_chapter[$cid] ?? ['id' => $cid, 'title' => $q['chapter_title'], 'lang' => $q['lang_name'], 'lang_id' => (int) $q['language_id'],
                                  'total' => 0, 'correct' => 0, 'wrong' => 0, 'blank' => 0];
    $crow['total']++;
    $crow[$state]++;
    $by_chapter[$cid] = $crow;
}

// Konu bazında: en az bir sorusu kaçan konular, en çok kaçırılandan başlayarak (eşitlikte deneme sırası korunur)
$missed = array_values(array_filter($by_chapter, fn($c) => $c['correct'] < $c['total']));
usort($missed, fn($a, $b) => (($b['wrong'] + $b['blank']) <=> ($a['wrong'] + $a['blank'])) ?: ($b['wrong'] <=> $a['wrong']));
$clean_count = count($by_chapter) - count($missed);
$MISSED_SHOWN = 8;

// 120 soruluk denemelerde iki testin neti ve tahmini P3 (Türkçe ve Matematik = Genel Yetenek, kalanlar Genel Kültür)
$test_nets = null;
if (!$removed_count && count($questions) === array_sum(MOCK_EXAM_FULL_DIST)) {
    $test_nets = ['gy' => 0.0, 'gk' => 0.0];
    foreach ($by_chapter as $c) {
        $test_nets[in_array($c['lang_id'], [1, 2], true) ? 'gy' : 'gk'] += $c['correct'] - $c['wrong'] / 4;
    }
    $p3 = estimateKpssP3($test_nets['gy'], $test_nets['gk']);
}

$standing = mockExamStanding($pdo, $exam);
$same_questions = isOsymStyle(MOCK_EXAM_TYPES[$exam['exam_type']]['style'] ?? '');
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
        <?php if ($test_nets): ?>
            <dl class="olcu-sirasi sonuc__sira">
                <div class="olcu"><dt>Genel Yetenek neti</dt><dd><?= e(formatNet($test_nets['gy'])) ?></dd></div>
                <div class="olcu"><dt>Genel Kültür neti</dt><dd><?= e(formatNet($test_nets['gk'])) ?></dd></div>
                <?php if ($p3 !== null): ?><div class="olcu"><dt>Tahmini P3 puanı</dt><dd><?= e(formatKpssP3($p3)) ?></dd></div><?php endif; ?>
            </dl>
            <p class="soluk kucuk sonuc__sira-not">2026-KPSS Lisans ortalaması Genel Yetenekte <?= e(formatNet(KPSS_2026_STATS['gy']['mean'])) ?>, Genel Kültürde <?= e(formatNet(KPSS_2026_STATS['gk']['mean'])) ?> netti.<?php if ($p3 !== null): ?> Puan kaba bir tahmindir; <a href="sinav_rehberi.php#puan">nasıl hesaplandığını</a> rehberde görebilirsin.<?php else: ?> Bir testte 1 netin altında kalan adaya puan hesaplanmaz.<?php endif; ?></p>
        <?php endif; ?>
        <?php if ($standing['total'] > 1): ?>
            <dl class="olcu-sirasi sonuc__sira">
                <div class="olcu"><dt>Sıran</dt><dd><?= (int) $standing['rank'] ?><small> / <?= (int) $standing['total'] ?></small></dd></div>
                <?php if ($standing['percent'] !== null): ?>
                    <div class="olcu"><dt>Yüzdelik dilim</dt><dd>İlk %<?= (int) $standing['percent'] ?></dd></div>
                <?php endif; ?>
                <div class="olcu"><dt>Ortalama net</dt><dd><?= e(formatNet($standing['average'])) ?></dd></div>
            </dl>
            <p class="soluk kucuk sonuc__sira-not">Sıra, bu netin aynı deneme türünü bitiren <?= (int) $standing['total'] ?> öğrencinin en iyi netleriyle karşılaştırılmasıyla bulunur. <?= $same_questions ? 'Bu denemede herkes aynı soruları çözer.' : 'Bu denemede sorular her seferinde havuzdan rastgele seçilir, bu yüzden sıra yaklaşık bir karşılaştırmadır.' ?></p>
        <?php else: ?>
            <p class="soluk kucuk sonuc__sira-not">Bu deneme türünü şimdilik yalnızca sen bitirdin. Başkaları da çözdükçe sıran burada görünür.</p>
        <?php endif; ?>
        <div class="sonuc__eylem">
            <?php if ($pool_count > 0): ?>
                <a class="dugme dugme--ana dugme--buyuk" href="yanlislarim.php"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>Yanlışlarını çöz (<?= $pool_count ?> soru)</a>
            <?php endif; ?>
            <a class="dugme dugme--buyuk" href="deneme.php">Denemelere dön</a>
        </div>
    </section>

    <section class="bolum">
        <h2>Ders bazında</h2>
        <?php if ($removed_count): ?>
            <p class="soluk kucuk konu-analiz__giris">Bu denemenin <?= $removed_count ?> sorusu sonradan kaldırıldı. Netin değişmedi ama o sorular aşağıdaki dökümde yer almaz.</p>
        <?php endif; ?>
        <div class="tablo-sar"><table class="tablo ders-net-tablo">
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
        <h2>Konu bazında</h2>
        <?php if (!$missed): ?>
            <p class="soluk">Bu denemede soru kaçırdığın konu yok.</p>
        <?php else: ?>
            <p class="konu-analiz__giris">Soru kaçırdığın <?= count($missed) ?> konu, en çok kaçırdığından başlayarak.<?php if ($clean_count > 0): ?> <?= $clean_count ?> konuda bütün soruları doğru yaptın.<?php endif; ?></p>
            <?php
            $konu_satiri = function (array $c) {
                $kayip = $c['wrong'] + $c['blank'];
                $parca = [];
                if ($c['wrong'] > 0) { $parca[] = $c['wrong'] . ' yanlış'; }
                if ($c['blank'] > 0) { $parca[] = $c['blank'] . ' boş'; }
                $ad = '<a class="konu-analiz__ad" href="lesson.php?chapter_id=' . (int) $c['id'] . '">' . e($c['title']) . '</a>';
                return '<li><div>' . $ad . '<span class="konu-analiz__ders">' . e($c['lang']) . '</span></div>'
                    . '<div class="konu-analiz__sayi"><strong>' . (int) $c['correct'] . ' / ' . (int) $c['total'] . '</strong><span>' . e(implode(', ', $parca)) . '</span></div></li>';
            };
            ?>
            <ul class="konu-analiz">
                <?php foreach (array_slice($missed, 0, $MISSED_SHOWN) as $c): ?><?= $konu_satiri($c) ?><?php endforeach; ?>
            </ul>
            <?php if (count($missed) > $MISSED_SHOWN): ?>
                <details class="konu-analiz__diger">
                    <summary>Diğer <?= count($missed) - $MISSED_SHOWN ?> konuyu göster</summary>
                    <ul class="konu-analiz">
                        <?php foreach (array_slice($missed, $MISSED_SHOWN) as $c): ?><?= $konu_satiri($c) ?><?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
        <?php endif; ?>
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
