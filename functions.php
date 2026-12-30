<?php
// functions.php
require_once __DIR__ . '/config.php';

// =========================================
// 0. ORTAK YARDIMCILAR
// =========================================

// HTML çıktısı için kaçış. Veritabanından ya da kullanıcıdan gelen her değer bununla yazılır.
function e($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

// Proje köküne göre verilen yolu, çalışan sayfanın bulunduğu klasörden bağımsız bir web yoluna çevirir.
// Örn. admin/users.php içinde app_path('uploads/a.png') => '/python_proje/uploads/a.png'
function app_path($path = '')
{
    static $base = null;
    if ($base === null) {
        $scriptDir = str_replace('\\', '/', dirname(realpath($_SERVER['SCRIPT_FILENAME'] ?? __FILE__)));
        $root = str_replace('\\', '/', realpath(APP_ROOT));
        $sub = ltrim(substr($scriptDir, strlen($root)), '/');
        $webDir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
        if ($sub !== '' && substr($webDir, -strlen($sub)) === $sub) {
            $webDir = rtrim(substr($webDir, 0, -strlen($sub)), '/');
        }
        $base = $webDir;
    }
    return $base . '/' . ltrim($path, '/');
}

// ---- CSRF ----
// Her oturum için tek bir belirteç üretilir. Durum değiştiren her istek (POST formu,
// silme bağlantısı, AJAX yüklemesi) bu belirteci taşımak zorundadır.
function csrf_token()
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

// <form> içine konacak gizli alan
function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . csrf_token() . '">';
}

// Belirteç doğru mu? POST alanı, URL parametresi ya da X-CSRF-Token başlığı kabul edilir.
function csrf_check()
{
    $sent = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

// Oturumdan bağımsız hız sınırı. $max kez / $window saniye aşılmışsa false döner (kayıt eklemez);
// aşılmamışsa bu isteği kaydeder ve true döner. $subject: IP, e-posta gibi sınırlanan şey.
function rateLimitAllow($pdo, $bucket, $subject, $max, $window)
{
    $subject = mb_substr(mb_strtolower((string) $subject), 0, 190);
    try {
        if (random_int(1, 50) === 1) {
            $pdo->exec('DELETE FROM rate_limits WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
        }
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM rate_limits WHERE bucket = ? AND subject = ? AND created_at > DATE_SUB(NOW(), INTERVAL ? SECOND)');
        $stmt->execute([$bucket, $subject, (int) $window]);
        if ((int) $stmt->fetchColumn() >= $max) {
            return false;
        }
        $pdo->prepare('INSERT INTO rate_limits (bucket, subject) VALUES (?, ?)')->execute([$bucket, $subject]);
    } catch (PDOException $e) {
        error_log('Hız sınırı kaydı yazılamadı: ' . $e->getMessage());
    }
    return true;
}

// Belirteç yanlışsa isteği 403 ile keser.
function csrf_verify()
{
    if (postTooLarge()) {
        http_response_code(413);
        exit('Gönderdiğin dosya sunucunun kabul ettiği boyuttan büyük. Geri dönüp daha küçük bir dosya seç.');
    }
    if (!csrf_check()) {
        http_response_code(403);
        exit('Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
    }
}

// Gövde sunucu sınırını (post_max_size) aşınca PHP $_POST ve $_FILES'ı boş bırakır.
function postTooLarge()
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && !$_POST && !$_FILES
        && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0;
}

// php.ini boyut değerini ("48M", "1G") bayta çevirir.
function iniBytes($key)
{
    $raw = trim((string) ini_get($key));
    $n = (float) $raw;
    switch (strtolower(substr($raw, -1))) {
        case 'g': $n *= 1024;
        case 'm': $n *= 1024;
        case 'k': $n *= 1024;
    }
    return (int) $n;
}

// İstenen yükleme sınırını sunucunun gerçekten kabul ettiği boyuta indirir.
function uploadLimitBytes($wanted)
{
    $limits = array_filter([(int) $wanted, iniBytes('upload_max_filesize'), iniBytes('post_max_size')], fn($v) => $v > 0);
    return min($limits);
}

// Öğretmenin/yöneticinin yazdığı konu anlatımı HTML'ini izinli etiket ve özniteliklere indirger.
// Betik, olay öznitelikleri (onerror…), javascript: adresleri ve YouTube dışı iframe atılır.
function sanitizeContentHtml($html)
{
    $html = (string) $html;
    if (trim($html) === '' || !class_exists('DOMDocument')) {
        return class_exists('DOMDocument') ? $html : strip_tags($html, '<p><br><h2><h3><h4><strong><em><ul><ol><li><table><thead><tbody><tr><th><td><sup><sub>');
    }
    static $allowed = null, $drop = null;
    if ($allowed === null) {
        $plain = ['p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'strong', 'b', 'em', 'i', 'u', 's', 'mark', 'small', 'sub', 'sup',
            'ul', 'li', 'blockquote', 'pre', 'code', 'div', 'span', 'table', 'thead', 'tbody', 'tfoot', 'tr', 'caption',
            'figure', 'figcaption', 'details', 'summary', 'dl', 'dt', 'dd'];
        $allowed = array_fill_keys($plain, []) + [
            'ol' => ['start', 'type'],
            'a' => ['href', 'target', 'rel'],
            'img' => ['src', 'alt', 'width', 'height', 'loading'],
            'td' => ['colspan', 'rowspan'],
            'th' => ['colspan', 'rowspan', 'scope'],
            'iframe' => ['src', 'allow', 'allowfullscreen', 'frameborder', 'width', 'height', 'loading'],
            'video' => ['src', 'controls', 'poster', 'width', 'height', 'preload', 'playsinline', 'muted', 'loop'],
            'source' => ['src', 'type'],
        ];
        $drop = array_flip(['script', 'style', 'object', 'embed', 'applet', 'form', 'input', 'button', 'textarea', 'select', 'option',
            'link', 'meta', 'base', 'svg', 'math', 'template', 'noscript', 'frame', 'frameset', 'title', 'head']);
    }
    $safe_url = function ($url, $link) {
        $url = trim(preg_replace('/[\x00-\x20\x7F]+/', '', (string) $url));
        if ($url === '') {
            return null;
        }
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $url, $m)) {
            $scheme = strtolower($m[1]);
            $ok = $link ? ['http', 'https', 'mailto', 'tel'] : ['http', 'https'];
            return in_array($scheme, $ok, true) ? $url : null;
        }
        return strncmp($url, '//', 2) === 0 ? 'https:' . $url : $url;
    };

    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadHTML('<html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body><div data-ahi-kok="1">' . $html . '</div></body></html>');
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    $body = $doc->getElementsByTagName('body')->item(0);
    if (!$body) {
        return '';
    }

    $walk = function (DOMNode $parent) use (&$walk, $allowed, $drop, $safe_url) {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof DOMText) {
                continue;
            }
            if (!($node instanceof DOMElement)) {
                $parent->removeChild($node); // yorum, işlem yönergesi, CDATA
                continue;
            }
            $tag = strtolower($node->nodeName);
            if (isset($drop[$tag])) {
                $parent->removeChild($node);
                continue;
            }
            $walk($node);
            if (!isset($allowed[$tag])) {
                // Tanınmayan etiket atılır, içindeki metin kalır
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }
            foreach (iterator_to_array($node->attributes) as $attr) {
                $name = strtolower($attr->nodeName);
                if (!in_array($name, $allowed[$tag], true) && !in_array($name, ['class', 'title', 'lang', 'dir'], true)) {
                    $node->removeAttributeNode($attr);
                    continue;
                }
                if (in_array($name, ['href', 'src', 'poster'], true)) {
                    $url = $safe_url($attr->value, $name === 'href');
                    if ($url === null) {
                        $node->removeAttributeNode($attr);
                    } else {
                        $node->setAttribute($attr->nodeName, $url);
                    }
                }
            }
            if ($tag === 'iframe' && !preg_match('~^https://www\.youtube(-nocookie)?\.com/embed/[\w\-]{5,20}(\?[\w=&;\-]*)?$~', $node->getAttribute('src'))) {
                $parent->removeChild($node);
                continue;
            }
            if ($tag === 'img' && $node->getAttribute('src') === '') {
                $parent->removeChild($node);
                continue;
            }
            if ($tag === 'a' && $node->getAttribute('target') !== '') {
                $node->setAttribute('target', '_blank');
                $node->setAttribute('rel', 'noopener noreferrer');
            }
        }
    };
    $root = $body->firstChild; // sarmalayıcı div; dengesiz </div> varsa içerik gövdeye taşabilir
    $walk($body);

    $out = '';
    foreach ($body->childNodes as $child) {
        if ($child === $root) {
            foreach ($child->childNodes as $inner) {
                $out .= $doc->saveHTML($inner);
            }
        } else {
            $out .= $doc->saveHTML($child);
        }
    }
    return trim(str_replace('</source>', '', $out));
}

// Silinecek kullanıcının diskteki dosyaları: ödev ekleri, teslim dosyaları, profil fotoğrafı.
// Satırlar FK ile silindiği için bu, DELETE FROM users'tan ÖNCE çağrılır.
function deleteUserUploads($pdo, array $user)
{
    $files = $pdo->prepare("
        SELECT attachment_path AS f FROM assignments WHERE teacher_id = :id AND attachment_path IS NOT NULL
        UNION ALL
        SELECT s.file_path FROM assignment_submissions s JOIN assignments a ON s.assignment_id = a.id
            WHERE (s.student_id = :id2 OR a.teacher_id = :id3) AND s.file_path IS NOT NULL");
    $files->execute(['id' => $user['id'], 'id2' => $user['id'], 'id3' => $user['id']]);
    foreach ($files->fetchAll(PDO::FETCH_COLUMN) as $f) {
        delete_upload($f);
    }
    if (!empty($user['avatar']) && basename($user['avatar']) !== 'default.png') {
        delete_upload($user['avatar']);
    }
}

// ---- Güvenli dosya yükleme ----
// Uzantı beyaz listesi + dosyanın gerçek içeriğine (MIME) bakar, rastgele bir adla kaydeder.
// $destDir proje köküne göredir (örn. 'uploads/media'). Dönen 'path' de köke göredir.
function safe_upload(array $file, $destDir, array $allowedExts, $maxBytes, $prefix = 'f')
{
    static $mimeByExt = [
        'jpg' => ['image/jpeg'], 'jpeg' => ['image/jpeg'], 'png' => ['image/png'],
        'gif' => ['image/gif'], 'webp' => ['image/webp'],
        'mp4' => ['video/mp4'], 'webm' => ['video/webm'], 'ogg' => ['video/ogg', 'audio/ogg', 'application/ogg'],
        'pdf' => ['application/pdf'],
        'zip' => ['application/zip', 'application/x-zip-compressed'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'],
    ];

    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        return ['ok' => false, 'error' => 'Dosya yüklenemedi.'];
    }
    if ($file['size'] > $maxBytes) {
        return ['ok' => false, 'error' => 'Dosya çok büyük (en fazla ' . round($maxBytes / 1048576, 1) . ' MB).'];
    }
    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if ($ext === '' || !in_array($ext, $allowedExts, true)) {
        return ['ok' => false, 'error' => 'Bu dosya türüne izin verilmiyor.'];
    }
    // İçeriği bilinen türlerde (görsel, video, pdf, zip) gerçek MIME uzantıyla uyuşmalı.
    // Kaynak kod / metin uzantılarında (py, php, txt...) içerik denetimi anlamsız; onlar
    // yalnızca betik çalıştırmanın kapalı olduğu klasörlere yüklenir.
    if (isset($mimeByExt[$ext])) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, $mimeByExt[$ext], true)) {
            return ['ok' => false, 'error' => 'Dosya içeriği uzantısıyla uyuşmuyor.'];
        }
    }

    $absDir = APP_ROOT . '/' . trim($destDir, '/');
    if (!is_dir($absDir) && !mkdir($absDir, 0755, true)) {
        return ['ok' => false, 'error' => 'Yükleme klasörü oluşturulamadı.'];
    }
    $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $absDir . '/' . $name)) {
        return ['ok' => false, 'error' => 'Dosya kaydedilemedi.'];
    }
    return ['ok' => true, 'path' => trim($destDir, '/') . '/' . $name, 'name' => $name, 'ext' => $ext];
}

// Veritabanındaki göreli yola bakarak yüklenmiş bir dosyayı siler; uploads/ dışına çıkamaz.
function delete_upload($relativePath)
{
    if (empty($relativePath)) {
        return;
    }
    $uploads = realpath(APP_ROOT . '/uploads');
    $target = realpath(APP_ROOT . '/' . ltrim($relativePath, '/'));
    if ($uploads && $target && strpos($target, $uploads . DIRECTORY_SEPARATOR) === 0 && is_file($target)) {
        unlink($target);
    }
}

// 1. Profil Resmi Getir
// Avatar yolu veritabanında proje köküne göre tutulur (uploads/...). Alt klasörlerdeki
// sayfalardan (admin/, teacher/) çağrıldığında da doğru adresi döndürür.
function getAvatar($path, $username = 'User')
{
    if (!empty($path) && $path !== 'default.png' && is_file(APP_ROOT . '/' . ltrim($path, '/'))) {
        return e(app_path($path));
    }

    // Fotoğraf yoksa baş harfli avatar sayfanın içinde üretilir; kullanıcı adı dış servise gönderilmez.
    $words = preg_split('/[\s._-]+/u', trim((string) $username), -1, PREG_SPLIT_NO_EMPTY) ?: ['?'];
    $initials = count($words) > 1
        ? mb_substr($words[0], 0, 1) . mb_substr($words[count($words) - 1], 0, 1)
        : mb_substr($words[0], 0, 2);
    $initials = mb_strtoupper(str_replace(['i', 'ı'], ['İ', 'I'], $initials), 'UTF-8');
    $colors = ['#0071E3', '#248A3D', '#A85400', '#5E5CE6', '#C93400', '#0A7EA4', '#BF4080', '#6E6E73'];
    $color = $colors[abs(crc32((string) $username)) % count($colors)];
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 128 128"><rect width="128" height="128" fill="' . $color . '"/>'
        . '<text x="64" y="66" font-family="-apple-system,BlinkMacSystemFont,Inter,Segoe UI,sans-serif" font-size="52" font-weight="600" fill="#fff" text-anchor="middle" dominant-baseline="central">'
        . htmlspecialchars($initials, ENT_QUOTES | ENT_XML1, 'UTF-8') . '</text></svg>';
    return 'data:image/svg+xml,' . rawurlencode($svg);
}

// Eski fonksiyonları koruyoruz
function getUserImage($path)
{
    return getAvatar($path);
}

// 2. Bildirim Ekleme (Title ve URL desteği eklendi)
function addNotification($pdo, $user_id, $type, $message, $title = '', $target_url = '')
{
    // Varsayılan Başlıklar
    if (empty($title)) {
        if ($type == 'badge')
            $title = 'Yeni Rozet!';
        elseif ($type == 'friend_request')
            $title = 'Arkadaşlık İsteği';
        elseif ($type == 'friend_accept')
            $title = 'Arkadaşın Oldu';
        elseif ($type == 'poke')
            $title = 'Dürtüldün!';
        elseif ($type == 'motivation')
            $title = 'Günlük Motivasyon';
        elseif ($type == 'assignment')
            $title = 'Yeni Ödev!';
        elseif ($type == 'submission')
            $title = 'Yeni Teslim!';
        elseif ($type == 'grade')
            $title = 'Ödev Notlandırıldı!';
        elseif ($type == 'system')
            $title = 'Sistem Duyurusu';
        else
            $title = 'Bildirim';
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO notifications (user_id, type, title, message, target_url) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$user_id, $type, $title, $message, $target_url]);
        return true;
    } catch (PDOException $e) {
        return false;
    }
}

// 3. Okunmamış Bildirim Sayısı
function getUnreadCount($pdo, $user_id)
{
    if (!$pdo || !$user_id)
        return 0;
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0");
        $stmt->execute([$user_id]);
        return $stmt->fetchColumn();
    } catch (PDOException $e) {
        return 0;
    }
}

// Bir bölümün "tamamlandı" sayılması için gereken en düşük sınav puanı (%).
// Kilitler, ilerleme yüzdeleri, rozetler ve takvim hep bu değeri kullanır.
const PASS_SCORE = 70;

// 4. Mertebe (XP = users.score). Tüm sayfalar bu tek merdiveni kullanır.
// [alt sınır, ad, renk] — renkler ahi.css paletinden
const RANK_LADDER = [
    [0, 'Çırak', '#6E6E73'],
    [100, 'Kalfa', '#0071E3'],
    [500, 'Usta', '#248A3D'],
    [1500, 'Ahi', '#A85400'],
];

function getRank($score)
{
    $score = (int) $score;
    $rank = RANK_LADDER[0];
    foreach (RANK_LADDER as $step) {
        if ($score >= $step[0]) {
            $rank = $step;
        }
    }
    return [$rank[1], $rank[2]];
}

// Bir sonraki mertebeye ilerleme: ['rank', 'next', 'next_at', 'percent']
function getRankProgress($score)
{
    $score = max(0, (int) $score);
    $index = 0;
    foreach (RANK_LADDER as $i => $step) {
        if ($score >= $step[0]) {
            $index = $i;
        }
    }
    $current = RANK_LADDER[$index];
    $next = RANK_LADDER[$index + 1] ?? null;
    if ($next === null) {
        return ['rank' => $current[1], 'next' => null, 'next_at' => null, 'percent' => 100];
    }
    $percent = (int) floor(($score - $current[0]) / ($next[0] - $current[0]) * 100);
    return ['rank' => $current[1], 'next' => $next[1], 'next_at' => $next[0], 'percent' => max(0, min(100, $percent))];
}

// Renk değeri style/CSS içine yazılmadan önce doğrulanır.
function safe_color($color, $default = '#3b82f6')
{
    return (is_string($color) && preg_match('/^#[0-9a-fA-F]{3,8}$/', $color)) ? $color : $default;
}

// Kullanıcının toplam XP'si
function getUserXp($pdo, $user_id)
{
    $stmt = $pdo->prepare("SELECT COALESCE(score, 0) FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    return (int) $stmt->fetchColumn();
}

// Kullanıcının geçtiği (PASS_SCORE ve üzeri) bölüm sayısı
function getPassedChapterCount($pdo, $user_id)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM user_progress WHERE user_id = ? AND score >= ?");
    $stmt->execute([$user_id, PASS_SCORE]);
    return (int) $stmt->fetchColumn();
}

// =========================================
// 5. ROZET SİSTEMİ
// =========================================

// Kullanıcının bir rozeti var mı?
function hasBadge($pdo, $user_id, $badge_slug)
{
    try {
        $stmt = $pdo->prepare("
            SELECT ub.id FROM user_badges ub 
            JOIN badges b ON ub.badge_id = b.id 
            WHERE ub.user_id = ? AND b.slug = ?
        ");
        $stmt->execute([$user_id, $badge_slug]);
        return $stmt->fetch() !== false;
    } catch (PDOException $e) {
        return false;
    }
}

// Rozet ver. Aynı rozet iki kez verilemez: user_badges üzerindeki benzersiz anahtara
// güvenilir ve XP yalnızca satır gerçekten eklendiyse yazılır.
function awardBadge($pdo, $user_id, $badge_slug)
{
    try {
        $stmt = $pdo->prepare("SELECT id, xp_reward, name FROM badges WHERE slug = ?");
        $stmt->execute([$badge_slug]);
        $badge = $stmt->fetch();

        if (!$badge)
            return false;

        $stmt = $pdo->prepare("INSERT IGNORE INTO user_badges (user_id, badge_id) VALUES (?, ?)");
        $stmt->execute([$user_id, $badge['id']]);
        if ($stmt->rowCount() !== 1) {
            return false;
        }

        $xp = (int) ($badge['xp_reward'] ?? 0);
        if ($xp > 0) {
            $pdo->prepare("UPDATE users SET score = COALESCE(score, 0) + ? WHERE id = ?")
                ->execute([$xp, $user_id]);
        }

        addNotification($pdo, $user_id, 'badge', 'Yeni rozet kazandın: ' . $badge['name'] . ' (+' . $xp . ' XP)', 'Yeni rozet', 'badges.php');

        // Rozetin verdiği XP bir XP eşiğini geçirmiş olabilir (XP rozetlerinin kendisi için yeniden bakılmaz)
        if ($xp > 0 && !in_array($badge_slug, ['yuz_xp', 'besyuz_xp'], true)) {
            checkXpBadges($pdo, $user_id);
        }

        return true;
    } catch (PDOException $e) {
        return false;
    }
}

// Kullanıcının tüm rozetlerini getir
function getUserBadges($pdo, $user_id)
{
    try {
        $stmt = $pdo->prepare("
            SELECT b.*, ub.earned_at 
            FROM user_badges ub
            JOIN badges b ON ub.badge_id = b.id
            WHERE ub.user_id = ?
            ORDER BY ub.earned_at DESC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Tüm rozetleri getir (kazanılmış/kazanılmamış)
function getAllBadgesWithStatus($pdo, $user_id)
{
    try {
        $stmt = $pdo->prepare("
            SELECT b.*, 
                   CASE WHEN ub.id IS NOT NULL THEN 1 ELSE 0 END as earned,
                   ub.earned_at
            FROM badges b
            LEFT JOIN user_badges ub ON b.id = ub.badge_id AND ub.user_id = ?
            ORDER BY earned DESC, b.id ASC
        ");
        $stmt->execute([$user_id]);
        return $stmt->fetchAll();
    } catch (PDOException $e) {
        return [];
    }
}

// Genel rozetler (sınav sonrası çağrılır). Ders rozetleri GEÇİLEN bölümleri sayar.
function checkAndAwardBadges($pdo, $user_id)
{
    $passed = getPassedChapterCount($pdo, $user_id);

    if ($passed >= 1) {
        awardBadge($pdo, $user_id, 'ilk_quiz');
    }
    if ($passed >= 5) {
        awardBadge($pdo, $user_id, 'bes_ders');
    }
    if ($passed >= 10) {
        awardBadge($pdo, $user_id, 'on_ders');
    }

    checkXpBadges($pdo, $user_id);
}

// XP rozetleri gerçek XP'ye (users.score) bakar.
function checkXpBadges($pdo, $user_id)
{
    if (getUserXp($pdo, $user_id) >= 100) {
        awardBadge($pdo, $user_id, 'yuz_xp');
    }
    if (getUserXp($pdo, $user_id) >= 500) {
        awardBadge($pdo, $user_id, 'besyuz_xp');
    }
}

// Tam puan rozeti: yalnızca bölümün tüm sorularıyla yapılan (telafi olmayan) denemede 100.
function checkPerfectScore($pdo, $user_id, $score)
{
    if ($score >= 100) {
        awardBadge($pdo, $user_id, 'tam_puan');
    }
}

// Arkadaş rozetleri kontrolü
function checkFirstFriend($pdo, $user_id)
{
    try {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM friendships 
            WHERE (sender_id = ? OR receiver_id = ?) AND status = 'accepted'
        ");
        $stmt->execute([$user_id, $user_id]);
        $count = $stmt->fetchColumn();

        if ($count >= 1) {
            awardBadge($pdo, $user_id, 'ilk_arkadas');
        }
        if ($count >= 5) {
            awardBadge($pdo, $user_id, 'sosyal_kelebek');
        }
    } catch (PDOException $e) {
    }
}

// Dil adı -> rozet öneki (languages.slug ile badges.slug önekleri eski kayıtlarda farklı olabilir)
function badgePrefixForLanguageSlug($slug)
{
    $slug = strtolower((string) $slug);
    $map = ['html5' => 'html', 'css3' => 'css', 'js' => 'javascript'];
    return $map[$slug] ?? $slug;
}

// Dil bazlı rozet kontrolü (sınav sonrası çağrılır). Yalnızca geçilen bölümler sayılır.
function checkLanguageBadges($pdo, $user_id, $chapter_id)
{
    try {
        $stmt = $pdo->prepare("SELECT l.slug, l.id FROM chapters c JOIN languages l ON c.language_id = l.id WHERE c.id = ?");
        $stmt->execute([$chapter_id]);
        $lang = $stmt->fetch();

        if (!$lang)
            return;

        $lang_id = $lang['id'];
        $badge_prefix = badgePrefixForLanguageSlug($lang['slug']);

        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM user_progress up
            JOIN chapters c ON up.chapter_id = c.id
            WHERE up.user_id = ? AND c.language_id = ? AND up.score >= ?
        ");
        $stmt->execute([$user_id, $lang_id, PASS_SCORE]);
        $completed = (int) $stmt->fetchColumn();

        // Sorusu olmayan bölüm geçilemeyeceği için "tamamlandı" hesabına katılmaz.
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM chapters c
            WHERE c.language_id = ? AND EXISTS (SELECT 1 FROM questions q WHERE q.chapter_id = c.id)
        ");
        $stmt->execute([$lang_id]);
        $total = (int) $stmt->fetchColumn();

        if ($completed >= 1) {
            awardBadge($pdo, $user_id, $badge_prefix . '_baslangic');
        }
        if ($completed >= 5) {
            awardBadge($pdo, $user_id, $badge_prefix . '_5');
        }
        if ($completed >= 10) {
            awardBadge($pdo, $user_id, $badge_prefix . '_10');
        }
        if ($completed >= 20) {
            awardBadge($pdo, $user_id, $badge_prefix . '_20');
        }
        if ($total > 0 && $completed >= $total) {
            awardBadge($pdo, $user_id, $badge_prefix . '_tamamlandi');
        }

    } catch (PDOException $e) {
    }
}

// =========================================
// 6. STREAK ROZETLERİ
// =========================================

// Haftalık Savaşçı: 7 gün üst üste giriş
function checkWeeklyStreak($pdo, $user_id)
{
    if (getCurrentStreak($pdo, $user_id) >= 7) {
        awardBadge($pdo, $user_id, 'haftalik_savasci');
    }
}

// Aylık Şampiyon: 30 gün üst üste giriş
function checkMonthlyStreak($pdo, $user_id)
{
    if (getCurrentStreak($pdo, $user_id) >= 30) {
        awardBadge($pdo, $user_id, 'aylik_sampiyon');
    }
}

// Günün giriş kaydını ekle ve streak rozetlerini kontrol et
function logLoginAndCheckStreak($pdo, $user_id)
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_logs WHERE user_id = ? AND DATE(login_time) = CURDATE()");
        $stmt->execute([$user_id]);

        if ($stmt->fetchColumn() == 0) {
            $pdo->prepare("INSERT INTO login_logs (user_id) VALUES (?)")->execute([$user_id]);
        }

        checkWeeklyStreak($pdo, $user_id);
        checkMonthlyStreak($pdo, $user_id);

    } catch (PDOException $e) {
    }
}

// 6.1 MEVCUT STREAK HESAPLA
function getCurrentStreak($pdo, $user_id)
{
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT DATE(login_time) as login_date 
            FROM login_logs 
            WHERE user_id = ? 
            ORDER BY login_date DESC
        ");
        $stmt->execute([$user_id]);
        $login_dates = $stmt->fetchAll(PDO::FETCH_COLUMN);

        $current_streak = 0;
        if (!empty($login_dates)) {
            $today = new DateTime();
            $yesterday = (new DateTime())->modify('-1 day');
            $last_login = new DateTime($login_dates[0]);

            // Streak devam ediyor mu? (Bugün veya dün giriş yapılmış olmalı)
            if (
                $last_login->format('Y-m-d') === $today->format('Y-m-d') ||
                $last_login->format('Y-m-d') === $yesterday->format('Y-m-d')
            ) {

                $current_streak = 1;
                $prev_date = new DateTime($login_dates[0]);

                for ($i = 1; $i < count($login_dates); $i++) {
                    $curr_date = new DateTime($login_dates[$i]);
                    $diff = $prev_date->diff($curr_date)->days;

                    if ($diff === 1) {
                        $current_streak++;
                        $prev_date = $curr_date;
                    } else {
                        break;
                    }
                }
            }
        }
        return $current_streak;
    } catch (Exception $e) {
        return 0;
    }
}

// 6.2 AYLIK GİRİŞ GÜNLERİNİ GETİR (Takvim İçin)
function getMonthlyLoginDates($pdo, $user_id, $month, $year)
{
    try {
        $stmt = $pdo->prepare("
            SELECT DISTINCT DATE(login_time) 
            FROM login_logs 
            WHERE user_id = ? AND MONTH(login_time) = ? AND YEAR(login_time) = ?
        ");
        $stmt->execute([$user_id, $month, $year]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (Exception $e) {
        return [];
    }
}

// Rozet ikonu için doğru sınıfı döndür. Çıktı class niteliğine yazılır, bu yüzden
// yalnızca sınıf adı karakterlerine izin verilir.
function getBadgeIconClass($icon)
{
    $icon = trim(preg_replace('/[^a-zA-Z0-9_\- ]/', '', (string) $icon));
    if ($icon === '') {
        return 'fa-solid fa-medal';
    }
    // Ücretsiz Font Awesome setinde olmayan ikonlar
    $fallback = ['fa-books' => 'fa-book-open'];
    $icon = $fallback[$icon] ?? $icon;

    // Stil öneki zaten yazılmışsa (fa-brands fa-python gibi) aynen kullan
    if (strpos($icon, ' ') !== false) {
        return $icon;
    }
    if (strpos($icon, 'devicon-') === 0 || strpos($icon, 'ci-') === 0) {
        return $icon . ' colored';
    }

    $brands = ['fa-python', 'fa-php', 'fa-js', 'fa-swift', 'fa-html5', 'fa-css3-alt', 'fa-instagram', 'fa-twitter', 'fa-github', 'fa-linkedin', 'fa-youtube', 'fa-react', 'fa-node', 'fa-angular', 'fa-vuejs', 'fa-java', 'fa-docker', 'fa-aws', 'fa-android', 'fa-apple'];

    if (in_array($icon, $brands)) {
        return 'fa-brands ' . $icon;
    }
    return 'fa-solid ' . $icon;
}

// Dil ikonları da class niteliğine yazılır (languages.icon / icon_class).
function safe_icon_class($icon, $default = 'fa-solid fa-code')
{
    $icon = trim(preg_replace('/[^a-zA-Z0-9_\- ]/', '', (string) $icon));
    return $icon !== '' ? $icon : $default;
}

// =========================================
// 7. GÜNLÜK MOTİVASYON VE İLERLEME KONTROLÜ
// =========================================
function checkDailyMotivation($pdo, $user_id)
{
    try {
        // Günde en fazla bir motivasyon bildirimi
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM notifications 
            WHERE user_id = ? AND type = 'motivation' 
            AND created_at >= CURDATE()
        ");
        $stmt->execute([$user_id]);
        if ($stmt->fetchColumn() > 0) {
            return;
        }

        // Önceki günlerin hatırlatması silinir; aynı cümle listede üst üste birikmez
        $pdo->prepare("DELETE FROM notifications WHERE user_id = ? AND type = 'motivation'")->execute([$user_id]);

        // Sınavına girilmiş ama henüz geçilememiş bölüm var mı?
        $stmt = $pdo->prepare("
            SELECT up.score, c.title, c.language_id, l.name as lang_name 
            FROM user_progress up
            JOIN chapters c ON up.chapter_id = c.id
            JOIN languages l ON c.language_id = l.id
            WHERE up.user_id = ? AND up.score < ?
            ORDER BY up.score DESC
            LIMIT 1
        ");
        $stmt->execute([$user_id, PASS_SCORE]);
        $progress = $stmt->fetch();

        if ($progress) {
            $msg = $progress['lang_name'] . " dersinde \"" . $progress['title'] . "\" konu testinde en iyi puanın " . (int) $progress['score']
                . ". Geçmek için " . PASS_SCORE . " gerekiyor; bugün bir kez daha dene.";
            addNotification($pdo, $user_id, 'motivation', $msg, 'Kaldığın yerden devam et', 'index.php?lang_id=' . (int) $progress['language_id']);
        } else {
            $msg = "Bugün bir konu daha geç: sıradaki konun seni bekliyor.";
            addNotification($pdo, $user_id, 'motivation', $msg, 'Günün konusu', 'landing.php');
        }

    } catch (PDOException $e) {
        // Bildirim üretilemezse sayfa yine açılır
    }
}

// ==========================================
// Rol Tabanlı Yetkilendirme
// ==========================================

/**
 * Merkezi rol kontrolü - Sayfa başında çağrılır
 * @param PDO $pdo
 * @param array $allowed_roles İzin verilen roller ['admin'], ['admin','teacher'] vb.
 * @return array Kullanıcı bilgileri
 */
function requireRole($pdo, $allowed_roles = ['admin']) {
    if (!isset($_SESSION['user_id'])) {
        header("Location: " . app_path("login.php"));
        exit;
    }
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || !in_array($user['role'], $allowed_roles)) {
        header("Location: " . app_path("index.php"));
        exit;
    }
    return $user;
}

// ==========================================
// Ogretmen Ders Erisimi
// ==========================================

function getTeacherLanguageIds($pdo, $teacher_id) {
    try {
        $stmt = $pdo->prepare("SELECT language_id FROM teacher_courses WHERE teacher_id = ?");
        $stmt->execute([$teacher_id]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    } catch (PDOException $e) {
        return [];
    }
}

function teacherHasLanguageAccess($pdo, $teacher_id, $language_id) {
    return in_array((int) $language_id, array_map('intval', getTeacherLanguageIds($pdo, $teacher_id)), true);
}

// Kullanıcının yönetebildiği dil kimlikleri. Admin için null döner (kısıt yok).
function manageableLanguageIds($pdo, array $user) {
    if ($user['role'] === 'admin') return null;
    if ($user['role'] === 'teacher') return array_map('intval', getTeacherLanguageIds($pdo, $user['id']));
    return [];
}

// Admin her dili, öğretmen yalnızca kendisine atanan dilleri yönetebilir.
function canManageLanguage($pdo, array $user, $language_id) {
    $ids = manageableLanguageIds($pdo, $user);
    return $ids === null || in_array((int) $language_id, $ids, true);
}

// Bir dersin (chapter) bağlı olduğu dil üzerinden yetki kontrolü.
function canManageChapter($pdo, array $user, $chapter_id) {
    $stmt = $pdo->prepare("SELECT language_id FROM chapters WHERE id = ?");
    $stmt->execute([(int) $chapter_id]);
    $language_id = $stmt->fetchColumn();
    return $language_id !== false && canManageLanguage($pdo, $user, $language_id);
}

// Bir sorunun bağlı olduğu ders üzerinden yetki kontrolü.
function canManageQuestion($pdo, array $user, $question_id) {
    $stmt = $pdo->prepare("SELECT chapter_id FROM questions WHERE id = ?");
    $stmt->execute([(int) $question_id]);
    $chapter_id = $stmt->fetchColumn();
    return $chapter_id !== false && canManageChapter($pdo, $user, $chapter_id);
}

// Yetki yoksa isteği 403 ile keser.
function denyUnless($allowed) {
    if (!$allowed) {
        http_response_code(403);
        exit('Bu işlem için yetkiniz yok.');
    }
}

// ==========================================
// Ödev Rozet Kontrolü
// ==========================================

function checkAssignmentBadges($pdo, $user_id) {
    // Geç teslim de teslimdir.
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM assignment_submissions WHERE student_id = ? AND status IN ('submitted','graded','late')");
    $stmt->execute([$user_id]);
    $count = $stmt->fetchColumn();

    if ($count >= 1) awardBadge($pdo, $user_id, 'ilk_odev');
    if ($count >= 5) awardBadge($pdo, $user_id, 'bes_odev');
    if ($count >= 10) awardBadge($pdo, $user_id, 'on_odev');
    checkXpBadges($pdo, $user_id);
}

// ==========================================
// Bölüm Kilitleri ve Sınav Sonucu
// ==========================================

// Bir dildeki bölümlerin, verilen kullanıcı için durumunu sırayla döndürür:
// [chapter_id => ['score'=>int, 'passed'=>bool, 'locked'=>bool, 'has_questions'=>bool]]
// Kural: sıradaki (list_order) önceki bölümlerden SORUSU OLANLARIN hepsi geçilmiş olmalı.
// Sorusu olmayan bölüm geçilemeyeceği için kimseyi kilitlemez. Geçilmiş bölüm asla kilitli sayılmaz.
// Yönetici ve öğretmen için kilit yoktur.
function getChapterAccessMap($pdo, $user_id, $language_id)
{
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $is_staff = in_array($stmt->fetchColumn(), ['admin', 'teacher'], true);

    $stmt = $pdo->prepare("
        SELECT c.id,
               COALESCE(up.score, 0) AS score,
               EXISTS (SELECT 1 FROM questions q WHERE q.chapter_id = c.id AND q.style = 'konu') AS has_questions
        FROM chapters c
        LEFT JOIN user_progress up ON up.chapter_id = c.id AND up.user_id = ?
        WHERE c.language_id = ?
        ORDER BY c.list_order ASC, c.id ASC
    ");
    $stmt->execute([$user_id, $language_id]);

    $map = [];
    $blocked = false; // önceki bölümlerden biri geçilmediyse true
    foreach ($stmt->fetchAll() as $row) {
        $score = (int) $row['score'];
        $passed = $score >= PASS_SCORE;
        $has_questions = (bool) $row['has_questions'];
        $map[(int) $row['id']] = [
            'score' => $score,
            'passed' => $passed,
            'locked' => !$is_staff && !$passed && $blocked,
            'has_questions' => $has_questions,
        ];
        if ($has_questions && !$passed) {
            $blocked = true;
        }
    }
    return $map;
}

// Kullanıcı bu konunun TESTİNİ açabilir mi? (Konu anlatımı herkese açıktır; yalnızca test sırayla açılır.)
function canOpenChapter($pdo, $user_id, $chapter_id)
{
    $stmt = $pdo->prepare("SELECT language_id FROM chapters WHERE id = ?");
    $stmt->execute([$chapter_id]);
    $language_id = $stmt->fetchColumn();
    if ($language_id === false) {
        return false;
    }
    $map = getChapterAccessMap($pdo, $user_id, $language_id);
    return isset($map[(int) $chapter_id]) && !$map[(int) $chapter_id]['locked'];
}

// Sınav puanını ilerlemeye işler (en yüksek puan tutulur). Bölüm İLK KEZ geçildiğinde
// bölümün XP ödülü users.score'a bir kez eklenir; "ilk kez" kararı user_progress
// satırının koşullu güncellenmesiyle verildiği için eşzamanlı isteklerde de tekrar etmez.
// Dönen değer: bu çağrıda kazanılan XP (0 olabilir).
function recordChapterScore($pdo, $user_id, $chapter_id, $score)
{
    $score = max(0, min(100, (int) $score));

    $pdo->prepare("INSERT IGNORE INTO user_progress (user_id, chapter_id, score) VALUES (?, ?, 0)")
        ->execute([$user_id, $chapter_id]);

    if ($score >= PASS_SCORE) {
        $first = $pdo->prepare("UPDATE user_progress SET score = ?, completed_at = NOW()
                                WHERE user_id = ? AND chapter_id = ? AND score < ?");
        $first->execute([$score, $user_id, $chapter_id, PASS_SCORE]);
        if ($first->rowCount() === 1) {
            $stmt = $pdo->prepare("SELECT COALESCE(xp_reward, 0) FROM chapters WHERE id = ?");
            $stmt->execute([$chapter_id]);
            $xp = (int) $stmt->fetchColumn();
            if ($xp > 0) {
                $pdo->prepare("UPDATE users SET score = COALESCE(score, 0) + ? WHERE id = ?")
                    ->execute([$xp, $user_id]);
            }
            return $xp;
        }
    }

    // En yüksek puan saklanır; daha düşük bir tekrar denemesi kaydı düşürmez
    $pdo->prepare("UPDATE user_progress SET score = ? WHERE user_id = ? AND chapter_id = ? AND score < ?")
        ->execute([$score, $user_id, $chapter_id, $score]);
    return 0;
}

// ==========================================
// Kullanıcı Adı / Şifre Kuralları ve Giriş Denemeleri
// ==========================================

const PASSWORD_MIN_LENGTH = 8;

// Kullanıcı adı: 3–30 karakter; harf (Türkçe dahil), rakam, alt çizgi, nokta, tire.
// Geçerliyse null, değilse kullanıcıya gösterilecek mesajı döndürür.
function validateUsername($username)
{
    if (!preg_match('/^[\p{L}\p{N}_.\-]{3,30}$/u', (string) $username)) {
        return 'Kullanıcı adı 3–30 karakter olmalı; yalnızca harf, rakam, alt çizgi, nokta ve tire içerebilir.';
    }
    return null;
}

function validatePassword($password)
{
    if (!is_string($password) || mb_strlen($password) < PASSWORD_MIN_LENGTH) {
        return 'Şifre en az ' . PASSWORD_MIN_LENGTH . ' karakter olmalı.';
    }
    if (strlen($password) > 72) {
        return 'Şifre çok uzun.';
    }
    return null;
}

const LOGIN_MAX_FAILURES = 5;
const LOGIN_LOCK_MINUTES = 10;

function clientIp()
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

// Bu kullanıcı adı + IP için kilit süresi dolmamış başarısız deneme sayısı sınırı aştı mı?
function loginIsLocked($pdo, $username)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts
                           WHERE username = ? AND ip = ? AND attempted_at > DATE_SUB(NOW(), INTERVAL " . LOGIN_LOCK_MINUTES . " MINUTE)");
    $stmt->execute([mb_substr((string) $username, 0, 50), clientIp()]);
    return $stmt->fetchColumn() >= LOGIN_MAX_FAILURES;
}

function loginRecordFailure($pdo, $username)
{
    $pdo->prepare("INSERT INTO login_attempts (username, ip) VALUES (?, ?)")
        ->execute([mb_substr((string) $username, 0, 50), clientIp()]);
    // Eski kayıtlar birikmesin
    $pdo->exec("DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 1 DAY)");
}

function loginClearFailures($pdo, $username)
{
    $pdo->prepare("DELETE FROM login_attempts WHERE username = ? AND ip = ?")
        ->execute([mb_substr((string) $username, 0, 50), clientIp()]);
}

// ==========================================
// Tek seferlik bildirim mesajı (PRG sonrası gösterilir)
// ==========================================

function flash_set($type, $message)
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

// Mesaj varsa ['type'=>'success'|'error', 'message'=>string] döndürür ve siler.
function flash_get()
{
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($flash) ? $flash : null;
}

// Mevcut uyarı kutusu görünümüyle flash mesajını basar.
function flash_render()
{
    $flash = flash_get();
    if (!$flash) {
        return '';
    }
    $ok = $flash['type'] === 'success';
    return '<div class="uyari ' . ($ok ? 'uyari--basari' : 'uyari--hata') . '" role="' . ($ok ? 'status' : 'alert') . '">'
        . '<i class="fa-solid ' . ($ok ? 'fa-circle-check' : 'fa-circle-exclamation') . '" aria-hidden="true"></i>'
        . '<span>' . e($flash['message']) . '</span></div>';
}

// ==========================================
// Sıradaki ders
// ==========================================

// Bir derste (languages) öğrencinin sıradaki konusu: geçilmemiş, kilitli olmayan ve testi olan ilk konu.
// Öyle bir konu yoksa (dersin testleri henüz yazılmamışsa) henüz açılmamış ilk konu.
// $map verilmezse getChapterAccessMap ile hesaplanır. Bölüm yoksa ya da hepsi bittiyse null.
function getNextChapterId($pdo, $user_id, $language_id, $map = null)
{
    $map = $map ?? getChapterAccessMap($pdo, $user_id, $language_id);
    foreach ($map as $chapter_id => $st) {
        if (!$st['passed'] && !$st['locked'] && $st['has_questions']) {
            return (int) $chapter_id;
        }
    }
    if (!$map) {
        return null;
    }
    $stmt = $pdo->prepare("SELECT chapter_id FROM chapter_starts WHERE user_id = ?");
    $stmt->execute([$user_id]);
    $started = array_flip($stmt->fetchAll(PDO::FETCH_COLUMN));
    foreach ($map as $chapter_id => $st) {
        if (!$st['passed'] && !$st['locked'] && !isset($started[$chapter_id])) {
            return (int) $chapter_id;
        }
    }
    return null;
}

// Öğrencinin en son uğraştığı dersteki sıradaki konu: ['chapter_id', 'title', 'language_id', 'lang_name'] ya da null.
function getContinueLesson($pdo, $user_id)
{
    $stmt = $pdo->prepare("
        SELECT c.language_id
        FROM chapter_starts cs JOIN chapters c ON c.id = cs.chapter_id
        WHERE cs.user_id = ?
        ORDER BY cs.started_at DESC, cs.chapter_id DESC
        LIMIT 20
    ");
    $stmt->execute([$user_id]);
    foreach (array_unique($stmt->fetchAll(PDO::FETCH_COLUMN)) as $language_id) {
        $chapter_id = getNextChapterId($pdo, $user_id, (int) $language_id);
        if ($chapter_id !== null) {
            $row = $pdo->prepare("SELECT c.id AS chapter_id, c.title, c.language_id, l.name AS lang_name
                                  FROM chapters c JOIN languages l ON l.id = c.language_id WHERE c.id = ?");
            $row->execute([$chapter_id]);
            return $row->fetch() ?: null;
        }
    }
    return null;
}

// ==========================================
// Soru cevabı, çözüm dökümü ve yanlış havuzu
// ==========================================

// Gönderilen cevabı soruya göre doğrular: 'a'..'e' ya da geçersiz/boşsa null.
// E şıkkı yalnızca option_e dolu olan sorularda geçerlidir.
function normalizeAnswer(array $question, $given)
{
    $valid = trim((string) ($question['option_e'] ?? '')) !== '' ? ['a', 'b', 'c', 'd', 'e'] : ['a', 'b', 'c', 'd'];
    return (is_string($given) && in_array($given, $valid, true)) ? $given : null;
}

// Bir cevabın soru dökümündeki kaydı. $given: normalizeAnswer çıktısı.
// ['id', 'text', 'ok', 'given' => "B) ..."|null, 'correct' => "C) ...", 'explanation' => string]
function buildReviewItem(array $question, $given)
{
    $right = strtolower((string) $question['correct_option']);
    return [
        'id' => (int) $question['id'],
        'text' => $question['question_text'],
        'snippet' => trim((string) ($question['code_snippet'] ?? '')),
        'image' => (string) ($question['image_url'] ?? ''),
        'ok' => $given !== null && $given === $right,
        'given' => $given === null ? null : strtoupper($given) . ') ' . $question['option_' . $given],
        'correct' => strtoupper($right) . ') ' . ($question['option_' . $right] ?? ''),
        'explanation' => trim((string) ($question['explanation'] ?? '')),
    ];
}

// Yanlış havuzunu günceller: yanlış cevap satırı ekler/artırır, doğru cevap satırı siler.
// Boş bırakılan soru ($given === null) havuza dokunmaz.
function recordWrongAnswer($pdo, $user_id, $question_id, $given, $is_correct)
{
    if ($given === null) {
        return;
    }
    if ($is_correct) {
        $pdo->prepare("DELETE FROM wrong_answers WHERE user_id = ? AND question_id = ?")->execute([$user_id, $question_id]);
    } else {
        $pdo->prepare("INSERT INTO wrong_answers (user_id, question_id, wrong_count, last_wrong_at) VALUES (?, ?, 1, NOW())
                       ON DUPLICATE KEY UPDATE wrong_count = wrong_count + 1, last_wrong_at = NOW()")
            ->execute([$user_id, $question_id]);
    }
}

function getWrongAnswerCount($pdo, $user_id)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM wrong_answers WHERE user_id = ?");
    $stmt->execute([$user_id]);
    return (int) $stmt->fetchColumn();
}

// Soru dökümündeki bir satır: cevap, durum (yazıyla), doğru şık ve çözüm.
// Yanlış ve boşta çözüm açık durur; doğruda <details> içinde kapalıdır.
// $tools (questionToolState çıktısı) verilirse kartın altına "Kaydet" ve "Hata bildir" düğmeleri eklenir.
function renderReviewItem(array $item, $no, $tools = null, $open_solution = false)
{
    $blank = $item['given'] === null;
    if ($item['ok']) {
        $state = '<span class="dokum__durum dokum__durum--dogru"><i class="fa-solid fa-check" aria-hidden="true"></i>Doğru</span>';
    } else {
        $state = '<span class="dokum__durum dokum__durum--yanlis"><i class="fa-solid ' . ($blank ? 'fa-minus' : 'fa-xmark') . '" aria-hidden="true"></i>' . ($blank ? 'Boş' : 'Yanlış') . '</span>';
    }
    $solution = '<p><strong>Doğru cevap:</strong> ' . e($item['correct']) . '</p>'
        . ($item['explanation'] !== ''
            ? '<p class="duz-metin">' . e($item['explanation']) . '</p>'
            : '<p class="soluk kucuk">Bu sorunun çözümü henüz yazılmadı.</p>');

    // Ek metin / öncül kökten önce gelir; düz metin olarak basılır.
    $snippet = trim((string) ($item['snippet'] ?? ''));
    $image = (string) ($item['image'] ?? '');
    $html = '<li class="dokum__soru">'
        . ($snippet !== '' ? '<div class="yazi soru__kod">' . e($snippet) . '</div>' : '')
        . '<div class="dokum__ust"><p class="dokum__metin">' . (int) $no . '. ' . e($item['text']) . '</p>' . $state . '</div>'
        . ($image !== '' ? '<img class="soru__gorsel" src="' . e($image) . '" alt="Soruya ait görsel">' : '')
        . '<p class="dokum__cevap">' . ($blank ? 'Boş bıraktın' : 'Cevabın: ' . e($item['given'])) . '</p>';
    if ($item['ok'] && !$open_solution) {
        $html .= '<details class="dokum__cozum"><summary>Çözümü göster</summary>' . $solution . '</details>';
    } else {
        $html .= '<div class="dokum__cozum"><h3>Çözüm</h3>' . $solution . '</div>';
    }
    if (is_array($tools)) {
        $html .= renderQuestionTools($item['id'] ?? 0, $tools);
    }
    return $html . '</li>';
}

// ==========================================
// Süreli deneme
// ==========================================

// Soru tarzları (questions.style). ÖSYM tarzı her denemenin kendi sabit soru takımı vardır.
const QUESTION_STYLES = [
    'konu' => 'Konu testi sorusu',
    'osym' => 'ÖSYM tarzı deneme 1 sorusu',
    'osym2' => 'ÖSYM tarzı deneme 2 sorusu',
    'osym3' => 'ÖSYM tarzı deneme 3 sorusu',
];

function isOsymStyle($style)
{
    return str_starts_with((string) $style, 'osym');
}

// Gerçek sınavın dağılımı: languages.id => soru sayısı
const MOCK_EXAM_FULL_DIST = [1 => 30, 2 => 30, 3 => 27, 4 => 18, 5 => 9, 6 => 6];
// style: havuzun alındığı soru tarzı (questions.style).
const MOCK_EXAM_TYPES = [
    'mini' => ['label' => 'Mini deneme', 'minutes' => 25, 'style' => 'konu', 'dist' => [1 => 5, 2 => 5, 3 => 4, 4 => 3, 5 => 2, 6 => 1]],
    'tam' => ['label' => 'Tam deneme', 'minutes' => 130, 'style' => 'konu', 'dist' => MOCK_EXAM_FULL_DIST],
    'osym' => ['label' => 'ÖSYM tarzı deneme 1', 'minutes' => 130, 'style' => 'osym', 'dist' => MOCK_EXAM_FULL_DIST],
    'osym2' => ['label' => 'ÖSYM tarzı deneme 2', 'minutes' => 130, 'style' => 'osym2', 'dist' => MOCK_EXAM_FULL_DIST],
    'osym3' => ['label' => 'ÖSYM tarzı deneme 3', 'minutes' => 130, 'style' => 'osym3', 'dist' => MOCK_EXAM_FULL_DIST],
];
// Süre bittikten sonra gelen son isteğe tanınan pay (ağ gecikmesi)
const MOCK_EXAM_GRACE_SEC = 15;

// Bir deneme türü için havuz durumu: ['need' => 20, 'have' => 19, 'per_lang' => [id => ['need','have']], 'duration_sec']
// Bir dersin eksiği başka dersten doldurulmaz; süre soru sayısıyla orantılı kısalır.
function mockExamAvailability($pdo, $type)
{
    $def = MOCK_EXAM_TYPES[$type];
    $stmt = $pdo->prepare("SELECT c.language_id, COUNT(*) FROM questions q JOIN chapters c ON c.id = q.chapter_id
                           WHERE (? = '' OR q.style = ?) GROUP BY c.language_id");
    $stmt->execute([$def['style'] ?? '', $def['style'] ?? '']);
    $counts = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
    $per_lang = [];
    $have = 0;
    foreach ($def['dist'] as $lang_id => $need) {
        $available = min($need, (int) ($counts[$lang_id] ?? 0));
        $per_lang[$lang_id] = ['need' => $need, 'have' => $available];
        $have += $available;
    }
    $need = array_sum($def['dist']);
    return [
        'need' => $need,
        'have' => $have,
        'per_lang' => $per_lang,
        'duration_sec' => (int) round($def['minutes'] * 60 * $have / $need),
    ];
}

// Tam deneme yalnızca dağılımın tamamı karşılanıyorsa başlar; mini eldeki sorularla başlar.
function mockExamCanStart($type, array $availability)
{
    return $type === 'mini' ? $availability['have'] > 0 : $availability['have'] >= $availability['need'];
}

// Öğrencinin bitmemiş denemesi (en fazla bir tane olur) ya da null
function mockExamOpen($pdo, $user_id)
{
    $stmt = $pdo->prepare("SELECT *, TIMESTAMPDIFF(SECOND, started_at, NOW()) AS elapsed_sec
                           FROM mock_exams WHERE user_id = ? AND finished_at IS NULL ORDER BY id DESC LIMIT 1");
    $stmt->execute([$user_id]);
    return $stmt->fetch() ?: null;
}

// Yeni deneme oluşturur ve id'sini döndürür; başlatılamıyorsa null.
// Sorular ders sırasıyla, her dersin içinde rastgele seçilir.
function mockExamCreate($pdo, $user_id, $type)
{
    if (!isset(MOCK_EXAM_TYPES[$type])) {
        return null;
    }
    $availability = mockExamAvailability($pdo, $type);
    if (!mockExamCanStart($type, $availability)) {
        return null;
    }
    $ids = [];
    $style = MOCK_EXAM_TYPES[$type]['style'] ?? '';
    $stmt = $pdo->prepare("SELECT q.id FROM questions q JOIN chapters c ON c.id = q.chapter_id
                           WHERE c.language_id = ? AND (? = '' OR q.style = ?) ORDER BY c.list_order, c.id, q.id");
    foreach ($availability['per_lang'] as $lang_id => $info) {
        if ($info['have'] < 1) {
            continue;
        }
        $stmt->execute([$lang_id, $style, $style]);
        $pool = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
        if (isOsymStyle($style)) {
            // Konu sırası korunur (ortak öncüllü sorular art arda kalır); havuz büyükse rastgele alt küme seçilir
            $keys = (array) array_rand($pool, min($info['have'], count($pool)));
            sort($keys);
            $ids = array_merge($ids, array_map(fn($k) => $pool[$k], $keys));
            continue;
        }
        shuffle($pool);
        $ids = array_merge($ids, array_slice($pool, 0, $info['have']));
    }
    if (!$ids) {
        return null;
    }
    // Çift tıklamada iki açık deneme oluşmasın: kullanıcı satırı kilitlenir, açık deneme varsa o döner
    $pdo->beginTransaction();
    try {
        $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute([$user_id]);
        $open = $pdo->prepare('SELECT id FROM mock_exams WHERE user_id = ? AND finished_at IS NULL ORDER BY id DESC LIMIT 1');
        $open->execute([$user_id]);
        $open_id = $open->fetchColumn();
        if ($open_id !== false) {
            $pdo->commit();
            return (int) $open_id;
        }
        $pdo->prepare("INSERT INTO mock_exams (user_id, exam_type, question_ids, answers, duration_sec) VALUES (?, ?, ?, '{}', ?)")
            ->execute([$user_id, $type, json_encode($ids), (int) round(MOCK_EXAM_TYPES[$type]['minutes'] * 60 * count($ids) / $availability['need'])]);
        $id = (int) $pdo->lastInsertId();
        $pdo->commit();
        return $id;
    } catch (PDOException $e) {
        $pdo->rollBack();
        error_log('Deneme oluşturulamadı: ' . $e->getMessage());
        return null;
    }
}

// Denemenin sorularını, denemedeki sırayla ve ders bilgisiyle getirir (silinmiş sorular atlanır).
function mockExamQuestions($pdo, array $exam)
{
    $ids = array_values(array_filter(array_map('intval', (array) json_decode((string) $exam['question_ids'], true))));
    if (!$ids) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT q.*, c.language_id, c.title AS chapter_title, l.name AS lang_name
                           FROM questions q JOIN chapters c ON c.id = q.chapter_id JOIN languages l ON l.id = c.language_id
                           WHERE q.id IN ($in)");
    $stmt->execute($ids);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[(int) $row['id']] = $row;
    }
    $ordered = [];
    foreach ($ids as $id) {
        if (isset($rows[$id])) {
            $ordered[] = $rows[$id];
        }
    }
    return $ordered;
}

// Bir netin, o deneme türünü bitiren öğrenciler arasındaki yeri. $others_best: diğer öğrencilerin
// o türdeki en iyi netleri. Eşit netler aynı sırayı paylaşır. Yüzdelik yalnızca en az 10 kişi
// varken hesaplanır; daha azında "ilk %50" gibi bir sayı yanıltıcı olur.
// Dönen: ['rank', 'total', 'average', 'percent' => int|null]
function mockExamStandingFrom(array $others_best, $net)
{
    $net = (float) $net;
    $rank = 1;
    foreach ($others_best as $best) {
        if ((float) $best > $net + 0.0001) {
            $rank++;
        }
    }
    $total = count($others_best) + 1;
    return [
        'rank' => $rank,
        'total' => $total,
        'average' => (array_sum(array_map('floatval', $others_best)) + $net) / $total,
        'percent' => $total >= 10 ? max(1, (int) ceil($rank * 100 / $total)) : null,
    ];
}

// Bitmiş bir denemenin sıralaması: diğer öğrencilerin aynı türdeki en iyi netleriyle karşılaştırılır.
function mockExamStanding($pdo, array $exam)
{
    $stmt = $pdo->prepare("SELECT MAX(m.net) FROM mock_exams m JOIN users u ON u.id = m.user_id
                           WHERE m.exam_type = ? AND m.finished_at IS NOT NULL AND u.role = 'student' AND u.id <> ?
                           GROUP BY u.id");
    $stmt->execute([$exam['exam_type'], (int) $exam['user_id']]);
    return mockExamStandingFrom($stmt->fetchAll(PDO::FETCH_COLUMN), $exam['net']);
}

// Kayıtlı cevaplar: [soru_id => 'a'..'e']
function mockExamAnswers(array $exam)
{
    $answers = json_decode((string) ($exam['answers'] ?? ''), true);
    return is_array($answers) ? $answers : [];
}

// Süre (pay dahil) dolmadıysa gönderilen cevapları kayıtlılarla birleştirip yazar.
// $posted: [soru_id => 'a'..'e' ya da '' (temizle)]. Yazıldıysa true, süre dolduysa false.
function mockExamSaveAnswers($pdo, array $exam, array $posted)
{
    if ((int) $exam['elapsed_sec'] > (int) $exam['duration_sec'] + MOCK_EXAM_GRACE_SEC) {
        return false;
    }
    $answers = mockExamAnswers($exam);
    foreach (mockExamQuestions($pdo, $exam) as $q) {
        $id = (int) $q['id'];
        if (!array_key_exists($id, $posted)) {
            continue;
        }
        $given = normalizeAnswer($q, $posted[$id]);
        if ($given === null) {
            unset($answers[$id]);
        } else {
            $answers[$id] = $given;
        }
    }
    // Süre kontrolü sorguda da yinelenir; bitmiş denemeye yazılmaz
    $stmt = $pdo->prepare("UPDATE mock_exams SET answers = ?
                           WHERE id = ? AND finished_at IS NULL
                             AND TIMESTAMPDIFF(SECOND, started_at, NOW()) <= duration_sec + ?");
    $stmt->execute([json_encode((object) $answers), (int) $exam['id'], MOCK_EXAM_GRACE_SEC]);
    return true;
}

// Denemeyi kayıtlı cevaplarla bitirir ve puanlar. Net = doğru − yanlış / 4.
// Bitirme tek bir koşullu UPDATE ile yapılır; ikinci çağrı hiçbir şey değiştirmez (false döner).
function mockExamFinish($pdo, $exam_id, $user_id)
{
    $stmt = $pdo->prepare("SELECT * FROM mock_exams WHERE id = ? AND user_id = ? AND finished_at IS NULL");
    $stmt->execute([$exam_id, $user_id]);
    $exam = $stmt->fetch();
    if (!$exam) {
        return false;
    }
    $answers = mockExamAnswers($exam);
    $questions = mockExamQuestions($pdo, $exam);
    $correct = $wrong = $blank = 0;
    $outcomes = [];
    foreach ($questions as $q) {
        $given = normalizeAnswer($q, $answers[(int) $q['id']] ?? null);
        if ($given === null) {
            $blank++;
        } elseif ($given === strtolower((string) $q['correct_option'])) {
            $correct++;
            $outcomes[] = [(int) $q['id'], $given, true];
        } else {
            $wrong++;
            $outcomes[] = [(int) $q['id'], $given, false];
        }
    }
    $net = round($correct - $wrong / 4, 2);
    $done = $pdo->prepare("UPDATE mock_exams SET finished_at = NOW(), correct_count = ?, wrong_count = ?, blank_count = ?, net = ?
                           WHERE id = ? AND finished_at IS NULL");
    $done->execute([$correct, $wrong, $blank, $net, $exam_id]);
    if ($done->rowCount() !== 1) {
        return false;
    }
    foreach ($outcomes as [$question_id, $given, $ok]) {
        recordWrongAnswer($pdo, $user_id, $question_id, $given, $ok);
    }
    return true;
}

// Net gösterimi: 11,00
// Tahmini KPSS P3 puanı. Ortalama ve standart sapma: ÖSYM, 2026-KPSS Lisans sayısal bilgileri (ham puan = net).
const KPSS_2026_STATS = ['gy' => ['mean' => 19.44, 'sd' => 8.86], 'gk' => ['mean' => 20.08, 'sd' => 12.15]];
// ÖSYM'nin yayımlamadığı iki değer için varsayım: ağırlıklı standart puanların sapması ve en yüksek adayın iki testteki neti
const KPSS_ASSUMED_ASP_SD = 8.9;
const KPSS_ASSUMED_TOP_NET = 58;

// Kılavuzdaki yol: standart puan = 50 + 10·(net − ortalama)/sapma, P3'te iki test eşit ağırlıklı (ASP),
// puan = 70 + 30·[2(ASP − 50) − S] / [2(B − 50) − S]. Bir testte 1 netin altında kalana puan hesaplanmaz (null).
function estimateKpssP3($gy_net, $gk_net)
{
    if ($gy_net < 1 || $gk_net < 1) {
        return null;
    }
    $asp = function ($gy, $gk) {
        $s = KPSS_2026_STATS;
        return 50 + 10 * (($gy - $s['gy']['mean']) / $s['gy']['sd'] + ($gk - $s['gk']['mean']) / $s['gk']['sd']) / 2;
    };
    $sd = KPSS_ASSUMED_ASP_SD;
    $top = $asp(KPSS_ASSUMED_TOP_NET, KPSS_ASSUMED_TOP_NET);
    $score = 70 + 30 * (2 * ($asp($gy_net, $gk_net) - 50) - $sd) / (2 * ($top - 50) - $sd);
    return (int) round(max(0, min(100, $score)));
}

// Varsayımlar birkaç puanlık oynama yaratır; tahmin bu yüzden aralık olarak gösterilir ("81–87")
function formatKpssP3($score)
{
    return max(0, $score - 3) . '–' . min(100, $score + 3);
}

function formatNet($net)
{
    return number_format((float) $net, 2, ',', '.');
}

// Süre gösterimi: "25 dk" ya da "23 dk 45 sn"
function formatDuration($seconds)
{
    $seconds = max(0, (int) $seconds);
    $min = intdiv($seconds, 60);
    $sec = $seconds % 60;
    if ($min === 0) {
        return $sec . ' sn';
    }
    return $sec === 0 ? $min . ' dk' : $min . ' dk ' . $sec . ' sn';
}

// === Yönetim ekleri (mesajlar, ayarlar, bildirimler, içe aktarma) ===

// site_settings tablosundan tek değer okur; kayıt yoksa varsayılan döner.
function siteSettingGet($pdo, $key, $default = '')
{
    $stmt = $pdo->prepare("SELECT setting_value FROM site_settings WHERE setting_key = ?");
    $stmt->execute([$key]);
    $value = $stmt->fetchColumn();
    return $value === false || $value === null ? $default : (string) $value;
}

function siteSettingSet($pdo, $key, $value)
{
    $pdo->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)")
        ->execute([$key, (string) $value]);
}

// Soru bildirimi nedenleri: anahtar => görünen ad
function questionReportReasons()
{
    return [
        'yanlis_cevap' => 'Cevap anahtarı yanlış',
        'soru_hatali' => 'Soru hatalı ya da eksik',
        'cozum_hatali' => 'Çözüm yanlış',
        'yazim' => 'Yazım hatası',
        'diger' => 'Diğer',
    ];
}

// Kullanıcının görebildiği soru bildirimi sayısı (admin: hepsi, öğretmen: kendi derslerinin soruları).
function questionReportCount($pdo, array $user, $status = 'acik')
{
    $ids = manageableLanguageIds($pdo, $user);
    if ($ids === []) {
        return 0;
    }
    $sql = "SELECT COUNT(*) FROM question_reports r JOIN questions q ON q.id = r.question_id JOIN chapters c ON c.id = q.chapter_id WHERE r.status = ?";
    $params = [$status];
    if ($ids !== null) {
        $sql .= " AND c.language_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ")";
        $params = array_merge($params, $ids);
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return (int) $stmt->fetchColumn();
}

function contactUnreadCount($pdo)
{
    return (int) $pdo->query("SELECT COUNT(*) FROM contact_messages WHERE is_read = 0")->fetchColumn();
}

// Toplu soru yükleme sınırları
const QUESTION_IMPORT_MAX_ROWS = 200;
const QUESTION_IMPORT_MAX_BYTES = 1048576;

// CSV metnini soru satırlarına çevirir. Sütunlar: soru;A;B;C;D;E;dogru;cozum (ayraç ; ya da sekme).
// Dönen: ['error' => '...'] ya da ['rows' => [['line' => n, 'data' => [...], 'errors' => [...]], ...]]
function questionImportParse($text)
{
    $text = (string) $text;
    if (strlen($text) > QUESTION_IMPORT_MAX_BYTES) {
        return ['error' => 'İçerik 1 MB sınırını aşıyor. Dosyayı bölerek yükle.'];
    }
    if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
        $text = substr($text, 3);
    }
    if (!mb_check_encoding($text, 'UTF-8')) {
        return ['error' => 'Dosya UTF-8 değil. Excel\'de "CSV UTF-8 (virgülle ayrılmış)" biçiminde kaydet ya da satırları kopyalayıp metin kutusuna yapıştır.'];
    }
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    if (trim($text) === '') {
        return ['error' => 'Yüklenecek satır yok. Bir CSV dosyası seç ya da satırları metin kutusuna yapıştır.'];
    }

    // Ayraç: ilk dolu satırda hangisi çoksa o
    $first = strtok(ltrim($text, "\n"), "\n");
    $delimiter = substr_count((string) $first, "\t") > substr_count((string) $first, ';') ? "\t" : ';';

    $rows = [];
    $first_seen = false;
    foreach (questionImportSplit($text, $delimiter) as [$line, $cells]) {
        $cells = array_map(fn($c) => trim((string) $c), $cells);
        if (implode('', $cells) === '') {
            continue;
        }
        if (!$first_seen) {
            $first_seen = true;
            // Başlık satırı: ilk hücre "soru", yedinci hücre "dogru/doğru"
            $h0 = mb_strtolower($cells[0], 'UTF-8');
            $h6 = mb_strtolower($cells[6] ?? '', 'UTF-8');
            if ($h0 === 'soru' || in_array($h6, ['dogru', 'doğru'], true)) {
                continue;
            }
        }
        if (count($rows) >= QUESTION_IMPORT_MAX_ROWS) {
            return ['error' => 'Bir seferde en çok ' . QUESTION_IMPORT_MAX_ROWS . ' soru yüklenebilir. Dosyayı bölerek yükle.'];
        }
        $rows[] = questionImportRow($cells, $line);
    }

    if (!$rows) {
        return ['error' => 'Başlık dışında satır bulunamadı.'];
    }
    return ['rows' => $rows];
}

// Metni kayıtlara böler: [[dosyadaki satır no, [hücreler]], ...].
// Tırnak yalnızca ; ayraçlı dosyada ve kurallı kullanıldıysa (alanın tamamını sarıyorsa) CSV tırnağı sayılır;
// "Sinekli Bakkal" adlı eser… gibi tırnakla başlayan düz metin olduğu gibi kalır. Sekmeli yapıştırmada tırnak işlenmez.
function questionImportSplit($text, $delimiter)
{
    $records = [];
    $len = strlen($text);
    $i = 0;
    $line = 1;
    $quotes = $delimiter !== "\t";
    while ($i < $len) {
        $start_line = $line;
        $cells = [];
        while (true) {
            $field = null;
            if ($quotes && $i < $len && $text[$i] === '"') {
                $j = $i + 1;
                $buf = '';
                $closed = false;
                while ($j < $len) {
                    if ($text[$j] === '"') {
                        if ($j + 1 < $len && $text[$j + 1] === '"') {
                            $buf .= '"';
                            $j += 2;
                            continue;
                        }
                        $closed = true;
                        $j++;
                        break;
                    }
                    $buf .= $text[$j];
                    $j++;
                }
                if ($closed && ($j >= $len || $text[$j] === $delimiter || $text[$j] === "\n")) {
                    $field = $buf;
                    $line += substr_count($buf, "\n");
                    $i = $j;
                }
            }
            if ($field === null) {
                $end = $i + strcspn($text, $delimiter . "\n", $i);
                $field = substr($text, $i, $end - $i);
                $i = $end;
            }
            $cells[] = $field;
            if ($i >= $len) {
                break;
            }
            if ($text[$i] === "\n") {
                $i++;
                $line++;
                break;
            }
            $i++; // ayraç
        }
        $records[] = [$start_line, $cells];
    }
    return $records;
}

// Tek satırı doğrular; hatalar Türkçe kısa nedenler olarak döner.
function questionImportRow(array $cells, $line)
{
    $cells = array_pad($cells, 8, '');
    $data = [
        'question_text' => $cells[0],
        'option_a' => $cells[1],
        'option_b' => $cells[2],
        'option_c' => $cells[3],
        'option_d' => $cells[4],
        'option_e' => $cells[5] !== '' ? $cells[5] : null,
        'correct_option' => mb_strtolower($cells[6], 'UTF-8'),
        'explanation' => $cells[7] !== '' ? $cells[7] : null,
    ];
    $errors = [];
    if (count($cells) > 8 && trim(implode('', array_slice($cells, 8))) !== '') {
        $errors[] = 'Sütun sayısı fazla (8 olmalı); metinde ayraç varsa alanı tırnak içine al';
    }
    if ($data['question_text'] === '') {
        $errors[] = 'Soru metni boş';
    } elseif (mb_strlen($data['question_text']) > 5000) {
        $errors[] = 'Soru metni 5000 karakteri aşıyor';
    }
    $missing = [];
    foreach (['a', 'b', 'c', 'd', 'e'] as $o) {
        $value = (string) $data['option_' . $o];
        if ($o !== 'e' && $value === '') {
            $missing[] = strtoupper($o);
        }
        if (mb_strlen($value) > 255) {
            $errors[] = strtoupper($o) . ' şıkkı 255 karakteri aşıyor';
        }
    }
    if ($missing) {
        $errors[] = implode(', ', $missing) . ' şıkkı boş (A–D dolu olmalı)';
    }
    if (!in_array($data['correct_option'], ['a', 'b', 'c', 'd', 'e'], true)) {
        $errors[] = 'Doğru cevap A–E dışında';
    } elseif ($data['correct_option'] === 'e' && $data['option_e'] === null) {
        $errors[] = 'Doğru cevap E ama E şıkkı boş';
    }
    if ($data['explanation'] !== null && mb_strlen($data['explanation']) > 4000) {
        $errors[] = 'Çözüm 4000 karakteri aşıyor';
    }
    return ['line' => (int) $line, 'data' => $data, 'errors' => $errors];
}

// Sayfalama bağlantıları: önceki / "Sayfa 2 / 5" / sonraki. Tek sayfa varsa boş döner.
function pagerRender($page, $pages, array $query = [], $param = 'sayfa')
{
    $page = (int) $page;
    $pages = (int) $pages;
    if ($pages < 2) {
        return '';
    }
    $link = function ($target, $label, $icon_first) use ($query, $param, $pages) {
        $icon = '<i class="fa-solid fa-chevron-' . ($icon_first ? 'left' : 'right') . '" aria-hidden="true"></i>';
        $text = $icon_first ? $icon . $label : $label . $icon;
        if ($target < 1 || $target > $pages) {
            return '<span class="dugme dugme--kucuk" aria-disabled="true">' . $text . '</span>';
        }
        $q = array_filter($query, fn($v) => $v !== '' && $v !== null) + ($target > 1 ? [$param => $target] : []);
        return '<a class="dugme dugme--kucuk" href="?' . e(http_build_query($q)) . '">' . $text . '</a>';
    };
    return '<nav class="sayfalama" aria-label="Sayfalar">' . $link($page - 1, 'Önceki', true)
        . '<span class="sayfalama__durum">Sayfa ' . $page . ' / ' . $pages . '</span>'
        . $link($page + 1, 'Sonraki', false) . '</nav>';
}

// === Çalışma araçları (kaydet, bildir, istatistik) ===

// Günlük hedef seçenekleri (0 = hedef yok) ve bir kullanıcının günde açabileceği bildirim sayısı
const DAILY_GOAL_OPTIONS = [0, 10, 20, 40, 60, 100];
const REPORT_DAILY_LIMIT = 20;
const SAVED_QUESTION_LIMIT = 1000;

// Son $days günün (bugün dahil) günlük çözülen soru sayıları: ['2026-12-24' => 12, ...], eskiden yeniye.
// Çözülen soru = o gün biten konu testlerinin soru sayısı + o gün biten denemelerde cevaplanan sorular.
function getDailySolvedCounts($pdo, $userId, $days = 14)
{
    $days = max(1, (int) $days);
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) {
        $out[date('Y-m-d', strtotime("-$i days"))] = 0;
    }
    $from = array_key_first($out) . ' 00:00:00';
    $stmt = $pdo->prepare("SELECT DATE(created_at) AS d, COALESCE(SUM(total_questions), 0) AS n
                           FROM quiz_attempts WHERE user_id = ? AND created_at >= ? GROUP BY DATE(created_at)");
    $stmt->execute([$userId, $from]);
    foreach ($stmt->fetchAll() as $row) {
        if (isset($out[$row['d']])) {
            $out[$row['d']] += (int) $row['n'];
        }
    }
    $stmt = $pdo->prepare("SELECT DATE(finished_at) AS d, COALESCE(SUM(correct_count + wrong_count), 0) AS n
                           FROM mock_exams WHERE user_id = ? AND finished_at >= ? GROUP BY DATE(finished_at)");
    $stmt->execute([$userId, $from]);
    foreach ($stmt->fetchAll() as $row) {
        if (isset($out[$row['d']])) {
            $out[$row['d']] += (int) $row['n'];
        }
    }
    return $out;
}

// Bugün çözülen soru sayısı
function getTodaySolvedCount($pdo, $userId)
{
    $counts = getDailySolvedCounts($pdo, $userId, 1);
    return (int) end($counts);
}

// Sınav geri sayımı: ['name', 'label' => "KPSS Lisans'a", 'days', 'date'] ya da (tarih boş, geçersiz, bugün ya da geçmişse) null.
function getExamCountdown($pdo)
{
    $date = trim(siteSettingGet($pdo, 'exam_date', ''));
    $day = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$day || $day->format('Y-m-d') !== $date) {
        return null;
    }
    $today = new DateTime('today');
    if ($day <= $today) {
        return null;
    }
    $name = trim(siteSettingGet($pdo, 'exam_name', '')) ?: 'KPSS Lisans';
    // Yönelme eki son ünlüye göre seçilir: Lisans'a, Önlisans'a, ALES'e, KPSS'ye
    $suffix = 'e';
    if (preg_match_all('/[aıouAIOUeiöüEİÖÜ]/u', $name, $m)) {
        $suffix = in_array(end($m[0]), ['a', 'ı', 'o', 'u', 'A', 'I', 'O', 'U'], true) ? 'a' : 'e';
    }
    if (preg_match('/[aıoueiöüAIOUEİÖÜ]$/u', $name)) {
        $suffix = 'y' . $suffix;
    } elseif (preg_match('/^[A-ZÇĞİÖŞÜ]+$/u', $name) && !preg_match('/[AEIİOÖUÜ]/u', $name)) {
        // Ünlüsüz kısaltma harf harf okunur: KPSS (ka-pe-se-se) → KPSS’ye
        $suffix = 'ye';
    }
    return ['name' => $name, 'label' => $name . '’' . $suffix, 'days' => (int) $today->diff($day)->days, 'date' => $date];
}

// Kullanıcı bu soruyu görebilir mi (kaydetme ve bildirme için)?
// Açabildiği bir konunun sorusu, yanlış havuzundaki bir soru ya da bitirdiği bir denemenin sorusu olmalı.
function canUseQuestion($pdo, $userId, $questionId)
{
    $questionId = (int) $questionId;
    if ($questionId < 1) {
        return false;
    }
    $stmt = $pdo->prepare("SELECT chapter_id, style FROM questions WHERE id = ?");
    $stmt->execute([$questionId]);
    $question = $stmt->fetch();
    if (!$question) {
        return false;
    }
    // Deneme sorusu ancak o deneme bitince (ya da yanlış havuzuna düşünce) açılır; yoksa cevabı önceden görülürdü
    if (!isOsymStyle($question['style']) && canOpenChapter($pdo, $userId, (int) $question['chapter_id'])) {
        return true;
    }
    $stmt = $pdo->prepare("SELECT 1 FROM wrong_answers WHERE user_id = ? AND question_id = ?");
    $stmt->execute([$userId, $questionId]);
    if ($stmt->fetchColumn()) {
        return true;
    }
    $stmt = $pdo->prepare("SELECT 1 FROM mock_exams WHERE user_id = ? AND finished_at IS NOT NULL
                           AND JSON_CONTAINS(question_ids, CAST(? AS JSON)) LIMIT 1");
    $stmt->execute([$userId, (string) $questionId]);
    return (bool) $stmt->fetchColumn();
}

// Kullanıcının kaydettiği ve açık bildirimi olan soru kimlikleri: ['saved' => [id => true], 'reported' => [id => true]]
function questionToolState($pdo, $userId)
{
    $stmt = $pdo->prepare("SELECT question_id FROM saved_questions WHERE user_id = ?");
    $stmt->execute([$userId]);
    $saved = array_fill_keys(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), true);
    $stmt = $pdo->prepare("SELECT DISTINCT question_id FROM question_reports WHERE user_id = ? AND status = 'acik'");
    $stmt->execute([$userId]);
    $reported = array_fill_keys(array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN)), true);
    return ['saved' => $saved, 'reported' => $reported];
}

function getSavedQuestionCount($pdo, $userId)
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM saved_questions WHERE user_id = ?");
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}

// Soru kartının altındaki "Kaydet" ve "Hata bildir" düğmeleri. $tools: questionToolState çıktısı.
// Düğmeleri js/soru-islem.js çalıştırır; sayfada renderQuestionToolsDialog() çıktısı da bulunmalıdır.
// $withSave false ise yalnızca bildirim düğmesi basılır (kaydedilenler sayfası).
function renderQuestionTools($questionId, array $tools, $withSave = true)
{
    $id = (int) $questionId;
    if ($id < 1) {
        return '';
    }
    $saved = isset($tools['saved'][$id]);
    $reported = isset($tools['reported'][$id]);
    $html = '<div class="soru-arac" data-soru-arac data-soru="' . $id . '">';
    if ($withSave) {
        $html .= '<button class="dugme soru-arac__dugme" type="button" data-soru-kaydet aria-pressed="' . ($saved ? 'true' : 'false') . '">'
            . '<i class="' . ($saved ? 'fa-solid' : 'fa-regular') . ' fa-bookmark" aria-hidden="true"></i><span>' . ($saved ? 'Kaydedildi' : 'Kaydet') . '</span></button>';
    }
    $html .= '<button class="dugme dugme--duz soru-arac__dugme" type="button" data-soru-bildir' . ($reported ? ' disabled' : '') . '>'
        . '<i class="fa-regular fa-flag" aria-hidden="true"></i><span>' . ($reported ? 'Bildirildi' : 'Hata bildir') . '</span></button>'
        . '<span class="soru-arac__durum" role="status"></span>';
    return $html . '</div>';
}

// Hata bildirme penceresi ve düğmeleri çalıştıran betik. Soru araçlarını kullanan sayfa, </body> öncesinde bir kez basar.
function renderQuestionToolsDialog()
{
    $html = '<dialog class="pencere" id="soru-bildir" aria-labelledby="soru-bildir-baslik">'
        . '<form method="post" action="' . e(app_path('soru_islem.php')) . '" data-soru-bildir-form>'
        . '<div class="pencere__bas"><h2 id="soru-bildir-baslik">Hata bildir</h2>'
        . '<button class="dugme dugme--simge dugme--duz" type="button" data-pencere-kapat aria-label="Kapat"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>'
        . '<div class="pencere__govde">'
        . '<div class="uyari uyari--hata" role="alert" data-soru-bildir-hata hidden></div>'
        . '<fieldset class="bildir-neden"><legend>Sorun ne?</legend>';
    $first = true;
    foreach (questionReportReasons() as $key => $label) {
        $html .= '<label class="bildir-neden__secenek"><input type="radio" name="reason" value="' . e($key) . '"' . ($first ? ' required' : '') . '>'
            . '<span>' . e($label) . '</span></label>';
        $first = false;
    }
    $html .= '</fieldset>'
        . '<div class="alan"><label for="soru-bildir-not">Not (isteğe bağlı)</label>'
        . '<textarea class="metin" id="soru-bildir-not" name="note" rows="3" maxlength="500" aria-describedby="soru-bildir-ipucu"></textarea>'
        . '<span class="alan__ipucu" id="soru-bildir-ipucu">En çok 500 karakter. Bildirimin öğretmene iletilir.</span></div>'
        . '</div>'
        . '<div class="pencere__alt"><button class="dugme" type="button" data-pencere-kapat>Vazgeç</button>'
        . '<button class="dugme dugme--ana" type="submit">Bildirimi gönder</button></div>'
        . '</form></dialog>';
    $js = 'js/soru-islem.js';
    return $html . '<script src="' . e(app_path($js)) . '?v=' . (int) @filemtime(APP_ROOT . '/' . $js) . '" data-uc="' . e(app_path('soru_islem.php')) . '" defer></script>';
}
