<?php
// Sınav rehberi: KPSS Lisans GY-GK oturumunun resmî yapısı ve soru dağılımı, ÖSYM tarzı deneme
// ve ÖSYM'nin yayımladığı kitapçıkların bağlantıları. Çıkmış sorular burada barındırılmaz:
// telif hakkı ÖSYM'dedir, yalnızca ÖSYM'nin kendi sayfalarına bağlantı verilir.
require 'db.php';
require 'functions.php';
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

// Ağırlıklar: ÖSYM 2026-KPSS Lisans Kılavuzu, Tablo-1 (Genel Yetenek ve Genel Kültür testlerinin kapsamı).
// Soru sayısı = 60 soruluk testte ağırlığın karşılığı; tam sayı çıkmayanlar yaklaşık yazılır.
// [alan, ağırlık %, sitedeki ders id'si ya da null, alt başlıklar [ad, %]]
$kapsam = [
    'Genel Yetenek' => [
        ['Sözel bölüm', 50, 1, []],
        ['Sayısal bölüm', 50, 2, []],
    ],
    'Genel Kültür' => [
        ['Tarih', 45, 3, [
            ['Osmanlı öncesi Türk devletleri', 5],
            ['Osmanlı tarihi', 15],
            ['Atatürk İlkeleri ve İnkılap Tarihi', 20],
            ['Çağdaş Türk ve dünya tarihi', 5],
        ]],
        ['Türkiye coğrafyası', 30, 4, [
            ['Fiziki özellikler', 12],
            ['Beşerî özellikler', 5],
            ['Ekonomik özellikler', 13],
        ]],
        ['Temel yurttaşlık bilgisi', 15, 5, [
            ['Hukuk başlangıcı', 5],
            ['Anayasa ve insan hakları hukuku', 5],
            ['İdare', 5],
        ]],
        ['Türkiye ve dünyayla ilgili genel, kültürel ve sosyoekonomik konular', 10, 6, []],
    ],
];
$soru_sayisi = function ($yuzde) {
    $n = 60 * $yuzde / 100;
    return abs($n - round($n)) < 0.001 ? (string) (int) round($n) : '≈ ' . (int) round($n);
};

// ÖSYM'nin kendi sayfaları. Başlıklar ÖSYM'nin kullandığı sınav adlarıdır.
$kitapciklar = [
    ['2026', '2026-KPSS Lisans, Genel Yetenek-Genel Kültür', '6 Eylül 2026', 'https://www.osym.gov.tr/2026-kpss-lisans-sinavi-genel-yetenek-genel-kultur-oturumunun-temel-soru-kitapcigi-ve-cevap-anahtari-yayimlandi'],
    ['2025', '2025-KPSS A Grubu, Genel Yetenek-Genel Kültür', '', 'https://www.osym.gov.tr/2025kpss-a-grubu-sinavi-genel-yetenekgenel-kultur-temel-soru-kitapcigi-ve-cevap-anahtari-10'],
    ['2024', '2024-KPSS Lisans, Genel Yetenek-Genel Kültür', '14 Temmuz 2024', 'https://www.osym.gov.tr/2024kpss-lisans-genel-yetenekgenel-kulturegitim-bilimleri-oturumlarinin-temel-soru-kitapciklari-ve-cevap-anahtarlari-yayimlandi'],
    ['2023', '2023-KPSS A Grubu ve Öğretmenlik, Genel Yetenek-Genel Kültür', '', 'https://www.osym.gov.tr/2023kpss-a-grubu-ve-ogretmenlik-sinavigenel-yetenekgenel-kultur-ve-egitim-bilimleri-temel-soru-kitapciklari-ve-cevap-anahtarlari-10'],
    ['2022', '2022-KPSS Lisans, Genel Yetenek-Genel Kültür', '31 Temmuz 2022', 'https://www.osym.gov.tr/2022kpss-lisans-genel-yetenekgenel-kultur-ve-egitim-bilimleri-oturumlarinin-temel-soru-kitapciklari-ve-cevap-anahtarlari-yayimlandi'],
    ['2020', '2020-KPSS Lisans, Genel Yetenek-Genel Kültür', '6 Eylül 2020', 'https://www.osym.gov.tr/2020kpss-lisans-genel-yetenekgenel-kultur-egitim-bilimleri-oturumlarinin-temel-soru-kitapciklari-ve-cevap-anahtarlari-yayimlandi'],
    ['2018', '2018-KPSS Lisans, Genel Yetenek-Genel Kültür', '', 'https://www.osym.gov.tr/2018kpss-lisans-genel-yetenekgenel-kultur-ve-egitim-bilimleri-temel-soru-kitapciklari-ve-cevap-anahtarlari-10'],
];
$kilavuz_url = 'https://www.osym.gov.tr/2026kpss-lisans-kilavuz-ve-basvuru-bilgileri';
$kpss_url = 'https://www.osym.gov.tr/SinavGrubu/Index/3';

$osym = mockExamAvailability($pdo, 'osym');
$osym_hazir = mockExamCanStart('osym', $osym);

$page_title = 'Sınav rehberi';
$active_nav = 'guide';
$extra_css = ['css/pages/rehber.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <header class="sayfa-bas">
            <div>
                <h1>Sınav rehberi</h1>
                <p>KPSS Lisans Genel Yetenek-Genel Kültür oturumunda hangi alandan kaç soru çıkar, gerçek sınava en yakın denemeyi nerede çözersin, ÖSYM'nin yayımladığı sorulara nereden bakarsın.</p>
            </div>
        </header>

        <section class="pano">
            <dl class="olcu-sirasi">
                <div class="olcu"><dt>Soru</dt><dd>120</dd></div>
                <div class="olcu"><dt>Süre</dt><dd>130 dk</dd></div>
                <div class="olcu"><dt>Genel Yetenek</dt><dd>60 soru</dd></div>
                <div class="olcu"><dt>Genel Kültür</dt><dd>60 soru</dd></div>
            </dl>
            <p class="rehber-not">Puan hesaplanırken doğru cevap sayısından yanlış cevap sayısının dörtte biri çıkarılır: dört yanlış bir doğruyu götürür. Boş bırakılan soru puanı düşürmez.</p>
        </section>

        <section class="bolum">
            <h2>Hangi alandan kaç soru çıkar</h2>
            <?php foreach ($kapsam as $test => $alanlar): ?>
                <div class="tablo-sar rehber-tablo"><table class="tablo">
                    <caption><?= e($test) ?> testi, 60 soru</caption>
                    <thead><tr><th>Alan</th><th class="sag">Ağırlık</th><th class="sag">Soru</th></tr></thead>
                    <tbody>
                        <?php foreach ($alanlar as [$ad, $yuzde, $ders_id, $altlar]): ?>
                            <tr class="rehber-ana">
                                <td><a href="index.php?lang_id=<?= (int) $ders_id ?>"><?= e($ad) ?></a></td>
                                <td class="sag sayi">%<?= (int) $yuzde ?></td>
                                <td class="sag sayi tek-satir"><?= e($soru_sayisi($yuzde)) ?></td>
                            </tr>
                            <?php foreach ($altlar as [$alt_ad, $alt_yuzde]): ?>
                                <tr class="rehber-alt">
                                    <td><?= e($alt_ad) ?></td>
                                    <td class="sag sayi">%<?= (int) $alt_yuzde ?></td>
                                    <td class="sag sayi tek-satir"><?= e($soru_sayisi($alt_yuzde)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table></div>
            <?php endforeach; ?>
            <p class="soluk kucuk rehber-kaynak">Ağırlıklar ÖSYM'nin <a href="<?= e($kilavuz_url) ?>" target="_blank" rel="noopener">2026-KPSS Lisans kılavuzundaki</a> Tablo-1'den alındı. Kılavuz bunları yaklaşık ağırlık olarak verir; soru sayıları 60 soruya oranlanarak hesaplandı, tam sayı çıkmayanlar ≈ ile gösterildi. ÖSYM her sınavın sorularının yalnızca %10'unu yayımladığı için konu konu, yıl yıl kesin bir soru sayısı resmî kaynaktan çıkarılamaz; burada yalnızca resmî ağırlıklar yer alır.</p>
        </section>

        <section class="bolum">
            <h2>ÖSYM tarzı deneme</h2>
            <div class="pano rehber-deneme">
                <div>
                    <p>Yukarıdaki dağılımla kurulmuş 120 soruluk deneme. Sorular gerçek sınavın kalıplarıyla yazıldı: paragraf, öncüllü sorular, ortak senaryolu sözel ve sayısal mantık, bilgi yerine çıkarım isteyen tarih ve coğrafya soruları. Her sorunun çözümü deneme bitince açılır.</p>
                    <p class="soluk kucuk">Soruların hepsi özgündür. Çıkmış soru değildir; gerçek sınav sorularının telif hakkı ÖSYM'dedir.</p>
                </div>
                <?php if ($osym_hazir): ?>
                    <a class="dugme dugme--ana dugme--buyuk" href="deneme.php">Denemeye git</a>
                <?php else: ?>
                    <p class="soluk kucuk">Bu deneme için soru havuzu henüz hazır değil (<?= (int) $osym['have'] ?> / <?= (int) $osym['need'] ?> soru).</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="bolum">
            <h2>ÖSYM'nin yayımladığı sorular</h2>
            <p class="rehber-giris">ÖSYM her KPSS'den sonra soru kitapçığının %10'unu cevap anahtarıyla birlikte kendi sitesinde yayımlar. Bu soruları burada göstermiyoruz, çünkü telif hakları ÖSYM'ye aittir ve yazılı izin olmadan çoğaltılamaz. Aşağıdaki bağlantılar seni ÖSYM'nin kendi sayfasına götürür.</p>
            <ul class="rehber-liste">
                <?php foreach ($kitapciklar as [$yil, $ad, $tarih, $url]): ?>
                    <li>
                        <a href="<?= e($url) ?>" target="_blank" rel="noopener">
                            <span class="rehber-liste__yil"><?= e($yil) ?></span>
                            <span class="rehber-liste__ad"><?= e($ad) ?><?php if ($tarih !== ''): ?><small>Sınav tarihi: <?= e($tarih) ?></small><?php endif; ?></span>
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i><span class="gorunmez"> (osym.gov.tr, yeni sekmede açılır)</span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
            <p class="soluk kucuk rehber-kaynak">Diğer yıllar ve duyurular için <a href="<?= e($kpss_url) ?>" target="_blank" rel="noopener">ÖSYM'nin KPSS sayfasına</a> bakabilirsin.</p>
        </section>
    </div></main>
</div>
</body>
</html>
