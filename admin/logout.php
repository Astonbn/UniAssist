<?php
require_once __DIR__ . '/../includes/auth.php';

send_security_headers();
start_secure_session();

// Logout only works through a POST form with a valid CSRF token (prevents forced logout by links/images).
if (!is_post()) {
    redirect(admin_is_logged_in() ? 'dashboard.php' : 'login.php');
}

verify_csrf();
destroy_admin_session();

start_secure_session();
set_flash('success', 'You have been logged out.');
redirect('login.php');
