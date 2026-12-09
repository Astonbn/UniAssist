<?php
/**
 * UniAssist UMS - bootstrap. Every UMS page starts with:  require __DIR__ . '/../app/bootstrap.php';
 * Loads configuration, the existing chatbot helpers (escaping, flash messages, session, CSRF) and the UMS classes.
 */
if (defined('UMS_BOOTSTRAPPED')) {
    return;
}
define('UMS_BOOTSTRAPPED', true);
define('UMS_ROOT', dirname(__DIR__));

require_once UMS_ROOT . '/config/app.php';
require_once UMS_ROOT . '/config/database.php';
require_once UMS_ROOT . '/includes/functions.php';
require_once UMS_ROOT . '/includes/auth.php';          // start_secure_session(), csrf_token(), verify_csrf(), is_post()

spl_autoload_register(function ($class) {
    $prefix = 'UniAssist\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = UMS_ROOT . '/app/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

/** URL path of the project folder, e.g. "" (PHP built-in server) or "/uniassist" (XAMPP). */
function base_path()
{
    static $base = null;
    if ($base === null) {
        $root = str_replace('\\', '/', (string) realpath(UMS_ROOT));
        $doc = str_replace('\\', '/', (string) realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));
        $base = ($doc !== '' && strncasecmp($root, $doc, strlen($doc)) === 0) ? rtrim(substr($root, strlen($doc)), '/') : '';
    }
    return $base;
}

/** Root-relative URL of a project path, e.g. url('portal/index.php'). */
function url($path = '')
{
    return base_path() . '/' . ltrim($path, '/');
}

/** Asset URL with a cache-busting version. */
function asset($path)
{
    $file = UMS_ROOT . '/' . ltrim($path, '/');
    return e(url($path)) . (is_file($file) ? '?v=' . filemtime($file) : '');
}

function client_ip()
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

/** A system setting from the database, with a default. */
function setting($key, $default = '')
{
    static $cache = null;
    if ($cache === null) {
        $cache = array();
        try {
            foreach (db()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll() as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Exception $ex) {
        }
    }
    return array_key_exists($key, $cache) && $cache[$key] !== '' ? $cache[$key] : $default;
}
