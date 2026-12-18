<?php
// Settings.php – Einstellungen in SQLite (Server, Parallelität, Optionen)
declare(strict_types=1);

final class Settings
{
    private const DEFAULTS = [
        'source_host'        => '',
        'source_port'        => 993,
        'source_ssl'         => true,
        'target_host'        => '',
        'target_port'        => 993,
        'target_ssl'         => true,
        'max_concurrent'     => 3,
        'max_attempts'       => 3,
        'delete2duplicates'  => false,
        'tls_verify'         => true,
    ];

    private static ?array $cache = null;

    public static function all(): array
    {
        if (self::$cache !== null) return self::$cache;

        $rows = Db::run('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!$rows) $rows = self::importLegacy();

        $data = self::DEFAULTS;
        foreach ($rows as $k => $v) {
            if (array_key_exists($k, $data)) $data[$k] = json_decode($v, true);
        }
        return self::$cache = $data;
    }

    public static function get(string $key): mixed
    {
        return self::all()[$key] ?? null;
    }

    public static function save(array $values): void
    {
        $pdo = Db::pdo();
        $pdo->beginTransaction();
        foreach ($values as $k => $v) {
            if (!array_key_exists($k, self::DEFAULTS)) continue;
            Db::run('INSERT INTO settings (key, value) VALUES (?, ?)
                     ON CONFLICT(key) DO UPDATE SET value = excluded.value', [$k, json_encode($v)]);
        }
        $pdo->commit();
        self::$cache = null;
    }

    public static function isConfigured(): bool
    {
        $s = self::all();
        return $s['source_host'] !== '' && $s['target_host'] !== '';
    }

    /** Übernimmt Server-Angaben einmalig aus der alten protected/config.json. */
    private static function importLegacy(): array
    {
        $file = DATA_DIR . '/config.json';
        if (!is_file($file) || !is_readable($file)) return [];
        $old = json_decode((string)file_get_contents($file), true);
        if (!is_array($old)) return [];

        $new = [];
        foreach (['source_host', 'target_host'] as $k) {
            if (isset($old[$k])) $new[$k] = trim((string)$old[$k]);
        }
        foreach (['source_port', 'target_port', 'max_concurrent'] as $k) {
            if (isset($old[$k])) $new[$k] = (int)$old[$k];
        }
        foreach (['source_ssl', 'target_ssl'] as $k) {
            if (isset($old[$k])) $new[$k] = !empty($old[$k]);
        }
        if (!$new) return [];

        self::save($new);
        Log::app('Einstellungen aus alter config.json übernommen');
        return Db::run('SELECT key, value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
