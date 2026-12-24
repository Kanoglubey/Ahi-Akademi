<?php
require 'db.php';
require 'functions.php';

// Giriş kontrolü
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}

$user_id = (int) $_SESSION['user_id'];
$stmt = $pdo->prepare("SELECT username, full_name, role, score, daily_goal FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();
if (!$user) {
    // Hesap silinmişse oturum da geçersizdir
    session_destroy();
    header("Location: login.php");
    exit;
}

// Öğrenci görünümüne bakan öğretmen/yöneticiye bildirim ve seri yazılmaz
if ($user['role'] === 'student') {
    checkDailyMotivation($pdo, $user_id);
    logLoginAndCheckStreak($pdo, $user_id);
}

$first_name = strtok(trim((string) ($user['full_name'] ?: $user['username'])), ' ');
$xp = (int) $user['score'];
$rank = getRankProgress($xp);
$current_streak = getCurrentStreak($pdo, $user_id);
$passed_total = getPassedChapterCount($pdo, $user_id);
$wrong_pool = getWrongAnswerCount($pdo, $user_id);

// Günlük hedef (0 = gösterilmez) ve sınav geri sayımı (tarih boş ya da geçmişse null)
$daily_goal = max(0, (int) $user['daily_goal']);
$today_solved = $daily_goal > 0 ? getTodaySolvedCount($pdo, $user_id) : 0;
$goal_percent = $daily_goal > 0 ? min(100, (int) round($today_solved / $daily_goal * 100)) : 0;
$exam_countdown = getExamCountdown($pdo);

// Dersler (languages): toplam konu, geçilen konu, başlanan konu sayılarıyla
$languages = $pdo->query("SELECT * FROM languages ORDER BY list_order ASC, id ASC")->fetchAll();
$total_map = $pdo->query("SELECT language_id, COUNT(*) FROM chapters GROUP BY language_id")->fetchAll(PDO::FETCH_KEY_PAIR);

$stmt = $pdo->prepare("SELECT c.language_id, COUNT(*) FROM user_progress up JOIN chapters c ON up.chapter_id = c.id
                       WHERE up.user_id = ? AND up.score >= ? GROUP BY c.language_id");
$stmt->execute([$user_id, PASS_SCORE]);
$passed_map = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

$stmt = $pdo->prepare("SELECT c.language_id, COUNT(*) FROM chapter_starts cs JOIN chapters c ON cs.chapter_id = c.id
                       WHERE cs.user_id = ? GROUP BY c.language_id");
$stmt->execute([$user_id]);
$started_map = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);

// Başlanan dersler öne alınır; kendi aralarında sıra korunur
$started_langs = array_filter($languages, fn($l) => isset($started_map[$l['id']]) || isset($passed_map[$l['id']]));
$other_langs = array_filter($languages, fn($l) => !isset($started_map[$l['id']]) && !isset($passed_map[$l['id']]));
$languages = array_merge($started_langs, $other_langs);

// Sayfanın tek ana eylemi: kaldığı konu, hiç başlamadıysa ilk konu
$continue = getContinueLesson($pdo, $user_id);
$first_lesson = null;
if (!$continue && !$started_langs) {
    $first_lesson = $pdo->query("SELECT c.id AS chapter_id, c.title, l.name AS lang_name
                                 FROM chapters c JOIN languages l ON l.id = c.language_id
                                 ORDER BY l.list_order ASC, l.id ASC, c.list_order ASC, c.id ASC LIMIT 1")->fetch() ?: null;
}

// Bu haftanın (Pzt–Paz) giriş günleri
$monday = (new DateTime())->setISODate((int) date('o'), (int) date('W'), 1);
$stmt = $pdo->prepare("SELECT DISTINCT DATE(login_time) FROM login_logs WHERE user_id = ? AND login_time >= ?");
$stmt->execute([$user_id, $monday->format('Y-m-d 00:00:00')]);
$login_dates = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
$day_names = [['Pt', 'Pazartesi'], ['Sa', 'Salı'], ['Ça', 'Çarşamba'], ['Pe', 'Perşembe'], ['Cu', 'Cuma'], ['Ct', 'Cumartesi'], ['Pz', 'Pazar']];
$today = date('Y-m-d');
$week = [];
foreach ($day_names as $i => [$short, $long]) {
    $date = (clone $monday)->modify("+$i days")->format('Y-m-d');
    $week[] = ['short' => $short, 'long' => $long, 'active' => isset($login_dates[$date]), 'today' => $date === $today, 'future' => $date > $today];
}

$page_title = 'Dersler';
$active_nav = 'explore';
$extra_css = ['css/pages/ogren.css'];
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
                <h1>Merhaba <?= e($first_name) ?></h1>
                <p><?php if ($continue): ?>Kaldığın yer: <?= e($continue['lang_name']) ?>, “<?= e($continue['title']) ?>”.<?php elseif ($first_lesson): ?>Henüz bir konuya başlamadın. İlk konu: <?= e($first_lesson['lang_name']) ?>, “<?= e($first_lesson['title']) ?>”.<?php else: ?>Aşağıdan bir ders seç ve konularına bak.<?php endif; ?></p>
            </div>
            <div class="sayfa-bas__eylem">
                <?php if ($continue): ?>
                    <a class="dugme dugme--ana dugme--buyuk" href="lesson.php?chapter_id=<?= (int) $continue['chapter_id'] ?>">Konuya devam et<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                <?php elseif ($first_lesson): ?>
                    <a class="dugme dugme--ana dugme--buyuk" href="lesson.php?chapter_id=<?= (int) $first_lesson['chapter_id'] ?>">İlk konuna başla<i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
                <?php endif; ?>
            </div>
        </header>

        <?= flash_render() ?>

        <section class="pano pano--koyu ozet" aria-label="Durumun">
            <dl class="olcu-sirasi">
                <div class="olcu ozet__mertebe">
                    <dt>Mertebe</dt>
                    <dd><?= e($rank['rank']) ?></dd>
                    <dd class="olcu__ek">
                    <?php if ($rank['next'] !== null): ?>
                        <div class="ilerleme ilerleme--ince" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $rank['percent'] ?>" aria-label="<?= e($rank['next']) ?> mertebesine ilerleme"><span style="width:<?= (int) $rank['percent'] ?>%"></span></div>
                        <span class="soluk kucuk"><?= e($rank['next']) ?> için <?= max(0, (int) $rank['next_at'] - $xp) ?> XP kaldı</span>
                    <?php else: ?>
                        <span class="soluk kucuk">En üst mertebe</span>
                    <?php endif; ?>
                    </dd>
                </div>
                <div class="olcu"><dt>XP</dt><dd><?= $xp ?></dd></div>
                <div class="olcu"><dt>Geçilen konu</dt><dd><?= (int) $passed_total ?></dd></div>
                <div class="olcu"><dt>Seri</dt><dd><?= (int) $current_streak ?> gün</dd></div>
            </dl>
            <div class="ozet__alt">
                <?php if ($daily_goal > 0): ?>
                    <dl class="olcu-sirasi">
                        <div class="olcu ozet__hedef">
                            <dt>Bugünkü hedef</dt>
                            <dd><?= $today_solved ?><small> / <?= $daily_goal ?> soru</small></dd>
                            <dd class="olcu__ek">
                            <div class="ilerleme ilerleme--ince" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $daily_goal ?>" aria-valuenow="<?= min($daily_goal, $today_solved) ?>" aria-label="Günlük soru hedefine ilerleme"><span style="width:<?= $goal_percent ?>%"></span></div>
                            <span class="soluk kucuk"><?= $today_solved >= $daily_goal ? 'Bugünkü hedefini tamamladın' : 'Hedefe ' . ($daily_goal - $today_solved) . ' soru kaldı' ?></span>
                            </dd>
                        </div>
                    </dl>
                <?php endif; ?>
                <?php if ($exam_countdown): ?>
                    <dl class="olcu-sirasi">
                        <div class="olcu"><dt><?= e($exam_countdown['label']) ?> kalan</dt><dd><?= (int) $exam_countdown['days'] ?> gün</dd></div>
                    </dl>
                <?php endif; ?>
            <div class="hafta">
                <span class="soluk kucuk" id="haftaBaslik">Bu hafta giriş yaptığın günler</span>
                <ol class="hafta__gunler" aria-labelledby="haftaBaslik">
                    <?php foreach ($week as $d): ?>
                        <li<?= $d['today'] ? ' class="hafta__bugun"' : '' ?>>
                            <span class="yildiz yildiz--kucuk <?= $d['active'] ? 'yildiz--firuze' : 'yildiz--bos' ?>" aria-hidden="true"></span>
                            <span aria-hidden="true"><?= $d['short'] ?></span>
                            <span class="gorunmez"><?= $d['long'] ?><?= $d['today'] ? ' (bugün)' : '' ?>: <?= $d['active'] ? 'giriş yaptın' : ($d['future'] ? 'henüz gelmedi' : 'giriş yapmadın') ?></span>
                        </li>
                    <?php endforeach; ?>
                </ol>
            </div>
            </div>
        </section>

        <nav class="sira kisayollar" aria-label="Kısayollar">
            <a class="dugme" href="deneme.php"><i class="fa-solid fa-stopwatch" aria-hidden="true"></i>Deneme çöz</a>
            <?php if ($wrong_pool > 0): ?>
                <a class="dugme" href="yanlislarim.php"><i class="fa-solid fa-rotate-left" aria-hidden="true"></i>Yanlışların: <?= $wrong_pool ?> soru</a>
            <?php endif; ?>
        </nav>

        <section class="bolum">
            <div class="bolum__bas"><h2>Dersler</h2><span class="soluk kucuk"><?= count($languages) ?> ders</span></div>
            <?php if (!$languages): ?>
                <div class="bos"><h3>Henüz ders eklenmemiş</h3><p>Dersler eklendiğinde burada görünür.</p></div>
            <?php else: ?>
                <div class="kurs-izgara">
                    <?php foreach ($languages as $lang): ?>
                        <?php
                        $total = (int) ($total_map[$lang['id']] ?? 0);
                        $passed = (int) ($passed_map[$lang['id']] ?? 0);
                        $percent = $total > 0 ? min(100, (int) round($passed / $total * 100)) : 0;
                        $is_started = isset($started_map[$lang['id']]) || $passed > 0;
                        ?>
                        <a class="kurs" href="index.php?lang_id=<?= (int) $lang['id'] ?>">
                            <div class="kurs__bas">
                                <span class="kurs__simge" aria-hidden="true"><i class="<?= e(safe_icon_class($lang['icon_class'])) ?>"></i></span>
                                <span class="kurs__ad"><?= e($lang['name']) ?></span>
                            </div>
                            <p><?= e($lang['description'] ?: 'Bu dersin açıklaması henüz yazılmadı.') ?></p>
                            <div class="ilerleme" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= $percent ?>" aria-label="<?= e($lang['name']) ?> ilerlemesi"><span style="width:<?= $percent ?>%"></span></div>
                            <div class="kurs__alt"><span><?= $passed ?> / <?= $total ?> konu</span><span><?= $total === 0 ? 'Konu yok' : ($passed >= $total ? 'Tamamlandı' : ($is_started ? 'Devam ediyor' : 'Başlanmadı')) ?></span></div>
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div></main>
</div>
</body>
</html>
