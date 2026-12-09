<?php
/** Applicant: fill in, upload documents, submit or withdraw ONE OWN application. Ownership is enforced in the query. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Documents;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('applications.apply');
$pdo = db();
$id = get_int('id');
$st = $pdo->prepare('SELECT a.*, p.name AS programme_name, i.name AS intake_name, ap.id AS ap_id FROM applications a JOIN applicants ap ON ap.id = a.applicant_id
    JOIN programmes p ON p.id = a.programme_id JOIN intakes i ON i.id = a.intake_id WHERE a.id = ? AND ap.user_id = ?');
$st->execute(array($id, (int) $user['id']));
$app = $st->fetch();
if (!$app) {
    View::error(404, 'That application was not found.');
}
$applicant = Admissions::applicantForUser((int) $user['id']);
$errors = array();
$self = 'portal/application.php?id=' . $id;
$editable = Admissions::isEditable($app['status']);

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);
    if (!$editable && $action !== 'withdraw') {
        set_flash('error', 'This application can no longer be changed.');
        redirect(url($self));
    }
    if ($action === 'save' || $action === 'submit') {
        $dob = post_str('date_of_birth', 10);
        if ($dob !== '' && (!is_valid_date($dob) || $dob > date('Y-m-d', strtotime('-10 years')) || $dob < '1900-01-01')) {
            $errors['date_of_birth'] = 'Enter a valid date of birth.';
        }
        $gender = post_str('gender', 12);
        if (!isset(Admissions::GENDERS[$gender])) { $gender = 'undisclosed'; }
        if (!$errors) {
            $pdo->prepare('UPDATE applicants SET date_of_birth = ?, gender = ?, nationality = ?, national_id = ?, address = ?, next_of_kin_name = ?, next_of_kin_phone = ? WHERE id = ?')
                ->execute(array($dob === '' ? null : $dob, $gender, post_str('nationality', 60), post_str('national_id', 40), post_str('address', 255), post_str('next_of_kin_name', 120), post_str('next_of_kin_phone', 40), (int) $app['ap_id']));
            $pdo->prepare('UPDATE applications SET previous_school = ?, qualification = ?, results_summary = ?, personal_statement = ? WHERE id = ? AND status IN (\'draft\',\'info_requested\')')
                ->execute(array(post_str('previous_school', 150), post_str('qualification', 150), post_str('results_summary', 2000), post_str('personal_statement', 2000), $id));
            if ($action === 'save') {
                set_flash('success', 'Saved.');
                redirect(url($self));
            }
            $st->execute(array($id, (int) $user['id']));
            $fresh = $st->fetch();
            $problems = Admissions::problems($fresh, Admissions::applicantForUser((int) $user['id']));
            $intake = $pdo->prepare('SELECT * FROM intakes WHERE id = ?');
            $intake->execute(array((int) $app['intake_id']));
            $in = $intake->fetch();
            if ($app['status'] === 'draft' && !($in && Admissions::intakeIsOpen($in))) {
                set_flash('error', 'This intake has closed, so the application can no longer be submitted.');
            } elseif ($problems) {
                set_flash('error', 'Before submitting, please complete: ' . implode(', ', $problems) . '.');
            } elseif (Admissions::move($id, $app['status'], 'submitted', $app['status'] === 'info_requested' ? 'Resubmitted with the requested information' : 'Submitted by the applicant', (int) $user['id'])) {
                set_flash('success', 'Your application has been submitted. Keep your application number: ' . $app['application_no'] . '.');
            } else {
                set_flash('error', 'The application could not be submitted. Please try again.');
            }
            redirect(url($self));
        }
    } elseif ($action === 'upload') {
        list($ok, $msg) = Documents::save($id, post_str('doc_type', 20), isset($_FILES['document']) ? $_FILES['document'] : null);
        set_flash($ok ? 'success' : 'error', $msg);
        redirect(url($self));
    } elseif ($action === 'delete_doc') {
        Documents::delete($id, post_int('doc_id'));
        set_flash('success', 'Document removed.');
        redirect(url($self));
    } elseif ($action === 'withdraw') {
        if (in_array($app['status'], array('draft', 'submitted', 'info_requested'), true) && Admissions::move($id, $app['status'], 'withdrawn', 'Withdrawn by the applicant', (int) $user['id'])) {
            set_flash('success', 'Application withdrawn.');
        } else {
            set_flash('error', 'This application cannot be withdrawn.');
        }
        redirect(url($self));
    }
    $applicant = array_merge($applicant, $_POST);
}
$st->execute(array($id, (int) $user['id']));
$app = $st->fetch();
$docs = Admissions::documents($id);
$hist = $pdo->prepare('SELECT * FROM application_status_history WHERE application_id = ? ORDER BY id DESC');
$hist->execute(array($id));
$hist = $hist->fetchAll();
$ro = $editable ? '' : ' readonly';

View::portalHeader('Application ' . $app['application_no'], 'portal/my-applications.php');
echo '<div class="ums-card"><div class="row-between"><div><h2>' . e($app['programme_name']) . '</h2><p class="muted">' . e($app['intake_name']) . ' &middot; ' . e(Admissions::MODES[$app['study_mode']]) . ' &middot; No. <strong>' . e($app['application_no']) . '</strong></p></div><div>' . Admissions::badge($app['status']) . '</div></div>';
if ($app['status'] === 'info_requested') { echo Ui::alert('warning', '<strong>The admissions office needs more information:</strong> ' . e($app['decision_note']) . '<br>Update your application and submit it again.'); }
if ($app['status'] === 'accepted') { echo Ui::alert('success', 'Congratulations, your application was accepted.' . ($app['decision_note'] !== '' ? ' ' . e($app['decision_note']) : '') . ' The registrar will complete your enrolment and you will receive a student number.'); }
if ($app['status'] === 'rejected') { echo Ui::alert('info', 'Your application was not successful.' . ($app['decision_note'] !== '' ? ' ' . e($app['decision_note']) : '')); }
if ($app['status'] === 'enrolled') { echo Ui::alert('success', 'You are enrolled. Open your portal dashboard to see your student number.'); }
echo '</div>';

echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h3>Your details</h3><div class="form-grid">';
$a = $applicant;
$o = function ($n, $extra = array()) use ($errors, $ro) { return $extra + array('error' => isset($errors[$n]) ? $errors[$n] : '', 'attrs' => trim($ro)); };
Ui::input('date_of_birth', 'Date of birth', isset($a['date_of_birth']) ? $a['date_of_birth'] : '', 'date', $o('date_of_birth', array('required' => true)));
Ui::select('gender', 'Gender', Admissions::GENDERS, isset($a['gender']) ? $a['gender'] : 'undisclosed', array('required' => true));
Ui::input('nationality', 'Nationality', isset($a['nationality']) ? $a['nationality'] : '', 'text', $o('nationality', array('required' => true, 'max' => 60)));
Ui::input('national_id', 'National ID / passport number', isset($a['national_id']) ? $a['national_id'] : '', 'text', $o('national_id', array('required' => true, 'max' => 40)));
Ui::input('address', 'Postal / residential address', isset($a['address']) ? $a['address'] : '', 'text', $o('address', array('required' => true, 'max' => 255)));
Ui::input('next_of_kin_name', 'Next of kin', isset($a['next_of_kin_name']) ? $a['next_of_kin_name'] : '', 'text', $o('next_of_kin_name', array('max' => 120)));
Ui::input('next_of_kin_phone', 'Next of kin phone', isset($a['next_of_kin_phone']) ? $a['next_of_kin_phone'] : '', 'text', $o('next_of_kin_phone', array('max' => 40)));
echo '</div><h3>Education</h3><div class="form-grid">';
Ui::input('previous_school', 'School / institution attended', $app['previous_school'], 'text', $o('previous_school', array('required' => true, 'max' => 150)));
Ui::input('qualification', 'Highest qualification', $app['qualification'], 'text', $o('qualification', array('required' => true, 'max' => 150)));
echo '</div><div class="form-grid">';
$ta = function ($n, $l, $v, $req) use ($ro) { Ui::textarea($n, $l, $v, array('required' => $req, 'rows' => 4)); };
if ($editable) {
    $ta('results_summary', 'Results summary (subjects and grades)', (string) $app['results_summary'], true);
    $ta('personal_statement', 'Personal statement (optional)', (string) $app['personal_statement'], false);
} else {
    echo '<div class="field wide"><label>Results summary</label><p>' . nl2br(e((string) $app['results_summary'])) . '</p></div>';
    if ((string) $app['personal_statement'] !== '') { echo '<div class="field wide"><label>Personal statement</label><p>' . nl2br(e((string) $app['personal_statement'])) . '</p></div>'; }
}
echo '</div>';
if ($editable) {
    echo '<div class="form-actions"><button class="btn btn-light" type="submit" name="action" value="save">Save draft</button><button class="btn btn-primary" type="submit" name="action" value="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Save and submit application</button></div>';
}
echo '</form>';

echo '<section class="ums-card form-card"><h3>Documents</h3><p class="muted">Required: ' . e(implode(' and ', array_map(function ($t) { return Admissions::DOC_TYPES[$t]; }, Admissions::REQUIRED_DOCS))) . '. PDF, JPG or PNG, up to 3 MB each.</p>';
if (!$docs) { echo '<p class="muted">No documents uploaded yet.</p>'; }
else {
    echo '<ul class="doc-list">';
    foreach ($docs as $d) {
        echo '<li><i class="fa-regular fa-file" aria-hidden="true"></i> <a href="' . e(url('portal/document.php?id=' . (int) $d['id'])) . '" target="_blank" rel="noopener">' . e($d['original_name']) . '</a> <span class="muted">' . e(Admissions::DOC_TYPES[$d['doc_type']]) . ' &middot; ' . (int) ceil($d['file_size'] / 1024) . ' KB</span>';
        if ($editable) {
            echo '<form method="post" class="inline-form" data-confirm="Remove this document?">' . csrf_field() . '<input type="hidden" name="action" value="delete_doc"><input type="hidden" name="doc_id" value="' . (int) $d['id'] . '"><button class="btn btn-danger-soft btn-sm" type="submit">Remove</button></form>';
        }
        echo '</li>';
    }
    echo '</ul>';
}
if ($editable) {
    echo '<form method="post" enctype="multipart/form-data" novalidate>' . csrf_field() . '<input type="hidden" name="action" value="upload"><div class="form-grid">';
    Ui::select('doc_type', 'Document type', Admissions::DOC_TYPES, 'certificate', array('required' => true));
    echo '<div class="field"><label for="document">File</label><input type="file" id="document" name="document" accept=".pdf,.jpg,.jpeg,.png" required></div></div>';
    echo '<div class="form-actions"><button class="btn btn-light" type="submit"><i class="fa-solid fa-upload" aria-hidden="true"></i> Upload</button></div></form>';
}
echo '</section>';

echo '<section class="ums-card form-card"><h3>History</h3><ul class="activity">';
foreach ($hist as $h) {
    echo '<li><span>' . Admissions::badge($h['to_status']) . ($h['note'] !== '' ? ' ' . e($h['note']) : '') . '</span><span class="muted">' . e(Ui::datetime($h['created_at'])) . '</span></li>';
}
echo '</ul>';
if (in_array($app['status'], array('draft', 'submitted', 'info_requested'), true)) {
    echo '<form method="post" class="inline-form" data-confirm="Withdraw this application? This cannot be undone.">' . csrf_field() . '<input type="hidden" name="action" value="withdraw"><button class="btn btn-danger-soft btn-sm" type="submit">Withdraw application</button></form>';
}
echo '</section>';
View::portalFooter();
