<?php
// Env.php – liest .env; echte Umgebungsvariablen haben Vorrang
declare(strict_types=1);

final class Env
{
    private static array $data = [];

    public static function load(string $file): void
    {
        if (!is_file($file) || !is_readable($file)) return;
        foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || !str_contains($line, '=')) continue;
            [$key, $value] = array_map('trim', explode('=', $line, 2));
            if (strlen($value) >= 2 && ($value[0] === '"' || $value[0] === "'") && $value[-1] === $value[0]) {
                $value = substr($value, 1, -1);
            }
            self::$data[$key] = $value;
        }
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        $env = getenv($key);
        if ($env !== false && $env !== '') return $env;
        $val = self::$data[$key] ?? '';
        return $val !== '' ? $val : $default;
    }

    public static function bool(string $key): bool
    {
        return in_array(strtolower((string)self::get($key, '')), ['1', 'true', 'yes', 'on'], true);
    }
}
