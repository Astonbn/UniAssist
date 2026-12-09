<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Ui;

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$pdo = db();
$id = get_int('id');
$st = $pdo->prepare('SELECT i.*, s.student_number, s.id AS sid, u.full_name, p.name AS programme_name FROM invoices i JOIN students s ON s.id = i.student_id JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id WHERE i.id = ?');
$st->execute(array($id));
$inv = $st->fetch();
if (!$inv || !Finance::canSee($uid, (int) $inv['sid'])) { View::error(404, 'That invoice was not found.'); }
$staff = Permission::can('finance.manage', $uid);
if (is_post()) {
    verify_csrf();
    if (!$staff) { View::error(403, 'You do not have permission to cancel invoices.'); }
    list($ok, $msg) = Finance::cancelInvoice($id, post_str('reason', 300), $uid);
    set_flash($ok ? 'success' : 'error', $msg);
    redirect(url('portal/invoice.php?id=' . $id));
}
$lines = $pdo->prepare('SELECT description, amount FROM invoice_lines WHERE invoice_id = ? ORDER BY id'); $lines->execute(array($id));
View::portalHeader('Invoice ' . $inv['invoice_no'], Permission::can('finance.view', $uid) ? 'portal/invoices.php' : 'portal/my-fees.php');
echo '<div class="ums-card print-area">' . View::printHead() . '<div class="row-between"><div><h2>Invoice ' . e($inv['invoice_no']) . ' <span class="badge ' . ($inv['status'] === 'issued' ? 'badge-ok' : 'badge-off') . '">' . e(ucfirst($inv['status'])) . '</span></h2><p class="muted">' . e(Ui::date($inv['created_at'])) . '</p></div><div><button type="button" class="btn btn-light" data-print><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button></div></div>';
echo '<p><strong>' . e($inv['full_name']) . '</strong><br>' . e($inv['student_number']) . ' &middot; ' . e($inv['programme_name']) . '</p><p>' . e($inv['description']) . '</p>';
echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Item</th><th>Amount</th></tr></thead><tbody>';
foreach ($lines->fetchAll() as $l) { echo '<tr><td data-label="Item">' . e($l['description']) . '</td><td data-label="Amount">' . Finance::money($l['amount']) . '</td></tr>'; }
echo '<tr><td><strong>Total</strong></td><td><strong>' . Finance::money($inv['total']) . '</strong></td></tr></tbody></table></div>';
if ($inv['status'] === 'cancelled') { echo Ui::alert('warning', 'Cancelled: ' . e($inv['cancel_reason'])); }
echo View::printFoot() . '</div>';
if ($staff && $inv['status'] === 'issued') {
    echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h3>Cancel this invoice</h3>';
    Ui::input('reason', 'Reason (required)', '', 'text', array('required' => true, 'max' => 300));
    echo '<button class="btn btn-danger-soft" type="submit" data-confirm="Cancel this invoice? Its amount will no longer count towards the student\'s balance.">Cancel invoice</button></form>';
}
View::portalFooter();
