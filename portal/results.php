<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Results;
use UniAssist\Modules\Teaching;
use UniAssist\Modules\Ui;

list($off, $edit, $user) = Teaching::open(get_int('offering'), 'results.view', array('UniAssist\Modules\Results', 'canApprove'));
$uid = (int) $user['id'];
$oid = (int) $off['id'];
$self = 'portal/results.php?offering=' . $oid;
$canApprove = Results::canApprove($uid, $oid);
$canPublish = Permission::can('results.publish', $uid);

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 12);
    $note = post_str('note', 500);
    $deny = function ($why) use ($oid, $action) {
        Audit::log('access.denied', 'course_offering', (string) $oid, 'results action ' . $action . ': ' . $why);
        View::error(403, 'You are not allowed to do that for this course.');
    };
    if ($action === 'submit') {
        if (!$edit) { $deny('not the assigned lecturer'); }
        list($ok, $msg) = Results::submit($oid, $uid);
        set_flash($ok ? 'success' : 'error', $msg);
    } elseif ($action === 'approve') {
        if (!$canApprove) { $deny('not the department head'); }
        $n = Results::approve($oid, $uid);
        set_flash($n > 0 ? 'success' : 'error', $n > 0 ? $n . ' result(s) approved.' : ($n < 0 ? 'You submitted these results yourself, so someone else must approve them.' : 'There are no results awaiting approval.'));
    } elseif ($action === 'publish') {
        if (!$canPublish) { $deny('no publish permission'); }
        $n = Results::publish($oid, $uid);
        set_flash($n > 0 ? 'success' : 'error', $n > 0 ? $n . ' result(s) published. Students can now see them.' : 'There are no approved results to publish.');
    } elseif ($action === 'return') {
        if (!$canApprove && !$canPublish) { $deny('not an approver'); }
        if ($note === '') {
            set_flash('error', 'Please write the reason for returning the results to the lecturer.');
        } else {
            $n = Results::sendBack($oid, $uid, $note);
            set_flash($n > 0 ? 'success' : 'error', $n > 0 ? $n . ' result(s) returned to the lecturer.' : 'There are no unpublished results to return.');
        }
    } elseif ($action === 'amend') {
        if (!$canPublish) { $deny('no amend permission'); }
        $chk = db()->prepare('SELECT COUNT(*) FROM course_registrations WHERE id = ? AND offering_id = ?');
        $chk->execute(array(post_int('registration_id'), $oid));
        if ((int) $chk->fetchColumn() !== 1) {
            set_flash('error', 'That student is not registered for this course.');
        } else {
            list($ok, $msg) = Results::amend(post_int('registration_id'), isset($_POST['new_mark']) ? $_POST['new_mark'] : '', $note, $uid);
            set_flash($ok ? 'success' : 'error', $msg);
        }
    }
    redirect(url($self));
}

$table = Results::table($oid);
$counts = array('submitted' => 0, 'approved' => 0, 'published' => 0, 'none' => 0);
foreach ($table as $r) { $counts[$r['result'] ? $r['result']['status'] : 'none']++; }
$hist = db()->prepare('SELECT h.*, u.full_name, s.student_number FROM result_history h LEFT JOIN users u ON u.id = h.changed_by LEFT JOIN course_registrations g ON g.id = h.registration_id LEFT JOIN students s ON s.id = g.student_id WHERE h.offering_id = ? ORDER BY h.id DESC LIMIT 40');
$hist->execute(array($oid));
$hist = $hist->fetchAll();

View::portalHeader('Results: ' . $off['code'], $edit ? 'portal/my-courses.php' : 'portal/results-queue.php');
echo '<div class="ums-card"><div class="row-between"><div><h2>' . e($off['code'] . ' ' . $off['title']) . '</h2><p class="muted">' . e($off['year_name'] . ' ' . $off['semester_name']) . ' &middot; ' . count($table) . ' students &middot; lecturers: '
    . e(implode(', ', array_map(function ($l) { return $l['full_name']; }, Teaching::lecturers($oid))) ?: 'none assigned') . '</p></div><div>';
foreach (array('submitted', 'approved', 'published') as $k) { if ($counts[$k]) { echo '<span class="badge ' . ($k === 'published' ? 'badge-ok' : 'badge-info') . '">' . (int) $counts[$k] . ' ' . e(strtolower(Results::STATUS[$k])) . '</span> '; } }
if ($counts['none']) { echo '<span class="badge badge-off">' . (int) $counts['none'] . ' without result</span>'; }
echo '</div></div>';
echo '<p><a class="btn btn-light btn-sm" href="' . e(url('portal/marks.php?offering=' . $oid)) . '">Assessments and marks</a></p></div>';

echo '<div class="ums-card table-card"><div class="table-scroll"><table class="ums-table"><thead><tr><th>Student</th><th>Computed total</th><th>Final mark</th><th>Grade</th><th>Status</th>' . ($canPublish ? '<th>Amend</th>' : '') . '</tr></thead><tbody>';
foreach ($table as $s) {
    $r = $s['result'];
    $preview = $s['total'] !== null ? Results::gradeFor($s['total']) : null;
    echo '<tr><td data-label="Student"><strong>' . e($s['student_number']) . '</strong> ' . e($s['full_name']) . '</td><td data-label="Computed total">' . ($s['total'] === null ? '<span class="muted">incomplete</span>' : e($s['total']) . ' <small class="muted">(' . e($preview[0]) . ')</small>') . '</td>'
        . '<td data-label="Final mark">' . ($r ? e($r['final_mark']) : '-') . '</td><td data-label="Grade">' . ($r ? '<strong>' . e($r['grade']) . '</strong>' : '-') . '</td><td data-label="Status">' . ($r ? e(Results::STATUS[$r['status']]) : '-') . '</td>';
    if ($canPublish) {
        echo '<td data-label="Amend">';
        if ($r && $r['status'] === 'published') {
            echo '<form method="post" class="inline-form amend-form">' . csrf_field() . '<input type="hidden" name="action" value="amend"><input type="hidden" name="registration_id" value="' . (int) $s['registration_id'] . '">'
                . '<input type="number" name="new_mark" min="0" max="100" step="0.1" placeholder="New mark" aria-label="New mark for ' . e($s['student_number']) . '" required> <input type="text" name="note" placeholder="Reason" maxlength="500" aria-label="Reason" required> <button class="btn btn-light btn-sm" type="submit">Amend</button></form>';
        } else { echo '<span class="muted">-</span>'; }
        echo '</td>';
    }
    echo '</tr>';
}
echo '</tbody></table></div></div>';

if ($edit && $counts['none'] > 0) {
    echo '<form method="post" class="ums-card" data-confirm="Submit the results for approval? Marks will be locked."><h3>Submit results</h3><p class="muted">Needs 100% of assessment weights and every mark entered. Marks are locked after submission.</p>' . csrf_field() . '<input type="hidden" name="action" value="submit"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Submit for approval</button></form>';
}
if ($canApprove && $counts['submitted'] > 0) {
    echo '<form method="post" class="ums-card" novalidate>' . csrf_field() . '<h3>Head of department decision</h3><div class="field"><label for="note">Reason (required when returning)</label><input type="text" id="note" name="note" maxlength="500"></div><div class="form-actions">'
        . '<button class="btn btn-primary" type="submit" name="action" value="approve">Approve results</button><button class="btn btn-danger-soft" type="submit" name="action" value="return">Return to lecturer</button></div></form>';
}
if ($canPublish && $counts['approved'] > 0) {
    echo '<form method="post" class="ums-card" data-confirm="Publish the approved results to the students?">' . csrf_field() . '<h3>Registrar</h3><div class="field"><label for="note2">Reason (required when returning)</label><input type="text" id="note2" name="note" maxlength="500"></div><div class="form-actions">'
        . '<button class="btn btn-primary" type="submit" name="action" value="publish">Publish results</button><button class="btn btn-danger-soft" type="submit" name="action" value="return">Return to lecturer</button></div></form>';
}
echo '<section class="ums-card"><h3>History</h3>';
if (!$hist) { echo '<p class="muted">No activity yet.</p>'; }
else {
    echo '<ul class="activity">';
    foreach ($hist as $h) {
        $d = $h['action'] . ($h['student_number'] ? ' ' . $h['student_number'] : '') . ($h['old_mark'] !== null || $h['new_mark'] !== null ? ' (' . ($h['old_mark'] !== null ? $h['old_mark'] . ' ' . $h['old_grade'] . ' -> ' : '') . $h['new_mark'] . ' ' . $h['new_grade'] . ')' : '') . ($h['note'] !== '' ? ': ' . $h['note'] : '');
        echo '<li><span>' . e($d) . ' <small class="muted">' . e($h['full_name'] ?: 'system') . '</small></span><span class="muted">' . e(Ui::datetime($h['created_at'])) . '</span></li>';
    }
    echo '</ul>';
}
echo '</section>';
View::portalFooter();
