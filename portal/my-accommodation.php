<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Accommodation;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('accommodation.self');
$stu = Registration::studentForUser((int) $user['id']);
if (!$stu) { View::error(403, 'No student record is linked to your account.'); }
$sid = (int) $stu['id'];
if (is_post()) {
    verify_csrf();
    if (post_str('action', 10) === 'cancel') { list($ok, $m) = Accommodation::cancel($sid, post_int('application_id')); }
    else { list($ok, $m) = Accommodation::apply($sid, post_str('note', 300)); }
    set_flash($ok ? 'success' : 'error', $m);
    redirect(url('portal/my-accommodation.php'));
}
$st = db()->prepare("SELECT a.id, a.status, a.note, a.decision_note, a.created_at, y.name AS yname, sm.name AS sname, h.name AS hostel, r.room_no, l.status AS lstatus
    FROM accommodation_applications a JOIN semesters sm ON sm.id = a.semester_id JOIN academic_years y ON y.id = sm.academic_year_id
    LEFT JOIN room_allocations l ON l.application_id = a.id LEFT JOIN rooms r ON r.id = l.room_id LEFT JOIN hostels h ON h.id = r.hostel_id WHERE a.student_id = ? ORDER BY a.id DESC");
$st->execute(array($sid));
$rows = $st->fetchAll();
View::portalHeader('My accommodation', 'portal/my-accommodation.php');
$cur = Registration::currentSemester();
echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h2>Apply for accommodation</h2><p class="muted">' . ($cur ? 'For ' . e($cur['year_name'] . ' - ' . $cur['name']) . '.' : 'There is no current semester yet.') . ' One application per semester.</p>';
Ui::input('note', 'Note (optional)', '', 'text', array('max' => 300));
echo '<button class="btn btn-primary" type="submit"' . ($cur ? '' : ' disabled') . '>Submit application</button></form>';
echo '<div class="ums-card table-card"><h3 class="card-h">My applications</h3>';
if (!$rows) { echo '<p class="muted pad">No applications yet.</p>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Semester</th><th>Status</th><th>Room</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $room = $r['hostel'] ? e($r['hostel'] . ' - ' . $r['room_no']) . ($r['lstatus'] === 'vacated' ? ' (vacated)' : '') : '-';
        echo '<tr><td data-label="Semester">' . e($r['yname'] . ' ' . $r['sname']) . '</td><td data-label="Status"><span class="badge ' . ($r['status'] === 'allocated' ? 'badge-ok' : ($r['status'] === 'pending' ? 'badge-info' : 'badge-off')) . '">' . e(ucfirst($r['status'])) . '</span>' . ($r['decision_note'] !== '' ? '<br><small class="muted">' . e($r['decision_note']) . '</small>' : '') . '</td><td data-label="Room">' . $room . '</td><td class="actions-col">';
        if ($r['status'] === 'pending') { echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="cancel"><input type="hidden" name="application_id" value="' . (int) $r['id'] . '"><button class="btn btn-light btn-sm" type="submit" data-confirm="Cancel this application?">Cancel</button></form>'; }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
