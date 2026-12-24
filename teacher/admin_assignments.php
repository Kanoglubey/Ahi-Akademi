<?php
require '../db.php';
require '../functions.php';
require '../assignment_access.php';

$user = requireRole($pdo, ['teacher']);

// Yalnızca öğretmenin yönettiği diller ve onların dersleri (ataması yoksa liste boş)
[$languages, $chapters] = assignmentLanguageOptions($pdo, $user);

$errors = [];
$old = ['title' => '', 'description' => '', 'language_id' => null, 'chapter_id' => null,
        'due_date' => '', 'xp_reward' => 20, 'file_required' => 0, 'status' => 'active'];

/** Öğretmenin kendi ödevini getirir; yoksa null. */
$ownAssignment = function (int $id) use ($pdo) {
    $stmt = $pdo->prepare("SELECT * FROM assignments WHERE id = ? AND teacher_id = ?");
    $stmt->execute([$id, $_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        [$data, $errors] = validateAssignmentInput($pdo, $user, $_POST);
        $old = $data;

        // Ek dosya: reddedilirse sessizce atlanmaz, hata olarak gösterilir
        $attachment_path = null;
        $hasFile = isset($_FILES['attachment']) && is_array($_FILES['attachment'])
            && $_FILES['attachment']['error'] !== UPLOAD_ERR_NO_FILE;
        if (!$errors && $hasFile) {
            $up = safe_upload($_FILES['attachment'], ASSIGNMENT_UPLOAD_DIR, ASSIGNMENT_ATTACHMENT_EXTS, ASSIGNMENT_ATTACHMENT_MAX_BYTES, 'ek');
            if ($up['ok']) {
                $attachment_path = $up['path'];
            } else {
                $errors[] = 'Ek dosya: ' . $up['error'];
            }
        }

        if (!$errors) {
            $stmt = $pdo->prepare("INSERT INTO assignments (teacher_id, language_id, chapter_id, title, description, attachment_path, due_date, xp_reward, file_required, status, allowed_file_types) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $data['language_id'], $data['chapter_id'], $data['title'], $data['description'], $attachment_path, $data['due_sql'], $data['xp_reward'], $data['file_required'], $data['status'], implode(',', ASSIGNMENT_SUBMISSION_EXTS)]);
            $newId = (int) $pdo->lastInsertId();

            if ($data['status'] === 'active') {
                notifyAssignmentAudience($pdo, $newId, $data['title'], $data['language_id']);
            }
            header("Location: admin_assignments.php?msg=created");
            exit;
        }
    } elseif ($action === 'delete') {
        $assignment = $ownAssignment((int) ($_POST['id'] ?? 0));
        denyUnless($assignment !== null);
        // Önce dosyalar; teslim satırları ödevle birlikte (FK cascade) silinir
        deleteAssignmentFiles($pdo, $assignment);
        $pdo->prepare("DELETE FROM assignments WHERE id = ? AND teacher_id = ?")->execute([$assignment['id'], $_SESSION['user_id']]);
        header("Location: admin_assignments.php?msg=deleted");
        exit;
    } elseif ($action === 'set_status') {
        $assignment = $ownAssignment((int) ($_POST['id'] ?? 0));
        denyUnless($assignment !== null);
        $new_status = $_POST['status'] ?? '';
        denyUnless(in_array($new_status, ASSIGNMENT_STATUSES, true));
        $pdo->prepare("UPDATE assignments SET status = ? WHERE id = ? AND teacher_id = ?")->execute([$new_status, $assignment['id'], $_SESSION['user_id']]);
        // Taslak ilk kez yayınlanıyorsa öğrencilere haber ver
        if ($assignment['status'] === 'draft' && $new_status === 'active') {
            notifyAssignmentAudience($pdo, $assignment['id'], $assignment['title'], $assignment['language_id']);
        }
        header("Location: admin_assignments.php?msg=status");
        exit;
    } else {
        denyUnless(false);
    }
}

$messages = ['created' => 'Ödev oluşturuldu.', 'deleted' => 'Ödev silindi.', 'status' => 'Ödev durumu güncellendi.'];
$success = $messages[is_string($_GET['msg'] ?? null) ? $_GET['msg'] : ''] ?? '';

// Sadece bu öğretmenin ödevleri
$stmt = $pdo->prepare("
    SELECT a.*, l.name as lang_name,
           (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id) as submission_count,
           (SELECT COUNT(*) FROM assignment_submissions WHERE assignment_id = a.id AND status IN ('submitted','late')) as pending_count
    FROM assignments a
    LEFT JOIN languages l ON a.language_id = l.id
    WHERE a.teacher_id = ?
    ORDER BY a.created_at DESC
");
$stmt->execute([$_SESSION['user_id']]);
$assignments = $stmt->fetchAll();

// Teslim oranı için: ödevi görebilen öğrenci sayısı (dile göre, bir kez hesaplanır)
$audienceByLang = [];
foreach ($assignments as &$a) {
    $key = $a['language_id'] === null ? 'x' : (int) $a['language_id'];
    $audienceByLang[$key] ??= count(assignmentAudienceIds($pdo, $a['language_id']));
    $a['audience'] = max($audienceByLang[$key], (int) $a['submission_count']);
}
unset($a);

$statusLabels = [
    'active' => ['Açık', 'etiketcik--kobalt'],
    'closed' => ['Kapalı', ''],
    'draft' => ['Taslak', 'etiketcik--pirinc'],
];
$acceptAttr = '.' . implode(',.', ASSIGNMENT_ATTACHMENT_EXTS);

$page_title = 'Ödevler';
$active_nav = 'assignments';
$extra_css = ['css/pages/odev.css'];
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
                <h1>Ödevler</h1>
                <p>Verdiğin ödevler ve gelen teslimler.</p>
            </div>
            <div class="sayfa-bas__eylem">
                <button class="dugme dugme--ana" type="button" data-pencere-ac="yeni-odev" <?= empty($languages) ? 'disabled' : '' ?>><i class="fa-solid fa-plus" aria-hidden="true"></i>Yeni ödev</button>
            </div>
        </header>

        <?php if ($success): ?>
            <div class="uyari uyari--basari" role="status"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><span><?= e($success) ?></span></div>
        <?php endif; ?>
        <?php if ($errors): ?>
            <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><span>Ödev oluşturulamadı. Formdaki hataları düzeltip yeniden dene.</span></div>
        <?php endif; ?>
        <?php if (empty($languages)): ?>
            <div class="uyari uyari--bilgi" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><span>Sana atanmış bir ders yok. Ödev verebilmen için yöneticinin bir ders ataması gerekiyor.</span></div>
        <?php endif; ?>

        <?php if (empty($assignments)): ?>
            <div class="bos">
                <h3>Henüz ödev vermedin</h3>
                <p>İlk ödevini oluşturduğunda burada listelenir; teslimleri de buradan izlersin.</p>
                <?php if (!empty($languages)): ?>
                    <button class="dugme dugme--ana" type="button" data-pencere-ac="yeni-odev">Yeni ödev oluştur</button>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <div class="tablo-sar">
                <table class="tablo odev-tablo">
                    <thead>
                        <tr>
                            <th scope="col">Ödev</th>
                            <th scope="col">Ders</th>
                            <th scope="col">Son teslim</th>
                            <th scope="col">Durum</th>
                            <th scope="col">Teslim</th>
                            <th scope="col" aria-label="İşlemler"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($assignments as $a): ?>
                            <?php
                            $isPast = strtotime($a['due_date']) < time();
                            [$stText, $stClass] = $statusLabels[$a['status']] ?? $statusLabels['draft'];
                            ?>
                            <tr>
                                <td>
                                    <a href="edit_assignment.php?id=<?= (int) $a['id'] ?>"><strong><?= e($a['title']) ?></strong></a>
                                    <div class="soluk kucuk sayi"><?= (int) $a['xp_reward'] ?> XP<?= $a['attachment_path'] ? ' · ek dosya var' : '' ?></div>
                                </td>
                                <td><?= $a['lang_name'] !== null ? e($a['lang_name']) : '<span class="soluk">Tüm dersler</span>' ?></td>
                                <td class="sayi">
                                    <?= e(odevTarih($a['due_date'])) ?>
                                    <?php if ($isPast): ?><div class="soluk kucuk">Süresi doldu</div><?php endif; ?>
                                </td>
                                <td><span class="etiketcik <?= $stClass ?>"><?= $stText ?></span></td>
                                <td class="sayi">
                                    <?= (int) $a['submission_count'] ?> / <?= (int) $a['audience'] ?>
                                    <?php if ($a['pending_count'] > 0): ?>
                                        <div><span class="etiketcik etiketcik--pirinc"><?= (int) $a['pending_count'] ?> not bekliyor</span></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="tablo__eylem">
                                        <a class="dugme" href="edit_assignment.php?id=<?= (int) $a['id'] ?>">Düzenle</a>
                                        <form method="post" class="satir-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="set_status">
                                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                            <?php if ($a['status'] === 'active'): ?>
                                                <input type="hidden" name="status" value="closed">
                                                <button class="dugme" type="submit">Teslime kapat</button>
                                            <?php else: ?>
                                                <input type="hidden" name="status" value="active">
                                                <button class="dugme" type="submit"><?= $a['status'] === 'draft' ? 'Yayınla' : 'Teslime aç' ?></button>
                                            <?php endif; ?>
                                        </form>
                                        <form method="post" class="satir-form" data-onay="“<?= e($a['title']) ?>” ödevi ve tüm teslimleri silinsin mi? Bu işlem geri alınamaz.">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= (int) $a['id'] ?>">
                                            <button class="dugme dugme--sil" type="submit">Sil</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div></main>
</div>

<dialog class="pencere pencere--genis" id="yeni-odev" aria-labelledby="yeni-odev-baslik">
    <form method="post" enctype="multipart/form-data">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="add">
        <div class="pencere__bas">
            <h2 id="yeni-odev-baslik">Yeni ödev</h2>
            <button class="dugme dugme--simge dugme--duz" type="button" data-pencere-kapat aria-label="Kapat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="pencere__govde">
            <?php if ($errors): ?>
                <div class="uyari uyari--hata" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <div><?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?></div>
                </div>
            <?php endif; ?>
            <div class="alan">
                <label for="odevBaslik">Ödev başlığı</label>
                <input class="girdi" type="text" id="odevBaslik" name="title" maxlength="255" value="<?= e($old['title']) ?>" placeholder="Örn. Paragrafta ana düşünce çalışması" required>
            </div>
            <div class="form-izgara">
                <div class="alan">
                    <label for="langSelect">Ders</label>
                    <select class="secim" name="language_id" id="langSelect" required>
                        <option value="">Ders seç</option>
                        <?php foreach ($languages as $lang): ?>
                            <option value="<?= (int) $lang['id'] ?>" <?= (int) $old['language_id'] === (int) $lang['id'] ? 'selected' : '' ?>><?= e($lang['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="alan">
                    <label for="chapterSelect">İlgili konu</label>
                    <select class="secim" name="chapter_id" id="chapterSelect">
                        <option value="">Belirli bir konu yok</option>
                    </select>
                    <span class="alan__ipucu">İsteğe bağlı. Önce dersi seç.</span>
                </div>
            </div>
            <div class="form-izgara">
                <div class="alan">
                    <label for="odevTarih">Son teslim tarihi</label>
                    <input class="girdi" type="datetime-local" id="odevTarih" name="due_date" value="<?= e($old['due_date']) ?>" required>
                </div>
                <div class="alan">
                    <label for="odevXp">XP ödülü</label>
                    <input class="girdi" type="number" id="odevXp" name="xp_reward" value="<?= (int) $old['xp_reward'] ?>" min="0" max="200">
                    <span class="alan__ipucu">Nota göre oranlanır: 80 alan öğrenci ödülün %80'ini kazanır.</span>
                </div>
                <div class="alan">
                    <label for="odevDurum">Durum</label>
                    <select class="secim" id="odevDurum" name="status">
                        <option value="active" <?= $old['status'] === 'active' ? 'selected' : '' ?>>Açık (öğrenciler hemen görür)</option>
                        <option value="draft" <?= $old['status'] === 'draft' ? 'selected' : '' ?>>Taslak (yalnızca sen görürsün)</option>
                    </select>
                </div>
            </div>
            <div class="alan">
                <label for="odevAciklama">Açıklama</label>
                <textarea class="metin" id="odevAciklama" name="description" rows="6" placeholder="Öğrenciden ne istediğini yaz." required><?= e($old['description']) ?></textarea>
            </div>
            <div class="alan">
                <label for="odevEk">Ek dosya</label>
                <input class="girdi" type="file" id="odevEk" name="attachment" accept="<?= e($acceptAttr) ?>">
                <span class="alan__ipucu">İsteğe bağlı. PDF, DOCX, ZIP, PNG/JPG ya da TXT; en fazla 10 MB.</span>
            </div>
            <label class="onay"><input type="checkbox" name="file_required" <?= $old['file_required'] ? 'checked' : '' ?>>Öğrenci teslimde dosya yüklemek zorunda</label>
        </div>
        <div class="pencere__alt">
            <button class="dugme" type="button" data-pencere-kapat>Vazgeç</button>
            <button class="dugme dugme--ana" type="submit">Ödevi oluştur</button>
        </div>
    </form>
</dialog>

<script>
(function () {
    // Seçilen dile göre ders listesini doldurur
    var chapters = <?= json_encode($chapters, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    var selected = <?= (int) $old['chapter_id'] ?>;
    var lang = document.getElementById('langSelect');
    var chapter = document.getElementById('chapterSelect');
    function fill() {
        chapter.length = 1;
        chapters.forEach(function (c) {
            if (String(c.language_id) !== lang.value) return;
            var opt = new Option(c.title, c.id);
            if (Number(c.id) === selected) opt.selected = true;
            chapter.add(opt);
        });
    }
    lang.addEventListener('change', fill);
    fill();
    <?php if ($errors): ?>
    // Doğrulama hatası: form açık kalsın
    document.getElementById('yeni-odev').showModal();
    <?php endif; ?>
})();
</script>
</body>
</html>
