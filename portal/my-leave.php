<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Hr;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('hr.self');
$uid = (int) $user['id'];
$pdo = db();
if (is_post()) {
    verify_csrf();
    if (post_str('action', 10) === 'cancel') { list($ok, $m) = Hr::cancel($uid, post_int('id')); }
    else { list($ok, $m) = Hr::apply($uid, post_int('leave_type_id'), post_str('start_date', 10), post_str('end_date', 10), post_str('reason', 300)); }
    set_flash($ok ? 'success' : 'error', $m);
    redirect(url('portal/my-leave.php'));
}
$year = (int) date('Y');
$bal = Hr::balances($uid, $year);
$types = $pdo->query('SELECT id, name FROM leave_types WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$st = $pdo->prepare('SELECT l.*, t.name AS type_name FROM leave_requests l JOIN leave_types t ON t.id = l.leave_type_id WHERE l.user_id = ? ORDER BY l.id DESC LIMIT 50');
$st->execute(array($uid));
$rows = $st->fetchAll();
View::portalHeader('My leave', 'portal/my-leave.php');
echo '<div class="ums-card table-card"><h3 class="card-h">Leave balance ' . $year . '</h3><div class="table-scroll"><table class="ums-table"><thead><tr><th>Leave type</th><th>Entitled</th><th>Used or pending</th><th>Remaining</th></tr></thead><tbody>';
foreach ($bal as $b) { echo '<tr><td data-label="Leave type">' . e($b['name']) . '</td><td data-label="Entitled">' . (int) $b['entitled'] . '</td><td data-label="Used or pending">' . (int) $b['used'] . '</td><td data-label="Remaining"><strong>' . (int) $b['left'] . '</strong></td></tr>'; }
echo '</tbody></table></div></div>';
echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h2>Apply for leave</h2><p class="muted">Working days are Monday to Friday. Public holidays are not deducted automatically.</p>';
Ui::select('leave_type_id', 'Leave type', $types, '', array('required' => true, 'blank' => 'Choose a type'));
Ui::input('start_date', 'First day', '', 'date', array('required' => true, 'attrs' => 'min="' . date('Y-m-d') . '"'));
Ui::input('end_date', 'Last day', '', 'date', array('required' => true, 'attrs' => 'min="' . date('Y-m-d') . '"'));
Ui::input('reason', 'Reason (optional)', '', 'text', array('max' => 300));
echo '<button class="btn btn-primary" type="submit">Submit request</button></form><div class="ums-card table-card"><h3 class="card-h">My requests</h3>';
if (!$rows) { echo '<p class="muted pad">No leave requests yet.</p>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Leave</th><th>Dates</th><th>Days</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $can = $r['status'] === 'pending' || ($r['status'] === 'approved' && $r['start_date'] > date('Y-m-d'));
        echo '<tr><td data-label="Leave">' . e($r['type_name']) . '</td><td data-label="Dates">' . e(Ui::date($r['start_date']) . ' - ' . Ui::date($r['end_date'])) . '</td><td data-label="Days">' . (int) $r['days'] . '</td><td data-label="Status"><span class="badge ' . ($r['status'] === 'approved' ? 'badge-ok' : ($r['status'] === 'pending' ? 'badge-info' : 'badge-off')) . '">' . e(ucfirst($r['status'])) . '</span>' . ($r['decision_note'] !== '' ? '<br><small class="muted">' . e($r['decision_note']) . '</small>' : '') . '</td><td class="actions-col">';
        if ($can) { echo '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="' . (int) $r['id'] . '"><button class="btn btn-light btn-sm" type="submit" data-confirm="Cancel this leave request?">Cancel</button></form>'; }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
