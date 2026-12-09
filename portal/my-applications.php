<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('applications.apply');
$pdo = db();
$applicant = Admissions::ensureApplicant((int) $user['id']);
$intakes = Admissions::openIntakes();
$intakeOpts = array();
foreach ($intakes as $i) {
    $intakeOpts[$i['id']] = $i['name'] . ' (closes ' . Ui::date($i['closes_on']) . ')';
}
$progs = $pdo->query("SELECT p.id, p.name, p.study_modes FROM programmes p JOIN departments d ON d.id = p.department_id JOIN faculties f ON f.id = d.faculty_id WHERE p.is_active = 1 AND d.is_active = 1 AND f.is_active = 1 ORDER BY p.name")->fetchAll();
$progOpts = array();
foreach ($progs as $p) { $progOpts[$p['id']] = $p['name']; }

if (is_post()) {
    verify_csrf();
    list($ok, $msg, $id) = Admissions::start((int) $applicant['id'], post_int('intake_id'), post_int('programme_id'), post_str('study_mode', 20));
    set_flash($ok ? 'success' : 'error', $msg);
    redirect(url($ok ? 'portal/application.php?id=' . $id : 'portal/my-applications.php'));
}

$st = $pdo->prepare('SELECT a.id, a.application_no, a.status, a.submitted_at, a.created_at, p.name AS programme_name, i.name AS intake_name FROM applications a JOIN programmes p ON p.id = a.programme_id JOIN intakes i ON i.id = a.intake_id WHERE a.applicant_id = ? ORDER BY a.id DESC');
$st->execute(array((int) $applicant['id']));
$apps = $st->fetchAll();

View::portalHeader('My applications', 'portal/my-applications.php');
echo '<div class="ums-card table-card">';
if (!$apps) {
    echo '<div class="empty"><i class="fa-regular fa-file-lines" aria-hidden="true"></i><h2>You have not started an application</h2><p>Use the form below to start one.</p></div>';
} else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Application</th><th>Programme</th><th>Intake</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($apps as $a) {
        echo '<tr><td data-label="Application"><strong>' . e($a['application_no']) . '</strong></td><td data-label="Programme">' . e($a['programme_name']) . '</td><td data-label="Intake">' . e($a['intake_name']) . '</td><td data-label="Status">' . Admissions::badge($a['status']) . '</td>'
            . '<td class="actions-col"><a class="btn btn-light btn-sm" href="' . e(url('portal/application.php?id=' . (int) $a['id'])) . '">Open</a></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';

echo '<section class="ums-card form-card"><h3>Start a new application</h3>';
if (!$intakes) {
    echo '<p class="muted">No admission intake is open right now. Please check back later or see the <a href="' . e(url('admissions.php')) . '">admissions page</a>.</p>';
} else {
    echo '<form method="post" novalidate>' . csrf_field() . '<div class="form-grid">';
    Ui::select('intake_id', 'Intake', $intakeOpts, '', array('required' => true, 'blank' => '- choose -'));
    Ui::select('programme_id', 'Programme', $progOpts, '', array('required' => true, 'blank' => '- choose -'));
    Ui::select('study_mode', 'Study mode', Admissions::MODES, 'full_time', array('required' => true, 'help' => 'Not every programme is offered in every mode.'));
    echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-plus" aria-hidden="true"></i> Start application</button></div></form>';
}
echo '</section>';
View::portalFooter();
