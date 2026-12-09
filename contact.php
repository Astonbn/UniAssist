<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;

$rows = db()->query("SELECT department_name, email, phone, office_location, description FROM department_contacts WHERE email <> '' OR phone <> '' OR office_location <> '' ORDER BY department_name")->fetchAll();
$general = View::contactHtml();
$map = trim((string) setting('contact_map_url', ''));
$fb = trim((string) setting('contact_facebook', ''));
View::publicHeader('Contact', 'contact.php');
?>
<section class="page-hero"><?= View::heroPhoto('contact') ?><div class="wrap"><h1>Contact us</h1><p class="lead">Who to talk to, and where to find them.</p></div></section>
<?php $ctPhoto = View::photo('contact', 'The university entrance', 800, 600, 'photo-side'); ?>
<section class="wrap section<?= $ctPhoto !== '' ? ' split' : '' ?>">
    <div>
        <h2><?= e(View::name()) ?></h2>
        <?php if ($general !== ''): ?><div class="contact-block"><?= $general ?></div>
        <?php else: ?><p class="muted">Contact details have not been added yet. The administrator can add them under System settings.</p><?php endif; ?>
        <?php if (($map !== '' && preg_match('#^https?://#i', $map)) || ($fb !== '' && preg_match('#^https?://#i', $fb))): ?><p>
            <?php if ($map !== '' && preg_match('#^https?://#i', $map)): ?><a class="btn btn-light" href="<?= e($map) ?>" rel="noopener" target="_blank">View on map</a><?php endif; ?>
            <?php if ($fb !== '' && preg_match('#^https?://#i', $fb)): ?><a class="btn btn-light" href="<?= e($fb) ?>" rel="noopener" target="_blank">Facebook</a><?php endif; ?></p><?php endif; ?>
    </div>
    <?= $ctPhoto ?>
</section>
<?php if ($rows): ?>
<section class="wrap section"><h2>Offices</h2>
    <ul class="row-list"><?php foreach ($rows as $r): ?>
        <li><div><strong><?= e($r['department_name']) ?></strong><?php if ($r['description'] !== ''): ?><p><?= e($r['description']) ?></p><?php endif; ?></div>
            <div class="office-contact"><?php if ($r['email'] !== ''): ?><span><a href="mailto:<?= e($r['email']) ?>"><?= e($r['email']) ?></a></span><?php endif; ?>
            <?php if ($r['phone'] !== ''): ?><span><a href="tel:<?= e(preg_replace('/[^0-9+]/', '', $r['phone'])) ?>"><?= e($r['phone']) ?></a></span><?php endif; ?>
            <?php if ($r['office_location'] !== ''): ?><span><?= e($r['office_location']) ?></span><?php endif; ?></div></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>
<?php View::publicFooter();
