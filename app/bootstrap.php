<?php

declare(strict_types=1);
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}
require dirname(__DIR__).'/vendor/autoload.php';
if (!is_file(dirname(__DIR__).'/config/local.php')) {
    http_response_code(503);
    exit('Instala el sistema mediante bin/install.php desde la consola.');
}
$config = require dirname(__DIR__).'/config/local.php';
try {
    $k = new \Concilio\Kernel($config);
} catch (\Throwable $e) {
    if (PHP_SAPI === 'cli') {
        throw $e;
    }
    error_log((string)$e);
    http_response_code(503);
    exit('El servicio no está disponible. Revisa la conexión y las migraciones desde la consola.');
}
if (PHP_SAPI !== 'cli') {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '43200');
    $sessionDirectory = dirname(__DIR__).'/storage/sessions';
    if (!is_dir($sessionDirectory)) {
        mkdir($sessionDirectory, 0700, true);
    }
    session_save_path($sessionDirectory);
    session_name('concilio_session');
    session_set_cookie_params(['lifetime' => 43200,'path' => '/','secure' => $config['secure_cookie'],'httponly' => true,'samesite' => 'Strict']);
    session_start();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    header('Cache-Control: no-store');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; connect-src 'self'; media-src 'self' blob:; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");
    if ($config['secure_cookie']) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}
