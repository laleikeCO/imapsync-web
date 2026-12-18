<?php
// index.php – Front Controller: GET rendert eine Ansicht, POST geht an api.php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

if (PHP_SAPI === 'cli') exit(1);

Auth::startSession();

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
// Keine Inline-Skripte: alles JavaScript liegt in /assets, Tailwind kommt von einer festen CDN-Version.
header("Content-Security-Policy: default-src 'self'; script-src 'self' https://cdn.tailwindcss.com; "
     . "style-src 'self' 'unsafe-inline'; img-src 'self' data:; connect-src 'self'; "
     . "frame-ancestors 'none'; base-uri 'none'; form-action 'self'");

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/api.php';
    exit;
}

try {
    $authed = Auth::isAuthed();
    $view   = 'login';
    $boot   = [];

    if ($authed) {
        Accounts::importLegacy();
        $view = Settings::isConfigured() && ($_GET['view'] ?? '') !== 'setup' ? 'dashboard' : 'setup';
        $boot = [
            'user'     => $_SESSION['user_email'],
            'settings' => Settings::all(),
        ];
        if ($view === 'dashboard') {
            Jobs::tick();
            if (Jobs::hasWork()) Jobs::ensureWorker();
            $boot += [
                'accounts' => Accounts::publicList(),
                'worker'   => Jobs::workerRunning(),
                'has_work' => Jobs::hasWork(),
                'now'      => time(),
            ];
        }
    }
    $csrf = Auth::csrfToken();
    require __DIR__ . '/views/layout.php';
} catch (Throwable $e) {
    Log::app('Fehler beim Seitenaufbau: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    if (!headers_sent()) http_response_code(500);
    echo '<!DOCTYPE html><html lang="de"><meta charset="utf-8"><title>imapsync – Fehler</title>'
       . '<body style="font-family:system-ui;background:#020617;color:#e2e8f0;padding:3rem">'
       . '<h1>Die Seite konnte nicht geladen werden</h1><p>Details stehen in <code>protected/app.log</code>.</p></body></html>';
}
