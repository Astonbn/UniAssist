<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;

$rows = db()->query('SELECT event_name, event_description, event_date, academic_year FROM academic_calendar ORDER BY event_date')->fetchAll();
$byYear = array();
foreach ($rows as $r) {
    $byYear[$r['academic_year']][] = $r;
}
krsort($byYear);
$today = date('Y-m-d');
View::publicHeader('Academic calendar', 'calendar.php');
?>
<section class="page-hero"><div class="wrap"><h1>Academic calendar</h1><p class="lead">Key dates for the academic year. Always confirm important deadlines with the registry.</p></div></section>
<section class="wrap section">
<?php if (!$byYear): ?><div class="ums-card empty"><i class="fa-regular fa-calendar" aria-hidden="true"></i><h2>No dates published yet</h2></div><?php endif; ?>
<?php foreach ($byYear as $year => $events): ?>
    <div class="ums-card"><h2>Academic year <?= e($year) ?></h2><ul class="timeline">
    <?php foreach ($events as $ev): $past = $ev['event_date'] < $today; ?>
        <li class="<?= $past ? 'past' : '' ?>"><time datetime="<?= e($ev['event_date']) ?>"><span><?= e(date('j', strtotime($ev['event_date']))) ?></span><?= e(date('M Y', strtotime($ev['event_date']))) ?></time>
            <div><strong><?= e($ev['event_name']) ?></strong><?php if ($ev['event_description'] !== ''): ?><p class="muted"><?= e($ev['event_description']) ?></p><?php endif; ?></div></li>
    <?php endforeach; ?></ul></div>
<?php endforeach; ?>
</section>
<?php View::publicFooter();
