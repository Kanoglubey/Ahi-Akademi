// Soru formu: yazdıkça öğrencinin konu testinde göreceği önizlemeyi günceller.
(function () {
    'use strict';

    var form = document.getElementById('soruForm');
    if (!form) return;
    var byId = function (id) { return document.getElementById(id); };
    var imageEl = byId('previewImageEl');
    var savedImage = form.dataset.kayitliGorsel || '';

    function render() {
        byId('previewQuestion').textContent = byId('questionText').value || 'Soru metni burada görünür.';

        var correct = byId('correctOpt').value.toUpperCase();
        ['A', 'B', 'C', 'D', 'E'].forEach(function (letter) {
            var row = byId('previewOpt' + letter);
            var text = byId('opt' + letter).value;
            // E şıkkı boşsa öğrenci de görmez
            if (letter === 'E') row.hidden = !text.trim();
            row.querySelector('[data-metin]').textContent = text || letter + ' şıkkı';
            row.querySelector('input').checked = letter === correct;
            row.querySelector('[data-dogru]').hidden = letter !== correct;
        });

        // Çözüm yalnızca yazıldıysa görünür
        var cozum = byId('soruCozum').value.trim();
        byId('previewCozum').hidden = !cozum;
        byId('previewCozum').querySelector('[data-metin]').textContent = cozum;

        // Ek metin öğrenciye düz metin olarak gösterilir
        var extra = byId('codeSnippet').value;
        var extraBox = byId('previewCodeContent');
        extraBox.hidden = !extra.trim();
        extraBox.textContent = extra;
    }

    function renderImage() {
        var input = byId('questionImage');
        var remove = byId('gorselKaldir');
        if (input.files && input.files[0]) {
            var reader = new FileReader();
            reader.onload = function (e) { imageEl.src = e.target.result; imageEl.hidden = false; };
            reader.readAsDataURL(input.files[0]);
        } else if (savedImage && !(remove && remove.checked)) {
            imageEl.src = savedImage;
            imageEl.hidden = false;
        } else {
            imageEl.hidden = true;
        }
    }

    form.addEventListener('input', render);
    form.addEventListener('change', function (e) {
        render();
        if (e.target.id === 'questionImage' || e.target.id === 'gorselKaldir') renderImage();
    });
    render();
})();
