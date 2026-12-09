<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/matcher.php';
require_once __DIR__ . '/../includes/chat_service.php';
require_once __DIR__ . '/../includes/ml_admin.php';
require_admin();

$pdo = db();
ml_require_tables($pdo);

// ---- start a training job (controlled: fixed allow-list, CSRF, one job at a time, runs inside the ML service) ----
if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);
    if ($action === 'train') {
        $source = post_str('source', 10);
        $res = MlClient::startTraining($source);
        if ($res['status'] === 'ok') {
            error_log('UniAssist: administrator "' . admin_display_name() . '" started ML training (source ' . $source . ')');
            set_flash('success', 'Training started. This page shows the progress.');
        } elseif (isset($res['http']) && $res['http'] === 409) {
            set_flash('warning', 'A training job is already running.');
        } elseif (isset($res['http']) && $res['http'] === 401) {
            set_flash('error', 'The ML service rejected the request: ML_API_TOKEN in config/ml.php must equal UNIASSIST_ML_TOKEN of the ML service.');
        } else {
            set_flash('error', isset($res['error']) ? $res['error'] : 'Training could not be started.');
        }
    } elseif ($action === 'reload') {
        $res = MlClient::reload();
        MlClient::clearCooldown();
        set_flash($res['status'] === 'ok' ? 'success' : 'error', $res['status'] === 'ok' ? 'The active model was reloaded.' : (isset($res['error']) ? $res['error'] : 'Reload failed.'));
    }
    redirect('ml.php');
}

$health = MlClient::health();
$serviceUp = $health['status'] !== 'unavailable' && isset($health['data']);
$hd = $serviceUp && isset($health['data']) ? $health['data'] : array();
$modelLoaded = !empty($hd['model_loaded']);
$info = MlClient::modelInfo();
$id = ($info['status'] === 'ok') ? $info['data'] : array();
$meta = ml_read_json('model_metadata.json');       // the files are the source of truth even when the service is down
$eval = ml_read_json('evaluation_results.json');
$threshold = isset($id['confidence_threshold']) ? $id['confidence_threshold'] : ($meta ? $meta['tuned_threshold'] : null);
$thresholdSource = isset($id['threshold_source']) ? $id['threshold_source'] : '';

$train = MlClient::trainStatus();
$trainState = ($train['status'] === 'ok' && isset($train['data']['state'])) ? (string) $train['data']['state'] : 'unknown';
$trainMsg = ($train['status'] === 'ok' && isset($train['data']['message'])) ? (string) $train['data']['message'] : '';
$trainLog = ($train['status'] === 'ok' && isset($train['data']['log']) && is_array($train['data']['log'])) ? $train['data']['log'] : array();

$counts = $pdo->query('SELECT SUM(is_approved = 1) AS ok, SUM(is_approved = 0) AS pending, COUNT(*) AS total FROM ml_training_examples')->fetch();

// ---- question tester ----
$cats = array();
foreach ($pdo->query('SELECT id, category_name FROM chatbot_categories ORDER BY id')->fetchAll() as $c) {
    $cats[(int) $c['id']] = $c['category_name'];
}
$testQ = get_str('test', 300);
$testCtx = get_int('ctx', 0);
$test = null;
if ($testQ !== '') {
    $ctx = array('category_id' => $testCtx > 0 ? $testCtx : null, 'rule_id' => null);
    $test = hybrid_resolve($pdo, $testQ, $ctx);
    $test['ml_info'] = MlClient::predict($testQ, false);               // always show what the model thinks, even for deterministic answers
    $test['rule_all'] = RuleMatcher::best(fetch_active_rules($pdo), $testQ, $ctx['category_id']);
}

$pageTitle = 'Machine learning';
$activePage = 'ml';
require __DIR__ . '/../includes/header.php';
?>
<p class="lead">The student assistant is a <strong>hybrid</strong> chatbot: buttons, exact keywords and priority rules are answered by the rule engine; other questions are classified by a supervised model (TF-IDF + Logistic Regression). The model only chooses a <em>topic</em> - the answer text always comes from the database.</p>

<section class="stat-grid">
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-server"></i></span>
        <span class="stat-value"><?= $serviceUp ? 'Online' : 'Offline' ?></span><span class="stat-label">ML service</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-brain"></i></span>
        <span class="stat-value"><?= $modelLoaded ? 'Loaded' : ($meta ? 'Not loaded' : 'Not trained') ?></span><span class="stat-label">Model status</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-code-branch"></i></span>
        <span class="stat-value"><?= e($meta ? $meta['model_version'] : '-') ?></span><span class="stat-label">Model version</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-bullseye"></i></span>
        <span class="stat-value"><?= $eval ? e(ml_pct($eval['accuracy'])) : '-' ?></span><span class="stat-label">Accuracy (unseen test set)</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-scale-balanced"></i></span>
        <span class="stat-value"><?= $eval ? e(ml_pct($eval['macro']['f1'])) : '-' ?></span><span class="stat-label">Macro F1</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-chart-simple"></i></span>
        <span class="stat-value"><?= $eval ? e(ml_pct($eval['weighted']['f1'])) : '-' ?></span><span class="stat-label">Weighted F1</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-sliders"></i></span>
        <span class="stat-value"><?= $threshold !== null ? e(number_format((float) $threshold, 2)) : '-' ?></span><span class="stat-label">Confidence threshold</span></div>
    <div class="stat-card"><span class="stat-icon"><i class="fa-solid fa-database"></i></span>
        <span class="stat-value"><?= $meta ? (int) $meta['dataset']['rows_used'] : '-' ?></span><span class="stat-label">Training examples used</span></div>
</section>

<section class="grid-2">
    <div class="card">
        <h2>Model details</h2>
        <?php if (!$meta): ?>
            <p class="muted">The model has not been trained yet. Run <code>python train_model.py</code> in the <code>ml</code> folder, or use the Train button.</p>
        <?php else: ?>
            <table class="table table-compact"><tbody>
                <tr><th>Algorithm</th><td><?= e($meta['algorithm']) ?></td></tr>
                <tr><th>Last trained</th><td><?= e(str_replace('T', ' ', rtrim($meta['trained_at'], 'Z'))) ?> UTC</td></tr>
                <tr><th>Intents</th><td><?= (int) $meta['dataset']['intent_count'] ?></td></tr>
                <tr><th>Distinct questions</th><td><?= (int) $meta['dataset']['distinct_questions'] ?> (train <?= (int) $meta['dataset']['train_rows'] ?> / unseen test <?= (int) $meta['dataset']['test_rows'] ?>)</td></tr>
                <tr><th>Threshold</th><td><?= e(number_format((float) $meta['tuned_threshold'], 2)) ?> <span class="muted">- <?= e($thresholdSource !== '' ? $thresholdSource : $meta['threshold_reason']) ?></span></td></tr>
                <tr><th>Training data</th><td><?= (int) $counts['ok'] ?> approved, <?= (int) $counts['pending'] ?> pending review in the database</td></tr>
            </tbody></table>
            <p class="hint">Accuracy is measured on questions the model never saw during training (see <a href="ml_evaluation.php">Model Evaluation</a>). A confidence score is the model's own estimate, not a guarantee.</p>
        <?php endif; ?>
        <?php if (!$serviceUp): ?>
            <div class="test-result miss"><strong>The ML service is not reachable.</strong> The chatbot keeps working with its rules. Start the service: <code>python app.py</code> (folder <code>ml</code>).</div>
        <?php elseif (!$modelLoaded): ?>
            <div class="test-result miss"><strong>The service is running but has no model.</strong> Train one below. Until then the rules answer everything.</div>
        <?php endif; ?>
    </div>

    <div class="card" id="mlTrainPanel" data-state="<?= e($trainState) ?>">
        <h2>Train / retrain the model</h2>
        <p class="hint">Uses only <strong>approved</strong> examples. A new model replaces the active one only if it passes the quality gate; the previous model is archived in <code>ml/models/archive</code>. Only one job can run at a time.</p>
        <form method="post" action="ml.php" class="inline-form wrap-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="train">
            <select name="source" aria-label="Training data source">
                <option value="db">Approved examples in the database (recommended)</option>
                <option value="both">Starter CSV + database</option>
                <option value="csv">Starter CSV file only</option>
            </select>
            <button type="submit" class="btn btn-primary" <?= ($trainState === 'running' || !$serviceUp) ? 'disabled' : '' ?>><i class="fa-solid fa-play"></i> Start training</button>
        </form>
        <p><strong>Status:</strong> <span id="mlTrainState"><?= e($trainMsg !== '' ? $trainMsg : ($trainState === 'unknown' ? 'Service offline' : $trainState)) ?></span></p>
        <pre id="mlTrainLog" class="log-box"><?= e(implode("\n", $trainLog)) ?></pre>
        <form method="post" action="ml.php" class="inline">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="reload">
            <button type="submit" class="btn btn-sm" <?= $serviceUp ? '' : 'disabled' ?>><i class="fa-solid fa-rotate"></i> Reload active model</button>
        </form>
    </div>
</section>

<div class="card" id="tester">
    <h2><i class="fa-solid fa-vial"></i> Hybrid question tester</h2>
    <p class="hint">Shows exactly how the chatbot would decide, without saving anything. The ML prediction is always displayed so you can compare it with the rules.</p>
    <form method="get" action="ml.php#tester" class="inline-form wrap-form">
        <input type="text" name="test" value="<?= e($testQ) ?>" maxlength="300" placeholder="e.g. how can I enrol for my semester" aria-label="Question to test">
        <select name="ctx" aria-label="Previous category (context)">
            <option value="0">No previous topic</option>
            <?php foreach ($cats as $cid => $cname): ?>
                <option value="<?= (int) $cid ?>" <?= $cid === $testCtx ? 'selected' : '' ?>>After: <?= e($cname) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary">Test</button>
    </form>
    <?php if ($test): $mi = $test['ml_info']; ?>
        <div class="test-result <?= $test['rule'] ? 'ok' : 'miss' ?>">
            <strong>Final decision: <?= e(array('rule' => 'Rule engine', 'ml' => 'Machine learning', 'rule_secondary' => 'Rule engine (secondary, model unsure)', 'fallback' => 'Fallback message')[$test['method']]) ?></strong>
            <?php if ($test['rule']): ?> - rule #<?= (int) $test['rule']['id'] ?> in <strong><?= e(isset($cats[(int) $test['rule']['category_id']]) ? $cats[(int) $test['rule']['category_id']] : '?') ?></strong><?php endif; ?>
            <ol class="plain-list">
                <?php foreach ($test['trace'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
            </ol>
        </div>
        <div class="table-wrap"><table class="table table-compact">
            <thead><tr><th colspan="3">Model prediction</th></tr></thead>
            <tbody>
            <?php if ($mi['status'] === 'ok'): ?>
                <tr><th>Predicted intent</th><td colspan="2"><strong><?= e($mi['intent']) ?></strong> - confidence <?= e(number_format($mi['confidence'], 3)) ?>,
                    threshold <?= e(number_format($mi['threshold'], 2)) ?> -> <span class="badge <?= $mi['accepted'] ? 'badge-ok' : 'badge-warn' ?>"><?= $mi['accepted'] ? 'threshold met' : 'below threshold' ?></span></td></tr>
                <?php foreach ($mi['top'] as $i => $t): ?>
                    <tr><td><?= (int) ($i + 1) ?></td><td><?= e($t['intent']) ?></td><td class="num"><?= e(number_format($t['confidence'], 3)) ?></td></tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr><td colspan="3" class="muted"><?= e($mi['error']) ?></td></tr>
            <?php endif; ?>
                <tr><th>Rule matcher alone</th><td colspan="2"><?= $test['rule_all'] ? 'rule #' . (int) $test['rule_all']['id'] . ' (' . e(isset($cats[(int) $test['rule_all']['category_id']]) ? $cats[(int) $test['rule_all']['category_id']] : '?') . ', score ' . (int) $test['rule_all']['score'] . ')' : 'no rule matches' ?></td></tr>
            </tbody>
        </table></div>
        <p class="hint">Logistic Regression does not fully explain a prediction; the top predictions only show how the model ranked the topics.</p>
    <?php endif; ?>
</div>
<script src="../assets/js/admin-ml.js"></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
