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
$st = $pdo->prepare('SELECT p.*, s.student_number, s.id AS sid, u.full_name, rb.full_name AS recorder FROM payments p JOIN students s ON s.id = p.student_id JOIN users u ON u.id = s.user_id LEFT JOIN users rb ON rb.id = p.recorded_by WHERE p.id = ?');
$st->execute(array($id));
$p = $st->fetch();
if (!$p || !Finance::canSee($uid, (int) $p['sid'])) { View::error(404, 'That receipt was not found.'); }
$staff = Permission::can('finance.manage', $uid);
if (is_post()) {
    verify_csrf();
    if (!$staff) { View::error(403, 'You do not have permission to reverse payments.'); }
    list($ok, $msg) = Finance::reversePayment($id, post_str('reason', 300), $uid);
    set_flash($ok ? 'success' : 'error', $msg);
    redirect(url('portal/payment.php?id=' . $id));
}
View::portalHeader('Receipt ' . $p['receipt_no'], Permission::can('finance.view', $uid) ? 'portal/payments.php' : 'portal/my-fees.php');
echo '<div class="ums-card print-area">' . View::printHead() . '<div class="row-between"><div><h2>Receipt ' . e($p['receipt_no']) . ' <span class="badge ' . ($p['status'] === 'valid' ? 'badge-ok' : 'badge-off') . '">' . e($p['status'] === 'valid' ? 'Valid' : 'Reversed') . '</span></h2></div><div><button type="button" class="btn btn-light" data-print><i class="fa-solid fa-print" aria-hidden="true"></i> Print</button></div></div><dl class="kv">';
$kv = array('Student' => $p['full_name'] . ' (' . $p['student_number'] . ')', 'Amount' => null, 'Method' => Finance::METHODS[$p['method']], 'Reference' => $p['reference'] !== '' ? $p['reference'] : '-', 'Date paid' => Ui::date($p['paid_on']), 'Received by' => $p['recorder'] ?: '-');
foreach ($kv as $k => $v) { echo '<dt>' . e($k) . '</dt><dd>' . ($v === null ? '<strong>' . Finance::money($p['amount']) . '</strong>' : e($v)) . '</dd>'; }
echo '</dl>';
if ($p['status'] === 'reversed') { echo Ui::alert('warning', 'Reversed: ' . e($p['reversed_reason'])); }
echo View::printFoot() . '</div>';
if ($staff && $p['status'] === 'valid') {
    echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h3>Reverse this payment</h3>';
    Ui::input('reason', 'Reason (required)', '', 'text', array('required' => true, 'max' => 300));
    echo '<button class="btn btn-danger-soft" type="submit" data-confirm="Reverse this payment? It will stop counting towards the balance.">Reverse payment</button></form>';
}
View::portalFooter();
