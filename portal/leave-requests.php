<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Hr;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('hr.manage');
$uid = (int) $user['id'];
$pdo = db();
if (is_post()) {
    verify_csrf();
    $d = post_str('decision', 8);
    if ($d === 'approve' || $d === 'reject') { list($ok, $m) = Hr::decide(post_int('id'), $d === 'approve', post_str('note', 300), $uid); }
    else { list($ok, $m) = array(false, 'Unknown action.'); }
    set_flash($ok ? 'success' : 'error', $m);
    redirect(url('portal/leave-requests.php'));
}
$view = get_str('view', 8) === 'all' ? 'all' : 'pending';
$rows = $pdo->query('SELECT l.*, t.name AS type_name, u.full_name FROM leave_requests l JOIN leave_types t ON t.id = l.leave_type_id JOIN users u ON u.id = l.user_id ' . ($view === 'pending' ? "WHERE l.status = 'pending' " : '') . 'ORDER BY l.id DESC LIMIT 200')->fetchAll();
View::portalHeader('Leave requests', 'portal/leave-requests.php');
echo '<div class="ums-toolbar"><a class="btn ' . ($view === 'pending' ? 'btn-primary' : 'btn-light') . '" href="?view=pending">Pending</a> <a class="btn ' . ($view === 'all' ? 'btn-primary' : 'btn-light') . '" href="?view=all">All</a></div><div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No leave requests</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Staff</th><th>Leave</th><th>Dates</th><th>Days</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Staff">' . e($r['full_name']) . '</td><td data-label="Leave">' . e($r['type_name']) . ($r['reason'] !== '' ? '<br><small class="muted">' . e($r['reason']) . '</small>' : '') . '</td><td data-label="Dates">' . e(Ui::date($r['start_date']) . ' - ' . Ui::date($r['end_date'])) . '</td><td data-label="Days">' . (int) $r['days'] . '</td><td data-label="Status"><span class="badge ' . ($r['status'] === 'approved' ? 'badge-ok' : ($r['status'] === 'pending' ? 'badge-info' : 'badge-off')) . '">' . e(ucfirst($r['status'])) . '</span>' . ($r['decision_note'] !== '' ? '<br><small class="muted">' . e($r['decision_note']) . '</small>' : '') . '</td><td class="actions-col">';
        if ($r['status'] === 'pending' && (int) $r['user_id'] !== $uid) {
            echo '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $r['id'] . '"><input type="text" name="note" maxlength="300" placeholder="Note (required to reject)" aria-label="Decision note"><button class="btn btn-primary btn-sm" name="decision" value="approve" type="submit">Approve</button><button class="btn btn-danger-soft btn-sm" name="decision" value="reject" type="submit">Reject</button></form>';
        } elseif ($r['status'] === 'pending') { echo '<small class="muted">Your own request</small>'; }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
