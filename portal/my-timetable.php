<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Teaching;

$user = Auth::requirePermission('results.self');
$stu = Registration::studentForUser((int) $user['id']);
if (!$stu) { View::error(403, 'No student record is linked to your account.'); }
$sem = Registration::currentSemester();
View::portalHeader('My timetable', 'portal/my-timetable.php');
if (!$sem) { echo '<div class="ums-card empty"><h2>No current semester</h2></div>'; View::portalFooter(); exit; }
$st = db()->prepare("SELECT t.day_of_week, TIME_FORMAT(t.start_time,'%H:%i') AS st, TIME_FORMAT(t.end_time,'%H:%i') AS et, t.slot_type, c.code, c.title, v.code AS venue, v.name AS venue_name, u.full_name AS lecturer
    FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id JOIN timetable_slots t ON t.offering_id = o.id JOIN venues v ON v.id = t.venue_id LEFT JOIN users u ON u.id = t.lecturer_user_id
    WHERE r.student_id = ? AND r.status = 'registered' AND o.semester_id = ? ORDER BY t.day_of_week, t.start_time");
$st->execute(array((int) $stu['id'], (int) $sem['id']));
$byDay = array();
foreach ($st->fetchAll() as $r) { $byDay[$r['day_of_week']][] = $r; }
echo '<div class="ums-card"><h2>' . e($sem['year_name'] . ' - ' . $sem['name']) . '</h2><p class="muted">Classes of the courses you are registered for.</p></div>';
if (!$byDay) { echo '<div class="ums-card empty"><i class="fa-regular fa-calendar" aria-hidden="true"></i><h2>No classes to show</h2><p>Register for courses, and wait until the timetable has been published for them.</p></div>'; }
foreach ($byDay as $d => $rows) {
    echo '<section class="ums-card"><h3>' . e(Teaching::DAYS[$d]) . '</h3><ul class="activity">';
    foreach ($rows as $r) {
        echo '<li><span><strong>' . e($r['st'] . ' - ' . $r['et']) . '</strong> &nbsp;' . e($r['code'] . ' ' . $r['title']) . ' <span class="badge badge-info">' . e($r['slot_type']) . '</span></span><span class="muted">' . e($r['venue'] . ($r['lecturer'] ? ' &middot; ' . $r['lecturer'] : '')) . '</span></li>';
    }
    echo '</ul></section>';
}
View::portalFooter();
