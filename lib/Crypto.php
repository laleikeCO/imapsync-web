<?php
// Crypto.php – verschlüsselt Postfach-Passwörter in der Datenbank (AES-256-GCM)
declare(strict_types=1);

final class Crypto
{
    private static ?string $key = null;

    private static function key(): string
    {
        if (self::$key !== null) return self::$key;

        $env = Env::get('APP_KEY');
        if ($env) {
            $raw = base64_decode($env, true);
            if ($raw === false || strlen($raw) !== 32) {
                throw new AppError('APP_KEY in .env ist ungültig (erwartet: 32 Bytes, base64).', 'config', 500);
            }
            return self::$key = $raw;
        }

        // Kein APP_KEY gesetzt: Schlüsseldatei im Datenverzeichnis anlegen
        $file = DATA_DIR . '/app.key';
        if (!is_file($file)) {
            file_put_contents($file, base64_encode(random_bytes(32)), LOCK_EX);
            chmod($file, 0600);
        }
        $raw = base64_decode(trim((string)file_get_contents($file)), true);
        if ($raw === false || strlen($raw) !== 32) {
            throw new AppError('Schlüsseldatei app.key ist beschädigt.', 'config', 500);
        }
        return self::$key = $raw;
    }

    public static function encrypt(string $plain): string
    {
        if ($plain === '') return '';
        $iv = random_bytes(12);
        $ct = openssl_encrypt($plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag);
        return 'v1:' . base64_encode($iv . $tag . $ct);
    }

    public static function decrypt(string $stored): string
    {
        if ($stored === '') return '';
        if (!str_starts_with($stored, 'v1:')) {
            throw new AppError('Unbekanntes Format eines gespeicherten Passworts.', 'crypto', 500);
        }
        $raw = base64_decode(substr($stored, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            throw new AppError('Gespeichertes Passwort ist beschädigt.', 'crypto', 500);
        }
        $plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
        if ($plain === false) {
            throw new AppError('Passwort lässt sich nicht entschlüsseln – wurde der Schlüssel (APP_KEY / app.key) geändert?', 'crypto', 500);
        }
        return $plain;
    }
}
