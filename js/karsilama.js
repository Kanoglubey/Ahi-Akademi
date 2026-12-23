// Karşılama sayfası: giriş bölümündeki örnek sorunun işaretlenmesi.
(function () {
    'use strict';
    document.addEventListener('DOMContentLoaded', function () {
        var kart = document.querySelector('[data-sinav]');
        if (!kart) return;
        var sonuc = kart.querySelector('[data-sinav-sonuc]');
        var durum = kart.querySelector('[data-sinav-durum]');
        var secenekler = kart.querySelectorAll('input[type="radio"]');
        secenekler.forEach(function (girdi) {
            girdi.addEventListener('change', function () {
                var dogruMu = girdi.hasAttribute('data-dogru');
                secenekler.forEach(function (g) {
                    var etiket = g.closest('.secenek');
                    etiket.removeAttribute('data-durum');
                    if (g.hasAttribute('data-dogru')) etiket.setAttribute('data-durum', 'dogru');
                    else if (g === girdi) etiket.setAttribute('data-durum', 'yanlis');
                });
                sonuc.hidden = false;
                sonuc.classList.toggle('ks-soru__sonuc--dogru', dogruMu);
                sonuc.textContent = dogruMu
                    ? 'Doğru! “Keskin” burada “sert, kırıcı” anlamında, yani mecaz anlamda kullanılmış.'
                    : 'Olmadı. Doğru cevap B: “keskin” burada “sert, kırıcı” anlamında, yani mecaz anlamda kullanılmış.';
                durum.textContent = dogruMu ? 'Doğru' : 'Yanlış';
                kart.removeAttribute('data-bitti');
                void kart.offsetWidth;
                kart.setAttribute('data-bitti', '');
            });
        });
    });
})();
