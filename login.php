<?php
/** UniAssist UMS - sign in (staff, students and applicants). */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;

if (Auth::check()) {
    redirect(url('portal/index.php'));
}
send_security_headers();
start_secure_session();

$error = '';
$identifier = '';
if (is_post()) {
    verify_csrf();
    $identifier = isset($_POST['identifier']) && is_string($_POST['identifier']) ? trim($_POST['identifier']) : '';
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    try {
        $r = Auth::attempt($identifier, $password);
        if ($r['ok']) {
            redirect(url('portal/index.php'));
        }
        $error = $r['error'];
    } catch (Exception $ex) {
        error_log('UniAssist login error: ' . $ex->getMessage());
        $error = 'The system is temporarily unavailable. Please try again shortly.';
    }
}

View::authHeader('Log in');
?>
<?php if ($error !== ''): ?>
<div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div><?= e($error) ?></div></div>
<?php endif; ?>
<form method="post" class="auth-form" autocomplete="on">
    <?= csrf_field() ?>
    <div class="field"><label for="identifier">Username or e-mail</label>
        <input type="text" id="identifier" name="identifier" value="<?= e($identifier) ?>" maxlength="150" required autofocus autocomplete="username"></div>
    <div class="field"><label for="password">Password</label>
        <input type="password" id="password" name="password" maxlength="200" required autocomplete="current-password"></div>
    <button class="btn btn-primary btn-block" type="submit"><i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i> Log in</button>
</form>
<p class="auth-links"><a href="<?= e(url('forgot-password.php')) ?>">Forgot your password?</a></p>
<?php View::authFooter(); ?>
