<?php
// worker.php – arbeitet die Warteschlange ab, unabhängig vom Browser
//
//   php worker.php            läuft, bis nichts mehr zu tun ist (wird von der Web-App gestartet)
//   php worker.php --daemon   läuft dauerhaft (für launchd / systemd / cron @reboot)
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/bootstrap.php';

$daemon = in_array('--daemon', $argv, true);

// Es darf nur ein Worker laufen.
$lock = fopen(Jobs::workDir() . '/worker.lock', 'c');
if (!flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}

Log::app('Worker gestartet' . ($daemon ? ' (Dauerbetrieb)' : ''));
$idle = 0;

while (true) {
    try {
        Jobs::tick();
        $idle = Jobs::hasWork() ? 0 : $idle + 1;
    } catch (Throwable $e) {
        Log::app('Worker-Fehler: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    }
    if (!$daemon && $idle >= 3) break;
    sleep(3);
}

Log::app('Worker beendet – Warteschlange ist leer');
