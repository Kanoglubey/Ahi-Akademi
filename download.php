<?php
// Ödev eklerini ve teslim dosyalarını yetki kontrolünden geçirerek indirir.
// uploads/assignments klasörü doğrudan adresle açılamaz.
require 'db.php';
require 'functions.php';
require 'assignment_access.php';
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: ' . app_path('login.php'));
    exit;
}
$stmt = $pdo->prepare("SELECT id, role, username FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$user = $stmt->fetch();
if (!$user) {
    header('Location: ' . app_path('login.php'));
    exit;
}

$type = $_GET['type'] ?? '';
$id = (int) ($_GET['id'] ?? 0);
$path = null;
$downloadName = 'dosya';

if ($type === 'attachment' && $id > 0) {
    $stmt = $pdo->prepare("SELECT id, teacher_id, attachment_path FROM assignments WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $allowed = $user['role'] === 'admin'
            || ($user['role'] === 'teacher' && (int) $row['teacher_id'] === (int) $user['id'])
            || ($user['role'] === 'student' && studentAssignment($pdo, $user['id'], $id) !== null);
        denyUnless($allowed);
        $path = $row['attachment_path'];
        $downloadName = 'odev-' . $row['id'] . '-ek';
    }
} elseif ($type === 'submission' && $id > 0) {
    $stmt = $pdo->prepare("
        SELECT s.id, s.student_id, s.file_path, s.assignment_id, a.teacher_id, u.username
        FROM assignment_submissions s
        JOIN assignments a ON a.id = s.assignment_id
        JOIN users u ON u.id = s.student_id
        WHERE s.id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if ($row) {
        $allowed = $user['role'] === 'admin'
            || (int) $row['student_id'] === (int) $user['id']
            || ($user['role'] === 'teacher' && (int) $row['teacher_id'] === (int) $user['id']);
        denyUnless($allowed);
        $path = $row['file_path'];
        $safeUser = preg_replace('/[^A-Za-z0-9_-]+/', '_', $row['username']) ?: 'ogrenci';
        $downloadName = 'odev-' . $row['assignment_id'] . '-' . $safeUser;
    }
} else {
    http_response_code(400);
    exit('Geçersiz istek.');
}

// Yol yalnızca veritabanından gelir; yine de uploads/assignments dışına çıkamaz.
$base = realpath(APP_ROOT . '/' . ASSIGNMENT_UPLOAD_DIR);
$real = $path ? realpath(APP_ROOT . '/' . ltrim($path, '/')) : false;
if (!$base || !$real || strpos($real, $base . DIRECTORY_SEPARATOR) !== 0 || !is_file($real)) {
    http_response_code(404);
    exit('Dosya bulunamadı.');
}

$ext = strtolower(pathinfo($real, PATHINFO_EXTENSION));
if (preg_match('/^[a-z0-9]{1,10}$/', $ext)) {
    $downloadName .= '.' . $ext;
}

// Oturum kilidini bırak: büyük dosya inerken diğer sayfalar beklemesin.
session_write_close();
while (ob_get_level() > 0) {
    ob_end_clean();
}
header('Content-Type: application/octet-stream');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('X-Content-Type-Options: nosniff');
header('Content-Length: ' . filesize($real));
header('Cache-Control: private, no-store');
readfile($real);
exit;
