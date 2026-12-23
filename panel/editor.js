// Konu editörü: biçim düğmeleri, canlı önizleme, dar ekranda sekmeler, kaydedilmemiş değişiklik uyarısı,
// görsel / video / Word pencereleri.
(function () {
    'use strict';

    var textarea = document.getElementById('chapterContent');
    var preview = document.getElementById('livePreview');
    var wrap = document.getElementById('editorIkili');
    var form = document.getElementById('dersForm');
    if (!textarea || !preview || !wrap || !form) return;

    var root = wrap.dataset.kok || '/';
    function esc(text) {
        return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    // Metni imlecin olduğu yere ekler; önizleme ve kaydedilmemiş uyarısı için input olayı yayar.
    function insert(text) {
        var start = textarea.selectionStart;
        textarea.value = textarea.value.substring(0, start) + text + textarea.value.substring(textarea.selectionEnd);
        textarea.selectionStart = textarea.selectionEnd = start + text.length;
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
        textarea.focus();
    }

    // Yüklenen dosyaların yolu proje köküne göredir; panel alt klasörde çalıştığı için önizlemede köke çevrilir
    function previewUrl(url) {
        if (url.indexOf('uploads/') === 0) return root + url;
        if (url.indexOf('/uploads/') === 0) return root.replace(/\/$/, '') + url;
        return url;
    }

    // ---- Canlı önizleme ----
    function render() {
        var content = textarea.value
            .replace(/\[container\]/g, '<div class="content-container">')
            .replace(/\[\/container\]/g, '</div>');
        if (!content.trim()) {
            preview.innerHTML = '<p class="editor-bos">Yazdıkça konu anlatımı burada görünür.</p>';
            return;
        }
        var temp = document.createElement('div');
        temp.innerHTML = content;
        temp.querySelectorAll('img[src], video[src], source[src]').forEach(function (el) {
            el.setAttribute('src', previewUrl(el.getAttribute('src')));
        });
        preview.innerHTML = temp.innerHTML;
    }
    var timer = null;
    textarea.addEventListener('input', function () {
        clearTimeout(timer);
        timer = setTimeout(render, 150);
    });
    render();

    // ---- Dar ekran: Düzenle / Önizle ----
    document.querySelectorAll('[data-gorunum-sec]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            wrap.dataset.gorunum = btn.dataset.gorunumSec;
            document.querySelectorAll('[data-gorunum-sec]').forEach(function (b) {
                b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
            });
            if (btn.dataset.gorunumSec === 'onizle') render();
        });
    });

    // ---- Kaydedilmemiş değişiklik ----
    var status = document.getElementById('editorDurum');
    var snapshot = function () { return new URLSearchParams(new FormData(form)).toString(); };
    var saved = snapshot();
    var submitting = false;
    function dirty() { return !submitting && snapshot() !== saved; }
    form.addEventListener('input', function () {
        if (status) status.textContent = dirty() ? 'Kaydedilmemiş değişiklik var.' : '';
    });
    form.addEventListener('submit', function () { submitting = true; });
    window.addEventListener('beforeunload', function (e) {
        if (dirty()) { e.preventDefault(); e.returnValue = ''; }
    });

    // ---- Biçim düğmeleri: seçimi sarar, seçim yoksa boş kalıp ekler ----
    var kaliplar = {
        baslik: function (t) { return '<h2>' + (t || 'Başlık') + '</h2>'; },
        paragraf: function (t) { return '<p>' + (t || 'Paragraf metni') + '</p>'; },
        liste: function (t) {
            var lines = t ? t.split(/\n+/).filter(function (l) { return l.trim(); }) : ['Birinci madde', 'İkinci madde'];
            return '<ul>\n' + lines.map(function (l) { return '    <li>' + l.trim() + '</li>'; }).join('\n') + '\n</ul>';
        },
        tablo: function () {
            return '<table>\n    <thead>\n        <tr><th>Başlık 1</th><th>Başlık 2</th></tr>\n    </thead>\n    <tbody>\n'
                + '        <tr><td>Hücre</td><td>Hücre</td></tr>\n        <tr><td>Hücre</td><td>Hücre</td></tr>\n    </tbody>\n</table>';
        },
        alinti: function (t) { return '<blockquote>' + (t || 'Alıntı metni') + '</blockquote>'; },
        bilgi: function (t) {
            return '<div class="info-note">\n    <i class="fa-solid fa-circle-info"></i>\n    <div>' + (t || 'Bilgi notu') + '</div>\n</div>';
        }
    };
    document.querySelectorAll('[data-ekle]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var start = textarea.selectionStart;
            var selected = textarea.value.substring(start, textarea.selectionEnd).trim();
            var before = textarea.value.substring(0, start);
            var lead = before && before.slice(-1) !== '\n' ? '\n' : '';
            insert(lead + kaliplar[btn.dataset.ekle](selected) + '\n');
        });
    });

    // ---- Görsel ve video ----
    function youtubeId(url) {
        var match = url.match(/^.*(youtu.be\/|v\/|u\/\w\/|embed\/|watch\?v=|&v=)([^#&?]*).*/);
        return (match && match[2].length === 11) ? match[2] : null;
    }

    function setStatus(el, text, type) {
        el.textContent = text;
        el.dataset.tur = type || '';
    }

    document.querySelectorAll('dialog[data-medya]').forEach(function (dlg) {
        var kind = dlg.dataset.medya;
        var field = function (name) { return dlg.querySelector('[data-alan="' + name + '"]'); };
        var box = dlg.querySelector('[data-medya-onizleme]');
        var state = dlg.querySelector('[data-durum]');

        // forPreview: önizlemede dosya yolu köke çevrilir; içeriğe yazılan yol olduğu gibi kalır
        function build(forPreview) {
            var url = field('adres').value.trim();
            if (!url) return '';
            var caption = esc(field('aciklama').value.trim());
            var cls = 'media-wrapper ' + field('hiza').value + ' ' + field('zemin').value;
            var src = esc(forPreview ? previewUrl(url) : url);
            var captionHtml = caption ? '\n    <div class="media-caption">' + caption + '</div>' : '';
            var inner;
            if (kind === 'gorsel') {
                inner = '<img src="' + src + '" alt="' + caption + '">';
            } else {
                var yt = youtubeId(url);
                inner = yt
                    ? '<iframe src="https://www.youtube.com/embed/' + yt + '" title="' + (caption || 'Video') + '" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe>'
                    : '<video src="' + src + '" controls preload="metadata"></video>';
            }
            return '<div class="' + cls + '">\n    ' + inner + captionHtml + '\n</div>';
        }

        function renderMedia() {
            box.innerHTML = build(true) || '<p class="editor-bos">Adres yazınca ya da dosya yükleyince burada görünür.</p>';
        }
        dlg.addEventListener('input', renderMedia);
        dlg.addEventListener('change', renderMedia);
        renderMedia();

        field('dosya').addEventListener('change', function () {
            var file = this.files && this.files[0];
            if (!file) return;
            var data = new FormData();
            data.append('file', file);
            data.append('csrf_token', window.ahiCsrf());
            setStatus(state, 'Yükleniyor…', '');
            fetch(wrap.dataset.yukle, { method: 'POST', body: data, headers: { 'X-CSRF-Token': window.ahiCsrf() }, credentials: 'same-origin' })
                .then(function (res) {
                    return res.text().then(function (text) {
                        var json = {};
                        try { json = JSON.parse(text); } catch (e) { /* oturum kapanmışsa giriş sayfası döner */ }
                        return { ok: res.ok, json: json };
                    });
                })
                .then(function (r) {
                    if (r.ok && r.json.url) {
                        field('adres').value = r.json.url;
                        setStatus(state, 'Dosya yüklendi.', 'basari');
                        renderMedia();
                    } else {
                        setStatus(state, r.json.error || 'Dosya yüklenemedi. Oturumun kapanmış olabilir; sayfayı yenileyip tekrar dene.', 'hata');
                    }
                })
                .catch(function () { setStatus(state, 'Sunucuya ulaşılamadı. Bağlantını kontrol edip tekrar dene.', 'hata'); });
            this.value = '';
        });

        dlg.querySelector('[data-medya-ekle]').addEventListener('click', function () {
            var html = build(false);
            if (!html) {
                setStatus(state, 'Önce bir adres yaz ya da dosya yükle.', 'hata');
                field('adres').focus();
                return;
            }
            dlg.close();
            insert(html + '\n');
            field('adres').value = '';
            field('aciklama').value = '';
            setStatus(state, '', '');
            renderMedia();
        });
    });

    // ---- Word (.docx) aktarma ----
    var docxDlg = document.getElementById('pencere-docx');
    if (docxDlg) {
        var drop = document.getElementById('docxBirak');
        var input = document.getElementById('docxDosya');
        var docxState = document.getElementById('docxDurum');
        var docxWrap = document.getElementById('docxOnizlemeSar');
        var docxBox = document.getElementById('docxOnizleme');
        var docxAdd = document.getElementById('docxEkle');
        var docxHtml = '';

        function resetDocx() {
            docxHtml = '';
            input.value = '';
            docxWrap.hidden = true;
            docxAdd.disabled = true;
            setStatus(docxState, '', '');
        }

        function readDocx(file) {
            if (!file || !/\.docx$/i.test(file.name)) {
                setStatus(docxState, 'Yalnızca .docx dosyası aktarılabilir.', 'hata');
                return;
            }
            docxWrap.hidden = true;
            docxAdd.disabled = true;
            setStatus(docxState, 'Dosya okunuyor…', '');

            var data = new FormData();
            data.append('docx', file);
            data.append('csrf_token', window.ahiCsrf());
            // Uç nokta proje kökündedir; admin/ ve teacher/ altından aynı adresle çağrılır
            fetch(wrap.dataset.docx, { method: 'POST', body: data, headers: { 'X-CSRF-Token': window.ahiCsrf() }, credentials: 'same-origin' })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    if (json.error) { setStatus(docxState, json.error, 'hata'); return; }
                    docxHtml = json.html || '';
                    docxBox.innerHTML = docxHtml;
                    docxWrap.hidden = false;
                    docxAdd.disabled = !docxHtml;
                    setStatus(docxState, 'Dosya okundu. İçeriği kontrol edip ekle.', 'basari');
                })
                .catch(function () { setStatus(docxState, 'Dosya okunamadı. Sayfayı yenileyip tekrar dene.', 'hata'); });
        }

        document.addEventListener('click', function (e) {
            if (e.target.closest('[data-pencere-ac="pencere-docx"]')) resetDocx();
        });
        drop.addEventListener('click', function () { input.click(); });
        input.addEventListener('change', function () { readDocx(this.files[0]); });
        drop.addEventListener('dragover', function (e) { e.preventDefault(); drop.dataset.ustunde = 'true'; });
        drop.addEventListener('dragleave', function () { drop.dataset.ustunde = 'false'; });
        drop.addEventListener('drop', function (e) {
            e.preventDefault();
            drop.dataset.ustunde = 'false';
            readDocx(e.dataTransfer.files[0]);
        });
        docxAdd.addEventListener('click', function () {
            if (!docxHtml) return;
            docxDlg.close();
            insert('\n' + docxHtml + '\n');
        });
    }
})();
