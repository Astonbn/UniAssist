<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('finance.view');
$pdo = db();
$q = get_str('q', 60);
$status = get_str('status', 10);
$page = Ui::page();
$where = array('1=1');
$params = array();
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where[] = '(i.invoice_no LIKE ? OR s.student_number LIKE ? OR u.full_name LIKE ?)';
    array_push($params, $like, $like, $like);
}
if (in_array($status, array('issued', 'cancelled'), true)) { $where[] = 'i.status = ?'; $params[] = $status; }
$from = ' FROM invoices i JOIN students s ON s.id = i.student_id JOIN users u ON u.id = s.user_id WHERE ' . implode(' AND ', $where);
$c = $pdo->prepare('SELECT COUNT(*)' . $from); $c->execute($params);
$total = (int) $c->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE)); $page = min($page, $pages);
$st = $pdo->prepare('SELECT i.id, i.invoice_no, i.description, i.total, i.status, i.created_at, s.id AS sid, s.student_number, u.full_name' . $from . ' ORDER BY i.id DESC LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$st->execute($params);
View::portalHeader('Invoices', 'portal/invoices.php');
echo '<form method="get" class="ums-toolbar filter-form" role="search"><input type="search" name="q" value="' . e($q) . '" placeholder="Invoice no, student number or name" maxlength="60" aria-label="Search">';
Ui::select('status', 'Status', array('issued' => 'Issued', 'cancelled' => 'Cancelled'), $status, array('blank' => 'All'));
echo '<button class="btn btn-light" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>';
if (Permission::can('finance.manage')) { echo ' <a class="btn btn-primary" href="' . e(url('portal/invoice-generate.php')) . '">Generate fee invoices</a>'; }
echo '</form><div class="ums-card table-card">';
$rows = $st->fetchAll();
if (!$rows) { echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No invoices found</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Invoice</th><th>Student</th><th>Description</th><th>Total</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Invoice"><a href="' . e(url('portal/invoice.php?id=' . (int) $r['id'])) . '">' . e($r['invoice_no']) . '</a><br><small class="muted">' . e(Ui::date($r['created_at'])) . '</small></td><td data-label="Student"><a href="' . e(url('portal/student-account.php?id=' . (int) $r['sid'])) . '">' . e($r['student_number']) . '</a> ' . e($r['full_name']) . '</td><td data-label="Description">' . e($r['description']) . '</td><td data-label="Total">' . Finance::money($r['total']) . '</td><td data-label="Status"><span class="badge ' . ($r['status'] === 'issued' ? 'badge-ok' : 'badge-off') . '">' . e(ucfirst($r['status'])) . '</span></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
Ui::pager('portal/invoices.php', array('q' => $q, 'status' => $status), $page, $pages, $total);
View::portalFooter();
