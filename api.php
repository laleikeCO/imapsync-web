<?php
// api.php – JSON-API. Wird von index.php bei POST eingebunden.
// Antwort: {ok: true, …} oder {ok: false, error: {code, message}} mit passendem HTTP-Status.
declare(strict_types=1);

function respond(array $data, int $http = 200): never
{
    if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
    http_response_code($http);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// Auch bei einem fatalen PHP-Fehler bekommt der Browser gültiges JSON.
register_shutdown_function(static function (): void {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true) && !headers_sent()) {
        Log::app('Fataler Fehler: ' . $e['message'] . ' (' . basename($e['file']) . ':' . $e['line'] . ')');
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['ok' => false, 'error' => ['code' => 'internal', 'message' => 'Interner Fehler. Details stehen in protected/app.log.']]);
    }
});

/** Aktueller Stand für das Dashboard. */
function state(): array
{
    return [
        'accounts' => Accounts::publicList(),
        'worker'   => Jobs::workerRunning(),
        'has_work' => Jobs::hasWork(),
        'now'      => time(),
    ];
}

/** Warteschlange anstoßen und Hintergrund-Worker sicherstellen. */
function kick(): void
{
    Jobs::tick();
    if (Jobs::hasWork()) Jobs::ensureWorker();
}

function postId(): int
{
    return (int)($_POST['id'] ?? 0);
}

function hasCredentials(array $a): bool
{
    return $a['old_password'] !== '' && $a['new_password'] !== '';
}

function handle(string $action): array
{
    switch ($action) {

        // --- Login ---

        case 'request_code':
            return ['message' => Auth::requestCode((string)($_POST['email'] ?? ''))];

        case 'verify_code':
            Auth::verifyCode((string)($_POST['code'] ?? ''));
            return [];

        case 'logout':
            Log::audit('Logout');
            Auth::logout();
            return [];

        // --- Einstellungen ---

        case 'save_config':
            if (Jobs::hasWork()) {
                throw new AppError('Es laufen oder warten noch Jobs. Bitte zuerst alles stoppen.', 'busy', 409);
            }
            $cfg = [
                'source_host'       => strtolower(trim((string)($_POST['source_host'] ?? ''))),
                'source_port'       => (int)($_POST['source_port'] ?? 993),
                'source_ssl'        => !empty($_POST['source_ssl']),
                'target_host'       => strtolower(trim((string)($_POST['target_host'] ?? ''))),
                'target_port'       => (int)($_POST['target_port'] ?? 993),
                'target_ssl'        => !empty($_POST['target_ssl']),
                'max_concurrent'    => max(1, min(10, (int)($_POST['max_concurrent'] ?? 3))),
                'max_attempts'      => max(1, min(5, (int)($_POST['max_attempts'] ?? 3))),
                'delete2duplicates' => !empty($_POST['delete2duplicates']),
                'tls_verify'        => !empty($_POST['tls_verify']),
            ];
            foreach (['source' => 'Quellserver', 'target' => 'Zielserver'] as $k => $label) {
                if (!preg_match('/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?$/', $cfg["{$k}_host"])) {
                    throw new AppError("$label: Bitte einen gültigen Hostnamen eingeben.", 'validation');
                }
                if ($cfg["{$k}_port"] < 1 || $cfg["{$k}_port"] > 65535) {
                    throw new AppError("$label: Ungültiger Port.", 'validation');
                }
            }
            Settings::save($cfg);
            Log::audit("Einstellungen gespeichert ({$cfg['source_host']} → {$cfg['target_host']})");
            return [];

        // --- Konten ---

        case 'status':
            kick();
            return state();

        case 'add_account':
            $id = Accounts::create($_POST);
            Log::audit("Konto $id angelegt");
            return state();

        case 'update_account':
            $id = postId();
            $a  = Accounts::find($id);
            if ($a['job_pid'] || $a['status'] === 'queued' || $a['dry_status'] === 'queued') {
                throw new AppError('Das Konto wird gerade verarbeitet. Bitte zuerst stoppen.', 'busy', 409);
            }
            $v = Accounts::validate($_POST, false);
            if (Accounts::emailExists($v['email'], $id)) {
                throw new AppError('Ein anderes Konto mit dieser E-Mail existiert bereits.', 'duplicate');
            }
            $f = ['email' => $v['email'], 'old_username' => $v['old_username'], 'new_username' => $v['new_username'],
                  'dry_status' => 'pending', 'dry_error_code' => null, 'dry_error_detail' => null];
            if ($v['old_password'] !== '') $f['old_password'] = Crypto::encrypt($v['old_password']);
            if ($v['new_password'] !== '') $f['new_password'] = Crypto::encrypt($v['new_password']);
            if ($a['status'] === 'error') {
                $f += ['status' => 'pending', 'error_code' => null, 'error_detail' => null, 'attempts' => 0];
            }
            Accounts::set($id, $f);
            Log::audit("Konto $id geändert");
            return state();

        case 'delete_account':
            $id = postId();
            Accounts::find($id);
            Jobs::stop($id);
            Accounts::delete($id);
            Log::audit("Konto $id gelöscht");
            return state();

        case 'delete_all':
            if (($_POST['confirm'] ?? '') !== 'LÖSCHEN') {
                throw new AppError('Bitte zur Bestätigung LÖSCHEN eingeben.', 'confirm');
            }
            $all = Accounts::all();
            foreach ($all as $a) {
                Jobs::stop((int)$a['id']);
                Accounts::delete((int)$a['id']);
            }
            Log::audit('Alle Konten gelöscht (' . count($all) . ')');
            return state();

        case 'upload_csv':
            $file = $_FILES['csv'] ?? null;
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
                throw new AppError('Die Datei konnte nicht hochgeladen werden.', 'upload');
            }
            if ($file['size'] > 2_000_000) throw new AppError('Die Datei ist größer als 2 MB.', 'upload');
            $parsed  = Csv::parse((string)file_get_contents($file['tmp_name']));
            $added   = 0;
            $skipped = 0;
            $invalid = $parsed['invalid'];
            foreach ($parsed['rows'] as $row) {
                if (Accounts::emailExists($row['email'])) { $skipped++; continue; }
                try {
                    Accounts::create($row);
                    $added++;
                } catch (AppError) {
                    $invalid++;
                }
            }
            if ($added + $skipped === 0) {
                throw new AppError('Keine gültigen Zeilen gefunden. Erwartet: E-Mail, altes Passwort, neues Passwort, neuer Benutzername.', 'csv');
            }
            Log::audit("CSV importiert: $added neu, $skipped vorhanden, $invalid ungültig");
            return ['added' => $added, 'skipped' => $skipped, 'invalid' => $invalid] + state();

        case 'toggle_disabled':
            $id = postId();
            $a  = Accounts::find($id);
            if (!$a['disabled']) Jobs::stop($id);
            Accounts::set($id, ['disabled' => $a['disabled'] ? 0 : 1]);
            return state();

        case 'wipe_credentials':
            $n = 0;
            foreach (Accounts::all() as $a) {
                if ($a['status'] !== 'done' || !hasCredentials($a)) continue;
                Accounts::set((int)$a['id'], ['old_password' => '', 'new_password' => '']);
                $n++;
            }
            Log::audit("Zugangsdaten von $n abgeschlossenen Konten entfernt");
            return ['wiped' => $n] + state();

        case 'export_csv':
            return ['filename' => 'imapsync-ergebnis-' . date('Y-m-d') . '.csv', 'csv' => Csv::export(Accounts::publicList())];

        // --- Jobs ---

        case 'dry_run':
            Jobs::enqueue(postId(), 'dry');
            kick();
            return state();

        case 'dry_run_all':
            $n = 0;
            foreach (Accounts::all() as $a) {
                if ($a['disabled'] || !hasCredentials($a) || $a['job_pid']) continue;
                if (!in_array($a['dry_status'], ['pending', 'check_error'], true)) continue;
                Jobs::enqueue((int)$a['id'], 'dry');
                $n++;
            }
            Log::audit("Prüfung für $n Konten eingereiht");
            kick();
            return ['queued' => $n] + state();

        case 'start_job':
            Jobs::enqueue(postId(), 'sync');
            Log::audit('Migration für Konto ' . postId() . ' eingereiht');
            kick();
            return state();

        case 'start_all':
            $eligible = !empty($_POST['include_errors']) ? ['pending', 'error'] : ['pending'];
            $n = 0;
            foreach (Accounts::all() as $a) {
                if ($a['disabled'] || !hasCredentials($a)) continue;
                if (!in_array($a['status'], $eligible, true)) continue;
                Jobs::enqueue((int)$a['id'], 'sync');
                $n++;
            }
            Log::audit("Migration für $n Konten eingereiht");
            kick();
            return ['queued' => $n] + state();

        case 'stop_job':
            Jobs::stop(postId());
            Log::audit('Konto ' . postId() . ' gestoppt');
            return state();

        case 'stop_all':
            foreach (Accounts::all() as $a) {
                if ($a['job_pid'] || $a['status'] === 'queued' || $a['dry_status'] === 'queued') Jobs::stop((int)$a['id']);
            }
            Log::audit('Alle Jobs gestoppt');
            return state();

        case 'reset_job':
            $id = postId();
            Jobs::stop($id);
            Accounts::set($id, [
                'status' => 'pending', 'attempts' => 0, 'retry_at' => null, 'error_code' => null, 'error_detail' => null,
                'started_at' => null, 'finished_at' => null, 'transferred_msgs' => null, 'transferred_bytes' => null,
            ]);
            return state();

        case 'get_log':
            $id   = postId();
            $a    = Accounts::find($id);
            $kind = ($_POST['kind'] ?? 'sync') === 'dry' ? 'dry' : 'sync';
            $text = Jobs::tail(Jobs::logFile($id, $kind), 131072);
            if (strlen($text) >= 131072) $text = "[… älterer Teil gekürzt …]\n" . substr($text, (int)strpos($text, "\n") + 1);
            return ['log' => $text, 'active' => $a['job_kind'] === $kind];

        // --- IMAP ---

        case 'test_credentials':
            set_time_limit(60);
            $a = Accounts::find(postId());
            $s = Settings::all();
            if (!hasCredentials($a)) throw new AppError('Für dieses Konto fehlen die Zugangsdaten.', 'no_credentials');
            return [
                'source' => ImapClient::test($s['source_host'], (int)$s['source_port'], (bool)$s['source_ssl'],
                                             $a['old_username'], Crypto::decrypt($a['old_password'])),
                'target' => ImapClient::test($s['target_host'], (int)$s['target_port'], (bool)$s['target_ssl'],
                                             $a['new_username'], Crypto::decrypt($a['new_password'])),
            ];

        case 'test_imap':
            set_time_limit(60);
            $which = ($_POST['which'] ?? '') === 'target' ? 'target' : 'source';
            $s     = Settings::all();
            $user  = trim((string)($_POST['user'] ?? ''));
            $pass  = (string)($_POST['pass'] ?? '');
            if ($user === '' || $pass === '') throw new AppError('Benutzer und Passwort sind erforderlich.', 'validation');
            // Nur die konfigurierten Server – keine frei wählbaren Hosts.
            return ['result' => ImapClient::test($s["{$which}_host"], (int)$s["{$which}_port"], (bool)$s["{$which}_ssl"], $user, $pass)];

        case 'purge_target':
            set_time_limit(600);
            $id = postId();
            $a  = Accounts::find($id);
            $s  = Settings::all();
            if ($s['target_host'] === '') throw new AppError('Kein Zielserver konfiguriert.', 'config');
            if (strcasecmp($s['target_host'], $s['source_host']) === 0) {
                throw new AppError('Quell- und Zielserver sind identisch – Leeren wird verweigert.', 'refused');
            }
            if (strcasecmp(trim((string)($_POST['confirm'] ?? '')), $a['new_username']) !== 0) {
                throw new AppError('Zur Bestätigung muss der Benutzername des Zielpostfachs eingegeben werden.', 'confirm');
            }
            if (!hasCredentials($a)) throw new AppError('Für dieses Konto fehlen die Zugangsdaten.', 'no_credentials');

            Jobs::stop($id);
            Log::audit("Zielpostfach von Konto $id ({$a['new_username']} auf {$s['target_host']}) wird geleert");

            // Ausdrücklich nur Ziel-Angaben – nie die des Quellservers.
            $c = ImapClient::open($s['target_host'], (int)$s['target_port'], (bool)$s['target_ssl']);
            $r = $c->login($a['new_username'], Crypto::decrypt($a['new_password']));
            if (!$r['ok']) {
                $c->close();
                throw new AppError('Login am Zielserver fehlgeschlagen: ' . $r['msg'], 'imap_login');
            }
            $cleared = $c->purgeAll();
            $c->close();

            Accounts::set($id, [
                'status' => 'pending', 'attempts' => 0, 'retry_at' => null, 'error_code' => null, 'error_detail' => null,
                'started_at' => null, 'finished_at' => null, 'transferred_msgs' => null, 'transferred_bytes' => null,
            ]);
            Log::audit("Zielpostfach von Konto $id geleert ($cleared Ordner)");
            return ['cleared' => $cleared] + state();

        default:
            throw new AppError('Unbekannte Aktion.', 'unknown_action', 404);
    }
}

$action = (string)($_POST['action'] ?? '');

try {
    Auth::checkCsrf();

    if (!in_array($action, ['request_code', 'verify_code'], true)) {
        Auth::requireLogin();
        // Session-Sperre freigeben, damit lange Aktionen das Polling nicht blockieren
        if ($action !== 'logout') session_write_close();
    }

    respond(['ok' => true] + handle($action));
} catch (AppError $e) {
    respond(['ok' => false, 'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()]], $e->http);
} catch (Throwable $e) {
    Log::app("Fehler in Aktion \"$action\": " . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')');
    respond(['ok' => false, 'error' => ['code' => 'internal', 'message' => 'Interner Fehler. Details stehen in protected/app.log.']], 500);
}
