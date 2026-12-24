<?php
// Ders editöründen görsel / video yükleme uç noktası (JSON döner). Sarmalayıcı dosyadan çağrılır.
if (!isset($panel, $user, $pdo)) {
    http_response_code(403);
    exit;
}

header('Content-Type: application/json; charset=utf-8');

$fail = function ($status, $message) {
    http_response_code($status);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $fail(405, 'Geçersiz istek.');
}
if (!csrf_check()) {
    $fail(403, 'Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
}
if (!isset($_FILES['file']) || !is_array($_FILES['file']) || is_array($_FILES['file']['name'])) {
    // post_max_size aşıldığında PHP $_FILES'ı boş bırakır
    $fail(400, 'Dosya seçilmedi ya da sunucunun izin verdiği boyutu aşıyor.');
}

$image_exts = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
$video_exts = ['mp4', 'webm'];
$ext = strtolower(pathinfo((string) $_FILES['file']['name'], PATHINFO_EXTENSION));

if (in_array($ext, $video_exts, true)) {
    $result = safe_upload($_FILES['file'], 'uploads/media', $video_exts, uploadLimitBytes(50 * 1048576), 'media');
} else {
    $result = safe_upload($_FILES['file'], 'uploads/media', $image_exts, 5 * 1048576, 'media');
}

if (!$result['ok']) {
    $fail(400, $result['error'] . ' (Görsel: JPG, PNG, GIF, WEBP · 5 MB; video: MP4, WEBM · 50 MB)');
}

// Yol proje köküne göredir; ders içeriği kökteki lesson.php içinde gösterilir
echo json_encode(['url' => $result['path']]);
