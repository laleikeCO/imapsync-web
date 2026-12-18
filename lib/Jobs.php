<?php
// Jobs.php – Warteschlange, Start/Stopp und Auswertung der imapsync-Läufe
declare(strict_types=1);

final class Jobs
{
    private const BACKOFF      = [60, 300, 900]; // Wartezeit vor Neuversuch 1, 2, 3 …
    private const HANG_SECONDS = 900;            // so lange darf ein Lauf nichts ins Log schreiben

    /** Fehlerkategorie => [Titel, Handlungsempfehlung] */
    public const ERRORS = [
        'auth_source'    => ['Login am Quellserver abgelehnt', 'Alten Benutzernamen und altes Passwort prüfen.'],
        'auth_target'    => ['Login am Zielserver abgelehnt', 'Neuen Benutzernamen und neues Passwort prüfen. Manche Anbieter (iCloud, Gmail) verlangen ein App-Passwort.'],
        'auth'           => ['Login abgelehnt', 'Zugangsdaten für Quell- und Zielserver prüfen.'],
        'conn_source'    => ['Quellserver nicht erreichbar', 'Host, Port und SSL in den Einstellungen prüfen.'],
        'conn_target'    => ['Zielserver nicht erreichbar', 'Host, Port und SSL in den Einstellungen prüfen.'],
        'tls'            => ['TLS-Verbindung fehlgeschlagen', 'SSL-Einstellung und Zertifikat des Servers prüfen.'],
        'quota'          => ['Zielpostfach voll', 'Speicherplatz auf dem Zielserver erhöhen und erneut starten.'],
        'limit'          => ['Transferlimit des Anbieters erreicht', 'Später erneut starten – bereits kopierte Mails bleiben erhalten.'],
        'partial'        => ['Mit Fehlern beendet', 'Einzelne Mails oder Ordner wurden nicht kopiert. Ein erneuter Lauf kopiert nur den Rest; Details im Log.'],
        'hang'           => ['Keine Aktivität mehr', 'Der Lauf hat 15 Minuten nichts mehr gemeldet und wurde beendet.'],
        'aborted'        => ['Unerwartet abgebrochen', 'Der Prozess wurde von außen beendet, zum Beispiel durch einen Neustart.'],
        'locked'         => ['Läuft bereits', 'Für dieses Konto läuft schon ein imapsync-Prozess.'],
        'no_imapsync'    => ['imapsync nicht gefunden', 'imapsync installieren oder IMAPSYNC_PATH in .env setzen.'],
        'no_credentials' => ['Zugangsdaten fehlen', 'Die Passwörter wurden entfernt. Konto bearbeiten und neu eintragen.'],
        'spawn'          => ['Prozess konnte nicht gestartet werden', 'Schreibrechte im Datenverzeichnis und die PHP-Funktion exec prüfen.'],
        'unknown'        => ['Unbekannter Fehler', 'Details stehen im Log.'],
    ];

    /** Bei diesen Kategorien lohnt ein automatischer Neuversuch. */
    private const TRANSIENT = ['conn_source', 'conn_target', 'partial', 'hang', 'aborted', 'limit'];

    // --- Pfade ---

    public static function workDir(): string
    {
        return DATA_DIR . '/work';
    }

    public static function logFile(int $id, string $kind): string
    {
        return DATA_DIR . '/logs/' . $id . ($kind === 'dry' ? '_dry' : '') . '.log';
    }

    public static function imapsyncPath(): ?string
    {
        $candidates = [Env::get('IMAPSYNC_PATH'), '/opt/homebrew/bin/imapsync', '/usr/local/bin/imapsync', '/usr/bin/imapsync'];
        foreach ($candidates as $p) {
            if ($p && is_file($p) && is_executable($p)) return $p;
        }
        return null;
    }

    public static function phpCli(): ?string
    {
        $candidates = [Env::get('PHP_CLI_PATH')];
        if (in_array(PHP_SAPI, ['cli', 'cli-server'], true)) $candidates[] = PHP_BINARY;
        $candidates[] = PHP_BINDIR . '/php';
        foreach ($candidates as $p) {
            if ($p && is_file($p) && is_executable($p)) return $p;
        }
        return null;
    }

    // --- Auswertung ---

    public static function describeError(?string $code, ?string $detail): ?array
    {
        if (!$code) return null;
        [$title, $hint] = self::ERRORS[$code] ?? self::ERRORS['unknown'];
        return ['code' => $code, 'title' => $title, 'hint' => $hint, 'detail' => (string)$detail];
    }

    /** Ordnet den Exit-Code von imapsync einer Fehlerkategorie zu. */
    public static function classify(?int $rc): string
    {
        return match (true) {
            $rc === null                                 => 'aborted',
            $rc === 161                                  => 'auth_source',
            $rc === 162                                  => 'auth_target',
            $rc === 16                                   => 'auth',
            $rc === 101                                  => 'conn_source',
            $rc === 102, $rc === 10                      => 'conn_target',
            $rc === 12                                   => 'tls',
            $rc === 113                                  => 'quota',
            $rc === 118                                  => 'limit',
            $rc === 8                                    => 'locked',
            in_array($rc, [6, 129, 130, 137, 143], true) => 'aborted',
            in_array($rc, [111, 112, 114, 115, 116, 117, 119, 120, 121], true) => 'partial',
            $rc === 126, $rc === 127                     => 'no_imapsync',
            default                                      => 'unknown',
        };
    }

    public static function parseStats(string $log): array
    {
        $num = static function (string $re) use ($log): ?int {
            return preg_match_all($re, $log, $m) ? (int)end($m[1]) : null;
        };
        return [
            'messages'          => $num('/^Host1 Nb messages:\s+(\d+)/m'),
            'bytes'             => $num('/^Host1 Total size:\s+(\d+)/m'),
            'transferred_msgs'  => $num('/^Messages transferred\s*:\s*(\d+)/m'),
            'transferred_bytes' => $num('/^Total bytes transferred\s*:\s*(\d+)/m'),
        ];
    }

    /** Die aussagekräftigsten Zeilen aus dem Log – „Err n/m: …“, sonst die letzten Zeilen. */
    public static function errorDetail(string $log): string
    {
        $lines = array_values(array_filter(array_map('trim', explode("\n", $log)), static fn($l) => $l !== ''));
        $errs  = array_values(preg_grep('/^Err \d+\/\d+:/', $lines) ?: []);
        $pick  = $errs ? array_slice($errs, 0, 3) : array_slice($lines, -3);
        $pick  = array_map(static fn($l) => preg_replace('/^Err \d+\/\d+:\s*/', '', $l), $pick);
        return mb_substr(implode(' | ', $pick), 0, 600);
    }

    public static function tail(string $file, int $bytes = 65536): string
    {
        if (!is_file($file)) return '';
        $fh = @fopen($file, 'r');
        if (!$fh) return '';
        $size = (int)(fstat($fh)['size'] ?? 0);
        fseek($fh, max(0, $size - $bytes));
        $data = (string)stream_get_contents($fh);
        fclose($fh);
        return $data;
    }

    /** Fortschritt eines laufenden Syncs aus der letzten „… msgs left“-Zeile. */
    public static function progress(int $id): ?array
    {
        $tail = self::tail(self::logFile($id, 'sync'), 8192);
        if ($tail === '' || !preg_match_all('/(\d+) s\s+(\d+)\/(\d+) msgs left/', $tail, $m, PREG_SET_ORDER)) return null;
        $last = end($m);
        $mib  = preg_match_all('/([\d.]+) MiB copied/', $tail, $mm) ? (float)end($mm[1]) : 0.0;
        return ['mib' => $mib, 'eta_s' => (int)$last[1], 'left' => (int)$last[2], 'total' => (int)$last[3]];
    }

    // --- Sperre: alle Änderungen an Jobs laufen nacheinander ---

    private static function locked(callable $fn, bool $wait): mixed
    {
        $fh = fopen(self::workDir() . '/tick.lock', 'c');
        if (!flock($fh, $wait ? LOCK_EX : LOCK_EX | LOCK_NB)) {
            fclose($fh);
            return null;
        }
        try {
            return $fn();
        } finally {
            flock($fh, LOCK_UN);
            fclose($fh);
        }
    }

    // --- Einreihen und Stoppen ---

    /** Reiht einen Lauf ein. $kind: 'dry' (Prüfung) oder 'sync' (Migration). */
    public static function enqueue(int $id, string $kind): void
    {
        self::locked(static function () use ($id, $kind) {
            $a = Accounts::find($id);
            if ($a['disabled']) throw new AppError('Das Konto ist deaktiviert.', 'disabled');
            if ($a['old_password'] === '' || $a['new_password'] === '') {
                throw new AppError('Für dieses Konto fehlen die Zugangsdaten.', 'no_credentials');
            }
            if ($kind === 'dry') {
                if ($a['dry_status'] === 'checking') return;
                Accounts::set($id, ['dry_status' => 'queued', 'dry_error_code' => null, 'dry_error_detail' => null]);
            } else {
                if ($a['status'] === 'running') return;
                Accounts::set($id, [
                    'status' => 'queued', 'attempts' => 0, 'retry_at' => null, 'error_code' => null, 'error_detail' => null,
                    'started_at' => null, 'finished_at' => null, 'transferred_msgs' => null, 'transferred_bytes' => null,
                ]);
            }
        }, true);
    }

    /** Stoppt laufende und wartende Läufe eines Kontos. */
    public static function stop(int $id): void
    {
        self::locked(static function () use ($id) {
            $a = Accounts::find($id);
            if ($a['job_pid']) {
                self::killTree((int)$a['job_pid']);
                self::cleanup($id);
            }
            $f = ['job_pid' => null, 'job_kind' => null, 'job_started_at' => null];
            if (in_array($a['status'], ['running', 'queued'], true)) {
                $f += ['status' => 'pending', 'retry_at' => null];
            }
            if (in_array($a['dry_status'], ['checking', 'queued'], true)) {
                $f += ['dry_status' => 'pending'];
            }
            Accounts::set($id, $f);
        }, true);
    }

    // --- Takt: beendete Läufe auswerten, wartende starten ---

    public static function tick(): void
    {
        self::locked(static function () {
            self::reap();
            self::startQueued();
        }, false);
    }

    public static function hasWork(): bool
    {
        return (bool)Db::run("SELECT 1 FROM accounts WHERE job_pid IS NOT NULL
                              OR (disabled = 0 AND (status = 'queued' OR dry_status = 'queued')) LIMIT 1")->fetchColumn();
    }

    private static function reap(): void
    {
        foreach (Db::run('SELECT * FROM accounts WHERE job_pid IS NOT NULL')->fetchAll() as $a) {
            $id  = (int)$a['id'];
            $pid = (int)$a['job_pid'];
            $log = self::logFile($id, (string)$a['job_kind']);

            if (self::alive($pid)) {
                $lastWrite = max((int)@filemtime($log), (int)$a['job_started_at']);
                if (time() - $lastWrite < self::HANG_SECONDS) continue;
                self::killTree($pid);
                self::finalize($a, null, 'hang');
                continue;
            }
            $rcFile = self::workDir() . "/$id.rc";
            $rc     = is_file($rcFile) ? trim((string)file_get_contents($rcFile)) : '';
            self::finalize($a, $rc !== '' && ctype_digit($rc) ? (int)$rc : null, null);
        }
    }

    private static function finalize(array $a, ?int $rc, ?string $forcedCode): void
    {
        $id   = (int)$a['id'];
        $kind = (string)$a['job_kind'];
        $log  = self::tail(self::logFile($id, $kind));
        $ok   = $forcedCode === null && $rc === 0;
        $f    = ['job_pid' => null, 'job_kind' => null, 'job_started_at' => null];
        self::cleanup($id);

        if ($ok) {
            $s = self::parseStats($log);
            if ($kind === 'dry') {
                $f += ['dry_status' => 'checked', 'dry_error_code' => null, 'dry_error_detail' => null,
                       'size_bytes' => $s['bytes'], 'message_count' => $s['messages']];
            } else {
                $f += ['status' => 'done', 'finished_at' => date('Y-m-d H:i:s'), 'retry_at' => null,
                       'error_code' => null, 'error_detail' => null,
                       'transferred_msgs' => $s['transferred_msgs'], 'transferred_bytes' => $s['transferred_bytes']];
                if ($s['bytes'] !== null)    $f['size_bytes']    = $s['bytes'];
                if ($s['messages'] !== null) $f['message_count'] = $s['messages'];
            }
            Accounts::set($id, $f);
            Log::app("Konto $id: " . ($kind === 'dry' ? 'Prüfung' : 'Migration') . ' erfolgreich beendet');
            return;
        }

        $code   = $forcedCode ?? self::classify($rc);
        $detail = self::errorDetail($log);

        if ($kind === 'dry') {
            $f += ['dry_status' => 'check_error', 'dry_error_code' => $code, 'dry_error_detail' => $detail];
            Accounts::set($id, $f);
            Log::app("Konto $id: Prüfung fehlgeschlagen ($code, Exit-Code " . ($rc ?? '–') . ')');
            return;
        }

        $attempts = (int)$a['attempts'];
        $max      = max(1, (int)Settings::get('max_attempts'));
        $f       += ['error_code' => $code, 'error_detail' => $detail];

        if (in_array($code, self::TRANSIENT, true) && $attempts < $max) {
            $wait = self::BACKOFF[max(0, min($attempts, count(self::BACKOFF)) - 1)];
            $f   += ['status' => 'queued', 'retry_at' => time() + $wait];
            Log::app("Konto $id: Versuch $attempts/$max fehlgeschlagen ($code, Exit-Code " . ($rc ?? '–') . "), Neuversuch in {$wait}s");
        } else {
            $f += ['status' => 'error', 'retry_at' => null, 'finished_at' => date('Y-m-d H:i:s')];
            Log::app("Konto $id: Migration fehlgeschlagen ($code, Exit-Code " . ($rc ?? '–') . ") nach $attempts Versuch(en)");
        }
        Accounts::set($id, $f);
    }

    private static function startQueued(): void
    {
        $running = (int)Db::run('SELECT COUNT(*) FROM accounts WHERE job_pid IS NOT NULL')->fetchColumn();
        $max     = max(1, (int)Settings::get('max_concurrent'));
        if ($running >= $max) return;

        $queued = Db::run("SELECT * FROM accounts
                           WHERE disabled = 0 AND job_pid IS NULL
                             AND (dry_status = 'queued' OR (status = 'queued' AND (retry_at IS NULL OR retry_at <= ?)))
                           ORDER BY id", [time()])->fetchAll();
        foreach ($queued as $a) {
            if ($running >= $max) break;
            if (self::start($a, $a['dry_status'] === 'queued' ? 'dry' : 'sync')) $running++;
        }
    }

    private static function start(array $a, string $kind): bool
    {
        $id   = (int)$a['id'];
        $fail = static function (string $code, string $detail = '') use ($id, $kind): bool {
            Accounts::set($id, $kind === 'dry'
                ? ['dry_status' => 'check_error', 'dry_error_code' => $code, 'dry_error_detail' => $detail]
                : ['status' => 'error', 'error_code' => $code, 'error_detail' => $detail, 'retry_at' => null,
                   'finished_at' => date('Y-m-d H:i:s')]);
            Log::app("Konto $id: Start nicht möglich ($code) $detail");
            return false;
        };

        $bin = self::imapsyncPath();
        if (!$bin) return $fail('no_imapsync');

        $oldPw = Crypto::decrypt($a['old_password']);
        $newPw = Crypto::decrypt($a['new_password']);
        if ($oldPw === '' || $newPw === '') return $fail('no_credentials');

        $work = self::workDir();
        $s    = Settings::all();
        $log  = self::logFile($id, $kind);
        self::cleanup($id);

        // Passwörter über Dateien übergeben – nicht über die Kommandozeile (sonst in „ps“ sichtbar)
        foreach (['p1' => $oldPw, 'p2' => $newPw] as $ext => $pw) {
            if (@file_put_contents("$work/$id.$ext", $pw . "\n") === false) return $fail('spawn', "$work ist nicht beschreibbar");
            chmod("$work/$id.$ext", 0600);
        }

        $cmd = escapeshellarg($bin)
            . ' --host1 ' . escapeshellarg((string)$s['source_host']) . ' --port1 ' . (int)$s['source_port']
            . ($s['source_ssl'] ? ' --ssl1' : '')
            . ' --user1 ' . escapeshellarg($a['old_username']) . ' --passfile1 ' . escapeshellarg("$work/$id.p1")
            . ' --host2 ' . escapeshellarg((string)$s['target_host']) . ' --port2 ' . (int)$s['target_port']
            . ($s['target_ssl'] ? ' --ssl2' : '')
            . ' --user2 ' . escapeshellarg($a['new_username']) . ' --passfile2 ' . escapeshellarg("$work/$id.p2")
            . ' --nolog --tmpdir ' . escapeshellarg("$work/tmp")
            . ' --pidfile ' . escapeshellarg("$work/$id.pid") . ' --pidfilelocking'
            . ' --automap --useuid'
            . ($s['delete2duplicates'] ? ' --delete2duplicates' : '')
            . ($kind === 'dry' ? ' --dry' : '');

        $attempt = $kind === 'sync' ? (int)$a['attempts'] + 1 : 1;
        $header  = '===== [' . date('Y-m-d H:i:s') . '] ' . ($kind === 'dry' ? 'Prüfung' : "Migration, Versuch $attempt") . " =====\n";
        $flags   = ($kind === 'sync' && $attempt > 1) ? FILE_APPEND : 0;
        if (@file_put_contents($log, $header, $flags) === false) return $fail('spawn', 'Logdatei ist nicht beschreibbar');

        // Unter-Shell hält den Exit-Code fest; ihre PID wird überwacht.
        $full = '( ' . $cmd . ' >> ' . escapeshellarg($log) . ' 2>&1; echo $? > ' . escapeshellarg("$work/$id.rc") . ' )'
              . ' > /dev/null 2>&1 < /dev/null & echo $!';
        $out = [];
        exec($full, $out);
        $pid = (int)($out[0] ?? 0);
        if ($pid <= 0) {
            self::cleanup($id);
            return $fail('spawn');
        }

        $f = ['job_pid' => $pid, 'job_kind' => $kind, 'job_started_at' => time()];
        if ($kind === 'dry') {
            $f += ['dry_status' => 'checking'];
        } else {
            $f += ['status' => 'running', 'attempts' => $attempt, 'retry_at' => null];
            if ($attempt === 1) $f += ['started_at' => date('Y-m-d H:i:s')];
        }
        Accounts::set($id, $f);
        Log::app("Konto $id: " . ($kind === 'dry' ? 'Prüfung' : "Migration (Versuch $attempt)") . " gestartet, PID $pid");
        return true;
    }

    // --- Prozesse ---

    /** Läuft die Unter-Shell noch – und ist es wirklich unsere (Schutz vor wiederverwendeten PIDs)? */
    private static function alive(int $pid): bool
    {
        if ($pid <= 1) return false;
        $out = [];
        exec('ps -ww -p ' . $pid . ' -o command= 2>/dev/null', $out);
        return $out && str_contains(implode(' ', $out), self::workDir());
    }

    private static function killTree(int $pid): void
    {
        if (!self::alive($pid)) return;
        exec('pkill -TERM -P ' . $pid . ' 2>/dev/null');
        for ($i = 0; $i < 30 && self::alive($pid); $i++) usleep(100_000);
        if (self::alive($pid)) {
            exec('pkill -KILL -P ' . $pid . ' 2>/dev/null');
            exec('kill -KILL ' . $pid . ' 2>/dev/null');
        }
    }

    private static function cleanup(int $id): void
    {
        foreach (['p1', 'p2', 'rc', 'pid'] as $ext) @unlink(self::workDir() . "/$id.$ext");
    }

    // --- Worker ---

    public static function workerRunning(): bool
    {
        $fh   = fopen(self::workDir() . '/worker.lock', 'c');
        $free = flock($fh, LOCK_EX | LOCK_NB);
        if ($free) flock($fh, LOCK_UN);
        fclose($fh);
        return !$free;
    }

    /** Startet den Hintergrund-Worker, falls keiner läuft. false = nicht möglich. */
    public static function ensureWorker(): bool
    {
        if (self::workerRunning()) return true;
        $php = self::phpCli();
        if (!$php) return false;
        exec(escapeshellarg($php) . ' ' . escapeshellarg(APP_ROOT . '/worker.php') . ' > /dev/null 2>&1 < /dev/null &');
        return true;
    }
}
