<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;

$pdo = db();
$levels = array('certificate' => 'Certificate', 'diploma' => 'Diploma', 'bachelor' => 'Bachelor', 'postgraduate_diploma' => 'Postgraduate diploma', 'masters' => 'Masters', 'doctorate' => 'Doctorate');
$rows = $pdo->query("SELECT p.name, p.level, p.entry_requirements FROM programmes p JOIN departments d ON d.id = p.department_id WHERE p.is_active = 1 AND d.is_active = 1 AND p.entry_requirements <> '' ORDER BY p.name")->fetchAll();
View::publicHeader('Admissions', 'admissions.php');
?>
<section class="page-hero"><?= View::heroPhoto('admissions') ?><div class="wrap"><h1>Admission requirements</h1><p class="lead">What you need to study with us.</p></div></section>
<section class="wrap section narrow-text">
    <?php $open = \UniAssist\Modules\Admissions::openIntakes(); ?>
    <div class="ums-card"><h2>Apply online</h2>
    <?php if ($open): ?><p>Applications are open: <?php foreach ($open as $i): ?><strong><?= e($i['name']) ?></strong> (closes <?= e(date('j M Y', strtotime($i['closes_on']))) ?>) <?php endforeach; ?></p>
    <a class="btn btn-primary" href="<?= e(url('apply.php')) ?>"><i class="fa-solid fa-file-signature" aria-hidden="true"></i> Apply now</a>
    <?php else: ?><p>No admission intake is open at the moment. Please check back soon.</p><?php endif; ?>
    <a class="btn btn-light" href="<?= e(url('track.php')) ?>"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Track my application</a></div>
    <?php if (!$rows): ?><div class="ums-card empty"><p>Entry requirements will be listed here once they are added to each programme.</p></div><?php endif; ?>
    <?php foreach ($rows as $r): ?><article class="ums-card faculty"><h2><?= e($r['name']) ?> <span class="badge badge-info"><?= e($levels[$r['level']]) ?></span></h2><p><?= nl2br(e($r['entry_requirements'])) ?></p></article><?php endforeach; ?>
    <?php $ac = View::contactHtml(array('contact_phone_admissions', 'contact_email_admissions', 'contact_hours')); if ($ac === '') { $ac = View::contactHtml(array('contact_phone', 'contact_email', 'contact_hours')); } ?>
    <?php if ($ac !== ''): ?><div class="ums-card"><h2>Questions about admission</h2><div class="contact-block"><?= $ac ?></div></div><?php endif; ?>
    <?= View::photo('admissions', 'Students on campus', 1600, 900, 'photo-wide') ?>
</section>
<?php View::publicFooter();
