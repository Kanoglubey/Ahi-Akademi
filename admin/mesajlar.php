<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';
session_start();

// İletişim formundan gelen mesajlar: yalnız yönetici
$user = requireRole($pdo, ['admin']);

const MESAJ_SAYFA = 20;
$page = max(1, (int) ($_GET['sayfa'] ?? 0));
$list_url = 'mesajlar.php' . ($page > 1 ? '?sayfa=' . $page : '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $id = (int) ($_POST['message_id'] ?? 0);
    $back_page = max(1, (int) ($_POST['sayfa'] ?? 0));
    $back = 'mesajlar.php' . ($back_page > 1 ? '?sayfa=' . $back_page : '');

    if (isset($_POST['delete_message'])) {
        $del = $pdo->prepare("DELETE FROM contact_messages WHERE id = ?");
        $del->execute([$id]);
        if ($del->rowCount()) {
            panel_redirect($back, 'success', 'Mesaj silindi.');
        }
        panel_redirect($back, 'error', 'Mesaj bulunamadı; daha önce silinmiş olabilir.');
    }

    if (isset($_POST['mark_unread'])) {
        $pdo->prepare("UPDATE contact_messages SET is_read = 0 WHERE id = ?")->execute([$id]);
        panel_redirect($back, 'success', 'Mesaj okunmadı olarak işaretlendi.');
    }

    panel_redirect($back);
}

// Tek mesaj: açılınca okundu olur
$open = null;
if (isset($_GET['id'])) {
    $stmt = $pdo->prepare("SELECT * FROM contact_messages WHERE id = ?");
    $stmt->execute([is_scalar($_GET['id']) ? (int) $_GET['id'] : 0]);
    $open = $stmt->fetch();
    if (!$open) {
        panel_redirect($list_url, 'error', 'Mesaj bulunamadı; silinmiş olabilir.');
    }
    if (!(int) $open['is_read']) {
        $pdo->prepare("UPDATE contact_messages SET is_read = 1 WHERE id = ?")->execute([(int) $open['id']]);
    }
}

$unread = contactUnreadCount($pdo);
$messages = [];
$pages = 1;
$total = 0;
if (!$open) {
    $total = (int) $pdo->query("SELECT COUNT(*) FROM contact_messages")->fetchColumn();
    $pages = max(1, (int) ceil($total / MESAJ_SAYFA));
    if ($page > $pages) {
        panel_redirect('mesajlar.php' . ($pages > 1 ? '?sayfa=' . $pages : ''));
    }
    // Okunmamışlar üstte, sonra yeniden eskiye
    $stmt = $pdo->prepare("SELECT * FROM contact_messages ORDER BY is_read ASC, created_at DESC, id DESC LIMIT ? OFFSET ?");
    $stmt->bindValue(1, MESAJ_SAYFA, PDO::PARAM_INT);
    $stmt->bindValue(2, ($page - 1) * MESAJ_SAYFA, PDO::PARAM_INT);
    $stmt->execute();
    $messages = $stmt->fetchAll();
}

$page_title = $open ? 'Mesaj' : 'Mesajlar';
$active_nav = 'messages';
$extra_css = ['css/pages/yonetim.css', 'css/pages/yonetim-ek.css'];
?>
<!DOCTYPE html>
<html lang="tr">
<head><?php include __DIR__ . '/../partials/head.php'; ?></head>
<body>
<div class="kabuk">
    <?php include __DIR__ . '/../partials/nav.php'; ?>
    <main class="icerik"><div class="icerik__sinir">
<?php if ($open):
    // Adres mailto içinde yüzde kodlanır; @ okunaklı kalır
    $mailto = 'mailto:' . str_replace('%40', '@', rawurlencode($open['email']))
        . '?subject=' . rawurlencode('Ahi Akademi: mesajınız hakkında');
?>
        <a class="geri" href="<?= e($list_url) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Mesajlara dön</a>
        <header class="sayfa-bas">
            <div class="mesaj-kim">
                <h1><?= e($open['name']) ?></h1>
                <p><?= e($open['email']) ?> · <?= e(panel_date($open['created_at'], true)) ?></p>
            </div>
            <div class="sayfa-bas__eylem">
                <a class="dugme dugme--ana" href="<?= e($mailto) ?>"><i class="fa-solid fa-reply" aria-hidden="true"></i>Yanıtla</a>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <section class="pano" aria-label="Mesaj metni">
            <p class="mesaj-metin"><?= e($open['message']) ?></p>
        </section>

        <div class="form-eylem mesaj-eylem">
            <form method="post" class="satir-form">
                <?= csrf_field() ?>
                <input type="hidden" name="message_id" value="<?= (int) $open['id'] ?>">
                <input type="hidden" name="sayfa" value="<?= $page ?>">
                <button class="dugme" type="submit" name="mark_unread" value="1">Okunmadı olarak işaretle</button>
            </form>
            <form method="post" class="satir-form" data-onay="Bu mesaj silinecek. Bu işlem geri alınamaz. Silinsin mi?">
                <?= csrf_field() ?>
                <input type="hidden" name="message_id" value="<?= (int) $open['id'] ?>">
                <input type="hidden" name="sayfa" value="<?= $page ?>">
                <button class="dugme dugme--sil" type="submit" name="delete_message" value="1">Mesajı sil</button>
            </form>
        </div>
<?php else: ?>
        <header class="sayfa-bas">
            <div>
                <h1>Mesajlar</h1>
                <p><?php if ($total === 0): ?>İletişim formundan gelen mesajlar burada toplanır.<?php elseif ($unread > 0): ?><?= $unread ?> okunmamış mesaj var. Toplam <?= $total ?> mesaj.<?php else: ?>Okunmamış mesaj yok. Toplam <?= $total ?> mesaj.<?php endif; ?></p>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <?php if (!$messages): ?>
        <div class="bos">
            <h3>Henüz mesaj yok</h3>
            <p>Karşılama sayfasındaki iletişim formu doldurulunca mesaj buraya düşer.</p>
            <a class="dugme" href="../welcome.php#iletisim">İletişim formunu gör</a>
        </div>
        <?php else: ?>
        <div class="pano">
            <ul class="liste">
                <?php foreach ($messages as $m): $new = !(int) $m['is_read'];
                    $flat = trim(preg_replace('/\s+/u', ' ', (string) $m['message']));
                    $href = 'mesajlar.php?id=' . (int) $m['id'] . ($page > 1 ? '&sayfa=' . $page : ''); ?>
                <li class="liste__satir mesaj-satir<?= $new ? ' mesaj-satir--yeni' : '' ?>">
                    <a class="mesaj-bag" href="<?= e($href) ?>">
                        <span class="mesaj-nokta" aria-hidden="true"></span>
                        <span class="mesaj-ozet">
                            <span class="mesaj-ad"><?php if ($new): ?><span class="gorunmez">Okunmadı: </span><?php endif; ?><?= e($m['name']) ?></span>
                            <span class="mesaj-kesit"><?= e(mb_strlen($flat) > 140 ? mb_substr($flat, 0, 140) . '…' : $flat) ?></span>
                        </span>
                        <span class="mesaj-tarih"><?= e(panel_date($m['created_at'], true)) ?></span>
                    </a>
                    <form method="post" class="satir-form" data-onay="<?= e($m['name']) ?> adlı kişinin mesajı silinecek. Bu işlem geri alınamaz. Silinsin mi?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                        <input type="hidden" name="sayfa" value="<?= $page ?>">
                        <button class="dugme dugme--kucuk dugme--sil" type="submit" name="delete_message" value="1" aria-label="<?= e($m['name']) ?>: mesajı sil">Sil</button>
                    </form>
                </li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?= pagerRender($page, $pages) ?>
        <?php endif; ?>
<?php endif; ?>
    </div></main>
</div>
</body>
</html>
