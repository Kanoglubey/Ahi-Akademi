<?php
// DOCX dosyasındaki paragraf, başlık ve listeleri HTML'e çevirir (konu editörü kullanır).
require 'db.php';
require 'functions.php';

header('Content-Type: application/json; charset=utf-8');

function docxFail(int $code, string $message): void
{
    http_response_code($code);
    echo json_encode(['error' => $message]);
    exit;
}

$role = null;
if (isset($_SESSION['user_id'])) {
    $stmt = $pdo->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $role = $stmt->fetchColumn();
}
if (!in_array($role, ['teacher', 'admin'], true)) {
    docxFail(403, 'Yetkisiz erişim');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    docxFail(405, 'Geçersiz istek');
}
if (!csrf_check()) {
    docxFail(403, 'Oturum doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
}

const DOCX_MAX_UPLOAD = 5 * 1024 * 1024;
// Sıkıştırılmış küçük bir dosya açılınca belleği doldurmasın (zip bombası).
const DOCX_MAX_XML = 20 * 1024 * 1024;

if (!isset($_FILES['docx']) || !is_array($_FILES['docx']) || $_FILES['docx']['error'] !== UPLOAD_ERR_OK
    || !is_uploaded_file($_FILES['docx']['tmp_name'])) {
    docxFail(400, 'Dosya yüklenemedi');
}

$file = $_FILES['docx'];
if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'docx') {
    docxFail(400, 'Sadece .docx dosyası kabul edilir');
}
if ($file['size'] > DOCX_MAX_UPLOAD) {
    docxFail(400, 'Dosya 5MB\'dan büyük olamaz');
}

$zip = new ZipArchive();
if ($zip->open($file['tmp_name'], ZipArchive::RDONLY) !== true) {
    docxFail(400, 'Dosya açılamadı');
}

$stat = $zip->statName('word/document.xml');
if ($stat === false) {
    $zip->close();
    docxFail(400, 'Geçersiz DOCX formatı');
}
if ($stat['size'] > DOCX_MAX_XML) {
    $zip->close();
    docxFail(400, 'Belge içeriği çok büyük');
}
// Başlıktaki boyut yalan söylüyor olabilir: okurken de sınırla.
$xml = $zip->getFromName('word/document.xml', DOCX_MAX_XML + 1);
$zip->close();

if ($xml === false || strlen($xml) > DOCX_MAX_XML) {
    docxFail(400, 'Geçersiz DOCX formatı');
}

echo json_encode(['html' => docxXmlToHtml($xml)]);

// -------------------------------------------------------------------
function docxXmlToHtml(string $xml): string
{
    $dom = new DOMDocument();
    if (!@$dom->loadXML($xml, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET)) {
        return '';
    }

    $ns   = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    $body = $dom->getElementsByTagNameNS($ns, 'body')->item(0);
    if (!$body) return '';

    $html       = '';
    $listBuffer = [];

    foreach ($body->childNodes as $node) {
        if ($node->localName !== 'p') {
            if ($listBuffer) {
                $html .= flushList($listBuffer);
                $listBuffer = [];
            }
            if ($node->localName === 'tbl') {
                $html .= tableToHtml($node, $ns);
            }
            continue;
        }

        $style  = getParagraphStyle($node, $ns);
        $text   = getParagraphText($node, $ns);
        $isList = isListItem($node, $ns);

        if ($text === '') continue;

        if ($isList) {
            $listBuffer[] = $text;
            continue;
        }

        if ($listBuffer) {
            $html .= flushList($listBuffer);
            $listBuffer = [];
        }

        $headingStyles = ['Heading1','Heading2','Heading3','1','2','3',
                          'Başlık1','Başlık2','Başlık3','Ba_lk1','Ba_lk2','Ba_lk3'];
        // Türkçe Word stil kimliğini "Balk1" diye yazar (ş ve ı düşer)
        if (in_array($style, $headingStyles, true) || preg_match('/^(heading|ba.?l.?k)\s*[1-3]$/iu', $style)) {
            $html .= "<h3>$text</h3>\n";
        } else {
            $html .= "<p>$text</p>\n";
        }
    }

    if ($listBuffer) {
        $html .= flushList($listBuffer);
    }

    return $html;
}

function flushList(array $items): string
{
    $out = "<ul>\n";
    foreach ($items as $li) $out .= "  <li>$li</li>\n";
    $out .= "</ul>\n";
    return $out;
}

// Word tablosu: ilk satır başlık sayılır, hücredeki paragraflar satır sonuyla birleşir.
function tableToHtml(DOMNode $tbl, string $ns): string
{
    $rows = '';
    $first = true;
    foreach ($tbl->childNodes as $tr) {
        if ($tr->localName !== 'tr') continue;
        $cells = '';
        foreach ($tr->childNodes as $tc) {
            if ($tc->localName !== 'tc') continue;
            $parts = [];
            foreach ($tc->childNodes as $p) {
                if ($p->localName !== 'p') continue;
                $t = getParagraphText($p, $ns);
                if ($t !== '') $parts[] = $t;
            }
            $tag = $first ? 'th' : 'td';
            $cells .= "<$tag>" . implode('<br>', $parts) . "</$tag>";
        }
        if ($cells === '') continue;
        $rows .= $first ? "<thead><tr>$cells</tr></thead>\n<tbody>\n" : "<tr>$cells</tr>\n";
        $first = false;
    }
    return $rows === '' ? '' : "<table>\n$rows</tbody>\n</table>\n";
}

function getParagraphStyle(DOMNode $p, string $ns): string
{
    $pPr = $p->getElementsByTagNameNS($ns, 'pPr')->item(0);
    if (!$pPr) return 'Normal';
    $pStyle = $pPr->getElementsByTagNameNS($ns, 'pStyle')->item(0);
    if (!$pStyle) return 'Normal';
    return $pStyle->getAttributeNS($ns, 'val');
}

function isListItem(DOMNode $p, string $ns): bool
{
    $pPr = $p->getElementsByTagNameNS($ns, 'pPr')->item(0);
    if (!$pPr) return false;
    return $pPr->getElementsByTagNameNS($ns, 'numPr')->length > 0;
}

function isBoldRun(?DOMNode $rPr, string $ns): bool
{
    if (!$rPr) return false;
    $b = $rPr->getElementsByTagNameNS($ns, 'b')->item(0);
    if (!$b) return false;
    // <w:b w:val="0"/> kalınlığı kapatır
    $val = strtolower($b->getAttributeNS($ns, 'val'));
    return !in_array($val, ['0', 'false', 'off'], true);
}

function getParagraphText(DOMNode $p, string $ns): string
{
    $text = '';
    foreach ($p->getElementsByTagNameNS($ns, 'r') as $run) {
        $isBold = isBoldRun($run->getElementsByTagNameNS($ns, 'rPr')->item(0), $ns);
        foreach ($run->getElementsByTagNameNS($ns, 't') as $t) {
            $val   = htmlspecialchars($t->nodeValue, ENT_QUOTES, 'UTF-8');
            $text .= $isBold ? "<strong>$val</strong>" : $val;
        }
    }
    return trim($text);
}
