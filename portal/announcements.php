<?php
/** Portal > Announcements visible to the signed-in user. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Crud;
use UniAssist\Core\Notice;
use UniAssist\Core\View;

$user = Auth::requireLogin();
$page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$per = 8;
$total = Notice::countForUser((int) $user['id']);
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$items = Notice::forUser((int) $user['id'], $per, ($page - 1) * $per);

View::portalHeader('Announcements', 'portal/announcements.php');
if (!$items) {
    echo '<div class="ums-card empty"><i class="fa-regular fa-bell" aria-hidden="true"></i><h2>No announcements yet</h2><p>New notices from the university will appear here.</p></div>';
}
foreach ($items as $a) {
    echo '<article class="ums-card notice"><header><span class="badge badge-info">' . e(Notice::CATEGORIES[$a['category']]) . '</span><span class="muted">' . e(date('j M Y, H:i', strtotime($a['published_at']))) . ' &middot; ' . e(Notice::target($a)) . '</span></header>';
    echo '<h2>' . e($a['title']) . '</h2><p>' . nl2br(e($a['body'])) . '</p></article>';
}
Crud::pager('portal/announcements.php', '', $page, $pages, $total);
View::portalFooter();
