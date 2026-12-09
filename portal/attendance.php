<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\View;
use UniAssist\Modules\Teaching;
use UniAssist\Modules\Ui;

list($off, $edit, $user) = Teaching::open(get_int('offering'), 'attendance.view');
$pdo = db();
$oid = (int) $off['id'];
$self = 'portal/attendance.php?offering=' . $oid;
if (is_post()) {
    verify_csrf();
    if (!$edit) {
        Audit::log('access.denied', 'course_offering', (string) $oid, 'attendance write attempt');
        View::error(403, 'Only the assigned lecturer can create class sessions.');
    }
    $date = post_str('session_date', 10);
    if (!is_valid_date($date) || $date > date('Y-m-d') || $date < $off['start_date'] || $date > $off['end_date']) {
        set_flash('error', 'Choose a date that is not in the future and lies inside the semester (' . Ui::date($off['start_date']) . ' to ' . Ui::date($off['end_date']) . ').');
    } else {
        $pdo->prepare('INSERT INTO class_sessions (offering_id, session_date, topic, created_by) VALUES (?,?,?,?)')->execute(array($oid, $date, post_str('topic', 190), (int) $user['id']));
        $sid = (int) $pdo->lastInsertId();
        Audit::log('attendance.session_created', 'class_session', (string) $sid, $off['code'] . ' ' . $date);
        redirect(url('portal/attendance-mark.php?session=' . $sid));
    }
    redirect(url($self));
}
$sessions = $pdo->prepare("SELECT cs.id, cs.session_date, cs.topic, COUNT(a.id) AS marked, COALESCE(SUM(a.status IN ('present','late')),0) AS here FROM class_sessions cs LEFT JOIN attendance_records a ON a.session_id = cs.id WHERE cs.offering_id = ? GROUP BY cs.id, cs.session_date, cs.topic ORDER BY cs.session_date DESC, cs.id DESC");
$sessions->execute(array($oid));
$sessions = $sessions->fetchAll();
$warn = (int) setting('attendance_warning_percent', '75');

View::portalHeader('Attendance: ' . $off['code'], $edit ? 'portal/my-courses.php' : 'portal/results-queue.php');
echo '<div class="ums-card"><h2>' . e($off['code'] . ' ' . $off['title']) . '</h2><p class="muted">' . e($off['year_name'] . ' ' . $off['semester_name']) . ' &middot; ' . count(Teaching::registered($oid)) . ' registered students'
    . ($edit ? '' : ' &middot; read-only view') . '</p></div>';
if ($edit) {
    echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h3>New class session</h3><div class="form-grid">';
    Ui::input('session_date', 'Date', date('Y-m-d'), 'date', array('required' => true, 'attrs' => 'max="' . date('Y-m-d') . '"'));
    Ui::input('topic', 'Topic (optional)', '', 'text', array('max' => 190));
    echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-plus" aria-hidden="true"></i> Create and take attendance</button></div></form>';
}
echo '<div class="ums-card table-card"><h3 class="card-h">Sessions</h3>';
if (!$sessions) { echo '<div class="empty"><p>No class sessions yet.</p></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Date</th><th>Topic</th><th>Present / marked</th><th></th></tr></thead><tbody>';
    foreach ($sessions as $s) {
        echo '<tr><td data-label="Date">' . e(Ui::date($s['session_date'])) . '</td><td data-label="Topic">' . e($s['topic'] ?: '-') . '</td><td data-label="Present / marked">' . (int) $s['here'] . ' / ' . (int) $s['marked'] . '</td>'
            . '<td class="actions-col"><a class="btn btn-light btn-sm" href="' . e(url('portal/attendance-mark.php?session=' . (int) $s['id'])) . '">' . ($edit ? 'Mark' : 'View') . '</a></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div><div class="ums-card table-card"><h3 class="card-h">Attendance by student</h3><div class="table-scroll"><table class="ums-table"><thead><tr><th>Student</th><th>Attended</th><th>Rate</th></tr></thead><tbody>';
foreach (Teaching::registered($oid) as $s) {
    list($counted, $att, $pct) = Teaching::summary($s['student_id'], $oid);
    echo '<tr><td data-label="Student"><strong>' . e($s['student_number']) . '</strong> ' . e($s['full_name']) . '</td><td data-label="Attended">' . $att . ' of ' . $counted . '</td><td data-label="Rate">'
        . ($pct === null ? '-' : '<span class="badge ' . ($pct < $warn ? 'badge-warn' : 'badge-ok') . '">' . $pct . '%</span>') . '</td></tr>';
}
echo '</tbody></table></div><p class="muted" style="padding:0 1.25rem 1rem">Excused absences are not counted. Late counts as attended. Warning below ' . $warn . '%.</p></div>';
View::portalFooter();
