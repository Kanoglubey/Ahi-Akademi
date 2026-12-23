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
// Bu sayfa öğrenci görünümüdür; öğretmen kendi ödev paneline gider
if ($user['role'] !== 'student') {
    header("Location: " . ($user['role'] === 'teacher' ? 'teacher/admin_assignments.php' : 'index.php'));
    exit;
}

$assignments = studentAssignments($pdo, $user['id']);

// Filtrede yalnızca ödevi olan diller
$filter_lang = (int) ($_GET['lang_id'] ?? 0);
$languages = [];
foreach ($assignments as $a) {
    if ($a['language_id'] !== null) {
        $languages[(int) $a['language_id']] = $a['lang_name'];
    }
}
$filtered = $filter_lang ? array_filter($assignments, fn($a) => (int) $a['language_id'] === $filter_lang) : $assignments;

/** Öğrencinin bu ödevdeki durumu: [metin, etiketcik sınıfı, süresi dolmuş ve teslim edilmemiş mi] */
$studentStatus = function (array $a): array {
    $isPast = strtotime($a['due_date']) < time();
    $late = submissionIsLate($a['my_status'], $a['my_submitted_at'], $a['due_date']);
    if ($a['my_status'] === 'graded') {
        return ['Notlandı · ' . (int) $a['my_grade'] . '/100' . ($late ? ' · geç teslim' : ''), 'etiketcik--firuze', false];
    }
    if ($a['my_status'] !== null) {
        return [$late ? 'Geç teslim edildi · not bekliyor' : 'Teslim edildi · not bekliyor', 'etiketcik--kobalt', false];
    }
    if ($isPast) {
        return ['Süresi doldu · teslim edilmedi', 'etiketcik--kiremit', true];
    }
    $days = (int) floor((strtotime($a['due_date']) - time()) / 86400);
    return [$days >= 1 ? 'Teslim edilmedi · ' . $days . ' gün kaldı' : 'Teslim edilmedi · son gün', '', false];
};

$waitingCount = count(array_filter($assignments, fn($a) => $a['my_status'] === null && $a['status'] === 'active'));

$page_title = 'Ödevler';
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
        <header class="sayfa-bas">
            <div>
                <h1>Ödevler</h1>
                <p><?php if ($waitingCount > 0): ?>Teslim etmen gereken <?= $waitingCount ?> ödev var.<?php elseif ($assignments): ?>Bekleyen ödevin yok.<?php else: ?>Başladığın derslerde verilen ödevler burada görünür.<?php endif; ?></p>
            </div>
        </header>

        <?php if (count($languages) > 1): ?>
            <nav class="haplar" aria-label="Derse göre süz">
                <a class="hap" href="assignments.php"<?= $filter_lang === 0 ? ' aria-current="true"' : '' ?>>Tümü</a>
                <?php foreach ($languages as $langId => $langName): ?>
                    <a class="hap" href="assignments.php?lang_id=<?= $langId ?>"<?= $filter_lang === $langId ? ' aria-current="true"' : '' ?>><?= e($langName) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <?php if (empty($filtered)): ?>
            <div class="bos">
                <?php if ($assignments): ?>
                    <h3>Bu derste ödev yok</h3>
                    <p>Başka bir ders seç ya da tüm ödevlere dön.</p>
                    <a class="dugme" href="assignments.php">Tüm ödevleri göster</a>
                <?php else: ?>
                    <h3>Henüz ödev yok</h3>
                    <p>Öğretmenin, başladığın bir derste ödev verdiğinde burada görünür.</p>
                    <a class="dugme" href="index.php">Derslere git</a>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="pano">
                <div class="liste" role="list">
                    <?php foreach ($filtered as $a): ?>
                        <?php [$stText, $stClass, $overdue] = $studentStatus($a); ?>
                            <a role="listitem" class="liste__satir liste__satir--sar odev-satir<?= $overdue ? ' odev-satir--gecikmis' : '' ?>" href="assignment_detail.php?id=<?= (int) $a['id'] ?>">
                                <div class="liste__govde">
                                    <strong><?= e($a['title']) ?></strong>
                                    <span><?= $a['lang_name'] !== null ? e($a['lang_name']) . ' · ' : '' ?><?= e($a['teacher_name']) ?> · <?= (int) $a['xp_reward'] ?> XP<?= !empty($a['attachment_path']) ? ' · ek dosya var' : '' ?><?= $a['status'] !== 'active' ? ' · teslime kapalı' : '' ?></span>
                                </div>
                                <div class="sira">
                                    <span class="kucuk sayi">Son teslim: <?= e(odevTarih($a['due_date'])) ?></span>
                                    <span class="etiketcik <?= $stClass ?>"><?= e($stText) ?></span>
                                </div>
                            </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div></main>
</div>
</body>
</html>
