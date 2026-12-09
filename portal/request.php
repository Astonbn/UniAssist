<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Requests;
use UniAssist\Modules\Ui;

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$pdo = db();
$id = get_int('id');
$st = $pdo->prepare('SELECT r.*, t.name AS type_name, s.student_number, s.user_id AS owner_id, u.full_name FROM student_requests r JOIN request_types t ON t.id = r.type_id JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id WHERE r.id = ?');
$st->execute(array($id));
$r = $st->fetch();
$staff = Permission::can('requests.manage', $uid);
$owner = $r && (int) $r['owner_id'] === $uid && Permission::can('requests.self', $uid);
if (!$r || (!$staff && !$owner)) { View::error(404, 'That request was not found.'); }
if (is_post()) {
    verify_csrf();
    $a = post_str('action', 10);
    if ($a === 'cancel' && $owner) { list($ok, $m) = Requests::cancel((int) $r['student_id'], $id); }
    elseif ($a === 'reply' && ($owner || $staff)) {
        if ($owner && !$staff && in_array($r['status'], array('rejected', 'completed', 'cancelled'), true)) { list($ok, $m) = array(false, 'This request is closed.'); }
        else { list($ok, $m) = Requests::comment($id, $uid, post_str('body', 1000), $staff && post_int('internal') === 1); }
    }
    elseif ($a === 'status' && $staff) { list($ok, $m) = Requests::setStatus($id, post_str('to', 12), post_str('note', 500), $uid); }
    else { Audit::log('access.denied', 'student_request', (string) $id, 'action ' . $a); View::error(403, 'You cannot do that.'); }
    set_flash($ok ? 'success' : 'error', $m);
    redirect(url('portal/request.php?id=' . $id));
}
$cm = $pdo->prepare('SELECT c.body, c.is_internal, c.created_at, u.full_name FROM request_comments c LEFT JOIN users u ON u.id = c.user_id WHERE c.request_id = ?' . ($staff ? '' : ' AND c.is_internal = 0') . ' ORDER BY c.id');
$cm->execute(array($id));
View::portalHeader('Request ' . $r['request_no'], $staff ? 'portal/requests.php' : 'portal/my-requests.php');
echo '<div class="ums-card"><h2>' . e($r['subject']) . ' ' . Requests::badge($r['status']) . '</h2><p class="muted">' . e($r['request_no'] . ' - ' . $r['type_name'] . ' - ' . $r['student_number'] . ' ' . $r['full_name'] . ' - ' . Ui::datetime($r['created_at'])) . '</p><p>' . nl2br(e($r['details'])) . '</p>';
if ($r['resolution_note'] !== '') { echo Ui::alert('info', '<strong>Outcome note:</strong> ' . e($r['resolution_note'])); }
echo '</div><div class="ums-card"><h3>Conversation</h3>';
$rows = $cm->fetchAll();
if (!$rows) { echo '<p class="muted">No comments yet.</p>'; }
foreach ($rows as $c) { echo '<article class="mini-notice"><strong>' . e($c['full_name'] ?: 'User') . '</strong>' . ((int) $c['is_internal'] === 1 ? ' <span class="badge badge-warn">Internal note</span>' : '') . ' <span class="muted">' . e(Ui::datetime($c['created_at'])) . '</span><p>' . nl2br(e($c['body'])) . '</p></article>'; }
echo '</div>';
$closed = in_array($r['status'], array('rejected', 'completed', 'cancelled'), true);
if (!$closed || $staff) {
    echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<input type="hidden" name="action" value="reply"><h3>Add a comment</h3>';
    Ui::textarea('body', 'Comment', '', array('required' => true, 'max' => 1000, 'rows' => 3));
    if ($staff) { echo '<label class="check"><input type="checkbox" name="internal" value="1"> Internal note (the student will not see it)</label>'; }
    echo '<button class="btn btn-primary" type="submit">Post</button></form>';
}
if ($staff && isset(Requests::NEXT[$r['status']])) {
    $opts = array();
    foreach (Requests::NEXT[$r['status']] as $n) { $opts[$n] = Requests::STATUS[$n]; }
    echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<input type="hidden" name="action" value="status"><h3>Update status</h3>';
    Ui::select('to', 'New status', $opts, '', array('required' => true));
    Ui::input('note', 'Outcome note (shown to the student; required to reject)', '', 'text', array('max' => 500));
    echo '<button class="btn btn-primary" type="submit">Update</button></form>';
}
if ($owner && $r['status'] === 'submitted') {
    echo '<form method="post" class="ums-card">' . csrf_field() . '<input type="hidden" name="action" value="cancel"><button class="btn btn-danger-soft" type="submit" data-confirm="Cancel this request?">Cancel request</button></form>';
}
View::portalFooter();
