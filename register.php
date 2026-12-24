<?php
require 'db.php';
require 'functions.php';
$error = "";
$full_name = $username = $email = '';

// Giriş yapmış kullanıcı kayıt formunu görmez
if (isset($_SESSION['user_id']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: login.php");
    exit;
}

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $full_name = trim((string) ($_POST['full_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $password_confirm = (string) ($_POST['password_confirm'] ?? '');

    if (!csrf_check()) {
        http_response_code(403);
        $error = "Sayfa uzun süre açık kaldığı için oturum yenilendi. Lütfen tekrar dene.";
    } elseif ($full_name === '' || mb_strlen($full_name) > 100) {
        $error = "Ad soyad gerekli (en fazla 100 karakter).";
    } elseif ($msg = validateUsername($username)) {
        $error = $msg;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
        $error = "Geçerli bir e-posta adresi girin.";
    } elseif ($msg = validatePassword($password)) {
        $error = $msg;
    } elseif ($password !== $password_confirm) {
        $error = "Şifreler eşleşmiyor. İkisine de aynı şifreyi yaz.";
    } else {
        $check = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $check->execute([$username, $email]);

        if ($check->fetch()) {
            $error = "Bu kullanıcı adı veya e-posta zaten kullanımda. Başka bir tane dene ya da giriş yap.";
        } else {
            try {
                // Herkes öğrenci olarak kaydolur; yönetici ve öğretmenleri yönetici atar.
                $stmt = $pdo->prepare("INSERT INTO users (username, email, password, full_name, role) VALUES (?, ?, ?, ?, 'student')");
                $stmt->execute([$username, $email, password_hash($password, PASSWORD_DEFAULT), $full_name]);
                header("Location: login.php?registered=1");
                exit;
            } catch (PDOException $e) {
                error_log('Kayıt hatası: ' . $e->getMessage());
                // Aynı anda gelen ikinci kayıt benzersiz anahtara takılır
                $error = ($e->getCode() === '23000')
                    ? "Bu kullanıcı adı veya e-posta zaten kullanımda. Başka bir tane dene ya da giriş yap."
                    : "Kayıt tamamlanamadı. Biraz sonra tekrar dene.";
            }
        }
    }
}

$page_title = 'Kayıt ol';
$extra_css = ['css/pages/giris.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<button class="tema-dugme tema-dugme--sabit" type="button" data-tema-dugme aria-label="Koyu görünüme geç"><i class="fa-solid fa-moon tema-ikon--acik" aria-hidden="true"></i><i class="fa-solid fa-sun tema-ikon--koyu" aria-hidden="true"></i></button>
<div class="kapi">
    <section class="kapi__duvar">
        <a class="marka" href="welcome.php"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
        <div>
            <h1>Hadi başlayalım!</h1>
            <p>Bir dakikada hesabını aç, ilk konunu bugün bitir.</p>
        </div>
        <p class="kapi__ek">«Elini, belini, dilini bağlı tut.»<br><span class="kucuk">Ahilik öğüdü</span></p>
    </section>
    <main class="kapi__form">
        <h2>Kayıt ol</h2>
        <p>Hesap ücretsiz; öğrenci olarak açılır.</p>
        <?php if ($error): ?>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($error) ?></span></div>
        <?php endif; ?>
        <form method="post" action="register.php">
            <?= csrf_field() ?>
            <div class="alan">
                <label for="kayitAd">Ad soyad</label>
                <input class="girdi" type="text" name="full_name" id="kayitAd" value="<?= e($full_name) ?>" maxlength="100" autocomplete="name" required>
            </div>
            <div class="alan">
                <label for="kayitKullanici">Kullanıcı adı</label>
                <input class="girdi" type="text" name="username" id="kayitKullanici" value="<?= e($username) ?>" minlength="3" maxlength="30" autocomplete="username" autocapitalize="none" spellcheck="false" aria-describedby="kayitKullaniciIpucu" required>
                <span class="alan__ipucu" id="kayitKullaniciIpucu">3–30 karakter. Harf, rakam, alt çizgi, nokta ve tire kullanabilirsin.</span>
            </div>
            <div class="alan">
                <label for="kayitEposta">E-posta</label>
                <input class="girdi" type="email" name="email" id="kayitEposta" value="<?= e($email) ?>" maxlength="100" autocomplete="email" required>
            </div>
            <div class="alan">
                <label for="kayitSifre">Şifre</label>
                <div class="sifre-alan">
                    <input class="girdi" type="password" name="password" id="kayitSifre" minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" aria-describedby="kayitSifreIpucu" required>
                    <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                </div>
                <span class="alan__ipucu" id="kayitSifreIpucu">En az <?= PASSWORD_MIN_LENGTH ?> karakter.</span>
            </div>
            <div class="alan">
                <label for="kayitSifre2">Şifre (tekrar)</label>
                <div class="sifre-alan">
                    <input class="girdi" type="password" name="password_confirm" id="kayitSifre2" minlength="<?= PASSWORD_MIN_LENGTH ?>" autocomplete="new-password" required>
                    <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <button class="dugme dugme--ana dugme--buyuk dugme--tam" type="submit">Hesabı oluştur</button>
        </form>
        <p class="kapi__alt">Kayıt olarak <a href="kosullar.php">kullanım koşullarını</a> ve <a href="gizlilik.php">gizlilik metnini</a> kabul etmiş olursun.</p>
        <p class="kapi__alt">Zaten hesabın var mı? <a href="login.php">Giriş yap</a></p>
    </main>
</div>
</body>
</html>
