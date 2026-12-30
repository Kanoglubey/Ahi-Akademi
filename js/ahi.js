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

    // Yan menü listesi: ekrana sığmıyorsa bulunulan sayfayı görünür tutar, altta devamı olduğunu belli eder
    var liste = nav && nav.querySelector('.nav__liste');
    if (liste) {
        var devam = function () { liste.toggleAttribute('data-devam', liste.scrollHeight - liste.clientHeight - liste.scrollTop > 6); };
        var etkin = liste.querySelector('[aria-current="page"]');
        if (etkin && liste.scrollHeight > liste.clientHeight) {
            var tasan = etkin.getBoundingClientRect().bottom - liste.getBoundingClientRect().bottom;
            if (tasan > -50) liste.scrollTop += tasan + 50;
        }
        devam();
        liste.addEventListener('scroll', devam, { passive: true });
        window.addEventListener('resize', devam);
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
        // Destekleyen tarayıcıda renkler birden değil, yumuşak geçişle değişir
        var azalt = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (document.startViewTransition && !azalt) {
            kok.setAttribute('data-tema', koyu ? 'acik' : 'koyu');
            document.startViewTransition(function () { kok.setAttribute('data-tema', koyu ? 'koyu' : 'acik'); temaUygula(koyu); });
        } else {
            temaUygula(koyu);
        }
    });
    if (sorgu && sorgu.addEventListener) {
        sorgu.addEventListener('change', function (e) {
            if (!kok.hasAttribute('data-tema')) temaUygula(e.matches);
        });
    }

    // ---- Hareket: sıra numaraları, görünüme girince belirme, sayıların sayarak gelmesi ----
    var hareketYok = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
    function siraVer(secici, ust) {
        document.querySelectorAll(secici).forEach(function (kap) {
            Array.prototype.forEach.call(kap.children, function (c, i) { c.style.setProperty('--sira', Math.min(i, ust)); });
        });
    }
    if (!hareketYok) {
        siraVer('.kurs-izgara, .cini-duvar, .rozet-izgara, .izgara', 10);
        siraVer('.gunluk', 14);
        document.querySelectorAll('.hafta__gunler li').forEach(function (li, i) {
            var y = li.querySelector('.yildiz');
            if (y) y.style.setProperty('--sira', i);
        });

        // Ekranın altında kalan bölümler kaydırınca belirir. Ekranda olanlara dokunulmaz;
        // betik çalışmazsa hiçbir şey gizli kalmaz.
        if ('IntersectionObserver' in window) {
            var adaylar = document.querySelectorAll('.icerik__sinir .pano, .icerik__sinir .tablo-sar, .bolum > h2, .bolum__bas, .cini, .kurs, .rozet, .dokum__soru, .acilir, .liste__satir, .bos, .ks-kutu, .yazi > h2, .yazi > table');
            var gozcu = new IntersectionObserver(function (kayitlar) {
                var n = 0;
                kayitlar.forEach(function (k) {
                    if (!k.isIntersecting) return;
                    var el = k.target;
                    gozcu.unobserve(el);
                    el.style.setProperty('--sira', Math.min(n++, 6));
                    el.classList.remove('belir-bekle');
                    el.classList.add('belir-gel');
                    el.addEventListener('animationend', function () { el.classList.remove('belir-gel'); }, { once: true });
                });
            }, { rootMargin: '0px 0px -5% 0px', threshold: 0.02 });
            var yukseklik = window.innerHeight;
            adaylar.forEach(function (el) {
                if (el.closest('dialog, [hidden], .belir-bekle')) return;
                if (el.getBoundingClientRect().top > yukseklik * 0.97) { el.classList.add('belir-bekle'); gozcu.observe(el); }
            });
            var hepsiniGoster = function () {
                document.querySelectorAll('.belir-bekle').forEach(function (el) { el.classList.remove('belir-bekle'); });
            };
            window.addEventListener('beforeprint', hepsiniGoster);
            // Sayfa içi bağlantıyla (#bölüm) gidilen yer gizli kalmasın
            window.addEventListener('hashchange', hepsiniGoster);
        }

        // Sayılar: ekrandaki ölçüler sıfırdan değerine sayarak gelir
        document.querySelectorAll('.olcu dd:not(.olcu__ek), .puan').forEach(function (el) {
            var dugum = null;
            for (var i = 0; i < el.childNodes.length; i++) {
                var d = el.childNodes[i];
                if (d.nodeType === 3 && /\d/.test(d.nodeValue)) { dugum = d; break; }
            }
            if (!dugum || el.getBoundingClientRect().top > window.innerHeight) return;
            var es = dugum.nodeValue.match(/^(\D*?)(\d+)(?:,(\d+))?([\s\S]*)$/);
            if (!es) return;
            var hedef = parseFloat(es[2] + (es[3] ? '.' + es[3] : '')), basamak = es[3] ? es[3].length : 0;
            if (!(hedef > 0) || hedef > 100000) return;
            var son = dugum.nodeValue, bas = null, sure = 650 + Math.min(450, hedef * 4);
            function yaz(v) { dugum.nodeValue = es[1] + v.toFixed(basamak).replace('.', ',') + es[4]; }
            el.style.minWidth = el.getBoundingClientRect().width + 'px';
            yaz(0);
            function adim(t) {
                if (bas === null) bas = t;
                var p = Math.min(1, (t - bas) / sure), e = 1 - Math.pow(1 - p, 4);
                if (p < 1) { yaz(hedef * e); requestAnimationFrame(adim); } else { dugum.nodeValue = son; el.style.minWidth = ''; }
            }
            setTimeout(function () { requestAnimationFrame(adim); }, 160);
        });
    }

    // fetch ile POST atan sayfalar için CSRF belirteci
    window.ahiCsrf = function () {
        var meta = document.querySelector('meta[name="csrf-token"]');
        return meta ? meta.content : '';
    };
})();
