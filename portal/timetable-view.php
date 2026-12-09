<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Teaching;
use UniAssist\Modules\Ui;

Auth::requirePermission('timetable.view');
$pdo = db();
$sem = get_int('semester');
$venue = get_int('venue');
if ($sem <= 0) { $r = $pdo->query('SELECT id FROM semesters WHERE is_current = 1 LIMIT 1')->fetchColumn(); $sem = $r ? (int) $r : 0; }
$where = array('o.semester_id = ?');
$params = array($sem);
if ($venue > 0) { $where[] = 't.venue_id = ?'; $params[] = $venue; }
$st = $pdo->prepare("SELECT t.day_of_week, TIME_FORMAT(t.start_time,'%H:%i') AS st, TIME_FORMAT(t.end_time,'%H:%i') AS et, t.slot_type, c.code, c.title, v.code AS venue, u.full_name AS lecturer
    FROM timetable_slots t JOIN course_offerings o ON o.id = t.offering_id JOIN courses c ON c.id = o.course_id JOIN venues v ON v.id = t.venue_id LEFT JOIN users u ON u.id = t.lecturer_user_id
    WHERE " . implode(' AND ', $where) . ' ORDER BY t.day_of_week, t.start_time, c.code');
$st->execute($params);
$byDay = array();
foreach ($st->fetchAll() as $r) { $byDay[$r['day_of_week']][] = $r; }
$semOpts = $pdo->query('SELECT s.id, CONCAT(y.name, " - ", s.name) FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id ORDER BY y.start_date DESC, s.start_date')->fetchAll(PDO::FETCH_KEY_PAIR);
$venueOpts = $pdo->query('SELECT id, code FROM venues ORDER BY code')->fetchAll(PDO::FETCH_KEY_PAIR);
View::portalHeader('Timetable', 'portal/timetable-view.php');
echo '<form method="get" class="ums-toolbar filter-form">';
Ui::select('semester', 'Semester', $semOpts, $sem, array());
Ui::select('venue', 'Venue', $venueOpts, $venue, array('blank' => 'All venues'));
echo '<button class="btn btn-light" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Show</button>';
if (\UniAssist\Core\Permission::can('timetable.manage')) { echo '<a class="btn btn-primary" href="' . e(url('portal/timetable.php')) . '">Manage slots</a>'; }
echo '</form>';
if (!$byDay) { echo '<div class="ums-card empty"><i class="fa-regular fa-calendar" aria-hidden="true"></i><h2>No timetable slots for this selection</h2></div>'; }
foreach ($byDay as $d => $rows) {
    echo '<section class="ums-card"><h3>' . e(Teaching::DAYS[$d]) . '</h3><ul class="activity">';
    foreach ($rows as $r) { echo '<li><span><strong>' . e($r['st'] . ' - ' . $r['et']) . '</strong> &nbsp;' . e($r['code'] . ' ' . $r['title']) . ' <span class="badge badge-info">' . e($r['slot_type']) . '</span></span><span class="muted">' . e($r['venue'] . ($r['lecturer'] ? ' · ' . $r['lecturer'] : '')) . '</span></li>'; }
    echo '</ul></section>';
}
View::portalFooter();
