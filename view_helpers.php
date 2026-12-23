<?php
// Profil ve sosyal sayfaların ortak görünüm yardımcıları (yalnızca HTML üretir, veri değiştirmez).
// functions.php'den sonra dahil edilir. Doğrudan açılırsa bir şey yapmaz.

// Flash mesajını ahi.css uyarı kutusu olarak basar.
function ahi_flash()
{
    $flash = flash_get();
    return $flash ? ahi_uyari($flash['type'] === 'success' ? 'basari' : 'hata', $flash['message']) : '';
}

function ahi_uyari($kind, $message)
{
    $icon = $kind === 'basari' ? 'fa-circle-check' : ($kind === 'bilgi' ? 'fa-circle-info' : 'fa-circle-exclamation');
    return '<div class="uyari uyari--' . $kind . '" role="' . ($kind === 'hata' ? 'alert' : 'status') . '">'
        . '<i class="fa-solid ' . $icon . '" aria-hidden="true"></i><div>' . e($message) . '</div></div>';
}

// 12 Ara 2026 / 12 Ara 2026 14:30
function ahi_tarih($datetime, $withTime = false)
{
    $ts = is_numeric($datetime) ? (int) $datetime : strtotime((string) $datetime);
    if (!$ts) {
        return '';
    }
    $months = [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    return (int) date('j', $ts) . ' ' . $months[(int) date('n', $ts)] . ' ' . date('Y', $ts) . ($withTime ? ' ' . date('H:i', $ts) : '');
}

// Mertebe etiketi. Ad getRank()'ten gelir; burada yalnızca etiketin tonu seçilir.
function ahi_mertebe($score)
{
    $name = getRank((int) $score)[0];
    $tones = ['Kalfa' => ' etiketcik--kobalt', 'Usta' => ' etiketcik--firuze', 'Ahi' => ' etiketcik--pirinc'];
    return '<span class="etiketcik' . ($tones[$name] ?? '') . '">' . e($name) . '</span>';
}

// Koyu panoda ölçüler ve bir sonraki mertebeye ilerleme
function ahi_profil_olculer($xp, $passed, $streak, $badgeCount, $own = true)
{
    $progress = function_exists('getRankProgress') ? getRankProgress($xp) : null;
    ?>
    <section class="pano pano--koyu" aria-label="Özet">
        <dl class="olcu-sirasi">
            <div class="olcu"><dt>XP</dt><dd><?= number_format((int) $xp, 0, ',', '.') ?></dd></div>
            <div class="olcu"><dt>Geçilen konu</dt><dd><?= (int) $passed ?></dd></div>
            <div class="olcu"><dt>Giriş serisi</dt><dd><?= (int) $streak ?> gün</dd></div>
            <div class="olcu"><dt>Rozet</dt><dd><?= (int) $badgeCount ?></dd></div>
        </dl>
        <?php if ($progress): ?>
            <div class="mertebe-yol">
                <?php if ($progress['next'] !== null): ?>
                    <?php $left = max(0, (int) $progress['next_at'] - (int) $xp); ?>
                    <div class="ilerleme ilerleme--ince" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int) $progress['percent'] ?>" aria-label="<?= e($progress['next']) ?> mertebesine ilerleme">
                        <span style="width:<?= (int) $progress['percent'] ?>%"></span>
                    </div>
                    <p class="soluk kucuk"><?= e($progress['next']) ?> olmak için <?= number_format($left, 0, ',', '.') ?> XP kaldı.</p>
                <?php else: ?>
                    <p class="soluk kucuk"><?= $own ? 'En üst mertebedesin' : 'En üst mertebede' ?>: <?= e($progress['rank']) ?>.</p>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php
}

// Dil başına ders ilerlemesi
function ahi_profil_kurslar(array $courses, $own = true)
{
    if (!$courses) {
        ?>
        <div class="yigin">
            <?php if ($own): ?>
                <p class="soluk">Başladığın ders yok. Bir ders seçip ilk konu testini geçtiğinde ilerlemen burada görünür.</p>
                <div><a class="dugme dugme--ana" href="index.php">Derslere git</a></div>
            <?php else: ?>
                <p class="soluk">Bu öğrenci henüz konu testi çözmedi.</p>
            <?php endif; ?>
        </div>
        <?php
        return;
    }
    ?>
    <ul class="liste">
        <?php foreach ($courses as $course): ?>
            <?php
            $done = (int) $course['completed_count'];
            $total = (int) $course['total_chapters'];
            $percent = $total > 0 ? (int) floor($done / $total * 100) : 0;
            ?>
            <li class="liste__satir">
                <span class="profil-dil" aria-hidden="true"><i class="<?= e(safe_icon_class($course['lang_icon'])) ?>"></i></span>
                <div class="liste__govde">
                    <strong><?= e($course['lang_name']) ?></strong>
                    <div class="ilerleme profil-ilerleme"><span style="width:<?= $percent ?>%"></span></div>
                    <span class="sayi"><?= $done ?> / <?= $total ?> konu · %<?= $percent ?></span>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}

// Kazanılan rozetler (en yeniler önce); $limit verilirse o kadarı
function ahi_profil_rozetler(array $badges, $limit = null, $own = true)
{
    if (!$badges) {
        ?>
        <div class="yigin">
            <?php if ($own): ?>
                <p class="soluk">Henüz rozetin yok. İlk konu testini tamamladığında ilk rozetini kazanırsın.</p>
                <div><a class="dugme" href="badges.php">Rozetlere bak</a></div>
            <?php else: ?>
                <p class="soluk">Bu öğrenci henüz rozet kazanmadı.</p>
            <?php endif; ?>
        </div>
        <?php
        return;
    }
    $shown = $limit ? array_slice($badges, 0, $limit) : $badges;
    ?>
    <ul class="rozet-izgara liste">
        <?php foreach ($shown as $badge): ?>
            <li class="rozet">
                <span class="yildiz" aria-hidden="true"><i class="<?= e(getBadgeIconClass($badge['icon'])) ?>"></i></span>
                <strong><?= e($badge['name']) ?></strong>
                <span><?= e(ahi_tarih($badge['earned_at'])) ?></span>
            </li>
        <?php endforeach; ?>
    </ul>
    <?php
}
