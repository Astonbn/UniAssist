<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\View;

$rows = db()->query("SELECT information_category, title, content FROM university_information WHERE information_category NOT IN ('Chatbot Setting', 'Suggested Question') ORDER BY information_category, title")->fetchAll();
$by = array();
foreach ($rows as $r) {
    $by[$r['information_category']][] = $r;
}
View::publicHeader('FAQ', 'faq.php');
?>
<section class="page-hero"><div class="wrap"><h1>Frequently asked questions</h1><p class="lead">Quick answers. For anything else, use the student assistant at the bottom right of the page.</p></div></section>
<section class="wrap section narrow-text">
<?php if (!$by): ?><div class="ums-card empty"><p>No questions have been published yet.</p></div><?php endif; ?>
<?php foreach ($by as $cat => $items): ?><h2 class="faq-cat"><?= e($cat) ?></h2>
    <?php foreach ($items as $it): ?><details class="ums-card faq"><summary><?= e($it['title']) ?></summary><p><?= nl2br(e($it['content'])) ?></p></details><?php endforeach; ?>
<?php endforeach; ?>
<p class="muted">Some entries may be sample text until the university replaces them in the chatbot administration.</p>
</section>
<?php View::publicFooter();
