<?php
// Konu listesi + yeni konu ekleme (admin ve öğretmen ortak). Sarmalayıcı dosyadan çağrılır.
if (!isset($panel, $user, $pdo)) {
    http_response_code(403);
    exit;
}

$self = $panel['chapters'];

// --- İŞLEMLER ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();

    if (isset($_POST['add_chapter'])) {
        $lang_id = (int) ($_POST['language_id'] ?? 0);
        denyUnless($lang_id > 0 && canManageLanguage($pdo, $user, $lang_id));

        $title = panel_post_str('title');
        $content = sanitizeContentHtml(isset($_POST['content']) && is_string($_POST['content']) ? $_POST['content'] : '');

        $exists = $pdo->prepare("SELECT COUNT(*) FROM languages WHERE id = ?");
        $exists->execute([$lang_id]);
        if (!$exists->fetchColumn()) {
            panel_redirect($self, 'error', 'Seçilen ders bulunamadı. Listeden bir ders seç.');
        }
        if ($title === '' || mb_strlen($title) > 100) {
            panel_redirect($self, 'error', 'Konu başlığını yaz (en fazla 100 karakter).');
        }

        $order = (int) ($_POST['list_order'] ?? 0);
        if ($order <= 0) {
            $stmt = $pdo->prepare("SELECT MAX(list_order) FROM chapters WHERE language_id = ?");
            $stmt->execute([$lang_id]);
            $order = (int) $stmt->fetchColumn() + 1;
        }

        $stmt = $pdo->prepare("INSERT INTO chapters (language_id, title, list_order, content, xp_reward) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$lang_id, $title, $order, $content, panel_chapter_xp($order)]);
        // Yeni konu boş başlar; yazar doğrudan editöre gider
        panel_redirect($panel['chapter_edit'] . '?id=' . (int) $pdo->lastInsertId(), 'success', 'Konu eklendi. Şimdi anlatımını yaz.');
    }

    if (isset($_POST['delete_chapter'])) {
        $chapter_id = (int) $_POST['delete_chapter'];
        denyUnless(canManageChapter($pdo, $user, $chapter_id));

        // Sorular FK ile silinir; görsel dosyaları önce diskten kaldırılır
        panel_delete_question_images($pdo, 'chapter_id', $chapter_id);
        $pdo->prepare("DELETE FROM chapters WHERE id = ?")->execute([$chapter_id]);
        panel_redirect($self, 'success', 'Konu ve konuya ait sorular silindi.');
    }

    panel_redirect($self);
}

// --- VERİ ÇEKME ---
$languages = panel_languages($pdo, $user);
$all = panel_chapters($pdo, $user);
usort($all, fn($a, $b) => [$a['list_order'], $a['id']] <=> [$b['list_order'], $b['id']]);

// Konu başına soru sayısı (tek sorgu)
$question_counts = [];
if ($all) {
    $ids = array_map('intval', array_column($all, 'id'));
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT chapter_id, COUNT(*) FROM questions WHERE chapter_id IN ($in) GROUP BY chapter_id");
    $stmt->execute($ids);
    $question_counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
}

// Konuları derse göre grupla (ders sırası korunur)
$groups = [];
$missing_total = 0;
foreach ($languages as $lang) {
    $rows = array_values(array_filter($all, fn($ch) => (int) $ch['language_id'] === (int) $lang['id']));
    $missing = count(array_filter($rows, fn($ch) => empty($question_counts[$ch['id']])));
    $missing_total += $missing;
    $groups[] = ['lang' => $lang, 'chapters' => $rows, 'missing' => $missing];
}

$page_title = 'Konular';
$active_nav = 'courses';
$extra_css = ['css/pages/editor.css'];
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
                <h1>Konular</h1>
                <p><?= count($languages) ?> derste <?= count($all) ?> konu. Sıra numarası öğrencinin konuları hangi sırayla açacağını belirler.</p>
            </div>
            <?php if ($languages): ?>
            <div class="sayfa-bas__eylem">
                <button class="dugme dugme--ana" type="button" data-pencere-ac="pencere-ders"><i class="fa-solid fa-plus" aria-hidden="true"></i>Yeni konu</button>
            </div>
            <?php endif; ?>
        </header>

        <?= panel_flash_render() ?>

        <?php if ($missing_total): ?>
        <div class="uyari uyari--bilgi">
            <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
            <span><?= $missing_total ?> konuda henüz soru yok. Sorusu olmayan konunun testi açılmaz; öğrenci o konuyu geçemez.</span>
        </div>
        <?php endif; ?>

        <?php if (!$languages): ?>
        <div class="bos">
            <h3>Sana atanmış ders yok</h3>
            <p>Konu ekleyebilmen için yöneticinin sana bir ders ataması gerekir.</p>
        </div>
        <?php else: ?>

        <?php if (count($groups) > 1): ?>
        <nav class="haplar" aria-label="Derse git">
            <?php foreach ($groups as $g): ?>
            <a class="hap" href="#dil-<?= (int) $g['lang']['id'] ?>"><?= e($g['lang']['name']) ?> <span class="soluk sayi"><?= count($g['chapters']) ?></span></a>
            <?php endforeach; ?>
        </nav>
        <?php endif; ?>

        <?php foreach ($groups as $g): $lang = $g['lang']; ?>
        <section class="bolum" id="dil-<?= (int) $lang['id'] ?>">
            <div class="bolum__bas">
                <h2><i class="<?= e(panel_icon_class($lang['icon_class'])) ?>" aria-hidden="true"></i> <?= e($lang['name']) ?></h2>
                <span class="soluk kucuk"><?= count($g['chapters']) ?> konu<?= $g['missing'] ? ' · ' . $g['missing'] . ' konuda soru yok' : '' ?></span>
            </div>
            <?php if (!$g['chapters']): ?>
            <div class="bos">
                <h3>Bu derste henüz konu yok</h3>
                <p>İlk konuyu ekle; anlatımını editörde yazarsın.</p>
                <button class="dugme" type="button" data-pencere-ac="pencere-ders" data-dil="<?= (int) $lang['id'] ?>">Yeni konu</button>
            </div>
            <?php else: ?>
            <div class="tablo-sar"><table class="tablo konu-tablo">
                <thead><tr><th class="sag">Sıra</th><th>Konu</th><th>Sorular</th><th><span class="gorunmez">İşlemler</span></th></tr></thead>
                <tbody>
                    <?php foreach ($g['chapters'] as $ch): $qn = (int) ($question_counts[$ch['id']] ?? 0); ?>
                    <tr>
                        <td class="sag sayi"><?= (int) $ch['list_order'] ?></td>
                        <td class="ders-ad"><a href="<?= e($panel['chapter_edit']) ?>?id=<?= (int) $ch['id'] ?>"><?= e($ch['title']) ?></a></td>
                        <td class="tek-satir">
                            <?php if ($qn): ?>
                            <a href="<?= e($panel['questions']) ?>?chapter_id=<?= (int) $ch['id'] ?>"><?= $qn ?> soru</a>
                            <?php else: ?>
                            <span class="etiketcik etiketcik--kiremit"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>Soru yok</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="tablo__eylem">
                                <?php if (!$qn): ?>
                                <a class="dugme dugme--kucuk" href="<?= e($panel['questions']) ?>?new=1&amp;chapter_id=<?= (int) $ch['id'] ?>">Soru ekle</a>
                                <?php endif; ?>
                                <a class="dugme dugme--kucuk" href="<?= e($panel['chapter_edit']) ?>?id=<?= (int) $ch['id'] ?>">Düzenle</a>
                                <form method="post" class="satir-form" data-onay="“<?= e($ch['title']) ?>” konusu ve <?= $qn ?> sorusu silinecek. Bu işlem geri alınamaz. Silinsin mi?">
                                    <?= csrf_field() ?>
                                    <button class="dugme dugme--kucuk dugme--sil" type="submit" name="delete_chapter" value="<?= (int) $ch['id'] ?>">Sil</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table></div>
            <?php endif; ?>
        </section>
        <?php endforeach; ?>
        <?php endif; ?>
    </div></main>
</div>

<?php if ($languages): ?>
<dialog class="pencere" id="pencere-ders">
    <form method="post">
        <?= csrf_field() ?>
        <div class="pencere__bas">
            <h2>Yeni konu</h2>
            <button type="button" class="dugme dugme--simge dugme--duz" data-pencere-kapat aria-label="Kapat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="pencere__govde">
            <div class="alan">
                <label for="yeniDersDil">Ders</label>
                <select class="secim" id="yeniDersDil" name="language_id" required>
                    <?php if (count($languages) > 1): ?><option value="">Ders seç</option><?php endif; ?>
                    <?php foreach ($languages as $l): ?>
                    <option value="<?= (int) $l['id'] ?>"><?= e($l['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="alan">
                <label for="yeniDersBaslik">Konu başlığı</label>
                <input class="girdi" type="text" id="yeniDersBaslik" name="title" maxlength="100" required>
            </div>
            <div class="alan">
                <label for="yeniDersSira">Sıra</label>
                <input class="girdi" type="number" id="yeniDersSira" name="list_order" min="1" aria-describedby="yeniDersSiraIpucu">
                <span class="alan__ipucu" id="yeniDersSiraIpucu">Boş bırakırsan konu en sona eklenir.</span>
            </div>
        </div>
        <div class="pencere__alt">
            <button type="button" class="dugme" data-pencere-kapat>Vazgeç</button>
            <button type="submit" class="dugme dugme--ana" name="add_chapter" value="1">Konuyu ekle ve anlatımı yaz</button>
        </div>
    </form>
</dialog>
<?= panel_script('panel/liste.js') ?>
<?php endif; ?>
</body>
</html>
