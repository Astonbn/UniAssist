<?php
/** Public: create an applicant account, then apply online. */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Ui;

if (Auth::check()) {
    redirect(url('portal/my-applications.php'));
}
send_security_headers();
start_secure_session();
$v = array('full_name' => '', 'email' => '', 'phone' => '');
$err = array();
if (is_post()) {
    verify_csrf();
    foreach ($v as $k => $_) {
        $v[$k] = post_str($k, $k === 'email' ? 150 : 150);
    }
    $pw = isset($_POST['password']) && is_string($_POST['password']) ? $_POST['password'] : '';
    $pw2 = isset($_POST['password2']) && is_string($_POST['password2']) ? $_POST['password2'] : '';
    $v['email'] = mb_strtolower($v['email']);
    if (mb_strlen($v['full_name']) < 3) { $err['full_name'] = 'Enter your full name.'; }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL)) { $err['email'] = 'Enter a valid e-mail address.'; }
    if ($v['phone'] !== '' && !preg_match('/^[0-9+() \-]{6,40}$/', $v['phone'])) { $err['phone'] = 'Enter a valid phone number.'; }
    if (($p = Auth::passwordProblem($pw)) !== null) { $err['password'] = $p; }
    elseif (!hash_equals($pw, $pw2)) { $err['password2'] = 'The two passwords do not match.'; }
    if (!$err) {
        $recent = db()->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'applicant.register' AND ip_address = ? AND created_at > (NOW() - INTERVAL 1 HOUR)");
        $recent->execute(array(client_ip()));
        if ((int) $recent->fetchColumn() >= 10) {
            $err['_form'] = 'Too many accounts were created from this connection. Please try again later.';
        }
    }
    if (!$err) {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $username = 'a' . bin2hex(random_bytes(7));
            $pdo->prepare("INSERT INTO users (username, email, password_hash, full_name, phone, status, must_change_password) VALUES (?,?,?,?,?, 'active', 0)")
                ->execute(array($username, $v['email'], password_hash($pw, PASSWORD_DEFAULT), $v['full_name'], $v['phone']));
            $uid = (int) $pdo->lastInsertId();
            $pdo->prepare("INSERT INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE role_key = 'applicant'")->execute(array($uid));
            $pdo->prepare('INSERT INTO applicants (user_id) VALUES (?)')->execute(array($uid));
            $pdo->commit();
            Audit::log('applicant.register', 'user', (string) $uid, '', $uid);
            $r = Auth::attempt($v['email'], $pw);
            if ($r['ok']) {
                set_flash('success', 'Your account is ready. Choose a programme to start your application.');
                redirect(url('portal/my-applications.php'));
            }
            redirect(url('login.php'));
        } catch (\PDOException $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            if ($ex->getCode() === '23000') {
                $err['email'] = 'That e-mail address already has an account. Please log in (or reset your password).';
            } else {
                error_log('UniAssist apply error: ' . $ex->getMessage());
                $err['_form'] = 'The system is temporarily unavailable. Please try again shortly.';
            }
        }
    }
}

$open = Admissions::openIntakes();
View::authHeader('Apply online');
if (!empty($err['_form'])) { echo Ui::alert('error', e($err['_form'])); }
if (!$open) { echo Ui::alert('info', 'No admission intake is open right now. You can still create your account, and apply as soon as an intake opens.'); }
?>
<p class="muted">Create your applicant account. You will then choose a programme, fill in your details, upload your documents and submit. Already have an account? <a href="<?= e(url('login.php')) ?>">Log in</a>.</p>
<form method="post" class="auth-form" novalidate><?= csrf_field() ?>
<?php
Ui::input('full_name', 'Full name', $v['full_name'], 'text', array('required' => true, 'max' => 150, 'autocomplete' => 'name', 'error' => isset($err['full_name']) ? $err['full_name'] : ''));
Ui::input('email', 'E-mail address', $v['email'], 'email', array('required' => true, 'max' => 150, 'autocomplete' => 'email', 'error' => isset($err['email']) ? $err['email'] : ''));
Ui::input('phone', 'Phone (optional)', $v['phone'], 'tel', array('max' => 40, 'autocomplete' => 'tel', 'error' => isset($err['phone']) ? $err['phone'] : ''));
Ui::input('password', 'Password', '', 'password', array('required' => true, 'autocomplete' => 'new-password', 'help' => 'At least ' . (int) PASSWORD_MIN_LENGTH . ' characters with an uppercase letter, a lowercase letter and a digit.', 'error' => isset($err['password']) ? $err['password'] : ''));
Ui::input('password2', 'Repeat the password', '', 'password', array('required' => true, 'autocomplete' => 'new-password', 'error' => isset($err['password2']) ? $err['password2'] : ''));
?>
    <button class="btn btn-primary btn-block" type="submit"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Create account and continue</button>
</form>
<p class="auth-links"><a href="<?= e(url('track.php')) ?>">Track an existing application</a></p>
<?php View::authFooter();
