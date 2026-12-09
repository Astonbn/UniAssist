<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();
if (empty($_SESSION['admin_id'])) {   // signed in with a UMS account: it has its own password page
    redirect('../change-password.php');
}

$errors = array();

if (is_post()) {
    verify_csrf();

    $current = isset($_POST['current_password']) && is_string($_POST['current_password']) ? $_POST['current_password'] : '';
    $new = isset($_POST['new_password']) && is_string($_POST['new_password']) ? $_POST['new_password'] : '';
    $confirm = isset($_POST['confirm_password']) && is_string($_POST['confirm_password']) ? $_POST['confirm_password'] : '';

    if (strlen($new) < 10) {
        $errors[] = 'The new password must be at least 10 characters long.';
    }
    if (strlen($new) > 200) {
        $errors[] = 'The new password is too long.';
    }
    if ($new !== $confirm) {
        $errors[] = 'The new password and its confirmation do not match.';
    }
    if ($new !== '' && $new === $current) {
        $errors[] = 'The new password must be different from the current one.';
    }

    if (empty($errors)) {
        try {
            $pdo = db();
            $stmt = $pdo->prepare('SELECT password_hash FROM admin_users WHERE id = ?');
            $stmt->execute(array((int) $_SESSION['admin_id']));
            $row = $stmt->fetch();

            if (!$row || !password_verify($current, $row['password_hash'])) {
                $errors[] = 'The current password is incorrect.';
            } else {
                $stmt = $pdo->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?');
                $stmt->execute(array(password_hash($new, PASSWORD_DEFAULT), (int) $_SESSION['admin_id']));
                session_regenerate_id(true);
                set_flash('success', 'Password changed successfully.');
                redirect('password.php');
            }
        } catch (PDOException $ex) {
            error_log('UniAssist password error: ' . $ex->getMessage());
            $errors[] = 'Database error. The password was not changed.';
        }
    }
}

$pageTitle = 'Change Password';
$activePage = 'password';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="flash flash-error" role="alert"><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<div class="card narrow">
    <h2>Change your admin password</h2>
    <form method="post" action="password.php" autocomplete="off">
        <?= csrf_field() ?>
        <label for="current_password">Current password</label>
        <input type="password" id="current_password" name="current_password" required maxlength="200">

        <label for="new_password">New password (at least 10 characters)</label>
        <input type="password" id="new_password" name="new_password" required minlength="10" maxlength="200">

        <label for="confirm_password">Confirm new password</label>
        <input type="password" id="confirm_password" name="confirm_password" required minlength="10" maxlength="200">

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-key"></i> Update password</button>
        </div>
    </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
