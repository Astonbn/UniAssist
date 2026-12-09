<?php
namespace UniAssist\Core;

/** Authentication: login with lockout, session, logout, password change and reset. Shares the hardened session of the chatbot admin. */
class Auth
{
    private static $user = false;   // false = not loaded yet, null = nobody

    /** Currently logged in user row (active accounts only), or null. */
    public static function user()
    {
        if (self::$user !== false) {
            return self::$user;
        }
        self::$user = null;
        start_secure_session();
        if (empty($_SESSION['ums_user_id'])) {
            return null;
        }
        if (time() - (int) ($_SESSION['last_activity'] ?? 0) > SESSION_IDLE_SECONDS) {
            return null;
        }
        $agent = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!isset($_SESSION['agent']) || !hash_equals($_SESSION['agent'], $agent)) {
            return null;
        }
        $stmt = db()->prepare("SELECT id, username, email, full_name, phone, status, must_change_password, last_login FROM users WHERE id = ? AND status = 'active'");
        $stmt->execute(array((int) $_SESSION['ums_user_id']));
        $row = $stmt->fetch();
        self::$user = $row ? $row : null;
        return self::$user;
    }

    public static function check()
    {
        return self::user() !== null;
    }

    public static function id()
    {
        $u = self::user();
        return $u ? (int) $u['id'] : 0;
    }

    /** Redirect to the login page unless logged in. Also enforces the "change your password" rule. */
    public static function requireLogin($allowPasswordChange = false)
    {
        send_security_headers();
        header('Cache-Control: no-store, no-cache, must-revalidate');
        $u = self::user();
        if ($u === null) {
            start_secure_session();
            if (!empty($_SESSION['ums_user_id'])) {          // expired or hijacked session
                self::destroy();
                start_secure_session();
            }
            set_flash('warning', 'Please log in to continue.');
            redirect(url('login.php'));
        }
        $_SESSION['last_activity'] = time();
        if (!$allowPasswordChange && (int) $u['must_change_password'] === 1) {
            set_flash('warning', 'For your security, please set a new password before continuing.');
            redirect(url('change-password.php'));
        }
        return $u;
    }

    /** Stop with HTTP 403 unless the logged-in user has the permission. */
    public static function requirePermission($permKey)
    {
        $u = self::requireLogin();
        if (!Permission::can($permKey, (int) $u['id'])) {
            Audit::log('access.denied', 'permission', $permKey, ($_SERVER['REQUEST_URI'] ?? ''));
            http_response_code(403);
            View::error(403, 'You do not have permission to open this page.');
        }
        return $u;
    }

    /* ------------------------------------------------------------ login */

    /** Failed attempts for an identifier / IP inside the lock window. */
    private static function failures($column, $value)
    {
        $stmt = db()->prepare('SELECT COUNT(*) FROM login_attempts WHERE ' . $column . ' = ? AND success = 0 AND created_at > (NOW() - INTERVAL ' . (int) LOGIN_LOCK_MINUTES . ' MINUTE)');
        $stmt->execute(array($value));
        return (int) $stmt->fetchColumn();
    }

    /** @return array ok(bool), error(string|null) */
    public static function attempt($identifier, $password)
    {
        $identifier = mb_strtolower(trim((string) $identifier), 'UTF-8');
        $ip = client_ip();
        $pdo = db();

        if ($identifier === '' || $password === '' || mb_strlen($identifier) > 150 || strlen($password) > 1000) {
            return array('ok' => false, 'error' => 'Enter your username or e-mail and your password.');
        }
        if (self::failures('identifier', $identifier) >= LOGIN_MAX_ATTEMPTS || self::failures('ip_address', $ip) >= LOGIN_IP_MAX_ATTEMPTS) {
            Audit::log('login.locked', 'user', '', 'identifier ' . mb_substr($identifier, 0, 60), null);
            return array('ok' => false, 'error' => 'Too many failed attempts. Please wait ' . (int) LOGIN_LOCK_MINUTES . ' minutes and try again.');
        }

        $stmt = $pdo->prepare('SELECT id, password_hash, status FROM users WHERE username = ? OR email = ? LIMIT 1');
        $stmt->execute(array($identifier, $identifier));
        $row = $stmt->fetch();

        // always run one password_verify (even for unknown accounts) so timing does not reveal which accounts exist
        $dummy = '$2y$10$G418BPgM/s7Ho6wblDAJxOEhqvNqCYRjLfoWU5uMNLH9oYKarEmue';
        $ok = password_verify($password, $row ? $row['password_hash'] : $dummy);

        $log = $pdo->prepare('INSERT INTO login_attempts (identifier, ip_address, success) VALUES (?,?,?)');
        if (!$row || !$ok || $row['status'] !== 'active') {
            $log->execute(array($identifier, $ip, 0));
            Audit::log('login.failed', 'user', $row ? (string) $row['id'] : '', '', $row ? (int) $row['id'] : null);
            if ($row && $ok && $row['status'] !== 'active') {
                return array('ok' => false, 'error' => 'This account is not active. Please contact the university.');
            }
            return array('ok' => false, 'error' => 'Incorrect username/e-mail or password.');
        }

        $log->execute(array($identifier, $ip, 1));
        $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ? AND success = 0')->execute(array($identifier));
        if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute(array(password_hash($password, PASSWORD_DEFAULT), (int) $row['id']));
        }
        $pdo->prepare('UPDATE users SET last_login = NOW() WHERE id = ?')->execute(array((int) $row['id']));
        self::start((int) $row['id']);
        Audit::log('login.success', 'user', (string) $row['id'], '', (int) $row['id']);
        return array('ok' => true, 'error' => null);
    }

    /** Begin an authenticated session (fresh session id, new CSRF token). */
    private static function start($userId)
    {
        start_secure_session();
        session_regenerate_id(true);
        $_SESSION = array();
        $_SESSION['ums_user_id'] = (int) $userId;
        $_SESSION['last_activity'] = time();
        $_SESSION['agent'] = hash('sha256', $_SERVER['HTTP_USER_AGENT'] ?? '');
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        self::$user = false;
        Permission::forget();
    }

    public static function destroy()
    {
        self::$user = null;
        Permission::forget();
        destroy_admin_session();
    }

    public static function logout()
    {
        $id = self::id();
        if ($id) {
            Audit::log('logout', 'user', (string) $id, '', $id);
        }
        self::destroy();
    }

    /* ------------------------------------------------------------ passwords */

    /** @return string|null error message when the password is too weak */
    public static function passwordProblem($password)
    {
        if (strlen($password) < PASSWORD_MIN_LENGTH) {
            return 'The password must be at least ' . (int) PASSWORD_MIN_LENGTH . ' characters long.';
        }
        if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/\d/', $password)) {
            return 'The password must contain an uppercase letter, a lowercase letter and a digit.';
        }
        if (strlen($password) > 200) {
            return 'The password is too long.';
        }
        return null;
    }

    public static function setPassword($userId, $password, $mustChange = false)
    {
        db()->prepare('UPDATE users SET password_hash = ?, must_change_password = ? WHERE id = ?')
            ->execute(array(password_hash($password, PASSWORD_DEFAULT), $mustChange ? 1 : 0, (int) $userId));
    }

    public static function verifyPassword($userId, $password)
    {
        $stmt = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
        $stmt->execute(array((int) $userId));
        $hash = $stmt->fetchColumn();
        return $hash !== false && password_verify($password, $hash);
    }

    /** Create a one-time reset token (only its SHA-256 hash is stored). @return string|null the token, or null for unknown/inactive accounts */
    public static function createResetToken($identifier)
    {
        $identifier = mb_strtolower(trim((string) $identifier), 'UTF-8');
        $stmt = db()->prepare("SELECT id FROM users WHERE (username = ? OR email = ?) AND status = 'active' LIMIT 1");
        $stmt->execute(array($identifier, $identifier));
        $id = $stmt->fetchColumn();
        if (!$id) {
            return null;
        }
        $token = bin2hex(random_bytes(32));
        db()->prepare('UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute(array($id));
        db()->prepare('INSERT INTO password_resets (user_id, token_hash, expires_at) VALUES (?, ?, NOW() + INTERVAL ' . (int) RESET_TOKEN_MINUTES . ' MINUTE)')
            ->execute(array($id, hash('sha256', $token)));
        Audit::log('password.reset_requested', 'user', (string) $id, '', (int) $id);
        return $token;
    }

    /** @return int|null user id for a valid, unused, unexpired token */
    public static function resetTokenUser($token)
    {
        if (!is_string($token) || !preg_match('/^[a-f0-9]{64}$/', $token)) {
            return null;
        }
        $stmt = db()->prepare('SELECT user_id FROM password_resets WHERE token_hash = ? AND used_at IS NULL AND expires_at > NOW()');
        $stmt->execute(array(hash('sha256', $token)));
        $id = $stmt->fetchColumn();
        return $id ? (int) $id : null;
    }

    public static function consumeResetToken($token, $newPassword)
    {
        $uid = self::resetTokenUser($token);
        if ($uid === null) {
            return false;
        }
        $pdo = db();
        $pdo->beginTransaction();
        $upd = $pdo->prepare('UPDATE password_resets SET used_at = NOW() WHERE token_hash = ? AND used_at IS NULL');
        $upd->execute(array(hash('sha256', $token)));
        if ($upd->rowCount() !== 1) {
            $pdo->rollBack();
            return false;
        }
        self::setPassword($uid, $newPassword, false);
        $pdo->commit();
        $pdo->prepare('DELETE FROM login_attempts WHERE identifier IN (SELECT username FROM users WHERE id = ? UNION SELECT email FROM users WHERE id = ?)')->execute(array($uid, $uid));
        Audit::log('password.reset_done', 'user', (string) $uid, '', $uid);
        return true;
    }
}
