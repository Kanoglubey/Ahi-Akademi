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
$lang_filter = max(0, (int) ($_REQUEST['ders'] ?? 0));
$page = max(1, (int) ($_REQUEST['sayfa'] ?? 1));
$per_page = 20;

$self_url = function (int $lang, int $page = 1) {
    $query = array_filter(['ders' => $lang, 'sayfa' => $page > 1 ? $page : 0]);
    return 'kaydedilenler.php' . ($query ? '?' . http_build_query($query) : '');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $question_id = (int) ($_POST['soru_id'] ?? 0);
    $stmt = $pdo->prepare("DELETE FROM saved_questions WHERE user_id = ? AND question_id = ?");
    $stmt->execute([$user_id, $question_id]);
    if ($stmt->rowCount() > 0) {
        flash_set('success', 'Soru kayıttan çıkarıldı.');
    } else {
        flash_set('error', 'Bu soru kaydedilenlerinde değil.');
    }
    header("Location: " . $self_url($lang_filter, $page));
    exit;
}

// Derse göre sayılar (süzgeç hapları)
$stmt = $pdo->prepare("SELECT l.id, l.name, COUNT(*) AS n
                       FROM saved_questions s
                       JOIN questions q ON q.id = s.question_id
                       JOIN chapters c ON c.id = q.chapter_id
                       JOIN languages l ON l.id = c.language_id
                       WHERE s.user_id = ?
                       GROUP BY l.id, l.name, l.list_order
                       ORDER BY l.list_order ASC, l.id ASC");
$stmt->execute([$user_id]);
$groups = $stmt->fetchAll();
$total = array_sum(array_column($groups, 'n'));
$filter_name = '';
$filter_count = $total;
foreach ($groups as $g) {
    if ((int) $g['id'] === $lang_filter) {
        $filter_name = $g['name'];
        $filter_count = (int) $g['n'];
    }
}
// Süzülen derste kayıt kalmadıysa (ya da ders yoksa) tümüne dönülür
if ($lang_filter && $filter_name === '') {
    header("Location: kaydedilenler.php");
    exit;
}

$page_count = max(1, (int) ceil($filter_count / $per_page));
if ($page > $page_count) {
    header("Location: " . $self_url($lang_filter, $page_count));
    exit;
}

$sql = "SELECT q.*, s.created_at AS saved_at, c.title AS chapter_title, l.name AS lang_name
        FROM saved_questions s
        JOIN questions q ON q.id = s.question_id
        JOIN chapters c ON c.id = q.chapter_id
        JOIN languages l ON l.id = c.language_id
        WHERE s.user_id = ?" . ($lang_filter ? " AND l.id = ?" : "") . "
        ORDER BY s.created_at DESC, q.id DESC
        LIMIT " . (int) $per_page . " OFFSET " . (int) (($page - 1) * $per_page);
$stmt = $pdo->prepare($sql);
$stmt->execute($lang_filter ? [$user_id, $lang_filter] : [$user_id]);
$questions = $stmt->fetchAll();
$tools = questionToolState($pdo, $user_id);

$page_title = 'Kaydedilenler';
$active_nav = 'saved';
$extra_css = ['css/pages/sinav.css', 'css/pages/ders.css', 'css/pages/soru-arac.css'];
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
                <h1>Kaydedilenler</h1>
                <p><?php if ($total > 0): ?><?= $total ?> soru kaydettin. Cevabı görmeden önce soruyu yeniden çözmeyi dene.<?php else: ?>Yeniden bakmak istediğin soruları burada toplarsın.<?php endif; ?></p>
            </div>
        </header>

        <?= flash_render() ?>

        <?php if ($total === 0): ?>
            <div class="bos">
                <h3>Henüz soru kaydetmedin</h3>
                <p>Konu testi, deneme ya da yanlışlarım sonucundaki bir sorunun altında “Kaydet”e bas; soru çözümüyle birlikte buraya eklenir.</p>
                <div class="sira">
                    <a class="dugme dugme--ana" href="landing.php">Derslere git</a>
                    <a class="dugme" href="deneme.php">Deneme çöz</a>
                </div>
            </div>
        <?php else: ?>
            <?php if (count($groups) > 1): ?>
                <nav class="haplar" aria-label="Derse göre süz">
                    <a class="hap" href="kaydedilenler.php"<?= $lang_filter === 0 ? ' aria-current="true"' : '' ?>>Tümü (<?= $total ?>)</a>
                    <?php foreach ($groups as $g): ?>
                        <a class="hap" href="<?= e($self_url((int) $g['id'])) ?>"<?= (int) $g['id'] === $lang_filter ? ' aria-current="true"' : '' ?>><?= e($g['name']) ?> (<?= (int) $g['n'] ?>)</a>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <ol class="dokum">
                <?php foreach ($questions as $i => $q): ?>
                    <?php
                    $right = strtolower((string) $q['correct_option']);
                    $snippet = trim((string) ($q['code_snippet'] ?? ''));
                    $explanation = trim((string) ($q['explanation'] ?? ''));
                    ?>
                    <li class="dokum__soru">
                        <span class="kayit__ust"><?= e($q['lang_name']) ?> · <?= e($q['chapter_title']) ?> · <?= e(ahi_tarih($q['saved_at'])) ?></span>
                        <?php if ($snippet !== ''): ?>
                            <div class="yazi soru__kod"><?= e($snippet) ?></div>
                        <?php endif; ?>
                        <p class="dokum__metin"><?= ($page - 1) * $per_page + $i + 1 ?>. <?= e($q['question_text']) ?></p>
                        <?php if (!empty($q['image_url'])): ?>
                            <img class="soru__gorsel" src="<?= e($q['image_url']) ?>" alt="Soruya ait görsel">
                        <?php endif; ?>
                        <ol class="kayit__siklar">
                            <?php foreach (['a', 'b', 'c', 'd', 'e'] as $opt): ?>
                                <?php if (trim((string) ($q['option_' . $opt] ?? '')) === '') { continue; } ?>
                                <li><b><?= strtoupper($opt) ?>)</b><span><?= e($q['option_' . $opt]) ?></span></li>
                            <?php endforeach; ?>
                        </ol>
                        <details class="dokum__cozum">
                            <summary>Cevabı göster</summary>
                            <p><strong>Doğru cevap:</strong> <?= e(strtoupper($right) . ') ' . ($q['option_' . $right] ?? '')) ?></p>
                            <?php if ($explanation !== ''): ?>
                                <p class="duz-metin"><?= e($explanation) ?></p>
                            <?php else: ?>
                                <p class="soluk kucuk">Bu sorunun çözümü henüz yazılmadı.</p>
                            <?php endif; ?>
                        </details>
                        <div class="soru-arac" data-soru-arac data-soru="<?= (int) $q['id'] ?>">
                            <form method="post" action="<?= e($self_url($lang_filter, $page)) ?>" class="satir-form">
                                <?= csrf_field() ?>
                                <input type="hidden" name="soru_id" value="<?= (int) $q['id'] ?>">
                                <button class="dugme soru-arac__dugme" type="submit"><i class="fa-solid fa-bookmark" aria-hidden="true"></i><span>Kayıttan çıkar</span></button>
                            </form>
                            <?php $reported = isset($tools['reported'][(int) $q['id']]); ?>
                            <button class="dugme dugme--duz soru-arac__dugme" type="button" data-soru-bildir<?= $reported ? ' disabled' : '' ?>><i class="fa-regular fa-flag" aria-hidden="true"></i><span><?= $reported ? 'Bildirildi' : 'Hata bildir' ?></span></button>
                            <span class="soru-arac__durum" role="status"></span>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>

            <?php if ($page_count > 1): ?>
                <nav class="kayit__sayfa" aria-label="Sayfalar">
                    <?php if ($page > 1): ?>
                        <a class="dugme" href="<?= e($self_url($lang_filter, $page - 1)) ?>"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i>Önceki</a>
                    <?php endif; ?>
                    <span class="soluk kucuk">Sayfa <?= $page ?> / <?= $page_count ?></span>
                    <?php if ($page < $page_count): ?>
                        <a class="dugme" href="<?= e($self_url($lang_filter, $page + 1)) ?>">Sonraki<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    </div></main>
</div>
<?= $total > 0 ? renderQuestionToolsDialog() : '' ?>
</body>
</html>
