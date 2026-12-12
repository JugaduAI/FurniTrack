<?php
// The app directory is never a static document root.
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
ob_start();
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: private, no-store');
header('X-Robots-Tag: noindex, nofollow');
set_exception_handler(static function (Throwable $e) {
    error_log('FurniTrack request failed at ' . basename($e->getFile()) . ':' . $e->getLine() . ' (' . $e->getCode() . ')');
    if (ob_get_length()) ob_clean();
    http_response_code(500);
    echo 'FurniTrack could not process this request. Please try again.';
});
$root = dirname(__DIR__) . '/app';
$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
if ($path === '/') $path = '/index.php';
if (in_array($path, ['/owner/includes/layout.css', '/staff/includes/layout.css'], true)) {
    header('Content-Type: text/css; charset=utf-8');
    readfile($root . $path);
    exit;
}
if (!preg_match('~^/(?:index|login|logout|superadmin_login|setup|(?:owner|staff|superadmin|print_queue)/[a-z_]+)\.php$~D', $path)
    || !is_file($root . $path)) {
    http_response_code(404);
    exit('Page not found.');
}
require_once $root . '/config/database.php';
if (!$dbReady) {
    if ($path === '/index.php') {
        header('Location: /login.php');
        exit;
    }
    if (!in_array($path, ['/login.php','/superadmin_login.php'], true) || $_SERVER['REQUEST_METHOD'] === 'POST') {
        http_response_code(503);
        exit('FurniTrack is waiting for a database connection.');
    }
    $_SESSION = [];
} elseif (!in_array($path, ['/print_queue/poll.php','/print_queue/complete.php'], true)) {
    require $root . '/config/session.php';
}
$_SERVER['PHP_SELF'] = $_SERVER['SCRIPT_NAME'] = $path;
chdir(dirname($root . $path));
require $root . $path;
