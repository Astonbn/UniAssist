<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo = db();

if (is_post()) {
    verify_csrf();
    if (post_str('action', 20) === 'clear_logs') {
        try {
            $pdo->exec('DELETE FROM chatbot_logs');
            set_flash('success', 'All interaction statistics were cleared.');
        } catch (PDOException $ex) {
            error_log('UniAssist analytics error: ' . $ex->getMessage());
            set_flash('error', 'Could not clear the statistics.');
        }
    }
    redirect('analytics.php');
}

$total = (int) $pdo->query('SELECT COUNT(*) FROM chatbot_logs')->fetchColumn();
$matched = (int) $pdo->query('SELECT COUNT(*) FROM chatbot_logs WHERE was_matched = 1')->fetchColumn();
$unmatched = $total - $matched;
$rate = $total > 0 ? round($matched * 100 / $total) : 0;

// Daily counts for the last 7 days
$since7 = date('Y-m-d 00:00:00', strtotime('-6 days'));
$stmt = $pdo->prepare('SELECT DATE(created_at) AS d, COUNT(*) AS c FROM chatbot_logs WHERE created_at >= ? GROUP BY DATE(created_at)');
$stmt->execute(array($since7));
$byDay = array();
foreach ($stmt->fetchAll() as $r) {
    $byDay[substr((string) $r['d'], 0, 10)] = (int) $r['c'];
}
$daily = array();
for ($i = 6; $i >= 0; $i--) {
    $day = date('Y-m-d', strtotime('-' . $i . ' days'));
    $daily[] = array('label' => date('D j M', strtotime($day)), 'count' => isset($byDay[$day]) ? $byDay[$day] : 0);
}
$maxDaily = 1;
foreach ($daily as $d) {
    $maxDaily = max($maxDaily, $d['count']);
}

// Weekly counts for the last 8 weeks (computed in PHP to stay database independent)
$since56 = date('Y-m-d 00:00:00', strtotime('-55 days'));
$stmt = $pdo->prepare('SELECT DATE(created_at) AS d, COUNT(*) AS c FROM chatbot_logs WHERE created_at >= ? GROUP BY DATE(created_at)');
$stmt->execute(array($since56));
$byDay56 = array();
foreach ($stmt->fetchAll() as $r) {
    $byDay56[substr((string) $r['d'], 0, 10)] = (int) $r['c'];
}
$weekly = array();
for ($w = 7; $w >= 0; $w--) {
    $count = 0;
    $endTs = strtotime('-' . ($w * 7) . ' days');
    for ($i = 0; $i < 7; $i++) {
        $key = date('Y-m-d', strtotime('-' . $i . ' days', $endTs));
        $count += isset($byDay56[$key]) ? $byDay56[$key] : 0;
    }
    $weekly[] = array('label' => 'to ' . date('j M', $endTs), 'count' => $count);
}
$maxWeekly = 1;
foreach ($weekly as $wk) {
    $maxWeekly = max($maxWeekly, $wk['count']);
}

$topQuestions = $pdo->query('SELECT message_text, COUNT(*) AS c FROM chatbot_logs WHERE was_matched = 1 GROUP BY message_text ORDER BY c DESC, MAX(id) DESC LIMIT 10')->fetchAll();
$topCategories = $pdo->query('SELECT c.category_name, COUNT(l.id) AS c FROM chatbot_logs l JOIN chatbot_categories c ON c.id = l.category_id GROUP BY c.id, c.category_name ORDER BY c DESC LIMIT 10')->fetchAll();
$unrecognised = $pdo->query('SELECT message_text, COUNT(*) AS c, MAX(created_at) AS last_seen FROM chatbot_logs WHERE was_matched = 0 GROUP BY message_text ORDER BY c DESC, last_seen DESC LIMIT 20')->fetchAll();
$maxCat = 1;
foreach ($topCategories as $tc) {
    $maxCat = max($maxCat, (int) $tc['c']);
}

$pageTitle = 'Analytics';
$activePage = 'analytics';
require __DIR__ . '/../includes/header.php';
?>
<p class="lead">Interaction data is anonymous: only the (normalised) question text is stored - no names, IP addresses or session details. Emails and long numbers are masked before saving.</p>

<section class="stat-grid">
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-comments"></i></span><span class="stat-value"><?= (int) $total ?></span><span class="stat-label">Total interactions</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-circle-check"></i></span><span class="stat-value"><?= (int) $matched ?></span><span class="stat-label">Answered by a rule</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-circle-question"></i></span><span class="stat-value"><?= (int) $unmatched ?></span><span class="stat-label">Not recognised</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-percent"></i></span><span class="stat-value"><?= (int) $rate ?>%</span><span class="stat-label">Recognition rate</span></div>
</section>

<section class="grid-2">
    <div class="card">
        <h2>Daily interactions (last 7 days)</h2>
        <div class="bars">
            <?php foreach ($daily as $d): ?>
                <div class="bar-row">
                    <span class="bar-label"><?= e($d['label']) ?></span>
                    <span class="bar-track"><span class="bar-fill" style="width: <?= (int) round($d['count'] * 100 / $maxDaily) ?>%"></span></span>
                    <span class="bar-num"><?= (int) $d['count'] ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card">
        <h2>Weekly interactions (last 8 weeks)</h2>
        <div class="bars">
            <?php foreach ($weekly as $wk): ?>
                <div class="bar-row">
                    <span class="bar-label"><?= e($wk['label']) ?></span>
                    <span class="bar-track"><span class="bar-fill alt" style="width: <?= (int) round($wk['count'] * 100 / $maxWeekly) ?>%"></span></span>
                    <span class="bar-num"><?= (int) $wk['count'] ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<section class="grid-2">
    <div class="card">
        <h2>Most frequently asked questions</h2>
        <?php if (empty($topQuestions)): ?>
            <p class="muted empty">No data yet. Ask the chatbot a few questions first.</p>
        <?php else: ?>
            <table class="table table-compact">
                <thead><tr><th>Question</th><th class="num">Times</th></tr></thead>
                <tbody>
                <?php foreach ($topQuestions as $q): ?>
                    <tr><td><?= e($q['message_text']) ?></td><td class="num"><?= (int) $q['c'] ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
    <div class="card">
        <h2>Most popular categories</h2>
        <?php if (empty($topCategories)): ?>
            <p class="muted empty">No data yet.</p>
        <?php else: ?>
            <div class="bars">
                <?php foreach ($topCategories as $tc): ?>
                    <div class="bar-row">
                        <span class="bar-label wide"><?= e($tc['category_name']) ?></span>
                        <span class="bar-track"><span class="bar-fill" style="width: <?= (int) round($tc['c'] * 100 / $maxCat) ?>%"></span></span>
                        <span class="bar-num"><?= (int) $tc['c'] ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</section>

<div class="card">
    <h2>Questions the chatbot could not recognise</h2>
    <?php if (empty($unrecognised)): ?>
        <p class="muted empty">Nothing here - every question was recognised so far.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Question (normalised)</th><th class="num">Times</th><th>Last asked</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($unrecognised as $u): ?>
                <tr>
                    <td><?= e($u['message_text']) ?></td>
                    <td class="num"><?= (int) $u['c'] ?></td>
                    <td class="nowrap"><?= e(substr((string) $u['last_seen'], 0, 16)) ?></td>
                    <td class="actions"><a class="btn btn-sm" href="rules.php?new=1&amp;keyword=<?= e(rawurlencode($u['message_text'])) ?>"><i class="fa-solid fa-plus"></i> Create rule</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/analytics_ml.php'; ?>

<?php require __DIR__ . '/../includes/analytics_ml.php'; ?>

<div class="card">
    <h2>Privacy</h2>
    <form method="post" action="analytics.php" data-confirm="Delete ALL interaction statistics? This cannot be undone.">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="clear_logs">
        <button type="submit" class="btn btn-danger"><i class="fa-solid fa-trash"></i> Clear all interaction data</button>
    </form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
