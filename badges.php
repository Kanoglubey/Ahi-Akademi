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

// Filtre parametresi
$filter_lang = (isset($_GET['lang']) && is_string($_GET['lang']) && trim($_GET['lang']) !== '') ? strtolower(trim($_GET['lang'])) : null;

// Tüm dilleri çek
$stmt = $pdo->query("SELECT * FROM languages ORDER BY id ASC");
$languages = $stmt->fetchAll();

// languages.slug -> rozet öneki
$slug_map = [];
foreach ($languages as $lang) {
    $ls = strtolower($lang['slug']);
    $slug_map[$ls] = badgePrefixForLanguageSlug($ls);
}

// TÜM rozetleri çek (kazanılmış durumlarıyla)
$all_badges = getAllBadgesWithStatus($pdo, $user_id);

// Rozetleri dil bazlı grupla
$badges_by_lang = [];
$general_badges = [];

foreach ($all_badges as $badge) {
    $slug = strtolower($badge['slug']);
    $matched = false;

    foreach ($languages as $lang) {
        $lang_slug = strtolower($lang['slug']);
        $badge_prefix = $slug_map[$lang_slug] ?? $lang_slug;

        // Badge slug'ı dil prefix'i ile başlıyor mu?
        if (strpos($slug, $badge_prefix . '_') === 0) {
            if (!isset($badges_by_lang[$lang_slug])) {
                $badges_by_lang[$lang_slug] = [
                    'lang' => $lang,
                    'badges' => []
                ];
            }
            $badges_by_lang[$lang_slug]['badges'][] = $badge;
            $matched = true;
            break;
        }
    }

    if (!$matched) {
        $general_badges[] = $badge;
    }
}

// Kazanılan sayısı
$earned_count = 0;
foreach ($all_badges as $b) {
    if ($b['earned'])
        $earned_count++;
}


// "5 farklı ders tamamladın!" -> "5 farklı ders tamamla." (kilitli rozette nasıl kazanılacağını söyler)
function badgeHowTo($description)
{
    $text = rtrim(trim((string) $description), '!. ');
    $imperative = preg_replace('/[dt][ıiuü]n$/u', '', $text, 1, $changed);
    return ($changed ? $imperative : $text) . '.';
}

// Rozet (üç listede de aynı)
function renderBadgeCard($badge)
{
    $earned = (bool) $badge['earned'];
    ?>
    <li class="rozet<?= $earned ? '' : ' rozet--kilitli' ?>">
        <span class="yildiz" aria-hidden="true"><i class="<?= e(getBadgeIconClass($badge['icon'])) ?>"></i></span>
        <strong><?= e($badge['name']) ?></strong>
        <?php if ($earned): ?>
            <span><?= e(ahi_tarih($badge['earned_at'])) ?> tarihinde kazandın</span>
            <span class="sayi">+<?= (int) $badge['xp_reward'] ?> XP</span>
        <?php else: ?>
            <span><span class="gorunmez">Kilitli. </span><?= e(badgeHowTo($badge['description'])) ?></span>
            <span class="sayi">+<?= (int) $badge['xp_reward'] ?> XP</span>
        <?php endif; ?>
    </li>
    <?php
}

// Başlık + rozet ızgarası
function renderBadgeGroup($title, array $badges)
{
    $earned = count(array_filter($badges, fn($b) => $b['earned']));
    ?>
    <section class="bolum">
        <div class="bolum__bas">
            <h2><?= e($title) ?></h2>
            <span class="soluk kucuk sayi"><?= $earned ?> / <?= count($badges) ?> kazanıldı</span>
        </div>
        <ul class="rozet-izgara liste">
            <?php foreach ($badges as $badge) { renderBadgeCard($badge); } ?>
        </ul>
    </section>
    <?php
}

// Seçili dil (süzgeç)
$filtered_data = null;
if ($filter_lang !== null) {
    foreach ($badges_by_lang as $ls => $data) {
        if ((string) $ls === $filter_lang) {
            $filtered_data = $data;
            break;
        }
    }
}

$page_title = 'Rozetler';
$active_nav = 'badges';
$extra_css = ['css/pages/sosyal.css'];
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

        <header class="sayfa-bas">
            <div>
                <h1>Rozetler</h1>
                <p><?= count($all_badges) ?> rozetten <?= $earned_count ?> tanesini kazandın. Kilitli rozetlerin altında nasıl kazanılacağı yazar.</p>
            </div>
        </header>

        <nav class="haplar" aria-label="Derse göre süz">
            <a class="hap" href="badges.php" <?= $filter_lang === null ? 'aria-current="true"' : '' ?>>Tümü</a>
            <?php foreach ($languages as $lang): ?>
                <?php $ls = strtolower($lang['slug']); ?>
                <a class="hap" href="badges.php?lang=<?= e(urlencode($ls)) ?>" <?= $filter_lang === $ls ? 'aria-current="true"' : '' ?>><i class="<?= e(safe_icon_class($lang['icon_class'])) ?>" aria-hidden="true"></i><?= e($lang['name']) ?></a>
            <?php endforeach; ?>
        </nav>

        <?php if ($filter_lang !== null): ?>
            <?php if ($filtered_data): ?>
                <?php renderBadgeGroup($filtered_data['lang']['name'] . ' rozetleri', $filtered_data['badges']); ?>
            <?php else: ?>
                <div class="bos">
                    <h3>Bu ders için rozet yok</h3>
                    <p>Başka bir ders seç ya da tüm rozetlere dön.</p>
                    <a class="dugme" href="badges.php">Tüm rozetler</a>
                </div>
            <?php endif; ?>
        <?php elseif (!$general_badges && !$badges_by_lang): ?>
            <div class="bos">
                <h3>Henüz rozet tanımlanmamış</h3>
                <p>Rozetler eklendiğinde burada listelenir. O zamana kadar konulara devam edebilirsin.</p>
                <a class="dugme dugme--ana" href="index.php">Derslere git</a>
            </div>
        <?php else: ?>
            <?php if ($general_badges): ?>
                <?php renderBadgeGroup('Genel rozetler', $general_badges); ?>
            <?php endif; ?>
            <?php foreach ($badges_by_lang as $data): ?>
                <?php renderBadgeGroup($data['lang']['name'], $data['badges']); ?>
            <?php endforeach; ?>
        <?php endif; ?>

    </div></main>
</div>
</body>
</html>
