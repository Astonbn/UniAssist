<?php
/**
 * UniAssist - database configuration.
 *
 * Default values match a fresh XAMPP installation:
 *   user "root", empty password, MySQL on port 3306.
 * Change them here if your MySQL setup is different.
 */

if (!defined('DB_HOST')) { define('DB_HOST', '127.0.0.1'); }
if (!defined('DB_PORT')) { define('DB_PORT', '3307'); }
if (!defined('DB_NAME')) { define('DB_NAME', 'uniassist_ums'); }
if (!defined('DB_USER')) { define('DB_USER', 'root'); }
if (!defined('DB_PASS')) { define('DB_PASS', ''); }

if (!defined('DB_DSN')) {
    define('DB_DSN', 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4');
}

/**
 * Returns a shared PDO connection (created on first use).
 * Throws PDOException when the database is unreachable; callers must catch it.
 */
function db()
{
    static $pdo = null;

    if ($pdo === null) {
        $pdo = new PDO(DB_DSN, DB_USER, DB_PASS, array(
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ));
    }

    return $pdo;
}
