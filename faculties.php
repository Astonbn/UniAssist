<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;

$pdo = db();
$faculties = $pdo->query('SELECT id, name, description FROM faculties WHERE is_active = 1 ORDER BY name')->fetchAll();
$st = $pdo->prepare('SELECT d.name, (SELECT COUNT(*) FROM programmes p WHERE p.department_id = d.id AND p.is_active = 1) AS n FROM departments d WHERE d.faculty_id = ? AND d.is_active = 1 ORDER BY d.name');
View::publicHeader('Faculties', 'faculties.php');
?>
<section class="page-hero"><?= View::heroPhoto('faculties') ?><div class="wrap"><h1>Faculties and departments</h1><p class="lead">Where our programmes are taught.</p></div></section>
<section class="wrap section">
<?php if (!$faculties): ?><div class="ums-card empty"><p>Faculties will be listed here once they are added.</p></div><?php endif; ?>
<?php foreach ($faculties as $f): $st->execute(array($f['id'])); $deps = $st->fetchAll(); ?>
    <article class="ums-card faculty"><h2><?= e($f['name']) ?></h2><?php if ($f['description'] !== ''): ?><p><?= e($f['description']) ?></p><?php endif; ?>
        <?php if ($deps): ?><ul class="dept-list"><?php foreach ($deps as $d): ?><li><i class="fa-solid fa-sitemap" aria-hidden="true"></i> <?= e($d['name']) ?> <span class="muted">(<?= (int) $d['n'] ?> programme<?= (int) $d['n'] === 1 ? '' : 's' ?>)</span></li><?php endforeach; ?></ul><?php endif; ?>
        <a class="btn btn-light" href="<?= e(url('programmes.php?faculty=' . (int) $f['id'])) ?>">View programmes</a></article>
<?php endforeach; ?>
</section>
<?php View::publicFooter();
