<?php
// Mailer.php
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;

class Mailer
{
    public static function send(
        string $to,
        string $subject,
        string $html,
        ?array $cfgOverride = null
    ): array {
        $cfg = $cfgOverride ?? Config::get('smtp');
        if (!$cfg) return [false, 'SMTP nicht konfiguriert'];

        $mail = new PHPMailer(true);

        try {
            $mail->isSMTP();
            $mail->Host    = (string)($cfg['host'] ?? '');
            $mail->Port    = (int)($cfg['port'] ?? 587);
            $mail->Timeout = 10;
            $mail->CharSet = 'UTF-8';

            $enc = strtolower((string)($cfg['encryption'] ?? 'tls'));
            if ($enc === 'ssl') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
            } elseif ($enc === 'tls') {
                $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
            } else {
                $mail->SMTPSecure = false;
                $mail->SMTPAutoTLS = false;
            }

            $mail->SMTPAuth = !empty($cfg['auth']);
            if ($mail->SMTPAuth) {
                $mail->Username = (string)($cfg['username'] ?? '');
                $mail->Password = (string)($cfg['password'] ?? '');
            }

            $mail->SMTPDebug  = SMTP::DEBUG_OFF;

            $mail->setFrom(
                (string)($cfg['from_email'] ?? $cfg['username'] ?? ''),
                (string)($cfg['from_name'] ?? 'imapsync')
            );
            $mail->addAddress(trim($to));

            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body    = $html;
            $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '<br />'], "\n", $html));

            $mail->send();
            return [true, ''];
        } catch (Throwable $e) {
            $err = $e->getMessage() . ' | ' . $mail->ErrorInfo;
            error_log('[mailer] ' . $err);
            return [false, $err];
        }
    }

    public static function sendOtp(string $to, string $code): array
    {
        $html = '<div style="font-family:system-ui,Segoe UI,Roboto,Arial,sans-serif;font-size:16px;line-height:1.5">
  <p>Hi,</p>
  <p>dein Login-Code lautet:</p>
  <p style="font-size:32px;letter-spacing:8px;font-weight:700;margin:16px 0;font-variant-numeric:tabular-nums">'
            . htmlspecialchars($code, ENT_QUOTES, 'UTF-8') .
            '</p>
  <p>Gültig für 5 Minuten.</p>
</div>';
        return self::send($to, 'Dein Login-Code', $html);
    }
}
