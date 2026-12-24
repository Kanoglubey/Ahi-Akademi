<?php
// Ödev sistemi ortak kuralları: görünürlük, bildirim hedefleri ve form doğrulaması.
// functions.php'den sonra dahil edilir.

const ASSIGNMENT_STATUSES = ['active', 'closed', 'draft'];
const ASSIGNMENT_ATTACHMENT_EXTS = ['pdf', 'docx', 'txt', 'png', 'jpg', 'jpeg', 'zip'];
// Öğrenci teslimi için varsayılan dosya türleri
const ASSIGNMENT_SUBMISSION_EXTS = ['pdf', 'docx', 'txt', 'png', 'jpg', 'jpeg', 'zip'];
const ASSIGNMENT_ATTACHMENT_MAX_BYTES = 10 * 1024 * 1024;
const ASSIGNMENT_UPLOAD_DIR = 'uploads/assignments';

/**
 * Öğrencinin görebildiği ödevler (tek görünürlük kuralı; liste, detay ve indirme bunu kullanır).
 * Kural: öğrencinin teslimi varsa her durumda görünür; yoksa ödev aktif olmalı ve
 * dili ya boş ya da öğrencinin başladığı/tamamladığı bir dil olmalı.
 * $assignment_id verilirse yalnızca o ödev döner (görünür değilse boş dizi).
 */
function studentAssignments($pdo, $student_id, $assignment_id = null)
{
    $student_id = (int) $student_id;
    $sql = "
        SELECT a.*, u.username AS teacher_name, l.name AS lang_name, l.color_primary AS lang_color,
               c.title AS chapter_title,
               s.id AS my_submission_id, s.status AS my_status, s.grade AS my_grade, s.submitted_at AS my_submitted_at
        FROM assignments a
        LEFT JOIN users u ON a.teacher_id = u.id
        LEFT JOIN languages l ON a.language_id = l.id
        LEFT JOIN chapters c ON a.chapter_id = c.id
        LEFT JOIN assignment_submissions s ON s.assignment_id = a.id AND s.student_id = ?
        WHERE (
            s.id IS NOT NULL
            OR (
                a.status = 'active'
                AND (
                    a.language_id IS NULL
                    OR EXISTS (SELECT 1 FROM chapter_starts cs JOIN chapters c1 ON c1.id = cs.chapter_id
                               WHERE cs.user_id = ? AND c1.language_id = a.language_id)
                    OR EXISTS (SELECT 1 FROM user_progress up JOIN chapters c2 ON c2.id = up.chapter_id
                               WHERE up.user_id = ? AND c2.language_id = a.language_id)
                )
            )
        )";
    $params = [$student_id, $student_id, $student_id];
    if ($assignment_id !== null) {
        $sql .= " AND a.id = ?";
        $params[] = (int) $assignment_id;
    }
    $sql .= " ORDER BY a.due_date ASC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetchAll();
}

/** Tek bir ödev öğrenciye görünüyorsa satırını, görünmüyorsa null döndürür. */
function studentAssignment($pdo, $student_id, $assignment_id)
{
    $rows = studentAssignments($pdo, $student_id, $assignment_id);
    return $rows ? $rows[0] : null;
}

/** Yeni yayınlanan bir ödevi görebilecek öğrencilerin id'leri (studentAssignments ile aynı dil kuralı). */
function assignmentAudienceIds($pdo, $language_id)
{
    if ($language_id === null) {
        return $pdo->query("SELECT id FROM users WHERE role = 'student'")->fetchAll(PDO::FETCH_COLUMN);
    }
    $stmt = $pdo->prepare("
        SELECT u.id FROM users u
        WHERE u.role = 'student' AND (
            EXISTS (SELECT 1 FROM chapter_starts cs JOIN chapters c1 ON c1.id = cs.chapter_id
                    WHERE cs.user_id = u.id AND c1.language_id = ?)
            OR EXISTS (SELECT 1 FROM user_progress up JOIN chapters c2 ON c2.id = up.chapter_id
                       WHERE up.user_id = u.id AND c2.language_id = ?)
        )");
    $stmt->execute([(int) $language_id, (int) $language_id]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function notifyAssignmentAudience($pdo, $assignment_id, $title, $language_id)
{
    foreach (assignmentAudienceIds($pdo, $language_id) as $sid) {
        addNotification($pdo, $sid, 'assignment', 'Yeni ödev: ' . $title, 'Yeni Ödev!', 'assignment_detail.php?id=' . (int) $assignment_id);
    }
}

/** Teslim son tarihten sonra mı yapılmış? Notlandıktan sonra da (status = graded) doğru kalır. */
function submissionIsLate($status, $submitted_at, $due_date)
{
    if ($status === 'late') {
        return true;
    }
    return $submitted_at && $due_date && strtotime($submitted_at) > strtotime($due_date);
}

/** Ödevin izin verdiği teslim uzantıları: küçük harf, boşluksuz, yalnızca harf/rakam. */
function assignmentAllowedExts(array $assignment)
{
    $exts = [];
    foreach (explode(',', (string) ($assignment['allowed_file_types'] ?? '')) as $ext) {
        $ext = strtolower(trim($ext, " \t\n\r."));
        if (preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
            $exts[] = $ext;
        }
    }
    $exts = array_values(array_unique($exts));
    // Kodlama döneminden kalan varsayılan (php, py, js...) ya da boş değer: KPSS teslim türleri
    if (!$exts || array_intersect($exts, ['php', 'py', 'js', 'html', 'css'])) {
        return ASSIGNMENT_SUBMISSION_EXTS;
    }
    return $exts;
}

/** Öğretmenin/adminin ödev atayabileceği diller ve onların dersleri. */
function assignmentLanguageOptions($pdo, array $user)
{
    $ids = manageableLanguageIds($pdo, $user);
    if ($ids === null) {
        $languages = $pdo->query("SELECT * FROM languages ORDER BY list_order ASC")->fetchAll();
    } elseif (!$ids) {
        return [[], []];
    } else {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("SELECT * FROM languages WHERE id IN ($in) ORDER BY list_order ASC");
        $stmt->execute($ids);
        $languages = $stmt->fetchAll();
    }
    $chapters = [];
    if ($languages) {
        $langIds = array_column($languages, 'id');
        $in = implode(',', array_fill(0, count($langIds), '?'));
        $stmt = $pdo->prepare("SELECT id, title, language_id FROM chapters WHERE language_id IN ($in) ORDER BY language_id, list_order");
        $stmt->execute($langIds);
        $chapters = $stmt->fetchAll();
    }
    return [$languages, $chapters];
}

/**
 * Ödev formunu doğrular. [$data, $errors] döndürür.
 * Yönetilmeyen bir dil ya da ders gönderilirse 403 ile keser (form bunu sunmaz; elle kurcalanmış istektir).
 */
function validateAssignmentInput($pdo, array $user, array $post, ?array $existing = null)
{
    $errors = [];
    $data = [
        'title' => trim((string) ($post['title'] ?? '')),
        'description' => trim((string) ($post['description'] ?? '')),
        'language_id' => (int) ($post['language_id'] ?? 0) ?: null,
        'chapter_id' => (int) ($post['chapter_id'] ?? 0) ?: null,
        'due_date' => trim((string) ($post['due_date'] ?? '')),
        'xp_reward' => (int) ($post['xp_reward'] ?? 20),
        'file_required' => isset($post['file_required']) ? 1 : 0,
        'status' => (string) ($post['status'] ?? 'active'),
    ];

    if ($data['title'] === '' || mb_strlen($data['title']) > 255) {
        $errors[] = 'Ödev başlığı zorunludur (en fazla 255 karakter).';
    }
    if ($data['description'] === '' || strlen($data['description']) > 60000) {
        $errors[] = 'Ödev açıklaması zorunludur.';
    }
    if (!in_array($data['status'], ASSIGNMENT_STATUSES, true)) {
        $errors[] = 'Geçersiz durum.';
        $data['status'] = 'draft';
    }
    if ($data['xp_reward'] < 0 || $data['xp_reward'] > 200) {
        $errors[] = 'XP ödülü 0 ile 200 arasında olmalıdır.';
    }

    // datetime-local tarayıcıya göre saniyeli ya da saniyesiz gelir
    $due = DateTime::createFromFormat('!Y-m-d\TH:i', $data['due_date'])
        ?: DateTime::createFromFormat('!Y-m-d\TH:i:s', $data['due_date']);
    $dateErrors = DateTime::getLastErrors();
    if (!$due || ($dateErrors && ($dateErrors['warning_count'] || $dateErrors['error_count']))) {
        $errors[] = 'Geçerli bir son teslim tarihi girin.';
        $data['due_sql'] = null;
    } else {
        $data['due_sql'] = $due->format('Y-m-d H:i:s');
    }

    // Öğretmen ödevi mutlaka kendi dillerinden birine bağlar; dilsiz (herkese açık) ödev yalnızca admin içindir.
    if ($data['language_id'] === null) {
        if ($user['role'] !== 'admin') {
            $errors[] = 'Bir ders seç.';
        }
    } elseif (!$existing || (int) ($existing['language_id'] ?? 0) !== (int) $data['language_id']) {
        // Düzenlemede ödevin kendi dersi değişmiyorsa (atama sonradan kalkmış olsa da) yeniden yetki aranmaz
        denyUnless(canManageLanguage($pdo, $user, $data['language_id']));
    }
    if ($data['chapter_id'] !== null) {
        if (!$existing || (int) ($existing['chapter_id'] ?? 0) !== (int) $data['chapter_id']) {
            denyUnless(canManageChapter($pdo, $user, $data['chapter_id']));
        }
        $stmt = $pdo->prepare("SELECT language_id FROM chapters WHERE id = ?");
        $stmt->execute([$data['chapter_id']]);
        if ((int) $stmt->fetchColumn() !== (int) $data['language_id']) {
            $errors[] = 'Seçilen konu, seçilen derse ait değil.';
        }
    }

    return [$data, $errors];
}

/** Bir ödevin ekini ve tüm teslim dosyalarını diskten siler (satırlar silinmeden önce çağrılır). */
function deleteAssignmentFiles($pdo, array $assignment)
{
    $stmt = $pdo->prepare("SELECT file_path FROM assignment_submissions WHERE assignment_id = ? AND file_path IS NOT NULL");
    $stmt->execute([$assignment['id']]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $path) {
        delete_upload($path);
    }
    delete_upload($assignment['attachment_path'] ?? null);
}

/** Arayüz tarihi: "12 Ara 2026" ya da saatle "12 Ara 2026 14:30". */
function odevTarih($datetime, $withTime = true)
{
    static $aylar = [1 => 'Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    $ts = is_numeric($datetime) ? (int) $datetime : strtotime((string) $datetime);
    if (!$ts) {
        return '';
    }
    return (int) date('j', $ts) . ' ' . $aylar[(int) date('n', $ts)] . ' ' . date('Y', $ts) . ($withTime ? ' ' . date('H:i', $ts) : '');
}

/** Öğretmen tarafında teslim durumu: [etiket, etiketcik sınıfı]. */
function teslimDurumu(array $sub, $due_date)
{
    $late = submissionIsLate($sub['status'], $sub['submitted_at'], $due_date);
    if ($sub['status'] === 'graded') {
        return ['Notlandı' . ($late ? ' · geç teslim' : ''), 'etiketcik--firuze'];
    }
    return $late ? ['Not bekliyor · geç teslim', 'etiketcik--pirinc'] : ['Not bekliyor', 'etiketcik--kobalt'];
}
