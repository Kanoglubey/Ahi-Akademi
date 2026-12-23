<?php
require 'db.php';
require 'functions.php';
require __DIR__ . '/view_helpers.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$logged_in_user_id = (int) $_SESSION['user_id'];
$target_id = (int) ($_GET['user_id'] ?? 0);

if ($target_id === $logged_in_user_id) {
    header("Location: profile.php");
    exit;
}

// Herkese açık profil yalnızca öğrenciler içindir; yönetici ve öğretmen hesapları gösterilmez.
$stmt = $pdo->prepare("SELECT id, username, avatar, bio, score, created_at FROM users WHERE id = ? AND role = 'student'");
$stmt->execute([$target_id]);
$u = $stmt->fetch();
if (!$u) {
    header("Location: leaderboard.php");
    exit;
}

$user_xp = (int) ($u['score'] ?? 0);
$rankInfo = getRank($user_xp);
$passed_lessons = getPassedChapterCount($pdo, $target_id);

// Aktif Kurslar (tamamlanan = geçilen bölüm)
$courses_sql = "
    SELECT 
        l.id, l.name as lang_name, l.slug as lang_slug, l.color_primary, l.icon_class as lang_icon,
        SUM(up.score >= ?) as completed_count,
        (SELECT COUNT(*) FROM chapters WHERE language_id = l.id) as total_chapters
    FROM user_progress up
    JOIN chapters c ON up.chapter_id = c.id
    JOIN languages l ON c.language_id = l.id
    WHERE up.user_id = ?
    GROUP BY l.id
    ORDER BY completed_count DESC
";
$stmt_courses = $pdo->prepare($courses_sql);
$stmt_courses->execute([PASS_SCORE, $target_id]);
$active_courses = $stmt_courses->fetchAll();

// Rozetler
$target_badges = getUserBadges($pdo, $target_id);

// Arkadaşlık Durumu
$friendship_status = 'none';
$stmt_friend = $pdo->prepare("SELECT * FROM friendships WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?)");
$stmt_friend->execute([$logged_in_user_id, $target_id, $target_id, $logged_in_user_id]);
$friendship = $stmt_friend->fetch();
if ($friendship) {
    if ($friendship['status'] == 'accepted') {
        $friendship_status = 'friends';
    } elseif ($friendship['sender_id'] == $logged_in_user_id) {
        $friendship_status = 'pending_sent';
    } else {
        $friendship_status = 'pending_received';
    }
}

$streak = getCurrentStreak($pdo, $target_id);

// Geri bağlantısı ziyaretçinin geldiği yere döner
$from = ($_GET['from'] ?? '') === 'friends' ? 'friends' : 'leaderboard';

$page_title = $u['username'];
$active_nav = $from;
$extra_css = ['css/pages/profil.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <?php include __DIR__ . '/partials/head.php'; ?>
</head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">

        <?php if ($from === 'friends'): ?>
            <a class="geri" href="friends.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Arkadaşlara dön</a>
        <?php else: ?>
            <a class="geri" href="leaderboard.php"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Liderlik tablosuna dön</a>
        <?php endif; ?>

        <header class="profil-bas">
            <img class="avatar avatar--buyuk" src="<?= getAvatar($u['avatar'], $u['username']) ?>" alt="<?= e($u['username']) ?> profil fotoğrafı">
            <div class="profil-bas__govde">
                <h1><?= e($u['username']) ?></h1>
                <div class="sira">
                    <?= ahi_mertebe($user_xp) ?>
                    <span class="soluk kucuk"><?= e(ahi_tarih($u['created_at'])) ?> tarihinden beri üye</span>
                </div>
                <?php if (!empty($u['bio'])): ?>
                    <p class="duz-metin"><?= e($u['bio']) ?></p>
                <?php endif; ?>
            </div>
            <div class="sayfa-bas__eylem">
                <?php if ($friendship_status === 'friends'): ?>
                    <span class="etiketcik etiketcik--firuze"><i class="fa-solid fa-check" aria-hidden="true"></i>Arkadaşsınız</span>
                <?php elseif ($friendship_status === 'pending_sent'): ?>
                    <span class="etiketcik">İstek gönderildi, yanıt bekleniyor</span>
                    <form method="post" action="friends.php" class="satir-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_profile" value="<?= $target_id ?>">
                        <input type="hidden" name="return_from" value="<?= e($from) ?>">
                        <input type="hidden" name="friendship_id" value="<?= (int) $friendship['id'] ?>">
                        <button class="dugme" type="submit" name="delete_friend" value="1">İsteği geri çek</button>
                    </form>
                <?php elseif ($friendship_status === 'pending_received'): ?>
                    <form method="post" action="friends.php" class="satir-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_profile" value="<?= $target_id ?>">
                        <input type="hidden" name="return_from" value="<?= e($from) ?>">
                        <input type="hidden" name="request_id" value="<?= (int) $friendship['id'] ?>">
                        <button class="dugme dugme--ana" type="submit" name="accept_request" value="1"><i class="fa-solid fa-check" aria-hidden="true"></i>Arkadaşlık isteğini kabul et</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="friends.php" class="satir-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="return_profile" value="<?= $target_id ?>">
                        <input type="hidden" name="return_from" value="<?= e($from) ?>">
                        <input type="hidden" name="receiver_id" value="<?= $target_id ?>">
                        <button class="dugme dugme--ana" type="submit" name="send_request" value="1"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>Arkadaş olarak ekle</button>
                    </form>
                <?php endif; ?>
            </div>
        </header>

        <?= ahi_flash() ?>

        <?php ahi_profil_olculer($user_xp, $passed_lessons, $streak, count($target_badges), false); ?>

        <div class="izgara izgara--2 bolum">
            <section class="pano" aria-labelledby="kurs-baslik">
                <div class="pano__bas"><h2 id="kurs-baslik">Derslerdeki ilerlemesi</h2></div>
                <?php ahi_profil_kurslar($active_courses, false); ?>
            </section>
            <section class="pano" aria-labelledby="rozet-baslik">
                <div class="pano__bas"><h2 id="rozet-baslik">Rozetler</h2></div>
                <?php ahi_profil_rozetler($target_badges, null, false); ?>
            </section>
        </div>

    </div></main>
</div>
</body>
</html>
