<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Ui;

Auth::requirePermission('finance.view');
$id = get_int('id');
$st = db()->prepare('SELECT s.id, s.student_number, u.full_name, p.name AS programme_name FROM students s JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id WHERE s.id = ?');
$st->execute(array($id));
$s = $st->fetch();
if (!$s) { View::error(404, 'That student was not found.'); }
$t = Finance::totals($id);
View::portalHeader('Account ' . $s['student_number'], 'portal/invoices.php');
echo '<div class="ums-card"><div class="row-between"><div><h2>' . e($s['full_name']) . '</h2><p class="muted">' . e($s['student_number']) . ' &middot; ' . e($s['programme_name']) . '</p></div><div>';
if (Permission::can('finance.manage')) { echo '<a class="btn btn-primary" href="' . e(url('portal/payment-new.php?student_number=' . rawurlencode($s['student_number']))) . '">Record payment</a> '; }
echo '<button type="button" class="btn btn-light" data-print>Print</button></div></div><p>Invoiced <strong>' . Finance::money($t['invoiced']) . '</strong> &middot; Paid <strong>' . Finance::money($t['paid']) . '</strong> &middot; Balance <strong>' . Finance::money($t['balance']) . '</strong></p></div>';
$rows = Finance::ledger($id);
echo '<div class="ums-card table-card print-area">';
if (!$rows) { echo '<div class="empty"><h2>No transactions yet</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Date</th><th>Reference</th><th>Details</th><th>Charge</th><th>Payment</th><th>Balance</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Date">' . e(Ui::date($r['at'])) . '</td><td data-label="Reference">' . e($r['ref']) . '</td><td data-label="Details">' . e($r['text']) . '</td><td data-label="Charge">' . ($r['debit'] > 0 ? Finance::money($r['debit']) : '') . '</td><td data-label="Payment">' . ($r['credit'] > 0 ? Finance::money($r['credit']) : '') . '</td><td data-label="Balance">' . Finance::money($r['balance']) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
