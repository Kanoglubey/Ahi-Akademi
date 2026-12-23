<?php
// Veritabanı bağlantısı ve her istekte geçerli olan ortak ayarlar.
require_once __DIR__ . '/config.php';

date_default_timezone_set('Europe/Istanbul');

// Hatalar yalnızca debug açıkken ekrana yazılır; her durumda loglanır.
error_reporting(E_ALL);
ini_set('display_errors', app_config('debug') ? '1' : '0');
ini_set('log_errors', '1');

// Oturum çerezi: JavaScript okuyamaz, başka sitelerden gelen POST'larla gönderilmez.
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    ini_set('session.use_strict_mode', '1');
    // Konu okurken ya da uzun bir soruda düşünürken oturum düşmesin: boşta kalma süresi 4 saat (varsayılan 24 dakikadır).
    ini_set('session.gc_maxlifetime', '14400');
}

try {
    $pdo = new PDO(
        sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            app_config('db_host'),
            app_config('db_port'),
            app_config('db_name')
        ),
        app_config('db_user'),
        app_config('db_pass'),
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
    // MySQL oturumunu Türkiye saatine sabitle
    $pdo->exec("SET time_zone = '+03:00'");
} catch (PDOException $e) {
    error_log('Veritabanı bağlantı hatası: ' . $e->getMessage());
    http_response_code(500);
    exit('Veritabanına bağlanılamadı.');
}
