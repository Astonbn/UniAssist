<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ml_admin.php';
require_admin();

$pdo = db();
ml_require_tables($pdo);
$intents = ml_intents($pdo);

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);
    $tab = post_str('tab', 10) === 'log' ? 'log' : 'review';
    if ($action === 'add') {
        $text = post_str('text', 300);
        $intent = post_str('intent', 60);
        $norm = normalize_text($text);
        if ($norm === '' || !isset($intents[$intent])) {
            set_flash('error', 'Choose an intent for the question.');
        } else {
            // The administrator has reviewed this question and chosen its label, so it is stored as approved.
            $stmt = $pdo->prepare('INSERT IGNORE INTO ml_training_examples (text, text_norm, intent, is_approved, source) VALUES (?, ?, ?, 1, ?)');
            $stmt->execute(array($text, $norm, $intent, 'logged_reviewed'));
            set_flash($stmt->rowCount() > 0 ? 'success' : 'info', $stmt->rowCount() > 0 ? 'Added to the approved training examples. Retrain to use it.' : 'That question is already a training example.');
        }
    }
    redirect('ml_review.php' . ($tab === 'log' ? '?tab=log' : ''));
}

$tab = get_str('tab', 10) === 'log' ? 'log' : 'review';
$review = array();
$logs = array();
if ($tab === 'review') {
    // unrecognised (fallback) or low-confidence (model rejected) questions that are not training examples yet
    $review = $pdo->query("SELECT l.message_text, COUNT(*) AS c, MAX(l.created_at) AS last_seen,
                                  SUM(l.was_matched = 0) AS unrecognised, SUM(l.ml_accepted = 0) AS low_conf,
                                  SUBSTRING_INDEX(GROUP_CONCAT(l.ml_intent ORDER BY l.id DESC SEPARATOR ','), ',', 1) AS last_intent,
                                  AVG(l.ml_confidence) AS avg_conf
                             FROM chatbot_logs l
                            WHERE (l.was_matched = 0 OR l.ml_accepted = 0)
                              AND NOT EXISTS (SELECT 1 FROM ml_training_examples e WHERE e.text_norm = l.message_text)
                            GROUP BY l.message_text ORDER BY c DESC, last_seen DESC LIMIT 100")->fetchAll();
} else {
    $logs = $pdo->query('SELECT created_at, message_text, method, ml_intent, ml_confidence, ml_accepted, ml_status FROM chatbot_logs ORDER BY id DESC LIMIT 100')->fetchAll();
}

$pageTitle = 'Review Questions';
$activePage = 'ml_review';
require __DIR__ . '/../includes/header.php';
$methodLabel = array('rule' => 'Rule', 'ml' => 'ML', 'rule_secondary' => 'Rule (ML unsure)', 'fallback' => 'Fallback');
?>
<p class="lead">Questions are stored anonymously (normalised text only). They are <strong>never</strong> used for training automatically: pick the right intent and approve a question to add it to the training set.</p>
<div class="card toolbar">
    <a class="btn <?= $tab === 'review' ? 'btn-primary' : '' ?>" href="ml_review.php">Needs review</a>
    <a class="btn <?= $tab === 'log' ? 'btn-primary' : '' ?>" href="ml_review.php?tab=log">Prediction log</a>
</div>

<?php if ($tab === 'review'): ?>
<div class="card">
    <h2>Unrecognised and low-confidence questions</h2>
    <?php if (empty($review)): ?><p class="muted empty">Nothing to review.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Question</th><th class="num">Times</th><th>Why</th><th>Model guess</th><th>Last seen</th><th>Approve as</th></tr></thead>
        <tbody>
        <?php foreach ($review as $r): $why = array(); if ((int) $r['unrecognised'] > 0) { $why[] = 'not recognised'; } if ((int) $r['low_conf'] > 0) { $why[] = 'low confidence'; } ?>
            <tr>
                <td class="wrap"><?= e($r['message_text']) ?></td>
                <td class="num"><?= (int) $r['c'] ?></td>
                <td><?= e(implode(', ', $why)) ?></td>
                <td><?= $r['last_intent'] ? e($r['last_intent']) . ' (' . e(number_format((float) $r['avg_conf'], 2)) . ')' : '-' ?></td>
                <td class="nowrap"><?= e(substr((string) $r['last_seen'], 0, 16)) ?></td>
                <td>
                    <form method="post" action="ml_review.php" class="inline-form">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="add"><input type="hidden" name="tab" value="review">
                        <input type="hidden" name="text" value="<?= e($r['message_text']) ?>">
                        <select name="intent" aria-label="Intent" required>
                            <option value="">intent...</option>
                            <?php foreach ($intents as $name => $i): ?><option value="<?= e($name) ?>"><?= e($name) ?></option><?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn-sm btn-primary"><i class="fa-solid fa-check"></i> Approve</button>
                    </form>
                    <a class="btn btn-sm" href="rules.php?new=1&amp;keyword=<?= e(rawurlencode($r['message_text'])) ?>">Or create a rule</a>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>
<?php else: ?>
<div class="card">
    <h2>Latest 100 interactions</h2>
    <?php if (empty($logs)): ?><p class="muted empty">No interactions yet.</p><?php else: ?>
    <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Time</th><th>Question</th><th>Recognised by</th><th>Predicted intent</th><th class="num">Confidence</th><th>Accepted</th><th>ML status</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $l): ?>
            <tr>
                <td class="nowrap"><?= e(substr((string) $l['created_at'], 0, 16)) ?></td>
                <td class="wrap"><?= e($l['message_text']) ?></td>
                <td><?= e(isset($methodLabel[$l['method']]) ? $methodLabel[$l['method']] : ($l['method'] ?: 'Rule (before upgrade)')) ?></td>
                <td><?= e($l['ml_intent'] ?: '-') ?></td>
                <td class="num"><?= $l['ml_confidence'] !== null ? e(number_format((float) $l['ml_confidence'], 3)) : '-' ?></td>
                <td><?= $l['ml_accepted'] === null ? '-' : ($l['ml_accepted'] ? 'yes' : 'no') ?></td>
                <td class="muted"><?= e($l['ml_status'] ?: '-') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
