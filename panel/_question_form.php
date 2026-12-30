<?php
// Soru ekleme / düzenleme formu + öğrencinin konu testinde göreceği önizleme. Betik: panel/soru.js
// Beklenen: $qf = ['question' => satır|null, 'chapters' => [...], 'selected_chapter' => int, 'submit_name', 'submit_label', 'cancel_url']
if (!isset($panel, $qf)) {
    http_response_code(403);
    exit;
}

$q = $qf['question'];
$is_edit = $q !== null;
$q_chapter = $is_edit ? (int) $q['chapter_id'] : (int) ($qf['selected_chapter'] ?? 0);
$q_correct = $is_edit ? strtolower((string) $q['correct_option']) : 'a';
$q_image = $is_edit && !empty($q['image_url']) ? app_path($q['image_url']) : '';
?>
<div class="soru-duzen">
    <form method="post" enctype="multipart/form-data" id="soruForm" data-kayitli-gorsel="<?= e($q_image) ?>">
        <?= csrf_field() ?>
        <div class="alan">
            <label for="soruDers">Konu</label>
            <select class="secim" id="soruDers" name="chapter_id" required>
                <?php if (!$q_chapter): ?><option value="">Konu seç</option><?php endif; ?>
                <?php foreach ($qf['chapters'] as $c): ?>
                <option value="<?= (int) $c['id'] ?>"<?= (int) $c['id'] === $q_chapter ? ' selected' : '' ?>><?= e($c['lang_name']) ?> · <?= (int) $c['list_order'] ?>. <?= e($c['title']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="alan">
            <label for="questionText">Soru metni</label>
            <textarea class="metin" id="questionText" name="question_text" rows="3" required><?= e($q['question_text'] ?? '') ?></textarea>
        </div>

        <div class="sik-dizi">
            <?php foreach (['a', 'b', 'c', 'd'] as $o): ?>
            <div class="alan">
                <label for="opt<?= strtoupper($o) ?>"><?= strtoupper($o) ?> şıkkı</label>
                <input class="girdi" type="text" id="opt<?= strtoupper($o) ?>" name="option_<?= $o ?>" maxlength="255" value="<?= e($q['option_' . $o] ?? '') ?>" required>
            </div>
            <?php endforeach; ?>
            <div class="alan">
                <label for="optE">E şıkkı</label>
                <input class="girdi" type="text" id="optE" name="option_e" maxlength="255" value="<?= e($q['option_e'] ?? '') ?>" aria-describedby="eIpucu">
                <span class="alan__ipucu" id="eIpucu">KPSS soruları beş şıklıdır. Boş bırakırsan soru dört şıkla gösterilir.</span>
            </div>
        </div>

        <div class="alan">
            <label for="correctOpt">Doğru cevap</label>
            <select class="secim" id="correctOpt" name="correct_option" required>
                <?php foreach (['a', 'b', 'c', 'd', 'e'] as $o): ?>
                <option value="<?= $o ?>"<?= $q_correct === $o ? ' selected' : '' ?>><?= strtoupper($o) ?> şıkkı</option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="alan">
            <label for="soruCozum">Çözüm (isteğe bağlı)</label>
            <textarea class="metin" id="soruCozum" name="explanation" rows="3" maxlength="4000" aria-describedby="cozumIpucu"><?= e($q['explanation'] ?? '') ?></textarea>
            <span class="alan__ipucu" id="cozumIpucu">Test bitince yanlış yapan öğrenciye gösterilir. Neden doğru olduğunu bir iki cümleyle yaz.</span>
        </div>

        <div class="alan">
            <label for="questionImage">Görsel (isteğe bağlı)</label>
            <?php if ($q_image !== ''): ?>
            <div class="soru-gorsel">
                <img src="<?= e($q_image) ?>" alt="Sorunun şimdiki görseli">
                <label class="onay"><input type="checkbox" name="remove_image" value="1" id="gorselKaldir">Şimdiki görseli kaldır</label>
            </div>
            <?php endif; ?>
            <input class="girdi" type="file" id="questionImage" name="question_image" accept=".jpg,.jpeg,.png,.gif,.webp" aria-describedby="gorselIpucu">
            <span class="alan__ipucu" id="gorselIpucu">JPG, PNG, GIF ya da WEBP; en fazla 5 MB.<?= $q_image !== '' ? ' Yeni görsel yüklersen eskisi silinir.' : '' ?></span>
        </div>

        <div class="alan">
            <label for="codeSnippet">Ek metin / öncül (isteğe bağlı)</label>
            <textarea class="metin" id="codeSnippet" name="code_snippet" rows="5" aria-describedby="kodIpucu"><?= e($q['code_snippet'] ?? '') ?></textarea>
            <span class="alan__ipucu" id="kodIpucu">Sorunun dayandığı paragraf, tablo ya da öncüller (I, II, III). Soru kökünün üstünde, yazdığın gibi düz metin olarak gösterilir.</span>
        </div>

        <div class="alan">
            <label for="soruTarzi">Soru tarzı</label>
            <?php $q_style = isset(QUESTION_STYLES[$q['style'] ?? '']) ? $q['style'] : 'konu'; ?>
            <select class="secim" id="soruTarzi" name="style" aria-describedby="tarzIpucu">
                <?php foreach (QUESTION_STYLES as $style_key => $style_label): ?>
                    <option value="<?= e($style_key) ?>"<?= $q_style === $style_key ? ' selected' : '' ?>><?= e($style_label) ?></option>
                <?php endforeach; ?>
            </select>
            <span class="alan__ipucu" id="tarzIpucu">Konu testi soruları konunun testinde, mini ve tam denemede çıkar. ÖSYM tarzı sorular yalnızca seçtiğin denemede çıkar; her denemede 120 soru vardır. Gerçek sınav sorusu ekleme; soruların telif hakkı ÖSYM'dedir.</span>
        </div>

        <div class="form-eylem">
            <button class="dugme dugme--ana" type="submit" name="<?= e($qf['submit_name']) ?>" value="1"><?= e($qf['submit_label']) ?></button>
            <a class="dugme" href="<?= e($qf['cancel_url']) ?>">Vazgeç</a>
        </div>
    </form>

    <section class="pano soru-onizleme" aria-labelledby="soruOnizlemeBas">
        <div class="pano__bas">
            <h2 id="soruOnizlemeBas">Önizleme</h2>
            <span class="soluk kucuk">Öğrencinin konu testinde göreceği görünüm</span>
        </div>
        <div class="yigin">
            <div class="yazi" id="previewCodeContent" hidden></div>
            <p class="soru-onizleme__metin" id="previewQuestion"></p>
            <img class="soru-onizleme__gorsel" id="previewImageEl" src="<?= e($q_image) ?>" alt="Soru görseli"<?= $q_image === '' ? ' hidden' : '' ?>>
            <div class="yigin">
                <?php foreach (['A', 'B', 'C', 'D', 'E'] as $o): ?>
                <label class="secenek" id="previewOpt<?= $o ?>">
                    <input type="radio" disabled>
                    <span class="secenek__kutu">
                        <span class="secenek__harf"><?= $o ?></span>
                        <span data-metin></span>
                        <span class="etiketcik etiketcik--firuze" data-dogru hidden><i class="fa-solid fa-check" aria-hidden="true"></i>Doğru cevap</span>
                    </span>
                </label>
                <?php endforeach; ?>
            </div>
            <div class="soru-onizleme__cozum" id="previewCozum" hidden>
                <strong>Çözüm</strong>
                <p data-metin></p>
            </div>
        </div>
    </section>
</div>

