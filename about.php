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
    <?php else: ?><p>Mukuni University was established on 1 January 2008 as Zambia’s third public university, created through a public–private partnership between the Zambian Government and Konkola Copper Mines after Cabinet approved the 2003 upgrade of the former National College for Management and Development Studies (NCMDS)—a civil-service management and development college along the Mulungushi River, 26 km north of Kabwe, whose library became a United Nations Repository Library in 1978. Named after the Mulungushi River and the historic Mulungushi Rock of Authority, a landmark site in Zambia’s independence movement, the institution initially served former NCMDS diploma holders before expanding rapidly from 2009 onward across its Great North Road Campus and Kabwe Town Campus on Mubanga Road into agriculture, business, social sciences, education, and science and technology. In 2017, Mukuni University opened its third campus—the School of Medicine and Health Sciences at Livingstone General Hospital in Southern Province, becoming Zambia’s third public medical school—and today offers certificate, diploma, undergraduate, and postgraduate programmes guided by its motto, "Deed not Word"</p><?php endif; ?>
   
    <?= View::photo('about', 'The ' . $name . ' campus', 1600, 900, 'photo-wide') ?>
</section>
<?php View::publicFooter();
