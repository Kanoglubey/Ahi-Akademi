<?php
// Soru düzenleme (admin ve öğretmen ortak). Sarmalayıcı dosyadan çağrılır.
if (!isset($panel, $user, $pdo)) {
    http_response_code(403);
    exit;
}

$q_id = (int) ($_GET['id'] ?? 0);
$stmt = $pdo->prepare("SELECT * FROM questions WHERE id = ?");
$stmt->execute([$q_id]);
$q = $stmt->fetch();
if (!$q) {
    panel_redirect($panel['questions'], 'error', 'Soru bulunamadı.');
}
denyUnless(canManageChapter($pdo, $user, $q['chapter_id']));

$self = $panel['question_edit'] . '?id=' . $q_id;

// --- GÜNCELLEME İŞLEMİ ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    $in = panel_question_input();
    if (isset($in['error'])) {
        panel_redirect($self, 'error', $in['error']);
    }
    $d = $in['data'];
    // Soru başka bir konuya taşınıyorsa hedef konu da yönetilebilir olmalı
    denyUnless(canManageChapter($pdo, $user, $d['chapter_id']));

    $img = panel_question_image_upload();
    if (isset($img['error'])) {
        panel_redirect($self, 'error', $img['error']);
    }

    $image_url = $q['image_url'];
    if ($img['path'] !== null) {
        delete_upload($q['image_url']);
        $image_url = $img['path'];
    } elseif (!empty($_POST['remove_image'])) {
        delete_upload($q['image_url']);
        $image_url = null;
    }

    $stmt = $pdo->prepare("UPDATE questions SET chapter_id=?, question_text=?, code_snippet=?, image_url=?, option_a=?, option_b=?, option_c=?, option_d=?, option_e=?, correct_option=?, explanation=?, style=? WHERE id=?");
    $stmt->execute([$d['chapter_id'], $d['question_text'], $d['code_snippet'], $image_url, $d['option_a'], $d['option_b'], $d['option_c'], $d['option_d'], $d['option_e'], $d['correct_option'], $d['explanation'], $d['style'], $q_id]);
    panel_redirect($self, 'success', 'Soru kaydedildi.');
}

$back_url = $panel['questions'] . '?chapter_id=' . (int) $q['chapter_id'];
$qf = ['question' => $q, 'chapters' => panel_chapters($pdo, $user), 'selected_chapter' => (int) $q['chapter_id'],
    'submit_name' => 'update_question', 'submit_label' => 'Değişiklikleri kaydet', 'cancel_url' => $back_url];

$page_title = 'Soruyu düzenle';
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
        <a class="geri" href="<?= e($back_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Konunun sorularına dön</a>
        <header class="sayfa-bas">
            <div>
                <h1>Soruyu düzenle</h1>
                <p>Değişiklikler kaydedince konu testinde hemen geçerli olur.</p>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <?php require __DIR__ . '/_question_form.php'; ?>
    </div></main>
</div>
<?= panel_script('panel/soru.js') ?>
</body>
</html>
