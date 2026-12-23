// Konu ve soru listelerindeki küçük davranışlar.
(function () {
    'use strict';

    // "Yeni konu" penceresi bir dersin boş durumundan açıldıysa o ders seçili gelir
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-pencere-ac="pencere-ders"][data-dil]');
        var select = document.getElementById('yeniDersDil');
        if (btn && select) select.value = btn.dataset.dil;
    });

    // Süzgeç seçimi değişince form kendiliğinden gönderilir
    document.querySelectorAll('[data-kendiliginden-gonder]').forEach(function (el) {
        el.addEventListener('change', function () { el.form.submit(); });
    });
})();
