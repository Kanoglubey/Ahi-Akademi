<?php
require '../db.php';
require '../functions.php';
require __DIR__ . '/_helpers.php';
session_start();

// CSV'den toplu soru yükleme. Admin her konuya, öğretmen yalnız kendi derslerinin konularına yükler.
$user = requireRole($pdo, ['admin', 'teacher']);
$area = $user['role'] === 'admin' ? 'admin' : 'teacher';
$panel = panel_context($area);
$questions_url = app_path($area . '/' . $panel['questions']);
$self = 'soru_ice_aktar.php';

// Örnek şablon: Excel'in Türkçe karakterleri tanıması için BOM'lu UTF-8
if (isset($_GET['sablon'])) {
    $rows = [
        ['soru', 'A', 'B', 'C', 'D', 'E', 'dogru', 'cozum'],
        ['Aşağıdaki sözcüklerden hangisi türemiş bir sözcüktür?', 'kitap', 'gözlük', 'masa', 'kalem', 'defter', 'b', '"Göz" köküne -lük yapım eki gelmiştir.'],
        ['Bir sayının 3 katının 5 fazlası 20 ise bu sayı kaçtır?', '3', '4', '5', '6', '7', 'c', '3x + 5 = 20 ise x = 5 olur.'],
    ];
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="soru-sablonu.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    foreach ($rows as $row) {
        fputcsv($out, $row, ';', '"', '');
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Sunucu sınırını aşan gövdede PHP alanları boş bırakır; CSRF hatası yerine anlaşılır mesaj verilir
    if (!$_POST && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        panel_redirect($self, 'error', 'Dosya çok büyük. En çok 1 MB yüklenebilir.');
    }
    csrf_verify();

    // 1. adım: önizleme
    if (isset($_POST['preview'])) {
        $chapter_id = (int) ($_POST['chapter_id'] ?? 0);
        $form_url = $self . ($chapter_id > 0 ? '?chapter_id=' . $chapter_id : '');
        if ($chapter_id <= 0) {
            panel_redirect($self, 'error', 'Soruların ekleneceği konuyu seç.');
        }
        denyUnless(canManageChapter($pdo, $user, $chapter_id));

        $file = $_FILES['csv_file'] ?? null;
        $has_file = is_array($file) && !is_array($file['error'] ?? []) && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if ($has_file) {
            if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $file['size'] > QUESTION_IMPORT_MAX_BYTES) {
                panel_redirect($form_url, 'error', 'Dosya çok büyük. En çok 1 MB yüklenebilir.');
            }
            if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                panel_redirect($form_url, 'error', 'Dosya yüklenemedi. Yeniden dene.');
            }
            if (!in_array(strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION)), ['csv', 'txt', 'tsv'], true)) {
                panel_redirect($form_url, 'error', 'Yalnızca .csv ya da .txt dosyası yüklenebilir. Excel dosyasını "CSV UTF-8" olarak kaydet.');
            }
            $text = (string) file_get_contents($file['tmp_name']);
        } else {
            $text = isset($_POST['csv_text']) && is_string($_POST['csv_text']) ? $_POST['csv_text'] : '';
        }

        $parsed = questionImportParse($text);
        if (isset($parsed['error'])) {
            panel_redirect($form_url, 'error', $parsed['error']);
        }
        $_SESSION['soru_aktar'] = ['chapter_id' => $chapter_id, 'rows' => $parsed['rows'], 'user_id' => (int) $user['id']];
        panel_redirect($self . '?onizleme=1');
    }

    // 2. adım: geçerli satırları ekle
    if (isset($_POST['import'])) {
        $draft = $_SESSION['soru_aktar'] ?? null;
        if (!is_array($draft) || (int) ($draft['user_id'] ?? 0) !== (int) $user['id']) {
            panel_redirect($self, 'error', 'Önizleme bulunamadı. Dosyayı yeniden yükle.');
        }
        $chapter_id = (int) $draft['chapter_id'];
        denyUnless(canManageChapter($pdo, $user, $chapter_id));

        $valid = array_filter($draft['rows'], fn($r) => !$r['errors']);
        $skipped = count($draft['rows']) - count($valid);
        if (!$valid) {
            panel_redirect($self . '?onizleme=1', 'error', 'Eklenecek geçerli satır yok.');
        }
        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("INSERT INTO questions (chapter_id, question_text, option_a, option_b, option_c, option_d, option_e, correct_option, explanation) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
            foreach ($valid as $r) {
                $d = $r['data'];
                $stmt->execute([$chapter_id, $d['question_text'], $d['option_a'], $d['option_b'], $d['option_c'], $d['option_d'], $d['option_e'], $d['correct_option'], $d['explanation']]);
            }
            $pdo->commit();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Toplu soru yükleme başarısız: ' . $e->getMessage());
            panel_redirect($self . '?onizleme=1', 'error', 'Sorular eklenemedi; hiçbir satır kaydedilmedi. Yeniden dene.');
        }
        unset($_SESSION['soru_aktar']);
        $msg = count($valid) . ' soru eklendi.' . ($skipped ? ' ' . $skipped . ' geçersiz satır atlandı.' : '');
        panel_redirect($questions_url . '?chapter_id=' . $chapter_id, 'success', $msg);
    }

    if (isset($_POST['cancel'])) {
        unset($_SESSION['soru_aktar']);
    }
    panel_redirect($self);
}

$all_chapters = panel_chapters($pdo, $user);

// Önizleme adımı
$draft = null;
$draft_chapter = null;
if (isset($_GET['onizleme'])) {
    $draft = $_SESSION['soru_aktar'] ?? null;
    if (!is_array($draft) || (int) ($draft['user_id'] ?? 0) !== (int) $user['id']) {
        panel_redirect($self, 'error', 'Önizleme bulunamadı. Dosyayı yeniden yükle.');
    }
    denyUnless(canManageChapter($pdo, $user, $draft['chapter_id']));
    foreach ($all_chapters as $c) {
        if ((int) $c['id'] === (int) $draft['chapter_id']) {
            $draft_chapter = $c;
        }
    }
    $valid_count = count(array_filter($draft['rows'], fn($r) => !$r['errors']));
    $invalid_count = count($draft['rows']) - $valid_count;
}

$selected_chapter = (int) ($_GET['chapter_id'] ?? 0);
if ($selected_chapter && !$draft) {
    denyUnless(canManageChapter($pdo, $user, $selected_chapter));
}
$back_url = $questions_url . ($selected_chapter ? '?chapter_id=' . $selected_chapter : '');

$page_title = 'Toplu soru yükle';
$active_nav = 'questions';
$extra_css = ['css/pages/yonetim.css', 'css/pages/yonetim-ek.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
<?php if ($draft): ?>
        <a class="geri" href="<?= e($self . '?chapter_id=' . (int) $draft['chapter_id']) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Yüklemeye dön</a>
        <header class="sayfa-bas">
            <div>
                <h1>Önizleme</h1>
                <p><?= $draft_chapter ? e($draft_chapter['lang_name'] . ' · ' . (int) $draft_chapter['list_order'] . '. ' . $draft_chapter['title']) : 'Seçili konu' ?> konusuna eklenecek sorular. Henüz hiçbir şey kaydedilmedi.</p>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <section class="pano aktar-ozet" aria-label="Özet">
            <dl class="olcu-sirasi">
                <div class="olcu"><dt>Okunan satır</dt><dd><?= count($draft['rows']) ?></dd></div>
                <div class="olcu"><dt>Geçerli</dt><dd><?= $valid_count ?></dd></div>
                <div class="olcu<?= $invalid_count ? ' olcu--uyari' : '' ?>"><dt>Geçersiz</dt><dd><?= $invalid_count ?></dd></div>
            </dl>
        </section>
        <?php if ($invalid_count): ?>
        <div class="uyari uyari--bilgi" role="status">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span>Geçersiz satırlar eklenmez. Hepsini eklemek istiyorsan dosyayı düzeltip yeniden yükle.</span>
        </div>
        <?php endif; ?>

        <div class="tablo-sar">
            <table class="tablo aktar-tablo">
                <thead>
                    <tr><th scope="col">Satır</th><th scope="col">Durum</th><th scope="col">Soru ve şıklar</th><th scope="col">Doğru</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($draft['rows'] as $r): $d = $r['data']; ?>
                    <tr>
                        <td class="sayi aktar-satir"><?= (int) $r['line'] ?></td>
                        <td>
                            <?php if ($r['errors']): ?>
                            <span class="etiketcik etiketcik--kiremit"><i class="fa-solid fa-xmark" aria-hidden="true"></i>Geçersiz</span>
                            <ul class="aktar-neden">
                                <?php foreach ($r['errors'] as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                            </ul>
                            <?php else: ?>
                            <span class="etiketcik etiketcik--firuze"><i class="fa-solid fa-check" aria-hidden="true"></i>Geçerli</span>
                            <?php endif; ?>
                        </td>
                        <td class="aktar-soru">
                            <?= $d['question_text'] !== '' ? e(mb_strlen($d['question_text']) > 200 ? mb_substr($d['question_text'], 0, 200) . '…' : $d['question_text']) : '<span class="soluk">(boş)</span>' ?>
                            <small><?php foreach (['a', 'b', 'c', 'd', 'e'] as $o): $v = (string) $d['option_' . $o]; if ($v === '') continue; ?><?= strtoupper($o) ?>) <?= e(mb_strlen($v) > 60 ? mb_substr($v, 0, 60) . '…' : $v) ?> &nbsp;<?php endforeach; ?></small>
                            <?php if ($d['explanation'] === null): ?><small>Çözüm yok</small><?php endif; ?>
                        </td>
                        <td class="aktar-dogru"><?= e(mb_strtoupper(mb_substr($d['correct_option'], 0, 10), 'UTF-8')) ?: '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <form method="post" class="form-eylem aktar-eylem">
            <?= csrf_field() ?>
            <?php if ($valid_count): ?>
            <button class="dugme dugme--ana" type="submit" name="import" value="1"><?= $valid_count ?> soruyu ekle</button>
            <?php endif; ?>
            <button class="dugme" type="submit" name="cancel" value="1">Vazgeç</button>
        </form>
<?php else: ?>
        <a class="geri" href="<?= e($back_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Sorulara dön</a>
        <header class="sayfa-bas">
            <div>
                <h1>Toplu soru yükle</h1>
                <p>Soruları Excel'de hazırla, CSV olarak yükle ya da satırları yapıştır. Eklemeden önce önizlemede denetlersin.</p>
            </div>
            <div class="sayfa-bas__eylem">
                <a class="dugme" href="<?= e($self) ?>?sablon=1"><i class="fa-solid fa-download" aria-hidden="true"></i>Örnek şablonu indir</a>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <?php if (!$all_chapters): ?>
        <div class="bos">
            <h3>Önce bir konu gerekli</h3>
            <p>Sorular konulara bağlıdır. Bir konu ekle, sonra sorularını yükle.</p>
            <a class="dugme" href="<?= e(app_path($area . '/' . $panel['chapters'])) ?>">Konulara git</a>
        </div>
        <?php else: ?>
        <div class="izgara izgara--yan">
            <section class="pano">
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="MAX_FILE_SIZE" value="<?= QUESTION_IMPORT_MAX_BYTES ?>">
                    <div class="alan">
                        <label for="aktarKonu">Konu</label>
                        <select class="secim" id="aktarKonu" name="chapter_id" required>
                            <option value="">Konu seç</option>
                            <?php foreach ($all_chapters as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"<?= $selected_chapter === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['lang_name']) ?> · <?= (int) $c['list_order'] ?>. <?= e($c['title']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="alan">
                        <label for="aktarDosya">CSV dosyası</label>
                        <input class="girdi" type="file" id="aktarDosya" name="csv_file" accept=".csv,.txt,.tsv,text/csv,text/plain" aria-describedby="aktarDosyaIpucu">
                        <span class="alan__ipucu" id="aktarDosyaIpucu">UTF-8, en çok 1 MB ve <?= QUESTION_IMPORT_MAX_ROWS ?> soru.</span>
                    </div>
                    <div class="aktar-ayrac" aria-hidden="true">ya da</div>
                    <div class="alan">
                        <label for="aktarMetin">Satırları yapıştır</label>
                        <textarea class="metin aktar-metin" id="aktarMetin" name="csv_text" spellcheck="false" aria-describedby="aktarMetinIpucu"></textarea>
                        <span class="alan__ipucu" id="aktarMetinIpucu">Excel'den kopyalanan hücreler doğrudan yapıştırılabilir. Dosya seçildiyse bu kutu dikkate alınmaz.</span>
                    </div>
                    <div class="form-eylem">
                        <button class="dugme dugme--ana" type="submit" name="preview" value="1">Önizle</button>
                    </div>
                </form>
            </section>
            <aside class="pano">
                <div class="pano__bas"><h2>Biçim</h2></div>
                <p class="kucuk">Her satır bir soru, sekiz sütun:</p>
                <pre class="aktar-bicim">soru;A;B;C;D;E;dogru;cozum</pre>
                <ul class="kucuk">
                    <li>Ayraç noktalı virgül ya da sekme.</li>
                    <li>İlk satır başlıksa atlanır.</li>
                    <li>A–D şıkları zorunlu, E ve çözüm boş kalabilir.</li>
                    <li><code>dogru</code> sütununa a, b, c, d ya da e yaz.</li>
                    <li>Şıklar en çok 255 karakter.</li>
                    <li>İçinde noktalı virgül ya da satır sonu geçen metni çift tırnak içine al.</li>
                </ul>
            </aside>
        </div>
        <?php endif; ?>
<?php endif; ?>
    </div></main>
</div>
</body>
</html>
