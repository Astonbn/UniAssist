<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('teaching.own');
$st = db()->prepare("SELECT o.id, c.code, c.title, y.name AS year_name, s.name AS semester_name, s.is_current,
    (SELECT COUNT(*) FROM course_registrations r WHERE r.offering_id = o.id AND r.status = 'registered') AS students,
    (SELECT COUNT(*) FROM class_sessions cs WHERE cs.offering_id = o.id) AS sessions,
    (SELECT COUNT(*) FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id WHERE g.offering_id = o.id) AS results
    FROM course_lecturers cl JOIN course_offerings o ON o.id = cl.offering_id JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id
    WHERE cl.user_id = ? ORDER BY s.is_current DESC, y.start_date DESC, s.start_date DESC, c.code");
$st->execute(array((int) $user['id']));
$rows = $st->fetchAll();
View::portalHeader('My courses', 'portal/my-courses.php');
echo '<div class="ums-card table-card">';
if (!$rows) {
    echo '<div class="empty"><i class="fa-solid fa-chalkboard-user" aria-hidden="true"></i><h2>No courses assigned</h2><p>The registrar or your head of department assigns lecturers to course offerings.</p></div>';
} else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Course</th><th>Semester</th><th>Students</th><th>Sessions</th><th>Results</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $id = (int) $r['id'];
        echo '<tr><td data-label="Course"><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '</td><td data-label="Semester">' . e($r['year_name'] . ' ' . $r['semester_name']) . ((int) $r['is_current'] === 1 ? ' <span class="badge badge-ok">Current</span>' : '') . '</td>'
            . '<td data-label="Students">' . (int) $r['students'] . '</td><td data-label="Sessions">' . (int) $r['sessions'] . '</td><td data-label="Results">' . ((int) $r['results'] > 0 ? (int) $r['results'] . ' submitted' : '-') . '</td>'
            . '<td class="actions-col"><a class="btn btn-light btn-sm" href="' . e(url('portal/attendance.php?offering=' . $id)) . '">Attendance</a> <a class="btn btn-light btn-sm" href="' . e(url('portal/marks.php?offering=' . $id)) . '">Marks</a> <a class="btn btn-light btn-sm" href="' . e(url('portal/results.php?offering=' . $id)) . '">Results</a></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
