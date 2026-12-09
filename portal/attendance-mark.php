<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\View;
use UniAssist\Modules\Teaching;
use UniAssist\Modules\Ui;

$sess = Teaching::session(get_int('session'));
if (!$sess) {
    \UniAssist\Core\Auth::requireLogin();
    View::error(404, 'That class session was not found.');
}
list($off, $edit, $user) = Teaching::open((int) $sess['offering_id'], 'attendance.view');
$pdo = db();
$oid = (int) $off['id'];
$self = 'portal/attendance-mark.php?session=' . (int) $sess['id'];
$students = Teaching::registered($oid);
if (is_post()) {
    verify_csrf();
    if (!$edit) {
        Audit::log('access.denied', 'class_session', (string) $sess['id'], 'attendance write attempt');
        View::error(403, 'Only the assigned lecturer can mark attendance.');
    }
    $valid = array();
    foreach ($students as $s) { $valid[(int) $s['student_id']] = true; }
    $in = isset($_POST['att']) && is_array($_POST['att']) ? $_POST['att'] : array();
    $up = $pdo->prepare('INSERT INTO attendance_records (session_id, student_id, status, marked_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE status = VALUES(status), marked_by = VALUES(marked_by)');
    $n = 0;
    $pdo->beginTransaction();
    foreach ($in as $sid => $status) {
        if (is_string($status) && ctype_digit((string) $sid) && isset($valid[(int) $sid]) && isset(Teaching::ATT[$status])) {
            $up->execute(array((int) $sess['id'], (int) $sid, $status, (int) $user['id']));
            $n++;
        }
    }
    $pdo->commit();
    Audit::log('attendance.marked', 'class_session', (string) $sess['id'], $off['code'] . ': ' . $n . ' students');
    set_flash('success', 'Attendance saved for ' . $n . ' student(s).');
    redirect(url($self));
}
$cur = array();
$q = $pdo->prepare('SELECT student_id, status FROM attendance_records WHERE session_id = ?');
$q->execute(array((int) $sess['id']));
foreach ($q->fetchAll() as $r) { $cur[$r['student_id']] = $r['status']; }

View::portalHeader('Attendance: ' . $off['code'], 'portal/my-courses.php');
echo '<div class="ums-card"><h2>' . e($off['code'] . ' - ' . Ui::date($sess['session_date'])) . '</h2><p class="muted">' . e($sess['topic'] ?: 'No topic') . ' &middot; <a href="' . e(url('portal/attendance.php?offering=' . $oid)) . '">All sessions</a></p></div>';
if (!$students) { echo '<div class="ums-card empty"><p>No students are registered for this course.</p></div>'; View::portalFooter(); exit; }
echo '<form method="post" class="ums-card table-card">' . csrf_field() . '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Student</th>';
foreach (Teaching::ATT as $label) { echo '<th>' . e($label) . '</th>'; }
echo '</tr></thead><tbody>';
foreach ($students as $s) {
    $v = isset($cur[$s['student_id']]) ? $cur[$s['student_id']] : '';
    echo '<tr><td data-label="Student"><strong>' . e($s['student_number']) . '</strong> ' . e($s['full_name']) . '</td>';
    foreach (Teaching::ATT as $k => $label) {
        echo '<td data-label="' . e($label) . '"><input type="radio" name="att[' . (int) $s['student_id'] . ']" value="' . e($k) . '" aria-label="' . e($label . ' - ' . $s['full_name']) . '"' . ($v === $k ? ' checked' : '') . ($edit ? '' : ' disabled') . '></td>';
    }
    echo '</tr>';
}
echo '</tbody></table></div>';
if ($edit) { echo '<div class="form-actions" style="padding:1rem 1.25rem"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save attendance</button></div>'; }
echo '</form>';
View::portalFooter();
