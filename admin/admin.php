<?php
require '../db.php';
require '../functions.php';
require '../panel/_helpers.php';

// Sadece Admin
$user = requireRole($pdo, ['admin']);

// --- İŞLEMLER ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    // Global Duyuru Gönder
    if (isset($_POST['send_global_notification'])) {
        $msg = panel_post_str('global_message');
        $title = panel_post_str('global_title', 255);
        if ($title === '') {
            $title = 'Sistem duyurusu';
        }
        if ($msg === '') {
            panel_redirect('admin.php', 'error', 'Duyuru metnini yaz.');
        }
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, sender_id, type, title, message, created_at)
                SELECT id, ?, 'system', ?, ?, NOW() FROM users");
        $stmt->execute([$user['id'], $title, $msg]);
        panel_redirect('admin.php', 'success', 'Duyuru ' . $stmt->rowCount() . ' kullanıcıya gönderildi.');
    }

    // Ders silme: konular ve sorular FK ile silinir, soru görselleri önce diskten kaldırılır
    if (isset($_POST['delete_lang'])) {
        $lid = (int) $_POST['delete_lang'];
        // Dersin ödevleri dersiz kalınca herkese açılmasın: silmeden önce kapatılır
        $pdo->prepare("UPDATE assignments SET status = 'closed' WHERE language_id = ? AND status <> 'closed'")->execute([$lid]);
        panel_delete_question_images($pdo, 'language_id', $lid);
        $del = $pdo->prepare("DELETE FROM languages WHERE id = ?");
        $del->execute([$lid]);
        if ($del->rowCount()) {
            panel_redirect('admin.php', 'success', 'Ders, derse ait konular ve sorularla birlikte silindi.');
        }
        panel_redirect('admin.php', 'error', 'Ders bulunamadı; daha önce silinmiş olabilir.');
    }

    if (isset($_POST['update_order'])) {
        $ids = isset($_POST['lang_ids']) && is_array($_POST['lang_ids']) ? $_POST['lang_ids'] : [];
        $stmt = $pdo->prepare("UPDATE languages SET list_order = ? WHERE id = ?");
        $order = 1;
        foreach ($ids as $id) {
            $stmt->execute([$order++, (int) $id]);
        }
        panel_redirect('admin.php', 'success', 'Ders sıralaması kaydedildi.');
    }

    if (isset($_POST['add_language'])) {
        $lang_name = panel_post_str('lang_name');
        $lang_icon = panel_post_str('lang_icon');
        $lang_desc = panel_post_str('lang_desc');
        $long_desc = isset($_POST['lang_long_desc']) && is_string($_POST['lang_long_desc']) ? $_POST['lang_long_desc'] : '';

        if ($lang_name === '' || mb_strlen($lang_name) > 50) {
            panel_redirect('admin.php', 'error', 'Ders adını yaz (en fazla 50 karakter).');
        }
        if (panel_icon_class($lang_icon, '') === '' || !preg_match('/\bfa-[a-z0-9-]+/', $lang_icon)) {
            panel_redirect('admin.php', 'error', 'Simge için bir Font Awesome sınıfı yaz. Örnek: fa-solid fa-landmark');
        }
        if ($lang_desc === '') {
            panel_redirect('admin.php', 'error', 'Kısa açıklamayı yaz.');
        }
        // Renk sütunları zorunlu ama arayüzde seçilmiyor: tasarım sistemindeki kobalt yazılır
        $color1 = $color2 = '#0071E3';

        $list_order = (int) $pdo->query("SELECT MAX(list_order) FROM languages")->fetchColumn() + 1;
        $stmt = $pdo->prepare("INSERT INTO languages (name, slug, color_primary, color_secondary, icon, icon_class, description, long_description, list_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$lang_name, panel_unique_language_slug($pdo, $lang_name), $color1, $color2, $lang_icon, $lang_icon, $lang_desc, $long_desc, $list_order]);
        panel_redirect('admin.php', 'success', 'Ders eklendi. Şimdi konularını ekleyebilirsin.');
    }

    panel_redirect('admin.php');
}

// --- SAYILAR ---
$role_counts = $pdo->query("SELECT role, COUNT(*) FROM users GROUP BY role")->fetchAll(PDO::FETCH_KEY_PAIR);
$total_chapters = (int) $pdo->query("SELECT COUNT(*) FROM chapters")->fetchColumn();
$total_questions = (int) $pdo->query("SELECT COUNT(*) FROM questions")->fetchColumn();
// Sorusu olmayan konunun testi açılmaz; bu sayı sıfır olmalı
$chapters_without_questions = (int) $pdo->query("SELECT COUNT(*) FROM chapters c WHERE NOT EXISTS (SELECT 1 FROM questions q WHERE q.chapter_id = c.id)")->fetchColumn();

// Bekleyen işler: 0 ise sayılar arasında gösterilmez
$open_reports = questionReportCount($pdo, $user, 'acik');
$unread_messages = contactUnreadCount($pdo);

// --- GRAFİKLER ---
// Son 7 günde kayıt olan öğrenciler
$since = date('Y-m-d', strtotime('-6 days'));
$stmt = $pdo->prepare("SELECT DATE(created_at) AS d, COUNT(*) AS n FROM users WHERE role = 'student' AND created_at >= ? GROUP BY DATE(created_at)");
$stmt->execute([$since]);
$per_day = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
$reg_labels = [];
$reg_data = [];
for ($i = 6; $i >= 0; $i--) {
    $ts = strtotime("-$i days");
    $reg_labels[] = mb_substr(panel_date(date('Y-m-d', $ts)), 0, -5); // yıl gösterilmez
    $reg_data[] = (int) ($per_day[date('Y-m-d', $ts)] ?? 0);
}
$reg_chart = ['tur' => 'cubuk', 'renk' => 'kobalt', 'ad' => 'Yeni öğrenci', 'etiketler' => $reg_labels, 'veri' => $reg_data];

// Derslere göre tamamlanan konu sayısı
$lang_stats = $pdo->query("
    SELECT l.name, COUNT(up.id) AS completed_count
    FROM user_progress up
    JOIN chapters c ON up.chapter_id = c.id
    JOIN languages l ON c.language_id = l.id
    GROUP BY l.id, l.name
    ORDER BY completed_count DESC
")->fetchAll();
$done_chart = ['tur' => 'yatay', 'renk' => 'firuze', 'ad' => 'Tamamlanan konu',
    'etiketler' => array_column($lang_stats, 'name'), 'veri' => array_map('intval', array_column($lang_stats, 'completed_count'))];

// --- LİSTELER ---
$languages = $pdo->query("
    SELECT l.*, (SELECT COUNT(*) FROM chapters c WHERE c.language_id = l.id) AS chapter_count
    FROM languages l ORDER BY l.list_order ASC, l.id ASC")->fetchAll();
$last_active_users = $pdo->query("SELECT id, username, avatar, last_login FROM users WHERE last_login IS NOT NULL AND role = 'student' ORDER BY last_login DESC LIMIT 5")->fetchAll();
$newest_users = $pdo->query("SELECT id, username, avatar, created_at FROM users WHERE role = 'student' ORDER BY created_at DESC LIMIT 5")->fetchAll();

$page_title = 'Genel bakış';
$active_nav = 'dashboard';
$extra_css = ['css/pages/yonetim.css'];
$close_btn = '<button type="button" class="dugme dugme--simge dugme--duz" data-pencere-kapat aria-label="Kapat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>';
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
                <h1>Genel bakış</h1>
                <p>Akademinin şu anki durumu: kim var, ne kadar içerik var, neresi eksik.</p>
            </div>
            <div class="sayfa-bas__eylem">
                <a class="dugme" href="users.php"><i class="fa-solid fa-users" aria-hidden="true"></i>Kullanıcıları yönet</a>
                <button class="dugme dugme--ana" type="button" data-pencere-ac="pencere-dil"><i class="fa-solid fa-plus" aria-hidden="true"></i>Yeni ders</button>
            </div>
        </header>

        <?= panel_flash_render() ?>

        <section class="pano" aria-label="Sayılar">
            <dl class="olcu-sirasi">
                <div class="olcu"><dt>Öğrenci</dt><dd><a href="users.php?role=student"><?= (int) ($role_counts['student'] ?? 0) ?></a></dd></div>
                <div class="olcu"><dt>Öğretmen</dt><dd><a href="users.php?role=teacher"><?= (int) ($role_counts['teacher'] ?? 0) ?></a></dd></div>
                <div class="olcu"><dt>Konu</dt><dd><a href="admin_chapters.php"><?= $total_chapters ?></a></dd></div>
                <div class="olcu"><dt>Soru</dt><dd><a href="admin_questions.php"><?= $total_questions ?></a></dd></div>
                <div class="olcu<?= $chapters_without_questions ? ' olcu--uyari' : '' ?>"><dt>Sorusu olmayan konu</dt><dd><a href="admin_chapters.php"><?= $chapters_without_questions ?></a></dd></div>
                <?php if ($open_reports): ?>
                <div class="olcu olcu--uyari"><dt>Açık soru bildirimi</dt><dd><a href="../panel/soru_bildirimleri.php"><?= $open_reports ?></a></dd></div>
                <?php endif; ?>
                <?php if ($unread_messages): ?>
                <div class="olcu"><dt>Okunmamış mesaj</dt><dd><a href="mesajlar.php"><?= $unread_messages ?></a></dd></div>
                <?php endif; ?>
            </dl>
        </section>
        <?php if ($chapters_without_questions): ?>
        <p class="soluk kucuk bolum--yakin">Sorusu olmayan konunun testi açılmaz; öğrenci o konuyu geçemez. Eksik konular Konular sayfasında işaretlidir.</p>
        <?php endif; ?>

        <section class="bolum izgara izgara--2">
            <div class="pano">
                <div class="pano__bas"><h2>Yeni öğrenciler</h2><span class="soluk kucuk">Son 7 gün · <?= array_sum($reg_data) ?> kayıt</span></div>
                <div class="grafik">
                    <canvas data-grafik="<?= e(json_encode($reg_chart, JSON_UNESCAPED_UNICODE)) ?>" role="img"
                        aria-label="Son 7 günde günlük öğrenci kaydı: <?= e(implode(', ', $reg_data)) ?>"></canvas>
                </div>
            </div>
            <div class="pano">
                <div class="pano__bas"><h2>Tamamlanan konular</h2><span class="soluk kucuk">Derse göre, tüm zamanlar</span></div>
                <?php if ($lang_stats): ?>
                <div class="grafik">
                    <canvas data-grafik="<?= e(json_encode($done_chart, JSON_UNESCAPED_UNICODE)) ?>" role="img"
                        aria-label="Derse göre tamamlanan konu: <?= e(implode(', ', array_map(fn($r) => $r['name'] . ' ' . (int) $r['completed_count'], $lang_stats))) ?>"></canvas>
                </div>
                <?php else: ?>
                <p class="soluk">Henüz hiçbir öğrenci konu tamamlamadı.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="bolum izgara izgara--2">
            <div class="pano">
                <div class="pano__bas"><h2>Son kayıt olanlar</h2><a class="dugme dugme--duz dugme--kucuk" href="users.php?role=student">Tüm öğrenciler</a></div>
                <?php if ($newest_users): ?>
                <ul class="liste">
                    <?php foreach ($newest_users as $u): ?>
                    <li><a class="liste__satir" href="ogrenci_detay.php?user_id=<?= (int) $u['id'] ?>">
                        <img class="avatar avatar--kucuk" src="<?= getAvatar($u['avatar'], $u['username']) ?>" alt="">
                        <div class="liste__govde"><strong><?= e($u['username']) ?></strong></div>
                        <span class="soluk kucuk"><?= e(panel_date($u['created_at'])) ?></span>
                    </a></li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="soluk">Henüz kayıtlı öğrenci yok.</p>
                <?php endif; ?>
            </div>
            <div class="pano">
                <div class="pano__bas"><h2>Son giriş yapanlar</h2><a class="dugme dugme--duz dugme--kucuk" href="ogrenci_notlari.php">Notlar</a></div>
                <?php if ($last_active_users): ?>
                <ul class="liste">
                    <?php foreach ($last_active_users as $u): ?>
                    <li><a class="liste__satir" href="ogrenci_detay.php?user_id=<?= (int) $u['id'] ?>">
                        <img class="avatar avatar--kucuk" src="<?= getAvatar($u['avatar'], $u['username']) ?>" alt="">
                        <div class="liste__govde"><strong><?= e($u['username']) ?></strong></div>
                        <span class="soluk kucuk"><?= e(panel_time_ago($u['last_login'])) ?></span>
                    </a></li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="soluk">Henüz giriş yapan öğrenci yok.</p>
                <?php endif; ?>
            </div>
        </section>

        <section class="bolum izgara izgara--yan">
            <div class="pano">
                <div class="pano__bas">
                    <h2>Dersler</h2>
                    <span class="soluk kucuk">Öğrenci dersleri bu sırayla görür</span>
                </div>
                <?php if ($languages): ?>
                <form method="post" id="siraForm">
                    <?= csrf_field() ?>
                    <ol class="sirala" id="siraListe">
                        <?php foreach ($languages as $lang): ?>
                        <li class="sirala__satir" draggable="true">
                            <input type="hidden" name="lang_ids[]" value="<?= (int) $lang['id'] ?>">
                            <span class="sirala__tut" aria-hidden="true" title="Sürükleyerek taşı"><i class="fa-solid fa-grip-vertical"></i></span>
                            <span class="sirala__simge" aria-hidden="true"><i class="<?= e(panel_icon_class($lang['icon_class'])) ?>"></i></span>
                            <div class="sirala__ad"><strong><?= e($lang['name']) ?></strong><span><?= (int) $lang['chapter_count'] ?> konu</span></div>
                            <div class="sirala__eylem">
                                <button type="button" class="dugme dugme--simge dugme--duz" data-tasi="yukari" aria-label="<?= e($lang['name']) ?>: yukarı taşı"><i class="fa-solid fa-arrow-up" aria-hidden="true"></i></button>
                                <button type="button" class="dugme dugme--simge dugme--duz" data-tasi="asagi" aria-label="<?= e($lang['name']) ?>: aşağı taşı"><i class="fa-solid fa-arrow-down" aria-hidden="true"></i></button>
                                <a class="dugme dugme--kucuk" href="edit_language.php?id=<?= (int) $lang['id'] ?>">Düzenle</a>
                                <button type="submit" class="dugme dugme--kucuk dugme--sil" form="dil-sil-<?= (int) $lang['id'] ?>">Sil</button>
                            </div>
                        </li>
                        <?php endforeach; ?>
                    </ol>
                    <div class="sirala__alt">
                        <button class="dugme" type="submit" name="update_order" value="1">Sıralamayı kaydet</button>
                        <span class="sirala__durum" id="siraDurum" role="status"></span>
                    </div>
                </form>
                <?php foreach ($languages as $lang): ?>
                <form method="post" id="dil-sil-<?= (int) $lang['id'] ?>" class="satir-form"
                    data-onay="<?= e($lang['name']) ?> dersi; <?= (int) $lang['chapter_count'] ?> konusu, soruları ve öğrencilerin bu dersteki ilerlemesiyle birlikte silinecek. Bu işlem geri alınamaz. Silinsin mi?">
                    <?= csrf_field() ?>
                    <input type="hidden" name="delete_lang" value="<?= (int) $lang['id'] ?>">
                </form>
                <?php endforeach; ?>
                <?php else: ?>
                <div class="bos">
                    <h3>Henüz ders yok</h3>
                    <p>Konular derslere bağlıdır. İlk dersi ekleyerek başla.</p>
                    <button class="dugme" type="button" data-pencere-ac="pencere-dil">Yeni ders</button>
                </div>
                <?php endif; ?>
            </div>

            <div class="pano">
                <div class="pano__bas"><h2>Duyuru gönder</h2></div>
                <form method="post" data-onay="Duyuru bütün kullanıcılara bildirim olarak gidecek ve geri alınamaz. Gönderilsin mi?">
                    <?= csrf_field() ?>
                    <div class="alan">
                        <label for="duyuruBaslik">Başlık</label>
                        <input class="girdi" type="text" id="duyuruBaslik" name="global_title" maxlength="255" aria-describedby="duyuruBaslikIpucu">
                        <span class="alan__ipucu" id="duyuruBaslikIpucu">Boş bırakırsan “Sistem duyurusu” yazılır.</span>
                    </div>
                    <div class="alan">
                        <label for="duyuruMetin">Duyuru metni</label>
                        <textarea class="metin" id="duyuruMetin" name="global_message" required></textarea>
                    </div>
                    <div class="form-eylem">
                        <button class="dugme dugme--ana" type="submit" name="send_global_notification" value="1">Duyuruyu herkese gönder</button>
                    </div>
                </form>
            </div>
        </section>
    </div></main>
</div>

<dialog class="pencere pencere--genis" id="pencere-dil">
    <form method="post">
        <?= csrf_field() ?>
        <div class="pencere__bas"><h2>Yeni ders</h2><?= $close_btn ?></div>
        <div class="pencere__govde">
            <div class="form-izgara">
                <div class="alan">
                    <label for="langNameInput">Ders adı</label>
                    <input class="girdi" type="text" id="langNameInput" name="lang_name" maxlength="50" required aria-describedby="dilAdIpucu">
                    <span class="alan__ipucu" id="dilAdIpucu">Örnek: Anayasa, Eğitim Bilimleri</span>
                </div>
                <div class="alan">
                    <label for="langIconInput">Simge sınıfı</label>
                    <div class="simge-alan">
                        <input class="girdi" type="text" id="langIconInput" name="lang_icon" maxlength="50" required aria-describedby="dilSimgeIpucu" data-simge-girdi="dilSimgeOnizleme">
                        <span class="sirala__simge" aria-hidden="true"><i id="dilSimgeOnizleme" class="fa-solid fa-book"></i></span>
                    </div>
                    <span class="alan__ipucu" id="dilSimgeIpucu">Font Awesome sınıfı. Örnek: fa-solid fa-landmark</span>
                </div>
            </div>
            <div class="alan">
                <label for="descInput">Kısa açıklama</label>
                <input class="girdi" type="text" id="descInput" name="lang_desc" required aria-describedby="descIpucu">
                <span class="alan__ipucu" id="descIpucu">Ders listesindeki kartta görünür. Bir cümle yeter.</span>
            </div>
            <div class="alan">
                <label for="dilUzun">Uzun açıklama (HTML)</label>
                <textarea class="metin" id="dilUzun" name="lang_long_desc" rows="5" aria-describedby="dilUzunIpucu"></textarea>
                <span class="alan__ipucu" id="dilUzunIpucu">Dersin konu listesinin üstünde gösterilir. Boş bırakabilirsin.</span>
            </div>
        </div>
        <div class="pencere__alt">
            <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
            <button type="submit" class="dugme dugme--ana" name="add_language" value="1">Dersi ekle</button>
        </div>
    </form>
</dialog>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js" defer></script>
<?= panel_script('panel/grafik.js') ?>
<?= panel_script('admin/yonetim.js') ?>
</body>
</html>
