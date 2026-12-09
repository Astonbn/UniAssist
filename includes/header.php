<?php
/**
 * Admin layout - top part.
 * Set before including:  $pageTitle (string), $activePage (string key of the nav item)
 */
$pageTitle  = isset($pageTitle) ? $pageTitle : 'Admin';
$activePage = isset($activePage) ? $activePage : '';

$navItems = array(
    'dashboard'   => array('Dashboard', 'dashboard.php', 'fa-solid fa-gauge-high'),
    'categories'  => array('Categories', 'categories.php', 'fa-solid fa-layer-group'),
    'rules'       => array('Chatbot Rules', 'rules.php', 'fa-solid fa-diagram-project'),
    'options'     => array('Follow-up Options', 'options.php', 'fa-solid fa-hand-pointer'),
    'information' => array('University Information', 'information.php', 'fa-solid fa-circle-info'),
    'calendar'    => array('Academic Calendar', 'calendar.php', 'fa-solid fa-calendar-days'),
    'contacts'    => array('Department Contacts', 'contacts.php', 'fa-solid fa-address-book'),
    'analytics'   => array('Analytics', 'analytics.php', 'fa-solid fa-chart-column'),
    '_ml'         => array('Machine learning'),
    'ml'          => array('ML Overview', 'ml.php', 'fa-solid fa-brain'),
    'ml_examples' => array('Training Examples', 'ml_examples.php', 'fa-solid fa-table-list'),
    'ml_review'   => array('Review Questions', 'ml_review.php', 'fa-solid fa-magnifying-glass-chart'),
    'ml_evaluation' => array('Model Evaluation', 'ml_evaluation.php', 'fa-solid fa-chart-line'),
    'ml_intents'  => array('Intent Mapping', 'ml_intents.php', 'fa-solid fa-sitemap'),
    '_ml'         => array('Machine Learning'),
    'ml'          => array('ML Overview', 'ml.php', 'fa-solid fa-brain'),
    'ml_examples' => array('Training Examples', 'ml_examples.php', 'fa-solid fa-list-check'),
    'ml_review'   => array('Review Questions', 'ml_review.php', 'fa-solid fa-magnifying-glass-chart'),
    'ml_evaluation' => array('Model Evaluation', 'ml_evaluation.php', 'fa-solid fa-chart-line'),
    'ml_intents'  => array('Intent Mapping', 'ml_intents.php', 'fa-solid fa-sitemap'),
    '_acct'       => array('Account'),
    'password'    => array('Change Password', 'password.php', 'fa-solid fa-key'),
);
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= e($pageTitle) ?> | <?= e(inst_name()) ?> Admin</title>
    <link rel="stylesheet" href="../assets/vendor/fontawesome/css/all.min.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-body">
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="admin-brand" href="dashboard.php">
            <span class="admin-brand-icon"><i class="fa-solid fa-graduation-cap"></i></span>
            <span><?= e(inst_name()) ?> <small>Admin</small></span>
        </a>
        <nav class="admin-nav" aria-label="Admin navigation">
            <?php foreach ($navItems as $key => $item): ?>
                <?php if ($key[0] === '_'): ?><span class="nav-heading"><?= e($item[0]) ?></span><?php continue; endif; ?>
                <a href="<?= e($item[1]) ?>" class="<?= $activePage === $key ? 'active' : '' ?>">
                    <i class="<?= e($item[2]) ?>"></i> <span><?= e($item[0]) ?></span>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="admin-sidebar-foot">
            <a href="../index.php" target="_blank" rel="noopener"><i class="fa-solid fa-arrow-up-right-from-square"></i> Open chatbot</a>
            <form method="post" action="logout.php">
                <?= csrf_field() ?>
                <button type="submit" class="btn-link-light"><i class="fa-solid fa-right-from-bracket"></i> Log out (<?= e(admin_display_name()) ?>)</button>
            </form>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <button type="button" class="admin-menu-btn" id="adminMenuBtn" aria-label="Toggle navigation"><i class="fa-solid fa-bars"></i></button>
            <h1><?= e($pageTitle) ?></h1>
        </header>
        <main class="admin-content">
            <?php if ($flash): ?>
                <div class="flash flash-<?= e($flash['type']) ?>" role="status">
                    <span><?= e($flash['message']) ?></span>
                    <button type="button" class="flash-close" aria-label="Dismiss">&times;</button>
                </div>
            <?php endif; ?>
