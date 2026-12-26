<?php
// Öğrencinin sınav geçmişi ve ortalamaları. Admin ve öğretmen ortak; sarmalayıcıdan çağrılır.
if (!isset($panel, $user, $pdo)) {
    http_response_code(403);
    exit;
}

$is_admin = $user['role'] === 'admin';
$target_user_id = (int) ($_GET['user_id'] ?? 0);
$lang_id = (int) ($_GET['lang_id'] ?? 0);
if ($lang_id) {
    denyUnless(canManageLanguage($pdo, $user, $lang_id));
}

// Öğrenci bilgisi
$stmt = $pdo->prepare("SELECT id, username, email, avatar, role, created_at FROM users WHERE id = ?");
$stmt->execute([$target_user_id]);
$student = $stmt->fetch();
if (!$student) {
    panel_redirect($panel['grades'], 'error', 'Kullanıcı bulunamadı.');
}
// Öğretmen yalnızca öğrencilerin kaydını açabilir
denyUnless($is_admin || $student['role'] === 'student');

// Öğretmen yalnızca kendi dillerindeki denemeleri görür
$allowed_langs = manageableLanguageIds($pdo, $user);
$lang_filter = '';
$lang_params = [];
if ($allowed_langs !== null) {
    if ($allowed_langs) {
        $lang_filter = ' AND c.language_id IN (' . implode(',', array_fill(0, count($allowed_langs), '?')) . ')';
        $lang_params = $allowed_langs;
    } else {
        $lang_filter = ' AND 1 = 0';
    }
}

// Tüm denemeler (yeniden eskiye)
$stmt = $pdo->prepare("SELECT qa.*, c.title as chapter_title, c.language_id, l.name as lang_name, l.color_primary as lang_color
    FROM quiz_attempts qa
    JOIN chapters c ON qa.chapter_id = c.id
    JOIN languages l ON c.language_id = l.id
    WHERE qa.user_id = ?" . $lang_filter . "
    ORDER BY qa.created_at DESC, qa.id DESC");
$stmt->execute(array_merge([$target_user_id], $lang_params));
$attempts = $stmt->fetchAll();

// Dil bazlı ortalamalar: her dersin ilk (en eski) denemesi. Not çizelgesiyle aynı kural.
$first_by_chapter = [];
foreach ($attempts as $a) {
    $first_by_chapter[$a['chapter_id']] = $a; // liste yeniden eskiye olduğu için son yazılan en eskisidir
}
$lang_avgs = [];
foreach ($first_by_chapter as $fa) {
    $lid = $fa['language_id'];
    $lang_avgs[$lid]['name'] = $fa['lang_name'];
    $lang_avgs[$lid]['scores'][] = (int) $fa['score'];
}

// quiz_attempts öncesi eski kayıtlar için yedek: user_progress
if (empty($attempts)) {
    $stmt = $pdo->prepare("SELECT up.score, c.language_id, l.name as lang_name, l.color_primary as lang_color
        FROM user_progress up
        JOIN chapters c ON up.chapter_id = c.id
        JOIN languages l ON c.language_id = l.id
        WHERE up.user_id = ?" . $lang_filter);
    $stmt->execute(array_merge([$target_user_id], $lang_params));
    foreach ($stmt->fetchAll() as $p) {
        $lid = $p['language_id'];
        $lang_avgs[$lid]['name'] = $p['lang_name'];
        $lang_avgs[$lid]['scores'][] = (int) $p['score'];
    }
}

// Genel ortalama
$all_first_scores = [];
foreach ($lang_avgs as $la) {
    $all_first_scores = array_merge($all_first_scores, $la['scores']);
}
$general_avg = $all_first_scores ? round(array_sum($all_first_scores) / count($all_first_scores), 1) : 0;
$total_exams = count($attempts);
$total_chapters_done = count($first_by_chapter);

// Chart.js verileri: Son 20 deneme (kronolojik)
$chart_labels = [];
$chart_scores = [];
foreach (array_reverse(array_slice($attempts, 0, 20)) as $ca) {
    $chart_labels[] = $ca['chapter_title'] . ' · ' . (int) $ca['attempt_number'] . '. deneme';
    $chart_scores[] = (int) $ca['score'];
}
$chart = ['tur' => 'cizgi', 'renk' => 'kobalt', 'ad' => 'Puan', 'ust' => 100, 'etiketler' => range(1, max(1, count($chart_scores))), 'ipucu' => $chart_labels, 'veri' => $chart_scores];
$back_url = $panel['grades'] . ($lang_id ? '?lang_id=' . $lang_id : '');

$page_title = $student['username'] . ' notları';
$active_nav = 'grades';
$extra_css = ['css/pages/karne.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <a class="geri" href="<?= e($back_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Notlara dön</a>
        <header class="sayfa-bas">
            <div class="ogrenci-bas">
                <img class="avatar avatar--buyuk" src="<?= getAvatar($student['avatar'], $student['username']) ?>" alt="">
                <div>
                    <h1><?= e($student['username']) ?></h1>
                    <p><?php if ($is_admin): ?><?= e($student['email']) ?> · <?php endif; ?><?= e(panel_date($student['created_at'])) ?> tarihinde kayıt oldu</p>
                </div>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <section class="pano">
            <dl class="olcu-sirasi">
                <div class="olcu"><dt>İlk test ortalaması</dt><dd><?= $all_first_scores ? $general_avg : '—' ?></dd></div>
                <div class="olcu"><dt>Testini çözdüğü konu</dt><dd><?= $total_chapters_done ?></dd></div>
                <div class="olcu"><dt>Toplam deneme</dt><dd><?= $total_exams ?></dd></div>
            </dl>
        </section>

        <section class="bolum izgara izgara--yan">
            <div class="pano">
                <div class="pano__bas"><h2>Gelişim</h2><span class="soluk kucuk">Son <?= count($chart_scores) ?: 20 ?> deneme, eskiden yeniye</span></div>
                <?php if ($chart_scores): ?>
                <div class="grafik">
                    <canvas data-grafik="<?= e(json_encode($chart, JSON_UNESCAPED_UNICODE)) ?>" role="img"
                        aria-label="Son <?= count($chart_scores) ?> denemenin puanları: <?= e(implode(', ', $chart_scores)) ?>"></canvas>
                </div>
                <?php else: ?>
                <p class="soluk">Henüz test çözmedi; ilk denemeden sonra grafik burada oluşur.</p>
                <?php endif; ?>
            </div>
            <div class="pano">
                <div class="pano__bas"><h2>Ders ortalamaları</h2><span class="soluk kucuk">İlk test puanlarıyla</span></div>
                <?php if ($lang_avgs): ?>
                <ul class="liste">
                    <?php foreach ($lang_avgs as $la): ?>
                    <?php $avg = round(array_sum($la['scores']) / count($la['scores']), 1); [$st, $st_text] = panel_score_status($avg); ?>
                    <li class="liste__satir">
                        <div class="liste__govde"><strong><?= e($la['name']) ?></strong><span><?= count($la['scores']) ?> konu</span></div>
                        <span class="not not--<?= $st ?>"><i class="fa-solid <?= $st === 'gecti' ? 'fa-check' : 'fa-xmark' ?>" aria-hidden="true"></i><?= $avg ?><span class="gorunmez">, <?= $st_text ?></span></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="soluk">Henüz not yok.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="bolum">
            <div class="bolum__bas"><h2>Test geçmişi</h2><span class="soluk kucuk">Yeniden eskiye</span></div>
            <?php if ($attempts): ?>
            <div class="tablo-sar"><table class="tablo test-tablo">
                <thead><tr><th>Konu</th><th>Ders</th><th>Deneme</th><th>Puan</th><th class="sag">Doğru</th><th>Tarih</th></tr></thead>
                <tbody>
                    <?php foreach ($attempts as $a): [$st, $st_text] = panel_score_status((int) $a['score']); ?>
                    <tr>
                        <td><?= e($a['chapter_title']) ?></td>
                        <td><?= e($a['lang_name']) ?></td>
                        <td class="tek-satir"><?= (int) $a['attempt_number'] ?>. deneme<?php if ($a['is_first_attempt']): ?> <span class="etiketcik">İlk</span><?php endif; ?></td>
                        <td class="tek-satir"><span class="not not--<?= $st ?>"><i class="fa-solid <?= $st === 'gecti' ? 'fa-check' : 'fa-xmark' ?>" aria-hidden="true"></i><?= (int) $a['score'] ?></span> <span class="soluk kucuk"><?= $st_text ?></span></td>
                        <td class="sag sayi"><?= (int) $a['correct_count'] ?> / <?= (int) $a['total_questions'] ?></td>
                        <td class="tek-satir"><?= e(panel_date($a['created_at'], true)) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php else: ?>
            <div class="bos">
                <h3>Henüz test çözmedi</h3>
                <p>Öğrenci bir konunun testini çözdüğünde denemeleri burada listelenir.</p>
                <a class="dugme" href="<?= e($back_url) ?>">Notlara dön</a>
            </div>
            <?php endif; ?>
        </section>
    </div></main>
</div>
<?php if ($chart_scores): ?>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
<?= panel_script('panel/grafik.js') ?>
<?php endif; ?>
</body>
</html>
