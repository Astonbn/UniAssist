<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Results;
use UniAssist\Modules\Ui;

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$canPublish = Permission::can('results.publish', $uid);
if (!$canPublish && !Permission::can('results.approve', $uid)) {
    View::error(403, 'You do not have permission to open this page.');
}
$st = db()->prepare("SELECT o.id, c.code, c.title, y.name AS year_name, s.name AS semester_name,
    SUM(cr.status = 'submitted') AS n_sub, SUM(cr.status = 'approved') AS n_app, SUM(cr.status = 'published') AS n_pub, MAX(cr.submitted_at) AS last_at
    FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id JOIN course_offerings o ON o.id = g.offering_id JOIN courses c ON c.id = o.course_id
    JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id GROUP BY o.id, c.code, c.title, y.name, s.name, y.start_date, s.start_date
    HAVING n_sub > 0 OR n_app > 0 ORDER BY last_at");
$st->execute();
$rows = array();
foreach ($st->fetchAll() as $r) {
    $mineApprove = (int) $r['n_sub'] > 0 && Results::canApprove($uid, (int) $r['id']);
    $minePublish = (int) $r['n_app'] > 0 && $canPublish;
    if ($mineApprove || $minePublish) { $r['todo'] = $mineApprove ? 'Approve' : 'Publish'; $rows[] = $r; }
}
View::portalHeader('Results to process', 'portal/results-queue.php');
echo '<div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-solid fa-circle-check" aria-hidden="true"></i><h2>Nothing is waiting for you</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Course</th><th>Semester</th><th>Awaiting approval</th><th>Awaiting publication</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Course"><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '</td><td data-label="Semester">' . e($r['year_name'] . ' ' . $r['semester_name']) . '</td><td data-label="Awaiting approval">' . (int) $r['n_sub'] . '</td><td data-label="Awaiting publication">' . (int) $r['n_app'] . '</td>'
            . '<td class="actions-col"><a class="btn btn-primary btn-sm" href="' . e(url('portal/results.php?offering=' . (int) $r['id'])) . '">' . e($r['todo']) . '</a></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
