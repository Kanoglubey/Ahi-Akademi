// Yönetici sayfalarının davranışları: ders sıralama, simge önizleme, kullanıcı pencereleri.
(function () {
    'use strict';

    // ---- Simge sınıfı yazıldıkça önizle (yalnızca sınıf adında geçebilecek karakterler) ----
    document.querySelectorAll('[data-simge-girdi]').forEach(function (input) {
        var icon = document.getElementById(input.dataset.simgeGirdi);
        var show = function () {
            var cls = input.value.trim();
            icon.className = /^[a-zA-Z0-9 _-]{1,50}$/.test(cls) ? cls : 'fa-solid fa-book';
        };
        input.addEventListener('input', show);
        show();
    });

    // ---- Ders sıralama: sürükle-bırak ve ok düğmeleri ----
    var list = document.getElementById('siraListe');
    if (list) {
        var state = document.getElementById('siraDurum');
        var dragged = null;
        var changed = function () {
            if (state) state.textContent = 'Sıra değişti. Kaydetmeyi unutma.';
        };

        list.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-tasi]');
            if (!btn) return;
            var row = btn.closest('.sirala__satir');
            if (btn.dataset.tasi === 'yukari' && row.previousElementSibling) {
                list.insertBefore(row, row.previousElementSibling);
            } else if (btn.dataset.tasi === 'asagi' && row.nextElementSibling) {
                list.insertBefore(row.nextElementSibling, row);
            } else {
                return;
            }
            btn.focus();
            changed();
        });

        list.addEventListener('dragstart', function (e) {
            dragged = e.target.closest('.sirala__satir');
            if (!dragged) return;
            e.dataTransfer.effectAllowed = 'move';
            setTimeout(function () { if (dragged) dragged.dataset.suruklenen = 'true'; }, 0);
        });
        list.addEventListener('dragend', function () {
            if (dragged) dragged.dataset.suruklenen = 'false';
            dragged = null;
        });
        list.addEventListener('dragover', function (e) {
            if (!dragged) return;
            e.preventDefault();
            var after = null;
            var best = Number.NEGATIVE_INFINITY;
            list.querySelectorAll('.sirala__satir').forEach(function (row) {
                if (row === dragged) return;
                var box = row.getBoundingClientRect();
                var offset = e.clientY - box.top - box.height / 2;
                if (offset < 0 && offset > best) { best = offset; after = row; }
            });
            var before = dragged.nextElementSibling;
            if (after) list.insertBefore(dragged, after); else list.appendChild(dragged);
            if (dragged.nextElementSibling !== before) changed();
        });
    }

    // ---- Kullanıcı pencereleri: tıklanan satırın bilgisi pencereye yazılır ----
    document.addEventListener('click', function (e) {
        var btn = e.target.closest('[data-kisi-id]');
        if (!btn) return;
        var dlg = document.getElementById(btn.getAttribute('data-pencere-ac'));
        if (!dlg) return;
        dlg.querySelectorAll('[data-kisi-ad]').forEach(function (el) { el.textContent = btn.dataset.kisiAdi; });
        var idInput = dlg.querySelector('[data-kisi-id-girdi]');
        if (idInput) idInput.value = btn.dataset.kisiId;
        var role = dlg.querySelector('[data-kisi-rol]');
        if (role && btn.dataset.kisiRol) role.value = btn.dataset.kisiRol;
        var pass = dlg.querySelector('input[type="password"], input[name="new_password"]');
        if (pass) pass.value = '';
    });

    // Yeni kullanıcı: ders seçimi yalnızca öğretmen için anlamlı
    var roleSelect = document.getElementById('yeniRol');
    var courseField = document.getElementById('yeniDersAlan');
    if (roleSelect && courseField) {
        var toggle = function () { courseField.hidden = roleSelect.value !== 'teacher'; };
        roleSelect.addEventListener('change', toggle);
        toggle();
    }
})();
