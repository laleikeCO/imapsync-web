<?php
// index.php – Front Controller
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');
ini_set('log_errors', '1');
ini_set('error_log', __DIR__ . '/protected/app-error.log');

session_start();

// Verzeichnisse anlegen falls nicht vorhanden
foreach ([__DIR__ . '/protected', __DIR__ . '/protected/logs', __DIR__ . '/views'] as $dir) {
    if (!is_dir($dir)) mkdir($dir, 0775, true);
}

require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/Config.php';
require_once __DIR__ . '/Mailer.php';
require_once __DIR__ . '/Auth.php';

// Shared helper (auch in api.php verfügbar)
function loadAccounts(): array
{
    $file = __DIR__ . '/protected/accounts.json';
    if (!is_file($file)) return [];
    $raw = file_get_contents($file) ?: '[]';
    return json_decode($raw, true) ?: [];
}

// Sync-Fortschritt aus der letzten "msg …"-Zeile des Logs lesen (nur Anzeige, wird nicht gespeichert)
// Format: "… 113.600 MiB copied ETA: … 315 s  233/701 msgs left"
function syncProgress(int $id): ?array
{
    $file = __DIR__ . "/protected/logs/{$id}.log";
    if (!is_file($file)) return null;
    $size = filesize($file);
    $fh   = fopen($file, 'r');
    if (!$fh) return null;
    fseek($fh, max(0, $size - 8192));
    $tail = (string)stream_get_contents($fh);
    fclose($fh);

    $re = '/([\d.]+) MiB copied ETA: .*?\s(\d+) s\s+(\d+)\/(\d+) msgs left/';
    if (!preg_match_all($re, $tail, $m, PREG_SET_ORDER)) return null;
    $last = end($m);
    return [
        'mib'   => (float)$last[1],
        'eta_s' => (int)$last[2],
        'left'  => (int)$last[3],
        'total' => (int)$last[4],
    ];
}

function withProgress(array $accounts): array
{
    foreach ($accounts as &$acc) {
        $acc['progress'] = $acc['status'] === 'running' ? syncProgress((int)$acc['id']) : null;
    }
    unset($acc);
    return $accounts;
}

header_remove('X-Powered-By');

// POST → API
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require __DIR__ . '/api.php';
    exit;
}

// Logout
if (isset($_GET['logout'])) {
    session_unset();
    session_destroy();
    header('Location: /');
    exit;
}

$isAuthed     = Auth::isAuthed();
$isConfigured = Config::isConfigured();

// View bestimmen
$view = 'login';
if ($isAuthed && !$isConfigured) $view = 'setup';
if ($isAuthed && $isConfigured)  $view = 'dashboard';
if ($isAuthed && isset($_GET['view']) && $_GET['view'] === 'setup') $view = 'setup';

ob_start();
require __DIR__ . '/views/' . $view . '.php';
$content = ob_get_clean();
?>
<!DOCTYPE html>
<html lang="de" class="dark">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>imapsync</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>tailwind.config = { darkMode: 'class' }</script>
  <style>
    body { font-family: system-ui, -apple-system, sans-serif; }
    .badge { display: inline-flex; align-items: center; padding: 3px 12px; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; letter-spacing: 0.04em; text-transform: uppercase; }
    .badge-pending  { background: rgb(51 65 85 / .5); color: #94a3b8; }
    .badge-checking { background: rgb(120 53 15 / .5); color: #fcd34d; }
    .badge-checked  { background: rgb(23 37 84 / .5);  color: #93c5fd; }
    .badge-running  { background: rgb(30 58 138 / .5); color: #60a5fa; }
    .badge-done     { background: rgb(5 46 22 / .5);   color: #4ade80; }
    .badge-error    { background: rgb(127 29 29 / .5); color: #f87171; }
    .badge-check_error { background: rgb(127 29 29 / .5); color: #f87171; }
    @keyframes spin     { to { transform: rotate(360deg); } }
    @keyframes ringPulse { 0%,100% { opacity:1; } 50% { opacity:.4; } }
    .spinner { display: inline-block; width: 12px; height: 12px; border: 2px solid currentColor; border-top-color: transparent; border-radius: 50%; animation: spin .6s linear infinite; }
  </style>
</head>
<body class="bg-slate-950 text-slate-100 min-h-screen">
<?php echo $content; ?>
</body>
</html>
