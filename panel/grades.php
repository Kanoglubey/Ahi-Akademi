<?php
// Not çizelgesi (öğrenci × ders) + CSV dışa aktarma. Admin ve öğretmen ortak; sarmalayıcıdan çağrılır.
if (!isset($panel, $user, $pdo)) {
    http_response_code(403);
    exit;
}

$self = $panel['grades'];

// Kullanıcının görebildiği diller
$languages = panel_languages($pdo, $user);

// Aktif dil filtresi
if (isset($_GET['lang_id'])) {
    $active_lang = (int) $_GET['lang_id'];
    denyUnless(canManageLanguage($pdo, $user, $active_lang));
} else {
    $active_lang = (int) ($languages[0]['id'] ?? 0);
}

// Bu dile ait dersler
$stmt = $pdo->prepare("SELECT * FROM chapters WHERE language_id = ? ORDER BY list_order ASC, id ASC");
$stmt->execute([$active_lang]);
$chapters = $stmt->fetchAll();
$chapter_ids = array_map('intval', array_column($chapters, 'id'));

// Çizelgede yalnızca öğrenciler yer alır
$students = $pdo->query("SELECT id, username, avatar FROM users WHERE role = 'student' ORDER BY username ASC")->fetchAll();

$attempts_data = [];  // "kullanıcı_ders" => denemeler (eskiden yeniye)
$progress_data = [];  // quiz_attempts öncesi eski kayıtlar için yedek
$started_data = [];   // dersi açmış ama quiz çözmemiş
if ($chapter_ids) {
    $in = implode(',', array_fill(0, count($chapter_ids), '?'));

    $stmt = $pdo->prepare("SELECT user_id, chapter_id, score FROM quiz_attempts WHERE chapter_id IN ($in) ORDER BY created_at ASC, id ASC");
    $stmt->execute($chapter_ids);
    foreach ($stmt->fetchAll() as $a) {
        $attempts_data[$a['user_id'] . '_' . $a['chapter_id']][] = $a;
    }

    $stmt = $pdo->prepare("SELECT user_id, chapter_id, score FROM user_progress WHERE chapter_id IN ($in)");
    $stmt->execute($chapter_ids);
    foreach ($stmt->fetchAll() as $p) {
        $progress_data[$p['user_id'] . '_' . $p['chapter_id']] = $p;
    }

    $stmt = $pdo->prepare("SELECT user_id, chapter_id FROM chapter_starts WHERE chapter_id IN ($in)");
    $stmt->execute($chapter_ids);
    foreach ($stmt->fetchAll() as $s) {
        $started_data[$s['user_id'] . '_' . $s['chapter_id']] = true;
    }
}

// Bir öğrencinin bir dersteki ilk ve son puanı (yoksa null)
$scores_for = function ($user_id, $chapter_id) use ($attempts_data, $progress_data) {
    $key = $user_id . '_' . $chapter_id;
    if (!empty($attempts_data[$key])) {
        $list = $attempts_data[$key];
        return [(int) $list[0]['score'], (int) $list[count($list) - 1]['score']];
    }
    if (isset($progress_data[$key])) {
        return [(int) $progress_data[$key]['score'], (int) $progress_data[$key]['score']];
    }
    return [null, null];
};

// CSV Export
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="ogrenci_notlari.csv"');
    $output = fopen('php://output', 'w');
    fwrite($output, "\xEF\xBB\xBF"); // Excel'in Türkçe karakterleri doğru okuması için UTF-8 BOM

    $header = ['Öğrenci'];
    foreach ($chapters as $ch) {
        $header[] = panel_csv_cell($ch['title'] . ' (İlk)');
        $header[] = panel_csv_cell($ch['title'] . ' (Son)');
    }
    $header[] = 'Ortalama (İlk)';
    fputcsv($output, $header, ';', '"', '');

    foreach ($students as $stu) {
        $row = [panel_csv_cell($stu['username'])];
        $first_scores = [];
        foreach ($chapters as $ch) {
            [$first, $last] = $scores_for($stu['id'], $ch['id']);
            $row[] = $first ?? '';
            $row[] = $last ?? '';
            if ($first !== null) {
                $first_scores[] = $first;
            }
        }
        $row[] = $first_scores ? round(array_sum($first_scores) / count($first_scores), 1) : '';
        fputcsv($output, $row, ';', '"', '');
    }
    fclose($output);
    exit;
}

$page_title = 'Notlar';
$active_nav = 'grades';
$extra_css = ['css/pages/karne.css'];
$active_lang_name = '';
foreach ($languages as $l) {
    if ((int) $l['id'] === $active_lang) {
        $active_lang_name = $l['name'];
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <header class="sayfa-bas">
            <div>
                <h1>Notlar</h1>
                <p>Her hücre öğrencinin o konudaki ilk test puanıdır. Sonradan yükselttiyse son puanı yanında yazar.</p>
            </div>
            <?php if ($active_lang && $chapters && $students): ?>
            <div class="sayfa-bas__eylem">
                <a class="dugme" href="<?= e($self) ?>?lang_id=<?= $active_lang ?>&amp;export=csv"><i class="fa-solid fa-download" aria-hidden="true"></i><?= e($active_lang_name) ?> notlarını CSV indir</a>
            </div>
            <?php endif; ?>
        </header>

        <?= panel_flash_render() ?>

        <?php if (count($languages) > 1): ?>
        <nav class="haplar" aria-label="Ders">
            <?php foreach ($languages as $lang): ?>
            <a class="hap" href="<?= e($self) ?>?lang_id=<?= (int) $lang['id'] ?>"<?= (int) $lang['id'] === $active_lang ? ' aria-current="true"' : '' ?>>
                <i class="<?= e(panel_icon_class($lang['icon_class'])) ?>" aria-hidden="true"></i><?= e($lang['name']) ?>
            </a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php if (empty($languages)): ?>
        <div class="bos">
            <h3>Sana atanmış ders yok</h3>
            <p>Notları görebilmen için yöneticinin sana bir ders ataması gerekir.</p>
        </div>
        <?php elseif (empty($chapters)): ?>
        <div class="bos">
            <h3><?= e($active_lang_name) ?> dersinde henüz konu yok</h3>
            <p>Not çizelgesi konular eklendikçe oluşur.</p>
            <a class="dugme" href="<?= e($panel['chapters']) ?>">Konulara git</a>
        </div>
        <?php elseif (empty($students)): ?>
        <div class="bos">
            <h3>Henüz öğrenci yok</h3>
            <p>Öğrenciler kayıt olup konu testi çözdükçe burada görünür.</p>
        </div>
        <?php else: ?>
        <ul class="karne-aciklama" aria-label="Gösterim">
            <li><span class="not not--gecti"><i class="fa-solid fa-check" aria-hidden="true"></i>85</span> Geçti (<?= PASS_SCORE ?> ve üstü)</li>
            <li><span class="not not--kaldi"><i class="fa-solid fa-xmark" aria-hidden="true"></i>40</span> Kaldı</li>
            <li><span class="not not--basladi">Başladı</span> Konuyu açtı, testi çözmedi</li>
            <li><span class="not not--yok">—</span> Konuya başlamadı</li>
        </ul>

        <div class="tablo-sar"><table class="tablo tablo--yapisik karne">
            <caption class="gorunmez"><?= e($active_lang_name) ?> konuları için öğrenci notları</caption>
            <thead>
                <tr>
                    <th scope="col">Öğrenci</th>
                    <?php foreach ($chapters as $ch): ?>
                    <th scope="col">
                        <span class="karne__sira"><?= (int) $ch['list_order'] ?>. konu</span>
                        <abbr class="karne__ders" title="<?= e($ch['title']) ?>"><?= e($ch['title']) ?></abbr>
                    </th>
                    <?php endforeach; ?>
                    <th scope="col">Ortalama</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($students as $stu): ?>
                <?php
                $first_scores = [];
                $detail_url = $panel['student_detail'] . '?user_id=' . (int) $stu['id'] . '&lang_id=' . $active_lang;
                ?>
                <tr>
                    <th scope="row">
                        <a class="karne__ogrenci" href="<?= e($detail_url) ?>">
                            <img class="avatar avatar--kucuk" src="<?= getAvatar($stu['avatar'], $stu['username']) ?>" alt=""><span class="karne__ad" title="<?= e($stu['username']) ?>"><?= e($stu['username']) ?></span>
                        </a>
                    </th>
                    <?php foreach ($chapters as $ch): ?>
                    <?php
                    [$first_score, $last_score] = $scores_for($stu['id'], $ch['id']);
                    if ($first_score !== null) {
                        $first_scores[] = $first_score;
                    }
                    ?>
                    <td>
                        <?php if ($first_score !== null): [$st, $st_text] = panel_score_status($first_score); ?>
                        <span class="karne__hucre">
                            <span class="not not--<?= $st ?>"><i class="fa-solid <?= $st === 'gecti' ? 'fa-check' : 'fa-xmark' ?>" aria-hidden="true"></i><?= $first_score ?><span class="gorunmez">, <?= $st_text ?></span></span>
                            <?php if ($last_score !== $first_score): ?>
                            <span class="karne__son sayi"><span aria-hidden="true">→</span><span class="gorunmez">son puan</span> <?= $last_score ?></span>
                            <?php endif; ?>
                        </span>
                        <?php elseif (isset($started_data[$stu['id'] . '_' . $ch['id']])): ?>
                        <span class="not not--basladi">Başladı</span>
                        <?php else: ?>
                        <span class="not not--yok"><span aria-hidden="true">—</span><span class="gorunmez">Başlamadı</span></span>
                        <?php endif; ?>
                    </td>
                    <?php endforeach; ?>
                    <td class="karne__ort sayi">
                        <?php if ($first_scores): ?>
                        <?= round(array_sum($first_scores) / count($first_scores), 1) ?>
                        <?php else: ?>
                        <span class="not not--yok"><span aria-hidden="true">—</span><span class="gorunmez">Not yok</span></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <?php endif; ?>
    </div></main>
</div>
</body>
</html>
