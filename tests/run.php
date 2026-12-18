<?php
// tests/run.php – Tests ohne Framework: php tests/run.php
// Arbeitet in einem eigenen Temp-Verzeichnis und mit tests/fake-imapsync.sh –
// es werden weder echte Postfächer noch die Daten in protected/ angefasst.
declare(strict_types=1);

$tmp = sys_get_temp_dir() . '/imapsync-test-' . bin2hex(random_bytes(4));
mkdir($tmp, 0700, true);
putenv("APP_DATA_DIR=$tmp");
putenv('IMAPSYNC_PATH=' . __DIR__ . '/fake-imapsync.sh');
putenv('DEV_LOGIN_LOG=1');
putenv('RESEND_API_KEY=');
putenv('APP_KEY=');
$_SERVER['REMOTE_ADDR'] = '127.0.0.1';

require dirname(__DIR__) . '/bootstrap.php';

session_save_path($tmp);
session_start();

$passed = 0;
$failed = 0;

function out(string $s): void
{
    fwrite(STDOUT, $s . "\n"); // nicht echo – sonst gelten Header als gesendet
}

function check(string $name, bool $ok, string $info = ''): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    out(($ok ? '  ok   ' : '  FAIL ') . $name . (!$ok && $info !== '' ? "  → $info" : ''));
}

function throws(callable $fn, string $code): bool
{
    try {
        $fn();
    } catch (AppError $e) {
        return $e->errorCode === $code;
    }
    return false;
}

/** Taktet, bis die Bedingung erfüllt ist (höchstens $seconds). */
function waitFor(callable $cond, float $seconds = 8.0): bool
{
    $end = microtime(true) + $seconds;
    do {
        Jobs::tick();
        if ($cond()) return true;
        usleep(150_000);
    } while (microtime(true) < $end);
    return false;
}

function account(string $user): int
{
    return Accounts::create([
        'email' => "$user@example.com", 'old_username' => $user, 'old_password' => 'GEHEIM-alt-' . $user,
        'new_username' => "$user@neu.example", 'new_password' => 'GEHEIM-neu-' . $user,
    ]);
}

// ---------------------------------------------------------------------------
out('Verschlüsselung');
$enc = Crypto::encrypt('pässwort "mit" Sonderzeichen');
check('Roundtrip', Crypto::decrypt($enc) === 'pässwort "mit" Sonderzeichen');
check('Klartext nicht enthalten', !str_contains($enc, 'pässwort'));
check('jedes Mal anderer Geheimtext', $enc !== Crypto::encrypt('pässwort "mit" Sonderzeichen'));
check('leer bleibt leer', Crypto::encrypt('') === '' && Crypto::decrypt('') === '');
check('manipulierter Wert wird abgelehnt', throws(fn() => Crypto::decrypt(substr($enc, 0, -4) . 'AAAA'), 'crypto'));

// ---------------------------------------------------------------------------
out('CSV');
$r = Csv::parse("\xEF\xBB\xBFE-Mail;Altes Passwort;Neues Passwort;Neuer Benutzername\n"
    . "a@example.com;alt1;neu1;a@neu.example\n"
    . "b@example.com;\"al;t2\";neu2;\n"
    . "kaputt;x;y;z\n"
    . "c@example.com;;neu3;\n");
check('zwei gültige Zeilen', count($r['rows']) === 2, json_encode($r));
check('zwei ungültige Zeilen gezählt', $r['invalid'] === 2);
check('Passwort mit Semikolon in Anführungszeichen', ($r['rows'][1]['old_password'] ?? '') === 'al;t2');
check('Benutzername fällt auf E-Mail zurück', ($r['rows'][1]['new_username'] ?? '') === 'b@example.com');
$r = Csv::parse("x@example.com,alt,neu,x2\ny@example.com,alt,neu,y2\n");
check('Komma-getrennt ohne Kopfzeile', count($r['rows']) === 2 && $r['rows'][0]['new_username'] === 'x2', json_encode($r));
$r = Csv::parse("Neues Passwort;Postfach;Aktuelles Passwort\nNEU;z@example.com;ALT\n");
check('Spalten werden an der Überschrift erkannt', ($r['rows'][0]['old_password'] ?? '') === 'ALT' && $r['rows'][0]['new_password'] === 'NEU', json_encode($r));

// ---------------------------------------------------------------------------
out('Auswertung von imapsync');
check('161 → Login Quelle', Jobs::classify(161) === 'auth_source');
check('162 → Login Ziel', Jobs::classify(162) === 'auth_target');
check('101 → Quelle nicht erreichbar', Jobs::classify(101) === 'conn_source');
check('113 → Quota', Jobs::classify(113) === 'quota');
check('111 → mit Fehlern beendet', Jobs::classify(111) === 'partial');
check('kein Exit-Code → abgebrochen', Jobs::classify(null) === 'aborted');
$s = Jobs::parseStats("Host1 Nb messages:                  701 messages\nHost1 Total size:             272377651 bytes (259.760 MiB)\n"
    . "Messages transferred                    : 693 \nTotal bytes transferred                 : 248608024 (237.091 MiB)\n");
check('Statistik gelesen', $s === ['messages' => 701, 'bytes' => 272377651, 'transferred_msgs' => 693, 'transferred_bytes' => 248608024], json_encode($s));
check('Fehlerzeilen bevorzugt', Jobs::errorDetail("bla\nErr 1/2: erstes\nErr 2/2: zweites\nEnde") === 'erstes | zweites');

// ---------------------------------------------------------------------------
out('Konten und Einstellungen');
Settings::save(['source_host' => 'alt.example', 'target_host' => 'neu.example', 'max_concurrent' => 2, 'max_attempts' => 3]);
check('Einstellungen gespeichert', Settings::get('source_host') === 'alt.example' && Settings::isConfigured());
$okId = account('ok');
$row  = Accounts::find($okId);
check('Passwort liegt verschlüsselt in der Datenbank', str_starts_with($row['old_password'], 'v1:') && !str_contains($row['old_password'], 'GEHEIM'));
$pub = json_encode(Accounts::publicList());
check('API-Darstellung enthält keine Passwörter', !str_contains($pub, 'GEHEIM') && !str_contains($pub, 'password') && !str_contains($pub, 'v1:'));
check('doppelte E-Mail wird abgelehnt', throws(fn() => account('ok'), 'duplicate'));
check('Zeilenumbruch im Passwort wird abgelehnt', throws(fn() => Accounts::create(['email' => 'n@example.com', 'old_password' => "a\nb", 'new_password' => 'x']), 'validation'));

// ---------------------------------------------------------------------------
out('Jobs (mit Fake-imapsync)');
Jobs::enqueue($okId, 'dry');
check('Prüfung läuft durch', waitFor(fn() => Accounts::find($okId)['dry_status'] === 'checked'), Accounts::find($okId)['dry_status']);
check('Größe und Anzahl übernommen', (int)Accounts::find($okId)['message_count'] === 40 && (int)Accounts::find($okId)['size_bytes'] === 1048576);

Jobs::enqueue($okId, 'sync');
check('Migration läuft durch', waitFor(fn() => Accounts::find($okId)['status'] === 'done'), Accounts::find($okId)['status']);
check('übertragene Mails erfasst', (int)Accounts::find($okId)['transferred_msgs'] === 40);
check('Passwortdateien wieder entfernt', !glob("$tmp/work/*.p1") && !glob("$tmp/work/*.p2") && !glob("$tmp/work/*.rc"));

$authId = account('authfail');
Jobs::enqueue($authId, 'sync');
check('Login-Fehler wird erkannt', waitFor(fn() => Accounts::find($authId)['status'] === 'error'));
$a = Accounts::find($authId);
check('Kategorie und Detail gesetzt', $a['error_code'] === 'auth_source' && str_contains((string)$a['error_detail'], 'Authentication failed'), json_encode([$a['error_code'], $a['error_detail']]));
check('kein Neuversuch bei Login-Fehler', (int)$a['attempts'] === 1 && $a['retry_at'] === null);

$flakyId = account('flaky');
Jobs::enqueue($flakyId, 'sync');
check('Verbindungsfehler → Neuversuch eingeplant', waitFor(fn() => Accounts::find($flakyId)['status'] === 'queued' && Accounts::find($flakyId)['retry_at'] !== null));
$a = Accounts::find($flakyId);
check('Wartezeit 60 Sekunden, Fehler bleibt sichtbar', (int)$a['retry_at'] - time() > 50 && $a['error_code'] === 'conn_source');
Jobs::tick();
check('vor Ablauf der Wartezeit kein Start', Accounts::find($flakyId)['job_pid'] === null);
Accounts::set($flakyId, ['retry_at' => time() - 1]);
check('zweiter Versuch gelingt', waitFor(fn() => Accounts::find($flakyId)['status'] === 'done'));
check('zwei Versuche gezählt, Fehler gelöscht', (int)Accounts::find($flakyId)['attempts'] === 2 && Accounts::find($flakyId)['error_code'] === null);

$slow = [account('slow1'), account('slow2'), account('slow3')];
foreach ($slow as $id) Jobs::enqueue($id, 'sync');
waitFor(fn() => Accounts::find($slow[1])['status'] === 'running', 4);
$states = array_map(fn($id) => Accounts::find($id)['status'], $slow);
check('höchstens 2 gleichzeitig', $states === ['running', 'running', 'queued'], json_encode($states));
usleep(300_000);
$p = Jobs::progress($slow[0]);
check('Fortschritt gelesen', $p !== null && $p['left'] === 30 && $p['total'] === 40 && $p['eta_s'] === 40, json_encode($p));
$pid = (int)Accounts::find($slow[0])['job_pid'];
$ps  = shell_exec("ps -ww -o command= -p $pid; pgrep -P $pid | xargs -I{} ps -ww -o command= -p {}") ?? '';
check('Passwort steht nicht in der Prozessliste', $ps !== '' && !str_contains($ps, 'GEHEIM'), $ps === '' ? 'Prozess nicht gefunden' : '');
check('Passwortdatei nur für den Besitzer lesbar', (fileperms("$tmp/work/{$slow[0]}.p1") & 0777) === 0600);
check('Bearbeiten/Einreihen während des Laufs ändert nichts', (function () use ($slow) {
    Jobs::enqueue($slow[0], 'sync');
    return Accounts::find($slow[0])['status'] === 'running';
})());
Jobs::stop($slow[0]);
$a = Accounts::find($slow[0]);
check('Stopp setzt auf „ausstehend“', $a['status'] === 'pending' && $a['job_pid'] === null);
usleep(200_000);
check('Prozess ist beendet', trim((string)shell_exec("ps -p $pid -o pid=")) === '');
check('wartendes Konto rückt nach', waitFor(fn() => Accounts::find($slow[2])['status'] === 'running', 4));
foreach ($slow as $id) Jobs::stop($id);
check('nach Stopp nichts mehr zu tun', !Jobs::hasWork());

Accounts::set($okId, ['disabled' => 1]);
check('deaktiviertes Konto lässt sich nicht starten', throws(fn() => Jobs::enqueue($okId, 'sync'), 'disabled'));

// ---------------------------------------------------------------------------
out('Login');
file_put_contents("$tmp/allowed_emails.txt", hash('sha256', 'erlaubt@example.com') . "\n");
$readCode = static function () use ($tmp): string {
    preg_match_all('/\[dev-login\] Code (\d{6})/', (string)file_get_contents("$tmp/app.log"), $m);
    return (string)end($m[1]);
};

$msg = Auth::requestCode('fremd@example.com');
check('fremde Adresse: gleiche Antwort, kein Code', $msg === Auth::GENERIC_SENT && empty($_SESSION['pending']));
check('Code-Eingabe ohne Anforderung scheitert', throws(fn() => Auth::verifyCode('123456'), 'code'));

$msg  = Auth::requestCode('Erlaubt@Example.com');
$code = $readCode();
check('zugelassene Adresse: Code erzeugt (6 Stellen)', strlen($code) === 6 && str_starts_with($msg, Auth::GENERIC_SENT));
check('Code liegt nur als Hash in der Session', !str_contains(json_encode($_SESSION), $code));
$wrong = $code === '000000' ? '111111' : '000000';
check('falscher Code wird abgelehnt', throws(fn() => Auth::verifyCode($wrong), 'code') && !Auth::isAuthed());
Auth::verifyCode($code);
check('richtiger Code meldet an', Auth::isAuthed() && $_SESSION['user_email'] === 'Erlaubt@Example.com');
check('Code ist danach verbraucht', throws(fn() => Auth::verifyCode($code), 'code'));

$_SESSION = [];
putenv('DEV_LOGIN_LOG=0');
check('ohne Entwicklungsmodus: Versandfehler wird gemeldet', throws(fn() => Auth::requestCode('erlaubt@example.com'), 'mail') && empty($_SESSION['pending']));
putenv('DEV_LOGIN_LOG=1');

Auth::requestCode('erlaubt@example.com');
$code = $readCode();
for ($i = 0; $i < 3; $i++) throws(fn() => Auth::verifyCode($code === '000000' ? '111111' : '000000'), 'code');
check('nach 3 Fehlversuchen ist auch der richtige Code ungültig', throws(fn() => Auth::verifyCode($code), 'blocked') || throws(fn() => Auth::verifyCode($code), 'code'));
check('danach ist die IP gesperrt', throws(fn() => Auth::requestCode('erlaubt@example.com'), 'blocked'));

$_SERVER['HTTP_X_CSRF_TOKEN'] = 'falsch';
check('falsches CSRF-Token wird abgelehnt', throws(fn() => Auth::checkCsrf(), 'csrf'));
$_SERVER['HTTP_X_CSRF_TOKEN'] = Auth::csrfToken();
check('richtiges CSRF-Token wird akzeptiert', !throws(fn() => Auth::checkCsrf(), 'csrf'));

// ---------------------------------------------------------------------------
session_write_close();
exec('rm -rf ' . escapeshellarg($tmp));
out('');
out("$passed bestanden, $failed fehlgeschlagen");
exit($failed ? 1 : 0);
