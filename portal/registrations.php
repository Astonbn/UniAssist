<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Ui;

Auth::requirePermission('registration.view');
$pdo = db();
$sem = get_int('semester');
$q = get_str('q', 80);
$page = Ui::page();
$cur = Registration::currentSemester();
if ($sem <= 0 && $cur) { $sem = (int) $cur['id']; }
$where = array("r.status = 'registered'", 'o.semester_id = ?');
$params = array($sem);
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where[] = '(c.code LIKE ? OR c.title LIKE ? OR s.student_number LIKE ? OR u.full_name LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$from = ' FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id WHERE ' . implode(' AND ', $where);
$cnt = $pdo->prepare('SELECT COUNT(*)' . $from);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page = min($page, $pages);
$st = $pdo->prepare('SELECT c.code, c.title, s.id AS student_id, s.student_number, u.full_name, r.registered_at' . $from . ' ORDER BY c.code, s.student_number LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$st->execute($params);
$rows = $st->fetchAll();
$semOpts = $pdo->query('SELECT s.id, CONCAT(y.name, " - ", s.name) FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id ORDER BY y.start_date DESC, s.start_date')->fetchAll(PDO::FETCH_KEY_PAIR);

View::portalHeader('Course registrations', 'portal/registrations.php');
echo '<form method="get" class="ums-toolbar filter-form" role="search"><input type="search" name="q" value="' . e($q) . '" placeholder="Course, student number or name" maxlength="80" aria-label="Search">';
Ui::select('semester', 'Semester', $semOpts, $sem, array());
echo '<button class="btn btn-light" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button></form>';
echo '<div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No registrations found</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Course</th><th>Student</th><th>Registered</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Course"><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '</td><td data-label="Student"><a href="' . e(url('portal/student.php?id=' . (int) $r['student_id'])) . '">' . e($r['student_number']) . '</a> ' . e($r['full_name']) . '</td><td data-label="Registered">' . e(Ui::datetime($r['registered_at'])) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
Ui::pager('portal/registrations.php', array('q' => $q, 'semester' => $sem), $page, $pages, $total);
View::portalFooter();
