<?php
// Auth.php – OTP-Login
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');

class Auth
{
    private static string $whitelist    = '';
    private static string $attemptsFile = '';

    private static function init(): void
    {
        self::$whitelist    = __DIR__ . '/protected/allowed_emails.txt';
        self::$attemptsFile = __DIR__ . '/protected/login_attempts.json';
    }

    // --- Whitelist ---

    private static function emailHash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    private static function isAllowed(string $email): bool
    {
        self::init();
        if (!is_file(self::$whitelist)) return false;
        $hash  = self::emailHash($email);
        $lines = file(self::$whitelist, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') continue;
            if ($line === $hash) return true;
        }
        return false;
    }

    // --- Brute-Force-Schutz ---

    private static function loadAttempts(): array
    {
        self::init();
        if (!is_file(self::$attemptsFile)) return [];
        $raw = file_get_contents(self::$attemptsFile) ?: '[]';
        return json_decode($raw, true) ?: [];
    }

    private static function saveAttempts(array $data): void
    {
        file_put_contents(
            self::$attemptsFile,
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }

    private static function ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }

    private static function isBlocked(): bool
    {
        $a     = self::loadAttempts();
        $until = (int)($a[self::ip()]['blocked_until'] ?? 0);
        return time() < $until;
    }

    private static function registerFail(): void
    {
        $a  = self::loadAttempts();
        $ip = self::ip();
        $e  = $a[$ip] ?? ['count' => 0, 'blocked_until' => 0];
        $e['count'] = (int)$e['count'] + 1;
        if ($e['count'] >= 3) {
            $e['blocked_until'] = time() + 15 * 60;
            $e['count'] = 0;
        }
        $a[$ip] = $e;
        self::saveAttempts($a);
    }

    private static function resetFails(): void
    {
        $a = self::loadAttempts();
        unset($a[self::ip()]);
        self::saveAttempts($a);
    }

    // --- Öffentliche API ---

    public static function requestCode(string $email): array
    {
        if (self::isBlocked()) {
            return ['status' => 'error', 'message' => 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['status' => 'error', 'message' => 'Ungültige E-Mail-Adresse.'];
        }
        if (!self::isAllowed($email)) {
            self::registerFail();
            return ['status' => 'error', 'message' => 'E-Mail nicht zugelassen.'];
        }

        $code = str_pad((string)random_int(0, 9999), 4, '0', STR_PAD_LEFT);
        $_SESSION['auth_email']     = $email;
        $_SESSION['auth_code']      = $code;
        $_SESSION['auth_code_time'] = time();

        [$ok, $err] = Mailer::sendOtp($email, $code);
        if (!$ok) {
            error_log('[auth_otp_fail] to=' . $email . ' err=' . $err);
            error_log('[auth_otp_code] DEV-FALLBACK code=' . $code . ' to=' . $email);
            return ['status' => 'ok', 'message' => 'Code gesendet. (Mail fehlgeschlagen – Code im Server-Log)'];
        }

        return ['status' => 'ok', 'message' => 'Code gesendet.'];
    }

    public static function verifyCode(string $input): array
    {
        if (self::isBlocked()) {
            return ['status' => 'error', 'message' => 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.'];
        }

        $code  = (string)($_SESSION['auth_code'] ?? '');
        $time  = (int)($_SESSION['auth_code_time'] ?? 0);
        $email = (string)($_SESSION['auth_email'] ?? '');

        if ($code === '' || (time() - $time) > 300) {
            session_unset();
            session_destroy();
            return ['status' => 'error', 'message' => 'Code abgelaufen. Bitte erneut anfordern.'];
        }

        $input = preg_replace('/\D/', '', $input);

        if ($input === $code) {
            $_SESSION['user_email'] = $email;
            unset($_SESSION['auth_email'], $_SESSION['auth_code'], $_SESSION['auth_code_time']);
            self::resetFails();
            return ['status' => 'verified'];
        }

        self::registerFail();
        return ['status' => 'error', 'message' => 'Falscher Code.'];
    }

    public static function isAuthed(): bool
    {
        return !empty($_SESSION['user_email']);
    }

    public static function require(): void
    {
        if (!self::isAuthed()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['status' => 'error', 'message' => 'Nicht angemeldet.']);
            exit;
        }
    }
}
