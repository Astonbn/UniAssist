<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Ui;

$user = Auth::requirePermission('finance.manage');
$pdo = db();
if (is_post()) {
    verify_csrf();
    $sem = post_int('semester_id'); $prog = post_int('programme_id');
    $chk = $pdo->prepare('SELECT COUNT(*) FROM semesters WHERE id = ?'); $chk->execute(array($sem));
    if ((int) $chk->fetchColumn() !== 1) { set_flash('error', 'Choose a semester.'); }
    else {
        list($c, $ex, $nf) = Finance::generate($sem, $prog, (int) $user['id']);
        set_flash($c > 0 ? 'success' : 'info', $c . ' invoice(s) created. ' . $ex . ' student(s) already had one. ' . $nf . ' had no fee items defined for their programme and year.');
    }
    redirect(url('portal/invoice-generate.php'));
}
$cur = Registration::currentSemester();
$sems = $pdo->query('SELECT s.id, CONCAT(y.name, " - ", s.name) FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id ORDER BY y.start_date DESC, s.start_date')->fetchAll(PDO::FETCH_KEY_PAIR);
$progs = $pdo->query('SELECT id, name FROM programmes WHERE is_active = 1 ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
View::portalHeader('Generate fee invoices', 'portal/invoices.php');
echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<h2>Generate fee invoices</h2><p class="muted">Creates one fee invoice per active student for the chosen semester from the active fee structures. Students who already have a fee invoice for that semester are skipped, so running this twice is safe.</p>';
Ui::select('semester_id', 'Semester', $sems, $cur ? $cur['id'] : '', array('required' => true));
Ui::select('programme_id', 'Programme', $progs, '', array('blank' => 'All programmes'));
echo '<div class="form-actions"><button class="btn btn-primary" type="submit" data-confirm="Generate invoices now?">Generate invoices</button> <a class="btn btn-light" href="' . e(url('portal/invoices.php')) . '">Back</a></div></form>';
View::portalFooter();
