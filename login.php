<?php
require 'db.php';
require 'functions.php';
$error = "";
$success = "";

// Zaten giriş yapmış kullanıcı formu görmez
if (isset($_SESSION['user_id']) && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([(int) $_SESSION['user_id']]);
    $role = $stmt->fetchColumn();
    header("Location: " . ($role === 'admin' ? 'admin/admin.php' : ($role === 'teacher' ? 'teacher/index.php' : 'landing.php')));
    exit;
}

if (isset($_GET['reset']) && $_GET['reset'] === 'success') {
    $success = "Şifren güncellendi. Yeni şifrenle giriş yapabilirsin.";
} elseif (isset($_GET['registered'])) {
    $success = "Hesabın oluşturuldu. Giriş yapabilirsin.";
}

$username = '';
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!csrf_check()) {
        // Sayfa uzun süre açık kalıp oturum yenilendiyse çıplak hata yerine form yeniden gösterilir
        http_response_code(403);
        $error = "Sayfa uzun süre açık kaldığı için oturum yenilendi. Lütfen tekrar dene.";
    } elseif ($username === '' || $password === '') {
        $error = "Kullanıcı adı ve şifre gerekli.";
    } elseif (loginIsLocked($pdo, $username)) {
        $error = "Çok fazla hatalı deneme yapıldı. " . LOGIN_LOCK_MINUTES . " dakika sonra tekrar dene.";
    } else {
        $stmt = $pdo->prepare("SELECT id, password, role, session_version FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            loginClearFailures($pdo, $username);

            // Oturum sabitlemeye karşı kimlik yenilenir
            session_regenerate_id(true);
            $_SESSION = ['user_id' => (int) $user['id'], 'sv' => (int) $user['session_version']];

            $pdo->prepare("UPDATE users SET last_login = NOW() WHERE id = ?")->execute([$user['id']]);
            logLoginAndCheckStreak($pdo, $user['id']);

            if ($user['role'] === 'admin') {
                header("Location: admin/admin.php");
            } elseif ($user['role'] === 'teacher') {
                header("Location: teacher/index.php");
            } else {
                header("Location: landing.php");
            }
            exit;
        }

        loginRecordFailure($pdo, $username);
        $error = "Kullanıcı adı veya şifre hatalı.";
    }
}

$page_title = 'Giriş yap';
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
            <h1>Tekrar hoş geldin!</h1>
            <p>Kaldığın konudan devam et.</p>
        </div>
        <p class="kapi__ek">«Elini, belini, dilini bağlı tut.»<br><span class="kucuk">Ahilik öğüdü</span></p>
    </section>
    <main class="kapi__form">
        <h2>Giriş yap</h2>
        <p>Kullanıcı adın ve şifrenle devam et.</p>
        <?php if ($error): ?>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($error) ?></span></div>
        <?php elseif ($success): ?>
            <div class="uyari uyari--basari" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span><?= e($success) ?></span></div>
        <?php endif; ?>
        <form method="post" action="login.php">
            <?= csrf_field() ?>
            <div class="alan">
                <label for="girisKullanici">Kullanıcı adı</label>
                <input class="girdi" type="text" name="username" id="girisKullanici" value="<?= e($username) ?>" autocomplete="username" autocapitalize="none" spellcheck="false" required autofocus>
            </div>
            <div class="alan">
                <label for="girisSifre">Şifre</label>
                <div class="sifre-alan">
                    <input class="girdi" type="password" name="password" id="girisSifre" autocomplete="current-password" required>
                    <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <button class="dugme dugme--ana dugme--buyuk dugme--tam" type="submit">Giriş yap</button>
        </form>
        <p class="kapi__alt"><a href="forgot-password.php">Şifremi unuttum</a> · Hesabın yok mu? <a href="register.php">Kayıt ol</a></p>
    </main>
</div>
</body>
</html>
