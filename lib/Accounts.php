<?php
// Accounts.php – Konten in SQLite; Passwörter verschlüsselt, nie in API-Antworten
declare(strict_types=1);

final class Accounts
{
    public static function all(): array
    {
        return Db::run('SELECT * FROM accounts ORDER BY id')->fetchAll();
    }

    public static function find(int $id): array
    {
        $row = Db::run('SELECT * FROM accounts WHERE id = ?', [$id])->fetch();
        if (!$row) throw new AppError('Konto nicht gefunden.', 'not_found', 404);
        return $row;
    }

    public static function emailExists(string $email, int $exceptId = 0): bool
    {
        return (bool)Db::run('SELECT 1 FROM accounts WHERE email = ? AND id != ?', [$email, $exceptId])->fetchColumn();
    }

    /** Prüft und normalisiert Eingaben. $requirePasswords = false: leere Passwörter bleiben unverändert. */
    public static function validate(array $d, bool $requirePasswords): array
    {
        $email   = trim((string)($d['email'] ?? ''));
        $oldUser = trim((string)($d['old_username'] ?? '')) ?: $email;
        $newUser = trim((string)($d['new_username'] ?? '')) ?: $email;
        $oldPw   = (string)($d['old_password'] ?? '');
        $newPw   = (string)($d['new_password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new AppError('Ungültige E-Mail-Adresse.', 'validation');
        }
        foreach ([$oldUser, $newUser, $oldPw, $newPw] as $v) {
            if (preg_match('/[\r\n\0]/', $v)) {
                throw new AppError('Benutzernamen und Passwörter dürfen keine Zeilenumbrüche enthalten.', 'validation');
            }
        }
        if ($requirePasswords && ($oldPw === '' || $newPw === '')) {
            throw new AppError('Altes und neues Passwort sind erforderlich.', 'validation');
        }
        return ['email' => $email, 'old_username' => $oldUser, 'new_username' => $newUser,
                'old_password' => $oldPw, 'new_password' => $newPw];
    }

    public static function create(array $d): int
    {
        $v = self::validate($d, true);
        if (self::emailExists($v['email'])) throw new AppError('Dieses Konto existiert bereits.', 'duplicate');
        Db::run('INSERT INTO accounts (email, old_username, old_password, new_username, new_password, created_at)
                 VALUES (?, ?, ?, ?, ?, ?)', [
            $v['email'], $v['old_username'], Crypto::encrypt($v['old_password']),
            $v['new_username'], Crypto::encrypt($v['new_password']), date('Y-m-d H:i:s'),
        ]);
        return (int)Db::pdo()->lastInsertId();
    }

    public static function set(int $id, array $fields): void
    {
        if (!$fields) return;
        $sets = implode(', ', array_map(static fn($k) => "$k = ?", array_keys($fields)));
        Db::run("UPDATE accounts SET $sets WHERE id = ?", [...array_values($fields), $id]);
    }

    public static function delete(int $id): void
    {
        Db::run('DELETE FROM accounts WHERE id = ?', [$id]);
        foreach (['', '_dry'] as $suffix) @unlink(DATA_DIR . "/logs/{$id}{$suffix}.log");
    }

    /** Darstellung für den Browser – ohne Passwörter. */
    public static function publicRow(array $a): array
    {
        $running = $a['status'] === 'running';
        return [
            'id'                => (int)$a['id'],
            'email'             => $a['email'],
            'old_username'      => $a['old_username'],
            'new_username'      => $a['new_username'],
            'has_credentials'   => $a['old_password'] !== '' && $a['new_password'] !== '',
            'disabled'          => (bool)$a['disabled'],
            'dry_status'        => $a['dry_status'],
            'status'            => $a['status'],
            'size_bytes'        => $a['size_bytes'] !== null ? (int)$a['size_bytes'] : null,
            'message_count'     => $a['message_count'] !== null ? (int)$a['message_count'] : null,
            'attempts'          => (int)$a['attempts'],
            'retry_at'          => $a['retry_at'] !== null ? (int)$a['retry_at'] : null,
            'error'             => Jobs::describeError($a['error_code'], $a['error_detail']),
            'dry_error'         => Jobs::describeError($a['dry_error_code'], $a['dry_error_detail']),
            'started_at'        => $a['started_at'],
            'finished_at'       => $a['finished_at'],
            'transferred_msgs'  => $a['transferred_msgs'] !== null ? (int)$a['transferred_msgs'] : null,
            'transferred_bytes' => $a['transferred_bytes'] !== null ? (int)$a['transferred_bytes'] : null,
            'progress'          => $running ? Jobs::progress((int)$a['id']) : null,
        ];
    }

    public static function publicList(): array
    {
        return array_map([self::class, 'publicRow'], self::all());
    }

    /** Einmalige Übernahme aus der alten accounts.json (Klartext) in die Datenbank. */
    public static function importLegacy(): int
    {
        $file = DATA_DIR . '/accounts.json';
        if (!is_file($file) || !is_readable($file)) return 0;
        if ((int)Db::run('SELECT COUNT(*) FROM accounts')->fetchColumn() > 0) return 0;
        $old = json_decode((string)file_get_contents($file), true);
        if (!is_array($old) || !$old) return 0;

        $n = 0;
        foreach ($old as $a) {
            try {
                self::create([
                    'email'        => $a['email'] ?? '',
                    'old_username' => $a['old_username'] ?? '',
                    'old_password' => $a['old_password'] ?? '',
                    'new_username' => $a['new_username'] ?? '',
                    'new_password' => $a['new_password'] ?? '',
                ]);
                $n++;
            } catch (AppError $e) {
                Log::app('Altes Konto nicht übernommen: ' . $e->getMessage());
            }
        }
        if ($n) Log::app("$n Konten aus alter accounts.json übernommen – die Datei enthält weiterhin Klartext-Passwörter und sollte gelöscht werden");
        return $n;
    }
}
