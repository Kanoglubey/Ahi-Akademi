// Ahi Akademi — ortak küçük davranışlar. Bağımlılık yok.
(function () {
    'use strict';

    // Dar ekranda menü çekmecesi
    var nav = document.getElementById('ana-nav');
    var opener = document.querySelector('[data-nav-ac]');
    function setNav(open) {
        if (!nav || !opener) return;
        nav.dataset.acik = open ? 'true' : 'false';
        opener.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    if (opener) {
        opener.addEventListener('click', function () { setNav(nav.dataset.acik !== 'true'); });
        document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setNav(false); });
        document.addEventListener('click', function (e) {
            if (nav.dataset.acik === 'true' && !nav.contains(e.target) && !opener.contains(e.target)) setNav(false);
        });
    }

    // <dialog> pencereleri: data-pencere-ac="id" açar, data-pencere-kapat kapatır, dışına tıklamak kapatır
    document.addEventListener('click', function (e) {
        var open = e.target.closest('[data-pencere-ac]');
        if (open) {
            var dlg = document.getElementById(open.getAttribute('data-pencere-ac'));
            if (dlg && dlg.showModal) dlg.showModal();
            return;
        }
        var close = e.target.closest('[data-pencere-kapat]');
        if (close) {
            var parent = close.closest('dialog');
            if (parent) parent.close();
            return;
        }
        if (e.target.tagName === 'DIALOG' && e.target.classList.contains('pencere')) e.target.close();
    });

    // Geri alınamayan işlemler: <form data-onay="Emin misiniz?">
    document.addEventListener('submit', function (e) {
        var msg = e.target.getAttribute && e.target.getAttribute('data-onay');
        if (msg && !window.confirm(msg)) e.preventDefault();
    });

    // Şifre göster/gizle: <button data-sifre-goster>
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-sifre-goster]');
        if (!btn) return;
        var input = btn.parentElement.querySelector('input');
        if (!input) return;
        var show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.setAttribute('aria-label', show ? 'Şifreyi gizle' : 'Şifreyi göster');
        var icon = btn.querySelector('i');
        if (icon) icon.className = show ? 'fa-solid fa-eye-slash' : 'fa-solid fa-eye';
    });

    // fetch ile POST atan sayfalar için CSRF belirteci
    window.ahiCsrf = function () {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    };
})();
