<?php
require 'db.php';
require 'functions.php';
require __DIR__ . '/view_helpers.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit;
}
$user_id = (int) $_SESSION['user_id'];
$error_msg = "";
$form = null; // hata durumunda formda gösterilecek değerler

// --- GÜNLÜK HEDEF ---
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_goal'])) {
    csrf_verify();
    $raw_goal = $_POST['daily_goal'] ?? '';
    $goal = (is_string($raw_goal) && ctype_digit($raw_goal)) ? (int) $raw_goal : -1;
    if (!in_array($goal, DAILY_GOAL_OPTIONS, true)) {
        flash_set('error', 'Günlük hedef için listedeki seçeneklerden birini seç.');
    } else {
        $pdo->prepare("UPDATE users SET daily_goal = ? WHERE id = ?")->execute([$goal, $user_id]);
        flash_set('success', $goal > 0 ? 'Günlük hedefin ' . $goal . ' soru olarak kaydedildi.' : 'Günlük hedef kapatıldı.');
    }
    header("Location: profile.php#gunluk-hedef");
    exit;
}

if (postTooLarge()) {
    flash_set('error', 'Seçtiğin dosya sunucunun kabul ettiği boyuttan büyük. Daha küçük bir fotoğraf seç.');
    header('Location: profile.php');
    exit;
}

// --- PROFİL GÜNCELLEME ---
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    csrf_verify();

    $username = trim((string) ($_POST['username'] ?? ''));
    $bio = trim((string) ($_POST['bio'] ?? ''));
    $title = trim((string) ($_POST['title'] ?? ''));
    $new_password = (string) ($_POST['new_password'] ?? '');
    $form = ['username' => $username, 'bio' => $bio, 'title' => $title];

    $stmt = $pdo->prepare("SELECT password, avatar FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $current = $stmt->fetch();

    $sets = ['username = ?', 'bio = ?', 'title = ?'];
    $params = [$username, $bio, $title];

    if ($msg = validateUsername($username)) {
        $error_msg = $msg;
    } elseif (mb_strlen($title) > 100) {
        $error_msg = "Unvan en fazla 100 karakter olabilir.";
    } elseif (mb_strlen($bio) > 1000) {
        $error_msg = "Hakkında yazısı en fazla 1000 karakter olabilir.";
    } else {
        $check = $pdo->prepare("SELECT id FROM users WHERE username = ? AND id != ?");
        $check->execute([$username, $user_id]);
        if ($check->fetch()) {
            $error_msg = "Bu kullanıcı adı zaten kullanımda.";
        }
    }

    // Şifre değişikliği: mevcut şifre doğrulanmadan yapılamaz
    if ($error_msg === '' && $new_password !== '') {
        if (!password_verify((string) ($_POST['old_password'] ?? ''), $current['password'])) {
            $error_msg = "Mevcut şifren yanlış. Şifreyi değiştirmek için önce onu doğru yaz.";
        } elseif ($msg = validatePassword($new_password)) {
            $error_msg = $msg;
        } elseif ($new_password !== (string) ($_POST['confirm_password'] ?? '')) {
            $error_msg = "Yeni şifre ile tekrarı aynı değil.";
        } else {
            $sets[] = 'password = ?';
            $params[] = password_hash($new_password, PASSWORD_DEFAULT);
            $sets[] = 'session_version = session_version + 1';
            $password_changed = true;
        }
    }

    // Avatar yalnızca diğer tüm denetimler geçtikten sonra yüklenir
    $new_avatar = null;
    $has_file = isset($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($error_msg === '' && $has_file) {
        $up = safe_upload($_FILES['avatar'], 'uploads', ['jpg', 'jpeg', 'png', 'gif', 'webp'], 2 * 1024 * 1024, 'avatar');
        if ($up['ok']) {
            $new_avatar = $up['path'];
            $sets[] = 'avatar = ?';
            $params[] = $new_avatar;
        } else {
            $error_msg = "Profil fotoğrafı: " . $up['error'];
        }
    }

    if ($error_msg === '') {
        $params[] = $user_id;
        try {
            $pdo->prepare("UPDATE users SET " . implode(', ', $sets) . " WHERE id = ?")->execute($params);
            if (!empty($password_changed)) {
                $sv = $pdo->prepare("SELECT session_version FROM users WHERE id = ?");
                $sv->execute([$user_id]);
                $_SESSION['sv'] = (int) $sv->fetchColumn();
            }
            // Eski avatar ancak kayıt güncellendikten sonra silinir
            if ($new_avatar !== null && !empty($current['avatar']) && $current['avatar'] !== $new_avatar) {
                delete_upload($current['avatar']);
            }
            flash_set('success', 'Profil güncellendi.');
            header("Location: profile.php");
            exit;
        } catch (PDOException $e) {
            error_log('Profil güncelleme hatası: ' . $e->getMessage());
            delete_upload($new_avatar);
            $error_msg = ($e->getCode() === '23000')
                ? "Bu kullanıcı adı zaten kullanımda."
                : "Profil güncellenemedi. Biraz sonra tekrar dene.";
        }
    }
}

// Kullanıcı Verilerini Çek
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$u = $stmt->fetch();
if (!$u) {
    session_destroy();
    header("Location: login.php");
    exit;
}

// XP her yerde users.score'dur; rütbe de ona göre belirlenir.
$user_xp = (int) ($u['score'] ?? 0);
$rankInfo = getRank($user_xp);
$passed_lessons = getPassedChapterCount($pdo, $user_id);

// Aktif Kurslar (sınavına girilmiş diller; tamamlanan = geçilen bölüm)
$courses_sql = "
    SELECT 
        l.id, l.name as lang_name, l.slug as lang_slug, l.color_primary, l.icon_class as lang_icon,
        SUM(up.score >= ?) as completed_count,
        (SELECT COUNT(*) FROM chapters WHERE language_id = l.id) as total_chapters
    FROM user_progress up
    JOIN chapters c ON up.chapter_id = c.id
    JOIN languages l ON c.language_id = l.id
    WHERE up.user_id = ?
    GROUP BY l.id
    ORDER BY completed_count DESC
";
$stmt_courses = $pdo->prepare($courses_sql);
$stmt_courses->execute([PASS_SCORE, $user_id]);
$active_courses = $stmt_courses->fetchAll();

// Rozetler
$target_badges = getUserBadges($pdo, $user_id);

// === NOT TABLOSU VERİLERİ ===
$all_langs = $pdo->query("SELECT * FROM languages ORDER BY list_order ASC")->fetchAll();
$grade_data = []; // lang_id => [chapters => [...], attempts => [key => [...]]]
foreach ($all_langs as $lang) {
    $ch_stmt = $pdo->prepare("SELECT * FROM chapters WHERE language_id = ? ORDER BY list_order ASC");
    $ch_stmt->execute([$lang['id']]);
    $chs = $ch_stmt->fetchAll();
    if (empty($chs))
        continue;

    $ch_ids = array_column($chs, 'id');
    $placeholders = implode(',', array_fill(0, count($ch_ids), '?'));

    // quiz_attempts
    $att_stmt = $pdo->prepare("SELECT * FROM quiz_attempts WHERE user_id = ? AND chapter_id IN ($placeholders) ORDER BY created_at ASC");
    $att_stmt->execute(array_merge([$user_id], $ch_ids));
    $atts = $att_stmt->fetchAll();
    $att_map = [];
    foreach ($atts as $a) {
        $att_map[$a['chapter_id']][] = $a;
    }

    // Fallback: user_progress
    $prog_stmt = $pdo->prepare("SELECT * FROM user_progress WHERE user_id = ? AND chapter_id IN ($placeholders)");
    $prog_stmt->execute(array_merge([$user_id], $ch_ids));
    $progs = $prog_stmt->fetchAll();
    $prog_map = [];
    foreach ($progs as $p) {
        $prog_map[$p['chapter_id']] = $p;
    }

    // Bu dilde veri var mı kontrol
    $has_data = false;
    foreach ($chs as $ch) {
        if (isset($att_map[$ch['id']]) || isset($prog_map[$ch['id']])) {
            $has_data = true;
            break;
        }
    }
    if (!$has_data)
        continue;

    $grade_data[$lang['id']] = [
        'lang' => $lang,
        'chapters' => $chs,
        'attempts' => $att_map,
        'progress' => $prog_map
    ];
}

$streak = getCurrentStreak($pdo, $user_id);

$page_title = 'Profilim';
$active_nav = 'profile';
$extra_css = ['css/pages/profil.css'];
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

        <header class="profil-bas">
            <img class="avatar avatar--buyuk" src="<?= getAvatar($u['avatar'], $u['username']) ?>" alt="Profil fotoğrafın">
            <div class="profil-bas__govde">
                <h1><?= e($u['username']) ?></h1>
                <div class="sira">
                    <?= ahi_mertebe($user_xp) ?>
                    <?php if (!empty($u['title'])): ?><span class="kucuk"><?= e($u['title']) ?></span><?php endif; ?>
                    <span class="soluk kucuk"><?= e(ahi_tarih($u['created_at'])) ?> tarihinden beri üye</span>
                </div>
                <?php if (!empty($u['bio'])): ?>
                    <p class="duz-metin"><?= e($u['bio']) ?></p>
                <?php else: ?>
                    <p class="soluk">Henüz kendini tanıtmadın. Profili düzenleyip birkaç cümle yazabilirsin.</p>
                <?php endif; ?>
            </div>
            <div class="sayfa-bas__eylem">
                <button class="dugme dugme--ana" type="button" data-pencere-ac="profil-duzenle"><i class="fa-solid fa-pen" aria-hidden="true"></i>Profili düzenle</button>
            </div>
        </header>

        <?= ahi_flash() ?>

        <?php ahi_profil_olculer($user_xp, $passed_lessons, $streak, count($target_badges)); ?>

        <div class="izgara izgara--2 bolum">
            <section class="pano" aria-labelledby="kurs-baslik">
                <div class="pano__bas"><h2 id="kurs-baslik">Derslerdeki ilerlemen</h2></div>
                <?php ahi_profil_kurslar($active_courses); ?>
            </section>
            <section class="pano" aria-labelledby="rozet-baslik">
                <div class="pano__bas">
                    <h2 id="rozet-baslik">Son rozetler</h2>
                    <a class="dugme dugme--duz" href="badges.php">Tüm rozetler</a>
                </div>
                <?php ahi_profil_rozetler($target_badges, 6); ?>
            </section>
        </div>

        <section class="bolum" aria-labelledby="sinav-baslik">
            <h2 id="sinav-baslik">Konu testi geçmişi</h2>
            <?php if (empty($grade_data)): ?>
                <div class="bos">
                    <h3>Henüz konu testi çözmedin</h3>
                    <p>Bir konuyu bitirip testini çözdüğünde puanların burada ders ders listelenir.</p>
                    <a class="dugme dugme--ana" href="index.php">Derslere git</a>
                </div>
            <?php else: ?>
                <?php foreach ($grade_data as $gd): ?>
                    <?php
                    // Satırlar: ilk ve son sınav puanı, deneme sayısı, geçme durumu
                    $rows = [];
                    $firsts = [];
                    foreach ($gd['chapters'] as $ch) {
                        $attempts = $gd['attempts'][$ch['id']] ?? [];
                        $progress = $gd['progress'][$ch['id']] ?? null;
                        if ($attempts) {
                            $scores = array_map('intval', array_column($attempts, 'score'));
                            $first = $scores[0];
                            $last = $scores[count($scores) - 1];
                            $count = count($scores);
                            $best = max($scores);
                            if ($progress) {
                                $best = max($best, (int) $progress['score']);
                            }
                        } elseif ($progress) {
                            $first = $last = $best = (int) $progress['score'];
                            $count = 1;
                        } else {
                            continue;
                        }
                        $firsts[] = $first;
                        $rows[] = ['title' => $ch['title'], 'first' => $first, 'last' => $last, 'count' => $count, 'passed' => $best >= PASS_SCORE];
                    }
                    $avg = $firsts ? round(array_sum($firsts) / count($firsts), 1) : 0;
                    ?>
                    <details class="acilir">
                        <summary><?= e($gd['lang']['name']) ?> <span class="sayi"><?= count($rows) ?> konu · ilk test ortalaması %<?= e(str_replace('.', ',', (string) $avg)) ?></span></summary>
                        <div class="tablo-sar">
                            <table class="tablo">
                                <thead>
                                    <tr>
                                        <th scope="col">Konu</th>
                                        <th scope="col" class="sag">İlk test</th>
                                        <th scope="col" class="sag">Son test</th>
                                        <th scope="col" class="sag">Deneme</th>
                                        <th scope="col">Durum</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($rows as $row): ?>
                                        <tr>
                                            <th scope="row"><?= e($row['title']) ?></th>
                                            <td class="sag sayi">%<?= $row['first'] ?></td>
                                            <td class="sag sayi"><?= $row['count'] > 1 ? '%' . $row['last'] : '—' ?></td>
                                            <td class="sag sayi"><?= $row['count'] ?></td>
                                            <td><span class="etiketcik<?= $row['passed'] ? ' etiketcik--firuze' : '' ?>"><?= $row['passed'] ? 'Geçti' : 'Geçmedi' ?></span></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>

        <section class="bolum" id="gunluk-hedef" aria-labelledby="hedef-baslik">
            <h2 id="hedef-baslik">Günlük hedef</h2>
            <form method="post" action="profile.php" class="pano hedef-form">
                <?= csrf_field() ?>
                <input type="hidden" name="update_goal" value="1">
                <div class="alan">
                    <label for="pfGoal">Bir günde çözmek istediğin soru sayısı</label>
                    <select class="secim" name="daily_goal" id="pfGoal" aria-describedby="pfGoalIpucu">
                        <?php foreach (DAILY_GOAL_OPTIONS as $opt): ?>
                            <option value="<?= $opt ?>"<?= (int) $u['daily_goal'] === $opt ? ' selected' : '' ?>><?= $opt === 0 ? 'Hedef yok' : $opt . ' soru' ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="alan__ipucu" id="pfGoalIpucu">Konu testlerinde ve denemelerde çözdüğün sorular sayılır. İlerlemen ana sayfada görünür.</span>
                </div>
                <button class="dugme dugme--ana" type="submit">Hedefi kaydet</button>
            </form>
        </section>

        <p class="soluk kucuk" style="margin-top: var(--b-6)"><a href="gizlilik.php">Gizlilik ve KVKK</a> · <a href="kosullar.php">Kullanım koşulları</a> · <a href="hesap_sil.php">Hesabımı sil</a></p>

    </div></main>
</div>

<dialog class="pencere" id="profil-duzenle" aria-labelledby="profil-duzenle-baslik">
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="update_profile" value="1">
        <div class="pencere__bas">
            <h2 id="profil-duzenle-baslik">Profili düzenle</h2>
            <button class="dugme dugme--simge dugme--duz" type="button" data-pencere-kapat aria-label="Kapat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="pencere__govde">
            <?php if ($error_msg !== ''): ?>
                <?= ahi_uyari('hata', $error_msg) ?>
            <?php endif; ?>
            <div class="alan">
                <label for="pfAvatar">Profil fotoğrafı</label>
                <input class="girdi" type="file" name="avatar" id="pfAvatar" accept=".jpg,.jpeg,.png,.gif,.webp" aria-describedby="pfAvatarIpucu">
                <span class="alan__ipucu" id="pfAvatarIpucu">JPG, PNG, GIF ya da WEBP; en fazla 2 MB. Boş bırakırsan fotoğrafın değişmez.</span>
            </div>
            <div class="alan">
                <label for="pfUser">Kullanıcı adı</label>
                <input class="girdi" type="text" name="username" id="pfUser" value="<?= e($form['username'] ?? $u['username']) ?>" minlength="3" maxlength="30" autocomplete="username" required>
            </div>
            <div class="alan">
                <label for="pfTitle">Unvan</label>
                <input class="girdi" type="text" name="title" id="pfTitle" maxlength="100" value="<?= e($form['title'] ?? $u['title']) ?>" placeholder="Örn. KPSS 2027 adayı">
            </div>
            <div class="alan">
                <label for="pfBio">Hakkında</label>
                <textarea class="metin" name="bio" id="pfBio" maxlength="1000" rows="3"><?= e($form['bio'] ?? $u['bio']) ?></textarea>
            </div>

            <h3 class="profil-ara">Şifreyi değiştir</h3>
            <p class="alan__ipucu profil-ara__ipucu">İsteğe bağlı. Şifren aynı kalsın istiyorsan bu üç alanı boş bırak.</p>
            <div class="alan">
                <label for="pfOld">Mevcut şifre</label>
                <div class="sifre-alan">
                    <input class="girdi" type="password" name="old_password" id="pfOld" autocomplete="current-password">
                    <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                </div>
            </div>
            <div class="form-izgara">
                <div class="alan">
                    <label for="pfNew">Yeni şifre</label>
                    <div class="sifre-alan">
                        <input class="girdi" type="password" name="new_password" id="pfNew" minlength="8" autocomplete="new-password" aria-describedby="pfNewIpucu">
                        <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                    <span class="alan__ipucu" id="pfNewIpucu">En az 8 karakter.</span>
                </div>
                <div class="alan">
                    <label for="pfConfirm">Yeni şifre (tekrar)</label>
                    <div class="sifre-alan">
                        <input class="girdi" type="password" name="confirm_password" id="pfConfirm" autocomplete="new-password">
                        <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                    </div>
                </div>
            </div>
        </div>
        <div class="pencere__alt">
            <button class="dugme" type="button" data-pencere-kapat>Vazgeç</button>
            <button class="dugme dugme--ana" type="submit">Değişiklikleri kaydet</button>
        </div>
    </form>
</dialog>
<?php if ($error_msg !== ''): ?>
<script>
// Doğrulama hatası: düzenleme penceresi hatayla birlikte açık kalsın
document.addEventListener('DOMContentLoaded', function () {
    document.getElementById('profil-duzenle').showModal();
});
</script>
<?php endif; ?>
</body>
</html>
