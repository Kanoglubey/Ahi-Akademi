<?php
require 'db.php';
require 'functions.php';
$page_title = 'Gizlilik ve KVKK';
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
    <h1>Gizlilik ve KVKK aydınlatma metni</h1>
    <p class="soluk">Son güncelleme: <?= date('d.m.Y', filemtime(__FILE__)) ?></p>

    <h2>Veri sorumlusu</h2>
    <p>Ahi Akademi'yi Muhammed Ensar Kanoğlu işletir. Bu metinle ilgili her konuda <a href="welcome.php#iletisim">iletişim formundan</a> yazabilirsin.</p>

    <h2>Hangi verileri tutuyoruz?</h2>
    <ul>
        <li><strong>Hesap bilgileri:</strong> ad soyad, kullanıcı adı, e&#8209;posta adresi, profilinde kendin yazdıysan doğum tarihi ve telefon, ve şifrenin geri döndürülemez özeti. Şifrenin kendisini saklamayız ve göremeyiz.</li>
        <li><strong>Çalışma kayıtları:</strong> geçtiğin konular, test ve deneme sonuçların, yanlış yaptığın sorular, XP ve rozetlerin, giriş yaptığın tarihler.</li>
        <li><strong>Senin eklediklerin:</strong> profil fotoğrafın ve tanıtım yazın, arkadaşlık bağlantıların, ödev olarak yüklediğin dosyalar.</li>
        <li><strong>Güvenlik kayıtları:</strong> hatalı giriş denemelerinde kullanıcı adı ve IP adresi. Şifre deneme saldırılarını durdurmak için kısa süre tutulur.</li>
        <li><strong>İletişim mesajları:</strong> formdan yazdığın ad, e&#8209;posta ve mesaj bize e&#8209;postayla ulaşır.</li>
    </ul>

    <h2>Neden tutuyoruz?</h2>
    <p>Hesabını açmak, kaldığın yerden devam etmeni sağlamak, ilerlemeni ve sıralamanı göstermek, öğretmeninin ödevini değerlendirebilmesi ve hesabını korumak için. Verilerini reklam için kullanmıyor, kimseye satmıyoruz.</p>

    <h2>Kimler görebilir?</h2>
    <ul>
        <li>Kullanıcı adın, profil fotoğrafın, mertebe ve XP bilgin liderlik tablosunda ve herkese açık profilinde diğer üyelere görünür. E&#8209;posta adresin görünmez.</li>
        <li>Öğretmenler yalnızca kendilerine atanmış derslerdeki öğrenci sonuçlarını ve ödevlerini görür.</li>
        <li>Yöneticiler hesap yönetimi için üye listesini görür.</li>
    </ul>

    <h2>Dışarıdan aldığımız hizmetler</h2>
    <ul>
        <li>Şifre sıfırlama ve iletişim e&#8209;postaları bir e&#8209;posta sağlayıcısı üzerinden gönderilir.</li>
        <li>Konu testi sonucunda gösterilen yapay zekâ yorumu için yalnızca test sonucun (konu adı, doğru ve yanlış sayın, yanlış yaptığın sorular) bir yapay zekâ hizmetine gönderilir; adın ve e&#8209;posta adresin gönderilmez.</li>
        <li>Yazı tipi ve simge dosyaları Google Fonts ve cdnjs üzerinden yüklenir; bu sırada tarayıcın o sunuculara bağlanır.</li>
    </ul>

    <h2>Çerezler</h2>
    <p>Yalnızca oturumunu açık tutan zorunlu bir oturum çerezi kullanıyoruz. Reklam ya da izleme çerezi yok.</p>

    <h2>Ne kadar süre?</h2>
    <p>Verilerin hesabın açık olduğu sürece tutulur. Hesabını sildiğinde hesap bilgilerin ve çalışma kayıtların kalıcı olarak silinir.</p>

    <h2>Hakların</h2>
    <p>6698 sayılı Kişisel Verilerin Korunması Kanunu'nun 11. maddesine göre; verilerinin işlenip işlenmediğini öğrenme, bilgi isteme, düzeltilmesini ya da silinmesini isteme ve işlemeye itiraz etme hakkın var.</p>
    <ul>
        <li>Bilgilerini <strong>Profil</strong> sayfasından düzeltebilirsin.</li>
        <li>Hesabını ve verilerini Profil sayfasının altındaki <strong>Hesabımı sil</strong> bağlantısından kendin silebilirsin.</li>
        <li>Diğer istekler için iletişim formundan yaz; en geç 30 gün içinde yanıtlarız.</li>
    </ul>
</main>
<footer class="belge__alt">
    <a href="gizlilik.php">Gizlilik ve KVKK</a>
    <a href="kosullar.php">Kullanım koşulları</a>
    <a href="welcome.php#iletisim">İletişim</a>
</footer>
</body>
</html>
