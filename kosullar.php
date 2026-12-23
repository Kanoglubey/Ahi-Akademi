<?php
require 'db.php';
require 'functions.php';
session_start();
$page_title = 'Kullanım koşulları';
$extra_css = ['css/pages/belge.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <?php include __DIR__ . '/partials/head.php'; ?>
</head>
<body class="belge">
<header class="belge__ust">
    <a class="marka" href="welcome.php"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
    <a class="dugme dugme--kucuk" href="<?= isset($_SESSION['user_id']) ? 'landing.php' : 'welcome.php' ?>">Siteye dön</a>
</header>
<main class="belge__govde yazi">
    <h1>Kullanım koşulları</h1>
    <p class="soluk">Son güncelleme: <?= date('d.m.Y', filemtime(__FILE__)) ?></p>

    <h2>Ahi Akademi nedir?</h2>
    <p>KPSS Genel Yetenek ve Genel Kültür derslerine hazırlanmak için konu anlatımı, konu testi ve deneme sunan bir çalışma sitesidir. ÖSYM ile bir bağı yoktur. Sorular özgündür; çıkmış sınav soruları değildir.</p>

    <h2>Hesabın</h2>
    <ul>
        <li>Kayıt ücretsizdir. Hesabını kendi adına ve doğru bilgilerle açmalısın.</li>
        <li>Şifreni kimseyle paylaşma; hesabınla yapılan işlemlerden sen sorumlusun.</li>
        <li>Hesabını dilediğin zaman Profil sayfasından silebilirsin.</li>
    </ul>

    <h2>Yapmaman gerekenler</h2>
    <ul>
        <li>Başkasının hesabına girmeye çalışmak, siteyi ya da diğer üyeleri rahatsız edecek biçimde kullanmak.</li>
        <li>Profilinde ya da ödevlerinde hakaret, yasa dışı ya da başkasına ait içerik paylaşmak.</li>
        <li>İçeriği toplu olarak kopyalayıp başka yerde yayımlamak ya da satmak.</li>
    </ul>
    <p>Bu kurallara uymayan hesaplar uyarılmadan kapatılabilir.</p>

    <h2>İçeriğin doğruluğu</h2>
    <p>Konu anlatımları ve sorular özenle hazırlanır, yine de hata içerebilir. Sınav konuları ve mevzuat zamanla değişir; resmî bilgi için ÖSYM kılavuzunu esas al. Bir hata görürsen <a href="welcome.php#iletisim">bize yaz</a>, düzeltelim.</p>
    <p>Ahi Akademi sınavda belirli bir puan ya da başarı sözü vermez.</p>

    <h2>Değişiklikler</h2>
    <p>Bu koşullar güncellenebilir. Önemli bir değişiklik olursa sitede duyururuz.</p>
</main>
<footer class="belge__alt">
    <a href="gizlilik.php">Gizlilik ve KVKK</a>
    <a href="kosullar.php">Kullanım koşulları</a>
    <a href="welcome.php#iletisim">İletişim</a>
</footer>
</body>
</html>
