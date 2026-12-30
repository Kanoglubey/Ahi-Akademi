<?php
// Admin ve öğretmen panellerinin ortak yardımcıları. Tek başına çağrılmaz.
if (!defined('APP_ROOT')) {
    http_response_code(403);
    exit;
}

// Panel sayfalarının hangi alanda (admin / teacher) çalıştığını tarif eder.
// Sarmalayıcı dosyalar bunu $panel olarak tanımlar; bağlantılar çalışan klasöre göredir.
function panel_context($area)
{
    $areas = [
        'admin' => [
            'area' => 'admin',
            'chapters' => 'admin_chapters.php',
            'chapter_edit' => 'edit_chapter.php',
            'questions' => 'admin_questions.php',
            'question_edit' => 'edit_question.php',
            'grades' => 'ogrenci_notlari.php',
            'student_detail' => 'ogrenci_detay.php',
            'upload_media' => 'upload_media.php',
        ],
        'teacher' => [
            'area' => 'teacher',
            'chapters' => 'courses.php',
            'chapter_edit' => 'edit_course.php',
            'questions' => 'questions.php',
            'question_edit' => 'edit_question.php',
            'grades' => 'grades.php',
            'student_detail' => 'student_detail.php',
            'upload_media' => 'upload_media.php',
        ],
    ];
    return $areas[$area];
}

// Panel betiği etiketi (dosya proje köküne göre verilir; değişince tarayıcı önbelleği yenilenir).
function panel_script($file)
{
    return '<script src="' . e(app_path($file)) . '?v=' . (int) @filemtime(APP_ROOT . '/' . $file) . '" defer></script>' . "\n";
}

// ---- Tek seferlik mesajlar (PRG sonrası gösterilir) ----
function panel_flash($type, $message)
{
    $_SESSION['panel_flash'] = ['type' => $type === 'error' ? 'error' : 'success', 'message' => (string) $message];
}

function panel_redirect($url, $type = null, $message = null)
{
    if ($type !== null) {
        panel_flash($type, $message);
    }
    header('Location: ' . $url);
    exit;
}

// Bekleyen mesajı sayfa başlığının altında gösterilecek uyarı kutusu olarak basar.
function panel_flash_render()
{
    if (empty($_SESSION['panel_flash'])) {
        return '';
    }
    $f = $_SESSION['panel_flash'];
    unset($_SESSION['panel_flash']);
    $error = $f['type'] === 'error';
    return '<div class="uyari uyari--' . ($error ? 'hata' : 'basari') . '" role="' . ($error ? 'alert' : 'status') . '">'
        . '<i class="fa-solid ' . ($error ? 'fa-circle-exclamation' : 'fa-circle-check') . '" aria-hidden="true"></i>'
        . '<span>' . e($f['message']) . '</span></div>';
}

// Stil içine yazılacak renkler yalnızca #hex biçiminde kabul edilir.
function panel_color($value, $default = '#3b82f6')
{
    return is_string($value) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $value) ? $value : $default;
}

// class="" içine yazılacak ikon sınıfları (fa-solid fa-landmark ...)
function panel_icon_class($value, $default = 'fa-solid fa-book')
{
    $value = trim((string) $value);
    return preg_match('/^[a-zA-Z0-9 _-]{1,50}$/', $value) ? $value : $default;
}

function panel_post_str($key, $max = null)
{
    $v = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
    return $max !== null ? mb_substr($v, 0, $max) : $v;
}

// Kullanıcının yönetebildiği dersler (languages kaydı; admin: hepsi).
function panel_languages($pdo, array $user)
{
    $ids = manageableLanguageIds($pdo, $user);
    if ($ids === null) {
        return $pdo->query("SELECT * FROM languages ORDER BY list_order ASC, id ASC")->fetchAll();
    }
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT * FROM languages WHERE id IN ($in) ORDER BY list_order ASC, id ASC");
    $stmt->execute($ids);
    return $stmt->fetchAll();
}

// Kullanıcının yönetebildiği konular (chapters kaydı), ders adıyla birlikte.
function panel_chapters($pdo, array $user)
{
    $ids = manageableLanguageIds($pdo, $user);
    $sql = "SELECT c.*, l.name AS lang_name, l.color_primary FROM chapters c JOIN languages l ON c.language_id = l.id";
    if ($ids === null) {
        return $pdo->query($sql . " ORDER BY l.list_order, l.id, c.list_order ASC, c.id ASC")->fetchAll();
    }
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare($sql . " WHERE l.id IN ($in) ORDER BY l.list_order, l.id, c.list_order ASC, c.id ASC");
    $stmt->execute($ids);
    return $stmt->fetchAll();
}

// Sıra numarasına göre artan XP: 10, 15, 20...
function panel_chapter_xp($order)
{
    return (max(1, (int) $order) - 1) * 5 + 10;
}

// Türkçe karakterleri sadeleştirip URL'ye uygun kısa ad üretir.
function panel_slugify($name)
{
    $map = [
        'ç' => 'c', 'Ç' => 'c', 'ğ' => 'g', 'Ğ' => 'g', 'ı' => 'i', 'I' => 'i', 'İ' => 'i',
        'ö' => 'o', 'Ö' => 'o', 'ş' => 's', 'Ş' => 's', 'ü' => 'u', 'Ü' => 'u',
        '+' => '-plus', '#' => '-sharp',
    ];
    $slug = strtolower(strtr((string) $name, $map));
    $slug = trim(preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
    return $slug !== '' ? $slug : 'ders';
}

// Aynı kısa ad varsa sonuna -2, -3... ekler.
function panel_unique_language_slug($pdo, $name)
{
    $base = mb_substr(panel_slugify($name), 0, 45);
    $slug = $base;
    $check = $pdo->prepare("SELECT COUNT(*) FROM languages WHERE slug = ?");
    for ($i = 2; ; $i++) {
        $check->execute([$slug]);
        if (!$check->fetchColumn()) {
            return $slug;
        }
        $slug = $base . '-' . $i;
    }
}

// Bir dile / derse bağlı soru görsellerini diskten siler (satırlar FK ile silinmeden önce çağrılır).
function panel_delete_question_images($pdo, $column, $id)
{
    $sql = $column === 'language_id'
        ? "SELECT q.image_url FROM questions q JOIN chapters c ON q.chapter_id = c.id WHERE c.language_id = ? AND q.image_url IS NOT NULL"
        : "SELECT image_url FROM questions WHERE chapter_id = ? AND image_url IS NOT NULL";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([(int) $id]);
    foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $path) {
        delete_upload($path);
    }
}

// Soru formundan gelen alanları doğrular. Hata varsa mesaj, yoksa temiz veri döner.
function panel_question_input()
{
    $data = [
        'chapter_id' => (int) ($_POST['chapter_id'] ?? 0),
        'question_text' => panel_post_str('question_text'),
        'code_snippet' => isset($_POST['code_snippet']) && is_string($_POST['code_snippet']) && trim($_POST['code_snippet']) !== '' ? $_POST['code_snippet'] : null,
        'correct_option' => strtolower(panel_post_str('correct_option')),
        // Soru tarzı: konu testi sorusu ya da ÖSYM tarzı denemelerden birinin sorusu
        'style' => isset(QUESTION_STYLES[panel_post_str('style')]) ? panel_post_str('style') : 'konu',
    ];
    if (panel_post_str('style') !== '' && !isset(QUESTION_STYLES[panel_post_str('style')])) {
        return ['error' => 'Soru tarzını listeden seç.'];
    }
    foreach (['a', 'b', 'c', 'd'] as $o) {
        $data['option_' . $o] = panel_post_str('option_' . $o);
        if ($data['option_' . $o] === '' || mb_strlen($data['option_' . $o]) > 255) {
            return ['error' => strtoupper($o) . ' şıkkı boş olamaz ve en fazla 255 karakter olabilir.'];
        }
    }
    // E şıkkı isteğe bağlıdır; boşsa NULL saklanır
    $e = panel_post_str('option_e');
    if (mb_strlen($e) > 255) {
        return ['error' => 'E şıkkı en fazla 255 karakter olabilir.'];
    }
    $data['option_e'] = $e !== '' ? $e : null;
    // Çözüm isteğe bağlıdır; boşsa NULL saklanır
    $explanation = panel_post_str('explanation');
    if (mb_strlen($explanation) > 4000) {
        return ['error' => 'Çözüm en fazla 4000 karakter olabilir.'];
    }
    $data['explanation'] = $explanation !== '' ? $explanation : null;
    if ($data['chapter_id'] <= 0) {
        return ['error' => 'Sorunun ekleneceği konuyu seç.'];
    }
    if ($data['question_text'] === '') {
        return ['error' => 'Soru metni boş olamaz.'];
    }
    if (!in_array($data['correct_option'], ['a', 'b', 'c', 'd', 'e'], true)) {
        return ['error' => 'Doğru cevap A, B, C, D ya da E olmalı.'];
    }
    if ($data['correct_option'] === 'e' && $data['option_e'] === null) {
        return ['error' => 'Doğru cevap E seçildi ama E şıkkı boş. E şıkkını yaz ya da başka bir şık seç.'];
    }
    return ['data' => $data];
}

// Soru görseli yüklemesi. Dosya seçilmediyse ['path' => null] döner.
function panel_question_image_upload()
{
    $file = $_FILES['question_image'] ?? null;
    if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return ['path' => null];
    }
    $res = safe_upload($file, 'uploads/questions', ['jpg', 'jpeg', 'png', 'gif', 'webp'], 5 * 1048576, 'q');
    return $res['ok'] ? ['path' => $res['path']] : ['error' => 'Görsel: ' . $res['error']];
}

// CSV hücresi: formül olarak yorumlanabilecek değerlerin başına tek tırnak konur.
function panel_csv_cell($value)
{
    $value = (string) $value;
    return ($value !== '' && strpbrk($value[0], '=+-@') !== false && !is_numeric($value)) ? "'" . $value : $value;
}

// Puanın durumu: [css eki, metin]. Geçme sınırı PASS_SCORE.
function panel_score_status($score)
{
    return $score >= PASS_SCORE ? ['gecti', 'Geçti'] : ['kaldi', 'Kaldı'];
}

// Rol etiketi: [metin, etiketcik sınıfı]
function panel_role_label($role)
{
    if ($role === 'admin') return ['Yönetici', 'etiketcik etiketcik--pirinc'];
    if ($role === 'teacher') return ['Öğretmen', 'etiketcik etiketcik--kobalt'];
    return ['Öğrenci', 'etiketcik'];
}

// Tarih: 12 Ara 2026 (saatle: 12 Ara 2026 14:30)
function panel_date($dateString, $withTime = false)
{
    if (!$dateString) return '—';
    $ts = strtotime($dateString);
    $months = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];
    return (int) date('j', $ts) . ' ' . $months[(int) date('n', $ts) - 1] . ' ' . date('Y', $ts) . ($withTime ? ' ' . date('H:i', $ts) : '');
}

function panel_time_ago($dateString)
{
    if (!$dateString) return 'Hiç giriş yapmadı';
    $diff = time() - strtotime($dateString);
    if ($diff < 60) return 'az önce';
    if ($diff < 3600) return floor($diff / 60) . ' dk önce';
    if ($diff < 86400) return floor($diff / 3600) . ' saat önce';
    return floor($diff / 86400) . ' gün önce';
}
