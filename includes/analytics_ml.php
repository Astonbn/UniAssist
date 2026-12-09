<?php
/**
 * Hybrid (rules + ML) analytics block, included by admin/analytics.php.
 * Everything is counted from chatbot_logs; model confidence is NOT accuracy (accuracy is on Model Evaluation).
 */
$mlCols = true;
try {
    $pdo->query('SELECT method, ml_intent, ml_confidence, ml_accepted FROM chatbot_logs LIMIT 1');
} catch (Exception $ex) {
    $mlCols = false;
}
if (!$mlCols):
?>
<div class="card"><h2>Hybrid (rules + machine learning) analytics</h2><p class="muted">Run <code>database/migrations/001_hybrid_ml.sql</code> to enable these statistics.</p></div>
<?php
return;
endif;

$by = array('rule' => 0, 'ml' => 0, 'rule_secondary' => 0, 'fallback' => 0);
foreach ($pdo->query("SELECT COALESCE(method, CASE WHEN was_matched = 1 THEN 'rule' ELSE 'fallback' END) AS m, COUNT(*) AS c FROM chatbot_logs GROUP BY m")->fetchAll() as $r) {
    if (isset($by[$r['m']])) { $by[$r['m']] = (int) $r['c']; }
}
$consulted = (int) $pdo->query('SELECT COUNT(*) FROM chatbot_logs WHERE ml_accepted IS NOT NULL')->fetchColumn();
$acceptedN = (int) $pdo->query('SELECT COUNT(*) FROM chatbot_logs WHERE ml_accepted = 1')->fetchColumn();
$lowConf = $consulted - $acceptedN;
$mlOff = (int) $pdo->query("SELECT COUNT(*) FROM chatbot_logs WHERE ml_status IN ('unavailable','error','disabled')")->fetchColumn();
$skipped = (int) $pdo->query("SELECT COUNT(*) FROM chatbot_logs WHERE ml_status = 'skipped'")->fetchColumn();
$avgConf = $pdo->query('SELECT AVG(ml_confidence) FROM chatbot_logs WHERE ml_confidence IS NOT NULL')->fetchColumn();

$buckets = array('0.0-0.5' => 0, '0.5-0.7' => 0, '0.7-0.83' => 0, '0.83-0.9' => 0, '0.9-1.0' => 0);
foreach ($pdo->query('SELECT ml_confidence FROM chatbot_logs WHERE ml_confidence IS NOT NULL')->fetchAll() as $r) {
    $c = (float) $r['ml_confidence'];
    $k = $c < 0.5 ? '0.0-0.5' : ($c < 0.7 ? '0.5-0.7' : ($c < 0.83 ? '0.7-0.83' : ($c < 0.9 ? '0.83-0.9' : '0.9-1.0')));
    $buckets[$k]++;
}
$topIntents = $pdo->query("SELECT ml_intent, COUNT(*) AS c, SUM(ml_accepted = 1) AS acc FROM chatbot_logs WHERE ml_intent IS NOT NULL GROUP BY ml_intent ORDER BY c DESC LIMIT 10")->fetchAll();

$since = date('Y-m-d 00:00:00', strtotime('-6 days'));
$stmt = $pdo->prepare("SELECT DATE(created_at) AS d, COALESCE(method, CASE WHEN was_matched = 1 THEN 'rule' ELSE 'fallback' END) AS m, COUNT(*) AS c, AVG(ml_confidence) AS conf FROM chatbot_logs WHERE created_at >= ? GROUP BY d, m");
$stmt->execute(array($since));
$perDay = array();
foreach ($stmt->fetchAll() as $r) {
    $perDay[substr((string) $r['d'], 0, 10)][$r['m']] = array((int) $r['c'], $r['conf']);
}
$confByDay = array();
$stmt = $pdo->prepare('SELECT DATE(created_at) AS d, AVG(ml_confidence) AS conf FROM chatbot_logs WHERE created_at >= ? AND ml_confidence IS NOT NULL GROUP BY d');
$stmt->execute(array($since));
foreach ($stmt->fetchAll() as $r) { $confByDay[substr((string) $r['d'], 0, 10)] = (float) $r['conf']; }
$maxB = max(1, max($buckets));
?>
<h2 class="section-title">Hybrid recognition (rules + machine learning)</h2>
<section class="stat-grid">
    <div class="stat-card"><span class="stat-value"><?= (int) $by['rule'] ?></span><span class="stat-label">Rule-based (buttons, exact keywords, ML off)</span></div>
    <div class="stat-card"><span class="stat-value"><?= (int) $by['ml'] ?></span><span class="stat-label">ML-classified</span></div>
    <div class="stat-card"><span class="stat-value"><?= (int) $by['rule_secondary'] ?></span><span class="stat-label">Rule after ML was unsure</span></div>
    <div class="stat-card"><span class="stat-value"><?= (int) $by['fallback'] ?></span><span class="stat-label">Fallback (not recognised)</span></div>
    <div class="stat-card"><span class="stat-value"><?= $consulted > 0 ? (int) round($acceptedN * 100 / $consulted) . '%' : '-' ?></span><span class="stat-label">ML acceptance rate (<?= (int) $acceptedN ?> of <?= (int) $consulted ?>)</span></div>
    <div class="stat-card"><span class="stat-value"><?= (int) $lowConf ?></span><span class="stat-label">Low-confidence predictions</span></div>
    <div class="stat-card"><span class="stat-value"><?= $avgConf !== null && $avgConf !== false ? e(number_format((float) $avgConf, 2)) : '-' ?></span><span class="stat-label">Mean model confidence</span></div>
    <div class="stat-card"><span class="stat-value"><?= (int) $mlOff ?></span><span class="stat-label">Times the ML service was unavailable</span></div>
</section>
<p class="hint">"Rule-based" includes <?= (int) $skipped ?> deterministic interactions the model was deliberately not asked about. Confidence is the model's own estimate, <strong>not</strong> accuracy: measured accuracy is on the <a href="ml_evaluation.php">Model Evaluation</a> page.</p>

<section class="grid-2">
    <div class="card">
        <h2>Model confidence distribution</h2>
        <div class="bars">
            <?php foreach ($buckets as $label => $n): ?>
                <div class="bar-row"><span class="bar-label"><?= e($label) ?></span><span class="bar-track"><span class="bar-fill" style="width: <?= (int) round($n * 100 / $maxB) ?>%"></span></span><span class="bar-num"><?= (int) $n ?></span></div>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card">
        <h2>Most frequently predicted intents</h2>
        <?php if (empty($topIntents)): ?><p class="muted empty">No predictions yet.</p><?php else: ?>
        <table class="table table-compact"><thead><tr><th>Intent</th><th class="num">Predictions</th><th class="num">Accepted</th></tr></thead><tbody>
        <?php foreach ($topIntents as $t): ?><tr><td><?= e($t['ml_intent']) ?></td><td class="num"><?= (int) $t['c'] ?></td><td class="num"><?= (int) $t['acc'] ?></td></tr><?php endforeach; ?>
        </tbody></table>
        <?php endif; ?>
    </div>
</section>

<div class="card">
    <h2>Recognition method and mean confidence per day (last 7 days)</h2>
    <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Day</th><th class="num">Rule</th><th class="num">ML</th><th class="num">Rule (ML unsure)</th><th class="num">Fallback</th><th class="num">Mean ML confidence</th></tr></thead>
        <tbody>
        <?php for ($i = 6; $i >= 0; $i--): $day = date('Y-m-d', strtotime('-' . $i . ' days')); $row = isset($perDay[$day]) ? $perDay[$day] : array(); ?>
            <tr><td><?= e(date('D j M', strtotime($day))) ?></td>
                <?php foreach (array('rule', 'ml', 'rule_secondary', 'fallback') as $m): ?><td class="num"><?= isset($row[$m]) ? (int) $row[$m][0] : 0 ?></td><?php endforeach; ?>
                <td class="num"><?= isset($confByDay[$day]) ? e(number_format($confByDay[$day], 2)) : '-' ?></td></tr>
        <?php endfor; ?>
        </tbody>
    </table></div>
</div>
