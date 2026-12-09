<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Accommodation;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('accommodation.manage');
$uid = (int) $user['id'];
$pdo = db();
if (is_post()) {
    verify_csrf();
    $a = post_str('action', 10);
    if ($a === 'allocate') { list($ok, $m) = Accommodation::allocate(post_int('application_id'), post_int('room_id'), $uid); }
    elseif ($a === 'reject') { list($ok, $m) = Accommodation::reject(post_int('application_id'), post_str('note', 300), $uid); }
    elseif ($a === 'vacate') { list($ok, $m) = Accommodation::vacate(post_int('allocation_id'), $uid); }
    else { list($ok, $m) = array(false, 'Unknown action.'); }
    set_flash($ok ? 'success' : 'error', $m);
    redirect(url('portal/accommodation.php'));
}
$cur = Registration::currentSemester();
$semId = $cur ? (int) $cur['id'] : 0;
$rooms = $pdo->query("SELECT r.id, CONCAT(h.name, ' - room ', r.room_no, ' (', h.gender, ', ', (r.capacity - (SELECT COUNT(*) FROM room_allocations a WHERE a.room_id = r.id AND a.status = 'active')), ' free)') AS label
    FROM rooms r JOIN hostels h ON h.id = r.hostel_id WHERE r.is_active = 1 AND h.is_active = 1 AND r.capacity > (SELECT COUNT(*) FROM room_allocations a WHERE a.room_id = r.id AND a.status = 'active') ORDER BY h.name, r.room_no")->fetchAll(PDO::FETCH_KEY_PAIR);
$pend = $pdo->prepare("SELECT a.id, a.note, a.created_at, s.student_number, s.gender, u.full_name FROM accommodation_applications a JOIN students s ON s.id = a.student_id JOIN users u ON u.id = s.user_id WHERE a.status = 'pending' ORDER BY a.created_at");
$pend->execute();
$act = $pdo->prepare("SELECT l.id, s.student_number, u.full_name, h.name AS hostel, r.room_no, l.allocated_at FROM room_allocations l JOIN students s ON s.id = l.student_id JOIN users u ON u.id = s.user_id JOIN rooms r ON r.id = l.room_id JOIN hostels h ON h.id = r.hostel_id WHERE l.status = 'active' ORDER BY h.name, r.room_no, s.student_number");
$act->execute();
View::portalHeader('Accommodation', 'portal/accommodation.php');
echo '<div class="ums-card"><h2>Pending applications</h2><p class="muted">Allocation checks room capacity and the hostel\'s gender rule. If the room has a fee, an invoice is issued to the student automatically.</p></div>';
$rows = $pend->fetchAll();
echo '<div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No pending applications</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Student</th><th>Note</th><th>Applied</th><th>Decision</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Student"><strong>' . e($r['student_number']) . '</strong> ' . e($r['full_name']) . '<br><small class="muted">' . e(ucfirst($r['gender'])) . '</small></td><td data-label="Note">' . e($r['note'] ?: '-') . '</td><td data-label="Applied">' . e(Ui::date($r['created_at'])) . '</td><td data-label="Decision">';
        echo '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="application_id" value="' . (int) $r['id'] . '"><input type="hidden" name="action" value="allocate">';
        Ui::select('room_id', 'Room', $rooms, '', array('required' => true, 'blank' => 'Choose a room'));
        echo '<button class="btn btn-primary btn-sm" type="submit">Allocate</button></form>';
        echo '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="application_id" value="' . (int) $r['id'] . '"><input type="hidden" name="action" value="reject"><input type="text" name="note" placeholder="Reason to reject" maxlength="300" required aria-label="Reason to reject"><button class="btn btn-danger-soft btn-sm" type="submit">Reject</button></form></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div><div class="ums-card table-card"><h3 class="card-h">Current allocations</h3>';
$rows = $act->fetchAll();
if (!$rows) { echo '<p class="muted pad">No active allocations.</p>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Student</th><th>Room</th><th>Since</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Student"><strong>' . e($r['student_number']) . '</strong> ' . e($r['full_name']) . '</td><td data-label="Room">' . e($r['hostel'] . ' - ' . $r['room_no']) . '</td><td data-label="Since">' . e(Ui::date($r['allocated_at'])) . '</td><td class="actions-col"><form method="post">' . csrf_field() . '<input type="hidden" name="action" value="vacate"><input type="hidden" name="allocation_id" value="' . (int) $r['id'] . '"><button class="btn btn-light btn-sm" type="submit" data-confirm="Mark this room as vacated?">Vacate</button></form></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
