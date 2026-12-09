<?php
/** UniAssist UMS - choose a new password with a one-time reset token. */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;

send_security_headers();
start_secure_session();

$token = '';
if (isset($_REQUEST['token']) && is_string($_REQUEST['token'])) {
    $token = $_REQUEST['token'];
}
$valid = Auth::resetTokenUser($token) !== null;
$error = '';
$success = false;

if ($valid && is_post()) {
    verify_csrf();
    $p1 = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $p2 = isset($_POST['password2']) && is_string($_POST['password2']) ? $_POST['password2'] : '';
    $problem = Auth::passwordProblem($p1);
    if ($problem !== null) {
        $error = $problem;
    } elseif (!hash_equals($p1, $p2)) {
        $error = 'The two passwords do not match.';
    } elseif (Auth::consumeResetToken($token, $p1)) {
        set_flash('success', 'Your password has been changed. You can now log in.');
        redirect(url('login.php'));
    } else {
        $error = 'This reset link is no longer valid.';
        $valid = false;
    }
}

View::authHeader('Choose a new password');
if (!$valid): ?>
    <div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div>This reset link is invalid, has expired, or has already been used.</div></div>
    <p class="auth-links"><a href="<?= e(url('forgot-password.php')) ?>">Request a new link</a></p>
<?php else: ?>
    <?php if ($error !== ''): ?><div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div><?= e($error) ?></div></div><?php endif; ?>
    <form method="post" class="auth-form" autocomplete="off"><?= csrf_field() ?>
        <input type="hidden" name="token" value="<?= e($token) ?>">
        <div class="field"><label for="password">New password</label><input type="password" id="password" name="password" required autocomplete="new-password">
            <small class="help">At least <?= (int) PASSWORD_MIN_LENGTH ?> characters with an uppercase letter, a lowercase letter and a digit.</small></div>
        <div class="field"><label for="password2">Repeat the new password</label><input type="password" id="password2" name="password2" required autocomplete="new-password"></div>
        <button class="btn btn-primary btn-block" type="submit">Change password</button>
    </form>
<?php endif;
View::authFooter();
