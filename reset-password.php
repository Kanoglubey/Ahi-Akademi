<?php
require 'db.php';
require 'functions.php';
$msg = "";
$msg_type = "";

$token = isset($_GET['token']) && is_string($_GET['token']) ? $_GET['token'] : '';
if ($token === '') {
    header("Location: login.php");
    exit;
}

$pdo->exec("DELETE FROM password_resets WHERE expires_at < NOW()");

// Belirteç veritabanında özet olarak durur; süresi dolmuşlar yukarıda silindi.
$stmt = $pdo->prepare("SELECT email FROM password_resets WHERE token = ? AND expires_at > NOW()");
$stmt->execute([hash('sha256', $token)]);
$resetInfo = $stmt->fetch();
$invalid_link = ($resetInfo === false);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$invalid_link) {
    csrf_verify();
    $pass = (string) ($_POST['new_pass'] ?? '');
    $pass2 = (string) ($_POST['confirm_pass'] ?? '');

    if ($err = validatePassword($pass)) {
        $msg = $err;
        $msg_type = "error";
    } elseif ($pass !== $pass2) {
        $msg = "Şifreler eşleşmiyor. İkisine de aynı şifreyi yaz.";
        $msg_type = "error";
    } else {
        $email = $resetInfo['email'];
        $pdo->prepare("UPDATE users SET password = ?, session_version = session_version + 1 WHERE email = ?")
            ->execute([password_hash($pass, PASSWORD_DEFAULT), $email]);
        $pdo->prepare("DELETE la FROM login_attempts la JOIN users u ON u.username = la.username WHERE u.email = ?")->execute([$email]);
        $pdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]);
        header("Location: login.php?reset=success");
        exit;
    }
}

$page_title = 'Yeni şifre belirle';
$extra_css = ['css/pages/giris.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?>
<meta name="referrer" content="no-referrer"></head>
<body>
<button class="tema-dugme tema-dugme--sabit" type="button" data-tema-dugme aria-label="Koyu görünüme geç"><i class="fa-solid fa-moon tema-ikon--acik" aria-hidden="true"></i><i class="fa-solid fa-sun tema-ikon--koyu" aria-hidden="true"></i></button>
<div class="kapi">
    <section class="kapi__duvar">
        <a class="marka" href="welcome.php"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
        <div>
            <h1>Yeni şifreni belirle.</h1>
            <p>Yeni şifren en az <?= PASSWORD_MIN_LENGTH ?> karakter olmalı. Kaydedince giriş sayfasına dönersin.</p>
        </div>
        <p class="kapi__ek">«Elini, belini, dilini bağlı tut.»<br><span class="kucuk">Ahilik öğüdü</span></p>
    </section>
    <main class="kapi__form">
        <?php if ($invalid_link): ?>
            <h2>Bağlantı geçersiz</h2>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Bu bağlantı geçersiz, kullanılmış ya da süresi dolmuş. Yeni bir bağlantı iste.</span></div>
            <a class="dugme dugme--ana dugme--buyuk dugme--tam" href="forgot-password.php">Yeni bağlantı iste</a>
            <p class="kapi__alt"><a href="login.php">Giriş sayfasına dön</a></p>
        <?php else: ?>
            <h2>Yeni şifre belirle</h2>
            <p>Şifreni iki kez yaz.</p>
            <?php if ($msg): ?>
                <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($msg) ?></span></div>
            <?php endif; ?>
            <form method="post" action="reset-password.php?token=<?= e(urlencode($token)) ?>">
                <?= csrf_field() ?>
                <div class="alan">
                    <label for="yeniSifre">Yeni şifre</label>
                    <div class="sifre-alan">
                        <input class="girdi" type="password" name="new_pass" id="yeniSifre" minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" aria-describedby="yeniSifreIpucu" required autofocus>
                        <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                    <span class="alan__ipucu" id="yeniSifreIpucu">En az <?= PASSWORD_MIN_LENGTH ?> karakter.</span>
                </div>
                <div class="alan">
                    <label for="yeniSifre2">Yeni şifre (tekrar)</label>
                    <div class="sifre-alan">
                        <input class="girdi" type="password" name="confirm_pass" id="yeniSifre2" minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
                        <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                </div>
                <button class="dugme dugme--ana dugme--buyuk dugme--tam" type="submit">Şifreyi kaydet</button>
            </form>
            <p class="kapi__alt"><a href="login.php">Giriş sayfasına dön</a></p>
        <?php endif; ?>
    </main>
</div>
</body>
</html>
