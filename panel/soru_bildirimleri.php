<?php
require '../db.php';
require '../functions.php';
require __DIR__ . '/_helpers.php';
session_start();

// Öğrencilerin bildirdiği soru hataları. Admin hepsini, öğretmen yalnız kendi derslerinin sorularını görür.
$user = requireRole($pdo, ['admin', 'teacher']);
$area = $user['role'] === 'admin' ? 'admin' : 'teacher';
$panel = panel_context($area);
$edit_base = app_path($area . '/' . $panel['question_edit']);

const BILDIRIM_SAYFA = 20;
$statuses = ['acik' => 'Açık', 'cozuldu' => 'Çözüldü'];
$reasons = questionReportReasons();

$url = function ($status, $page = 1) {
    $q = array_filter(['durum' => $status === 'acik' ? '' : $status, 'sayfa' => $page > 1 ? $page : '']);
    return 'soru_bildirimleri.php' . ($q ? '?' . http_build_query($q) : '');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $back_status = isset($_POST['durum']) && isset($statuses[$_POST['durum']]) ? $_POST['durum'] : 'acik';
    $back = $url($back_status, max(1, (int) ($_POST['sayfa'] ?? 0)));

    $report_id = (int) ($_POST['report_id'] ?? 0);
    $stmt = $pdo->prepare("SELECT id, question_id, status FROM question_reports WHERE id = ?");
    $stmt->execute([$report_id]);
    $report = $stmt->fetch();
    if (!$report) {
        panel_redirect($back, 'error', 'Bildirim bulunamadı; soru silinmiş olabilir.');
    }
    denyUnless(canManageQuestion($pdo, $user, $report['question_id']));

    if (isset($_POST['resolve'])) {
        $pdo->prepare("UPDATE question_reports SET status = 'cozuldu', resolved_at = NOW() WHERE id = ?")->execute([$report_id]);
        panel_redirect($back, 'success', 'Bildirim çözüldü olarak işaretlendi.');
    }
    if (isset($_POST['reopen'])) {
        $pdo->prepare("UPDATE question_reports SET status = 'acik', resolved_at = NULL WHERE id = ?")->execute([$report_id]);
        panel_redirect($back, 'success', 'Bildirim yeniden açıldı.');
    }
    panel_redirect($back);
}

$status = isset($_GET['durum']) && is_string($_GET['durum']) && isset($statuses[$_GET['durum']]) ? $_GET['durum'] : 'acik';
$page = max(1, (int) ($_GET['sayfa'] ?? 0));

$counts = ['acik' => questionReportCount($pdo, $user, 'acik'), 'cozuldu' => questionReportCount($pdo, $user, 'cozuldu')];
$pages = max(1, (int) ceil($counts[$status] / BILDIRIM_SAYFA));
if ($page > $pages) {
    panel_redirect($url($status, $pages));
}

$reports = [];
$lang_ids = manageableLanguageIds($pdo, $user);
if ($lang_ids !== [] && $counts[$status] > 0) {
    $sql = "SELECT r.*, q.question_text, c.title AS chapter_title, c.list_order, l.name AS lang_name, u.username
            FROM question_reports r
            JOIN questions q ON q.id = r.question_id
            JOIN chapters c ON c.id = q.chapter_id
            JOIN languages l ON l.id = c.language_id
            LEFT JOIN users u ON u.id = r.user_id
            WHERE r.status = ?";
    $params = [$status];
    if ($lang_ids !== null) {
        $sql .= " AND c.language_id IN (" . implode(',', array_fill(0, count($lang_ids), '?')) . ")";
        $params = array_merge($params, $lang_ids);
    }
    // Açıklarda en eski bekleyen üstte; çözülenlerde en son çözülen üstte
    $sql .= $status === 'acik' ? " ORDER BY r.created_at ASC, r.id ASC" : " ORDER BY r.resolved_at DESC, r.id DESC";
    $sql .= " LIMIT " . BILDIRIM_SAYFA . " OFFSET " . (($page - 1) * BILDIRIM_SAYFA);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $reports = $stmt->fetchAll();
}

$page_title = 'Soru bildirimleri';
$active_nav = 'reports';
$extra_css = ['css/pages/yonetim.css', 'css/pages/yonetim-ek.css'];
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
                <h1>Soru bildirimleri</h1>
                <p>Öğrencilerin hatalı bulduğu sorular. Soruyu düzelt, sonra bildirimi çözüldü olarak işaretle.</p>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <nav class="haplar" aria-label="Duruma göre süz">
            <?php foreach ($statuses as $key => $label): ?>
            <a class="hap" href="<?= e($url($key)) ?>"<?= $status === $key ? ' aria-current="true"' : '' ?>><?= $label ?> <span class="sayi"><?= $counts[$key] ?></span></a>
            <?php endforeach; ?>
        </nav>

        <?php if (!$reports): ?>
        <div class="bos">
            <?php if ($status === 'acik'): ?>
            <h3>Açık bildirim yok</h3>
            <p>Bir öğrenci bir soruda hata bildirdiğinde burada görünür.</p>
            <?php if ($counts['cozuldu'] > 0): ?><a class="dugme" href="<?= e($url('cozuldu')) ?>">Çözülenleri gör</a><?php endif; ?>
            <?php else: ?>
            <h3>Çözülmüş bildirim yok</h3>
            <p>Çözüldü olarak işaretlediğin bildirimler burada durur.</p>
            <a class="dugme" href="<?= e($url('acik')) ?>">Açık bildirimlere dön</a>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="pano">
            <?php foreach ($reports as $r):
                $text = trim(preg_replace('/\s+/u', ' ', (string) $r['question_text']));
                $note = trim((string) $r['note']); ?>
            <article class="bildirim">
                <div class="bildirim__ust">
                    <span class="etiketcik <?= $status === 'acik' ? 'etiketcik--kiremit' : 'etiketcik--firuze' ?>"><?= e($reasons[$r['reason']] ?? $reasons['diger']) ?></span>
                    <span class="bildirim__yer"><?= e($r['lang_name']) ?> · <?= (int) $r['list_order'] ?>. <?= e($r['chapter_title']) ?></span>
                </div>
                <p class="bildirim__soru"><?= e(mb_strlen($text) > 240 ? mb_substr($text, 0, 240) . '…' : $text) ?></p>
                <?php if ($note !== ''): ?>
                <p class="bildirim__not"><span class="gorunmez">Öğrencinin notu: </span><?= e($note) ?></p>
                <?php endif; ?>
                <div class="bildirim__alt">
                    <span class="bildirim__kim">
                        <?= $r['username'] !== null ? e($r['username']) : 'Silinmiş kullanıcı' ?> · <?= e(panel_date($r['created_at'], true)) ?><?php if ($status === 'cozuldu' && $r['resolved_at']): ?> · <?= e(panel_date($r['resolved_at'], true)) ?> tarihinde çözüldü<?php endif; ?>
                    </span>
                    <div class="bildirim__eylem">
                        <a class="dugme dugme--kucuk" href="<?= e($edit_base) ?>?id=<?= (int) $r['question_id'] ?>">Soruyu düzenle</a>
                        <form method="post" class="satir-form">
                            <?= csrf_field() ?>
                            <input type="hidden" name="report_id" value="<?= (int) $r['id'] ?>">
                            <input type="hidden" name="durum" value="<?= e($status) ?>">
                            <input type="hidden" name="sayfa" value="<?= $page ?>">
                            <?php if ($status === 'acik'): ?>
                            <button class="dugme dugme--kucuk dugme--ana" type="submit" name="resolve" value="1">Çözüldü işaretle</button>
                            <?php else: ?>
                            <button class="dugme dugme--kucuk" type="submit" name="reopen" value="1">Yeniden aç</button>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
        <?= pagerRender($page, $pages, ['durum' => $status === 'acik' ? '' : $status]) ?>
        <?php endif; ?>
    </div></main>
</div>
</body>
</html>
