<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';
session_start();

// Sadece Admin
$user = requireRole($pdo, ['admin']);
$me = (int) $user['id'];

$roles = ['student', 'teacher', 'admin'];

$find_user = function ($id) use ($pdo) {
    $stmt = $pdo->prepare("SELECT id, username, role, avatar FROM users WHERE id = ?");
    $stmt->execute([(int) $id]);
    return $stmt->fetch();
};
$admin_count = fn() => (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin'")->fetchColumn();

// --- ISLEMLER ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // 1. Yeni Kullanici Ekleme (yalnizca ogretmen / admin)
    if (isset($_POST['create_admin_user'])) {
        $u_name = panel_post_str('adm_username');
        $u_email = panel_post_str('adm_email');
        $u_pass = isset($_POST['adm_password']) && is_string($_POST['adm_password']) ? $_POST['adm_password'] : '';
        $u_role = panel_post_str('adm_role');
        $lang_id = (int) ($_POST['assigned_language_id'] ?? 0);

        if (!in_array($u_role, ['admin', 'teacher'], true)) {
            panel_redirect('users.php', 'error', 'Rol olarak öğretmen ya da yönetici seç.');
        }
        if ($u_name === '' || mb_strlen($u_name) > 50 || preg_match('/\s/u', $u_name)) {
            panel_redirect('users.php', 'error', 'Kullanıcı adını boşluk kullanmadan yaz (en fazla 50 karakter).');
        }
        if (!filter_var($u_email, FILTER_VALIDATE_EMAIL) || strlen($u_email) > 100) {
            panel_redirect('users.php', 'error', 'Geçerli bir e-posta adresi yaz.');
        }
        if (strlen($u_pass) < 8) {
            panel_redirect('users.php', 'error', 'Şifre en az 8 karakter olmalı.');
        }

        $check = $pdo->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $check->execute([$u_name, $u_email]);
        if ($check->fetch()) {
            panel_redirect('users.php', 'error', 'Bu kullanıcı adı ya da e-posta zaten kayıtlı. Başka bir tane dene.');
        }

        $pdo->prepare("INSERT INTO users (username, email, password, role, avatar, created_at) VALUES (?, ?, ?, ?, 'default.png', NOW())")
            ->execute([$u_name, $u_email, password_hash($u_pass, PASSWORD_DEFAULT), $u_role]);
        $new_user_id = (int) $pdo->lastInsertId();

        // Ogretmense ve gecerli bir ders secildiyse atamayi da yap
        if ($u_role === 'teacher' && $lang_id > 0) {
            $exists = $pdo->prepare("SELECT COUNT(*) FROM languages WHERE id = ?");
            $exists->execute([$lang_id]);
            if ($exists->fetchColumn()) {
                $pdo->prepare("INSERT INTO teacher_courses (teacher_id, language_id) VALUES (?, ?)")->execute([$new_user_id, $lang_id]);
            }
        }
        panel_redirect('users.php', 'success', 'Kullanıcı oluşturuldu.');
    }

    // 2. Rol Degistirme
    if (isset($_POST['set_role'])) {
        $target = $find_user($_POST['uid'] ?? 0);
        $new_role = (string) $_POST['set_role'];
        if (!$target || !in_array($new_role, $roles, true)) {
            panel_redirect('users.php', 'error', 'Kullanıcı ya da rol bulunamadı. Sayfayı yenileyip tekrar dene.');
        }
        if ((int) $target['id'] === $me) {
            panel_redirect('users.php', 'error', 'Kendi rolünü değiştiremezsin.');
        }
        if ($target['role'] === 'admin' && $new_role !== 'admin' && $admin_count() <= 1) {
            panel_redirect('users.php', 'error', 'Son yöneticinin yetkisi kaldırılamaz. Önce başka birini yönetici yap.');
        }
        $pdo->prepare("UPDATE users SET role = ? WHERE id = ?")->execute([$new_role, $target['id']]);
        // Ogretmenlikten cikan kullanicinin ders atamalari da kalkar
        if ($target['role'] === 'teacher' && $new_role !== 'teacher') {
            $pdo->prepare("DELETE FROM teacher_courses WHERE teacher_id = ?")->execute([$target['id']]);
        }
        panel_redirect('users.php', 'success', $target['username'] . ' kullanıcısının rolü güncellendi.');
    }

    // 3. Kullanici Silme
    if (isset($_POST['delete_user'])) {
        $target = $find_user($_POST['delete_user']);
        if (!$target) {
            panel_redirect('users.php', 'error', 'Kullanıcı bulunamadı; daha önce silinmiş olabilir.');
        }
        if ((int) $target['id'] === $me) {
            panel_redirect('users.php', 'error', 'Kendi hesabını silemezsin.');
        }
        if ($target['role'] === 'admin' && $admin_count() <= 1) {
            panel_redirect('users.php', 'error', 'Son yönetici hesabı silinemez. Önce başka birini yönetici yap.');
        }

        // Bagli satirlar FK ile silinir; diskteki dosyalar once kaldirilir
        $files = $pdo->prepare("
            SELECT attachment_path AS f FROM assignments WHERE teacher_id = :id AND attachment_path IS NOT NULL
            UNION ALL
            SELECT s.file_path FROM assignment_submissions s JOIN assignments a ON s.assignment_id = a.id
                WHERE (s.student_id = :id2 OR a.teacher_id = :id3) AND s.file_path IS NOT NULL");
        $files->execute(['id' => $target['id'], 'id2' => $target['id'], 'id3' => $target['id']]);
        foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $f) {
            delete_upload($f);
        }
        if (!empty($target['avatar']) && basename($target['avatar']) !== 'default.png') {
            delete_upload($target['avatar']);
        }

        $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$target['id']]);
        panel_redirect('users.php', 'success', $target['username'] . ' silindi.');
    }

    // 4. Sifre Sifirlama
    if (isset($_POST['reset_user_password'])) {
        $target = $find_user($_POST['target_user_id'] ?? 0);
        $new_pass = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
        if (!$target) {
            panel_redirect('users.php', 'error', 'Kullanıcı bulunamadı; daha önce silinmiş olabilir.');
        }
        if (strlen($new_pass) < 8) {
            panel_redirect('users.php', 'error', 'Şifre en az 8 karakter olmalı.');
        }
        $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([password_hash($new_pass, PASSWORD_DEFAULT), $target['id']]);
        panel_redirect('users.php', 'success', $target['username'] . ' için şifre güncellendi.');
    }

    // 5. Ders Atama (ogretmene)
    if (isset($_POST['assign_course'])) {
        $target = $find_user($_POST['teacher_id'] ?? 0);
        $lang_id = (int) ($_POST['language_id'] ?? 0);
        $exists = $pdo->prepare("SELECT COUNT(*) FROM languages WHERE id = ?");
        $exists->execute([$lang_id]);
        if (!$target || $target['role'] !== 'teacher' || !$exists->fetchColumn()) {
            panel_redirect('users.php', 'error', 'Ders yalnızca bir öğretmene atanabilir. Listeden bir ders seç.');
        }
        $dup = $pdo->prepare("SELECT COUNT(*) FROM teacher_courses WHERE teacher_id = ? AND language_id = ?");
        $dup->execute([$target['id'], $lang_id]);
        if ($dup->fetchColumn()) {
            panel_redirect('users.php', 'error', 'Bu ders bu öğretmene zaten atanmış.');
        }
        $pdo->prepare("INSERT INTO teacher_courses (teacher_id, language_id) VALUES (?, ?)")->execute([$target['id'], $lang_id]);
        panel_redirect('users.php', 'success', 'Ders atandı.');
    }

    // 6. Ders Atama Kaldir
    if (isset($_POST['remove_course'])) {
        $del = $pdo->prepare("DELETE FROM teacher_courses WHERE id = ?");
        $del->execute([(int) $_POST['remove_course']]);
        panel_redirect('users.php', $del->rowCount() ? 'success' : 'error', $del->rowCount() ? 'Ders ataması kaldırıldı.' : 'Atama bulunamadı; daha önce kaldırılmış olabilir.');
    }

    panel_redirect('users.php');
}

// --- VERI CEKME ---
$languages = $pdo->query("SELECT * FROM languages ORDER BY list_order ASC")->fetchAll();

// Filtre
$filter_role = isset($_GET['role']) && in_array($_GET['role'], $roles, true) ? $_GET['role'] : '';
$search_q = isset($_GET['q']) && is_string($_GET['q']) ? trim($_GET['q']) : '';

$sql = "SELECT id, username, email, avatar, role, score, created_at, last_login FROM users WHERE 1=1";
$params = [];
if ($filter_role) {
    $sql .= " AND role = ?";
    $params[] = $filter_role;
}
if ($search_q !== '') {
    $like = '%' . addcslashes($search_q, '%_\\') . '%';
    $sql .= " AND (username LIKE ? OR email LIKE ?)";
    $params[] = $like;
    $params[] = $like;
}
$sql .= " ORDER BY created_at DESC, id DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$all_users = $stmt->fetchAll();

// Ogretmen ders atamalari
$teacher_courses = [];
foreach ($pdo->query("SELECT tc.*, l.name as lang_name FROM teacher_courses tc JOIN languages l ON tc.language_id = l.id")->fetchAll() as $tc) {
    $teacher_courses[$tc['teacher_id']][] = $tc;
}

// Istatistikler
$counts = $pdo->query("SELECT role, COUNT(*) FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
$total_students = (int) ($counts['student'] ?? 0);
$total_teachers = (int) ($counts['teacher'] ?? 0);
$total_admins = (int) ($counts['admin'] ?? 0);
$total_users = array_sum($counts);

$page_title = 'Kullanıcılar';
$active_nav = 'users';
$extra_css = ['css/pages/yonetim.css'];
$close_btn = '<button type="button" class="dugme dugme--simge dugme--duz" data-pencere-kapat aria-label="Kapat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';

// Süzgeç bağlantısı: rol değişince arama korunur
$filter_url = function ($role) use ($search_q) {
    $q = array_filter(['role' => $role, 'q' => $search_q], fn($v) => $v !== '');
    return 'users.php' . ($q ? '?' . http_build_query($q) : '');
};
$tabs = [['', 'Tümü', $total_users], ['student', 'Öğrenciler', $total_students], ['teacher', 'Öğretmenler', $total_teachers], ['admin', 'Yöneticiler', $total_admins]];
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
                <h1>Kullanıcılar</h1>
                <p>Öğrenciler kendileri kayıt olur. Öğretmen ve yönetici hesaplarını buradan açarsın.</p>
            </div>
            <div class="sayfa-bas__eylem">
                <button class="dugme dugme--ana" type="button" data-pencere-ac="pencere-yeni"><i class="fa-solid fa-user-plus" aria-hidden="true"></i>Yeni kullanıcı</button>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <div class="kisi-arac">
            <nav class="haplar" aria-label="Role göre süz">
                <?php foreach ($tabs as [$t_role, $t_label, $t_count]): ?>
                <a class="hap" href="<?= e($filter_url($t_role)) ?>"<?= $filter_role === $t_role ? ' aria-current="true"' : '' ?>><?= $t_label ?> <span class="sayi"><?= (int) $t_count ?></span></a>
                <?php endforeach; ?>
            </nav>
            <form method="get" class="kisi-ara" role="search">
                <?php if ($filter_role): ?><input type="hidden" name="role" value="<?= e($filter_role) ?>"><?php endif; ?>
                <label class="gorunmez" for="kisiAra">Kullanıcı adı ya da e-posta ara</label>
                <input class="girdi" type="search" id="kisiAra" name="q" value="<?= e($search_q) ?>" placeholder="Kullanıcı adı ya da e-posta">
                <button class="dugme" type="submit">Ara</button>
            </form>
        </div>

        <?php if (!$all_users): ?>
        <div class="bos">
            <h3>Eşleşen kullanıcı yok</h3>
            <p><?= $search_q !== '' ? '“' . e($search_q) . '” aramasına uyan kullanıcı bulunamadı. Aramayı kısalt ya da süzgeci kaldır.' : 'Bu rolde henüz kullanıcı yok.' ?></p>
            <a class="dugme" href="users.php">Tüm kullanıcıları göster</a>
        </div>
        <?php else: ?>
        <div class="tablo-sar"><table class="tablo kisi-tablo">
            <thead><tr><th>Kullanıcı</th><th>Rol</th><th>Atanan dersler</th><th class="sag kisi-ek">XP</th><th class="kisi-ek">Kayıt</th><th class="kisi-ek">Son giriş</th><th><span class="gorunmez">İşlemler</span></th></tr></thead>
            <tbody>
                <?php foreach ($all_users as $u): ?>
                <?php
                $uid = (int) $u['id'];
                $is_self = $uid === $me;
                [$role_text, $role_class] = panel_role_label($u['role']);
                $person = 'data-kisi-id="' . $uid . '" data-kisi-adi="' . e($u['username']) . '"';
                ?>
                <tr>
                    <td>
                        <div class="kisi">
                            <img class="avatar" src="<?= getAvatar($u['avatar'], $u['username']) ?>" alt="">
                            <div>
                                <?php if ($u['role'] === 'student'): ?>
                                <a class="kisi__ad" href="ogrenci_detay.php?user_id=<?= $uid ?>"><?= e($u['username']) ?></a>
                                <?php else: ?>
                                <span class="kisi__ad"><?= e($u['username']) ?></span>
                                <?php endif; ?>
                                <small><?= e($u['email']) ?></small>
                            </div>
                        </div>
                    </td>
                    <td><span class="<?= $role_class ?>"><?= $role_text ?></span><?php if ($is_self): ?> <span class="etiketcik etiketcik--firuze">Sen</span><?php endif; ?></td>
                    <td>
                        <?php if ($u['role'] === 'teacher'): ?>
                        <div class="ders-dizi">
                            <?php foreach ($teacher_courses[$uid] ?? [] as $tc): ?>
                            <form method="post" class="satir-form" data-onay="<?= e($u['username']) ?> artık <?= e($tc['lang_name']) ?> dersini yönetemeyecek. Atama kaldırılsın mı?">
                                <?= csrf_field() ?>
                                <span class="etiketcik etiketcik--kobalt ders-etiket"><?= e($tc['lang_name']) ?>
                                    <button type="submit" name="remove_course" value="<?= (int) $tc['id'] ?>" aria-label="<?= e($tc['lang_name']) ?> atamasını kaldır"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                                </span>
                            </form>
                            <?php endforeach; ?>
                            <?php if (empty($teacher_courses[$uid])): ?><span class="etiketcik etiketcik--kiremit">Ders atanmamış</span><?php endif; ?>
                        </div>
                        <?php else: ?>
                        <span class="soluk" aria-hidden="true">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="sag sayi kisi-ek"><?= $u['role'] === 'student' ? number_format((int) $u['score'], 0, ',', '.') : '<span class="soluk" aria-hidden="true">—</span>' ?></td>
                    <td class="tek-satir kisi-ek"><?= e(panel_date($u['created_at'])) ?></td>
                    <td class="tek-satir kisi-ek"><?= $u['last_login'] ? e(panel_time_ago($u['last_login'])) : 'Hiç girmedi' ?></td>
                    <td>
                        <div class="tablo__eylem">
                            <?php if (!$is_self): ?>
                            <button type="button" class="dugme dugme--kucuk" data-pencere-ac="pencere-rol" <?= $person ?> data-kisi-rol="<?= e($u['role']) ?>">Rol</button>
                            <?php endif; ?>
                            <button type="button" class="dugme dugme--kucuk" data-pencere-ac="pencere-sifre" <?= $person ?>>Şifre</button>
                            <?php if ($u['role'] === 'teacher'): ?>
                            <button type="button" class="dugme dugme--kucuk" data-pencere-ac="pencere-ata" <?= $person ?>>Ders ata</button>
                            <?php endif; ?>
                            <?php if (!$is_self): ?>
                            <form method="post" class="satir-form" data-onay="<?= e($u['username']) ?> hesabı; notları, teslimleri ve dosyalarıyla birlikte silinecek. Bu işlem geri alınamaz. Silinsin mi?">
                                <?= csrf_field() ?>
                                <button type="submit" class="dugme dugme--kucuk dugme--sil" name="delete_user" value="<?= $uid ?>">Sil</button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table></div>
        <p class="soluk kucuk bolum--yakin"><?= count($all_users) ?> kullanıcı listeleniyor.</p>
        <?php endif; ?>
    </div></main>
</div>

<dialog class="pencere" id="pencere-yeni">
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <div class="pencere__bas"><h2>Yeni kullanıcı</h2><?= $close_btn ?></div>
        <div class="pencere__govde">
            <div class="alan">
                <label for="yeniRol">Rol</label>
                <select class="secim" id="yeniRol" name="adm_role" required>
                    <option value="teacher">Öğretmen</option>
                    <option value="admin">Yönetici</option>
                </select>
            </div>
            <div class="alan">
                <label for="yeniAd">Kullanıcı adı</label>
                <input class="girdi" type="text" id="yeniAd" name="adm_username" maxlength="50" autocomplete="off" pattern="\S+" required aria-describedby="yeniAdIpucu">
                <span class="alan__ipucu" id="yeniAdIpucu">Boşluk içeremez.</span>
            </div>
            <div class="alan">
                <label for="yeniEposta">E-posta</label>
                <input class="girdi" type="email" id="yeniEposta" name="adm_email" maxlength="100" autocomplete="off" required>
            </div>
            <div class="alan">
                <label for="yeniSifre">Şifre</label>
                <div class="sifre-alan">
                    <input class="girdi" type="password" id="yeniSifre" name="adm_password" minlength="8" autocomplete="new-password" required aria-describedby="yeniSifreIpucu">
                    <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                </div>
                <span class="alan__ipucu" id="yeniSifreIpucu">En az 8 karakter.</span>
            </div>
            <div class="alan" id="yeniDersAlan">
                <label for="yeniDil">Yöneteceği ders</label>
                <select class="secim" id="yeniDil" name="assigned_language_id" aria-describedby="yeniDilIpucu">
                    <option value="">Şimdi atama</option>
                    <?php foreach ($languages as $l): ?>
                    <option value="<?= (int) $l['id'] ?>"><?= e($l['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="alan__ipucu" id="yeniDilIpucu">Öğretmen yalnızca atandığı dersin konularını ve sorularını düzenler. Sonradan başka ders de atayabilirsin.</span>
            </div>
        </div>
        <div class="pencere__alt">
            <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
            <button type="submit" class="dugme dugme--ana" name="create_admin_user" value="1">Kullanıcıyı oluştur</button>
        </div>
    </form>
</dialog>

<dialog class="pencere" id="pencere-rol">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="uid" data-kisi-id-girdi>
        <div class="pencere__bas"><h2>Rolü değiştir: <span data-kisi-ad></span></h2><?= $close_btn ?></div>
        <div class="pencere__govde">
            <div class="alan">
                <label for="rolSecim">Yeni rol</label>
                <select class="secim" id="rolSecim" name="set_role" data-kisi-rol aria-describedby="rolIpucu">
                    <option value="student">Öğrenci</option>
                    <option value="teacher">Öğretmen</option>
                    <option value="admin">Yönetici</option>
                </select>
                <span class="alan__ipucu" id="rolIpucu">Öğretmenlikten çıkarılan kullanıcının ders atamaları da kaldırılır. Yönetici her şeyi değiştirebilir.</span>
            </div>
        </div>
        <div class="pencere__alt">
            <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
            <button type="submit" class="dugme dugme--ana">Rolü değiştir</button>
        </div>
    </form>
</dialog>

<dialog class="pencere" id="pencere-sifre">
    <form method="post" autocomplete="off">
        <?= csrf_field() ?>
        <input type="hidden" name="target_user_id" data-kisi-id-girdi>
        <div class="pencere__bas"><h2>Şifreyi sıfırla: <span data-kisi-ad></span></h2><?= $close_btn ?></div>
        <div class="pencere__govde">
            <div class="alan">
                <label for="sifreYeni">Yeni şifre</label>
                <div class="sifre-alan">
                    <input class="girdi" type="password" id="sifreYeni" name="new_password" minlength="8" autocomplete="new-password" required aria-describedby="sifreIpucu">
                    <button type="button" data-sifre-goster aria-label="Şifreyi göster"><i class="fa-solid fa-eye" aria-hidden="true"></i></button>
                </div>
                <span class="alan__ipucu" id="sifreIpucu">En az 8 karakter. Yeni şifreyi kullanıcıya sen iletirsin.</span>
            </div>
        </div>
        <div class="pencere__alt">
            <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
            <button type="submit" class="dugme dugme--ana" name="reset_user_password" value="1">Şifreyi sıfırla</button>
        </div>
    </form>
</dialog>

<dialog class="pencere" id="pencere-ata">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="teacher_id" data-kisi-id-girdi>
        <div class="pencere__bas"><h2>Ders ata: <span data-kisi-ad></span></h2><?= $close_btn ?></div>
        <div class="pencere__govde">
            <?php if ($languages): ?>
            <div class="alan">
                <label for="ataDil">Ders</label>
                <select class="secim" id="ataDil" name="language_id" required>
                    <?php foreach ($languages as $l): ?>
                    <option value="<?= (int) $l['id'] ?>"><?= e($l['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="alan__ipucu">Öğretmen bu dersin konularını, sorularını ve notlarını yönetir.</span>
            </div>
            <?php else: ?>
            <p>Atanacak ders yok. Önce Genel bakış sayfasından bir ders ekle.</p>
            <?php endif; ?>
        </div>
        <div class="pencere__alt">
            <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
            <?php if ($languages): ?><button type="submit" class="dugme dugme--ana" name="assign_course" value="1">Dersi ata</button><?php endif; ?>
        </div>
    </form>
</dialog>

<?= panel_script('admin/yonetim.js') ?>
</body>
</html>
