<?php
if (!function_exists("e")) { http_response_code(403); exit; } // doğrudan açılamaz
// Ortak <head> içeriği. Çağırmadan önce $page_title verilebilir.
// $extra_css: sayfaya özel css dosyaları (proje köküne göre yol) — yalnızca gerçekten gerekiyorsa.
$__title = isset($page_title) && $page_title !== '' ? $page_title . ' · Ahi Akademi' : 'Ahi Akademi';
?>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="color-scheme" content="light dark">
<meta name="theme-color" content="#F5F5F7">
<script>
// Görünüm tercihi ilk boyamadan önce uygulanır (yanıp sönme olmasın)
(function () {
    var d = document.documentElement, t = null;
    try { t = localStorage.getItem("ahi-tema"); } catch (e) {}
    if (t === "koyu" || t === "acik") d.setAttribute("data-tema", t);
    var koyu = t ? t === "koyu" : (window.matchMedia && matchMedia("(prefers-color-scheme: dark)").matches);
    d.setAttribute("data-tema-etkin", koyu ? "koyu" : "acik");
    var m = document.querySelector('meta[name="theme-color"]');
    if (m) m.content = koyu ? "#000000" : "#F5F5F7";
})();
</script>
<title><?= e($__title) ?></title>
<link rel="icon" type="image/svg+xml" href="<?= e(app_path('uploads/ahi-mark.svg')) ?>">
<link rel="apple-touch-icon" href="<?= e(app_path('assets/simge/apple-touch-icon.png')) ?>">
<link rel="manifest" href="<?= e(app_path('manifest.webmanifest')) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Ahi Akademi">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<link rel="stylesheet" href="<?= e(app_path('css/ahi.css')) ?>?v=<?= filemtime(APP_ROOT . '/css/ahi.css') ?>">
<?php foreach (($extra_css ?? []) as $__css): ?>
<link rel="stylesheet" href="<?= e(app_path($__css)) ?>?v=<?= @filemtime(APP_ROOT . '/' . $__css) ?>">
<?php endforeach; ?>
<meta name="csrf-token" content="<?= csrf_token() ?>">
<script src="<?= e(app_path('js/ahi.js')) ?>?v=<?= filemtime(APP_ROOT . '/js/ahi.js') ?>" defer></script>
<script>if ('serviceWorker' in navigator) { window.addEventListener('load', function () { navigator.serviceWorker.register(<?= json_encode(app_path('sw.js')) ?>).catch(function () {}); }); }</script>
