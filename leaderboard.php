<?php
require 'db.php';
require 'functions.php';
require __DIR__ . '/view_helpers.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];

// Sıralama XP'ye (users.score) göredir; yalnızca öğrenciler listelenir.
$users = $pdo->query("
    SELECT id, username, avatar, COALESCE(score, 0) as score
    FROM users
    WHERE role = 'student'
    ORDER BY score DESC, username ASC
    LIMIT 100
")->fetchAll();

$top3 = array_slice($users, 0, 3);
$rest = array_slice($users, 3);

// Kullanıcının sırası
$my_rank = 0;
foreach ($users as $i => $u) {
    if ($u['id'] == $user_id) {
        $my_rank = $i + 1;
        break;
    }
}

// Listede (ilk 100) olmayan öğrencinin gerçek sırası
$me = null;
$total_students = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
if ($my_rank === 0) {
    $me_stmt = $pdo->prepare("SELECT id, username, avatar, COALESCE(score, 0) as score FROM users WHERE id = ? AND role = 'student'");
    $me_stmt->execute([$user_id]);
    $me = $me_stmt->fetch() ?: null;
    if ($me) {
        $pos = $pdo->prepare("SELECT COUNT(*) FROM users WHERE role = 'student'
                              AND (COALESCE(score, 0) > ? OR (COALESCE(score, 0) = ? AND username < ?))");
        $pos->execute([(int) $me['score'], (int) $me['score'], $me['username']]);
        $my_rank = (int) $pos->fetchColumn() + 1;
    }
}

// Sıralama satırı (liste içinde ve en altta tekrar eden "sen" satırında aynı)
function renderRankRow(array $row, int $position, bool $is_me, string $extra_class = '')
{
    ?>
    <tr class="<?= trim(($is_me ? 'ben ' : '') . $extra_class) ?>">
        <td class="sayi">
            <?php if ($position <= 3): ?>
                <span class="yildiz yildiz--pirinc"><?= $position ?></span><span class="gorunmez">. sıra</span>
            <?php else: ?>
                <?= $position ?>
            <?php endif; ?>
        </td>
        <td>
            <a class="siralama__kisi" href="<?= $is_me ? 'profile.php' : 'public_profile.php?user_id=' . (int) $row['id'] ?>">
                <img class="avatar" src="<?= getAvatar($row['avatar'], $row['username']) ?>" alt="">
                <span class="siralama__ad"><?= e($row['username']) ?><small><?= e(getRank((int) $row['score'])[0]) ?></small></span>
                <?php if ($is_me): ?><span class="etiketcik etiketcik--kobalt">Sen</span><?php endif; ?>
            </a>
        </td>
        <td class="siralama__mertebe"><?= ahi_mertebe($row['score']) ?></td>
        <td class="sag sayi"><strong><?= number_format((int) $row['score'], 0, ',', '.') ?></strong> XP</td>
    </tr>
    <?php
}

$page_title = 'Liderlik';
$active_nav = 'leaderboard';
$extra_css = ['css/pages/sosyal.css'];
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
                <h1>Liderlik</h1>
                <?php if ($my_rank > 0): ?>
                    <p><?= $total_students ?> öğrenci arasında <?= $my_rank ?>. sıradasın. Sıralama toplam XP'ye göre yapılır.</p>
                <?php else: ?>
                    <p>Öğrenciler toplam XP'ye göre sıralanır.</p>
                <?php endif; ?>
            </div>
        </header>

        <?php if (!$users): ?>
            <div class="bos">
                <h3>Liderlik tablosunda henüz kimse yok</h3>
                <p>İlk konu testini geçip XP kazanan öğrenci listenin başına yerleşir.</p>
                <a class="dugme dugme--ana" href="index.php">Derslere git</a>
            </div>
        <?php else: ?>
            <div class="tablo-sar">
                <table class="tablo siralama">
                    <caption class="gorunmez">XP sıralaması<?= count($users) < $total_students ? ' (ilk ' . count($users) . ' öğrenci)' : '' ?></caption>
                    <thead>
                        <tr>
                            <th scope="col">Sıra</th>
                            <th scope="col">Öğrenci</th>
                            <th scope="col" class="siralama__mertebe">Mertebe</th>
                            <th scope="col" class="sag">XP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $i => $row): ?>
                            <?php renderRankRow($row, $i + 1, (int) $row['id'] === $user_id); ?>
                        <?php endforeach; ?>
                        <?php if ($me): ?>
                            <?php renderRankRow($me, $my_rank, true, 'ayri'); ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($users) < $total_students): ?>
                <p class="soluk kucuk siralama__not">İlk <?= count($users) ?> öğrenci gösteriliyor.</p>
            <?php endif; ?>
        <?php endif; ?>

    </div></main>
</div>
</body>
</html>
