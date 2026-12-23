<?php
require '../db.php';
require '../functions.php';
require '../assignment_access.php';
session_start();

$user = requireRole($pdo, ['teacher']);

$sub_id = (int) ($_GET['id'] ?? 0);
if (!$sub_id) { header("Location: admin_assignments.php"); exit; }

// Öğretmen yalnızca kendi ödevlerinin teslimlerini görebilir
$stmt = $pdo->prepare("
    SELECT s.*, a.title as assignment_title, a.description as assignment_desc, a.xp_reward, a.teacher_id, a.due_date,
           u.username as student_name, u.avatar as student_avatar, u.email as student_email, u.id as student_user_id
    FROM assignment_submissions s
    JOIN assignments a ON s.assignment_id = a.id
    JOIN users u ON s.student_id = u.id
    WHERE s.id = ? AND a.teacher_id = ?
");
$stmt->execute([$sub_id, $_SESSION['user_id']]);
$submission = $stmt->fetch();

if (!$submission) { header("Location: admin_assignments.php"); exit; }

$errors = [];
$formGrade = $submission['grade'];
$formFeedback = $submission['feedback'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $formGrade = trim((string) ($_POST['grade'] ?? ''));
    $formFeedback = trim((string) ($_POST['feedback'] ?? ''));
    $grade = filter_var($formGrade, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);

    if ($grade === false) {
        $errors[] = 'Not 0 ile 100 arasında bir tam sayı olmalıdır.';
    }
    if (strlen($formFeedback) > 60000) {
        $errors[] = 'Geri bildirim çok uzun.';
    }

    if (!$errors) {
        $pdo->beginTransaction();
        try {
            // Satırı kilitle: çift gönderimde XP iki kez verilmesin
            $stmt = $pdo->prepare("SELECT status, xp_awarded FROM assignment_submissions WHERE id = ? FOR UPDATE");
            $stmt->execute([$sub_id]);
            $current = $stmt->fetch();

            // XP bir kez verilir; yeniden notlandırmada yalnızca daha önce verilenle fark uygulanır
            $wasGraded = $current && $current['status'] === 'graded';
            $prev_xp = $current ? (int) $current['xp_awarded'] : 0;
            $new_xp = intdiv((int) $submission['xp_reward'] * $grade, 100);
            $delta = $new_xp - $prev_xp;

            $stmt = $pdo->prepare("UPDATE assignment_submissions SET grade=?, xp_awarded=?, feedback=?, graded_by=?, graded_at=NOW(), status='graded' WHERE id=?");
            $stmt->execute([$grade, $new_xp, $formFeedback, $_SESSION['user_id'], $sub_id]);

            if ($delta !== 0) {
                $pdo->prepare("UPDATE users SET score = GREATEST(0, COALESCE(score, 0) + ?) WHERE id = ?")
                    ->execute([$delta, $submission['student_user_id']]);
            }
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            error_log('Notlandırma hatası: ' . $ex->getMessage());
            $errors[] = 'Not kaydedilemedi. Lütfen tekrar deneyin.';
        }
    }

    if (!$errors) {
        if ($grade === 100) {
            awardBadge($pdo, $submission['student_user_id'], 'tam_puan_odev');
        }
        checkAssignmentBadges($pdo, $submission['student_user_id']);

        addNotification($pdo, $submission['student_user_id'], 'grade',
            ($wasGraded ? 'Ödev notun güncellendi: ' : 'Ödevin notlandırıldı: ') . $submission['assignment_title'] . ' - Not: ' . $grade . '/100',
            'Ödev Notlandırıldı!',
            'assignment_detail.php?id=' . (int) $submission['assignment_id']
        );

        header("Location: grade_submission.php?id=$sub_id&success=1");
        exit;
    }
}

$isLate = submissionIsLate($submission['status'], $submission['submitted_at'], $submission['due_date']);
$isGraded = $submission['status'] === 'graded';

$page_title = 'Teslimi notla';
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
        <a class="geri" href="edit_assignment.php?id=<?= (int) $submission['assignment_id'] ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Ödeve dön</a>
        <header class="sayfa-bas">
            <div>
                <h1><?= e($submission['student_name']) ?></h1>
                <p><?= e($submission['assignment_title']) ?> · <?= e(odevTarih($submission['submitted_at'])) ?> tarihinde teslim etti</p>
            </div>
            <div class="sayfa-bas__eylem">
                <?php if ($isLate): ?><span class="etiketcik etiketcik--pirinc">Geç teslim</span><?php endif; ?>
                <span class="etiketcik <?= $isGraded ? 'etiketcik--firuze' : 'etiketcik--kobalt' ?>"><?= $isGraded ? 'Notlandı · ' . (int) $submission['grade'] . '/100' : 'Not bekliyor' ?></span>
            </div>
        </header>

        <?php if ($errors): ?>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <div><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
            </div>
        <?php elseif (isset($_GET['success'])): ?>
            <div class="uyari uyari--basari" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span>Not kaydedildi ve öğrenciye bildirildi.</span></div>
        <?php endif; ?>

        <div class="izgara izgara--yan">
            <div class="yigin">
                <section class="pano" aria-labelledby="cevap-baslik">
                    <div class="pano__bas"><h2 id="cevap-baslik">Öğrencinin teslimi</h2></div>
                    <?php $hasText = $submission['submission_text'] !== null && $submission['submission_text'] !== ''; ?>
                    <?php if ($hasText): ?>
                        <h3 class="etiket">Yazılı cevap</h3>
                        <div class="odev-cevap"><?= e($submission['submission_text']) ?></div>
                    <?php endif; ?>
                    <?php if ($submission['file_path']): ?>
                        <div class="form-eylem">
                            <a class="dugme" href="../download.php?type=submission&amp;id=<?= $sub_id ?>"><i class="fa-solid fa-download" aria-hidden="true"></i>Teslim dosyasını indir (.<?= e(pathinfo($submission['file_path'], PATHINFO_EXTENSION)) ?>)</a>
                        </div>
                    <?php endif; ?>
                    <?php if (!$hasText && !$submission['file_path']): ?>
                        <p class="soluk">Bu teslimde metin ya da dosya yok.</p>
                    <?php endif; ?>
                </section>

                <section class="pano" aria-labelledby="aciklama-baslik">
                    <div class="pano__bas"><h2 id="aciklama-baslik">Ödev açıklaması</h2></div>
                    <p class="duz-metin"><?= e($submission['assignment_desc']) ?></p>
                </section>
            </div>

            <section class="pano yapisik" aria-labelledby="not-baslik">
                <div class="pano__bas"><h2 id="not-baslik"><?= $isGraded ? 'Notu düzenle' : 'Not ver' ?></h2></div>
                <form method="post">
                    <?= csrf_field() ?>
                    <div class="alan">
                        <label for="notGirdi">Not (0–100)</label>
                        <input class="girdi sayi" type="number" id="notGirdi" name="grade" min="0" max="100" step="1" inputmode="numeric" value="<?= e($formGrade) ?>" required>
                        <span class="alan__ipucu">Ödül <?= (int) $submission['xp_reward'] ?> XP; nota göre oranlanır. Notu değiştirirsen öğrencinin XP'si farka göre güncellenir.</span>
                    </div>
                    <div class="alan">
                        <label for="geriBildirim">Geri bildirim</label>
                        <textarea class="metin" id="geriBildirim" name="feedback" rows="7" placeholder="Neyi iyi yaptı, neyi düzeltmeli?"><?= e($formFeedback) ?></textarea>
                        <span class="alan__ipucu">İsteğe bağlı. Öğrenci ödev sayfasında görür.</span>
                    </div>
                    <button class="dugme dugme--ana dugme--tam" type="submit">Notu kaydet</button>
                </form>
                <hr>
                <div class="sira">
                    <img class="avatar" src="<?= getAvatar($submission['student_avatar'], $submission['student_name']) ?>" alt="">
                    <div class="kucuk">
                        <strong><?= e($submission['student_name']) ?></strong>
                        <div class="soluk"><?= e($submission['student_email']) ?></div>
                    </div>
                </div>
            </section>
        </div>
    </div></main>
</div>
</body>
</html>
