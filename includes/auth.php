<?php
/**
 * UniAssist - admin authentication, sessions and CSRF protection.
 */

require_once __DIR__ . '/functions.php';

const ADMIN_IDLE_TIMEOUT = 1800;   // seconds of inactivity before auto logout (30 min)
const ADMIN_MAX_ATTEMPTS = 5;      // failed logins before a temporary lock
const ADMIN_LOCK_SECONDS = 300;    // lock duration (5 min)

/** Start the session with hardened cookie settings. */
function start_secure_session()
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('UNIASSIST_ADMIN');
    session_set_cookie_params(array(
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ));
    session_start();
}

function admin_is_logged_in()
{
    start_secure_session();

    // Either the original chatbot-admin login (admin_users) or a UMS account that holds the permission "chatbot.manage".
    $legacy = !empty($_SESSION['admin_id']);
    $ums = !empty($_SESSION['ums_user_id']);
    if (!$legacy && !$ums) {
        return false;
    }
    if (time() - (int) ($_SESSION['last_activity'] ?? 0) > ADMIN_IDLE_TIMEOUT) {
        return false;
    }
    $agent = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    if (!isset($_SESSION['agent']) || !hash_equals($_SESSION['agent'], $agent)) {
        return false;
    }
    if (!$legacy) {
        require_once __DIR__ . '/../app/bootstrap.php';
        $u = \UniAssist\Core\Auth::user();
        return $u !== null && \UniAssist\Core\Permission::can('chatbot.manage', (int) $u['id']);
    }
    return true;
}

/** Name shown in the chatbot-admin header (legacy admin name or UMS full name). */
function admin_display_name()
{
    if (!empty($_SESSION['admin_username'])) {
        return (string) $_SESSION['admin_username'];
    }
    if (!empty($_SESSION['ums_user_id'])) {
        require_once __DIR__ . '/../app/bootstrap.php';
        $u = \UniAssist\Core\Auth::user();
        return $u ? (string) $u['full_name'] : 'admin';
    }
    return 'admin';
}

/** Block access to admin pages for anyone who is not logged in. */
function require_admin()
{
    send_security_headers();
    header('Cache-Control: no-store, no-cache, must-revalidate');

    if (!admin_is_logged_in()) {
        // A signed-in UMS user without the permission "chatbot.manage" must not be logged out - just told no.
        if (!empty($_SESSION['ums_user_id']) && empty($_SESSION['admin_id'])
            && time() - (int) ($_SESSION['last_activity'] ?? 0) <= ADMIN_IDLE_TIMEOUT
            && isset($_SESSION['agent']) && hash_equals($_SESSION['agent'], hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? ''))) {
            http_response_code(403);
            exit('<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><title>Access denied</title></head><body style="font-family:sans-serif;padding:2rem"><h1>Access denied</h1><p>Your account may not open the chatbot administration.</p><p><a href="../portal/index.php">Back to my dashboard</a></p></body></html>');
        }
        destroy_admin_session();
        start_secure_session();
        set_flash('warning', 'Please log in to continue.');
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();
}

/** Mark the session as an authenticated admin (call after password_verify succeeded). */
function admin_login_session(array $user)
{
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $user['id'];
    $_SESSION['admin_username'] = $user['username'];
    $_SESSION['last_activity'] = time();
    $_SESSION['agent'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    unset($_SESSION['login_attempts'], $_SESSION['lock_until']);
}

/** Fully destroy the session and its cookie (secure logout). */
function destroy_admin_session()
{
    start_secure_session();
    $_SESSION = array();

    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/* ------------------------------------------------------------------ */
/* CSRF                                                                */
/* ------------------------------------------------------------------ */

function csrf_token()
{
    start_secure_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field()
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/** Stop the request when the CSRF token of a POST form is missing or wrong. */
function verify_csrf()
{
    $sent = isset($_POST['csrf_token']) && is_string($_POST['csrf_token']) ? $_POST['csrf_token'] : '';
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(400);
        exit('Invalid or expired form token. Please go back, refresh the page and try again.');
    }
}

function is_post()
{
    return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
}
