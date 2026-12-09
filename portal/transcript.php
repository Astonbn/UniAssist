<?php
/** Academic transcript: a student sees only their own; staff with transcripts.view can open any student (?student=ID). Print-friendly. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Results;
use UniAssist\Modules\Ui;

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$sid = get_int('student');
if ($sid > 0) {
    if (!Permission::can('transcripts.view', $uid)) {
        Audit::log('access.denied', 'student', (string) $sid, 'transcript attempt');
        View::error(403, 'You do not have permission to view transcripts.');
    }
    $st = db()->prepare('SELECT s.*, u.full_name, p.name AS programme_name FROM students s JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id WHERE s.id = ?');
    $st->execute(array($sid));
    $stu = $st->fetch();
    if (!$stu) { View::error(404, 'That student was not found.'); }
    Audit::log('transcript.viewed', 'student', (string) $sid, $stu['student_number']);
} else {
    if (!Permission::can('results.self', $uid)) { View::error(403, 'Transcripts are available to students.'); }
    $own = Registration::studentForUser($uid);
    if (!$own) { View::error(403, 'No student record is linked to your account.'); }
    $st = db()->prepare('SELECT s.*, u.full_name, p.name AS programme_name FROM students s JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id WHERE s.id = ?');
    $st->execute(array((int) $own['id']));
    $stu = $st->fetch();
}
list($sems, $cgpa, $earned) = Results::transcript((int) $stu['id']);
View::portalHeader('Transcript', $sid > 0 ? 'portal/students.php' : 'portal/my-results.php');
echo '<div class="ums-card transcript"><div class="row-between"><div><h2>' . e(setting('institution_name', 'Mukani University')) . '</h2><p class="muted">Academic transcript</p></div><div class="no-print"><button type="button" class="btn btn-light" data-print><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button></div></div>';
echo '<dl class="kv"><dt>Name</dt><dd><strong>' . e($stu['full_name']) . '</strong></dd><dt>Student number</dt><dd>' . e($stu['student_number']) . '</dd><dt>Programme</dt><dd>' . e($stu['programme_name']) . '</dd><dt>Status</dt><dd>' . e(ucfirst($stu['status'])) . '</dd><dt>Issued</dt><dd>' . e(date('j M Y')) . '</dd></dl>';
if (!$sems) { echo '<p class="muted">No published results yet.</p>'; }
foreach ($sems as $s) {
    echo '<h3>' . e($s['label']) . '</h3><div class="table-scroll"><table class="ums-table"><thead><tr><th>Code</th><th>Course</th><th>Credits</th><th>Mark</th><th>Grade</th></tr></thead><tbody>';
    foreach ($s['rows'] as $r) { echo '<tr><td>' . e($r['code']) . '</td><td>' . e($r['title']) . '</td><td>' . (int) $r['credits'] . '</td><td>' . e($r['final_mark']) . '</td><td><strong>' . e($r['grade']) . '</strong></td></tr>'; }
    echo '</tbody></table></div><p class="muted">Semester GPA <strong>' . e($s['gpa']) . '</strong> &middot; Cumulative GPA <strong>' . e($s['cgpa']) . '</strong></p>';
}
if ($sems) { echo '<p><strong>Cumulative GPA: ' . e($cgpa) . '</strong> &middot; Credits earned: <strong>' . (int) $earned . '</strong></p>'; }
echo '<p class="muted"><small>Computer-generated from published results. PDF export is added with the reports module.</small></p></div>';
View::portalFooter();
