<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Requests;
use UniAssist\Modules\Ui;

Auth::requirePermission('requests.manage');
$pdo = db();
$status = get_str('status', 12);
$q = get_str('q', 60);
$page = Ui::page();
$where = array('1=1'); $params = array();
if (isset(Requests::STATUS[$status])) { $where[] = 'r.status = ?'; $params[] = $status; }
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where[] = '(r.request_no LIKE ? OR r.subject LIKE ? OR s.student_number LIKE ? OR u.full_name LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$from = ' FROM student_requests r JOIN request_types t ON t.id = r.type_id JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id WHERE ' . implode(' AND ', $where);
$c = $pdo->prepare('SELECT COUNT(*)' . $from); $c->execute($params);
$total = (int) $c->fetchColumn(); $pages = max(1, (int) ceil($total / PAGE_SIZE)); $page = min($page, $pages);
$st = $pdo->prepare('SELECT r.id, r.request_no, r.subject, r.status, r.created_at, t.name AS type_name, s.student_number, u.full_name' . $from . " ORDER BY FIELD(r.status,'submitted','in_progress','approved','rejected','completed','cancelled'), r.id DESC LIMIT " . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$st->execute($params); $rows = $st->fetchAll();
View::portalHeader('Student requests', 'portal/requests.php');
echo '<form method="get" class="ums-toolbar filter-form" role="search"><input type="search" name="q" value="' . e($q) . '" placeholder="Request no, subject, student" maxlength="60" aria-label="Search">';
Ui::select('status', 'Status', Requests::STATUS, $status, array('blank' => 'All'));
echo '<button class="btn btn-light" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button></form><div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No requests found</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Request</th><th>Student</th><th>Type</th><th>Submitted</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr><td data-label="Request"><a href="' . e(url('portal/request.php?id=' . (int) $r['id'])) . '">' . e($r['request_no']) . '</a> ' . e($r['subject']) . '</td><td data-label="Student">' . e($r['student_number']) . ' ' . e($r['full_name']) . '</td><td data-label="Type">' . e($r['type_name']) . '</td><td data-label="Submitted">' . e(Ui::date($r['created_at'])) . '</td><td data-label="Status">' . Requests::badge($r['status']) . '</td></tr>'; }
    echo '</tbody></table></div>';
}
echo '</div>';
Ui::pager('portal/requests.php', array('q' => $q, 'status' => $status), $page, $pages, $total);
View::portalFooter();
