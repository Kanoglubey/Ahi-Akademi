<?php
// Soru listesi + yeni soru ekleme (admin ve öğretmen ortak). Sarmalayıcı dosyadan çağrılır.
if (!isset($panel, $user, $pdo)) {
    http_response_code(403);
    exit;
}

$self = $panel['questions'];

// --- İŞLEMLER ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (isset($_POST['add_question'])) {
        $in = panel_question_input();
        // Hata olursa yazar aynı forma döner
        $back_chapter = (int) ($_POST['chapter_id'] ?? 0);
        $form_url = $self . '?new=1' . ($back_chapter > 0 ? '&chapter_id=' . $back_chapter : '');
        if (isset($in['error'])) {
            panel_redirect($back_chapter > 0 && !canManageChapter($pdo, $user, $back_chapter) ? $self : $form_url, 'error', $in['error']);
        }
        $d = $in['data'];
        denyUnless(canManageChapter($pdo, $user, $d['chapter_id']));

        $img = panel_question_image_upload();
        if (isset($img['error'])) {
            panel_redirect($form_url, 'error', $img['error']);
        }

        $stmt = $pdo->prepare("INSERT INTO questions (chapter_id, question_text, code_snippet, image_url, option_a, option_b, option_c, option_d, option_e, correct_option, explanation, style) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$d['chapter_id'], $d['question_text'], $d['code_snippet'], $img['path'], $d['option_a'], $d['option_b'], $d['option_c'], $d['option_d'], $d['option_e'], $d['correct_option'], $d['explanation'], $d['style']]);
        panel_redirect($self . '?chapter_id=' . $d['chapter_id'], 'success', 'Soru eklendi.');
    }

    if (isset($_POST['delete_question'])) {
        $question_id = (int) $_POST['delete_question'];
        denyUnless(canManageQuestion($pdo, $user, $question_id));

        $stmt = $pdo->prepare("SELECT image_url, chapter_id FROM questions WHERE id = ?");
        $stmt->execute([$question_id]);
        $row = $stmt->fetch();
        delete_upload($row['image_url']);
        $pdo->prepare("DELETE FROM questions WHERE id = ?")->execute([$question_id]);

        $back = (int) ($_POST['return_chapter'] ?? 0);
        panel_redirect($self . ($back ? '?chapter_id=' . $back : ''), 'success', 'Soru silindi.');
    }

    panel_redirect($self);
}

// --- VERİ ÇEKME ---
$all_chapters = panel_chapters($pdo, $user);

// Süzgeç
$filter_chapter = (int) ($_GET['chapter_id'] ?? 0);
if ($filter_chapter) {
    denyUnless(canManageChapter($pdo, $user, $filter_chapter));
}
$show_form = isset($_GET['new']);
$list_url = $self . ($filter_chapter ? '?chapter_id=' . $filter_chapter : '');

// Soruları konuya göre grupla (tek sorgu)
$groups = [];
$total = 0;
// Konu seçilmediyse tek dersin soruları gösterilir; yüzlerce soruyu tek sayfaya dökmemek için.
$lang_tabs = [];
foreach ($all_chapters as $c) {
    $lang_tabs[(int) $c['language_id']] = $c['lang_name'];
}
$filter_lang = (int) ($_GET['lang_id'] ?? 0);
if (!isset($lang_tabs[$filter_lang])) {
    $filter_lang = $lang_tabs ? (int) array_key_first($lang_tabs) : 0;
}
if ($filter_chapter) {
    foreach ($all_chapters as $c) {
        if ((int) $c['id'] === $filter_chapter) { $filter_lang = (int) $c['language_id']; break; }
    }
}
$chapter_ids = $filter_chapter ? [$filter_chapter] : [];
if (!$filter_chapter) {
    foreach ($all_chapters as $c) {
        if ((int) $c['language_id'] === $filter_lang) { $chapter_ids[] = (int) $c['id']; }
    }
}
if ($chapter_ids && !$show_form) {
    $in = implode(',', array_fill(0, count($chapter_ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM questions WHERE chapter_id IN ($in) ORDER BY id DESC");
    $stmt->execute($chapter_ids);
    $grouped = [];
    foreach ($stmt->fetchAll() as $row) {
        $grouped[$row['chapter_id']][] = $row;
        $total++;
    }
    foreach ($all_chapters as $ch) {
        if (!empty($grouped[$ch['id']])) {
            $groups[] = ['chapter' => $ch, 'questions' => $grouped[$ch['id']]];
        }
    }
}

$page_title = $show_form ? 'Yeni soru' : 'Sorular';
$active_nav = 'questions';
$extra_css = ['css/pages/ders.css', 'css/pages/editor.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
<?php if ($show_form): ?>
        <a class="geri" href="<?= e($list_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Sorulara dön</a>
        <header class="sayfa-bas">
            <div>
                <h1>Yeni soru</h1>
                <p>KPSS soruları beş şıklıdır. Soruyu yaz, doğru cevabı seç; öğrencinin göreceği hali önizlemede görürsün.</p>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <?php if (!$all_chapters): ?>
        <div class="bos">
            <h3>Önce bir konu gerekli</h3>
            <p>Sorular konulara bağlıdır. Bir konu ekle, sonra sorusunu yaz.</p>
            <a class="dugme" href="<?= e($panel['chapters']) ?>">Konulara git</a>
        </div>
        <?php else: ?>
        <?php
        $qf = ['question' => null, 'chapters' => $all_chapters, 'selected_chapter' => $filter_chapter,
            'submit_name' => 'add_question', 'submit_label' => 'Soruyu ekle', 'cancel_url' => $list_url];
        require __DIR__ . '/_question_form.php';
        ?>
        <?php endif; ?>
<?php else: ?>
        <header class="sayfa-bas">
            <div>
                <h1>Sorular</h1>
                <p><?= $filter_chapter ? 'Seçili konuda' : e(($lang_tabs[$filter_lang] ?? 'Tüm') . ' dersinde') ?> <?= $total ?> soru. Doğru şık işaretli gösterilir.</p>
            </div>
            <?php if ($all_chapters): ?>
            <div class="sayfa-bas__eylem">
                <a class="dugme" href="<?= e(app_path('panel/soru_ice_aktar.php')) ?><?= $filter_chapter ? '?chapter_id=' . $filter_chapter : '' ?>"><i class="fa-solid fa-file-arrow-up" aria-hidden="true"></i>Toplu yükle</a>
                <a class="dugme dugme--ana" href="<?= e($self) ?>?new=1<?= $filter_chapter ? '&amp;chapter_id=' . $filter_chapter : '' ?>"><i class="fa-solid fa-plus" aria-hidden="true"></i>Yeni soru</a>
            </div>
            <?php endif; ?>
        </header>

        <?= panel_flash_render() ?>

        <?php if (count($lang_tabs) > 1): ?>
        <nav class="sira haplar" aria-label="Ders">
            <?php foreach ($lang_tabs as $lid => $lname): ?>
            <a class="hap<?= $lid === $filter_lang ? ' hap--secili' : '' ?>" href="<?= e($self) ?>?lang_id=<?= (int) $lid ?>"<?= $lid === $filter_lang ? ' aria-current="true"' : '' ?>><?= e($lname) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php if ($all_chapters): ?>
        <form method="get" class="suzgec">
            <input type="hidden" name="lang_id" value="<?= (int) $filter_lang ?>">
            <div class="alan">
                <label for="suzDers">Konu</label>
                <select class="secim" id="suzDers" name="chapter_id" data-kendiliginden-gonder>
                    <option value="">Bu dersin tüm konuları</option>
                    <?php foreach ($all_chapters as $c): if ((int) $c['language_id'] !== $filter_lang) continue; ?>
                    <option value="<?= (int) $c['id'] ?>"<?= $filter_chapter === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['lang_name']) ?> · <?= (int) $c['list_order'] ?>. <?= e($c['title']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <noscript><button class="dugme" type="submit">Süz</button></noscript>
        </form>
        <?php endif; ?>

        <?php if (!$groups): ?>
        <div class="bos">
            <?php if (!$all_chapters): ?>
            <h3>Henüz konu yok</h3>
            <p>Sorular konulara bağlıdır. Önce bir konu ekle.</p>
            <a class="dugme" href="<?= e($panel['chapters']) ?>">Konulara git</a>
            <?php elseif ($filter_chapter): ?>
            <h3>Bu konuda soru yok</h3>
            <p>Sorusu olmayan konunun testi açılmaz. İlk soruyu ekle.</p>
            <a class="dugme" href="<?= e($self) ?>?new=1&amp;chapter_id=<?= $filter_chapter ?>">Bu konuya soru ekle</a>
            <?php else: ?>
            <h3>Henüz soru yok</h3>
            <p>Her konunun testi buradaki sorulardan oluşur.</p>
            <a class="dugme" href="<?= e($self) ?>?new=1">Yeni soru</a>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php foreach ($groups as $g): $ch = $g['chapter']; ?>
        <section class="bolum">
            <div class="bolum__bas">
                <h2><?= e($ch['title']) ?></h2>
                <span class="soluk kucuk"><?= e($ch['lang_name']) ?> · <?= (int) $ch['list_order'] ?>. konu · <?= count($g['questions']) ?> soru</span>
            </div>
            <div class="pano">
                <ul class="liste">
                    <?php foreach ($g['questions'] as $q): $correct = strtolower((string) $q['correct_option']); ?>
                    <li class="liste__satir soru-satir">
                        <div class="liste__govde">
                            <strong><?= e(mb_strlen($q['question_text']) > 160 ? mb_substr($q['question_text'], 0, 160) . '…' : $q['question_text']) ?></strong>
                            <?php $longest = max(array_map(fn($o) => mb_strlen((string) $q['option_' . $o]), ['a', 'b', 'c', 'd', 'e'])); ?>
                            <ol class="soru-sik<?= $longest <= 16 ? ' soru-sik--kisa' : '' ?>">
                                <?php foreach (['a', 'b', 'c', 'd', 'e'] as $o): if ($o === 'e' && trim((string) $q['option_e']) === '') continue; ?>
                                <li<?= $o === $correct ? ' class="dogru"' : '' ?>>
                                    <b><?= strtoupper($o) ?></b>
                                    <span><?= e($q['option_' . $o]) ?><?php if ($o === $correct): ?>&nbsp;<i class="fa-solid fa-check" aria-hidden="true"></i><span class="gorunmez"> (doğru cevap)</span><?php endif; ?></span>
                                </li>
                                <?php endforeach; ?>
                            </ol>
                            <?php $no_explanation = trim((string) $q['explanation']) === ''; ?>
                            <?php $is_osym = isOsymStyle($q['style'] ?? 'konu'); ?>
                            <?php if ($q['code_snippet'] || $q['image_url'] || $no_explanation || $is_osym): ?>
                            <div class="soru-ek">
                                <?php if ($is_osym): ?><span class="etiketcik etiketcik--firuze"><i class="fa-solid fa-stopwatch" aria-hidden="true"></i><?= e(str_replace(' sorusu', '', QUESTION_STYLES[$q['style']] ?? 'ÖSYM tarzı')) ?></span><?php endif; ?>
                                <?php if ($no_explanation): ?><span class="etiketcik etiketcik--kiremit"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>Çözümü yok</span><?php endif; ?>
                                <?php if ($q['code_snippet']): ?><span class="etiketcik"><i class="fa-solid fa-align-left" aria-hidden="true"></i>Ek metin var</span><?php endif; ?>
                                <?php if ($q['image_url']): ?><span class="etiketcik"><i class="fa-solid fa-image" aria-hidden="true"></i>Görsel var</span><?php endif; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="soru-satir__eylem">
                            <a class="dugme dugme--kucuk" href="<?= e($panel['question_edit']) ?>?id=<?= (int) $q['id'] ?>">Düzenle</a>
                            <form method="post" class="satir-form" data-onay="Bu soru silinecek. Bu işlem geri alınamaz. Silinsin mi?">
                                <?= csrf_field() ?>
                                <input type="hidden" name="return_chapter" value="<?= $filter_chapter ?>">
                                <button class="dugme dugme--kucuk dugme--sil" type="submit" name="delete_question" value="<?= (int) $q['id'] ?>">Sil</button>
                            </form>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </section>
        <?php endforeach; ?>
<?php endif; ?>
    </div></main>
</div>
<?php if ($show_form): ?>
<?= panel_script('panel/soru.js') ?>
<?php else: ?>
<?= panel_script('panel/liste.js') ?>
<?php endif; ?>
</body>
</html>
