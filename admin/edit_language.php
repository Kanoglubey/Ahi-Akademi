<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';
session_start();

// Sadece Admin Kontrolü
$user = requireRole($pdo, ['admin']);

$id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM languages WHERE id = ?");
$stmt->execute([$id]);
$lang = $stmt->fetch();
if (!$lang) {
    panel_redirect('admin.php', 'error', 'Ders bulunamadı; daha önce silinmiş olabilir.');
}
$self = 'edit_language.php?id=' . $id;

// GÜNCELLEME İŞLEMİ
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $name = panel_post_str('name');
    $icon = panel_post_str('icon');
    $desc = panel_post_str('description');
    $long_desc = isset($_POST['long_description']) && is_string($_POST['long_description']) ? $_POST['long_description'] : ''; // HTML izin ver

    if ($name === '' || mb_strlen($name) > 50) {
        panel_redirect($self, 'error', 'Ders adını yaz (en fazla 50 karakter).');
    }
    if (panel_icon_class($icon, '') === '' || !preg_match('/\bfa-[a-z0-9-]+/', $icon)) {
        panel_redirect($self, 'error', 'Simge için bir Font Awesome sınıfı yaz. Örnek: fa-solid fa-landmark');
    }
    if ($desc === '') {
        panel_redirect($self, 'error', 'Kısa açıklamayı yaz.');
    }

    // Kısa ad (slug) bilerek değiştirilmez: rozetler ve bağlantılar ona bağlıdır.
    // Renk ve tanıtım sütunları formda yoktur; kayıttaki değerleri korunur.
    $stmt = $pdo->prepare("UPDATE languages SET name=?, icon=?, icon_class=?, description=?, long_description=? WHERE id=?");
    $stmt->execute([$name, $icon, $icon, $desc, $long_desc, $id]);
    panel_redirect($self, 'success', 'Ders kaydedildi.');
}

$page_title = 'Dersi düzenle: ' . $lang['name'];
$active_nav = 'dashboard';
$extra_css = ['css/pages/yonetim.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik icerik--dar"><div class="icerik__sinir">
        <a class="geri" href="admin.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Genel bakışa dön</a>
        <header class="sayfa-bas">
            <div>
                <h1>Dersi düzenle: <?= e($lang['name']) ?></h1>
                <p>Adı değiştirmek dersin bağlantı adresini değiştirmez; rozetler ve eski bağlantılar çalışmaya devam eder.</p>
            </div>
            <div class="sayfa-bas__eylem">
                <a class="dugme" href="admin_chapters.php#dil-<?= $id ?>"><i class="fa-solid fa-book-open" aria-hidden="true"></i>Dersin konuları</a>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <form method="post" class="pano">
            <?= csrf_field() ?>
            <div class="form-izgara">
                <div class="alan">
                    <label for="dilAd">Ders adı</label>
                    <input class="girdi" type="text" id="dilAd" name="name" maxlength="50" value="<?= e($lang['name']) ?>" required>
                </div>
                <div class="alan">
                    <label for="dilSimge">Simge sınıfı</label>
                    <div class="simge-alan">
                        <input class="girdi" type="text" id="dilSimge" name="icon" maxlength="50" value="<?= e($lang['icon']) ?>" required aria-describedby="dilSimgeIpucu" data-simge-girdi="dilSimgeOnizleme">
                        <span class="sirala__simge" aria-hidden="true"><i id="dilSimgeOnizleme" class="<?= e(panel_icon_class($lang['icon'])) ?>"></i></span>
                    </div>
                    <span class="alan__ipucu" id="dilSimgeIpucu">Font Awesome sınıfı. Örnek: fa-solid fa-landmark</span>
                </div>
            </div>

            <div class="alan">
                <label for="dilKisa">Kısa açıklama</label>
                <input class="girdi" type="text" id="dilKisa" name="description" value="<?= e($lang['description']) ?>" required aria-describedby="dilKisaIpucu">
                <span class="alan__ipucu" id="dilKisaIpucu">Ders listesindeki kartta görünür. Bir cümle yeter.</span>
            </div>

            <div class="alan">
                <label for="dilUzun">Uzun açıklama (HTML)</label>
                <textarea class="metin" id="dilUzun" name="long_description" rows="8" aria-describedby="dilUzunIpucu"><?= e($lang['long_description']) ?></textarea>
                <span class="alan__ipucu" id="dilUzunIpucu">Dersin konu listesinin üstünde gösterilir: kaç soru geldiği, hangi konuların ağırlıklı olduğu gibi.</span>
            </div>

            <div class="form-eylem">
                <button class="dugme dugme--ana" type="submit" name="update_language" value="1">Değişiklikleri kaydet</button>
                <a class="dugme" href="admin.php">Vazgeç</a>
            </div>
        </form>
    </div></main>
</div>
<?= panel_script('admin/yonetim.js') ?>
</body>
</html>
