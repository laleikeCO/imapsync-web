<?php
// Mailer.php – Versand über die Resend-API (https://resend.com)
declare(strict_types=1);

final class Mailer
{
    public static function isConfigured(): bool
    {
        return (bool)Env::get('RESEND_API_KEY') && (bool)Env::get('MAIL_FROM');
    }

    /** @return array{0: bool, 1: string} [Erfolg, Fehlermeldung] */
    public static function send(string $to, string $subject, string $html, string $text): array
    {
        $key  = Env::get('RESEND_API_KEY');
        $from = Env::get('MAIL_FROM');
        if (!$key || !$from) return [false, 'RESEND_API_KEY oder MAIL_FROM fehlt in .env'];

        $ch = curl_init('https://api.resend.com/emails');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT        => 10,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $key, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode([
                'from'    => $from,
                'to'      => [$to],
                'subject' => $subject,
                'html'    => $html,
                'text'    => $text,
            ]),
        ]);
        $body   = curl_exec($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err    = curl_error($ch);

        if ($body === false) return [false, 'Resend nicht erreichbar: ' . $err];
        if ($status >= 200 && $status < 300) return [true, ''];

        $json = json_decode((string)$body, true);
        return [false, "Resend HTTP $status: " . ($json['message'] ?? substr((string)$body, 0, 200))];
    }

    public static function sendLoginCode(string $to, string $code): array
    {
        $safe = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
        $html = '<div style="font-family:system-ui,Segoe UI,Roboto,Arial,sans-serif;font-size:16px;line-height:1.5;color:#0f172a">'
              . '<p>Dein Login-Code für imapsync:</p>'
              . '<p style="font-size:32px;letter-spacing:8px;font-weight:700;margin:16px 0">' . $safe . '</p>'
              . '<p>Der Code ist 5 Minuten gültig. Wenn du ihn nicht angefordert hast, kannst du diese Mail ignorieren.</p>'
              . '</div>';
        $text = "Dein Login-Code für imapsync: $code\n\nDer Code ist 5 Minuten gültig.";
        return self::send($to, 'Dein Login-Code für imapsync', $html, $text);
    }
}
