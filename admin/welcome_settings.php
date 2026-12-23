<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';
session_start();

// Sadece Admin Kontrolü
$user = requireRole($pdo, ['admin']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // 1. AYARLARI GÜNCELLE
    if (isset($_POST['update_settings'])) {
        $settings = [
            'hero_subtitle' => panel_post_str('hero_subtitle'),
            'cta_primary' => panel_post_str('cta_primary', 60),
            'cta_secondary' => panel_post_str('cta_secondary', 60),
        ];
        foreach ($settings as $key => $val) {
            if ($val === '') {
                panel_redirect('welcome_settings.php', 'error', 'Üç metin alanını da doldur.');
            }
        }
        $stmt = $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach ($settings as $key => $val) {
            $stmt->execute([$key, $val]);
        }
        panel_redirect('welcome_settings.php', 'success', 'Metinler kaydedildi.');
    }

    // 2. RESİM YÜKLE
    if (isset($_POST['upload_showcase'])) {
        if (!isset($_FILES['showcase_image']) || !is_array($_FILES['showcase_image']) || is_array($_FILES['showcase_image']['name'])) {
            panel_redirect('welcome_settings.php', 'error', 'Bir görsel seç; dosya 5 MB sınırını aşmasın.');
        }
        $res = safe_upload($_FILES['showcase_image'], 'uploads', ['jpg', 'jpeg', 'png', 'gif', 'webp'], 5 * 1048576, 'showcase');
        if (!$res['ok']) {
            panel_redirect('welcome_settings.php', 'error', $res['error'] . ' (JPG, PNG, GIF, WEBP · en fazla 5 MB)');
        }
        $pdo->prepare("INSERT INTO showcase_images (image_path, title) VALUES (?, ?)")
            ->execute([$res['path'], panel_post_str('image_title', 100)]);
        panel_redirect('welcome_settings.php', 'success', 'Görsel vitrine eklendi.');
    }

    // 3. RESİM SİL
    if (isset($_POST['delete_img'])) {
        $img_id = (int) $_POST['delete_img'];
        $stmt = $pdo->prepare("SELECT image_path FROM showcase_images WHERE id = ?");
        $stmt->execute([$img_id]);
        $img = $stmt->fetch();
        if (!$img) {
            panel_redirect('welcome_settings.php', 'error', 'Görsel bulunamadı; daha önce silinmiş olabilir.');
        }
        delete_upload($img['image_path']);
        $pdo->prepare("DELETE FROM showcase_images WHERE id = ?")->execute([$img_id]);
        panel_redirect('welcome_settings.php', 'success', 'Görsel silindi.');
    }

    panel_redirect('welcome_settings.php');
}

// MEVCUT VERİLERİ ÇEK
$settings_raw = $pdo->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR);

// Varsayılanlar (welcome.php ile aynı)
$hero_subtitle = trim($settings_raw['hero_subtitle'] ?? '') ?: 'Ahi Akademi, KPSS Genel Yetenek ve Genel Kültür için bir hazırlık okulu. Konuyu oku, örneği çöz, testi geç; sıradaki konu o zaman açılır.';
$cta_primary = trim($settings_raw['cta_primary'] ?? '') ?: 'Kayıt ol';
$cta_secondary = trim($settings_raw['cta_secondary'] ?? '') ?: 'Giriş yap';

// Resimleri Çek
$images = $pdo->query("SELECT * FROM showcase_images ORDER BY id DESC")->fetchAll();

$page_title = 'Karşılama sayfası';
$active_nav = 'showcase';
$extra_css = ['css/pages/yonetim.css'];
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
                <h1>Karşılama sayfası</h1>
                <p>Giriş yapmamış ziyaretçinin gördüğü ilk sayfanın metinleri ve vitrin görseli.</p>
            </div>
            <div class="sayfa-bas__eylem">
                <a class="dugme" href="<?= e(app_path('welcome.php')) ?>" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>Sayfayı yeni sekmede aç</a>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <div class="izgara izgara--2">
            <section class="pano">
                <div class="pano__bas"><h2>Metinler</h2></div>
                <form method="post">
                    <?= csrf_field() ?>
                    <input type="hidden" name="update_settings" value="1">
                    <div class="alan">
                        <label for="kAlt">Tanıtım cümlesi</label>
                        <textarea class="metin" id="kAlt" name="hero_subtitle" rows="4" required aria-describedby="kAltIpucu"><?= e($hero_subtitle) ?></textarea>
                        <span class="alan__ipucu" id="kAltIpucu">Büyük başlığın altındaki cümle. Başlık sabittir; buradan değişmez.</span>
                    </div>
                    <div class="form-izgara">
                        <div class="alan">
                            <label for="kDugme1">Kayıt düğmesi</label>
                            <input class="girdi" type="text" id="kDugme1" name="cta_primary" maxlength="60" value="<?= e($cta_primary) ?>" required>
                        </div>
                        <div class="alan">
                            <label for="kDugme2">Giriş bağlantısı</label>
                            <input class="girdi" type="text" id="kDugme2" name="cta_secondary" maxlength="60" value="<?= e($cta_secondary) ?>" required>
                        </div>
                    </div>
                    <div class="form-eylem"><button class="dugme dugme--ana" type="submit">Metinleri kaydet</button></div>
                </form>
            </section>

            <section class="pano">
                <div class="pano__bas"><h2>Vitrin görseli</h2><span class="soluk kucuk"><?= count($images) ?> görsel</span></div>
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="alan">
                        <label for="vDosya">Yeni görsel</label>
                        <input class="girdi" type="file" id="vDosya" name="showcase_image" accept=".jpg,.jpeg,.png,.gif,.webp" required aria-describedby="vDosyaIpucu">
                        <span class="alan__ipucu" id="vDosyaIpucu">JPG, PNG, GIF ya da WEBP; en fazla 5 MB. Sayfada yalnızca en son yüklenen görsel gösterilir.</span>
                    </div>
                    <div class="alan">
                        <label for="vBaslik">Görsel başlığı (isteğe bağlı)</label>
                        <input class="girdi" type="text" id="vBaslik" name="image_title" maxlength="100">
                    </div>
                    <div class="form-eylem"><button class="dugme" type="submit" name="upload_showcase" value="1"><i class="fa-solid fa-upload" aria-hidden="true"></i>Görseli yükle</button></div>
                </form>
                <hr>
                <?php if ($images): ?>
                <ul class="liste">
                    <?php foreach ($images as $img): ?>
                    <li class="liste__satir vitrin-satir">
                        <img src="<?= e(app_path($img['image_path'])) ?>" alt="">
                        <div class="liste__govde"><strong><?= trim((string) $img['title']) !== '' ? e($img['title']) : 'Başlıksız görsel' ?></strong></div>
                        <form method="post" class="satir-form" data-onay="Bu görsel vitrinden kaldırılıp silinecek. Silinsin mi?">
                            <?= csrf_field() ?>
                            <button class="dugme dugme--kucuk dugme--sil" type="submit" name="delete_img" value="<?= (int) $img['id'] ?>">Sil</button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="soluk">Vitrinde görsel yok. Yukarıdan ilk görseli yükle.</p>
                <?php endif; ?>
            </section>
        </div>

        <section class="bolum">
            <div class="bolum__bas"><h2>Önizleme</h2><span class="soluk kucuk">Kayıtlı hali gösterir; kaydettikten sonra yenilenir.</span></div>
            <iframe class="onizleme-cerceve" src="<?= e(app_path('welcome.php')) ?>" title="Karşılama sayfası önizlemesi" loading="lazy"></iframe>
        </section>
    </div></main>
</div>
</body>
</html>
