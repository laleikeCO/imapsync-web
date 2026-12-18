<?php
// Db.php – SQLite-Verbindung und Schema
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;

        $pdo = new PDO('sqlite:' . DATA_DIR . '/app.sqlite', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA synchronous = NORMAL');
        self::$pdo = $pdo;
        self::migrate();
        return $pdo;
    }

    private static function migrate(): void
    {
        $pdo     = self::$pdo;
        $version = (int)$pdo->query('PRAGMA user_version')->fetchColumn();

        if ($version < 1) {
            $pdo->exec("
                CREATE TABLE IF NOT EXISTS settings (
                    key   TEXT PRIMARY KEY,
                    value TEXT NOT NULL
                );
                CREATE TABLE IF NOT EXISTS accounts (
                    id                INTEGER PRIMARY KEY AUTOINCREMENT,
                    email             TEXT NOT NULL UNIQUE COLLATE NOCASE,
                    old_username      TEXT NOT NULL,
                    old_password      TEXT NOT NULL DEFAULT '',
                    new_username      TEXT NOT NULL,
                    new_password      TEXT NOT NULL DEFAULT '',
                    disabled          INTEGER NOT NULL DEFAULT 0,
                    dry_status        TEXT NOT NULL DEFAULT 'pending',
                    status            TEXT NOT NULL DEFAULT 'pending',
                    size_bytes        INTEGER,
                    message_count     INTEGER,
                    job_kind          TEXT,
                    job_pid           INTEGER,
                    job_started_at    INTEGER,
                    attempts          INTEGER NOT NULL DEFAULT 0,
                    retry_at          INTEGER,
                    error_code        TEXT,
                    error_detail      TEXT,
                    dry_error_code    TEXT,
                    dry_error_detail  TEXT,
                    started_at        TEXT,
                    finished_at       TEXT,
                    transferred_msgs  INTEGER,
                    transferred_bytes INTEGER,
                    created_at        TEXT NOT NULL
                );
                CREATE TABLE IF NOT EXISTS auth_events (
                    kind TEXT NOT NULL,
                    key  TEXT NOT NULL,
                    ts   INTEGER NOT NULL
                );
                CREATE INDEX IF NOT EXISTS auth_events_idx ON auth_events (kind, key, ts);
                PRAGMA user_version = 1;
            ");
        }
    }

    public static function run(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }
}
