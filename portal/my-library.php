<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Library;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('library.self');
$stu = Registration::studentForUser((int) $user['id']);
if (!$stu) { View::error(403, 'No student record is linked to your account.'); }
$st = db()->prepare('SELECT l.*, i.title, i.accession FROM library_loans l JOIN library_items i ON i.id = l.item_id WHERE l.student_id = ? ORDER BY (l.returned_on IS NULL) DESC, l.due_on DESC LIMIT 100');
$st->execute(array((int) $stu['id']));
$rows = $st->fetchAll();
$unpaid = Library::unpaidFines((int) $stu['id']);
View::portalHeader('My library', 'portal/my-library.php');
echo '<div class="ums-card"><h2>My library loans</h2><p class="muted">Loans, renewals and returns are handled at the library desk. Fine: ' . Finance::money(Library::finePerDay()) . ' per overdue day.</p>';
if ($unpaid > 0) { echo Ui::alert('warning', 'You have unpaid library fines of <strong>' . Finance::money($unpaid) . '</strong>. You cannot borrow until they are settled.'); }
echo '</div><div class="ums-card table-card">';
if (!$rows) { echo '<div class="empty"><i class="fa-solid fa-book-open" aria-hidden="true"></i><h2>No loans yet</h2></div>'; }
else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Item</th><th>Borrowed</th><th>Due</th><th>Returned</th><th>Fine</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        $od = $r['returned_on'] === null ? Library::overdueDays($r['due_on']) : 0;
        echo '<tr><td data-label="Item"><strong>' . e($r['accession']) . '</strong> ' . e($r['title']) . '</td><td data-label="Borrowed">' . e(Ui::date($r['borrowed_on'])) . '</td><td data-label="Due">' . e(Ui::date($r['due_on'])) . ($od > 0 ? ' <span class="badge badge-warn">overdue</span>' : '') . '</td><td data-label="Returned">' . e(Ui::date($r['returned_on'])) . '</td><td data-label="Fine">' . ($r['fine_status'] === 'none' ? ($od > 0 ? Finance::money($od * Library::finePerDay()) . ' so far' : '-') : Finance::money($r['fine_amount']) . ' (' . e($r['fine_status']) . ')') . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
View::portalFooter();
