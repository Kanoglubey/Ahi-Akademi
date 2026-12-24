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

    // Görünüm (açık / koyu): <button data-tema-dugme>. Tercih bu cihazda saklanır;
    // hiç seçilmediyse cihazın ayarı izlenir.
    var kok = document.documentElement;
    var sorgu = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
    function temaUygula(koyu) {
        kok.setAttribute('data-tema-etkin', koyu ? 'koyu' : 'acik');
        var meta = document.querySelector('meta[name="theme-color"]');
        if (meta) meta.content = koyu ? '#000000' : '#F5F5F7';
        document.querySelectorAll('[data-tema-dugme]').forEach(function (b) {
            var ad = koyu ? 'Açık görünüme geç' : 'Koyu görünüme geç';
            b.setAttribute('aria-label', ad);
            b.setAttribute('aria-pressed', koyu ? 'true' : 'false');
            var yazi = b.querySelector('[data-tema-yazi]');
            if (yazi) yazi.textContent = koyu ? 'Açık görünüm' : 'Koyu görünüm';
        });
        document.dispatchEvent(new CustomEvent('ahi-tema', { detail: { koyu: koyu } }));
    }
    temaUygula(kok.getAttribute('data-tema-etkin') === 'koyu');
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-tema-dugme]');
        if (!b) return;
        var koyu = kok.getAttribute('data-tema-etkin') !== 'koyu';
        kok.setAttribute('data-tema', koyu ? 'koyu' : 'acik');
        try { localStorage.setItem('ahi-tema', koyu ? 'koyu' : 'acik'); } catch (err) {}
        temaUygula(koyu);
    });
    if (sorgu && sorgu.addEventListener) {
        sorgu.addEventListener('change', function (e) {
            if (!kok.hasAttribute('data-tema')) temaUygula(e.matches);
        });
    }

    // fetch ile POST atan sayfalar için CSRF belirteci
    window.ahiCsrf = function () {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    };
})();
