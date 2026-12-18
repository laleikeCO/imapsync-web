<?php
// Auth.php – Login per E-Mail-Code, Session- und CSRF-Schutz
declare(strict_types=1);

final class Auth
{
    private const CODE_TTL     = 300;    // Code 5 Minuten gültig
    private const MAX_TRIES    = 3;      // Versuche pro Code
    private const WINDOW       = 900;    // Zeitfenster für Limits: 15 Minuten
    private const IDLE_TIMEOUT = 7200;   // 2 Stunden ohne Anfrage
    private const MAX_LIFETIME = 43200;  // 12 Stunden insgesamt

    public const GENERIC_SENT = 'Wenn die Adresse zugelassen ist, wurde ein Code gesendet.';

    // --- Session ---

    public static function startSession(): void
    {
        $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        ini_set('session.use_strict_mode', '1');
        ini_set('session.gc_maxlifetime', (string)self::MAX_LIFETIME);
        session_name('imapsync');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();

        if (!empty($_SESSION['user_email'])) {
            $now = time();
            if ($now - (int)($_SESSION['last_seen'] ?? 0) > self::IDLE_TIMEOUT
                || $now - (int)($_SESSION['login_at'] ?? 0) > self::MAX_LIFETIME) {
                self::logout();
                session_start();
            } else {
                $_SESSION['last_seen'] = $now;
            }
        }
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
    }

    public static function isAuthed(): bool
    {
        return !empty($_SESSION['user_email']);
    }

    public static function requireLogin(): void
    {
        if (!self::isAuthed()) throw new AppError('Nicht angemeldet oder Sitzung abgelaufen.', 'auth', 401);
    }

    // --- CSRF ---

    public static function csrfToken(): string
    {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }

    public static function checkCsrf(): void
    {
        $sent = (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if ($sent === '' || !hash_equals(self::csrfToken(), $sent)) {
            throw new AppError('Sicherheits-Token ungültig. Bitte die Seite neu laden.', 'csrf', 403);
        }
    }

    // --- Whitelist und Limits ---

    private static function emailHash(string $email): string
    {
        return hash('sha256', strtolower(trim($email)));
    }

    private static function isAllowed(string $email): bool
    {
        $file = DATA_DIR . '/allowed_emails.txt';
        if (!is_file($file) || !is_readable($file)) return false;
        $hash = self::emailHash($email);
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = strtolower(trim($line));
            if ($line === '' || $line[0] === '#') continue;
            if (hash_equals($line, $hash)) return true;
        }
        return false;
    }

    private static function ip(): string
    {
        return (string)($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    }

    private static function record(string $kind, string $key): void
    {
        Db::run('DELETE FROM auth_events WHERE ts < ?', [time() - 86400]);
        Db::run('INSERT INTO auth_events (kind, key, ts) VALUES (?, ?, ?)', [$kind, $key, time()]);
    }

    private static function count(string $kind, string $key): int
    {
        return (int)Db::run('SELECT COUNT(*) FROM auth_events WHERE kind = ? AND key = ? AND ts > ?',
            [$kind, $key, time() - self::WINDOW])->fetchColumn();
    }

    private static function assertNotBlocked(): void
    {
        if (self::count('verify_fail', self::ip()) >= 5) {
            throw new AppError('Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.', 'blocked', 429);
        }
    }

    private static function devFallback(): bool
    {
        return Env::bool('DEV_LOGIN_LOG') && in_array(self::ip(), ['127.0.0.1', '::1'], true);
    }

    // --- Login ---

    /** Fordert einen Code an. Antwortet für unbekannte Adressen gleich wie für zugelassene. */
    public static function requestCode(string $email): string
    {
        self::assertNotBlocked();
        $email = trim($email);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new AppError('Bitte eine gültige E-Mail-Adresse eingeben.', 'validation');
        }
        if (self::count('code_req', self::ip()) >= 5) {
            throw new AppError('Zu viele Anfragen. Bitte in 15 Minuten erneut versuchen.', 'blocked', 429);
        }
        self::record('code_req', self::ip());
        unset($_SESSION['pending']);

        if (!self::isAllowed($email)) {
            Log::app('Login-Code für nicht zugelassene Adresse angefordert (IP ' . self::ip() . ')');
            return self::GENERIC_SENT;
        }

        $hash = self::emailHash($email);
        if (self::count('code_mail', $hash) >= 3) {
            Log::app('Login-Code nicht gesendet: Limit pro Adresse erreicht');
            return self::GENERIC_SENT;
        }
        self::record('code_mail', $hash);

        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $_SESSION['pending'] = [
            'email' => $email,
            'hash'  => password_hash($code, PASSWORD_DEFAULT),
            'time'  => time(),
            'tries' => 0,
        ];

        [$ok, $err] = Mailer::sendLoginCode($email, $code);
        if ($ok) return self::GENERIC_SENT;

        Log::app('Login-Code konnte nicht gesendet werden: ' . $err);
        if (self::devFallback()) {
            Log::app("[dev-login] Code $code (nur weil DEV_LOGIN_LOG=1 und Zugriff von localhost)");
            return self::GENERIC_SENT . ' (Entwicklungsmodus: Code steht in protected/app.log)';
        }
        unset($_SESSION['pending']);
        throw new AppError('Der Login-Code konnte nicht gesendet werden. Details stehen in protected/app.log.', 'mail', 502);
    }

    public static function verifyCode(string $input): void
    {
        self::assertNotBlocked();
        $p     = $_SESSION['pending'] ?? null;
        $input = preg_replace('/\D/', '', $input) ?? '';
        $fail  = new AppError('Falscher oder abgelaufener Code.', 'code');

        if (!$p || time() - (int)$p['time'] > self::CODE_TTL || (int)$p['tries'] >= self::MAX_TRIES) {
            unset($_SESSION['pending']);
            self::record('verify_fail', self::ip());
            throw $fail;
        }

        if (!password_verify($input, $p['hash'])) {
            $_SESSION['pending']['tries'] = (int)$p['tries'] + 1;
            self::record('verify_fail', self::ip());
            throw $fail;
        }

        session_regenerate_id(true);
        unset($_SESSION['pending']);
        $_SESSION['user_email'] = $p['email'];
        $_SESSION['login_at']   = time();
        $_SESSION['last_seen']  = time();
        $_SESSION['csrf']       = bin2hex(random_bytes(32));
        Log::audit('Login');
    }
}
