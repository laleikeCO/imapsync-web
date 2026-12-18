<?php
// bootstrap.php – gemeinsame Initialisierung für Web, API und Worker
declare(strict_types=1);

date_default_timezone_set('Europe/Berlin');
umask(0077); // neue Dateien nur für den eigenen Nutzer lesbar

define('APP_ROOT', __DIR__);

foreach (['Env', 'Log', 'Db', 'Settings', 'Crypto', 'Mailer', 'Auth', 'Accounts', 'ImapClient', 'Jobs', 'Csv'] as $class) {
    require APP_ROOT . "/lib/$class.php";
}

Env::load(APP_ROOT . '/.env');

define('DATA_DIR', rtrim((string)Env::get('APP_DATA_DIR', APP_ROOT . '/protected'), '/'));

foreach ([DATA_DIR, DATA_DIR . '/logs', DATA_DIR . '/work', DATA_DIR . '/work/tmp'] as $dir) {
    if (!is_dir($dir)) @mkdir($dir, 0700, true);
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('error_log', DATA_DIR . '/php-error.log');
error_reporting(E_ALL);

// Warnungen und Notices werden zu Exceptions – nichts läuft still weiter.
set_error_handler(static function (int $no, string $msg, string $file, int $line): bool {
    if (!(error_reporting() & $no)) return false; // mit @ unterdrückt
    throw new ErrorException($msg, 0, $no, $file, $line);
});

/** Fehler, dessen Meldung dem Nutzer gezeigt werden darf. */
class AppError extends RuntimeException
{
    public function __construct(string $message, public string $errorCode = 'error', public int $http = 400)
    {
        parent::__construct($message);
    }
}
