<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

send_security_headers();
header('Cache-Control: no-store');
start_secure_session();

if (admin_is_logged_in()) {
    redirect('dashboard.php');
}

$error = '';
$username = '';

if (is_post()) {
    verify_csrf();

    $username = post_str('username', 50);
    $password = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';

    $lockUntil = (int) ($_SESSION['lock_until'] ?? 0);

    if ($lockUntil > time()) {
        $error = 'Too many failed attempts. Please wait a few minutes and try again.';
    } elseif ($username === '' || $password === '' || strlen($password) > 200) {
        $error = 'Please enter your username and password.';
    } else {
        try {
            $stmt = db()->prepare('SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1');
            $stmt->execute(array($username));
            $user = $stmt->fetch();

            // Always run password_verify (against a dummy hash if the user is unknown) to keep timing similar.
            $dummy = '$2y$10$sSfzoikrCsF2bP1vjc.p1.4x39rWgpDJcuDTBB4XDcXGzYInt5JJy';
            $hash = $user ? $user['password_hash'] : $dummy;
            $valid = password_verify($password, $hash) && $user;

            if ($valid) {
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    $upd = db()->prepare('UPDATE admin_users SET password_hash = ? WHERE id = ?');
                    $upd->execute(array(password_hash($password, PASSWORD_DEFAULT), $user['id']));
                }
                $upd = db()->prepare('UPDATE admin_users SET last_login = CURRENT_TIMESTAMP WHERE id = ?');
                $upd->execute(array($user['id']));

                admin_login_session($user);
                redirect('dashboard.php');
            }

            $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
            if ($_SESSION['login_attempts'] >= ADMIN_MAX_ATTEMPTS) {
                $_SESSION['lock_until'] = time() + ADMIN_LOCK_SECONDS;
                $_SESSION['login_attempts'] = 0;
            }
            usleep(400000);
            $error = 'Invalid username or password.';
        } catch (Exception $ex) {
            error_log('UniAssist login error: ' . $ex->getMessage());
            $error = 'The database is not reachable. Check config/database.php and that MySQL is running.';
        }
    }
}

$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Admin Login | <?= e(inst_name()) ?></title>
    <link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="login-body">
<main class="login-card">
    <div class="login-logo"><i class="fa-solid fa-graduation-cap"></i></div>
    <h1><?= e(inst_name()) ?> Admin</h1>
    <p class="muted">Sign in to manage chatbot content.</p>

    <?php if ($flash): ?>
        <div class="flash flash-<?= e($flash['type']) ?>"><span><?= e($flash['message']) ?></span></div>
    <?php endif; ?>
    <?php if ($error !== ''): ?>
        <div class="flash flash-error" role="alert"><span><?= e($error) ?></span></div>
    <?php endif; ?>

    <form method="post" action="login.php" autocomplete="off">
        <?= csrf_field() ?>
        <label for="username">Username</label>
        <input type="text" id="username" name="username" value="<?= e($username) ?>" maxlength="50" required autofocus>

        <label for="password">Password</label>
        <input type="password" id="password" name="password" maxlength="200" required>

        <button type="submit" class="btn btn-primary btn-block"><i class="fa-solid fa-right-to-bracket"></i> Log in</button>
    </form>
    <p class="login-foot"><a href="../index.php"><i class="fa-solid fa-arrow-left"></i> Back to chatbot</a></p>
</main>
</body>
</html>
