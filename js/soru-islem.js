// Soru kartlarındaki "Kaydet" ve "Hata bildir" düğmeleri. Uç nokta: soru_islem.php (JSON).
(function () {
    'use strict';

    var script = document.currentScript;
    var endpoint = (script && script.getAttribute('data-uc')) || 'soru_islem.php';
    var dialog = document.getElementById('soru-bildir');
    var form = dialog ? dialog.querySelector('[data-soru-bildir-form]') : null;
    var errorBox = dialog ? dialog.querySelector('[data-soru-bildir-hata]') : null;
    var activeTools = null; // bildirim penceresini açan kartın araç satırı

    function post(fields) {
        var body = new URLSearchParams();
        Object.keys(fields).forEach(function (key) { body.append(key, fields[key]); });
        return fetch(endpoint, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'X-CSRF-Token': window.ahiCsrf ? window.ahiCsrf() : '', 'Accept': 'application/json' },
            body: body
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (data) {
                if (!res.ok || !data.ok) {
                    var err = new Error(data.error || 'İşlem yapılamadı. Biraz sonra yeniden dene.');
                    err.data = data;
                    throw err;
                }
                return data;
            });
        }, function () {
            throw new Error('Bağlantı kurulamadı. İnternetini kontrol edip yeniden dene.');
        });
    }

    function setStatus(tools, text, isError) {
        var el = tools.querySelector('.soru-arac__durum');
        if (!el) return;
        el.textContent = text;
        el.classList.toggle('soru-arac__durum--hata', !!isError);
    }

    function setSaved(btn, saved) {
        btn.setAttribute('aria-pressed', saved ? 'true' : 'false');
        var icon = btn.querySelector('i');
        if (icon) icon.className = (saved ? 'fa-solid' : 'fa-regular') + ' fa-bookmark';
        var label = btn.querySelector('span');
        if (label) label.textContent = saved ? 'Kaydedildi' : 'Kaydet';
    }

    function setReported(tools) {
        var btn = tools.querySelector('[data-soru-bildir]');
        if (!btn) return;
        btn.disabled = true;
        var label = btn.querySelector('span');
        if (label) label.textContent = 'Bildirildi';
    }

    function showError(text) {
        if (!errorBox) return;
        errorBox.textContent = text;
        errorBox.hidden = !text;
    }

    document.addEventListener('click', function (e) {
        var saveBtn = e.target.closest('[data-soru-kaydet]');
        if (saveBtn) {
            var tools = saveBtn.closest('[data-soru-arac]');
            if (!tools || saveBtn.dataset.mesgul === '1') return;
            var saved = saveBtn.getAttribute('aria-pressed') === 'true';
            saveBtn.dataset.mesgul = '1';
            post({ action: saved ? 'kaldir' : 'kaydet', question_id: tools.getAttribute('data-soru') })
                .then(function (data) {
                    setSaved(saveBtn, !!data.saved);
                    setStatus(tools, data.message || '', false);
                })
                .catch(function (err) { setStatus(tools, err.message, true); })
                .then(function () { delete saveBtn.dataset.mesgul; });
            return;
        }

        var reportBtn = e.target.closest('[data-soru-bildir]');
        if (reportBtn && dialog && form) {
            activeTools = reportBtn.closest('[data-soru-arac]');
            if (!activeTools) return;
            form.reset();
            showError('');
            if (dialog.showModal) dialog.showModal();
        }
    });

    if (form) {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!activeTools || form.dataset.mesgul === '1') return;
            var tools = activeTools;
            var reason = form.querySelector('input[name="reason"]:checked');
            var submit = form.querySelector('button[type="submit"]');
            form.dataset.mesgul = '1';
            if (submit) submit.disabled = true;
            showError('');
            post({
                action: 'bildir',
                question_id: tools.getAttribute('data-soru'),
                reason: reason ? reason.value : '',
                note: form.querySelector('[name="note"]').value
            }).then(function (data) {
                setReported(tools);
                setStatus(tools, data.message || 'Bildirimin alındı.', false);
                dialog.close();
            }).catch(function (err) {
                // Açık bildirim zaten varsa düğme de o duruma geçer
                if (err.data && err.data.reported) setReported(tools);
                showError(err.message);
            }).then(function () {
                delete form.dataset.mesgul;
                if (submit) submit.disabled = false;
            });
        });
    }
})();
