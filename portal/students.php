<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Ui;

Auth::requirePermission('students.view');
$pdo = db();
$statuses = array('active' => 'Active', 'suspended' => 'Suspended', 'deferred' => 'Deferred', 'withdrawn' => 'Withdrawn', 'graduated' => 'Graduated');
$q = get_str('q', 80);
$status = get_str('status', 12);
$programme = get_int('programme');
$page = Ui::page();
$where = array();
$params = array();
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where[] = '(s.student_number LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)';
    array_push($params, $like, $like, $like);
}
if (isset($statuses[$status])) { $where[] = 's.status = ?'; $params[] = $status; } else { $status = ''; }
if ($programme > 0) { $where[] = 's.programme_id = ?'; $params[] = $programme; }
$from = ' FROM students s JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id' . ($where ? ' WHERE ' . implode(' AND ', $where) : '');
$c = $pdo->prepare('SELECT COUNT(*)' . $from);
$c->execute($params);
$total = (int) $c->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page = min($page, $pages);
$st = $pdo->prepare('SELECT s.id, s.student_number, s.status, s.year_of_study, u.full_name, u.email, p.name AS programme_name' . $from . ' ORDER BY s.student_number LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$st->execute($params);
$rows = $st->fetchAll();
$progOpts = $pdo->query('SELECT id, name FROM programmes ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);

View::portalHeader('Students', 'portal/students.php');
echo '<form method="get" class="ums-toolbar filter-form" role="search"><input type="search" name="q" value="' . e($q) . '" placeholder="Student number, name or e-mail" maxlength="80" aria-label="Search">';
Ui::select('status', 'Status', $statuses, $status, array('blank' => 'Any status'));
Ui::select('programme', 'Programme', $progOpts, $programme, array('blank' => 'Any programme'));
echo '<button class="btn btn-light" type="submit"><i class="fa-solid fa-filter" aria-hidden="true"></i> Filter</button><a class="btn btn-link" href="' . e(url('portal/students.php')) . '">Clear</a></form>';
echo '<div class="ums-card table-card">';
if (!$rows) {
    echo '<div class="empty"><i class="fa-solid fa-user-graduate" aria-hidden="true"></i><h2>No students found</h2><p>Students appear here when accepted applicants are enrolled.</p></div>';
} else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Student no.</th><th>Name</th><th>Programme</th><th>Year</th><th>Status</th><th></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Student no."><strong>' . e($r['student_number']) . '</strong></td><td data-label="Name">' . e($r['full_name']) . '<br><small class="muted">' . e($r['email']) . '</small></td><td data-label="Programme">' . e($r['programme_name']) . '</td><td data-label="Year">' . (int) $r['year_of_study'] . '</td>'
            . '<td data-label="Status"><span class="badge ' . ($r['status'] === 'active' ? 'badge-ok' : 'badge-warn') . '">' . e($statuses[$r['status']]) . '</span></td><td class="actions-col"><a class="btn btn-light btn-sm" href="' . e(url('portal/student.php?id=' . (int) $r['id'])) . '">Open</a></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
Ui::pager('portal/students.php', array('q' => $q, 'status' => $status, 'programme' => $programme), $page, $pages, $total);
View::portalFooter();
