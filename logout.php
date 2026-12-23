<?php
require 'db.php';
require 'functions.php';
session_start();

// Çıkış da durum değiştirir: belirteç formdan ya da bağlantıdaki csrf_token parametresinden gelir.
if (isset($_SESSION['user_id'])) {
    csrf_verify();
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires' => time() - 42000,
        'path' => $p['path'],
        'domain' => $p['domain'],
        'secure' => $p['secure'],
        'httponly' => $p['httponly'],
        'samesite' => $p['samesite'] ?: 'Lax',
    ]);
}
session_destroy();

header("Location: welcome.php");
exit;
