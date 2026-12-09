<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Requests;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('requests.self');
$stu = Registration::studentForUser((int) $user['id']);
if (!$stu) { View::error(403, 'No student record is linked to your account.'); }
$sid = (int) $stu['id'];
$pdo = db();
if (is_post()) {
    verify_csrf();
    list($ok, $m) = Requests::submit($sid, post_int('type_id'), post_str('subject', 160), post_str('details', 3000));
    set_flash($ok ? 'success' : 'error', $m);
    redirect(url('portal/my-requests.php'));
}
$types = $pdo->query('SELECT id, name FROM request_types WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$st = $pdo->prepare('SELECT r.id, r.request_no, r.subject, r.status, r.created_at, t.name AS type_name FROM student_requests r JOIN request_types t ON t.id = r.type_id WHERE r.student_id = ? ORDER BY r.id DESC');
$st->execute(array($sid));
$rows = $st->fetchAll();
View::portalHeader('My requests', 'portal/my-requests.php');
echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h2>New request</h2>';
Ui::select('type_id', 'Request type', $types, '', array('required' => true, 'blank' => 'Choose a type'));
Ui::input('subject', 'Subject', '', 'text', array('required' => true, 'max' => 160));
Ui::textarea('details', 'Details', '', array('required' => true, 'max' => 3000));
echo '<button class="btn btn-primary" type="submit">Submit request</button></form><div class="ums-card table-card"><h3 class="card-h">My requests</h3>';
if (!$rows) { echo '<p class="muted pad">You have not made any requests.</p>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Request</th><th>Type</th><th>Submitted</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr><td data-label="Request"><a href="' . e(url('portal/request.php?id=' . (int) $r['id'])) . '">' . e($r['request_no']) . '</a> ' . e($r['subject']) . '</td><td data-label="Type">' . e($r['type_name']) . '</td><td data-label="Submitted">' . e(Ui::date($r['created_at'])) . '</td><td data-label="Status">' . Requests::badge($r['status']) . '</td></tr>'; }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
