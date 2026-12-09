<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('finance.manage');
$number = is_post() ? post_str('student_number', 30) : get_str('student_number', 30);
$stu = $number !== '' ? Finance::findStudentByNumber($number) : null;
if (is_post()) {
    verify_csrf();
    if (!$stu) { set_flash('error', 'No student has that number.'); redirect(url('portal/payment-new.php')); }
    list($ok, $msg, $pid) = Finance::recordPayment((int) $stu['id'], post_str('amount', 20), post_str('method', 15), post_str('reference', 80), post_str('paid_on', 10), (int) $user['id']);
    set_flash($ok ? 'success' : 'error', $msg);
    redirect($ok ? url('portal/payment.php?id=' . $pid) : url('portal/payment-new.php?student_number=' . rawurlencode($stu['student_number'])));
}
View::portalHeader('Record payment', 'portal/payments.php');
echo '<form method="get" class="ums-card form-card" novalidate><h2>Record a payment</h2><p class="muted">Payments are entered by finance staff from a cash receipt book, bank slip or cheque. Online payment is not connected (see Integrations).</p>';
Ui::input('student_number', 'Student number', $number, 'text', array('required' => true, 'max' => 30));
echo '<button class="btn btn-light" type="submit">Find student</button></form>';
if ($number !== '' && !$stu) { echo Ui::alert('error', 'No student has that number.'); }
if ($stu) {
    $t = Finance::totals((int) $stu['id']);
    echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<input type="hidden" name="student_number" value="' . e($stu['student_number']) . '"><h3>' . e($stu['full_name']) . ' <small class="muted">' . e($stu['student_number']) . ' &middot; ' . e($stu['programme_name']) . '</small></h3><p>Balance now: <strong>' . Finance::money($t['balance']) . '</strong></p>';
    Ui::input('amount', 'Amount', '', 'number', array('required' => true, 'attrs' => 'min="0.01" step="0.01"'));
    Ui::select('method', 'Method', Finance::METHODS, 'cash', array('required' => true));
    Ui::input('reference', 'Bank slip / cheque number', '', 'text', array('max' => 80, 'help' => 'Required for bank deposits and cheques.'));
    Ui::input('paid_on', 'Date paid', date('Y-m-d'), 'date', array('required' => true, 'attrs' => 'max="' . date('Y-m-d') . '"'));
    echo '<button class="btn btn-primary" type="submit">Record payment</button></form>';
}
View::portalFooter();
