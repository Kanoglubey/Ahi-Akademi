-- Üslü Sayılar anlatımında üsler ^ yerine üst simgeyle yazıldı (sorulardaki gösterim aynı kaldı).
UPDATE chapters SET content = '<p>Üslü sayılar, aynı sayının tekrarlı çarpımını kısa yazmanın yoludur. Sınavda en çok işaret, negatif üs ve tabanları eşitleme sorulur. Bu konuda değişken içeren üsler x üssü gösterimiyle, örneğin 2^(x + 1) biçiminde yazılmıştır; 2^(x + 1), “2 üzeri x + 1” diye okunur.</p>
<h2>Tanım ve özel durumlar</h2>
<ul><li>aⁿ, n tane a''nın çarpımıdır: 2⁵ = 2·2·2·2·2 = 32.</li>
<li>Sıfırdan farklı her sayının sıfırıncı kuvveti 1''dir: 7⁰ = 1.</li>
<li>Negatif üs sayıyı ters çevirir: a⁻ⁿ = 1/aⁿ. Örneğin 2⁻³ = 1/8 ve (2/3)⁻² = (3/2)² = 9/4.</li></ul>
<h2>İşaret</h2>
<p>Negatif bir sayının çift kuvveti pozitif, tek kuvveti negatiftir. Parantez işareti belirler:</p>
<ul><li>(−2)⁴ = 16; çünkü üs, eksi işaretiyle birlikte bütün parantezi kapsar.</li>
<li>−2⁴ = −16; çünkü üs yalnızca 2''ye aittir, eksi sonradan eklenir.</li></ul>
<h2>Kurallar</h2>
<table><thead><tr><th>Kural</th><th>Örnek</th></tr></thead><tbody>
<tr><td>a<sup>m</sup> · a<sup>n</sup> = a<sup>m + n</sup></td><td>2³·2⁴ = 2⁷</td></tr>
<tr><td>a<sup>m</sup> : a<sup>n</sup> = a<sup>m − n</sup></td><td>5⁶ : 5² = 5⁴</td></tr>
<tr><td>(a<sup>m</sup>)<sup>n</sup> = a<sup>m·n</sup></td><td>(3²)³ = 3⁶</td></tr>
<tr><td>aⁿ·bⁿ = (a·b)ⁿ</td><td>2⁵·5⁵ = 10⁵</td></tr>
<tr><td>aⁿ : bⁿ = (a/b)ⁿ</td><td>12³ : 4³ = 3³</td></tr></tbody></table>
<p>Toplama ve çıkarmada üsler toplanmaz. Aynı tabanlı ve aynı üslü terimler katsayılarıyla toplanır: 3·2ⁿ + 5·2ⁿ = 8·2ⁿ. Üsler farklıysa küçük üslü terim ortak çarpan parantezine alınır.</p>
<h2>Üslü denklemler</h2>
<p>Tabanlar eşit ve taban −1, 0, 1 değilse üsler de eşittir: 2<sup>a</sup> = 2<sup>b</sup> ise a = b. Tabanlar farklıysa önce aynı tabana çevir: 4 = 2², 8 = 2³, 9 = 3², 27 = 3³, 25 = 5².</p>
<h2>Sıralama ve basamak sayısı</h2>
<ul><li>Tabanlar eşitlenemiyorsa üsleri eşitle: 2⁴⁰ = 16¹⁰, 3³⁰ = 27¹⁰, 5²⁰ = 25¹⁰. Üsler eşit olunca tabanı büyük olan büyüktür.</li>
<li>2 ile 5''in kuvvetlerinin çarpımında 2·5 = 10 çiftleri oluştur: 2⁷·5⁵ = 2²·(2·5)⁵ = 4·10⁵. Bu sayı 4''ün sağına 5 sıfır yazılarak elde edilir ve 6 basamaklıdır.</li></ul>
<h2>Çözümlü örnek 1</h2>
<p>5<sup>x + 2</sup> − 5<sup>x</sup> = 600 olduğuna göre x kaçtır?</p>
<ol><li>5<sup>x + 2</sup> = 5<sup>x</sup>·5² = 25·5<sup>x</sup>.</li>
<li>Ortak çarpan parantezine al: 5<sup>x</sup>·(25 − 1) = 600.</li>
<li>24·5<sup>x</sup> = 600, buradan 5<sup>x</sup> = 25 = 5².</li>
<li>x = <strong>2</strong>.</li></ol>
<h2>Çözümlü örnek 2</h2>
<p>9<sup>x − 1</sup> = 27<sup>x − 2</sup> olduğuna göre x kaçtır?</p>
<ol><li>İki yanı 3 tabanına çevir: 3<sup>2x − 2</sup> = 3<sup>3x − 6</sup>.</li>
<li>Üsleri eşitle: 2x − 2 = 3x − 6.</li>
<li>x = <strong>4</strong>.</li></ol>
<div class="info-note"><strong>Sınavda:</strong> Toplama içeren üslü denklemlerde en küçük üslü terimi ortak çarpan parantezine al; parantezin içi her zaman sade bir sayı çıkar. İşlem sorularında önce her terimin işaretini belirle, sonra değerini hesapla.</div>' WHERE id = 20;
UPDATE chapters SET content = REPLACE(content, 'Bu konuda değişken içeren üsler x üssü gösterimiyle', 'Testteki sorularda değişken içeren üsler düz yazıyla') WHERE id = 20;
