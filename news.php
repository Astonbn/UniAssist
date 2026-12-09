<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Crud;
use UniAssist\Core\Notice;
use UniAssist\Core\View;

$page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$per = 8;
$total = Notice::publicCount();
$pages = max(1, (int) ceil($total / $per));
$page = min($page, $pages);
$items = Notice::publicNews($per, ($page - 1) * $per);
View::publicHeader('News', 'news.php');
?>
<section class="page-hero"><?= View::heroPhoto('news') ?><div class="wrap"><h1>News and announcements</h1><p class="lead">The latest from the university.</p></div></section>
<section class="wrap section narrow-text">
<?php if (!$items): ?><div class="ums-card empty"><i class="fa-regular fa-newspaper" aria-hidden="true"></i><h2>No news yet</h2></div><?php endif; ?>
<?php foreach ($items as $a): ?><article class="ums-card notice"><header><span class="badge badge-info"><?= e(Notice::CATEGORIES[$a['category']]) ?></span><span class="muted"><?= e(date('j M Y', strtotime($a['published_at']))) ?></span></header><h2><?= e($a['title']) ?></h2><p><?= nl2br(e($a['body'])) ?></p></article><?php endforeach; ?>
<?php Crud::pager('news.php', '', $page, $pages, $total); ?>
</section>
<?php View::publicFooter();
