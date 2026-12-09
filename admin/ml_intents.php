<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ml_admin.php';
require_admin();

$pdo = db();
ml_require_tables($pdo);

if (is_post()) {
    verify_csrf();
    $id = post_int('id');
    $stmt = $pdo->prepare('SELECT id, category_id FROM ml_intents WHERE id = ?');
    $stmt->execute(array($id));
    $intent = $stmt->fetch();
    if (!$intent) {
        set_flash('error', 'Intent not found.');
    } else {
        $ruleId = post_int('default_rule_id');
        $ok = true;
        if ($ruleId > 0) {   // the default rule must belong to the intent's own category
            $chk = $pdo->prepare('SELECT COUNT(*) FROM chatbot_rules WHERE id = ? AND category_id = ?');
            $chk->execute(array($ruleId, $intent['category_id']));
            $ok = (int) $chk->fetchColumn() === 1;
        }
        if (!$ok) {
            set_flash('error', 'The default rule must belong to the intent\'s category.');
        } else {
            $pdo->prepare('UPDATE ml_intents SET default_rule_id = ?, description = ?, is_active = ? WHERE id = ?')
                ->execute(array($ruleId > 0 ? $ruleId : null, post_str('description', 255), isset($_POST['is_active']) ? 1 : 0, $id));
            set_flash('success', 'Intent mapping saved.');
        }
    }
    redirect('ml_intents.php');
}

$intents = ml_intents($pdo);
$rulesByCat = array();
foreach ($pdo->query('SELECT id, category_id, keyword FROM chatbot_rules WHERE is_active = 1 ORDER BY id')->fetchAll() as $r) {
    $rulesByCat[(int) $r['category_id']][] = $r;
}

$pageTitle = 'Intent Mapping';
$activePage = 'ml_intents';
require __DIR__ . '/../includes/header.php';
?>
<p class="lead">Each intent the model can predict is tied to <strong>one category</strong>. When the model is confident, the chatbot first looks for the most specific rule inside that category; if none matches, it uses the <strong>default rule</strong> chosen here. An intent that is switched off, or whose category has no active rules, is ignored and the rule engine answers instead.</p>
<div class="card">
    <div class="table-wrap"><table class="table">
        <thead><tr><th>Intent</th><th>Category</th><th>Default rule</th><th>Description</th><th>Active</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($intents as $name => $i): ?>
            <?php $fid = 'fi' . (int) $i['id']; ?>
            <tr>
                <td><strong><?= e($name) ?></strong></td>
                <td><?= e($i['category_name']) ?></td>
                <td><select name="default_rule_id" form="<?= e($fid) ?>" aria-label="Default rule for <?= e($name) ?>">
                    <option value="0">(first rule of the category)</option>
                    <?php foreach (isset($rulesByCat[(int) $i['category_id']]) ? $rulesByCat[(int) $i['category_id']] : array() as $r): ?>
                        <option value="<?= (int) $r['id'] ?>" <?= (int) $r['id'] === (int) $i['default_rule_id'] ? 'selected' : '' ?>>#<?= (int) $r['id'] ?> - <?= e(mb_strimwidth($r['keyword'], 0, 45, '...', 'UTF-8')) ?></option>
                    <?php endforeach; ?>
                </select></td>
                <td><input type="text" name="description" form="<?= e($fid) ?>" maxlength="255" value="<?= e($i['description']) ?>" aria-label="Description"></td>
                <td><input type="checkbox" name="is_active" form="<?= e($fid) ?>" value="1" <?= $i['is_active'] ? 'checked' : '' ?> aria-label="Active"></td>
                <td><form method="post" action="ml_intents.php" id="<?= e($fid) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
                    <button type="submit" class="btn btn-sm btn-primary">Save</button></form></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <p class="hint">New intents are added in <code>ml/data/intents.json</code> and the <code>ml_intents</code> table together with training examples (see the README), so the model and the database can never disagree about which labels exist.</p>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
