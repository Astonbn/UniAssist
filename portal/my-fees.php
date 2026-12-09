<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('finance.self');
$stu = Registration::studentForUser((int) $user['id']);
if (!$stu) { View::error(403, 'No student record is linked to your account.'); }
$sid = (int) $stu['id'];
$t = Finance::totals($sid);
$pdo = db();
$inv = $pdo->prepare('SELECT id, invoice_no, description, total, status, created_at FROM invoices WHERE student_id = ? ORDER BY id DESC'); $inv->execute(array($sid));
$pay = $pdo->prepare('SELECT id, receipt_no, amount, method, paid_on, status FROM payments WHERE student_id = ? ORDER BY id DESC'); $pay->execute(array($sid));
View::portalHeader('My fees', 'portal/my-fees.php');
echo '<div class="stat-grid"><div class="stat ums-card"><span><strong>' . Finance::money($t['invoiced']) . '</strong><small>Invoiced</small></span></div><div class="stat ums-card"><span><strong>' . Finance::money($t['paid']) . '</strong><small>Paid</small></span></div><div class="stat ums-card"><span><strong>' . Finance::money($t['balance']) . '</strong><small>' . ($t['balance'] < 0 ? 'Credit' : 'Balance due') . '</small></span></div></div>';
echo '<p class="muted">Payments are recorded by the finance office after you pay (cash, bank deposit or cheque). Online payment is not available yet.</p>';
echo '<div class="ums-card table-card"><h3 class="card-h">Invoices</h3>';
$rows = $inv->fetchAll();
if (!$rows) { echo '<p class="muted pad">No invoices yet.</p>'; } else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Invoice</th><th>Description</th><th>Total</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr><td data-label="Invoice"><a href="' . e(url('portal/invoice.php?id=' . (int) $r['id'])) . '">' . e($r['invoice_no']) . '</a></td><td data-label="Description">' . e($r['description']) . '</td><td data-label="Total">' . Finance::money($r['total']) . '</td><td data-label="Status">' . e(ucfirst($r['status'])) . '</td></tr>'; }
    echo '</tbody></table></div>';
}
echo '</div><div class="ums-card table-card"><h3 class="card-h">Payments and receipts</h3>';
$rows = $pay->fetchAll();
if (!$rows) { echo '<p class="muted pad">No payments recorded yet.</p>'; } else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Receipt</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $r) { echo '<tr><td data-label="Receipt"><a href="' . e(url('portal/payment.php?id=' . (int) $r['id'])) . '">' . e($r['receipt_no']) . '</a></td><td data-label="Date">' . e(Ui::date($r['paid_on'])) . '</td><td data-label="Method">' . e(Finance::METHODS[$r['method']]) . '</td><td data-label="Amount">' . Finance::money($r['amount']) . '</td><td data-label="Status">' . e($r['status'] === 'valid' ? 'Valid' : 'Reversed') . '</td></tr>'; }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
