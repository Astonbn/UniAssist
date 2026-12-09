<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('applications.view');
$canReview = Permission::can('applications.review', (int) $user['id']);
$pdo = db();
$id = get_int('id');
$load = function () use ($pdo, $id) {
    $st = $pdo->prepare('SELECT a.*, ap.date_of_birth, ap.gender, ap.nationality, ap.national_id, ap.address, ap.next_of_kin_name, ap.next_of_kin_phone, u.full_name, u.email, u.phone,
        p.name AS programme_name, i.name AS intake_name, s.student_number FROM applications a JOIN applicants ap ON ap.id = a.applicant_id JOIN users u ON u.id = ap.user_id
        JOIN programmes p ON p.id = a.programme_id JOIN intakes i ON i.id = a.intake_id LEFT JOIN students s ON s.id = a.student_id WHERE a.id = ?');
    $st->execute(array($id));
    return $st->fetch();
};
$app = $load();
if (!$app) {
    View::error(404, 'That application was not found.');
}
$self = 'portal/application-review.php?id=' . $id;

if (is_post()) {
    verify_csrf();
    if (!$canReview) {
        Audit::log('access.denied', 'application', (string) $id, 'review attempt without permission');
        View::error(403, 'You do not have permission to review applications.');
    }
    $action = post_str('action', 20);
    $note = post_str('note', 500);
    if ($action === 'enrol') {
        list($ok, $msg) = Admissions::enrol($id, (int) $user['id']);
        set_flash($ok ? 'success' : 'error', $msg);
    } elseif (isset(Admissions::STATUSES[$action]) && isset(Admissions::STAFF_MOVES[$app['status']]) && in_array($action, Admissions::STAFF_MOVES[$app['status']], true)) {
        if (in_array($action, array('info_requested', 'rejected'), true) && $note === '') {
            set_flash('error', 'Please write a short message for the applicant.');
        } elseif ($action === 'accepted' && Admissions::problems($app, $app)) {
            set_flash('error', 'This application is incomplete and cannot be accepted: ' . implode(', ', Admissions::problems($app, $app)) . '.');
        } elseif (Admissions::move($id, $app['status'], $action, $note, (int) $user['id'], in_array($action, array('accepted', 'rejected', 'info_requested'), true))) {
            set_flash('success', 'Status changed to "' . Admissions::STATUSES[$action] . '".');
        } else {
            set_flash('error', 'The application changed in the meantime. Please review it again.');
        }
    } else {
        set_flash('error', 'That change is not allowed for the current status.');
    }
    redirect(url($self));
}

$docs = Admissions::documents($id);
$hist = $pdo->prepare('SELECT h.*, u.full_name FROM application_status_history h LEFT JOIN users u ON u.id = h.changed_by WHERE h.application_id = ? ORDER BY h.id DESC');
$hist->execute(array($id));
Audit::log('application.viewed', 'application', (string) $id, '', (int) $user['id']);

View::portalHeader('Application ' . $app['application_no'], 'portal/applications.php');
echo '<div class="ums-card"><div class="row-between"><div><h2>' . e($app['full_name']) . '</h2><p class="muted">' . e($app['programme_name']) . ' &middot; ' . e($app['intake_name']) . ' &middot; ' . e(Admissions::MODES[$app['study_mode']]) . '</p></div><div>' . Admissions::badge($app['status']) . '</div></div>';
if ($app['student_number']) { echo '<p>Student number: <strong>' . e($app['student_number']) . '</strong> <a class="btn btn-light btn-sm" href="' . e(url('portal/student.php?id=' . (int) $app['student_id'])) . '">Open student record</a></p>'; }
echo '</div>';

echo '<div class="two-col"><section class="ums-card"><h3>Applicant</h3><dl class="kv">';
$kv = array('E-mail' => $app['email'], 'Phone' => $app['phone'], 'Date of birth' => Ui::date($app['date_of_birth']), 'Gender' => Admissions::GENDERS[$app['gender']], 'Nationality' => $app['nationality'],
    'ID / passport' => $app['national_id'], 'Address' => $app['address'], 'Next of kin' => trim($app['next_of_kin_name'] . ' ' . $app['next_of_kin_phone']), 'Submitted' => Ui::datetime($app['submitted_at']));
foreach ($kv as $k => $v) { echo '<dt>' . e($k) . '</dt><dd>' . e($v === '' ? '-' : $v) . '</dd>'; }
echo '</dl></section><section class="ums-card"><h3>Education</h3><dl class="kv"><dt>School</dt><dd>' . e($app['previous_school'] ?: '-') . '</dd><dt>Qualification</dt><dd>' . e($app['qualification'] ?: '-') . '</dd>'
    . '<dt>Results</dt><dd>' . nl2br(e((string) $app['results_summary'] ?: '-')) . '</dd><dt>Statement</dt><dd>' . nl2br(e((string) $app['personal_statement'] ?: '-')) . '</dd></dl></section></div>';

echo '<section class="ums-card"><h3>Documents</h3>';
if (!$docs) { echo '<p class="muted">No documents.</p>'; }
else { echo '<ul class="doc-list">'; foreach ($docs as $d) { echo '<li><i class="fa-regular fa-file" aria-hidden="true"></i> <a href="' . e(url('portal/document.php?id=' . (int) $d['id'])) . '" target="_blank" rel="noopener">' . e($d['original_name']) . '</a> <span class="muted">' . e(Admissions::DOC_TYPES[$d['doc_type']]) . '</span></li>'; } echo '</ul>'; }
echo '</section>';

if ($canReview) {
    $moves = isset(Admissions::STAFF_MOVES[$app['status']]) ? Admissions::STAFF_MOVES[$app['status']] : array();
    if ($moves) {
        $labels = array('under_review' => 'Start review', 'info_requested' => 'Request more information', 'accepted' => 'Accept', 'rejected' => 'Reject');
        $cls = array('under_review' => 'btn-light', 'info_requested' => 'btn-light', 'accepted' => 'btn-primary', 'rejected' => 'btn-danger-soft');
        echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h3>Decision</h3>';
        Ui::textarea('note', 'Message to the applicant (required to request information or reject)', '', array('rows' => 3, 'max' => 500));
        echo '<div class="form-actions">';
        foreach ($moves as $m) { echo '<button class="btn ' . $cls[$m] . '" type="submit" name="action" value="' . e($m) . '">' . e($labels[$m]) . '</button>'; }
        echo '</div></form>';
    }
    if ($app['status'] === 'accepted') {
        echo '<form method="post" class="ums-card form-card" data-confirm="Enrol this applicant and create the student record?">' . csrf_field() . '<h3>Enrolment</h3><p class="muted">Creates the student record and student number, and gives the applicant the Student role.</p><input type="hidden" name="action" value="enrol"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i> Enrol student</button></form>';
    }
}
echo '<section class="ums-card"><h3>History</h3><ul class="activity">';
foreach ($hist as $h) { echo '<li><span>' . Admissions::badge($h['to_status']) . ' ' . e($h['note']) . ' <small class="muted">' . e($h['full_name'] ?: 'applicant/system') . '</small></span><span class="muted">' . e(Ui::datetime($h['created_at'])) . '</span></li>'; }
echo '</ul></section>';
View::portalFooter();
