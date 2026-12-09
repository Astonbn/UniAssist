<?php
/** UniAssist UMS - change your own password (also forced at first login of the development administrator). */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\View;

$user = Auth::requireLogin(true);
$error = '';
if (is_post()) {
    verify_csrf();
    $cur = isset($_POST['current']) && is_string($_POST['current']) ? $_POST['current'] : '';
    $p1 = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $p2 = isset($_POST['password2']) && is_string($_POST['password2']) ? $_POST['password2'] : '';
    if (!Auth::verifyPassword((int) $user['id'], $cur)) {
        $error = 'Your current password is not correct.';
        Audit::log('password.change_failed', 'user', (string) $user['id']);
    } elseif (($problem = Auth::passwordProblem($p1)) !== null) {
        $error = $problem;
    } elseif (!hash_equals($p1, $p2)) {
        $error = 'The two new passwords do not match.';
    } elseif (hash_equals($cur, $p1)) {
        $error = 'Choose a password different from the current one.';
    } else {
        Auth::setPassword((int) $user['id'], $p1, false);
        Audit::log('password.changed', 'user', (string) $user['id']);
        session_regenerate_id(true);
        set_flash('success', 'Your password has been changed.');
        redirect(url('portal/index.php'));
    }
}

View::portalHeader('Change password', 'change-password.php');
?>
<form method="post" class="ums-card form-card narrow" autocomplete="off"><?= csrf_field() ?>
    <?php if ((int) $user['must_change_password'] === 1): ?><div class="ums-alert ums-alert-warning"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><div>You are using a temporary or default password. Please choose your own now.</div></div><?php endif; ?>
    <?php if ($error !== ''): ?><div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div><?= e($error) ?></div></div><?php endif; ?>
    <div class="field"><label for="current">Current password</label><input type="password" id="current" name="current" required autocomplete="current-password"></div>
    <div class="field"><label for="password">New password</label><input type="password" id="password" name="password" required autocomplete="new-password">
        <small class="help">At least <?= (int) PASSWORD_MIN_LENGTH ?> characters with an uppercase letter, a lowercase letter and a digit.</small></div>
    <div class="field"><label for="password2">Repeat the new password</label><input type="password" id="password2" name="password2" required autocomplete="new-password"></div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-key" aria-hidden="true"></i> Change password</button></div>
</form>
<?php View::portalFooter();
