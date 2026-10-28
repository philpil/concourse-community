<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, 'Concourse\\')) return;
    $file = ROOT . '/app/' . str_replace('\\', '/', substr($class, 10)) . '.php';
    if (is_file($file)) require $file;
});
\Concourse\Support\Runtime::enforce();
date_default_timezone_set('UTC');
umask(0077);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
ini_set('zend.exception_ignore_args', '1');
foreach (['sessions', 'uploads', 'logs', 'cache'] as $directory) {
    if (!is_dir(ROOT . '/storage/' . $directory)) mkdir(ROOT . '/storage/' . $directory, 0700, true);
}
ini_set('error_log', ROOT . '/storage/logs/php.log');
