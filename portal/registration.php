<?php
/** Student: register for and drop own courses. The student is always taken from the login, never from a form field. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('registration.self');
$student = Registration::studentForUser((int) $user['id']);
if (!$student) {
    View::error(403, 'No student record is linked to your account.');
}
$sid = (int) $student['id'];
$semester = Registration::currentSemester();

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 10);
    if ($action === 'register') {
        list($ok, $msg) = Registration::register($sid, post_int('offering_id'));
    } elseif ($action === 'drop') {
        list($ok, $msg) = Registration::drop($sid, post_int('registration_id'));
    } else {
        list($ok, $msg) = array(false, 'Unknown action.');
    }
    set_flash($ok ? 'success' : 'error', $msg);
    redirect(url('portal/registration.php'));
}

View::portalHeader('Course registration', 'portal/registration.php');
if (!$semester) {
    echo '<div class="ums-card empty"><i class="fa-regular fa-calendar" aria-hidden="true"></i><h2>No current semester</h2><p>The registrar has not set the current semester yet.</p></div>';
    View::portalFooter();
    exit;
}
$open = Registration::windowOpen($semester);
$used = Registration::credits($sid, (int) $semester['id']);
$max = Registration::maxCredits();
echo '<div class="ums-card"><div class="row-between"><div><h2>' . e($semester['year_name'] . ' - ' . $semester['name']) . '</h2><p class="muted">' . e($student['student_number'] . ' - ' . $student['programme_name']) . '</p></div>'
    . '<div><span class="badge ' . ($open ? 'badge-ok' : 'badge-off') . '">Registration ' . ($open ? 'open' : 'closed') . '</span></div></div>';
echo '<p>Registration period: <strong>' . e(Ui::date($semester['registration_opens'])) . '</strong> to <strong>' . e(Ui::date($semester['registration_closes'])) . '</strong>. Credits registered: <strong>' . $used . '</strong> of ' . $max . '.</p>';
if ($student['status'] !== 'active') { echo Ui::alert('warning', 'Your student status is "' . e($student['status']) . '", so you cannot register. Please contact the registrar.'); }
elseif (!$open) { echo Ui::alert('info', 'Course registration is not open at the moment, so you cannot add or drop courses.'); }
echo '</div>';

$rows = Registration::available($sid, (int) $student['programme_id'], (int) $semester['id']);
echo '<div class="ums-card table-card">';
if (!$rows) {
    echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No courses are offered yet</h2><p>No courses of your programme have been opened for this semester.</p></div>';
} else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Course</th><th>Year</th><th>Credits</th><th>Prerequisites</th><th>Seats</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $seats = (int) $r['capacity'] > 0 ? max(0, (int) $r['capacity'] - (int) $r['taken']) . ' left' : 'no limit';
        echo '<tr><td data-label="Course"><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . ((int) $r['is_core'] === 1 ? ' <span class="badge badge-info">Core</span>' : '') . '</td><td data-label="Year">' . (int) $r['year_of_study'] . '</td><td data-label="Credits">' . (int) $r['credits'] . '</td>'
            . '<td data-label="Prerequisites">' . e($r['prerequisites'] ?: '-') . '</td><td data-label="Seats">' . e($seats) . '</td><td class="actions-col">';
        if ($r['reg_id'] !== null) {
            echo '<span class="badge badge-ok">Registered</span> ';
            if ($open) {
                echo '<form method="post" class="inline-form" data-confirm="Drop ' . e($r['code']) . '?">' . csrf_field() . '<input type="hidden" name="action" value="drop"><input type="hidden" name="registration_id" value="' . (int) $r['reg_id'] . '"><button class="btn btn-danger-soft btn-sm" type="submit">Drop</button></form>';
            }
        } elseif ($open && (int) $r['is_open'] === 1 && $student['status'] === 'active') {
            echo '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="register"><input type="hidden" name="offering_id" value="' . (int) $r['offering_id'] . '"><button class="btn btn-primary btn-sm" type="submit">Register</button></form>';
        } else {
            echo '<span class="muted">Not available</span>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
