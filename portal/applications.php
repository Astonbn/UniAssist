<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Ui;

Auth::requirePermission('applications.view');
$pdo = db();
$q = get_str('q', 80);
$status = get_str('status', 20);
$programme = get_int('programme');
$intake = get_int('intake');
$page = Ui::page();
$where = array();
$params = array();
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where[] = '(a.application_no LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like, $like);
}
if (isset(Admissions::STATUSES[$status])) { $where[] = 'a.status = ?'; $params[] = $status; } else { $status = ''; }
if ($programme > 0) { $where[] = 'a.programme_id = ?'; $params[] = $programme; }
if ($intake > 0) { $where[] = 'a.intake_id = ?'; $params[] = $intake; }
$from = ' FROM applications a JOIN applicants ap ON ap.id = a.applicant_id JOIN users u ON u.id = ap.user_id JOIN programmes p ON p.id = a.programme_id JOIN intakes i ON i.id = a.intake_id'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
$c = $pdo->prepare('SELECT COUNT(*)' . $from);
$c->execute($params);
$total = (int) $c->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page = min($page, $pages);
$s = $pdo->prepare('SELECT a.id, a.application_no, a.status, a.submitted_at, a.created_at, u.full_name, u.email, p.name AS programme_name, i.name AS intake_name' . $from
    . ' ORDER BY (a.status = \'submitted\') DESC, a.submitted_at DESC, a.id DESC LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$s->execute($params);
$rows = $s->fetchAll();

$counts = $pdo->query('SELECT status, COUNT(*) n FROM applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
$progOpts = $pdo->query('SELECT id, name FROM programmes ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
$intakeOpts = $pdo->query('SELECT id, name FROM intakes ORDER BY opens_on DESC')->fetchAll(PDO::FETCH_KEY_PAIR);

View::portalHeader('Applications', 'portal/applications.php');
echo '<div class="chip-row">';
foreach (Admissions::STATUSES as $k => $label) {
    if ($k === 'draft' && empty($counts[$k])) { continue; }
    echo '<a class="chip' . ($status === $k ? ' active' : '') . '" href="' . e(url('portal/applications.php?status=' . $k)) . '">' . e($label) . ' <strong>' . (int) (isset($counts[$k]) ? $counts[$k] : 0) . '</strong></a>';
}
echo '</div>';
echo '<form method="get" class="ums-toolbar filter-form" role="search"><input type="search" name="q" value="' . e($q) . '" placeholder="Number, name or e-mail" maxlength="80" aria-label="Search">';
Ui::select('status', 'Status', Admissions::STATUSES, $status, array('blank' => 'Any status'));
Ui::select('programme', 'Programme', $progOpts, $programme, array('blank' => 'Any programme'));
Ui::select('intake', 'Intake', $intakeOpts, $intake, array('blank' => 'Any intake'));
echo '<button class="btn btn-light" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button><a class="btn btn-link" href="' . e(url('portal/applications.php')) . '">Clear</a></form>';
echo '<div class="ums-card table-card">';
if (!$rows) {
    echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No applications found</h2></div>';
} else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Number</th><th>Applicant</th><th>Programme</th><th>Intake</th><th>Submitted</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Number"><strong>' . e($r['application_no']) . '</strong></td><td data-label="Applicant">' . e($r['full_name']) . '<br><small class="muted">' . e($r['email']) . '</small></td><td data-label="Programme">' . e($r['programme_name']) . '</td><td data-label="Intake">' . e($r['intake_name']) . '</td>'
            . '<td data-label="Submitted">' . e(Ui::date($r['submitted_at'])) . '</td><td data-label="Status">' . Admissions::badge($r['status']) . '</td><td class="actions-col"><a class="btn btn-light btn-sm" href="' . e(url('portal/application-review.php?id=' . (int) $r['id'])) . '">Open</a></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
Ui::pager('portal/applications.php', array('q' => $q, 'status' => $status, 'programme' => $programme, 'intake' => $intake), $page, $pages, $total);
View::portalFooter();
