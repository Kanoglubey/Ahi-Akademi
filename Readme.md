# Ahi Akademi

KPSS Lisans (Genel Yetenek ve Genel Kültür) için bir hazırlık platformu. Öğrenci konuyu okur, çözümlü örneklere bakar, konu testinden 70 ve üstü alınca sıradaki konu açılır. Süreli denemeler, yanlış tekrarları ve istatistiklerle çalışmasını takip eder.

Sürüm durumu: **beta**. PHP 8 ve MySQL 8 ile yazılmıştır, çatı (framework) kullanmaz. Telefon, tablet ve masaüstünde çalışır; ana ekrana eklenebilir (PWA).

![Karşılama sayfası](docs/ekran/karsilama.jpeg)

## Ekranlar

| Dersler | Konular |
| --- | --- |
| ![Dersler ekranı](docs/ekran/dersler.jpeg) | ![Konular ekranı](docs/ekran/konular.jpeg) |

| Deneme | İstatistik |
| --- | --- |
| ![Deneme ekranı](docs/ekran/deneme.jpeg) | ![İstatistik ekranı](docs/ekran/istatistik.jpeg) |

| Yönetim paneli | Telefonda konu testi |
| --- | --- |
| ![Yönetim paneli](docs/ekran/yonetim.jpeg) | <img src="docs/ekran/test.jpeg" alt="Telefonda konu testi" width="300"> |

## Neler var

**Öğrenci**

- 6 ders, 77 konu: her konuda anlatım, çözümlü örnek ve 10 soruluk konu testi
- Bütün konu anlatımları açık; testler sırayla açılır, 70 ve üstü alınca sıradaki test gelir. Test sonunda her sorunun çözümü görünür
- Süreli deneme: mini (20 soru, 25 dakika) ve tam (120 soru, 130 dakika), net hesabıyla
- Üç ayrı ÖSYM tarzı deneme: her biri gerçek sınavın dağılımıyla 120 özgün soru (paragraf, öncüllü, ortak senaryolu mantık soruları), çözümleriyle
- Sınav rehberi: ÖSYM kılavuzundaki resmî soru ağırlıkları ve ÖSYM'nin yayımladığı kitapçıkların bağlantıları
- Yanlışlarım: yanlış yapılan sorular birikir, doğru çözülünce listeden çıkar
- Soru kaydetme ve hatalı soruyu bildirme
- İstatistik: günlük çözülen soru, deneme netleri, ders bazında ilerleme, zorlanılan konular
- Günlük soru hedefi ve sınava kalan gün sayacı
- XP, mertebeler (Çırak, Kalfa, Usta, Ahi), rozetler, liderlik tablosu, arkadaşlar
- Ödev teslimi, takvim, bildirimler
- Hesabını ve verilerini kendi silebilme
- Koyu görünüm: cihaz ayarını izler, menüdeki düğmeyle elle de değiştirilir

**Öğretmen**

- Kendisine atanan derslerin konularını ve sorularını düzenler
- CSV ile toplu soru yükler
- Ödev verir, teslimleri notlar
- Öğrencilerin bildirdiği soruları görür ve kapatır

**Yönetici**

- Dersleri, kullanıcıları ve öğretmen atamalarını yönetir
- İletişim formundan gelen mesajları okur
- Sınav tarihini ve karşılama sayfası metinlerini ayarlar

## İçerik durumu

77 konunun hepsinde anlatım ve 10'ar çözümlü soru vardır (770 soru). Buna ek olarak üç ÖSYM tarzı deneme için 360 soru bulunur; toplam 1130 soru. Sorular özgündür, ÖSYM sorularından kopyalanmamıştır: gerçek sınav sorularının telif hakkı ÖSYM'dedir, sitede yalnızca ÖSYM'nin kendi sayfalarına bağlantı verilir. Matematik ve sözel mantık sorularının cevapları programla yeniden hesaplanarak doğrulanmıştır. ÖSYM tarzı 360 sorunun tamamı, cevap anahtarını görmeden yapılan ikinci bir çözümle karşılaştırılmıştır.

Yayına almadan önce yapılması gerekenler:

- İçeriğin bir alan öğretmenine okutulması. Konu başına 10 soru beta için yeterlidir; tam deneme 120 soru çektiği için sık deneme çözen bir aday soruları tekrar görür, yayından sonra soru havuzu büyütülmelidir.
- Geometri sorularında şekil yoktur, sorular sözle anlatılmıştır.
- Güncel Bilgiler ve Vatandaşlık her sınav döneminde gözden geçirilmelidir (Güncel Bilgiler Aralık 2026 itibarıyla yazıldı).

## Kurulum

Gerekenler: PHP 8.1 veya üstü (`pdo_mysql`, `mbstring`, `fileinfo`), MySQL 8, Apache (`.htaccess` kuralları için `AllowOverride All`).

1. Depoyu web sunucusunun kök klasörüne koyun.
2. Boş bir veritabanı (utf8mb4) oluşturup `database/schema.sql` dosyasını içe aktarın. Dosya tablo yapısını, dersleri, konuları, soruları ve rozetleri içerir; kullanıcı içermez.
3. `config.example.php` dosyasını `config.local.php` adıyla kopyalayın ve doldurun: veritabanı bilgileri, `app_url`, e-posta (SMTP) bilgileri ve yapay zekâ anahtarı (`anthropic_api_key` ya da `gemini_api_key`). `config.local.php` depoya girmez.
   Claude kullanılacaksa proje kökünde `composer install` çalıştırın (resmî Anthropic PHP kütüphanesi `vendor/` altına kurulur). Varsayılan model `claude-haiku-5-5`; `anthropic_model` ile değiştirilebilir.
4. `uploads/` klasörünün sunucu tarafından yazılabilir olduğundan emin olun.
5. Siteye kayıt olun, ardından ilk yöneticiyi veritabanından atayın:
   `UPDATE users SET role = 'admin' WHERE username = '...';`
   Sonraki rol değişiklikleri yönetim panelindeki Kullanıcılar sayfasından yapılır.

Eski bir kurulumu güncellemek için `database/migrations/` altındaki dosyaları numara sırasıyla çalıştırın.

### Canlıya alırken

- `config.local.php` içinde `debug` değerini `false` yapın.
- Siteyi HTTPS üzerinden yayımlayın; ana ekrana ekleme (PWA) HTTPS ister.
- Site alt klasörde çalışacaksa `.htaccess` içindeki `ErrorDocument 404` yolunu ona göre değiştirin.
- Apache dışında bir sunucu kullanıyorsanız `.htaccess` kurallarını elle tanımlayın: ayar dosyaları, `database/`, `partials/`, noktayla başlayan klasörler (`.git` gibi) ve `uploads/` altındaki betikler web'den erişilemez olmalıdır.
- SMTP bilgileri boşsa şifre sıfırlama e-postası, yapay zekâ anahtarı boşsa test sonundaki yapay zekâ yorumu çalışmaz; sitenin kalanı çalışır.
- `gizlilik.php` ve `kosullar.php` metinlerini kendi kurumunuza göre düzenleyip bir hukukçuya okutun.

## Kurallar

- **Sözlük:** ders = Türkçe, Matematik gibi alan (`languages` tablosu); konu = dersin bir başlığı (`chapters` tablosu). Tablo ve sütun adları eski hâliyle durur.
- **Geçme notu:** 70.
- **Mertebeler:** Çırak 0–99 XP, Kalfa 100–499, Usta 500–1499, Ahi 1500 ve üstü.
- **Konu testi:** Sorular beş şıklıdır, sunucuda seçilir ve saklanır; XP bir kez verilir.
- **Deneme:** Tam denemede dağılım Türkçe 30, Matematik 30, Tarih 27, Coğrafya 18, Vatandaşlık 9, Güncel 6. Net = doğru − yanlış / 4. Süre sunucuda tutulur.
- **Ödev dosyaları** `uploads/assignments/` altında durur ve yalnızca `download.php` üzerinden, yetki denetimiyle indirilir.

## Güvenlik

- Bütün formlarda CSRF belirteci, çıktıda kaçış (`e()`), hazırlanmış SQL sorguları
- Şifreler `password_hash` ile saklanır; giriş denemeleri sınırlanır
- Şifre değişince diğer cihazlardaki oturumlar kapanır; şifre sıfırlama ve iletişim formu IP başına sınırlıdır
- Öğretmenin yazdığı konu anlatımı kaydedilirken ve gösterilirken izinli HTML etiketlerine indirgenir
- Dosya yüklemede tür ve boyut denetimi; yüklenen dosyalar çalıştırılamaz
- Öğretmen yalnızca kendisine atanan dersleri yönetebilir
- Gizli bilgiler depoya girmeyen `config.local.php` dosyasındadır

## Klasörler

| Yol | İçerik |
| --- | --- |
| `*.php` (kök) | Öğrenci sayfaları, giriş ve kayıt, karşılama sayfası (`welcome.php`) |
| `panel/` | Yönetici ve öğretmenin ortak kullandığı konu, soru ve not ekranları |
| `admin/`, `teacher/` | Role özel sayfalar; ortak ekranlar için `panel/` dosyalarını çağırır |
| `partials/` | Ortak `<head>` ve gezinme |
| `css/ahi.css` | Tasarım sistemi: renkler, yazı, bileşenler |
| `css/pages/`, `js/` | Sayfaya özel stil ve betikler |
| `database/` | `schema.sql` (temiz kurulum) ve `migrations/` |
| `assets/` | Uygulama simgeleri ve karşılama sayfasındaki ekran görüntüleri |
| `docs/` | Bu sayfadaki ekran görüntüleri ve bileşen rehberi |

## Ortak işlevler

`functions.php` içindekiler her sayfada kullanılmalıdır: çıktıyı kaçırmak için `e()`, formlarda `csrf_field()` ve `csrf_verify()`, dosya yüklemede `safe_upload()`, yetki için `requireRole()` ve `canManage…()` işlevleri, tek seferlik iletiler için `flash_set()` ve `flash_render()`.
