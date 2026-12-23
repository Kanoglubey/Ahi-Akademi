<?php
// E-posta gönderimi. SMTP bilgileri config.local.php'den okunur.
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/PHPMailer/Exception.php';
require_once __DIR__ . '/PHPMailer/PHPMailer.php';
require_once __DIR__ . '/PHPMailer/SMTP.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Ortak SMTP ayarlarıyla hazır bir PHPMailer nesnesi döndürür.
function makeMailer($fromName)
{
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = app_config('smtp_host');
    $mail->SMTPAuth = true;
    $mail->Username = app_config('smtp_user');
    $mail->Password = app_config('smtp_pass');
    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
    $mail->Port = (int) app_config('smtp_port');
    $mail->CharSet = 'UTF-8';
    $mail->Timeout = 10;
    $mail->setFrom(app_config('mail_from'), $fromName);
    $mail->isHTML(true);
    return $mail;
}

function sendResetEmail($userEmail, $token)
{
    try {
        $mail = makeMailer('AHİ AKADEMİ Destek');
        $mail->addAddress($userEmail);
        $mail->Subject = 'Şifre Sıfırlama Talebi';

        $resetLink = rtrim(app_config('app_url'), '/') . '/reset-password.php?token=' . urlencode($token);

        $mail->Body = "
            <div style='background:#f4f4f4; padding:20px; font-family:sans-serif;'>
                <div style='background:#fff; max-width:500px; margin:0 auto; padding:20px; border-radius:8px; border:1px solid #ddd;'>
                    <h2 style='color:#333; text-align:center;'>Şifreni Sıfırla</h2>
                    <p>Merhaba,</p>
                    <p>Hesabın için şifre sıfırlama talebi aldık. Aşağıdaki butona tıklayarak yeni şifreni belirleyebilirsin. Bağlantı 1 saat geçerlidir.</p>
                    <div style='text-align:center; margin:20px 0;'>
                        <a href='$resetLink' style='background:#3b82f6; color:#fff; padding:12px 24px; text-decoration:none; border-radius:5px; font-weight:bold;'>Yeni Şifre Belirle</a>
                    </div>
                    <p style='font-size:12px; color:#999; text-align:center;'>Bu işlemi sen yapmadıysan dikkate alma.</p>
                </div>
            </div>
        ";
        $mail->AltBody = "Şifreni sıfırlamak için: $resetLink";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('Şifre sıfırlama e-postası gönderilemedi: ' . $e->getMessage());
        return false;
    }
}

function sendContactEmail($name, $email, $message)
{
    try {
        $mail = makeMailer('AHİ AKADEMİ İletişim');
        $mail->addAddress(app_config('mail_to'));
        $mail->addReplyTo($email, $name);

        // Form alanları HTML olarak gömülmeden önce kaçırılır.
        $safeName = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        $safeEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));

        $mail->Subject = 'Yeni İletişim Mesajı: ' . $name;
        $mail->Body = "
            <h3>Yeni İletişim Formu Mesajı</h3>
            <p><strong>Gönderen:</strong> $safeName ($safeEmail)</p>
            <p><strong>Mesaj:</strong></p>
            <blockquote style='border-left: 4px solid #3b82f6; padding-left: 10px; color: #555;'>$safeMessage</blockquote>
        ";
        $mail->AltBody = "Gönderen: $name ($email)\n\n$message";

        $mail->send();
        return true;
    } catch (Exception $e) {
        error_log('İletişim e-postası gönderilemedi: ' . $e->getMessage());
        return false;
    }
}
