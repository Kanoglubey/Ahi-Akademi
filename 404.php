<?php
// Bulunamayan adresler için sayfa (.htaccess içindeki ErrorDocument buraya yönlendirir).
require __DIR__ . '/db.php';
require __DIR__ . '/functions.php';
session_start();
http_response_code(404);
$page_title = 'Sayfa bulunamadı';
$extra_css = ['css/pages/belge.css'];
$__ev = isset($_SESSION['user_id']) ? 'landing.php' : 'welcome.php';
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <?php include __DIR__ . '/partials/head.php'; ?>
</head>
<body class="belge belge--orta">
<header class="belge__ust">
    <a class="marka" href="<?= e(app_path('welcome.php')) ?>"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
</header>
<main class="belge__govde">
    <h1>Bu sayfa yok.</h1>
    <p>Adres yanlış yazılmış ya da sayfa kaldırılmış olabilir.</p>
    <a class="dugme dugme--ana" href="<?= e(app_path($__ev)) ?>">Ana sayfaya dön</a>
</main>
</body>
</html>
