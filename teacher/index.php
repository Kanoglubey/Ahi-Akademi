<?php
require '../db.php';
require '../functions.php';
require '../assignment_access.php';
session_start();

$user = requireRole($pdo, ['teacher']);
$extra_css = ['css/pages/odev.css'];

$teacher_lang_ids = array_map('intval', getTeacherLanguageIds($pdo, $user['id']));

// Sayılar yalnızca atanmış dersler ve öğretmenin kendi ödevleri için
$total_chapters = 0;
$total_questions = 0;
if ($teacher_lang_ids) {
    $in = implode(',', array_fill(0, count($teacher_lang_ids), '?'));
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM chapters WHERE language_id IN ($in)");
    $stmt->execute($teacher_lang_ids);
    $total_chapters = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM questions q JOIN chapters c ON q.chapter_id = c.id WHERE c.language_id IN ($in)");
    $stmt->execute($teacher_lang_ids);
    $total_questions = (int) $stmt->fetchColumn();
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM assignments WHERE teacher_id = ?");
$stmt->execute([$user['id']]);
$total_assignments = (int) $stmt->fetchColumn();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM assignment_submissions s JOIN assignments a ON s.assignment_id = a.id WHERE a.teacher_id = ? AND s.status IN ('submitted','late')");
$stmt->execute([$user['id']]);
$pending_submissions = (int) $stmt->fetchColumn();

// Not bekleyen teslimler: en eski en üstte (en uzun bekleyen önce notlanır)
$stmt = $pdo->prepare("
    SELECT s.id, s.status, s.submitted_at, a.title AS assignment_title, a.due_date,
           u.username AS student_name, u.avatar AS student_avatar
    FROM assignment_submissions s
    JOIN assignments a ON s.assignment_id = a.id
    JOIN users u ON s.student_id = u.id
    WHERE a.teacher_id = ? AND s.status IN ('submitted','late')
    ORDER BY s.submitted_at ASC
    LIMIT 10
");
$stmt->execute([$user['id']]);
$waiting = $stmt->fetchAll();

$page_title = 'Panel';
$active_nav = 'dashboard';
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
        <header class="sayfa-bas">
            <div>
                <h1>Panel</h1>
                <p><?php if ($pending_submissions > 0): ?><?= $pending_submissions ?> teslim not bekliyor.<?php else: ?>Not bekleyen teslim yok.<?php endif; ?></p>
            </div>
            <div class="sayfa-bas__eylem">
                <a class="dugme dugme--ana" href="admin_assignments.php"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>Ödevlere git</a>
            </div>
        </header>

        <?php if (!$teacher_lang_ids): ?>
            <div class="uyari uyari--bilgi" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Sana henüz bir ders atanmadı. Konu, soru ve ödev ekleyebilmen için yöneticinin bir ders ataması gerekiyor.</span></div>
        <?php endif; ?>

        <section class="pano" aria-labelledby="bekleyen-baslik">
            <div class="pano__bas">
                <h2 id="bekleyen-baslik">Not bekleyen teslimler</h2>
                <?php if ($pending_submissions > count($waiting)): ?>
                    <span class="soluk kucuk">En eski <?= count($waiting) ?> teslim gösteriliyor</span>
                <?php endif; ?>
            </div>
            <?php if (!$waiting): ?>
                <div class="bos">
                    <h3>Bekleyen teslim yok</h3>
                    <p>Öğrenciler ödev teslim ettiğinde burada sıralanır.</p>
                    <a class="dugme" href="admin_assignments.php">Ödevleri gör</a>
                </div>
            <?php else: ?>
                <ul class="liste">
                    <?php foreach ($waiting as $sub): ?>
                        <?php $late = submissionIsLate($sub['status'], $sub['submitted_at'], $sub['due_date']); ?>
                        <li class="liste__satir liste__satir--sar odev-satir">
                            <img class="avatar" src="<?= getAvatar($sub['student_avatar'], $sub['student_name']) ?>" alt="">
                            <div class="liste__govde">
                                <strong><?= e($sub['student_name']) ?></strong>
                                <span><?= e($sub['assignment_title']) ?> · <?= e(odevTarih($sub['submitted_at'])) ?></span>
                            </div>
                            <div class="sira">
                                <?php if ($late): ?><span class="etiketcik etiketcik--pirinc">Geç teslim</span><?php endif; ?>
                                <a class="dugme dugme--kucuk dugme--ana" href="grade_submission.php?id=<?= (int) $sub['id'] ?>">Notla<span class="gorunmez">: <?= e($sub['student_name']) ?></span></a>
                            </div>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="bolum" aria-labelledby="sayilar-baslik">
            <h2 id="sayilar-baslik">Genel durum</h2>
            <div class="pano">
                <dl class="olcu-sirasi">
                    <div class="olcu"><dt>Atanmış ders</dt><dd><?= count($teacher_lang_ids) ?></dd></div>
                    <div class="olcu"><dt>Konu</dt><dd><?= $total_chapters ?></dd></div>
                    <div class="olcu"><dt>Soru</dt><dd><?= $total_questions ?></dd></div>
                    <div class="olcu"><dt>Ödev</dt><dd><?= $total_assignments ?></dd></div>
                    <div class="olcu"><dt>Not bekleyen teslim</dt><dd><?= $pending_submissions ?></dd></div>
                </dl>
            </div>
        </section>

        <section class="bolum" aria-labelledby="alanlar-baslik">
            <h2 id="alanlar-baslik">Çalışma alanları</h2>
            <div class="sira">
                <a class="dugme" href="courses.php"><i class="fa-solid fa-book-open" aria-hidden="true"></i>Konular</a>
                <a class="dugme" href="questions.php"><i class="fa-solid fa-circle-question" aria-hidden="true"></i>Sorular</a>
                <a class="dugme" href="admin_assignments.php"><i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>Ödevler</a>
                <a class="dugme" href="grades.php"><i class="fa-solid fa-chart-column" aria-hidden="true"></i>Notlar</a>
            </div>
        </section>
    </div></main>
</div>
</body>
</html>
