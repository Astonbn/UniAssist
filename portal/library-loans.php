<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Library;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('library.manage');
$uid = (int) $user['id'];
$pdo = db();
if (is_post()) {
    verify_csrf();
    $a = post_str('action', 10);
    if ($a === 'issue') {
        $stu = Finance::findStudentByNumber(post_str('student_number', 30));
        $it = $pdo->prepare('SELECT id FROM library_items WHERE accession = ?'); $it->execute(array(strtoupper(post_str('accession', 30))));
        $iid = $it->fetchColumn();
        if (!$stu) { list($ok, $m) = array(false, 'No student has that number.'); }
        elseif (!$iid) { list($ok, $m) = array(false, 'No item has that accession number.'); }
        else { list($ok, $m) = Library::issue((int) $stu['id'], (int) $iid, $uid); }
    } elseif ($a === 'return') { list($ok, $m) = Library::returnItem(post_int('loan_id'), $uid); }
    elseif ($a === 'renew') { list($ok, $m) = Library::renew(post_int('loan_id'), $uid); }
    elseif ($a === 'fine') { list($ok, $m) = Library::settleFine(post_int('loan_id'), post_str('how', 8), $uid); }
    else { list($ok, $m) = array(false, 'Unknown action.'); }
    set_flash($ok ? 'success' : 'error', $m);
    redirect(url('portal/library-loans.php'));
}
$view = get_str('view', 8);
if (!in_array($view, array('open', 'overdue', 'fines'), true)) { $view = 'open'; }
$cond = array('open' => 'l.returned_on IS NULL', 'overdue' => 'l.returned_on IS NULL AND l.due_on < CURDATE()', 'fines' => "l.fine_status = 'unpaid'");
$st = $pdo->query('SELECT l.*, i.title, i.accession, s.student_number, u.full_name FROM library_loans l JOIN library_items i ON i.id = l.item_id JOIN students s ON s.id = l.student_id JOIN users u ON u.id = s.user_id WHERE ' . $cond[$view] . ' ORDER BY l.due_on LIMIT 200');
$rows = $st->fetchAll();
View::portalHeader('Library loans', 'portal/library-loans.php');
echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<input type="hidden" name="action" value="issue"><h2>Issue an item</h2><p class="muted">Limits: ' . Library::maxLoans() . ' items per student, ' . Library::loanDays() . ' days, ' . Library::maxRenewals() . ' renewal(s), fine ' . Finance::money(Library::finePerDay()) . ' per overdue day (settings can be changed by the administrator).</p>';
Ui::input('student_number', 'Student number', '', 'text', array('required' => true, 'max' => 30));
Ui::input('accession', 'Item accession number', '', 'text', array('required' => true, 'max' => 30));
echo '<button class="btn btn-primary" type="submit">Issue</button></form>';
echo '<div class="ums-toolbar"><a class="btn ' . ($view === 'open' ? 'btn-primary' : 'btn-light') . '" href="?view=open">On loan</a> <a class="btn ' . ($view === 'overdue' ? 'btn-primary' : 'btn-light') . '" href="?view=overdue">Overdue</a> <a class="btn ' . ($view === 'fines' ? 'btn-primary' : 'btn-light') . '" href="?view=fines">Unpaid fines</a></div><div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>Nothing here</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Item</th><th>Student</th><th>Due</th><th>Fine</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $open = $r['returned_on'] === null;
        $od = $open ? Library::overdueDays($r['due_on']) : 0;
        echo '<tr><td data-label="Item"><strong>' . e($r['accession']) . '</strong> ' . e($r['title']) . '</td><td data-label="Student">' . e($r['student_number']) . ' ' . e($r['full_name']) . '</td><td data-label="Due">' . e(Ui::date($r['due_on'])) . ($od > 0 ? ' <span class="badge badge-warn">' . $od . ' day(s) late</span>' : '') . ($r['renewals'] > 0 ? '<br><small class="muted">Renewed ' . (int) $r['renewals'] . 'x</small>' : '') . '</td>';
        echo '<td data-label="Fine">' . ($open ? ($od > 0 ? Finance::money($od * Library::finePerDay()) . ' so far' : '-') : ($r['fine_status'] === 'none' ? '-' : Finance::money($r['fine_amount']) . ' (' . e($r['fine_status']) . ')')) . '</td><td class="actions-col">';
        if ($open) {
            echo '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="loan_id" value="' . (int) $r['id'] . '"><button class="btn btn-primary btn-sm" name="action" value="return" type="submit">Return</button><button class="btn btn-light btn-sm" name="action" value="renew" type="submit">Renew</button></form>';
        } elseif ($r['fine_status'] === 'unpaid') {
            echo '<form method="post" class="inline-form">' . csrf_field() . '<input type="hidden" name="action" value="fine"><input type="hidden" name="loan_id" value="' . (int) $r['id'] . '"><button class="btn btn-primary btn-sm" name="how" value="paid" type="submit">Mark paid</button><button class="btn btn-light btn-sm" name="how" value="waived" type="submit" data-confirm="Waive this fine?">Waive</button></form>';
        }
        echo '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
