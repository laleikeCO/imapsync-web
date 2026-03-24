<?php
// Config.php
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');

class Config
{
    private static ?array $data = null;
    private static string $path = '';

    public static function load(): void
    {
        if (self::$data !== null) return;
        self::$path = __DIR__ . '/protected/config.json';
        if (!is_file(self::$path)) {
            self::$data = [];
            return;
        }
        $raw = file_get_contents(self::$path) ?: '{}';
        self::$data = json_decode($raw, true) ?: [];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        self::load();
        $parts = explode('.', $key);
        $val = self::$data;
        foreach ($parts as $p) {
            if (!is_array($val) || !array_key_exists($p, $val)) return $default;
            $val = $val[$p];
        }
        return $val;
    }

    public static function isConfigured(): bool
    {
        self::load();
        return !empty(self::$data['source_host'])
            && !empty(self::$data['target_host']);
    }

    public static function all(): array
    {
        self::load();
        return self::$data ?? [];
    }

    public static function save(array $data): void
    {
        self::$data = $data;
        file_put_contents(
            __DIR__ . '/protected/config.json',
            json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );
    }
}
