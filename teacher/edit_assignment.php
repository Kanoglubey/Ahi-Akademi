<?php
require '../db.php';
require '../functions.php';
require '../assignment_access.php';
session_start();

$user = requireRole($pdo, ['teacher']);

$id = (int) ($_GET['id'] ?? 0);
if (!$id) { header("Location: admin_assignments.php"); exit; }

// Sadece kendi ödevi
$stmt = $pdo->prepare("SELECT a.*, l.name as lang_name FROM assignments a LEFT JOIN languages l ON a.language_id = l.id WHERE a.id = ? AND a.teacher_id = ?");
$stmt->execute([$id, $_SESSION['user_id']]);
$assignment = $stmt->fetch();
if (!$assignment) { header("Location: admin_assignments.php"); exit; }

[$languages, $chapters] = assignmentLanguageOptions($pdo, $user);

$errors = [];
$form = [
    'title' => $assignment['title'],
    'description' => $assignment['description'],
    'language_id' => $assignment['language_id'],
    'chapter_id' => $assignment['chapter_id'],
    'due_date' => date('Y-m-d\TH:i', strtotime($assignment['due_date'])),
    'xp_reward' => $assignment['xp_reward'],
    'file_required' => $assignment['file_required'],
    'status' => $assignment['status'],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    [$data, $errors] = validateAssignmentInput($pdo, $user, $_POST);
    $form = $data;

    $attachment_path = $assignment['attachment_path'];
    $oldToDelete = null;
    $hasFile = isset($_FILES['attachment']) && is_array($_FILES['attachment'])
        && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE;

    if (!$errors && $hasFile) {
        $up = safe_upload($_FILES['attachment'], ASSIGNMENT_UPLOAD_DIR, ASSIGNMENT_ATTACHMENT_EXTS, ASSIGNMENT_ATTACHMENT_MAX_BYTES, 'ek');
        if ($up['ok']) {
            $oldToDelete = $assignment['attachment_path'];
            $attachment_path = $up['path'];
        } else {
            $errors[] = 'Ek dosya: ' . $up['error'];
        }
    } elseif (!$errors && ($_POST['remove_attachment'] ?? '') === '1') {
        $oldToDelete = $assignment['attachment_path'];
        $attachment_path = null;
    }

    if (!$errors) {
        $stmt = $pdo->prepare("UPDATE assignments SET title=?, description=?, attachment_path=?, due_date=?, xp_reward=?, file_required=?, status=?, language_id=?, chapter_id=? WHERE id=? AND teacher_id=?");
        $stmt->execute([$data['title'], $data['description'], $attachment_path, $data['due_sql'], $data['xp_reward'], $data['file_required'], $data['status'], $data['language_id'], $data['chapter_id'], $id, $_SESSION['user_id']]);
        // Eski ek, yeni kayıt başarıyla yazıldıktan sonra silinir
        delete_upload($oldToDelete);

        if ($assignment['status'] === 'draft' && $data['status'] === 'active') {
            notifyAssignmentAudience($pdo, $id, $data['title'], $data['language_id']);
        }
        header("Location: edit_assignment.php?id=$id&success=1");
        exit;
    }
}

$stmt = $pdo->prepare("
    SELECT s.*, u.username, u.avatar
    FROM assignment_submissions s
    JOIN users u ON s.student_id = u.id
    WHERE s.assignment_id = ?
    ORDER BY s.submitted_at DESC
");
$stmt->execute([$id]);
$submissions = $stmt->fetchAll();

$acceptAttr = '.' . implode(',.', ASSIGNMENT_ATTACHMENT_EXTS);
$gradedCount = count(array_filter($submissions, fn($s) => $s['status'] === 'graded'));

$page_title = 'Ödevi düzenle';
$active_nav = 'assignments';
$extra_css = ['css/pages/odev.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <a class="geri" href="admin_assignments.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Ödevlere dön</a>
        <header class="sayfa-bas">
            <div>
                <h1><?= e($assignment['title']) ?></h1>
                <p><?= $assignment['lang_name'] !== null ? e($assignment['lang_name']) . ' · ' : '' ?>son teslim <?= e(odevTarih($assignment['due_date'])) ?></p>
            </div>
        </header>

        <?php if ($errors): ?>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <div><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
            </div>
        <?php elseif (isset($_GET['success'])): ?>
            <div class="uyari uyari--basari" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Değişiklikler kaydedildi.</span></div>
        <?php endif; ?>

        <div class="izgara izgara--yan">
            <section class="pano" aria-labelledby="bilgi-baslik">
                <div class="pano__bas"><h2 id="bilgi-baslik">Ödev bilgileri</h2></div>
                <form method="post" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <div class="alan">
                        <label for="odevBaslik">Ödev başlığı</label>
                        <input class="girdi" type="text" id="odevBaslik" name="title" maxlength="255" value="<?= e($form['title']) ?>" required>
                    </div>
                    <div class="form-izgara">
                        <div class="alan">
                            <label for="langSelect">Ders</label>
                            <select class="secim" name="language_id" id="langSelect" required>
                                <option value="">Ders seç</option>
                                <?php foreach ($languages as $lang): ?>
                                    <option value="<?= (int) $lang['id'] ?>" <?= (int) $form['language_id'] === (int) $lang['id'] ? 'selected' : '' ?>><?= e($lang['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="alan">
                            <label for="chapterSelect">İlgili konu</label>
                            <select class="secim" name="chapter_id" id="chapterSelect">
                                <option value="">Belirli bir konu yok</option>
                            </select>
                        </div>
                    </div>
                    <div class="form-izgara">
                        <div class="alan">
                            <label for="odevTarih">Son teslim tarihi</label>
                            <input class="girdi" type="datetime-local" id="odevTarih" name="due_date" value="<?= e($form['due_date']) ?>" required>
                        </div>
                        <div class="alan">
                            <label for="odevXp">XP ödülü</label>
                            <input class="girdi" type="number" id="odevXp" name="xp_reward" value="<?= (int) $form['xp_reward'] ?>" min="0" max="200">
                        </div>
                        <div class="alan">
                            <label for="odevDurum">Durum</label>
                            <select class="secim" id="odevDurum" name="status">
                                <option value="active" <?= $form['status'] === 'active' ? 'selected' : '' ?>>Açık</option>
                                <option value="closed" <?= $form['status'] === 'closed' ? 'selected' : '' ?>>Kapalı (teslim alınmaz)</option>
                                <option value="draft" <?= $form['status'] === 'draft' ? 'selected' : '' ?>>Taslak</option>
                            </select>
                        </div>
                    </div>
                    <div class="alan">
                        <label for="odevAciklama">Açıklama</label>
                        <textarea class="metin" id="odevAciklama" name="description" rows="8" required><?= e($form['description']) ?></textarea>
                    </div>
                    <div class="alan">
                        <label for="odevEk">Ek dosya</label>
                        <?php if ($assignment['attachment_path']): ?>
                            <div class="sira">
                                <a class="dugme" href="../download.php?type=attachment&amp;id=<?= $id ?>"><i class="fa-solid fa-download" aria-hidden="true"></i>Mevcut eki indir (.<?= e(pathinfo($assignment['attachment_path'], PATHINFO_EXTENSION)) ?>)</a>
                                <label class="onay"><input type="checkbox" name="remove_attachment" value="1">Eki kaldır</label>
                            </div>
                        <?php endif; ?>
                        <input class="girdi" type="file" id="odevEk" name="attachment" accept="<?= e($acceptAttr) ?>">
                        <span class="alan__ipucu">PDF, DOCX, ZIP, PNG/JPG ya da TXT; en fazla 10 MB.<?= $assignment['attachment_path'] ? ' Yeni dosya yüklersen mevcut ekin yerini alır.' : '' ?></span>
                    </div>
                    <label class="onay"><input type="checkbox" name="file_required" <?= $form['file_required'] ? 'checked' : '' ?>>Öğrenci teslimde dosya yüklemek zorunda</label>
                    <div class="form-eylem">
                        <button class="dugme dugme--ana" type="submit">Değişiklikleri kaydet</button>
                        <a class="dugme" href="admin_assignments.php">Vazgeç</a>
                    </div>
                </form>
            </section>

            <section class="pano" aria-labelledby="teslim-baslik">
                <div class="pano__bas">
                    <h2 id="teslim-baslik">Teslimler</h2>
                    <?php if ($submissions): ?>
                        <span class="soluk kucuk sayi"><?= count($submissions) ?> teslim · <?= $gradedCount ?> notlandı</span>
                    <?php endif; ?>
                </div>
                <?php if (!$submissions): ?>
                    <div class="bos">
                        <h3>Henüz teslim yok</h3>
                        <p><?= $assignment['status'] === 'draft' ? 'Ödev taslak durumunda; öğrenciler görmüyor. Yayınlamak için durumu “Açık” yap.' : 'Öğrenciler teslim ettikçe burada görünür.' ?></p>
                    </div>
                <?php else: ?>
                    <ul class="liste">
                        <?php foreach ($submissions as $sub): ?>
                            <?php [$stText, $stClass] = teslimDurumu($sub, $assignment['due_date']); ?>
                            <li class="liste__satir liste__satir--sar odev-satir">
                                <img class="avatar" src="<?= getAvatar($sub['avatar'], $sub['username']) ?>" alt="">
                                <div class="liste__govde">
                                    <strong><?= e($sub['username']) ?></strong>
                                    <span><?= e(odevTarih($sub['submitted_at'])) ?></span>
                                </div>
                                <div class="sira">
                                    <span class="etiketcik <?= $stClass ?>"><?= e($stText) ?><?= $sub['grade'] !== null && $sub['status'] === 'graded' ? ' · ' . (int) $sub['grade'] . '/100' : '' ?></span>
                                    <a class="dugme<?= $sub['status'] === 'graded' ? '' : ' dugme--ana' ?>" href="grade_submission.php?id=<?= (int) $sub['id'] ?>"><?= $sub['status'] === 'graded' ? 'Notu düzenle' : 'Notla' ?><span class="gorunmez">: <?= e($sub['username']) ?></span></a>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </section>
        </div>
    </div></main>
</div>

<script>
(function () {
    // Seçilen dile göre ders listesini doldurur
    var chapters = <?= json_encode($chapters, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    var selected = <?= (int) $form['chapter_id'] ?>;
    var lang = document.getElementById('langSelect');
    var chapter = document.getElementById('chapterSelect');
    function fill() {
        chapter.length = 1;
        chapters.forEach(function (c) {
            if (String(c.language_id) !== lang.value) return;
            var opt = new Option(c.title, c.id);
            if (Number(c.id) === selected) opt.selected = true;
            chapter.add(opt);
        });
    }
    lang.addEventListener('change', fill);
    fill();
})();
</script>
</body>
</html>
