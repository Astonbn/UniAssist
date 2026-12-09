<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ml_admin.php';
require_admin();

$pdo = db();
$eval = ml_read_json('evaluation_results.json');
$meta = ml_read_json('model_metadata.json');
$versions = ml_read_json('versions.json');
if (!is_array($versions)) { $versions = array(); }
$versions = array_reverse($versions);

$pageTitle = 'Model Evaluation';
$activePage = 'ml_evaluation';
require __DIR__ . '/../includes/header.php';

/** Colour for a confusion-matrix cell (blue shades; darker = more samples in the row). */
function cm_style($value, $rowTotal, $diag)
{
    if ($value === 0 || $rowTotal === 0) { return ''; }
    $a = round(0.12 + 0.6 * ($value / $rowTotal), 2);
    return $diag ? 'background: rgba(22,163,74,' . $a . ')' : 'background: rgba(220,38,38,' . $a . ')';
}

function matrix_block($ev, $title)
{
    if (!$ev || empty($ev['confusion_matrix'])) { return; }
    $labels = $ev['confusion_matrix']['labels'];
    $m = $ev['confusion_matrix']['matrix'];
    echo '<h3>' . e($title) . '</h3><div class="table-wrap"><table class="cm"><thead><tr><th>actual \\ predicted</th>';
    foreach ($labels as $l) { echo '<th>' . e(str_replace('_', ' ', $l)) . '</th>'; }
    echo '</tr></thead><tbody>';
    foreach ($m as $i => $row) {
        $tot = array_sum($row);
        echo '<tr><th class="rowh">' . e(str_replace('_', ' ', $labels[$i])) . '</th>';
        foreach ($row as $j => $v) {
            echo '<td class="' . ($i === $j ? 'diag' : '') . '" style="' . e(cm_style((int) $v, (int) $tot, $i === $j)) . '">' . (int) $v . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div><p class="hint">Rows = the true intent, columns = what the model predicted. Green diagonal = correct; red = confusions.</p>';
}
?>
<?php if (!$eval): ?>
<div class="card"><h2>No evaluation yet</h2><p>The model has not been trained, so there are no metrics to show. Run <code>python train_model.py</code> in the <code>ml</code> folder, or train from <a href="ml.php">ML Overview</a>.</p></div>
<?php else: ?>
<p class="lead">These numbers are read from <code>ml/models/evaluation_results.json</code>, written by the training script for model <strong><?= e($eval['model_version']) ?></strong>. They come from <?= e($eval['test_set']) ?>.</p>

<section class="stat-grid">
    <div class="stat-card"><span class="stat-value"><?= e(ml_pct($eval['accuracy'])) ?></span><span class="stat-label">Accuracy (<?= (int) $eval['samples'] ?> unseen questions)</span></div>
    <div class="stat-card"><span class="stat-value"><?= e(ml_pct($eval['macro']['precision'])) ?></span><span class="stat-label">Macro precision</span></div>
    <div class="stat-card"><span class="stat-value"><?= e(ml_pct($eval['macro']['recall'])) ?></span><span class="stat-label">Macro recall</span></div>
    <div class="stat-card"><span class="stat-value"><?= e(ml_pct($eval['macro']['f1'])) ?></span><span class="stat-label">Macro F1</span></div>
    <div class="stat-card"><span class="stat-value"><?= e(ml_pct($eval['weighted']['f1'])) ?></span><span class="stat-label">Weighted F1</span></div>
</section>

<?php if (!empty($eval['at_threshold'])): $a = $eval['at_threshold']; ?>
<div class="card">
    <h2>Behaviour at the confidence threshold (<?= e(number_format($a['threshold'], 2)) ?>)</h2>
    <p>The chatbot only trusts a prediction when its confidence reaches the threshold. On the unseen test questions the model <strong>accepted <?= e(ml_pct($a['coverage'])) ?></strong> of them (<?= (int) $a['accepted'] ?> of <?= (int) $a['samples'] ?>) and <strong><?= e(ml_pct($a['accepted_accuracy'])) ?></strong> of the accepted ones were correct. The rest are passed to the rule matcher, then to the fallback message. Average confidence: correct predictions <?= e(number_format($a['mean_confidence_correct'], 2)) ?>, wrong predictions <?= e(number_format($a['mean_confidence_wrong'], 2)) ?>.</p>
    <p class="hint">Threshold choice: <?= e($eval['threshold_selection']['reason']) ?> (<?= e($eval['threshold_selection']['based_on']) ?> - never the test set).</p>
</div>
<?php endif; ?>

<div class="card">
    <h2>Per-intent performance</h2>
    <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Intent</th><th class="num">Precision</th><th class="num">Recall</th><th class="num">F1</th><th class="num">Test questions</th></tr></thead>
        <tbody>
        <?php foreach ($eval['per_intent'] as $name => $m): ?>
            <tr><td><?= e($name) ?></td><td class="num"><?= e(ml_pct($m['precision'])) ?></td><td class="num"><?= e(ml_pct($m['recall'])) ?></td><td class="num"><?= e(ml_pct($m['f1'])) ?></td><td class="num"><?= (int) $m['support'] ?></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>

<div class="card">
    <h2>Confusion matrix</h2>
    <?php matrix_block($eval, 'Unseen test set'); ?>
</div>

<?php if (!empty($eval['challenge_set'])): $c = $eval['challenge_set']; ?>
<div class="card">
    <h2>Independent challenge set</h2>
    <p><?= (int) $c['samples'] ?> hand-written questions that are not in the training data: accuracy <strong><?= e(ml_pct($c['accuracy'])) ?></strong>, macro F1 <strong><?= e(ml_pct($c['macro']['f1'])) ?></strong>.</p>
</div>
<?php endif; ?>

<div class="card">
    <h2>Limitations</h2>
    <ul class="plain-list"><?php foreach ($eval['limitations'] as $l): ?><li><?= e($l) ?></li><?php endforeach; ?></ul>
</div>
<?php endif; ?>

<div class="card">
    <h2>Model version history</h2>
    <?php if (empty($versions)): ?><p class="muted empty">No versions recorded yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Version</th><th>Trained (UTC)</th><th class="num">Examples</th><th class="num">Intents</th><th class="num">Accuracy</th><th class="num">Macro F1</th><th class="num">Weighted F1</th><th class="num">Threshold</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($versions as $v): ?>
            <tr><td><?= e($v['model_version']) ?></td><td class="nowrap"><?= e(str_replace('T', ' ', rtrim($v['trained_at'], 'Z'))) ?></td><td class="num"><?= (int) $v['dataset_size'] ?></td><td class="num"><?= (int) $v['intent_count'] ?></td>
                <td class="num"><?= e(ml_pct($v['accuracy'])) ?></td><td class="num"><?= e(ml_pct($v['macro_f1'])) ?></td><td class="num"><?= e(ml_pct($v['weighted_f1'])) ?></td><td class="num"><?= e(number_format((float) $v['threshold'], 2)) ?></td>
                <td><span class="badge <?= $v['status'] === 'active' ? 'badge-ok' : ($v['status'] === 'rejected' ? 'badge-warn' : 'badge-off') ?>"><?= e($v['status']) ?></span></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
