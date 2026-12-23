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

$stmt_user = $pdo->prepare("SELECT username FROM users WHERE id = ?");
$stmt_user->execute([$user_id]);
$username = $stmt_user->fetchColumn() ?: 'Biri';

// Gönderen bilgisiyle sosyal bildirim ekler
function notifyFrom($pdo, $to, $from, $type, $title, $message)
{
    try {
        $pdo->prepare("INSERT INTO notifications (user_id, sender_id, type, title, message, target_url) VALUES (?, ?, ?, ?, ?, 'friends.php')")
            ->execute([$to, $from, $type, $title, $message]);
    } catch (PDOException $e) {
        error_log('Bildirim eklenemedi: ' . $e->getMessage());
    }
}

// İki kullanıcı arasındaki arkadaşlık kaydı (yön fark etmez)
function findFriendship($pdo, $a, $b)
{
    $stmt = $pdo->prepare("SELECT * FROM friendships WHERE (sender_id = ? AND receiver_id = ?) OR (sender_id = ? AND receiver_id = ?) LIMIT 1");
    $stmt->execute([$a, $b, $b, $a]);
    return $stmt->fetch();
}

// --- İŞLEMLER ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // Herkese açık profilden gelindiyse oraya dönülür
    $return_profile = (int) ($_POST['return_profile'] ?? 0);
    $redirect = $return_profile > 0
        ? "public_profile.php?user_id=$return_profile" . (($_POST['return_from'] ?? '') === 'friends' ? '&from=friends' : '')
        : "friends.php";

    // 1. Arkadaşlık isteği gönder
    if (isset($_POST['send_request'])) {
        $receiver_id = (int) ($_POST['receiver_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT id FROM users WHERE id = ? AND role = 'student'");
        $stmt->execute([$receiver_id]);

        if ($receiver_id === $user_id) {
            flash_set('error', 'Kendine arkadaşlık isteği gönderemezsin.');
        } elseif (!$stmt->fetch()) {
            flash_set('error', 'Kullanıcı bulunamadı.');
        } elseif (findFriendship($pdo, $user_id, $receiver_id)) {
            flash_set('error', 'Bu kullanıcıyla zaten arkadaşsın ya da bekleyen bir istek var.');
        } else {
            try {
                $pdo->prepare("INSERT INTO friendships (sender_id, receiver_id, status) VALUES (?, ?, 'pending')")
                    ->execute([$user_id, $receiver_id]);
                notifyFrom($pdo, $receiver_id, $user_id, 'friend_request', 'Arkadaşlık İsteği', "$username sana arkadaşlık isteği gönderdi.");
                flash_set('success', 'Arkadaşlık isteği gönderildi.');
            } catch (PDOException $e) {
                flash_set('error', 'İstek gönderilemedi.');
            }
        }
    }

    // 2. Kabul et: yalnızca bana gönderilmiş ve hâlâ bekleyen istek
    elseif (isset($_POST['accept_request'])) {
        $req_id = (int) ($_POST['request_id'] ?? 0);
        $stmt = $pdo->prepare("SELECT sender_id FROM friendships WHERE id = ? AND receiver_id = ? AND status = 'pending'");
        $stmt->execute([$req_id, $user_id]);
        $sender_id = $stmt->fetchColumn();

        $upd = $pdo->prepare("UPDATE friendships SET status = 'accepted' WHERE id = ? AND receiver_id = ? AND status = 'pending'");
        $upd->execute([$req_id, $user_id]);

        if ($sender_id !== false && $upd->rowCount() === 1) {
            notifyFrom($pdo, (int) $sender_id, $user_id, 'friend_accept', 'Arkadaşın Oldu', "$username arkadaşlık isteğini kabul etti.");
            checkFirstFriend($pdo, $user_id);
            checkFirstFriend($pdo, (int) $sender_id);
            flash_set('success', 'Arkadaşlık isteği kabul edildi.');
        } else {
            flash_set('error', 'Bu istek artık geçerli değil.');
        }
    }

    // 3. Reddet / isteği geri çek / arkadaşlıktan çıkar: kaydın tarafı olmak gerekir
    elseif (isset($_POST['delete_friend'])) {
        $req_id = (int) ($_POST['friendship_id'] ?? 0);
        $del = $pdo->prepare("DELETE FROM friendships WHERE id = ? AND (sender_id = ? OR receiver_id = ?)");
        $del->execute([$req_id, $user_id, $user_id]);
        if ($del->rowCount() === 1) {
            flash_set('success', 'Kayıt kaldırıldı.');
        } else {
            flash_set('error', 'Kayıt bulunamadı.');
        }
    }

    // 4. Dürtme: yalnızca kabul edilmiş arkadaşlar arasında, arkadaş başına saatte bir
    elseif (isset($_POST['poke_friend'])) {
        $target_id = (int) ($_POST['target_id'] ?? 0);
        $friendship = $target_id !== $user_id ? findFriendship($pdo, $user_id, $target_id) : false;

        $recent = $pdo->prepare("SELECT COUNT(*) FROM notifications
                                 WHERE type = 'poke' AND sender_id = ? AND user_id = ? AND created_at > DATE_SUB(NOW(), INTERVAL 1 HOUR)");
        $recent->execute([$user_id, $target_id]);
        $last_poke = (int) ($_SESSION['poked'][$target_id] ?? 0);

        if (!$friendship || $friendship['status'] !== 'accepted') {
            flash_set('error', 'Yalnızca arkadaşlarını dürtebilirsin.');
        } elseif ($recent->fetchColumn() > 0 || time() - $last_poke < 3600) {
            flash_set('error', 'Bu arkadaşını az önce dürttün. Bir saat sonra tekrar deneyebilirsin.');
        } else {
            $_SESSION['poked'][$target_id] = time();
            notifyFrom($pdo, $target_id, $user_id, 'poke', 'Dürtüldün', "$username seni dürttü. Hadi konulara dön.");
            flash_set('success', 'Arkadaşın dürtüldü.');
        }
    }

    header("Location: $redirect");
    exit;
}

// --- VERİLERİ ÇEK ---

// Gelen İstekler
$requests_stmt = $pdo->prepare("
    SELECT f.id as friendship_id, u.username, u.id as user_id, u.avatar 
    FROM friendships f 
    JOIN users u ON f.sender_id = u.id 
    WHERE f.receiver_id = ? AND f.status = 'pending'
");
$requests_stmt->execute([$user_id]);
$requests = $requests_stmt->fetchAll();

// Gönderdiğim, henüz yanıtlanmamış istekler
$sent_stmt = $pdo->prepare("
    SELECT f.id as friendship_id, u.username, u.id as user_id, u.avatar 
    FROM friendships f 
    JOIN users u ON f.receiver_id = u.id 
    WHERE f.sender_id = ? AND f.status = 'pending'
");
$sent_stmt->execute([$user_id]);
$sent_requests = $sent_stmt->fetchAll();

// Arkadaşlar Listesi (XP = users.score)
$friends_stmt = $pdo->prepare("
    SELECT f.id as friendship_id, u.username, u.id as user_id, u.avatar, 
           COALESCE(u.score, 0) as xp
    FROM friendships f 
    JOIN users u ON (f.sender_id = u.id OR f.receiver_id = u.id) 
    WHERE (f.sender_id = ? OR f.receiver_id = ?) 
    AND f.status = 'accepted' 
    AND u.id != ? 
    ORDER BY u.score DESC
");
$friends_stmt->execute([$user_id, $user_id, $user_id]);
$friends = $friends_stmt->fetchAll();

// Arama Sonuçları
$search_results = [];
$search_q = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$search_too_short = $search_q !== '' && mb_strlen($search_q) < 2;
if ($search_q !== '' && !$search_too_short) {
    // LIKE joker karakterleri kaçırılır; yalnızca gereken sütunlar ve en fazla 20 sonuç
    $like = '%' . addcslashes(mb_substr($search_q, 0, 30), '\\%_') . '%';
    $stmt = $pdo->prepare("
        SELECT u.id, u.username, u.avatar FROM users u 
        WHERE u.username LIKE ? 
        AND u.id != ? 
        AND u.role = 'student'
        AND NOT EXISTS (
            SELECT 1 FROM friendships f 
            WHERE (f.sender_id = u.id AND f.receiver_id = ?) 
               OR (f.sender_id = ? AND f.receiver_id = u.id)
        )
        ORDER BY u.username ASC
        LIMIT 20
    ");
    $stmt->execute([$like, $user_id, $user_id, $user_id]);
    $search_results = $stmt->fetchAll();
}
$active_nav = 'friends';
$page_title = 'Arkadaşlar';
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
                <h1>Arkadaşlar</h1>
                <p><?= count($friends) ?> arkadaşın var<?= count($requests) > 0 ? ', ' . count($requests) . ' istek yanıt bekliyor' : '' ?>.</p>
            </div>
        </header>

        <?= ahi_flash() ?>

        <section aria-labelledby="ara-baslik">
            <h2 class="gorunmez" id="ara-baslik">Öğrenci ara</h2>
            <form method="get" class="arama" role="search">
                <div class="alan">
                    <label for="arama">Kullanıcı adıyla öğrenci ara</label>
                    <input class="girdi" type="search" id="arama" name="search" minlength="2" maxlength="30" value="<?= e($search_q) ?>" placeholder="En az 2 harf yaz">
                </div>
                <button class="dugme dugme--ana" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>Ara</button>
            </form>

            <?php if ($search_q !== ''): ?>
                <div class="pano bolum" aria-live="polite">
                    <div class="pano__bas">
                        <h3>“<?= e($search_q) ?>” için sonuçlar</h3>
                        <a class="dugme dugme--duz" href="friends.php">Aramayı temizle</a>
                    </div>
                    <?php if ($search_too_short): ?>
                        <p class="soluk">Aramak için en az 2 harf yaz.</p>
                    <?php elseif (!$search_results): ?>
                        <p class="soluk">Bu adla eklenebilecek bir öğrenci yok. Zaten arkadaşın olanlar ve bekleyen istekler burada çıkmaz.</p>
                    <?php else: ?>
                        <ul class="liste">
                            <?php foreach ($search_results as $r): ?>
                                <li class="liste__satir liste__satir--sar">
                                    <img class="avatar" src="<?= getAvatar($r['avatar'], $r['username']) ?>" alt="">
                                    <div class="liste__govde">
                                        <strong><a href="public_profile.php?user_id=<?= (int) $r['id'] ?>&amp;from=friends"><?= e($r['username']) ?></a></strong>
                                    </div>
                                    <form method="post" class="satir-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="receiver_id" value="<?= (int) $r['id'] ?>">
                                        <button class="dugme dugme--ana" type="submit" name="send_request" value="1"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>Arkadaş olarak ekle</button>
                                    </form>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($requests): ?>
            <section class="bolum" aria-labelledby="gelen-baslik">
                <h2 id="gelen-baslik">Gelen istekler <span class="etiketcik etiketcik--kobalt"><?= count($requests) ?></span></h2>
                <div class="pano">
                    <ul class="liste">
                        <?php foreach ($requests as $req): ?>
                            <li class="liste__satir liste__satir--sar">
                                <img class="avatar" src="<?= getAvatar($req['avatar'], $req['username']) ?>" alt="">
                                <div class="liste__govde">
                                    <strong><a href="public_profile.php?user_id=<?= (int) $req['user_id'] ?>&amp;from=friends"><?= e($req['username']) ?></a></strong>
                                    <span>Seninle arkadaş olmak istiyor</span>
                                </div>
                                <div class="satir-eylem">
                                    <form method="post" class="satir-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="request_id" value="<?= (int) $req['friendship_id'] ?>">
                                        <button class="dugme dugme--firuze" type="submit" name="accept_request" value="1"><i class="fa-solid fa-check" aria-hidden="true"></i>Kabul et</button>
                                    </form>
                                    <form method="post" class="satir-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="friendship_id" value="<?= (int) $req['friendship_id'] ?>">
                                        <button class="dugme" type="submit" name="delete_friend" value="1">Reddet</button>
                                    </form>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>
        <?php endif; ?>

        <section class="bolum" aria-labelledby="arkadas-baslik">
            <h2 id="arkadas-baslik">Arkadaşların</h2>
            <?php if (!$friends): ?>
                <div class="bos">
                    <h3>Henüz arkadaşın yok</h3>
                    <p>Yukarıdaki aramayla bir öğrenciyi bul ya da liderlik tablosundan birinin profiline girip istek gönder.</p>
                    <a class="dugme dugme--ana" href="leaderboard.php">Liderlik tablosuna git</a>
                </div>
            <?php else: ?>
                <div class="pano">
                    <ul class="liste">
                        <?php foreach ($friends as $fr): ?>
                            <?php $frStreak = getCurrentStreak($pdo, $fr['user_id']); ?>
                            <li class="liste__satir liste__satir--sar">
                                <img class="avatar" src="<?= getAvatar($fr['avatar'], $fr['username']) ?>" alt="">
                                <div class="liste__govde">
                                    <strong><a href="public_profile.php?user_id=<?= (int) $fr['user_id'] ?>&amp;from=friends"><?= e($fr['username']) ?></a></strong>
                                    <span class="sayi"><?= e(getRank((int) $fr['xp'])[0]) ?> · <?= number_format((int) $fr['xp'], 0, ',', '.') ?> XP<?= $frStreak > 0 ? ' · ' . (int) $frStreak . ' günlük seri' : '' ?></span>
                                </div>
                                <div class="satir-eylem">
                                    <form method="post" class="satir-form">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="target_id" value="<?= (int) $fr['user_id'] ?>">
                                        <button class="dugme" type="submit" name="poke_friend" value="1" title="Arkadaşına çalışmaya dönmesi için bir bildirim gönderir"><i class="fa-solid fa-hand-point-right" aria-hidden="true"></i>Dürt</button>
                                    </form>
                                    <form method="post" class="satir-form" data-onay="<?= e($fr['username']) ?> arkadaş listenden çıkarılsın mı?">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="friendship_id" value="<?= (int) $fr['friendship_id'] ?>">
                                        <button class="dugme dugme--sil" type="submit" name="delete_friend" value="1">Arkadaşlıktan çıkar</button>
                                    </form>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
        </section>

        <?php if ($sent_requests): ?>
            <section class="bolum" aria-labelledby="giden-baslik">
                <h2 id="giden-baslik">Gönderdiğin istekler</h2>
                <div class="pano">
                    <ul class="liste">
                        <?php foreach ($sent_requests as $req): ?>
                            <li class="liste__satir liste__satir--sar">
                                <img class="avatar" src="<?= getAvatar($req['avatar'], $req['username']) ?>" alt="">
                                <div class="liste__govde">
                                    <strong><a href="public_profile.php?user_id=<?= (int) $req['user_id'] ?>&amp;from=friends"><?= e($req['username']) ?></a></strong>
                                    <span>Yanıt bekleniyor</span>
                                </div>
                                <form method="post" class="satir-form">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="friendship_id" value="<?= (int) $req['friendship_id'] ?>">
                                    <button class="dugme" type="submit" name="delete_friend" value="1">İsteği geri çek</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </section>
        <?php endif; ?>

    </div></main>
</div>
</body>
</html>
