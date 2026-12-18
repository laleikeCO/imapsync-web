<?php
// Log.php – Anwendungs- und Audit-Log im Format [YYYY-MM-DD HH:MM:SS] Nachricht
declare(strict_types=1);

final class Log
{
    private const MAX_BYTES = 2_000_000;

    /** Technische Ereignisse und Fehler. */
    public static function app(string $msg): void
    {
        self::write('app.log', $msg);
    }

    /** Wer hat wann was ausgelöst (Start, Stopp, Leeren, Löschen, Login). */
    public static function audit(string $msg): void
    {
        $who = $_SESSION['user_email'] ?? (PHP_SAPI === 'cli' ? 'worker' : '-');
        self::write('audit.log', "[$who] $msg");
    }

    private static function write(string $name, string $msg): void
    {
        $file = DATA_DIR . '/' . $name;
        if (is_file($file) && filesize($file) > self::MAX_BYTES) {
            @rename($file, $file . '.1');
        }
        $msg = str_replace(["\r", "\n"], ' ', $msg);
        @file_put_contents($file, '[' . date('Y-m-d H:i:s') . '] ' . $msg . "\n", FILE_APPEND | LOCK_EX);
    }
}
