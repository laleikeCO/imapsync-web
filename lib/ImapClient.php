<?php
// ImapClient.php – kleiner IMAP-Client für Login-Test und „Zielpostfach leeren“
declare(strict_types=1);

final class ImapClient
{
    /** @var resource */
    private $sock;
    private int $n = 1;

    private function __construct($sock)
    {
        $this->sock = $sock;
    }

    public static function open(string $host, int $port, bool $ssl): self
    {
        if ($host === '' || preg_match('/[^A-Za-z0-9.\-:\[\]]/', $host)) {
            throw new AppError('Ungültiger Servername.', 'validation');
        }
        $verify = (bool)Settings::get('tls_verify');
        $ctx = stream_context_create(['ssl' => [
            'verify_peer'      => $verify,
            'verify_peer_name' => $verify,
        ]]);
        $sock = @stream_socket_client(($ssl ? 'ssl' : 'tcp') . "://$host:$port", $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            $last = (string)(error_get_last()['message'] ?? '');
            $why  = $errstr ?: ($last ?: 'unbekannter Fehler');
            if ($ssl && $verify && stripos($why . $last, 'certificate') !== false) {
                $why = 'TLS-Zertifikat konnte nicht geprüft werden';
            }
            throw new AppError("Verbindung zu $host:$port fehlgeschlagen: $why", 'imap_connect');
        }
        stream_set_timeout($sock, 20);

        // Begrüßung lesen
        for ($i = 0; $i < 10; $i++) {
            $line = fgets($sock, 4096);
            if ($line === false || preg_match('/^\* (OK|PREAUTH)/i', $line)) break;
        }
        return new self($sock);
    }

    /** Sendet einen Befehl und liest bis zur markierten Antwort. */
    public function cmd(string $cmd, bool $collect = true): array
    {
        $tag = 'T' . $this->n++;
        if (@fwrite($this->sock, "$tag $cmd\r\n") === false) return ['ok' => false, 'lines' => []];
        $lines = [];
        $ok    = false;
        while (!feof($this->sock)) {
            $line = fgets($this->sock, 8192);
            if ($line === false) break;
            $line = rtrim($line);
            if ($collect) $lines[] = $line;
            if (str_starts_with($line, "$tag OK")) { $ok = true; break; }
            if (preg_match('/^' . $tag . ' (NO|BAD)/', $line)) break;
        }
        return ['ok' => $ok, 'lines' => $lines];
    }

    public static function quote(string $s): string
    {
        if (preg_match('/[\r\n\0]/', $s)) throw new AppError('Ungültige Zeichen in den Zugangsdaten.', 'validation');
        return '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $s) . '"';
    }

    /** @return array{ok: bool, msg: string} */
    public function login(string $user, string $pass): array
    {
        $r    = $this->cmd('LOGIN ' . self::quote($user) . ' ' . self::quote($pass));
        $last = trim((string)(end($r['lines']) ?: ''));
        $last = preg_replace('/^T\d+\s+(?:OK|NO|BAD)\s*/i', '', $last) ?? '';
        return ['ok' => $r['ok'], 'msg' => $last !== '' ? $last : ($r['ok'] ? 'OK' : 'Keine Antwort vom Server')];
    }

    /** @return string[] auswählbare Ordner */
    public function folders(): array
    {
        $folders = [];
        foreach ($this->cmd('LIST "" "*"')['lines'] as $line) {
            if (!preg_match('/^\* LIST \(([^)]*)\)\s+(?:"[^"]*"|NIL)\s+(.+)$/', $line, $m)) continue;
            if (stripos($m[1], '\\Noselect') !== false) continue;
            $name = trim($m[2]);
            if ($name !== '' && $name[0] === '"') $name = stripslashes(substr($name, 1, -1));
            if ($name !== '') $folders[] = $name;
        }
        return $folders;
    }

    /** Löscht alle Mails in allen Ordnern. Gibt die Zahl der geleerten Ordner zurück. */
    public function purgeAll(): int
    {
        $cleared = 0;
        foreach ($this->folders() as $folder) {
            $r = $this->cmd('SELECT ' . self::quote($folder));
            if (!$r['ok']) continue;
            $exists = 0;
            foreach ($r['lines'] as $l) {
                if (preg_match('/^\* (\d+) EXISTS/', $l, $m)) $exists = (int)$m[1];
            }
            if ($exists === 0) continue;
            $this->cmd('STORE 1:* +FLAGS (\\Deleted)', false);
            $this->cmd('EXPUNGE', false);
            $cleared++;
        }
        return $cleared;
    }

    public function close(): void
    {
        if (is_resource($this->sock)) {
            $this->cmd('LOGOUT', false);
            @fclose($this->sock);
        }
    }

    /** @return array{ok: bool, msg: string} */
    public static function test(string $host, int $port, bool $ssl, string $user, string $pass): array
    {
        try {
            $c = self::open($host, $port, $ssl);
            $r = $c->login($user, $pass);
            $c->close();
            return $r;
        } catch (AppError $e) {
            return ['ok' => false, 'msg' => $e->getMessage()];
        }
    }
}
