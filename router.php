<?php
// router.php – nur für den eingebauten PHP-Server (php -S localhost:8083 router.php).
// Der eingebaute Server kennt keine .htaccess; dieses Skript sperrt dieselben Pfade.
declare(strict_types=1);

if (PHP_SAPI !== 'cli-server') {
    http_response_code(403);
    exit;
}

$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));

// Nur Dateien unter /assets/ werden direkt ausgeliefert.
if (preg_match('#^/assets/[A-Za-z0-9._-]+\.(js|css|svg|png|ico)$#', $path) && is_file(__DIR__ . $path)) {
    return false;
}

if ($path !== '/' && $path !== '/index.php') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Nicht gefunden';
    return true;
}

require __DIR__ . '/index.php';
