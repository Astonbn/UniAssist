<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Teaching;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('results.self');
$stu = Registration::studentForUser((int) $user['id']);
if (!$stu) { View::error(403, 'No student record is linked to your account.'); }
$sem = Registration::currentSemester();
View::portalHeader('My attendance', 'portal/my-attendance.php');
if (!$sem) { echo '<div class="ums-card empty"><h2>No current semester</h2></div>'; View::portalFooter(); exit; }
$st = db()->prepare("SELECT o.id, c.code, c.title FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id WHERE r.student_id = ? AND r.status = 'registered' AND o.semester_id = ? ORDER BY c.code");
$st->execute(array((int) $stu['id'], (int) $sem['id']));
$rows = $st->fetchAll();
$warn = (int) setting('attendance_warning_percent', '75');
echo '<div class="ums-card"><h2>' . e($sem['year_name'] . ' - ' . $sem['name']) . '</h2><p class="muted">Your attendance in the courses you are registered for. Excused absences are not counted; late counts as attended.</p></div>';
if (!$rows) { echo '<div class="ums-card empty"><h2>No registered courses</h2></div>'; }
else {
    echo '<div class="ums-card table-card"><div class="table-scroll"><table class="ums-table"><thead><tr><th>Course</th><th>Attended</th><th>Rate</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        list($counted, $att, $pct) = Teaching::summary((int) $stu['id'], (int) $r['id']);
        echo '<tr><td data-label="Course"><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '</td><td data-label="Attended">' . $att . ' of ' . $counted . ' sessions</td><td data-label="Rate">'
            . ($pct === null ? '<span class="muted">no sessions yet</span>' : '<span class="badge ' . ($pct < $warn ? 'badge-warn' : 'badge-ok') . '">' . $pct . '%</span>' . ($pct < $warn ? ' <small class="muted">below ' . $warn . '%</small>' : '')) . '</td></tr>';
    }
    echo '</tbody></table></div></div>';
}
View::portalFooter();
