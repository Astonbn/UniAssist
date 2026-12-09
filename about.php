<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;

$name = View::name();
$tagline = trim((string) setting('institution_tagline', ''));
$about = trim((string) setting('about_text', ''));
View::publicHeader('About', 'about.php');
?>
<section class="page-hero"><?= View::heroPhoto('about') ?><div class="wrap"><h1>About <?= e($name) ?></h1><?php if ($tagline !== ''): ?><p class="lead"><?= e($tagline) ?></p><?php endif; ?></div></section>
<section class="wrap section narrow-text">
    <?php if ($about !== ''): ?><p><?= nl2br(e($about)) ?></p>
    <?php else: ?><p>MuKuni University (MU), located in Lusaka, Zambia, is one of the country's major public universities. Its Main Campus sits along the Great North Road near the historic Mukuni Rock of Authority—often called the birthplace of Zambian independence, where freedom fighters held secret rallies in the late 1950s and early 1960s.   
        Origins as a Management College Before becoming a university, 
        the institution operated as the National College of Management and Development Studies (NCMDS). 
        It focused primarily on training civil servants and professionals in management, administration, and development studies, with its Friedrich Ebert Memorial Library designated as a United Nations Repository Library in September 1978.
        Conversion into Mukuni University January 1, 2008 The Zambian Government transformed NCMDS into Mukuni University through a public-private partnership (PPP) with Konkola Copper Mines (KCM). Unveiled under President Levy Mwanawasa's administration, it became Zambia's third public university alongside the University of Zambia (UNZA) and the Copperbelt University (CBU).Expansion of Degree and Distance Programmes2009The university transitioned from diploma-level courses to full undergraduate and postgraduate degrees across full-time and distance learning modes. 
        Over 500 distance education students many of them former NCMDS diploma holders enrolled in the initial intake.Multi-Campus and Academic Growth 2010s – 
        Present MuKuni University expanded beyond its Great North Road Main Campus to include the Kabwe Town Campus and the Livingstone Campus (housing its School of Medicine and Health Sciences). 
        Today, it comprises eight academic schools offering over 100 programmes across engineering, ICT, agriculture, business, medicine, and social sciences, 
        while continuing to hold graduation ceremonies at the Mulungushi Rock of Authority.</p><?php endif; ?>
    
    <?= View::photo('about', 'The ' . $name . ' campus', 1600, 900, 'photo-wide') ?>
</section>
<?php View::publicFooter();
