<?php
/** Public: check the status of an application with the application number and the e-mail address used. */
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Ui;

send_security_headers();
start_secure_session();
$no = '';
$email = '';
$result = null;
$error = '';
if (is_post()) {
    verify_csrf();
    $no = strtoupper(post_str('application_no', 20));
    $email = mb_strtolower(post_str('email', 150));
    $recent = db()->prepare("SELECT COUNT(*) FROM audit_logs WHERE action = 'application.track_failed' AND ip_address = ? AND created_at > (NOW() - INTERVAL 15 MINUTE)");
    $recent->execute(array(client_ip()));
    if ((int) $recent->fetchColumn() >= 10) {
        $error = 'Too many attempts. Please wait a few minutes and try again.';
    } else {
        $st = db()->prepare('SELECT a.application_no, a.status, a.submitted_at, a.decided_at, a.decision_note, p.name AS programme_name, i.name AS intake_name
            FROM applications a JOIN applicants ap ON ap.id = a.applicant_id JOIN users u ON u.id = ap.user_id JOIN programmes p ON p.id = a.programme_id JOIN intakes i ON i.id = a.intake_id
            WHERE a.application_no = ? AND u.email = ?');
        $st->execute(array($no, $email));
        $result = $st->fetch();
        if (!$result) {
            $error = 'No application matches that number and e-mail address.';
            \UniAssist\Core\Audit::log('application.track_failed', 'application', '', '', null);
        }
    }
}
View::publicHeader('Track your application', 'admissions.php');
?>
<section class="page-hero"><?= View::heroPhoto('admissions') ?><div class="wrap"><h1>Track your application</h1><p class="lead">Enter your application number and the e-mail address you applied with.</p></div></section>
<section class="wrap section narrow-text">
<?php if ($error !== '') { echo Ui::alert('error', e($error)); } ?>
<form method="post" class="ums-card form-card narrow" novalidate><?= csrf_field() ?>
    <?php Ui::input('application_no', 'Application number', $no, 'text', array('required' => true, 'max' => 20, 'help' => 'For example APP26-123456')); Ui::input('email', 'E-mail address', $email, 'email', array('required' => true, 'max' => 150)); ?>
    <div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Check status</button></div>
</form>
<?php if ($result): ?>
<div class="ums-card form-card narrow"><h2><?= e($result['application_no']) ?> <?= Admissions::badge($result['status']) ?></h2>
    <p><strong><?= e($result['programme_name']) ?></strong><br><span class="muted"><?= e($result['intake_name']) ?></span></p>
    <p class="muted">Submitted: <?= e(Ui::datetime($result['submitted_at'])) ?><?= $result['decided_at'] ? ' &middot; Decision: ' . e(Ui::datetime($result['decided_at'])) : '' ?></p>
    <?php if (in_array($result['status'], array('info_requested', 'rejected'), true) && $result['decision_note'] !== ''): ?><p><strong>Message from admissions:</strong> <?= e($result['decision_note']) ?></p><?php endif; ?>
    <p><a class="btn btn-light" href="<?= e(url('login.php')) ?>">Log in to update your application</a></p></div>
<?php endif; ?>
</section>
<?php View::publicFooter();
