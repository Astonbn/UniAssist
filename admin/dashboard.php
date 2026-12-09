<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$stats = array();
$recentUnmatched = array();
$dbError = '';

try {
    $pdo = db();
    $count = function ($sql) use ($pdo) {
        return (int) $pdo->query($sql)->fetchColumn();
    };

    $stats = array(
        array('Categories', $count('SELECT COUNT(*) FROM chatbot_categories'), 'fa-solid fa-layer-group', 'categories.php'),
        array('Active rules', $count('SELECT COUNT(*) FROM chatbot_rules WHERE is_active = 1'), 'fa-solid fa-diagram-project', 'rules.php'),
        array('Information entries', $count("SELECT COUNT(*) FROM university_information WHERE information_category NOT IN ('Chatbot Setting', 'Suggested Question')"), 'fa-solid fa-circle-info', 'information.php'),
        array('Calendar events', $count('SELECT COUNT(*) FROM academic_calendar'), 'fa-solid fa-calendar-days', 'calendar.php'),
        array('Department contacts', $count('SELECT COUNT(*) FROM department_contacts'), 'fa-solid fa-address-book', 'contacts.php'),
        array('Total interactions', $count('SELECT COUNT(*) FROM chatbot_logs'), 'fa-solid fa-comments', 'analytics.php'),
        array('Unrecognised questions', $count('SELECT COUNT(*) FROM chatbot_logs WHERE was_matched = 0'), 'fa-solid fa-circle-question', 'analytics.php'),
    );
    try {
        $stats[] = array('Approved training examples', $count('SELECT COUNT(*) FROM ml_training_examples WHERE is_approved = 1'), 'fa-solid fa-brain', 'ml_examples.php');
    } catch (Exception $ex) {
        // ML migration not run yet: the dashboard simply omits the card
    }

    $stmt = $pdo->query('SELECT message_text, COUNT(*) AS c FROM chatbot_logs WHERE was_matched = 0 GROUP BY message_text ORDER BY c DESC, MAX(id) DESC LIMIT 5');
    $recentUnmatched = $stmt->fetchAll();
} catch (Exception $ex) {
    error_log('UniAssist dashboard error: ' . $ex->getMessage());
    $dbError = 'Could not load statistics. Check the database connection.';
}

$pageTitle = 'Dashboard';
$activePage = 'dashboard';
require __DIR__ . '/../includes/header.php';
?>
<?php if ($dbError !== ''): ?>
    <div class="flash flash-error"><span><?= e($dbError) ?></span></div>
<?php endif; ?>

<p class="lead">Welcome, <strong><?= e(admin_display_name()) ?></strong>. Everything the chatbot says is controlled from here - no source code changes needed.</p>

<section class="stat-grid">
    <?php foreach ($stats as $s): ?>
        <a class="stat-card" href="<?= e($s[3]) ?>">
            <span class="stat-icon"><i class="<?= e($s[2]) ?>"></i></span>
            <span class="stat-value"><?= (int) $s[1] ?></span>
            <span class="stat-label"><?= e($s[0]) ?></span>
        </a>
    <?php endforeach; ?>
</section>

<section class="grid-2">
    <div class="card">
        <h2>Quick actions</h2>
        <div class="quick-actions">
            <a class="btn btn-primary" href="rules.php?new=1"><i class="fa-solid fa-plus"></i> Add chatbot rule</a>
            <a class="btn" href="categories.php"><i class="fa-solid fa-layer-group"></i> Manage categories</a>
            <a class="btn" href="calendar.php"><i class="fa-solid fa-calendar-plus"></i> Update calendar</a>
            <a class="btn" href="contacts.php"><i class="fa-solid fa-address-book"></i> Edit contacts</a>
            <a class="btn" href="rules.php#tester"><i class="fa-solid fa-vial"></i> Test a question</a>
            <a class="btn" href="ml.php"><i class="fa-solid fa-brain"></i> Machine learning</a>
            <a class="btn" href="ml.php"><i class="fa-solid fa-brain"></i> Machine learning</a>
        </div>
    </div>

    <div class="card">
        <h2>Questions the chatbot could not answer</h2>
        <?php if (empty($recentUnmatched)): ?>
            <p class="muted empty">No unrecognised questions yet.</p>
        <?php else: ?>
            <table class="table table-compact">
                <thead><tr><th>Question</th><th class="num">Times</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($recentUnmatched as $row): ?>
                    <tr>
                        <td><?= e($row['message_text']) ?></td>
                        <td class="num"><?= (int) $row['c'] ?></td>
                        <td class="num"><a href="rules.php?new=1&amp;keyword=<?= e(rawurlencode($row['message_text'])) ?>">Add rule</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
