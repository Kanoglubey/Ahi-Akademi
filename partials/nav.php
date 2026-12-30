<?php
if (!function_exists("e")) { http_response_code(403); exit; } // doğrudan açılamaz
// Tek gezinme menüsü: role göre öğeler değişir. Geniş ekranda sol sütun, dar ekranda alt çubuk + çekmece.
// Kullanım:  $active_nav = 'learn';  include __DIR__ . '/partials/nav.php';   (alt klasörden '/../partials/nav.php')
// Gerekenler: $pdo ve açık oturum. Kullanıcı bilgisi yoksa oturumdan okunur.
$__uid = $_SESSION['user_id'] ?? 0;
$__me = null;
if ($__uid) {
    $__st = $pdo->prepare("SELECT id, username, full_name, avatar, role, score FROM users WHERE id = ?");
    $__st->execute([$__uid]);
    $__me = $__st->fetch() ?: null;
}
$__role = $__me['role'] ?? 'student';
$__unread = $__uid ? (int) getUnreadCount($pdo, $__uid) : 0;
$__active = $active_nav ?? '';
// Menüde sayaç gösterilen öğeler: okunmamış bildirim, açık soru bildirimi, okunmamış mesaj.
$__counts = ['notifications' => $__unread];
if ($__me && in_array($__role, ['admin', 'teacher'], true)) {
    $__counts['reports'] = (int) questionReportCount($pdo, $__me);
    if ($__role === 'admin') {
        $__counts['messages'] = (int) contactUnreadCount($pdo);
    }
}

// [anahtar, etiket, yol, simge]
if ($__role === 'admin') {
    $__items = [
        ['dashboard', 'Genel bakış', 'admin/admin.php', 'fa-gauge-high'],
        ['users', 'Kullanıcılar', 'admin/users.php', 'fa-users'],
        ['courses', 'Konular', 'admin/admin_chapters.php', 'fa-book-open'],
        ['questions', 'Sorular', 'admin/admin_questions.php', 'fa-circle-question'],
        ['grades', 'Notlar', 'admin/ogrenci_notlari.php', 'fa-chart-column'],
        ['reports', 'Soru bildirimleri', 'panel/soru_bildirimleri.php', 'fa-flag'],
        ['messages', 'Mesajlar', 'admin/mesajlar.php', 'fa-envelope'],
        ['settings', 'Ayarlar', 'admin/ayarlar.php', 'fa-sliders'],
        ['showcase', 'Karşılama sayfası', 'admin/welcome_settings.php', 'fa-wand-magic-sparkles'],
        ['explore', 'Öğrenci görünümü', 'landing.php', 'fa-eye'],
    ];
    $__role_label = 'Yönetici';
} elseif ($__role === 'teacher') {
    $__items = [
        ['dashboard', 'Panel', 'teacher/index.php', 'fa-gauge-high'],
        ['courses', 'Konular', 'teacher/courses.php', 'fa-book-open'],
        ['questions', 'Sorular', 'teacher/questions.php', 'fa-circle-question'],
        ['assignments', 'Ödevler', 'teacher/admin_assignments.php', 'fa-clipboard-list'],
        ['grades', 'Notlar', 'teacher/grades.php', 'fa-chart-column'],
        ['reports', 'Soru bildirimleri', 'panel/soru_bildirimleri.php', 'fa-flag'],
        ['explore', 'Öğrenci görünümü', 'landing.php', 'fa-eye'],
    ];
    $__role_label = 'Öğretmen';
} else {
    $__items = [
        ['explore', 'Dersler', 'landing.php', 'fa-shapes'],
        ['learn', 'Konularım', 'index.php', 'fa-book-open'],
        ['exam', 'Deneme', 'deneme.php', 'fa-stopwatch'],
        ['mistakes', 'Yanlışlarım', 'yanlislarim.php', 'fa-rotate-left'],
        ['guide', 'Sınav rehberi', 'sinav_rehberi.php', 'fa-compass'],
        ['saved', 'Kaydedilenler', 'kaydedilenler.php', 'fa-bookmark'],
        ['stats', 'İstatistik', 'istatistik.php', 'fa-chart-line'],
        ['assignments', 'Ödevler', 'assignments.php', 'fa-clipboard-list'],
        ['leaderboard', 'Liderlik', 'leaderboard.php', 'fa-ranking-star'],
        ['friends', 'Arkadaşlar', 'friends.php', 'fa-user-group'],
        ['badges', 'Rozetler', 'badges.php', 'fa-award'],
        ['calendar', 'Takvim', 'calendar.php', 'fa-calendar-days'],
        ['notifications', 'Bildirimler', 'notifications.php', 'fa-bell'],
    ];
    $__role_label = getRank((int) ($__me['score'] ?? 0))[0];
}
$__home = $__items[0][2];
$__display = $__me ? ($__me['full_name'] ?: $__me['username']) : '';
?>
<nav class="nav" id="ana-nav" aria-label="Ana menü" data-acik="false">
    <a class="nav__marka" href="<?= e(app_path($__home)) ?>"><span class="yildiz" aria-hidden="true"></span>Ahi Akademi</a>
    <ul class="nav__liste">
        <?php foreach ($__items as [$__key, $__label, $__path, $__icon]): ?>
            <li>
                <a class="nav__bag" href="<?= e(app_path($__path)) ?>"<?= $__active === $__key ? ' aria-current="page"' : '' ?>>
                    <i class="fa-solid <?= $__icon ?>" aria-hidden="true"></i><?= e($__label) ?>
                    <?php if (($__counts[$__key] ?? 0) > 0): $__n = $__counts[$__key]; ?>
                        <span class="nav__sayac" aria-label="<?= $__n ?> yeni"><?= $__n > 99 ? '99+' : $__n ?></span>
                    <?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
    <div class="nav__alt">
        <?php if ($__me): ?>
            <a class="nav__kisi" href="<?= e(app_path($__role === 'student' ? 'profile.php' : $__home)) ?>"<?= $__active === 'profile' ? ' aria-current="page"' : '' ?>>
                <img class="avatar avatar--kucuk" src="<?= getAvatar($__me['avatar'], trim((string) $__me['full_name']) !== '' ? $__me['full_name'] : $__me['username']) ?>" alt="">
                <span><?= e($__display) ?><small><?= e($__role_label) ?><?= $__role === 'student' ? ' · ' . (int) $__me['score'] . ' XP' : '' ?></small></span>
            </a>
        <?php endif; ?>
        <button class="nav__bag" type="button" data-tema-dugme>
            <i class="fa-solid fa-moon tema-ikon--acik" aria-hidden="true"></i><i class="fa-solid fa-sun tema-ikon--koyu" aria-hidden="true"></i><span data-tema-yazi>Koyu görünüm</span>
        </button>
        <form method="post" action="<?= e(app_path('logout.php')) ?>">
            <?= csrf_field() ?>
            <button class="nav__bag" type="submit"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i>Çıkış yap</button>
        </form>
    </div>
</nav>
<div class="altcubuk">
    <?php foreach (array_slice($__items, 0, 4) as [$__key, $__label, $__path, $__icon]): ?>
        <a class="altcubuk__bag" href="<?= e(app_path($__path)) ?>"<?= $__active === $__key ? ' aria-current="page"' : '' ?>>
            <i class="fa-solid <?= $__icon ?>" aria-hidden="true"></i><?= e($__label) ?>
        </a>
    <?php endforeach; ?>
    <button class="altcubuk__bag" type="button" data-nav-ac aria-controls="ana-nav" aria-expanded="false">
        <i class="fa-solid fa-bars" aria-hidden="true"></i>Menü
    </button>
</div>
