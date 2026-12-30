<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';

// Site ayarları: yalnız yönetici
$user = requireRole($pdo, ['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $exam_name = isset($_POST['exam_name']) && is_string($_POST['exam_name']) ? trim($_POST['exam_name']) : '';
    $exam_date = isset($_POST['exam_date']) && is_string($_POST['exam_date']) ? trim($_POST['exam_date']) : '';

    if ($exam_name === '' || mb_strlen($exam_name) > 60) {
        panel_redirect('ayarlar.php', 'error', 'Sınav adını yaz (en çok 60 karakter).');
    }
    if ($exam_date !== '') {
        $ok = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $exam_date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && (int) $m[1] >= 2000 && (int) $m[1] <= 2100;
        if (!$ok) {
            panel_redirect('ayarlar.php', 'error', 'Sınav tarihi geçerli değil. Takvimden bir gün seç ya da alanı boş bırak.');
        }
    }

    siteSettingSet($pdo, 'exam_name', $exam_name);
    siteSettingSet($pdo, 'exam_date', $exam_date);
    panel_redirect('ayarlar.php', 'success', $exam_date === '' ? 'Ayarlar kaydedildi. Tarih boş olduğu için geri sayım gösterilmez.' : 'Ayarlar kaydedildi.');
}

$exam_name = siteSettingGet($pdo, 'exam_name', 'KPSS Lisans');
$exam_date = siteSettingGet($pdo, 'exam_date', '');
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $exam_date)) {
    $exam_date = '';
}
// Kalan gün: bugün dahil değil, sınav günü 0
$days_left = $exam_date !== '' ? (int) floor((strtotime($exam_date) - strtotime(date('Y-m-d'))) / 86400) : null;

$page_title = 'Ayarlar';
$active_nav = 'settings';
$extra_css = ['css/pages/yonetim.css', 'css/pages/yonetim-ek.css'];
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
                <h1>Ayarlar</h1>
                <p>Öğrencinin hazırlandığı sınavın adı ve tarihi.</p>
            </div>
        </header>

        <?= panel_flash_render() ?>
        <?php if ($days_left !== null && $days_left < 0): ?>
        <div class="uyari uyari--bilgi" role="status">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span>Kayıtlı sınav tarihi geçti. Yeni tarihi gir ya da alanı boşalt.</span>
        </div>
        <?php endif; ?>

        <section class="pano">
            <div class="pano__bas"><h2>Sınav</h2></div>
            <form method="post">
                <?= csrf_field() ?>
                <div class="form-izgara">
                <div class="alan">
                    <label for="sinavAd">Sınav adı</label>
                    <input class="girdi" type="text" id="sinavAd" name="exam_name" maxlength="60" required value="<?= e($exam_name) ?>" aria-describedby="sinavAdIpucu">
                    <span class="alan__ipucu" id="sinavAdIpucu">Örnek: KPSS Lisans. En çok 60 karakter.</span>
                </div>
                <div class="alan">
                    <label for="sinavTarih">Sınav tarihi</label>
                    <input class="girdi" type="date" id="sinavTarih" name="exam_date" min="2000-01-01" max="2100-12-31" value="<?= e($exam_date) ?>" aria-describedby="sinavTarihIpucu">
                    <span class="alan__ipucu" id="sinavTarihIpucu">Tarih girilirse öğrencinin ana sayfasında geri sayım görünür. Boş bırakabilirsin.<?php if ($days_left !== null && $days_left >= 0): ?> Şu an: <?= $days_left === 0 ? 'sınav bugün' : 'sınava ' . $days_left . ' gün var' ?>.<?php endif; ?></span>
                </div>
                </div>
                <div class="form-eylem">
                    <button class="dugme dugme--ana" type="submit">Ayarları kaydet</button>
                </div>
            </form>
        </section>
    </div></main>
</div>
</body>
</html>
