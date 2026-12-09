<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Ui;

Auth::requirePermission('finance.view');
$pdo = db();
$q = get_str('q', 60);
$page = Ui::page();
$where = array('1=1'); $params = array();
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where[] = '(p.receipt_no LIKE ? OR p.reference LIKE ? OR s.student_number LIKE ? OR u.full_name LIKE ?)';
    array_push($params, $like, $like, $like, $like);
}
$from = ' FROM payments p JOIN students s ON s.id = p.student_id JOIN users u ON u.id = s.user_id WHERE ' . implode(' AND ', $where);
$c = $pdo->prepare('SELECT COUNT(*)' . $from); $c->execute($params);
$total = (int) $c->fetchColumn(); $pages = max(1, (int) ceil($total / PAGE_SIZE)); $page = min($page, $pages);
$st = $pdo->prepare('SELECT p.id, p.receipt_no, p.amount, p.method, p.reference, p.paid_on, p.status, s.id AS sid, s.student_number, u.full_name' . $from . ' ORDER BY p.id DESC LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$st->execute($params); $rows = $st->fetchAll();
View::portalHeader('Payments', 'portal/payments.php');
echo '<form method="get" class="ums-toolbar filter-form" role="search"><input type="search" name="q" value="' . e($q) . '" placeholder="Receipt, reference, student number or name" maxlength="60" aria-label="Search"><button class="btn btn-light" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button>';
if (Permission::can('finance.manage')) { echo ' <a class="btn btn-primary" href="' . e(url('portal/payment-new.php')) . '">Record payment</a>'; }
echo '</form><div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No payments found</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Receipt</th><th>Student</th><th>Amount</th><th>Method</th><th>Date</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Receipt"><a href="' . e(url('portal/payment.php?id=' . (int) $r['id'])) . '">' . e($r['receipt_no']) . '</a></td><td data-label="Student"><a href="' . e(url('portal/student-account.php?id=' . (int) $r['sid'])) . '">' . e($r['student_number']) . '</a> ' . e($r['full_name']) . '</td><td data-label="Amount">' . Finance::money($r['amount']) . '</td><td data-label="Method">' . e(Finance::METHODS[$r['method']]) . ($r['reference'] !== '' ? '<br><small class="muted">' . e($r['reference']) . '</small>' : '') . '</td><td data-label="Date">' . e(Ui::date($r['paid_on'])) . '</td><td data-label="Status"><span class="badge ' . ($r['status'] === 'valid' ? 'badge-ok' : 'badge-off') . '">' . e(ucfirst($r['status'])) . '</span></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
Ui::pager('portal/payments.php', array('q' => $q), $page, $pages, $total);
View::portalFooter();
