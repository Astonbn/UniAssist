<?php
/** UniAssist UMS - secure logout (POST with CSRF token; destroys the session and cookie). */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Auth;

send_security_headers();
if (is_post()) {
    verify_csrf();
    Auth::logout();
    start_secure_session();
    set_flash('success', 'You have been logged out.');
}
redirect(url('login.php'));
