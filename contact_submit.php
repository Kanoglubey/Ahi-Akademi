<?php
require 'db.php';
require 'functions.php';
require 'send_mail.php';

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: welcome.php#iletisim");
    exit;
}
csrf_verify();

$name = trim((string) ($_POST['name'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$message = trim((string) ($_POST['message'] ?? ''));
$honeypot = (string) ($_POST['website'] ?? '');

// Oturum başına: iki mesaj arası en az 60 sn, saatte en fazla 3 mesaj
$sent = array_filter((array) ($_SESSION['contact_sent'] ?? []), fn($t) => is_int($t) && $t > time() - 3600);

if ($honeypot !== '') {
    // Gizli alanı dolduran bottur; gönderilmiş gibi yanıt verilir, posta atılmaz.
    flash_set('success', 'Mesajınız alındı. Teşekkür ederiz!');
} elseif ($name === '' || mb_strlen($name) > 100 || preg_match('/[\r\n]/', $name)) {
    flash_set('error', 'Lütfen adınızı girin (en fazla 100 karakter).');
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) {
    flash_set('error', 'Geçerli bir e-posta adresi girin.');
} elseif (mb_strlen($message) < 10 || mb_strlen($message) > 3000) {
    flash_set('error', 'Mesajınız 10 ile 3000 karakter arasında olmalı.');
} elseif (count($sent) >= 3 || ($sent && max($sent) > time() - 60) || !rateLimitAllow($pdo, 'iletisim_ip', clientIp(), 5, 3600)) {
    flash_set('error', 'Çok sık mesaj gönderiyorsunuz. Lütfen biraz sonra tekrar deneyin.');
} else {
    // Önce kutuya kaydedilir; e-posta yalnızca habercidir, gitmese de mesaj kaybolmaz.
    $saved = false;
    try {
        $pdo->prepare("INSERT INTO contact_messages (name, email, message) VALUES (?, ?, ?)")
            ->execute([$name, $email, $message]);
        $saved = true;
    } catch (PDOException $e) {
        error_log('İletişim mesajı kaydedilemedi: ' . $e->getMessage());
    }
    $mailed = sendContactEmail($name, $email, $message);
    if ($saved && !$mailed) {
        error_log('İletişim mesajı kutuya kaydedildi ama e-posta bildirimi gönderilemedi.');
    }
    if ($saved || $mailed) {
        $sent[] = time();
        flash_set('success', 'Mesajınız alındı. Teşekkür ederiz!');
    } else {
        flash_set('error', 'Mesaj gönderilemedi. Lütfen daha sonra tekrar deneyin.');
    }
}
$_SESSION['contact_sent'] = array_values($sent);

header("Location: welcome.php#iletisim");
exit;
