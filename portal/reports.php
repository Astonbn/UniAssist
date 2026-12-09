<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Reports;

$user = Auth::requirePermission('reports.view');
$uid = (int) $user['id'];
$avail = Reports::available($uid);
$pdo = db();

// KPI tiles: each is shown only if the user may open the related report
$kpis = array();
if (isset($avail['enrolment'])) {
    $kpis[] = array('Active students', (int) $pdo->query("SELECT COUNT(*) FROM students WHERE status = 'active'")->fetchColumn(), 'fa-user-graduate');
}
if (isset($avail['applications'])) {
    $kpis[] = array('Applications awaiting a decision', (int) $pdo->query("SELECT COUNT(*) FROM applications WHERE status IN ('submitted','under_review','info_requested')")->fetchColumn(), 'fa-file-signature');
}
if (isset($avail['fees_summary'])) {
    $i = (float) $pdo->query("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status = 'issued'")->fetchColumn();
    $p = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'valid'")->fetchColumn();
    $kpis[] = array('Fees collected', Finance::money($p), 'fa-money-bill-wave');
    $kpis[] = array('Fees outstanding', Finance::money(max(0, $i - $p)), 'fa-scale-unbalanced');
}
if (isset($avail['accommodation'])) {
    $r = $pdo->query("SELECT COALESCE(SUM(capacity),0) FROM rooms WHERE is_active = 1")->fetchColumn();
    $o = $pdo->query("SELECT COUNT(*) FROM room_allocations WHERE status = 'active'")->fetchColumn();
    $kpis[] = array('Beds occupied', (int) $o . ' / ' . (int) $r, 'fa-bed');
}
if (isset($avail['library'])) {
    $kpis[] = array('Overdue library loans', (int) $pdo->query('SELECT COUNT(*) FROM library_loans WHERE returned_on IS NULL AND due_on < CURDATE()')->fetchColumn(), 'fa-book');
}
if (isset($avail['requests'])) {
    $kpis[] = array('Open student requests', (int) $pdo->query("SELECT COUNT(*) FROM student_requests WHERE status IN ('submitted','in_progress')")->fetchColumn(), 'fa-inbox');
}

View::portalHeader('Reports & analytics', 'portal/reports.php');
if ($kpis) {
    echo '<div class="stat-grid">';
    foreach ($kpis as $k) {
        echo '<div class="stat ums-card"><span class="stat-icon"><i class="fa-solid ' . e($k[2]) . '" aria-hidden="true"></i></span><span><strong>' . e((string) $k[1]) . '</strong><small>' . e($k[0]) . '</small></span></div>';
    }
    echo '</div>';
}
if (!$avail) {
    echo '<div class="ums-card pad"><p class="muted">No reports are available for your role.</p></div>';
} else {
    $groups = array();
    foreach ($avail as $key => $r) {
        $groups[$r[1]][$key] = $r;
    }
    foreach ($groups as $g => $items) {
        echo '<div class="ums-card table-card"><h3 class="card-h">' . e($g) . '</h3><ul class="report-list">';
        foreach ($items as $key => $r) {
            echo '<li><a href="' . e(url('portal/report.php?r=' . $key)) . '"><strong>' . e($r[0]) . '</strong></a><span class="muted">' . e($r[3]) . '</span></li>';
        }
        echo '</ul></div>';
    }
}
echo '<p class="muted">Reports are computed live from the database. Exports are recorded in the audit log.</p>';
View::portalFooter();
