<?php
require 'db.php';
require 'functions.php';
require 'send_mail.php';
session_start();

$message = "";
$msg_type = ""; // success veya error

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $email = trim((string) ($_POST['email'] ?? ''));

    // Oturum başına kısa aralıklarla tekrar istek yapılamaz (posta bombardımanına karşı)
    $last = (int) ($_SESSION['reset_requested_at'] ?? 0);

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $message = "Geçerli bir e-posta adresi yaz.";
        $msg_type = "error";
    } elseif (time() - $last < 60) {
        $message = "Az önce bir istek gönderdin. Bir dakika sonra tekrar dene.";
        $msg_type = "error";
    } else {
        $_SESSION['reset_requested_at'] = time();
        $pdo->exec("DELETE FROM password_resets WHERE expires_at < NOW()");

        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);

        if ($stmt->fetch()) {
            $token = bin2hex(random_bytes(32));
            $pdo->prepare("DELETE FROM password_resets WHERE email = ?")->execute([$email]);
            // Veritabanında belirtecin yalnızca özeti tutulur
            $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 1 HOUR))")
                ->execute([$email, hash('sha256', $token)]);
            sendResetEmail($email, $token);
        }

        // Adres kayıtlı olsun olmasın aynı yanıt verilir
        $message = "Bu e-posta adresi sistemde kayıtlıysa sıfırlama bağlantısı gönderildi. Gelen kutunu kontrol et.";
        $msg_type = "success";
    }
}

$page_title = 'Şifremi unuttum';
$extra_css = ['css/pages/giris.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kapi">
    <section class="kapi__duvar">
        <a class="marka" href="welcome.php"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
        <div>
            <h1>Şifreni sıfırla.</h1>
            <p>Hesabına kayıtlı e-posta adresini yaz; sana bir sıfırlama bağlantısı gönderelim. Bağlantı bir saat geçerlidir.</p>
        </div>
        <p class="kapi__ek">«Elini, belini, dilini bağlı tut.»<br><span class="kucuk">Ahilik öğüdü</span></p>
    </section>
    <main class="kapi__form">
        <h2>Şifremi unuttum</h2>
        <p>Hesabına kayıtlı e-posta adresini yaz. Bağlantı bir saat geçerlidir.</p>
        <?php if ($message): ?>
            <div class="uyari <?= $msg_type === 'success' ? 'uyari--basari' : 'uyari--hata' ?>" role="<?= $msg_type === 'success' ? 'status' : 'alert' ?>"><i class="fa-solid <?= $msg_type === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i><span><?= e($message) ?></span></div>
        <?php endif; ?>
        <form method="post" action="forgot-password.php">
            <?= csrf_field() ?>
            <div class="alan">
                <label for="sifirlaEposta">E-posta</label>
                <input class="girdi" type="email" name="email" id="sifirlaEposta" autocomplete="email" required autofocus>
            </div>
            <button class="dugme dugme--ana dugme--buyuk dugme--tam" type="submit">Sıfırlama bağlantısı gönder</button>
        </form>
        <p class="kapi__alt"><a href="login.php">Giriş sayfasına dön</a></p>
    </main>
</div>
</body>
</html>
