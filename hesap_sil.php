<?php
// Üyenin kendi hesabını kalıcı olarak silmesi (KVKK: silme hakkı).
// Hesaba bağlı kayıtlar veritabanındaki ON DELETE CASCADE kurallarıyla birlikte silinir.
require 'db.php';
require 'functions.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}
$user_id = (int) $_SESSION['user_id'];

$stmt = $pdo->prepare("SELECT id, username, password, role, avatar FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
if (!$user) {
    header('Location: logout.php');
    exit;
}

// Son yönetici kendini silemez; site yönetimsiz kalmasın.
$son_yonetici = false;
if ($user['role'] === 'admin') {
    $son_yonetici = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn() <= 1;
}

$hata = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $sifre = (string) ($_POST['password'] ?? '');
    if ($son_yonetici) {
        $hata = 'Sitedeki tek yönetici sensin. Önce başka bir yönetici ata.';
    } elseif (!password_verify($sifre, $user['password'])) {
        $hata = 'Şifre yanlış.';
    } elseif (empty($_POST['onay'])) {
        $hata = 'Devam etmek için onay kutusunu işaretle.';
    } else {
        // Yüklediği profil fotoğrafı da silinir (yalnızca uploads/ altındaki kendi dosyası)
        $avatar = (string) ($user['avatar'] ?? '');
        if ($avatar !== '' && strpos($avatar, 'uploads/') === 0 && strpos($avatar, '..') === false) {
            $yol = APP_ROOT . '/' . $avatar;
            if (is_file($yol)) {
                @unlink($yol);
            }
        }
        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$user_id]);
        $_SESSION = [];
        session_regenerate_id(true);
        flash_set('success', 'Hesabın ve verilerin silindi.');
        header('Location: welcome.php#iletisim');
        exit;
    }
}

$page_title = 'Hesabımı sil';
$extra_css = ['css/pages/belge.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <?php include __DIR__ . '/partials/head.php'; ?>
</head>
<body class="belge">
<header class="belge__ust">
    <a class="marka" href="landing.php"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
    <a class="dugme dugme--kucuk" href="profile.php">Vazgeç</a>
</header>
<main class="belge__govde">
    <h1>Hesabımı sil</h1>
    <p><strong><?= e($user['username']) ?></strong> hesabı; geçtiğin konular, test ve deneme sonuçların, XP, rozetler, arkadaşlıklar ve ödevlerinle birlikte kalıcı olarak silinir. Bu işlem geri alınamaz.</p>

    <?php if ($son_yonetici): ?>
        <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Sitedeki tek yönetici sensin. Hesabını silmeden önce Kullanıcılar sayfasından başka bir yönetici ata.</span></div>
    <?php else: ?>
        <?php if ($hata): ?>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($hata) ?></span></div>
        <?php endif; ?>
        <form method="post" class="yigin" style="margin-top: var(--b-5)">
            <?= csrf_field() ?>
            <div class="alan">
                <label for="sil-sifre">Şifren</label>
                <input class="girdi" id="sil-sifre" type="password" name="password" autocomplete="current-password" required>
            </div>
            <label class="onay"><input type="checkbox" name="onay" value="1" required> <span>Hesabımın ve verilerimin kalıcı olarak silineceğini anladım.</span></label>
            <button class="dugme dugme--sil" type="submit">Hesabımı kalıcı olarak sil</button>
        </form>
    <?php endif; ?>
</main>
</body>
</html>
