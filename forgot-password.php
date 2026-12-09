<?php
/** UniAssist UMS - request a password reset link. */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Mailer;
use UniAssist\Core\View;

send_security_headers();
start_secure_session();

$done = false;
$devLink = '';
$notConfigured = false;
if (is_post()) {
    verify_csrf();
    $identifier = isset($_POST['identifier']) && is_string($_POST['identifier']) ? trim($_POST['identifier']) : '';
    if ($identifier !== '' && mb_strlen($identifier) <= 150) {
        try {
            $token = Auth::createResetToken($identifier);
            if ($token !== null) {
                $link = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . url('reset-password.php?token=' . $token);
                if (Mailer::isConfigured()) {
                    $st = db()->prepare('SELECT email FROM users WHERE username = ? OR email = ? LIMIT 1');
                    $st->execute(array(mb_strtolower($identifier), mb_strtolower($identifier)));
                    Mailer::send((string) $st->fetchColumn(), 'Reset your ' . setting('institution_name', 'Mukani University') . ' password',
                        "Use this link within " . RESET_TOKEN_MINUTES . " minutes to choose a new password:\n\n" . $link . "\n\nIf you did not ask for this, ignore this message.");
                } elseif (APP_ENV === 'development') {
                    $devLink = $link;   // development only: e-mail is not configured, so the link is shown on screen
                }
            }
        } catch (Exception $ex) {
            error_log('UniAssist reset error: ' . $ex->getMessage());
        }
    }
    $notConfigured = !Mailer::isConfigured() && APP_ENV !== 'development';
    $done = true;
}

View::authHeader('Reset your password');
if ($done && $notConfigured): ?>
    <div class="ums-alert ums-alert-warning" role="alert"><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i><div>Password reset by e-mail is not set up on this system yet. Please contact the system administrator, who can give you a temporary password.</div></div>
<?php elseif ($done): ?>
    <div class="ums-alert ums-alert-info" role="status"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><div>If an active account matches what you entered, a reset link has been prepared.<?= $devLink === '' ? ' Check your e-mail.' : '' ?></div></div>
    <?php if ($devLink !== ''): ?>
    <div class="ums-alert ums-alert-warning"><i class="fa-solid fa-code" aria-hidden="true"></i><div><strong>Development mode:</strong> e-mail is not configured, so the link is shown here instead of being sent.<br><a href="<?= e($devLink) ?>">Choose a new password</a></div></div>
    <?php endif; ?>
<?php else: ?>
    <p class="muted">Enter your username or e-mail. We will prepare a one-time link that is valid for <?= (int) RESET_TOKEN_MINUTES ?> minutes.</p>
    <form method="post" class="auth-form"><?= csrf_field() ?>
        <div class="field"><label for="identifier">Username or e-mail</label><input type="text" id="identifier" name="identifier" maxlength="150" required autofocus></div>
        <button class="btn btn-primary btn-block" type="submit">Continue</button>
    </form>
<?php endif; ?>
<p class="auth-links"><a href="<?= e(url('login.php')) ?>">Back to log in</a></p>
<?php View::authFooter(); ?>
