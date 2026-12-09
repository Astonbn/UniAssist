<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('students.view');
$canManage = Permission::can('students.manage', (int) $user['id']);
$pdo = db();
$id = get_int('id');
$statuses = array('active' => 'Active', 'suspended' => 'Suspended', 'deferred' => 'Deferred', 'withdrawn' => 'Withdrawn', 'graduated' => 'Graduated');
$load = function () use ($pdo, $id) {
    $st = $pdo->prepare('SELECT s.*, u.full_name, u.email, u.phone, p.name AS programme_name, p.duration_years FROM students s JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id WHERE s.id = ?');
    $st->execute(array($id));
    return $st->fetch();
};
$s = $load();
if (!$s) {
    View::error(404, 'That student was not found.');
}
if (is_post()) {
    verify_csrf();
    if (!$canManage) {
        Audit::log('access.denied', 'student', (string) $id, 'update attempt without permission');
        View::error(403, 'You do not have permission to change student records.');
    }
    $status = post_str('status', 12);
    $year = post_int('year_of_study');
    $mode = post_str('study_mode', 12);
    $maxYear = max(1, (int) ceil((float) $s['duration_years']) + 2);
    if (!isset($statuses[$status]) || !isset(Admissions::MODES[$mode]) || $year < 1 || $year > $maxYear) {
        set_flash('error', 'Please choose a valid status, study mode and year of study (1-' . $maxYear . ').');
    } else {
        $pdo->prepare('UPDATE students SET status = ?, year_of_study = ?, study_mode = ? WHERE id = ?')->execute(array($status, $year, $mode, $id));
        Audit::log('student.updated', 'student', (string) $id, $s['student_number'] . ': status ' . $s['status'] . '->' . $status . ', year ' . $s['year_of_study'] . '->' . $year);
        set_flash('success', 'Student record updated.');
    }
    redirect(url('portal/student.php?id=' . $id));
}
$regs = $pdo->prepare("SELECT c.code, c.title, c.credits, y.name AS year_name, sm.name AS semester_name, r.status, r.outcome, r.registered_at FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id
    JOIN courses c ON c.id = o.course_id JOIN semesters sm ON sm.id = o.semester_id JOIN academic_years y ON y.id = sm.academic_year_id WHERE r.student_id = ? ORDER BY sm.start_date DESC, c.code");
$regs->execute(array($id));
$regs = $regs->fetchAll();

View::portalHeader('Student ' . $s['student_number'], 'portal/students.php');
echo '<div class="ums-card"><h2>' . e($s['full_name']) . ' <span class="badge ' . ($s['status'] === 'active' ? 'badge-ok' : 'badge-warn') . '">' . e($statuses[$s['status']]) . '</span></h2><p class="muted">' . e($s['student_number']) . ' &middot; ' . e($s['programme_name']) . ' &middot; Year ' . (int) $s['year_of_study'] . ' &middot; ' . e(Admissions::MODES[$s['study_mode']]) . '</p></div>';
echo '<div class="two-col"><section class="ums-card"><h3>Personal details</h3><dl class="kv">';
$kv = array('E-mail' => $s['email'], 'Phone' => $s['phone'], 'Date of birth' => Ui::date($s['date_of_birth']), 'Gender' => Admissions::GENDERS[$s['gender']], 'Nationality' => $s['nationality'], 'ID / passport' => $s['national_id'],
    'Address' => $s['address'], 'Next of kin' => trim($s['next_of_kin_name'] . ' ' . $s['next_of_kin_phone']), 'Enrolled on' => Ui::date($s['enrolled_on']));
foreach ($kv as $k => $v) { echo '<dt>' . e($k) . '</dt><dd>' . e($v === '' ? '-' : $v) . '</dd>'; }
echo '</dl></section>';
if ($canManage) {
    echo '<form method="post" class="ums-card" novalidate>' . csrf_field() . '<h3>Academic status</h3>';
    Ui::select('status', 'Status', $statuses, $s['status'], array('required' => true));
    Ui::input('year_of_study', 'Year of study', (string) $s['year_of_study'], 'number', array('required' => true, 'attrs' => 'min="1" max="10"'));
    Ui::select('study_mode', 'Study mode', Admissions::MODES, $s['study_mode'], array('required' => true));
    echo '<div class="form-actions"><button class="btn btn-primary" type="submit">Save</button></div></form>';
} else { echo '<section class="ums-card"></section>'; }
echo '</div><section class="ums-card table-card"><h3 class="card-h">Course registrations</h3>';
if (!$regs) { echo '<div class="empty"><p>No course registrations yet.</p></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Course</th><th>Credits</th><th>Semester</th><th>Registration</th><th>Outcome</th></tr></thead><tbody>';
    foreach ($regs as $r) {
        echo '<tr><td data-label="Course"><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '</td><td data-label="Credits">' . (int) $r['credits'] . '</td><td data-label="Semester">' . e($r['year_name'] . ' ' . $r['semester_name']) . '</td>'
            . '<td data-label="Registration"><span class="badge ' . ($r['status'] === 'registered' ? 'badge-ok' : 'badge-off') . '">' . e(ucfirst($r['status'])) . '</span></td><td data-label="Outcome">' . e(ucfirst($r['outcome'])) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</section>';
View::portalFooter();
