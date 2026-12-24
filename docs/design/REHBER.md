# Ahi Akademi — tasarım rehberi

Canlı örnek: `docs/design/index.html` (tarayıcıda aç). Kaynak: `css/ahi.css`. İkisini de okumadan sayfa yazma.

## Fikir
Arayüz Apple tarzındadır: sistem yazısı (SF, yoksa Inter), 17px gövde, açık nötr zemin, tek mavi vurgu,
hap biçimli düğmeler ve düz beyaz kartlar. Renk adları `css/ahi.css` içinde eski hâliyle durur ama değerleri değişti:
**kobalt** = mavi (eylem), **firuze** = yeşil (tamamlanan, doğru), **pirinç** = turuncu (ödül: XP, rozet),
**mangan** = koyu gri (metin), **kiremit** = kırmızı (hata, silme).
Cam (yarı saydam, bulanık) yüzey yalnızca yüzen katmanlarda kullanılır: yan menü, alt çubuk, üst çubuk,
açılır pencere ve giriş kartı. İçerik kartları her zaman düz beyazdır; cam üstüne cam konmaz.
Sekiz köşeli yıldız markanın işaretidir; konu kartlarında sıra numarasını taşır.
Görsel gerektiğinde uygulamanın kendi ekran görüntüsü kullanılır, süs amaçlı çizim ya da stok fotoğraf konmaz.

Mertebeler (XP'ye göre, `getRank()`): Çırak → Kalfa → Usta → Ahi.

## Sayfa iskeleti
```php
<?php /* ...sorgular, POST işlemleri... */ $page_title = 'Derslerim'; $active_nav = 'learn'; ?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <header class="sayfa-bas"><div><h1>…</h1><p>…</p></div><div class="sayfa-bas__eylem">…</div></header>
        …
    </div></main>
</div>
</body>
</html>
```
- Alt klasörlerde (`admin/`, `teacher/`, `panel/`) yol: `__DIR__ . '/../partials/head.php'`.
- `partials/nav.php` role göre menüyü kendisi kurar (öğrenci / öğretmen / yönetici), çıkış formunu ve dar ekrandaki alt çubuğu içerir. `$active_nav` anahtarları — öğrenci: explore, learn, assignments, playground, leaderboard, friends, badges, calendar, notifications, profile; öğretmen: dashboard, courses, questions, assignments, grades; yönetici: dashboard, users, courses, questions, grades, showcase.
- Eski `partials/student_sidebar.php`, `admin/sidebar.php`, `teacher/sidebar.php` kullanılmaz; iş bitince silinir.
- Odak sayfaları (ders okuma, sınav, sonuç, kod alanı, giriş sayfaları, karşılama) `.kabuk`/nav kullanmaz; kendi sade üst çubukları olur.
- `partials/head.php` şunları yükler: yazı tipleri, Font Awesome 6.4, `css/ahi.css`, `js/ahi.js`, `<meta name="csrf-token">`. Sayfaya özel dosya gerekiyorsa include'dan önce `$extra_css = ['css/pages/ad.css'];`. Devicon, Prism, Chart.js gibi ekler yalnızca kullanan sayfada, sürümü sabitlenmiş adresle.

## Kurallar
1. **Satır içi `style=""` yok.** Tek istisna: veriden gelen değer (ilerleme genişliği `style="width:28%"`). Renk, boşluk, yazı boyutu her zaman sınıf ve değişkenle.
2. **Yeni renk yok.** Yalnızca `ahi.css` içindeki değişkenler. Dil renkleri (Python mavisi vb.) yalnızca küçük devicon simgesinde görünür; sayfa temasını dile göre boyama.
3. Geçiş efekti (gradient), cam/bulanıklık, neon gölge, emoji simge, tamamı BÜYÜK HARF etiket, başlıkta tek kelimeyi renklendirme: **yok**.
4. Sayı göstergeleri kart ızgarası değil, `.olcu-sirasi` (bir pano içinde yan yana ölçüler).
5. Her şeyi kutuya koyma. `.pano` yalnızca gerçekten ayrı bir işi çevreliyorsa. Liste için `.liste`, tablo için `.tablo-sar > .tablo`.
6. Silme/geri alınamaz işlem: `<form method="post" class="satir-form" data-onay="…soru…">` + `.dugme--sil`. `onclick="confirm()"` yazma; `js/ahi.js` hallediyor.
7. Pencereler `<dialog class="pencere" id="x">`; açan düğme `data-pencere-ac="x"`, kapatan `data-pencere-kapat`. Elle overlay div'i yok.
8. Form alanı: `<div class="alan"><label for>…</label><input class="girdi" id>…</div>`. Her girdinin gerçek bir `<label>`'ı olur. Hata `.alan__hata`, açıklama `.alan__ipucu`. Şifre: `.sifre-alan` + `data-sifre-goster`.
9. Geri bildirim: `.uyari.uyari--basari|hata|bilgi`, sayfa başlığının hemen altında. `alert()` yok.
10. Boş durum: `.bos` — ne olmadığını ve ne yapılacağını söyler, bir eylem düğmesi içerir.
11. Erişilebilirlik: simge-yalnız düğmede `aria-label`; süs simgelerde `aria-hidden="true"`; görsellerde `alt`; tıklanabilir şey `<a>` ya da `<button>`'dır (`<div onclick>`, `<tr onclick>` yok); durum yalnız renkle anlatılmaz (metin de olur).
12. Dar ekran: 360px genişlikte yatay kaydırma çıkmamalı (tablolar `.tablo-sar` içinde kayar). Dokunma hedefi en az 44px.
13. **Hareket:** `ahi.css` sonundaki "HAREKET" bölümünde toplanır ve tümü `prefers-reduced-motion: no-preference` içindedir. Sayfa geçişi (view transition), içeriğin sırayla yükselmesi, kaydırınca beliren bloklar (`.belir-bekle` → `.belir-gel`, `js/ahi.js`), dolan çubuklar ve sayan rakamlar buradan gelir. Yalnızca `transform` ve `opacity` oynatılır, eğri `--yay`. Yeni bileşene ayrı animasyon yazmadan önce bu bölüme bak; içerik hiçbir koşulda gizli kalmamalı (betik çalışmazsa her şey görünür).
14. **Koyu görünüm:** renkler `ahi.css` sonundaki iki eş blokta (`[data-tema="koyu"]` ve `prefers-color-scheme`) yeniden tanımlanır; ikisi birlikte güncellenir. Üstüne beyaz yazı gelen dolgular için `--kobalt-dolgu` gibi `-dolgu` değişkenleri, yarı saydam katmanlar için `--ortu`, `--secili` kullanılır. Sabit `#fff` zemin ya da `rgba(0,0,0,…)` yazma.

## Yazı dili
- Türkçe, sade, cümle düzeni ("Dersi ekle", "DERSİ EKLE" değil). Emir kipi, ikinci tekil ("Sınava başla").
- Düğme ne yapacağını söyler: "Değişiklikleri kaydet", "Gönder" değil. Aynı işlem her yerde aynı adla geçer.
- Hata ne olduğunu ve nasıl düzeleceğini söyler: "Şifre en az 8 karakter olmalı." Özür ve ünlem yok.
- Olmayan özelliği anlatma; pazarlama cümlesi yazma. Sayılar gerçek veriden gelir.
- Tarihler: `12 Ara 2026`, saatle birlikte `12 Ara 2026 14:30`.

## Bileşen sözlüğü (ahi.css)
kabuk, nav, altcubuk, icerik, icerik__sinir, icerik--dar · sayfa-bas, geri, bolum, bolum__bas ·
dugme (--ana, --firuze, --sil, --duz, --kucuk, --buyuk, --tam, --simge), satir-form ·
alan, girdi, secim, metin (--kod), onay, form-izgara, form-eylem, sifre-alan ·
pano (--siki, --bosluksuz, --koyu), pano__bas, izgara (--2, --3, --4, --yan), yigin, sira (--ara) ·
olcu, olcu-sirasi · etiketcik (--firuze, --kobalt, --pirinc, --kiremit) · uyari, bos ·
tablo-sar, tablo (--yapisik), tablo__eylem, liste, liste__satir, liste__govde, avatar ·
haplar, hap · ilerleme · pencere · yildiz (--firuze, --pirinc, --bos, --kucuk, --buyuk) ·
cini-duvar, cini (--sirli, --sirada, --kilitli) · kurs · rozet, rozet-izgara ·
yazi, kod-kutu, secenek · kapi (giriş sayfaları) · marka

Eksik bir bileşen gerçekten gerekiyorsa `css/pages/<sayfa>.css` içine, aynı değişkenlerle ve aynı adlandırma
üslubuyla (Türkçe, kısa, BEM benzeri) yaz. `ahi.css` dosyasını yalnızca ana oturum değiştirir.
