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

// Bildirimin hedefi yalnızca site içi göreli bir .php adresi olabilir
// (şema, // ile başlayan ya da üst dizine çıkan adresler reddedilir).
function localTargetUrl($url)
{
    $url = trim((string) $url);
    if (preg_match('~^[a-z0-9_\-]+(/[a-z0-9_\-]+)*\.php(\?[a-z0-9_=&%.\-]*)?(#[a-z0-9_\-]*)?$~i', $url)) {
        return $url;
    }
    return null;
}

// --- İŞLEMLER (hepsi POST + CSRF, hepsi yalnızca kullanıcının kendi satırlarında) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $redirect = 'notifications.php';

    if (isset($_POST['delete'])) {
        $pdo->prepare("DELETE FROM notifications WHERE id = ? AND user_id = ?")
            ->execute([(int) $_POST['delete'], $user_id]);
    } elseif (isset($_POST['clear_all'])) {
        $pdo->prepare("DELETE FROM notifications WHERE user_id = ?")->execute([$user_id]);
    } elseif (isset($_POST['mark_all_read'])) {
        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ?")->execute([$user_id]);
    } elseif (isset($_POST['open'])) {
        // Okundu say ve varsa hedef sayfaya git
        $id = (int) $_POST['open'];
        $stmt = $pdo->prepare("SELECT target_url FROM notifications WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $user_id]);
        $target = $stmt->fetchColumn();

        $pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
            ->execute([$id, $user_id]);

        if ($target !== false && ($local = localTargetUrl($target)) !== null) {
            $redirect = $local;
        }
    }

    header("Location: $redirect");
    exit;
}

// --- VERİLERİ ÇEK ---
$sql = "
    SELECT n.*, u.username as sender_name, u.avatar as sender_avatar 
    FROM notifications n 
    LEFT JOIN users u ON n.sender_id = u.id 
    WHERE n.user_id = ? 
    ORDER BY n.created_at DESC
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$user_id]);
$notifications = $stmt->fetchAll();

function time_elapsed_string($datetime)
{
    $now = new DateTime;
    $ago = new DateTime($datetime);
    $diff = $now->diff($ago);
    if ($diff->y == 0 && $diff->m == 0 && $diff->d == 0 && $diff->h == 0 && $diff->i == 0)
        return "Az önce";
    $string = array('y' => 'yıl', 'm' => 'ay', 'd' => 'gün', 'h' => 'saat', 'i' => 'dk');
    foreach ($string as $k => &$v) {
        if ($diff->$k)
            $v = $diff->$k . ' ' . $v;
        else
            unset($string[$k]);
    }
    return $string ? implode(', ', array_slice($string, 0, 1)) . ' önce' : 'Az önce';
}

$unread_count = 0;
foreach ($notifications as $n) {
    if ((int) $n['is_read'] !== 1) {
        $unread_count++;
    }
}

// Bildirim türü -> simge
$notif_icons = [
    'motivation' => 'fa-rocket', 'friend_request' => 'fa-user-group', 'friend_accept' => 'fa-user-group',
    'badge' => 'fa-medal', 'poke' => 'fa-hand-point-right', 'assignment' => 'fa-clipboard-list',
    'submission' => 'fa-file-arrow-up', 'grade' => 'fa-circle-check', 'system' => 'fa-bullhorn',
];

$page_title = 'Bildirimler';
$active_nav = 'notifications';
$extra_css = ['css/pages/sosyal.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/partials/nav.php'; ?>
    <main class="icerik icerik--dar"><div class="icerik__sinir">

        <header class="sayfa-bas">
            <div>
                <h1>Bildirimler</h1>
                <?php if ($notifications): ?>
                    <p><?= $unread_count > 0 ? $unread_count . ' okunmamış bildirimin var.' : 'Hepsini okudun.' ?></p>
                <?php endif; ?>
            </div>
            <?php if ($notifications): ?>
                <div class="sayfa-bas__eylem">
                    <?php if ($unread_count > 0): ?>
                        <form method="post" class="satir-form">
                            <?= csrf_field() ?>
                            <button class="dugme" type="submit" name="mark_all_read" value="1"><i class="fa-solid fa-check-double" aria-hidden="true"></i>Tümünü okundu say</button>
                        </form>
                    <?php endif; ?>
                    <form method="post" class="satir-form" data-onay="Tüm bildirimlerin silinsin mi? Bu işlem geri alınamaz.">
                        <?= csrf_field() ?>
                        <button class="dugme dugme--sil" type="submit" name="clear_all" value="1"><i class="fa-solid fa-trash" aria-hidden="true"></i>Tümünü sil</button>
                    </form>
                </div>
            <?php endif; ?>
        </header>

        <?= ahi_flash() ?>

        <?php if (!$notifications): ?>
            <div class="bos">
                <h3>Bildirimin yok</h3>
                <p>Rozet kazandığında, bir ödevin notlandığında ya da bir arkadaşın sana yazdığında burada görürsün.</p>
                <a class="dugme dugme--ana" href="index.php">Derslere dön</a>
            </div>
        <?php else: ?>
            <div class="pano">
                <ul class="liste">
                    <?php foreach ($notifications as $n): ?>
                        <?php
                        $isRead = (int) $n['is_read'] === 1;
                        $isSocial = in_array($n['type'], ['friend_request', 'friend_accept', 'poke'], true);
                        $icon = $notif_icons[$n['type']] ?? 'fa-bell';
                        ?>
                        <li class="liste__satir liste__satir--sar<?= $isRead ? ' bildirim--okundu' : '' ?>">
                            <form method="post" class="bildirim__form">
                                <?= csrf_field() ?>
                                <button class="bildirim__ac" type="submit" name="open" value="<?= (int) $n['id'] ?>">
                                    <?php if ($isSocial && !empty($n['sender_name'])): ?>
                                        <img class="avatar" src="<?= getAvatar($n['sender_avatar'] ?? null, $n['sender_name']) ?>" alt="">
                                    <?php else: ?>
                                        <span class="bildirim__simge" aria-hidden="true"><i class="fa-solid <?= $icon ?>"></i></span>
                                    <?php endif; ?>
                                    <span class="bildirim__govde">
                                        <span class="bildirim__baslik">
                                            <?= e($n['title'] ?: 'Bildirim') ?>
                                            <?php if (!$isRead): ?><span class="etiketcik etiketcik--kobalt">Okunmadı</span><?php endif; ?>
                                        </span>
                                        <span class="bildirim__metin"><?= e($n['message']) ?></span>
                                        <span class="bildirim__zaman" title="<?= e(ahi_tarih($n['created_at'], true)) ?>"><?= e(time_elapsed_string($n['created_at'])) ?></span>
                                    </span>
                                </button>
                            </form>
                            <form method="post" class="satir-form">
                                <?= csrf_field() ?>
                                <button class="dugme dugme--simge dugme--sil bildirim__sil" type="submit" name="delete" value="<?= (int) $n['id'] ?>" aria-label="Bildirimi sil: <?= e($n['title'] ?: 'Bildirim') ?>"><i class="fa-solid fa-trash" aria-hidden="true"></i></button>
                            </form>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

    </div></main>
</div>
</body>
</html>
