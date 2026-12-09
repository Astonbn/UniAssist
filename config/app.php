<?php
/**
 * UniAssist UMS - application configuration.
 * Secrets and machine-specific values go into config/local.php (copy config/local.php.example); that file is not part of the download.
 */
if (is_file(__DIR__ . '/local.php')) {
    require __DIR__ . '/local.php';
}

if (!defined('APP_ENV'))            { define('APP_ENV', 'development'); }   // 'development' or 'production'
if (!defined('APP_NAME'))           { define('APP_NAME', 'UniAssist'); }
if (!defined('SESSION_IDLE_SECONDS')) { define('SESSION_IDLE_SECONDS', 1800); }   // 30 minutes
if (!defined('LOGIN_MAX_ATTEMPTS')) { define('LOGIN_MAX_ATTEMPTS', 5); }          // failed logins per account ...
if (!defined('LOGIN_IP_MAX_ATTEMPTS')) { define('LOGIN_IP_MAX_ATTEMPTS', 30); }   // ... and per IP address
if (!defined('LOGIN_LOCK_MINUTES')) { define('LOGIN_LOCK_MINUTES', 15); }          // ... within this window
if (!defined('PASSWORD_MIN_LENGTH')) { define('PASSWORD_MIN_LENGTH', 10); }
if (!defined('RESET_TOKEN_MINUTES')) { define('RESET_TOKEN_MINUTES', 60); }
if (!defined('MAIL_ENABLED'))       { define('MAIL_ENABLED', false); }            // true only when the server can really send e-mail
if (!defined('MAIL_FROM'))          { define('MAIL_FROM', 'no-reply@university.example'); }
if (!defined('PAGE_SIZE'))          { define('PAGE_SIZE', 15); }
