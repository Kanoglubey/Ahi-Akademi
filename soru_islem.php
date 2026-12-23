<?php
// Soru araçları için JSON uç noktası: kaydet, kayıttan çıkar, hata bildir.
// POST: action=kaydet|kaldir|bildir, question_id; bildirimde reason ve isteğe bağlı note.
require 'db.php';
require 'functions.php';
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function soru_islem_yanit(int $status, array $body)
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    soru_islem_yanit(405, ['ok' => false, 'error' => 'Bu adres yalnızca POST isteği kabul eder.']);
}
if (!isset($_SESSION['user_id'])) {
    soru_islem_yanit(401, ['ok' => false, 'error' => 'Oturumun kapanmış. Yeniden giriş yap.']);
}
if (!csrf_check()) {
    soru_islem_yanit(403, ['ok' => false, 'error' => 'Oturum doğrulanamadı. Sayfayı yenileyip yeniden dene.']);
}

$user_id = (int) $_SESSION['user_id'];
$action = (string) ($_POST['action'] ?? '');
$raw_id = $_POST['question_id'] ?? '';
$question_id = (is_string($raw_id) && ctype_digit($raw_id)) ? (int) $raw_id : 0;

if (!in_array($action, ['kaydet', 'kaldir', 'bildir'], true)) {
    soru_islem_yanit(400, ['ok' => false, 'error' => 'Geçersiz işlem.']);
}
if ($question_id < 1) {
    soru_islem_yanit(400, ['ok' => false, 'error' => 'Geçersiz soru.']);
}

try {
    // Kayıttan çıkarma yalnızca kullanıcının kendi satırını siler; soru silinmiş olsa da sorun çıkarmaz
    if ($action === 'kaldir') {
        $pdo->prepare("DELETE FROM saved_questions WHERE user_id = ? AND question_id = ?")->execute([$user_id, $question_id]);
        soru_islem_yanit(200, ['ok' => true, 'saved' => false, 'message' => 'Kayıttan çıkarıldı.']);
    }

    // Olmayan soru ile kullanıcının göremediği soru aynı yanıtı alır
    if (!canUseQuestion($pdo, $user_id, $question_id)) {
        soru_islem_yanit(404, ['ok' => false, 'error' => 'Soru bulunamadı.']);
    }

    if ($action === 'kaydet') {
        $stmt = $pdo->prepare("SELECT 1 FROM saved_questions WHERE user_id = ? AND question_id = ?");
        $stmt->execute([$user_id, $question_id]);
        if (!$stmt->fetchColumn() && getSavedQuestionCount($pdo, $user_id) >= SAVED_QUESTION_LIMIT) {
            soru_islem_yanit(409, ['ok' => false, 'error' => 'En çok ' . SAVED_QUESTION_LIMIT . ' soru kaydedebilirsin. Yer açmak için bazılarını kayıttan çıkar.']);
        }
        $pdo->prepare("INSERT IGNORE INTO saved_questions (user_id, question_id) VALUES (?, ?)")->execute([$user_id, $question_id]);
        soru_islem_yanit(200, ['ok' => true, 'saved' => true, 'message' => 'Soru kaydedildi.']);
    }

    // bildir
    $reason = (string) ($_POST['reason'] ?? '');
    if (!isset(questionReportReasons()[$reason])) {
        soru_islem_yanit(422, ['ok' => false, 'error' => 'Bir neden seç.']);
    }
    $note = is_string($_POST['note'] ?? null) ? trim(str_replace("\r\n", "\n", $_POST['note'])) : '';
    if (mb_strlen($note) > 500) {
        soru_islem_yanit(422, ['ok' => false, 'error' => 'Not en çok 500 karakter olabilir.']);
    }

    $stmt = $pdo->prepare("SELECT 1 FROM question_reports WHERE user_id = ? AND question_id = ? AND status = 'acik' LIMIT 1");
    $stmt->execute([$user_id, $question_id]);
    if ($stmt->fetchColumn()) {
        soru_islem_yanit(409, ['ok' => false, 'reported' => true, 'error' => 'Bu soru için açık bir bildirimin var. İncelendiğinde yeniden bildirebilirsin.']);
    }
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM question_reports WHERE user_id = ? AND created_at >= CURDATE()");
    $stmt->execute([$user_id]);
    if ((int) $stmt->fetchColumn() >= REPORT_DAILY_LIMIT) {
        soru_islem_yanit(429, ['ok' => false, 'error' => 'Bugün en çok ' . REPORT_DAILY_LIMIT . ' bildirim gönderebilirsin. Yarın yeniden dene.']);
    }
    $pdo->prepare("INSERT INTO question_reports (question_id, user_id, reason, note) VALUES (?, ?, ?, ?)")
        ->execute([$question_id, $user_id, $reason, $note === '' ? null : $note]);
    soru_islem_yanit(200, ['ok' => true, 'reported' => true, 'message' => 'Bildirimin alındı.']);
} catch (PDOException $e) {
    error_log('Soru işlemi hatası: ' . $e->getMessage());
    soru_islem_yanit(500, ['ok' => false, 'error' => 'İşlem yapılamadı. Biraz sonra yeniden dene.']);
}
