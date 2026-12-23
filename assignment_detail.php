<?php
require 'db.php';
require 'functions.php';
require 'assignment_access.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user) {
    header("Location: login.php");
    exit;
}

$id = (int) ($_GET['id'] ?? 0);

// Bu sayfa öğrenci görünümüdür; öğretmen kendi ödev paneline gider
if ($user['role'] !== 'student') {
    header("Location: " . ($user['role'] === 'teacher' ? 'teacher/admin_assignments.php' : 'index.php'));
    exit;
}
if (!$id) { header("Location: assignments.php"); exit; }

// Liste sayfasıyla aynı görünürlük kuralı
$assignment = studentAssignment($pdo, $user['id'], $id);
if (!$assignment) { header("Location: assignments.php"); exit; }

$loadSubmission = function () use ($pdo, $id, $user) {
    $stmt = $pdo->prepare("SELECT * FROM assignment_submissions WHERE assignment_id = ? AND student_id = ?");
    $stmt->execute([$id, $user['id']]);
    return $stmt->fetch() ?: null;
};
$submission = $loadSubmission();

$isPast = strtotime($assignment['due_date']) < time();
$isOpen = $assignment['status'] === 'active';
$isGraded = $submission && $submission['status'] === 'graded';
// Teslim, notlanana kadar değiştirilebilir
$canSubmit = $isOpen && !$isGraded;
$allowedExts = assignmentAllowedExts($assignment);
$maxMb = max(1, (int) $assignment['max_file_size_mb']);
$message = '';
$formText = $submission['submission_text'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $formText = trim((string) ($_POST['submission_text'] ?? ''));

    if (!$isOpen) {
        $message = 'Bu ödev teslime kapalı.';
    } elseif ($isGraded) {
        $message = 'Notlandırılmış bir teslim değiştirilemez.';
    } elseif (strlen($formText) > 60000) {
        $message = 'Cevap metni çok uzun.';
    }

    $hasFile = isset($_FILES['submission_file']) && is_array($_FILES['submission_file'])
        && $_FILES['submission_file']['error'] !== UPLOAD_ERR_NO_FILE;
    $keptFile = $submission['file_path'] ?? null;

    if ($message === '' && $assignment['file_required'] && !$hasFile && !$keptFile) {
        $message = 'Bu ödev için dosya yüklemek zorunludur.';
    }
    if ($message === '' && $formText === '' && !$hasFile && !$keptFile) {
        $message = 'Lütfen bir cevap yazın veya dosya yükleyin.';
    }

    $newFile = null;
    if ($message === '' && $hasFile) {
        if (!$allowedExts) {
            $message = 'Bu ödev için dosya yükleme tanımlı değil.';
        } else {
            $up = safe_upload($_FILES['submission_file'], ASSIGNMENT_UPLOAD_DIR, $allowedExts, $maxMb * 1024 * 1024, 'teslim');
            if ($up['ok']) {
                $newFile = $up['path'];
            } else {
                $message = $up['error'] . ' İzin verilenler: ' . implode(', ', $allowedExts) . ' (en fazla ' . $maxMb . ' MB).';
            }
        }
    }

    if ($message === '') {
        $status = $isPast ? 'late' : 'submitted';
        $file_path = $newFile ?? $keptFile;
        $saved = false;
        try {
            if ($submission) {
                // Araya notlandırma girdiyse dokunma
                $stmt = $pdo->prepare("UPDATE assignment_submissions SET submission_text = ?, file_path = ?, status = ?, submitted_at = NOW() WHERE id = ? AND student_id = ? AND status <> 'graded'");
                $stmt->execute([$formText, $file_path, $status, $submission['id'], $user['id']]);
                $saved = $stmt->rowCount() > 0;
                if (!$saved) {
                    $message = 'Teslim güncellenemedi; ödev notlandırılmış olabilir.';
                }
            } else {
                $stmt = $pdo->prepare("INSERT INTO assignment_submissions (assignment_id, student_id, submission_text, file_path, status) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$id, $user['id'], $formText, $file_path, $status]);
                $saved = true;
            }
        } catch (PDOException $ex) {
            // Aynı anda iki kez gönderildiyse UNIQUE (assignment_id, student_id) ikinciyi reddeder
            if ($ex->getCode() !== '23000') {
                error_log('Ödev teslim hatası: ' . $ex->getMessage());
            }
            $message = 'Teslimin zaten kaydedilmiş. Sayfayı yenileyip kontrol et.';
        }

        if ($saved) {
            if ($newFile && $keptFile) {
                delete_upload($keptFile);
            }
            checkAssignmentBadges($pdo, $user['id']);
            addNotification($pdo, $assignment['teacher_id'], 'submission',
                $user['username'] . ($submission ? ' teslimini güncelledi: ' : ' ödevini teslim etti: ') . $assignment['title'],
                'Yeni Teslim!',
                'teacher/edit_assignment.php?id=' . $id
            );
            header("Location: assignment_detail.php?id=$id&success=" . ($submission ? 'updated' : '1'));
            exit;
        }
        // Kaydedilemeyen yeni dosya diskte kalmasın
        delete_upload($newFile);
        $submission = $loadSubmission();
        $isGraded = $submission && $submission['status'] === 'graded';
        $canSubmit = $isOpen && !$isGraded;
    }
}

$subLate = $submission && submissionIsLate($submission['status'], $submission['submitted_at'], $assignment['due_date']);
$successMsg = '';
if (isset($_GET['success']) && $message === '') {
    $successMsg = $_GET['success'] === 'updated' ? 'Teslimin güncellendi.' : 'Ödevin teslim edildi.';
}

$page_title = $assignment['title'];
$active_nav = 'assignments';
$extra_css = ['css/pages/odev.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <a class="geri" href="assignments.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Ödevlere dön</a>
        <header class="sayfa-bas">
            <div>
                <h1><?= e($assignment['title']) ?></h1>
                <p><?= $assignment['lang_name'] !== null ? e($assignment['lang_name']) . ' · ' : '' ?><?= e($assignment['teacher_name']) ?></p>
            </div>
            <div class="sayfa-bas__eylem">
                <?php if ($isGraded): ?>
                    <span class="etiketcik etiketcik--firuze">Notlandı</span>
                <?php elseif ($submission): ?>
                    <span class="etiketcik etiketcik--kobalt"><?= $subLate ? 'Geç teslim edildi · not bekliyor' : 'Teslim edildi · not bekliyor' ?></span>
                <?php elseif (!$isOpen): ?>
                    <span class="etiketcik">Teslime kapalı</span>
                <?php elseif ($isPast): ?>
                    <span class="etiketcik etiketcik--kiremit">Süresi doldu · teslim edilmedi</span>
                <?php else: ?>
                    <span class="etiketcik">Teslim edilmedi</span>
                <?php endif; ?>
            </div>
        </header>

        <?php if ($successMsg): ?>
            <div class="uyari uyari--basari" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span><?= e($successMsg) ?></span></div>
        <?php endif; ?>
        <?php if ($message): ?>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span><?= e($message) ?></span></div>
        <?php endif; ?>

        <div class="izgara izgara--yan">
            <div class="yigin">
                <?php if ($isGraded): ?>
                    <section class="pano pano--koyu" aria-labelledby="not-baslik">
                        <h2 class="gorunmez" id="not-baslik">Değerlendirme</h2>
                        <div class="odev-not">
                            <div class="puan"><?= (int) $submission['grade'] ?><small> / 100</small></div>
                            <div>
                                <div><strong><?= (int) $submission['xp_awarded'] ?> XP kazandın</strong></div>
                                <div class="soluk kucuk"><?= e($assignment['teacher_name']) ?> notladı<?= $submission['graded_at'] ? ' · ' . e(odevTarih($submission['graded_at'])) : '' ?><?= $subLate ? ' · geç teslim' : '' ?></div>
                            </div>
                        </div>
                        <?php if ($submission['feedback'] !== null && $submission['feedback'] !== ''): ?>
                            <div class="odev-not__geri"><strong>Öğretmenin geri bildirimi</strong>
<?= e($submission['feedback']) ?></div>
                        <?php endif; ?>
                    </section>
                    <?php if ($submission['ai_feedback']): ?>
                        <section class="pano" aria-labelledby="yz-baslik">
                            <div class="pano__bas"><h2 id="yz-baslik">Otomatik değerlendirme</h2></div>
                            <p class="duz-metin"><?= e($submission['ai_feedback']) ?></p>
                        </section>
                    <?php endif; ?>
                <?php endif; ?>

                <section class="pano" aria-labelledby="aciklama-baslik">
                    <div class="pano__bas"><h2 id="aciklama-baslik">Ödev açıklaması</h2></div>
                    <p class="duz-metin"><?= e($assignment['description']) ?></p>
                    <?php if (!empty($assignment['attachment_path'])): ?>
                        <div class="form-eylem">
                            <a class="dugme" href="download.php?type=attachment&amp;id=<?= $id ?>"><i class="fa-solid fa-download" aria-hidden="true"></i>Ek dosyayı indir (.<?= e(pathinfo($assignment['attachment_path'], PATHINFO_EXTENSION)) ?>)</a>
                        </div>
                    <?php endif; ?>
                </section>

                <?php if ($submission && !$canSubmit): ?>
                    <section class="pano" aria-labelledby="teslimin-baslik">
                        <div class="pano__bas">
                            <h2 id="teslimin-baslik">Teslimin</h2>
                            <span class="soluk kucuk"><?= e(odevTarih($submission['submitted_at'])) ?><?= $subLate ? ' · geç teslim' : '' ?></span>
                        </div>
                        <?php if ($submission['submission_text'] !== null && $submission['submission_text'] !== ''): ?>
                            <div class="odev-cevap"><?= e($submission['submission_text']) ?></div>
                        <?php endif; ?>
                        <?php if ($submission['file_path']): ?>
                            <div class="form-eylem">
                                <a class="dugme" href="download.php?type=submission&amp;id=<?= (int) $submission['id'] ?>"><i class="fa-solid fa-download" aria-hidden="true"></i>Yüklediğin dosyayı indir</a>
                            </div>
                        <?php endif; ?>
                    </section>
                <?php endif; ?>

                <?php if ($canSubmit): ?>
                    <section class="pano" aria-labelledby="form-baslik">
                        <div class="pano__bas"><h2 id="form-baslik"><?= $submission ? 'Teslimini güncelle' : 'Ödevi teslim et' ?></h2></div>
                        <?php if ($submission): ?>
                            <div class="uyari uyari--bilgi"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span><?= e(odevTarih($submission['submitted_at'])) ?> tarihinde teslim ettin. Öğretmenin notlayana kadar değiştirebilirsin.</span></div>
                        <?php endif; ?>
                        <?php if ($isPast): ?>
                            <div class="uyari uyari--hata"><i class="fa-solid fa-clock" aria-hidden="true"></i><span>Son teslim tarihi geçti. Şimdi gönderirsen geç teslim olarak kaydedilir.</span></div>
                        <?php endif; ?>
                        <form method="post" enctype="multipart/form-data">
                            <?= csrf_field() ?>
                            <div class="alan">
                                <label for="submissionText">Cevabın</label>
                                <textarea class="metin" id="submissionText" name="submission_text" rows="12" placeholder="Cevabını buraya yaz."><?= e($formText) ?></textarea>
                            </div>
                            <div class="alan">
                                <label for="fileInput">Dosya <?= $assignment['file_required'] ? '(zorunlu)' : '(isteğe bağlı)' ?></label>
                                <?php if ($submission && $submission['file_path']): ?>
                                    <div><a class="dugme" href="download.php?type=submission&amp;id=<?= (int) $submission['id'] ?>"><i class="fa-solid fa-download" aria-hidden="true"></i>Yüklü dosyanı indir</a></div>
                                <?php endif; ?>
                                <input class="girdi" type="file" id="fileInput" name="submission_file" accept="<?= e($allowedExts ? '.' . implode(',.', $allowedExts) : '') ?>">
                                <span class="alan__ipucu">İzin verilen türler: <?= e(implode(', ', $allowedExts)) ?>. En fazla <?= $maxMb ?> MB.<?= $submission && $submission['file_path'] ? ' Yeni dosya yüklersen eskisinin yerini alır.' : '' ?></span>
                            </div>
                            <div class="form-eylem">
                                <button class="dugme dugme--ana" type="submit"><?= $submission ? 'Teslimi güncelle' : 'Teslimi gönder' ?></button>
                            </div>
                        </form>
                    </section>
                <?php elseif (!$submission): ?>
                    <div class="bos">
                        <h3>Bu ödev teslime kapalı</h3>
                        <p>Öğretmen teslim almayı durdurdu. Diğer ödevlerine bakabilirsin.</p>
                        <a class="dugme" href="assignments.php">Ödevlere dön</a>
                    </div>
                <?php endif; ?>
            </div>

            <aside class="pano" aria-labelledby="bilgi-baslik">
                <div class="pano__bas"><h2 id="bilgi-baslik">Ödev bilgileri</h2></div>
                <dl class="bilgi">
                    <dt>Son teslim</dt><dd class="sayi"><?= e(odevTarih($assignment['due_date'])) ?><?= $isPast ? ' (geçti)' : '' ?></dd>
                    <dt>XP ödülü</dt><dd class="sayi"><?= (int) $assignment['xp_reward'] ?> XP</dd>
                    <dt>Öğretmen</dt><dd><?= e($assignment['teacher_name']) ?></dd>
                    <?php if ($assignment['lang_name'] !== null): ?>
                        <dt>Ders</dt><dd><?= e($assignment['lang_name']) ?></dd>
                    <?php endif; ?>
                    <?php if ($assignment['chapter_title'] !== null): ?>
                        <dt>İlgili konu</dt><dd><?= e($assignment['chapter_title']) ?></dd>
                    <?php endif; ?>
                    <dt>Dosya yükleme</dt><dd><?= $assignment['file_required'] ? 'Zorunlu' : 'İsteğe bağlı' ?></dd>
                    <dt>Durum</dt><dd><?= $isOpen ? 'Teslime açık' : 'Teslime kapalı' ?></dd>
                </dl>
            </aside>
        </div>
    </div></main>
</div>
</body>
</html>
