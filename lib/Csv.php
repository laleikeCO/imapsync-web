<?php
// Csv.php – liest die Kontenliste (E-Mail, altes Passwort, neues Passwort, neuer Benutzername)
declare(strict_types=1);

final class Csv
{
    /** @return array{rows: array<int, array>, invalid: int} */
    public static function parse(string $content): array
    {
        $content = preg_replace('/^\xEF\xBB\xBF/', '', $content) ?? $content; // BOM entfernen
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $firstLine = strtok($content, "\r\n") ?: '';
        $delim     = substr_count($firstLine, ';') >= substr_count($firstLine, ',') ? ';' : ',';

        $fh = fopen('php://memory', 'w+');
        fwrite($fh, $content);
        rewind($fh);

        $headers = fgetcsv($fh, null, $delim, '"', '');
        if (!$headers) return ['rows' => [], 'invalid' => 0];
        $headers = array_map(static fn($h) => strtolower(trim((string)$h)), $headers);

        // Spalten anhand der Überschriften finden, sonst Reihenfolge 0–3
        $map = ['email' => -1, 'old_pw' => -1, 'new_pw' => -1, 'new_user' => -1];
        foreach ($headers as $i => $h) {
            if ($map['new_pw'] < 0 && preg_match('/neu.*(pass|pw|kennwort)|new.*(pass|pw)|(pass|pw|kennwort).*neu/', $h)) { $map['new_pw'] = $i; continue; }
            if ($map['old_pw'] < 0 && preg_match('/(alt|aktuell|current|old|bisherig).*(pass|pw|kennwort)|(pass|pw|kennwort).*(alt|aktuell|old)/', $h)) { $map['old_pw'] = $i; continue; }
            if ($map['new_user'] < 0 && preg_match('/benutzer|nutzername|username|user.*name|kennung/', $h)) { $map['new_user'] = $i; continue; }
            if ($map['email'] < 0 && preg_match('/mail|adresse|postfach/', $h)) { $map['email'] = $i; }
        }
        $hasHeader = $map['email'] >= 0 || $map['old_pw'] >= 0 || $map['new_pw'] >= 0;
        foreach (['email' => 0, 'old_pw' => 1, 'new_pw' => 2, 'new_user' => 3] as $k => $idx) {
            if ($map[$k] < 0 && !in_array($idx, $map, true)) $map[$k] = $idx;
        }
        if (!$hasHeader) rewind($fh); // erste Zeile ist bereits ein Konto

        $rows    = [];
        $invalid = 0;
        while (($cols = fgetcsv($fh, null, $delim, '"', '')) !== false) {
            if ($cols === [null] || trim(implode('', array_map('strval', $cols))) === '') continue;
            $get   = static fn(string $k) => $map[$k] >= 0 ? (string)($cols[$map[$k]] ?? '') : '';
            $email = trim($get('email'));
            $oldPw = $get('old_pw');
            $newPw = $get('new_pw');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $oldPw === '' || $newPw === '') {
                $invalid++;
                continue;
            }
            $rows[] = [
                'email'        => $email,
                'old_username' => $email,
                'old_password' => $oldPw,
                'new_password' => $newPw,
                'new_username' => trim($get('new_user')) ?: $email,
            ];
        }
        fclose($fh);
        return ['rows' => $rows, 'invalid' => $invalid];
    }

    /** Ergebnisliste als CSV-Text (ohne Passwörter). */
    public static function export(array $accounts): string
    {
        $fh = fopen('php://memory', 'w+');
        fputcsv($fh, ['E-Mail', 'Neuer Benutzername', 'Status', 'Mails (Quelle)', 'Bytes (Quelle)',
                      'Mails übertragen', 'Bytes übertragen', 'Versuche', 'Gestartet', 'Beendet', 'Fehler'], ';', '"', '');
        // Schutz vor Formel-Injektion in Tabellenprogrammen
        $safe = static fn($v) => is_string($v) && preg_match('/^[=+\-@]/', $v) ? "'" . $v : $v;
        foreach ($accounts as $a) {
            fputcsv($fh, array_map($safe, [
                $a['email'], $a['new_username'], $a['status'], $a['message_count'], $a['size_bytes'],
                $a['transferred_msgs'], $a['transferred_bytes'], $a['attempts'], $a['started_at'], $a['finished_at'],
                $a['error'] ? $a['error']['title'] : '',
            ]), ';', '"', '');
        }
        rewind($fh);
        return "\xEF\xBB\xBF" . stream_get_contents($fh);
    }
}
