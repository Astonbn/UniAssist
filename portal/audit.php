<?php
/** Portal > Audit log (read only). */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Crud;
use UniAssist\Core\View;

Auth::requirePermission('audit.view');
$pdo = db();
$self = 'portal/audit.php';
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 80)) : '';
$page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$where = '';
$params = array();
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where = ' WHERE (a.action LIKE ? OR a.entity LIKE ? OR a.details LIKE ? OR u.username LIKE ?)';
    $params = array($like, $like, $like, $like);
}
$cnt = $pdo->prepare('SELECT COUNT(*) FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id' . $where);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page = min($page, $pages);
$st = $pdo->prepare('SELECT a.created_at, a.action, a.entity, a.entity_id, a.details, a.ip_address, u.username FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id' . $where . ' ORDER BY a.id DESC LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$st->execute($params);
$rows = $st->fetchAll();

View::portalHeader('Audit log', $self);
echo '<div class="ums-toolbar"><form method="get" class="search-form" role="search"><label class="sr-only" for="q">Search</label><input type="search" id="q" name="q" value="' . e($q) . '" placeholder="Search action, user or details..." maxlength="80"><button class="btn btn-light" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>' . ($q !== '' ? '<a class="btn btn-link" href="' . e(url($self)) . '">Clear</a>' : '') . '</form></div>';
echo '<div class="ums-card table-card">';
if (!$rows) {
    echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No entries</h2></div>';
} else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Details</th><th>IP address</th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="When">' . e(date('j M Y, H:i:s', strtotime($r['created_at']))) . '</td><td data-label="User">' . ($r['username'] !== null ? e($r['username']) : '<span class="muted">-</span>') . '</td><td data-label="Action"><code>' . e($r['action']) . '</code></td>';
        echo '<td data-label="Record">' . e(trim($r['entity'] . ' ' . $r['entity_id'])) . '</td><td data-label="Details">' . e($r['details']) . '</td><td data-label="IP address">' . e($r['ip_address']) . '</td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
Crud::pager($self, $q, $page, $pages, $total);
View::portalFooter();
