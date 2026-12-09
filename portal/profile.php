<?php
/** Portal > My profile. Users may edit their own name and phone; username, e-mail and roles are changed by an administrator. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Avatar;
use UniAssist\Core\View;

$user = Auth::requireLogin();
$errors = array();
$name = $user['full_name'];
$phone = $user['phone'];
if (is_post() && post_str('do', 20) === 'photo') {
    verify_csrf();
    if (isset($_POST['remove'])) {
        Avatar::delete((int) $user['id']);
        Audit::log('profile.photo_removed', 'user', (string) $user['id']);
        set_flash('success', 'Your photo has been removed.');
    } else {
        $err = Avatar::saveUpload(isset($_FILES['photo']) ? $_FILES['photo'] : array(), (int) $user['id']);
        if ($err === null) {
            Audit::log('profile.photo_updated', 'user', (string) $user['id']);
            set_flash('success', 'Your photo has been saved.');
        } else {
            set_flash('error', $err);
        }
    }
    redirect(url('portal/profile.php'));
}
if (is_post()) {
    verify_csrf();
    $name = trim((string) ($_POST['full_name'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    if ($name === '' || mb_strlen($name) > 150) {
        $errors['full_name'] = 'Enter your full name (up to 150 characters).';
    }
    if (mb_strlen($phone) > 40 || !preg_match('/^[0-9+()\s-]*$/', $phone)) {
        $errors['phone'] = 'Enter a valid phone number.';
    }
    if (!$errors) {
        db()->prepare('UPDATE users SET full_name = ?, phone = ? WHERE id = ?')->execute(array($name, $phone, (int) $user['id']));
        Audit::log('profile.updated', 'user', (string) $user['id']);
        set_flash('success', 'Your profile has been updated.');
        redirect(url('portal/profile.php'));
    }
}
$roles = db()->prepare('SELECT r.role_name FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.sort_order');
$roles->execute(array((int) $user['id']));
View::portalHeader('My profile', 'portal/profile.php');
?>
<form method="post" class="ums-card form-card" novalidate><?= csrf_field() ?>
    <div class="form-grid">
        <div class="field"><label>Username</label><input type="text" value="<?= e($user['username']) ?>" disabled></div>
        <div class="field"><label>E-mail</label><input type="text" value="<?= e($user['email']) ?>" disabled></div>
        <div class="field<?= isset($errors['full_name']) ? ' has-error' : '' ?>"><label for="full_name">Full name</label><input type="text" id="full_name" name="full_name" value="<?= e($name) ?>" maxlength="150" required>
            <?php if (isset($errors['full_name'])): ?><small class="error-text" role="alert"><?= e($errors['full_name']) ?></small><?php endif; ?></div>
        <div class="field<?= isset($errors['phone']) ? ' has-error' : '' ?>"><label for="phone">Phone</label><input type="text" id="phone" name="phone" value="<?= e($phone) ?>" maxlength="40">
            <?php if (isset($errors['phone'])): ?><small class="error-text" role="alert"><?= e($errors['phone']) ?></small><?php endif; ?></div>
        <div class="field wide"><label>Roles</label><div class="chips"><?php foreach ($roles->fetchAll(PDO::FETCH_COLUMN) as $rn): ?><span class="badge badge-info"><?= e($rn) ?></span><?php endforeach; ?></div>
            <small class="help">To change your e-mail address or username, contact the system administrator.</small></div>
    </div>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save</button>
        <a class="btn btn-light" href="<?= e(url('change-password.php')) ?>"><i class="fa-solid fa-key" aria-hidden="true"></i> Change password</a></div>
</form>
<form method="post" enctype="multipart/form-data" class="ums-card form-card"><?= csrf_field() ?><input type="hidden" name="do" value="photo">
    <h3>Profile photo (optional)</h3>
    <div class="photo-row"><?= Avatar::badge((int) $user['id'], $user['full_name']) ?>
        <div class="field"><label for="photo">JPG or PNG, up to 2 MB</label><input type="file" id="photo" name="photo" accept="image/jpeg,image/png"></div></div>
    <div class="form-actions"><button class="btn btn-primary" type="submit">Upload photo</button><?php if (Avatar::exists((int) $user['id'])): ?><button class="btn btn-light" type="submit" name="remove" value="1">Remove photo</button><?php endif; ?></div>
</form>
<?php View::portalFooter();
