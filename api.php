<?php
// api.php – API-Endpunkte
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');
set_time_limit(30);

function json_out(array $data): void
{
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// --- Helpers für accounts.json ---

// loadAccounts() wird in index.php definiert (shared); hier nur im Direktaufruf-Fall definieren
if (!function_exists('loadAccounts')) {
    function loadAccounts(): array
    {
        $file = __DIR__ . '/protected/accounts.json';
        if (!is_file($file)) return [];
        $raw = file_get_contents($file) ?: '[]';
        return json_decode($raw, true) ?: [];
    }
}

function saveAccounts(array $accounts): void
{
    file_put_contents(
        __DIR__ . '/protected/accounts.json',
        json_encode($accounts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
        LOCK_EX
    );
}

function loadConfig(): array
{
    return Config::all();
}

// --- Prozess-Helpers ---

function isPidAlive(int $pid): bool
{
    if ($pid <= 0) return false;
    exec("ps -p $pid -o pid= 2>/dev/null", $out);
    return !empty($out);
}

function imapsyncPath(): string
{
    $cfg = Config::get('imapsync_path', '');
    if ($cfg && is_executable($cfg)) return $cfg;

    foreach (['/opt/homebrew/bin/imapsync', '/usr/local/bin/imapsync', '/usr/bin/imapsync'] as $p) {
        if (is_executable($p)) return $p;
    }
    return 'imapsync';
}

// Eigenes Temp-Verzeichnis: der Default ($HOME/tmp) ist für den Webserver-User nicht beschreibbar
function imapsyncTmpDir(): string
{
    $dir = __DIR__ . '/protected/tmp';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    return $dir;
}

function buildImapsyncCmd(array $account, array $config, bool $dryRun = false): string
{
    $bin = imapsyncPath();

    $cmd = escapeshellarg($bin)
        . ' --host1 ' . escapeshellarg($config['source_host'])
        . ' --port1 ' . (int)$config['source_port'];

    if (!empty($config['source_ssl'])) $cmd .= ' --ssl1';

    $cmd .= ' --user1 '     . escapeshellarg(($account['old_username'] ?? '') ?: $account['email'])
          . ' --password1 ' . escapeshellarg($account['old_password'])
          . ' --host2 '     . escapeshellarg($config['target_host'])
          . ' --port2 '     . (int)$config['target_port'];

    if (!empty($config['target_ssl'])) $cmd .= ' --ssl2';

    $cmd .= ' --user2 '     . escapeshellarg($account['new_username'])
          . ' --password2 ' . escapeshellarg($account['new_password'])
          . ' --nolog'
          . ' --tmpdir '    . escapeshellarg(imapsyncTmpDir())
          . ' --automap'
          . ' --useuid'
          . ' --delete2duplicates';

    if ($dryRun) {
        $cmd .= ' --dry';
    }
    // imapsync prüft Nachrichtengrößen standardmäßig (--skipsize würde es deaktivieren)

    return $cmd;
}

function startProcess(string $cmd, string $logFile): int
{
    // Kein nohup: unter macOS bricht es ab, wenn Apache als launchd-Dienst läuft
    // ("can't detach from console") und imapsync startet nie.
    $full = $cmd . ' > ' . escapeshellarg($logFile) . ' 2>&1 < /dev/null & echo $!';
    exec($full, $out);
    return (int)($out[0] ?? 0);
}

function parseImapsyncStats(string $log): array
{
    $bytes    = null;
    $messages = null;

    // Host1-Gesamtgröße (Quellpostfach) – primäre Quelle im Dry-Run
    // Format imapsync 2.x: "Host1 Total size:    875337613 bytes"
    $bytePatterns = [
        '/^Host1 Total size:\s+(\d+)\s+bytes/im',
        '/Transfer size in total\s*:\s*(\d+)/i',
        '/Total bytes transferred\s*:\s*(\d+)/i',
        '/Transfer size\s+(\d+)\s+bytes/i',
    ];
    foreach ($bytePatterns as $p) {
        if (preg_match($p, $log, $m) && (int)$m[1] > 0) { $bytes = (int)$m[1]; break; }
    }

    // Host1-Nachrichtenanzahl (Quellpostfach)
    // Format imapsync 2.x: "Host1 Nb messages:    1051 messages"
    $msgPatterns = [
        '/^Host1 Nb messages:\s+(\d+)\s+messages/im',
        '/Nb messages transferred in total\s*:\s*(\d+)/i',
        '/Messages transferred\s*:\s*(\d+)/i',
    ];
    foreach ($msgPatterns as $p) {
        if (preg_match($p, $log, $m) && (int)$m[1] > 0) { $messages = (int)$m[1]; break; }
    }

    return ['bytes' => $bytes, 'messages' => $messages];
}

function checkJobStatus(array &$acc, bool $isDry = false): void
{
    $statusKey = $isDry ? 'dry_status' : 'status';
    $pidKey    = $isDry ? 'dry_pid'    : 'sync_pid';
    $logSuffix = $isDry ? '_dry'       : '';

    $runningStatus   = $isDry ? 'checking' : 'running';
    $doneStatus      = $isDry ? 'checked'  : 'done';
    $errorStatus     = $isDry ? 'check_error' : 'error';

    if ($acc[$statusKey] !== $runningStatus) return;

    $pid     = (int)($acc[$pidKey] ?? 0);
    $logFile = __DIR__ . "/protected/logs/{$acc['id']}{$logSuffix}.log";

    if ($pid && isPidAlive($pid)) return; // noch läuft

    // Prozess beendet – Log analysieren
    $logContent = is_file($logFile) ? (file_get_contents($logFile) ?: '') : '';

    if (str_contains($logContent, 'Exiting with return value 0')) {
        $acc[$statusKey] = $doneStatus;
        if ($isDry) {
            $stats = parseImapsyncStats($logContent);
            if ($stats['bytes']    !== null) $acc['size_bytes']    = $stats['bytes'];
            if ($stats['messages'] !== null) $acc['message_count'] = $stats['messages'];
        } else {
            $acc['finished_at'] = date('Y-m-d H:i:s');
        }
    } else {
        $acc[$statusKey] = $errorStatus;
        if (!$isDry) $acc['finished_at'] = date('Y-m-d H:i:s');
        // Aussagekräftige Fehlerzeilen speichern ("Err 1/1: …"), sonst die letzten Zeilen
        if ($logContent) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $logContent))));
            $errs  = preg_grep('/^Err \d+\/\d+:/', $lines);
            $acc['error'] = $errs
                ? implode(' | ', array_map(fn($l) => preg_replace('/^Err \d+\/\d+:\s*/', '', $l), array_slice(array_values($errs), 0, 3)))
                : implode(' | ', array_slice($lines, -3));
        }
    }
    $acc[$pidKey] = null;
}

// --- IMAP-Helpers ---

/**
 * Testet einen IMAP-Login und gibt ['ok' => bool, 'msg' => string] zurück.
 */
function testImapLogin(string $host, int $port, bool $ssl, string $user, string $pass): array
{
    try {
        $sock = imapConnect($host, $port, $ssl);
        if (!$sock) return ['ok' => false, 'msg' => 'Verbindung zu ' . $host . ':' . $port . ' fehlgeschlagen'];
        $n    = 0;
        $resp = imapCmd($sock, $n, 'LOGIN ' . imapQStr($user) . ' ' . imapQStr($pass));
        @fclose($sock);
        $lastLine = trim(end($resp['lines']) ?: '');
        $lastLine = preg_replace('/^T\d+\s+(?:OK|NO|BAD)\s*/i', '', $lastLine);
        return ['ok' => $resp['ok'], 'msg' => $lastLine];
    } catch (\Throwable $e) {
        return ['ok' => false, 'msg' => $e->getMessage()];
    }
}

// --- IMAP-Purge-Helpers ---

/**
 * Öffnet eine Raw-IMAP-Verbindung (SSL oder plain) und liest den Greeting.
 */
function imapConnect(string $host, int $port, bool $ssl): mixed
{
    $ctx  = stream_context_create(['ssl' => [
        'verify_peer'      => false,
        'verify_peer_name' => false,
    ]]);
    $sock = @stream_socket_client(
        ($ssl ? 'ssl' : 'tcp') . "://$host:$port",
        $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx
    );
    if (!$sock) return null;
    stream_set_timeout($sock, 10);
    // Greeting lesen (bis zur ersten "* OK …"-Zeile)
    for ($i = 0; $i < 10; $i++) {
        $line = fgets($sock, 4096);
        if ($line === false || preg_match('/^\* OK/i', $line)) break;
    }
    return $sock;
}

/**
 * Sendet einen IMAP-Befehl und liest die Antwort bis zur tagged Response.
 * $collect = false: Zeilen werden verworfen (z. B. für EXPUNGE mit vielen * N EXPUNGE-Zeilen).
 */
function imapCmd(mixed $sock, int &$n, string $cmd, bool $collect = true): array
{
    $tag = 'T' . $n++;
    if (!fputs($sock, "$tag $cmd\r\n")) return ['ok' => false, 'lines' => []];
    $lines = [];
    $ok    = false;
    while (!feof($sock)) {
        $line = fgets($sock, 8192);
        if ($line === false) break;
        $line = rtrim($line);
        if ($collect) $lines[] = $line;
        if (str_starts_with($line, "$tag OK"))                         { $ok = true; break; }
        if (preg_match('/^' . preg_quote($tag, '/') . ' (NO|BAD)/', $line)) { break; }
    }
    return ['ok' => $ok, 'lines' => $lines];
}

/** Gibt einen IMAP-Quoted-String zurück. */
function imapQStr(string $s): string
{
    return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
}

/**
 * Löscht alle Mails in allen Ordnern eines IMAP-Kontos.
 * Nimmt ausschließlich explizite Parameter entgegen – nie das gesamte Config-Array –
 * damit es strukturell unmöglich ist, aus Versehen den Quell-Server zu übergeben.
 * Gibt ['success'=>bool, 'folders_cleared'=>int, 'error'=>string] zurück.
 */
function purgeImapAccount(string $host, int $port, bool $ssl, string $user, string $pass): array
{
    $sock = imapConnect($host, $port, $ssl);
    if (!$sock) return ['success' => false, 'error' => "Verbindung zu $host:$port fehlgeschlagen", 'folders_cleared' => 0];

    $n = 1;

    // LOGIN
    $r = imapCmd($sock, $n, 'LOGIN ' . imapQStr($user) . ' ' . imapQStr($pass));
    if (!$r['ok']) {
        fclose($sock);
        $errLine = end($r['lines']) ?: 'Login abgelehnt';
        return ['success' => false, 'error' => "Login fehlgeschlagen: $errLine", 'folders_cleared' => 0];
    }

    // Alle Ordner auflisten
    $r       = imapCmd($sock, $n, 'LIST "" "*"');
    $folders = [];
    foreach ($r['lines'] as $line) {
        // * LIST (\HasNoChildren) "/" "INBOX"
        if (!preg_match('/^\* LIST \(([^)]*)\)\s+"[^"]*"\s+(.+)$/', $line, $m)) continue;
        if (stripos($m[1], '\\Noselect') !== false) continue;
        $fname = trim($m[2]);
        if (strtoupper($fname) === 'NIL') continue;
        if ($fname !== '' && $fname[0] === '"') $fname = stripslashes(substr($fname, 1, -1));
        if ($fname !== '') $folders[] = $fname;
    }

    $cleared = 0;
    foreach ($folders as $folder) {
        $r = imapCmd($sock, $n, 'SELECT ' . imapQStr($folder));
        if (!$r['ok']) continue;

        $exists = 0;
        foreach ($r['lines'] as $l) {
            if (preg_match('/^\* (\d+) EXISTS/', $l, $m)) $exists = (int)$m[1];
        }
        if ($exists === 0) continue;

        // Alle Nachrichten als gelöscht markieren + bereinigen
        imapCmd($sock, $n, 'STORE 1:* +FLAGS (\\Deleted)', false);
        imapCmd($sock, $n, 'EXPUNGE', false);
        $cleared++;
    }

    imapCmd($sock, $n, 'LOGOUT', false);
    fclose($sock);

    return ['success' => true, 'folders_cleared' => $cleared, 'error' => ''];
}

// --- CSV-Parser ---

function parseCSV(string $content): array
{
    $lines = preg_split('/\r\n|\r|\n/', trim($content));
    if (count($lines) < 2) return [];

    // Trennzeichen erkennen
    $firstLine = $lines[0];
    $delim = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

    $headers = str_getcsv($firstLine, $delim);
    $headers = array_map('strtolower', array_map('trim', $headers));

    // Spalten-Mapping ermitteln
    $map = ['email' => -1, 'old_pw' => -1, 'new_pw' => -1, 'new_user' => -1];
    foreach ($headers as $i => $h) {
        if ($map['email']    < 0 && preg_match('/mail|adresse|postfach/i', $h)) $map['email']    = $i;
        if ($map['old_pw']   < 0 && preg_match('/alt|aktuell|current|old|bisherig/i', $h)) $map['old_pw']   = $i;
        if ($map['new_pw']   < 0 && preg_match('/neu.*pass|new.*pass|pass.*neu|new.*pw|neu.*pw/i', $h)) $map['new_pw']   = $i;
        if ($map['new_user'] < 0 && preg_match('/benutzer|nutzername|username|user.*name|kennung/i', $h)) $map['new_user'] = $i;
    }
    // Fallback: Reihenfolge 0,1,2,3
    $defaults = ['email' => 0, 'old_pw' => 1, 'new_pw' => 2, 'new_user' => 3];
    foreach ($defaults as $k => $idx) {
        if ($map[$k] < 0) $map[$k] = $idx;
    }

    $accounts = [];
    for ($row = 1; $row < count($lines); $row++) {
        $line = trim($lines[$row]);
        if ($line === '') continue;
        $cols = str_getcsv($line, $delim);
        $cols = array_map('trim', $cols);

        $email   = $cols[$map['email']]    ?? '';
        $old_pw  = $cols[$map['old_pw']]   ?? '';
        $new_pw  = $cols[$map['new_pw']]   ?? '';
        $new_user = $cols[$map['new_user']] ?? '';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) continue;

        $accounts[] = [
            'id'            => $row,
            'email'         => $email,
            'old_password'  => $old_pw,
            'new_password'  => $new_pw,
            'new_username'  => $new_user ?: $email,
            'status'        => 'pending',
            'dry_status'    => 'pending',
            'size_bytes'    => null,
            'message_count' => null,
            'sync_pid'      => null,
            'dry_pid'       => null,
            'started_at'    => null,
            'finished_at'   => null,
            'error'         => null,
        ];
    }
    return $accounts;
}

// --- Routing ---

$action = $_POST['action'] ?? '';

switch ($action) {

    case 'request_code':
        $email = trim($_POST['email'] ?? '');
        json_out(Auth::requestCode($email));

    case 'verify_code':
        $code = trim($_POST['code'] ?? '');
        json_out(Auth::verifyCode($code));

    case 'save_config':
        Auth::require();
        $cfg = [
            'source_host'    => trim($_POST['source_host']    ?? ''),
            'source_port'    => (int)($_POST['source_port']   ?? 993),
            'source_ssl'     => !empty($_POST['source_ssl']),
            'target_host'    => trim($_POST['target_host']    ?? ''),
            'target_port'    => (int)($_POST['target_port']   ?? 993),
            'target_ssl'     => !empty($_POST['target_ssl']),
            'max_concurrent' => max(1, min(10, (int)($_POST['max_concurrent'] ?? 3))),
            'imapsync_path'  => trim($_POST['imapsync_path']  ?? ''),
            'smtp'           => [
                'host'       => trim($_POST['smtp_host']    ?? ''),
                'port'       => (int)($_POST['smtp_port']   ?? 587),
                'encryption' => trim($_POST['smtp_enc']     ?? 'tls'),
                'auth'       => !empty($_POST['smtp_auth']),
                'username'   => trim($_POST['smtp_user']    ?? ''),
                'password'   => trim($_POST['smtp_pass']    ?? ''),
                'from_email' => trim($_POST['smtp_from']    ?? ''),
                'from_name'  => 'imapsync',
            ],
        ];
        Config::save($cfg);
        json_out(['status' => 'ok']);

    case 'upload_csv':
        Auth::require();
        if (empty($_FILES['csv']['tmp_name'])) {
            json_out(['status' => 'error', 'message' => 'Keine Datei hochgeladen.']);
        }
        $content = file_get_contents($_FILES['csv']['tmp_name']);
        if ($content === false) {
            json_out(['status' => 'error', 'message' => 'Datei konnte nicht gelesen werden.']);
        }
        $accounts = parseCSV($content);
        if (empty($accounts)) {
            json_out(['status' => 'error', 'message' => 'Keine gültigen Zeilen gefunden. Bitte CSV-Format prüfen.']);
        }
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'count' => count($accounts)]);

    case 'add_account':
        Auth::require();
        $email    = trim($_POST['email'] ?? '');
        $old_user = trim($_POST['old_username'] ?? '');
        $old_pw   = trim($_POST['old_password'] ?? '');
        $new_user = trim($_POST['new_username'] ?? '');
        $new_pw   = trim($_POST['new_password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_out(['status' => 'error', 'message' => 'Ungültige E-Mail-Adresse.']);
        }
        if ($old_pw === '' || $new_user === '' || $new_pw === '') {
            json_out(['status' => 'error', 'message' => 'Altes Passwort sowie neuer Benutzername und neues Passwort erforderlich.']);
        }

        $accounts = loadAccounts();
        foreach ($accounts as $a) {
            if (strcasecmp($a['email'], $email) === 0) {
                json_out(['status' => 'error', 'message' => 'Konto existiert bereits.']);
            }
        }

        $accounts[] = [
            'id'            => $accounts ? max(array_column($accounts, 'id')) + 1 : 1,
            'email'         => $email,
            'old_username'  => $old_user ?: $email,
            'old_password'  => $old_pw,
            'new_password'  => $new_pw,
            'new_username'  => $new_user,
            'status'        => 'pending',
            'dry_status'    => 'pending',
            'size_bytes'    => null,
            'message_count' => null,
            'sync_pid'      => null,
            'dry_pid'       => null,
            'started_at'    => null,
            'finished_at'   => null,
            'error'         => null,
        ];
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'status':
        Auth::require();
        $accounts = loadAccounts();
        $config   = loadConfig();
        $hasActive = false;

        foreach ($accounts as &$acc) {
            checkJobStatus($acc, false);
            checkJobStatus($acc, true);
            if ($acc['status'] === 'running' || $acc['dry_status'] === 'checking') {
                $hasActive = true;
            }
        }
        unset($acc);

        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => withProgress($accounts), 'has_active' => $hasActive]);

    case 'start_all':
        Auth::require();
        $accounts = loadAccounts();
        $config   = loadConfig();

        // Zuerst Status aktualisieren
        foreach ($accounts as &$acc) {
            checkJobStatus($acc, false);
            checkJobStatus($acc, true);
        }
        unset($acc);

        $maxC    = (int)($config['max_concurrent'] ?? 3);
        $running = count(array_filter($accounts, fn($a) => $a['status'] === 'running'));

        foreach ($accounts as &$acc) {
            if ($running >= $maxC) break;
            if (!empty($acc['disabled'])) continue;
            $eligible = $acc['status'] === 'pending' || $acc['status'] === 'checked';
            if (!$eligible) continue;
            $logFile = __DIR__ . "/protected/logs/{$acc['id']}.log";
            @unlink($logFile);
            $pid = startProcess(buildImapsyncCmd($acc, $config, false), $logFile);
            if ($pid > 0) {
                $acc['status']     = 'running';
                $acc['sync_pid']   = $pid;
                $acc['started_at'] = date('Y-m-d H:i:s');
                $acc['error']      = null;
                $running++;
            }
        }
        unset($acc);

        saveAccounts($accounts);
        $hasActive = count(array_filter($accounts, fn($a) => $a['status'] === 'running')) > 0;
        json_out(['status' => 'ok', 'accounts' => withProgress($accounts), 'has_active' => $hasActive]);

    case 'start_job':
        Auth::require();
        $id       = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();
        $config   = loadConfig();

        foreach ($accounts as &$acc) {
            if ($acc['id'] !== $id) continue;
            // Alten Prozess ggf. killen
            if (!empty($acc['sync_pid']) && isPidAlive((int)$acc['sync_pid'])) {
                posix_kill((int)$acc['sync_pid'], 15);
            }
            $logFile = __DIR__ . "/protected/logs/{$id}.log";
            @unlink($logFile);
            $pid = startProcess(buildImapsyncCmd($acc, $config, false), $logFile);
            if ($pid > 0) {
                $acc['status']     = 'running';
                $acc['sync_pid']   = $pid;
                $acc['started_at'] = date('Y-m-d H:i:s');
                $acc['finished_at'] = null;
                $acc['error']      = null;
            } else {
                json_out(['status' => 'error', 'message' => 'Prozess konnte nicht gestartet werden.']);
            }
            break;
        }
        unset($acc);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'dry_run':
        Auth::require();
        $id       = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();
        $config   = loadConfig();

        foreach ($accounts as &$acc) {
            if ($acc['id'] !== $id) continue;
            if (!empty($acc['dry_pid']) && isPidAlive((int)$acc['dry_pid'])) {
                posix_kill((int)$acc['dry_pid'], 15);
            }
            $logFile = __DIR__ . "/protected/logs/{$id}_dry.log";
            @unlink($logFile);
            $pid = startProcess(buildImapsyncCmd($acc, $config, true), $logFile);
            if ($pid > 0) {
                $acc['dry_status'] = 'checking';
                $acc['dry_pid']    = $pid;
                $acc['size_bytes']    = null;
                $acc['message_count'] = null;
            } else {
                json_out(['status' => 'error', 'message' => 'Dry-Run konnte nicht gestartet werden.']);
            }
            break;
        }
        unset($acc);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'dry_run_all':
        Auth::require();
        $accounts = loadAccounts();
        $config   = loadConfig();
        $maxC     = (int)($config['max_concurrent'] ?? 3);

        foreach ($accounts as &$acc) {
            checkJobStatus($acc, true);
        }
        unset($acc);

        $checking = count(array_filter($accounts, fn($a) => $a['dry_status'] === 'checking'));
        foreach ($accounts as &$acc) {
            if ($checking >= $maxC) break;
            if (!empty($acc['disabled'])) continue;
            if ($acc['dry_status'] !== 'pending') continue;
            $logFile = __DIR__ . "/protected/logs/{$acc['id']}_dry.log";
            @unlink($logFile);
            $pid = startProcess(buildImapsyncCmd($acc, $config, true), $logFile);
            if ($pid > 0) {
                $acc['dry_status'] = 'checking';
                $acc['dry_pid']    = $pid;
                $checking++;
            }
        }
        unset($acc);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'get_log':
        Auth::require();
        $id    = (int)($_POST['id'] ?? 0);
        $isDry = !empty($_POST['dry']);
        $suffix = $isDry ? '_dry' : '';
        $logFile = __DIR__ . "/protected/logs/{$id}{$suffix}.log";

        if (!is_file($logFile)) {
            json_out(['status' => 'ok', 'log' => 'Kein Log vorhanden.']);
        }
        // Letzte 200 Zeilen
        $lines = file($logFile, FILE_IGNORE_NEW_LINES) ?: [];
        $tail  = implode("\n", array_slice($lines, -200));
        json_out(['status' => 'ok', 'log' => $tail]);

    case 'reset_job':
        Auth::require();
        $id       = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();

        foreach ($accounts as &$acc) {
            if ($acc['id'] !== $id) continue;
            if (!empty($acc['sync_pid']) && isPidAlive((int)$acc['sync_pid'])) {
                posix_kill((int)$acc['sync_pid'], 15);
            }
            $acc['status']      = 'pending';
            $acc['sync_pid']    = null;
            $acc['started_at']  = null;
            $acc['finished_at'] = null;
            $acc['error']       = null;
            break;
        }
        unset($acc);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'reset_dry':
        Auth::require();
        $id       = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();

        foreach ($accounts as &$acc) {
            if ($acc['id'] !== $id) continue;
            if (!empty($acc['dry_pid']) && isPidAlive((int)$acc['dry_pid'])) {
                posix_kill((int)$acc['dry_pid'], 15);
            }
            $acc['dry_status']    = 'pending';
            $acc['dry_pid']       = null;
            $acc['size_bytes']    = null;
            $acc['message_count'] = null;
            break;
        }
        unset($acc);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'stop_all':
        Auth::require();
        $accounts = loadAccounts();

        foreach ($accounts as &$acc) {
            foreach (['sync_pid', 'dry_pid'] as $pidKey) {
                if (!empty($acc[$pidKey]) && isPidAlive((int)$acc[$pidKey])) {
                    posix_kill((int)$acc[$pidKey], 15);
                }
            }
            if ($acc['status'] === 'running')   { $acc['status']     = 'pending'; $acc['sync_pid'] = null; }
            if ($acc['dry_status'] === 'checking') { $acc['dry_status'] = 'pending'; $acc['dry_pid']  = null; }
        }
        unset($acc);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'delete_accounts':
        Auth::require();
        saveAccounts([]);
        json_out(['status' => 'ok']);

    case 'update_account':
        Auth::require();
        $id       = (int)($_POST['id'] ?? 0);
        $email    = trim($_POST['email'] ?? '');
        $old_user = trim($_POST['old_username'] ?? '');
        $new_user = trim($_POST['new_username'] ?? '');
        // Leere Passwortfelder = unverändert lassen
        $old_pw   = trim($_POST['old_password'] ?? '');
        $new_pw   = trim($_POST['new_password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_out(['status' => 'error', 'message' => 'Ungültige E-Mail-Adresse.']);
        }
        if ($new_user === '') {
            json_out(['status' => 'error', 'message' => 'Neuer Benutzername erforderlich.']);
        }

        $accounts = loadAccounts();
        foreach ($accounts as $a) {
            if ($a['id'] !== $id && strcasecmp($a['email'], $email) === 0) {
                json_out(['status' => 'error', 'message' => 'Ein anderes Konto mit dieser E-Mail existiert bereits.']);
            }
        }

        $found = false;
        foreach ($accounts as &$acc) {
            if ($acc['id'] !== $id) continue;
            if ($acc['status'] === 'running' || $acc['dry_status'] === 'checking') {
                json_out(['status' => 'error', 'message' => 'Konto wird gerade verarbeitet – bitte warten oder stoppen.']);
            }
            $acc['email']        = $email;
            $acc['old_username'] = $old_user ?: $email;
            $acc['new_username'] = $new_user;
            if ($old_pw !== '') $acc['old_password'] = $old_pw;
            if ($new_pw !== '') $acc['new_password'] = $new_pw;
            // Zugangsdaten geändert → Prüfung zurücksetzen
            $acc['dry_status'] = 'pending';
            $acc['error']      = null;
            if ($acc['status'] === 'error') $acc['status'] = 'pending';
            $found = true;
            break;
        }
        unset($acc);
        if (!$found) json_out(['status' => 'error', 'message' => 'Konto nicht gefunden']);

        saveAccounts($accounts);
        json_out(['status' => 'ok']);

    case 'delete_account':
        Auth::require();
        $id       = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();
        $found    = false;

        foreach ($accounts as $i => $acc) {
            if ($acc['id'] !== $id) continue;
            foreach (['sync_pid', 'dry_pid'] as $pidKey) {
                if (!empty($acc[$pidKey]) && isPidAlive((int)$acc[$pidKey])) {
                    posix_kill((int)$acc[$pidKey], 15);
                }
            }
            unset($accounts[$i]);
            $found = true;
            break;
        }
        if (!$found) json_out(['status' => 'error', 'message' => 'Konto nicht gefunden']);

        $accounts = array_values($accounts);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'purge_target':
        Auth::require();
        set_time_limit(120);
        $id       = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();
        $config   = loadConfig();

        // ── Sicherheitsprüfungen ────────────────────────────────────────────
        // 1) Ziel-Server muss konfiguriert sein
        if (empty(trim($config['target_host'] ?? ''))) {
            json_out(['status' => 'error', 'message' => 'Kein Ziel-Server konfiguriert – Purge verweigert.']);
        }
        // 2) Quell- und Ziel-Server dürfen NICHT identisch sein
        if (trim($config['target_host']) === trim($config['source_host'])) {
            json_out(['status' => 'error', 'message' =>
                "Abbruch: Quell- und Ziel-Server sind identisch ({$config['target_host']}) – Purge verweigert."]);
        }
        // ────────────────────────────────────────────────────────────────────

        foreach ($accounts as &$acc) {
            if ($acc['id'] !== $id) continue;

            // Laufende Prozesse stoppen
            foreach (['sync_pid', 'dry_pid'] as $pidKey) {
                if (!empty($acc[$pidKey]) && isPidAlive((int)$acc[$pidKey])) {
                    posix_kill((int)$acc[$pidKey], 15);
                }
            }
            if ($acc['status'] === 'running')      { $acc['status']     = 'pending'; $acc['sync_pid'] = null; }
            if ($acc['dry_status'] === 'checking') { $acc['dry_status'] = 'pending'; $acc['dry_pid']  = null; }

            // Explizit nur Ziel-Parameter übergeben – nie Source-Daten
            $result = purgeImapAccount(
                $config['target_host'],
                (int)($config['target_port'] ?? 993),
                !empty($config['target_ssl']),
                $acc['new_username'],   // Ziel-Benutzername
                $acc['new_password']    // Ziel-Passwort
            );

            if ($result['success']) {
                $acc['status']      = 'pending';
                $acc['sync_pid']    = null;
                $acc['started_at']  = null;
                $acc['finished_at'] = null;
                $acc['error']       = null;
                // dry_status + Größen-Daten bleiben erhalten (Quellpostfach unverändert)
            }

            saveAccounts($accounts);
            $msg = $result['success']
                ? "Geleert: {$result['folders_cleared']} Ordner bereinigt"
                : ($result['error'] ?: 'Unbekannter Fehler');
            json_out(['status' => $result['success'] ? 'ok' : 'error', 'message' => $msg, 'accounts' => $accounts]);
        }
        unset($acc);
        json_out(['status' => 'error', 'message' => 'Konto nicht gefunden']);

    case 'toggle_disabled':
        Auth::require();
        $id       = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();

        foreach ($accounts as &$acc) {
            if ($acc['id'] !== $id) continue;
            if (empty($acc['disabled'])) {
                // Deaktivieren: laufende Prozesse killen
                foreach (['sync_pid', 'dry_pid'] as $pidKey) {
                    if (!empty($acc[$pidKey]) && isPidAlive((int)$acc[$pidKey])) {
                        posix_kill((int)$acc[$pidKey], 15);
                    }
                }
                if ($acc['status'] === 'running')      { $acc['status']     = 'pending'; $acc['sync_pid'] = null; }
                if ($acc['dry_status'] === 'checking') { $acc['dry_status'] = 'pending'; $acc['dry_pid']  = null; }
                $acc['disabled'] = true;
            } else {
                $acc['disabled'] = false;
            }
            break;
        }
        unset($acc);
        saveAccounts($accounts);
        json_out(['status' => 'ok', 'accounts' => $accounts]);

    case 'test_imap':
        Auth::require();
        set_time_limit(30);
        $host = trim($_POST['host'] ?? '');
        $port = (int)($_POST['port'] ?? 993);
        $ssl  = !empty($_POST['ssl']) && $_POST['ssl'] !== '0';
        $user = trim($_POST['user'] ?? '');
        $pass = trim($_POST['pass'] ?? '');
        if (!$host || !$user || !$pass) {
            json_out(['status' => 'error', 'message' => 'Host, Benutzer und Passwort erforderlich']);
        }
        $result = testImapLogin($host, $port, $ssl, $user, $pass);
        json_out(['status' => 'ok', 'ok' => $result['ok'], 'msg' => $result['msg']]);

    case 'test_credentials':
        Auth::require();
        set_time_limit(60);
        $id = (int)($_POST['id'] ?? 0);
        $accounts = loadAccounts();
        $acc = null;
        foreach ($accounts as $a) { if ($a['id'] === $id) { $acc = $a; break; } }
        if (!$acc) json_out(['status' => 'error', 'message' => 'Konto nicht gefunden']);
        $config = Config::all();
        $src = testImapLogin(
            $config['source_host'], (int)($config['source_port'] ?? 993), !empty($config['source_ssl']),
            ($acc['old_username'] ?? '') ?: $acc['email'], $acc['old_password']
        );
        $tgt = testImapLogin(
            $config['target_host'], (int)($config['target_port'] ?? 993), !empty($config['target_ssl']),
            $acc['new_username'], $acc['new_password']
        );
        json_out(['status' => 'ok', 'source' => $src, 'target' => $tgt]);

    default:
        json_out(['status' => 'error', 'message' => 'Unbekannte Aktion.']);
}
