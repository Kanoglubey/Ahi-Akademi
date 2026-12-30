<?php
// Herkese açık karşılama sayfası.
require 'db.php';
require 'functions.php';

$flash = flash_get();
// Yönetimdeki önizleme, sayfayı giriş yapmamış ziyaretçinin gördüğü haliyle gösterir (?onizleme=1)
$logged_in = isset($_SESSION['user_id']) && !isset($_GET['onizleme']);

// Dersler ve konu sayıları
try {
    $languages = $pdo->query("
        SELECT l.name, l.description, l.icon_class,
               (SELECT COUNT(*) FROM chapters c WHERE c.language_id = l.id) AS lesson_count
        FROM languages l ORDER BY l.list_order ASC
    ")->fetchAll();
} catch (PDOException $e) {
    $languages = [];
}
$language_count = count($languages);
$lesson_count = array_sum(array_column($languages, 'lesson_count'));

// Yönetici panelinden düzenlenen metinler
try {
    $settings = $pdo->query("SELECT setting_key, setting_value FROM site_settings")->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    $settings = [];
}
$hero_subtitle = trim($settings['hero_subtitle'] ?? '') ?: 'Ahi Akademi, KPSS Genel Yetenek ve Genel Kültür için bir hazırlık okulu. Konuyu oku, örneği çöz, testi geç; sonraki konunun testi açılır.';
$cta_primary = trim($settings['cta_primary'] ?? '') ?: 'Kayıt ol';
$cta_secondary = trim($settings['cta_secondary'] ?? '') ?: 'Giriş yap';

// Yöneticinin yüklediği ekran görüntüleri (varsa)
try {
    $showcase_images = $pdo->query("SELECT image_path, title FROM showcase_images ORDER BY id DESC LIMIT 1")->fetchAll();
} catch (PDOException $e) {
    $showcase_images = [];
}
$showcase = $showcase_images[0] ?? null;

$start_url = $logged_in ? 'landing.php' : 'register.php';
$start_label = $logged_in ? 'Konularıma git' : $cta_primary;

$page_title = 'KPSS hazırlık';
$extra_css = ['css/pages/karsilama.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <?php include __DIR__ . '/partials/head.php'; ?>
    <meta name="description" content="Ahi Akademi: KPSS Genel Yetenek ve Genel Kültür için <?= (int) $language_count ?> ders, <?= (int) $lesson_count ?> konu. Oku, çöz, testi geç; sonraki konunun testi açılır.">
    <script>document.documentElement.classList.add('js');</script>
    <script src="js/karsilama.js?v=<?= @filemtime(__DIR__ . '/js/karsilama.js') ?>" defer></script>
</head>
<body class="ks">

<header class="ks-ust">
    <a class="marka" href="welcome.php"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
    <nav class="ks-ust__bag" aria-label="Sayfa içi">
        <a href="#dene">Soru dene</a>
        <a href="#dersler">Dersler</a>
        <a href="#iletisim">İletişim</a>
    </nav>
    <div class="ks-ust__eylem">
        <button class="tema-dugme" type="button" data-tema-dugme aria-label="Koyu görünüme geç"><i class="fa-solid fa-moon tema-ikon--acik" aria-hidden="true"></i><i class="fa-solid fa-sun tema-ikon--koyu" aria-hidden="true"></i></button>
        <?php if ($logged_in): ?>
            <a class="dugme dugme--ana dugme--kucuk" href="landing.php">Konularıma git</a>
        <?php else: ?>
            <a class="ks-ust__giris" href="login.php"><?= e($cta_secondary) ?></a>
            <a class="dugme dugme--ana dugme--kucuk" href="register.php"><?= e($cta_primary) ?></a>
        <?php endif; ?>
    </div>
</header>

<main>

<!-- 1. Giriş: söz ve uygulamanın kendi ekranı -->
<section class="ks-giris">
    <h1>KPSS'ye hazırlan.<br>Konu konu, adım adım.</h1>
    <p class="ks-giris__alt"><?= e($hero_subtitle) ?></p>
    <div class="ks-giris__eylem">
        <a class="dugme dugme--ana dugme--buyuk" href="<?= e($start_url) ?>"><?= e($start_label) ?></a>
        <?php if (!$logged_in): ?><a class="ks-ok" href="login.php">Hesabım var</a><?php endif; ?>
    </div>
    <figure class="ks-cihaz ks-cihaz--tablet">
        <img src="assets/ekran/dersler.jpeg" width="2360" height="1640" alt="Ahi Akademi'nin Dersler ekranı: mertebe, XP, geçilen konu sayısı ve ders kartları.">
    </figure>
</section>

<!-- 2. Canlı soru: renkli zemin üstünde cam kart -->
<section class="ks-dene" id="dene">
    <div class="ks-dene__soz">
        <h2>Kaydolmadan bir soru çöz.</h2>
        <p>Bütün sorular beş şıklı. Testi bitirince her sorunun çözümünü görürsün.</p>
    </div>
    <div class="ks-soru" data-sinav>
        <p class="ks-soru__ust"><span>Türkçe · Sözcükte Anlam</span><span data-sinav-durum>Bir şık seç</span></p>
        <p class="ks-soru__metin" id="ks-soru">“Toplantıda <strong>keskin</strong> bir dille konuştu.” cümlesinde altı çizili sözcük hangi anlamda kullanılmıştır?</p>
        <div class="ks-soru__secenekler" role="radiogroup" aria-labelledby="ks-soru">
            <label class="secenek"><input type="radio" name="ks-cevap" value="a"><span class="secenek__kutu"><span class="secenek__harf">A</span>Gerçek anlam</span></label>
            <label class="secenek"><input type="radio" name="ks-cevap" value="b" data-dogru><span class="secenek__kutu"><span class="secenek__harf">B</span>Mecaz anlam</span></label>
            <label class="secenek"><input type="radio" name="ks-cevap" value="c"><span class="secenek__kutu"><span class="secenek__harf">C</span>Terim anlam</span></label>
            <label class="secenek"><input type="radio" name="ks-cevap" value="d"><span class="secenek__kutu"><span class="secenek__harf">D</span>Yansıma</span></label>
            <label class="secenek"><input type="radio" name="ks-cevap" value="e"><span class="secenek__kutu"><span class="secenek__harf">E</span>Ad aktarması</span></label>
        </div>
        <p class="ks-soru__sonuc" data-sinav-sonuc aria-live="polite" hidden></p>
        <noscript><p class="ks-soru__sonuc ks-soru__sonuc--dogru">Doğru cevap B: “keskin” burada “sert, kırıcı” anlamında, yani mecaz anlamda kullanılmıştır.</p></noscript>
    </div>
</section>

<!-- 3. Dersler ve sitenin içindekiler: farklı boyda kutular -->
<section class="ks-kutular" id="dersler">
    <h2><?= (int) $language_count ?> ders, <?= (int) $lesson_count ?> konu.</h2>

    <div class="ks-izgara">
        <article class="ks-kutu ks-kutu--dersler">
            <h3>Genel Yetenek ve Genel Kültür'ün tamamı</h3>
            <ul class="ks-dersler">
                <?php foreach ($languages as $lang): ?>
                    <li><span><?= e($lang['name']) ?></span><span><?= (int) $lang['lesson_count'] ?> konu</span></li>
                <?php endforeach; ?>
            </ul>
        </article>

        <article class="ks-kutu ks-kutu--telefon">
            <h3>Telefonda da aynı.</h3>
            <p>Otobüste bir konu testi, evde tablette deneme.</p>
            <figure class="ks-cihaz ks-cihaz--telefon">
                <img src="assets/ekran/test.jpeg" width="780" height="2480" alt="Telefonda konu testi ekranı: bir soru ve beş şık.">
            </figure>
        </article>

        <article class="ks-kutu ks-kutu--deneme">
            <p class="ks-kutu__sayi">120 soru<br>130 dakika</p>
            <h3>Süreli deneme</h3>
            <p>Gerçek sınavın soru dağılımıyla. Netin ders ders hesaplanır.</p>
        </article>

        <article class="ks-kutu ks-kutu--yanlis">
            <p class="ks-kutu__sayi ks-kutu__sayi--kirmizi">Yanlışını<br>tekrar çöz</p>
            <h3>Yanlışlarım</h3>
            <p>Yanlış yaptığın her soru tek listede birikir. Doğru çözünce listeden çıkar.</p>
        </article>

        <article class="ks-kutu ks-kutu--mertebe" id="mertebe">
            <h3>Çırak başla, Ahi ol.</h3>
            <p>Geçtiğin her konu XP kazandırır.</p>
            <ol class="ks-mertebeler">
                <li><strong>Çırak</strong><span>0 XP</span></li>
                <li><strong>Kalfa</strong><span>100 XP</span></li>
                <li><strong>Usta</strong><span>500 XP</span></li>
                <li><strong>Ahi</strong><span>1500 XP</span></li>
            </ol>
        </article>
    </div>
</section>

<!-- 4. İletişim -->
<section class="ks-iletisim" id="iletisim">
    <div class="ks-iletisim__sol">
        <h2>Bize yaz.</h2>
        <p>Öneri, hata bildirimi ya da okulun için iş birliği. Mesajını okuyup e&#8209;postayla yanıtlıyoruz.</p>
    </div>
    <form class="ks-iletisim__form" action="contact_submit.php" method="post">
        <?php if ($flash): ?>
            <div class="uyari uyari--<?= $flash['type'] === 'success' ? 'basari' : 'hata' ?>" role="<?= $flash['type'] === 'success' ? 'status' : 'alert' ?>">
                <i class="fa-solid <?= $flash['type'] === 'success' ? 'fa-circle-check' : 'fa-circle-exclamation' ?>" aria-hidden="true"></i>
                <span><?= e($flash['message']) ?></span>
            </div>
        <?php endif; ?>
        <?= csrf_field() ?>
        <?php // Botlar için tuzak alan: insanlar görmez, dolu gelirse mesaj gönderilmez. ?>
        <div class="gorunmez" aria-hidden="true"><label>Web siteniz <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>
        <div class="alan"><label for="ks-ad">Adın soyadın</label><input class="girdi" id="ks-ad" type="text" name="name" maxlength="100" autocomplete="name" required></div>
        <div class="alan"><label for="ks-eposta">E&#8209;posta adresin</label><input class="girdi" id="ks-eposta" type="email" name="email" maxlength="100" autocomplete="email" required></div>
        <div class="alan"><label for="ks-mesaj">Mesajın</label><textarea class="metin" id="ks-mesaj" name="message" minlength="10" maxlength="3000" required></textarea><span class="alan__ipucu">En az 10 karakter.</span></div>
        <button class="dugme dugme--ana" type="submit">Mesajı gönder</button>
    </form>
</section>

</main>

<footer class="ks-son">
    <p>Adını Ahilikten alır: Anadolu'da zanaatın çıraklıktan ustalığa adım adım öğretildiği gelenek.</p>
    <ul class="ks-son__bag">
        <li><a href="#dene">Soru dene</a></li>
        <li><a href="#dersler">Dersler</a></li>
        <li><a href="#iletisim">İletişim</a></li>
        <li><a href="gizlilik.php">Gizlilik ve KVKK</a></li>
        <li><a href="kosullar.php">Kullanım koşulları</a></li>
        <?php if (!$logged_in): ?><li><a href="login.php"><?= e($cta_secondary) ?></a></li><li><a href="register.php"><?= e($cta_primary) ?></a></li><?php endif; ?>
    </ul>
    <p class="ks-son__kunye">© <?= date('Y') ?> Ahi Akademi. Kurucu: Muhammed Ensar Kanoğlu
        (<a href="https://www.linkedin.com/in/m-ensar-kanoğlu-57969a354/" rel="noopener">LinkedIn</a>,
        <a href="https://www.instagram.com/kanoglubey/" rel="noopener">Instagram</a>)</p>
</footer>

</body>
</html>
