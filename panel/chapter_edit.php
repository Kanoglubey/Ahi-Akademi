<?php
// Konu düzenleme editörü (admin ve öğretmen ortak). Sarmalayıcı dosyadan çağrılır.
if (!isset($panel, $user, $pdo)) {
    http_response_code(403);
    exit;
}

$chapter_id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM chapters WHERE id = ?");
$stmt->execute([$chapter_id]);
$chapter = $stmt->fetch();
if (!$chapter) {
    panel_redirect($panel['chapters'], 'error', 'Konu bulunamadı.');
}
denyUnless(canManageLanguage($pdo, $user, $chapter['language_id']));

$self = $panel['chapter_edit'] . '?id=' . $chapter_id;

// Veri Güncelleme
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $title = panel_post_str('title');
    $order = (int) ($_POST['list_order'] ?? 0);
    $content = sanitizeContentHtml(isset($_POST['content']) && is_string($_POST['content']) ? $_POST['content'] : '');

    if ($title === '' || mb_strlen($title) > 100) {
        panel_redirect($self, 'error', 'Konu başlığını yaz (en fazla 100 karakter).');
    }
    if ($order <= 0) {
        panel_redirect($self, 'error', 'Sıra numarası 1 ya da daha büyük olmalı.');
    }

    // XP sıraya bağlı olduğu için sıra değişince birlikte güncellenir
    $update = $pdo->prepare("UPDATE chapters SET title=?, list_order=?, content=?, xp_reward=? WHERE id=?");
    $update->execute([$title, $order, $content, panel_chapter_xp($order), $chapter_id]);
    panel_redirect($self, 'success', 'Konu kaydedildi.');
}

// Ders adı (başlıkta gösterilir)
$l_stmt = $pdo->prepare("SELECT name FROM languages WHERE id = ?");
$l_stmt->execute([$chapter['language_id']]);
$lang_name = (string) $l_stmt->fetchColumn();

$q_stmt = $pdo->prepare("SELECT COUNT(*) FROM questions WHERE chapter_id = ?");
$q_stmt->execute([$chapter_id]);
$question_count = (int) $q_stmt->fetchColumn();

$page_title = 'Konuyu düzenle: ' . $chapter['title'];
$active_nav = 'courses';
$extra_css = ['css/pages/ders.css', 'css/pages/editor.css'];
$close_btn = '<button type="button" class="dugme dugme--simge dugme--duz" data-pencere-kapat aria-label="Kapat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <a class="geri" href="<?= e($panel['chapters']) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Konulara dön</a>
        <header class="sayfa-bas">
            <div>
                <h1>Konuyu düzenle</h1>
                <p><?= e($lang_name) ?> · <?= (int) $chapter['list_order'] ?>. konu ·
                    <?php if ($question_count): ?><?= $question_count ?> soru<?php else: ?>henüz soru yok<?php endif; ?></p>
            </div>
            <div class="sayfa-bas__eylem">
                <a class="dugme" href="<?= e($panel['questions']) ?>?chapter_id=<?= $chapter_id ?>"><i class="fa-solid fa-circle-question" aria-hidden="true"></i>Konunun soruları</a>
                <button class="dugme dugme--ana" type="submit" form="dersForm">Değişiklikleri kaydet</button>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <form method="post" id="dersForm">
            <?= csrf_field() ?>
            <div class="editor-ust">
                <div class="alan">
                    <label for="dersSira">Sıra</label>
                    <input class="girdi" type="number" id="dersSira" name="list_order" min="1" value="<?= (int) $chapter['list_order'] ?>" required>
                </div>
                <div class="alan">
                    <label for="dersBaslik">Konu başlığı</label>
                    <input class="girdi" type="text" id="dersBaslik" name="title" maxlength="100" value="<?= e($chapter['title']) ?>" required>
                </div>
            </div>

            <div class="editor-arac" role="toolbar" aria-label="İçeriğe ekle">
                <button type="button" class="dugme dugme--kucuk" data-ekle="baslik"><i class="fa-solid fa-heading" aria-hidden="true"></i>Başlık</button>
                <button type="button" class="dugme dugme--kucuk" data-ekle="paragraf"><i class="fa-solid fa-paragraph" aria-hidden="true"></i>Paragraf</button>
                <button type="button" class="dugme dugme--kucuk" data-ekle="liste"><i class="fa-solid fa-list-ul" aria-hidden="true"></i>Liste</button>
                <button type="button" class="dugme dugme--kucuk" data-ekle="tablo"><i class="fa-solid fa-table" aria-hidden="true"></i>Tablo</button>
                <button type="button" class="dugme dugme--kucuk" data-ekle="alinti"><i class="fa-solid fa-quote-left" aria-hidden="true"></i>Alıntı</button>
                <button type="button" class="dugme dugme--kucuk" data-ekle="bilgi"><i class="fa-solid fa-circle-info" aria-hidden="true"></i>Bilgi notu</button>
                <button type="button" class="dugme dugme--kucuk" data-pencere-ac="pencere-gorsel"><i class="fa-solid fa-image" aria-hidden="true"></i>Görsel</button>
                <button type="button" class="dugme dugme--kucuk" data-pencere-ac="pencere-video"><i class="fa-solid fa-video" aria-hidden="true"></i>Video</button>
                <button type="button" class="dugme dugme--kucuk" data-pencere-ac="pencere-docx"><i class="fa-solid fa-file-word" aria-hidden="true"></i>Word'den aktar</button>
            </div>
            <p class="alan__ipucu editor-ipucu">Metni seçip bir düğmeye basarsan seçim o biçime sarılır; seçim yoksa doldurman için boş bir kalıp eklenir.</p>

            <div class="haplar editor-sekme">
                <button type="button" class="hap" data-gorunum-sec="duzenle" aria-pressed="true">Düzenle</button>
                <button type="button" class="hap" data-gorunum-sec="onizle" aria-pressed="false">Önizle</button>
            </div>

            <div class="editor-ikili" id="editorIkili" data-gorunum="duzenle"
                data-kok="<?= e(app_path('')) ?>" data-yukle="<?= e($panel['upload_media']) ?>" data-docx="<?= e(app_path('parse_docx.php')) ?>">
                <div class="editor-bolme editor-bolme--yazi">
                    <label class="editor-bolme__bas" for="chapterContent">İçerik (HTML)</label>
                    <textarea class="metin metin--kod" name="content" id="chapterContent"><?= e($chapter['content']) ?></textarea>
                </div>
                <div class="editor-bolme editor-bolme--onizleme">
                    <div class="editor-bolme__bas" id="onizlemeBas">Önizleme: öğrencinin göreceği görünüm</div>
                    <div class="editor-onizleme" aria-labelledby="onizlemeBas" role="region" tabindex="0">
                        <div class="yazi" id="livePreview"></div>
                    </div>
                </div>
            </div>

            <div class="editor-kaydet">
                <button class="dugme dugme--ana" type="submit">Değişiklikleri kaydet</button>
                <a class="dugme" href="<?= e($panel['chapters']) ?>">Vazgeç</a>
                <span class="editor-durum" id="editorDurum" role="status"></span>
            </div>
        </form>
    </div></main>
</div>

<?php
// Görsel ve video pencereleri aynı alanları kullanır
$media = [
    'gorsel' => ['Görsel ekle', 'Görsel adresi', 'https://… ya da dosya yükle', '.jpg,.jpeg,.png,.gif,.webp', 'JPG, PNG, GIF ya da WEBP; en fazla 5 MB.', 'Görseli ekle'],
    'video' => ['Video ekle', 'Video adresi', 'YouTube bağlantısı ya da .mp4 adresi', '.mp4,.webm', 'YouTube bağlantısı yapıştır ya da MP4 / WEBM yükle; en fazla ' . (int) floor(uploadLimitBytes(50 * 1048576) / 1048576) . ' MB.', 'Videoyu ekle'],
];
foreach ($media as $key => [$m_title, $m_label, $m_ph, $m_accept, $m_hint, $m_submit]):
?>
<dialog class="pencere pencere--genis" id="pencere-<?= $key ?>" data-medya="<?= $key ?>">
    <div class="pencere__bas"><h2><?= $m_title ?></h2><?= $close_btn ?></div>
    <div class="pencere__govde">
        <div class="alan">
            <label for="<?= $key ?>-adres"><?= $m_label ?></label>
            <div class="yukle-satir">
                <input class="girdi" type="text" id="<?= $key ?>-adres" data-alan="adres" placeholder="<?= $m_ph ?>">
                <label class="dugme" for="<?= $key ?>-dosya"><i class="fa-solid fa-upload" aria-hidden="true"></i>Dosya yükle</label>
                <input class="gorunmez" type="file" id="<?= $key ?>-dosya" data-alan="dosya" accept="<?= $m_accept ?>">
            </div>
            <span class="alan__ipucu"><?= $m_hint ?></span>
            <span class="sablon-durum" data-durum role="status"></span>
        </div>
        <div class="alan">
            <label for="<?= $key ?>-aciklama">Açıklama</label>
            <input class="girdi" type="text" id="<?= $key ?>-aciklama" data-alan="aciklama">
            <?php if ($key === 'gorsel'): ?><span class="alan__ipucu">Görselin altında görünür; ekran okuyucular da bunu okur.</span><?php endif; ?>
        </div>
        <div class="sablon-ikili">
            <div class="alan">
                <label for="<?= $key ?>-hiza">Yerleşim</label>
                <select class="secim" id="<?= $key ?>-hiza" data-alan="hiza">
                    <option value="align-center">Ortada, açıklama altta</option>
                    <option value="align-left">Solda, açıklama sağda</option>
                    <option value="align-right">Sağda, açıklama solda</option>
                </select>
            </div>
            <div class="alan">
                <label for="<?= $key ?>-zemin">Zemin</label>
                <select class="secim" id="<?= $key ?>-zemin" data-alan="zemin">
                    <option value="bg-transparent">Zeminsiz</option>
                    <option value="bg-gray">Açık gri</option>
                    <option value="bg-blue">Kobalt</option>
                    <option value="bg-green">Firuze</option>
                    <option value="bg-orange">Pirinç</option>
                    <option value="bg-dark">Koyu</option>
                </select>
            </div>
        </div>
        <div class="sablon-onizleme"><div class="sablon-onizleme__bas">Önizleme</div><div class="yazi" data-medya-onizleme></div></div>
    </div>
    <div class="pencere__alt">
        <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
        <button type="button" class="dugme dugme--ana" data-medya-ekle><?= $m_submit ?></button>
    </div>
</dialog>
<?php endforeach; ?>

<dialog class="pencere" id="pencere-docx">
    <div class="pencere__bas"><h2>Word'den içerik aktar</h2><?= $close_btn ?></div>
    <div class="pencere__govde">
        <button type="button" class="birak" id="docxBirak">
            <i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i>
            <span>Dosyayı buraya bırak ya da seçmek için tıkla</span>
            <span class="soluk kucuk">.docx · en fazla 5 MB</span>
        </button>
        <input class="gorunmez" type="file" id="docxDosya" accept=".docx" aria-label="Word dosyası seç" tabindex="-1">
        <p class="sablon-durum" id="docxDurum" role="status"></p>
        <div class="sablon-onizleme" id="docxOnizlemeSar" hidden>
            <div class="sablon-onizleme__bas">Aktarılacak içerik</div>
            <div class="docx-onizleme yazi" id="docxOnizleme"></div>
        </div>
    </div>
    <div class="pencere__alt">
        <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
        <button type="button" class="dugme dugme--ana" id="docxEkle" disabled>İçeriğe ekle</button>
    </div>
</dialog>

<?= panel_script('panel/editor.js') ?>
</body>
</html>
