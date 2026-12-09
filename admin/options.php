<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/matcher.php';
require_once __DIR__ . '/../includes/chat_service.php';
require_admin();

$pdo = db();
$errors = array();

$categories = $pdo->query('SELECT id, category_name FROM chatbot_categories ORDER BY id')->fetchAll();
$categoryId = is_post() ? post_int('category_id') : get_int('category_id');
if ($categoryId <= 0 && !empty($categories)) {
    $categoryId = (int) $categories[0]['id'];
}

$form = array('id' => 0, 'option_title' => '', 'option_value' => '');

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);

    try {
        if ($action === 'save') {
            $form['id'] = post_int('id');
            $form['option_title'] = post_str('option_title', 100);
            $form['option_value'] = post_str('option_value', 255);

            if (mb_strlen($form['option_title'], 'UTF-8') < 2) {
                $errors[] = 'Button text must be at least 2 characters.';
            }
            if (normalize_text($form['option_value']) === '') {
                $errors[] = 'The message sent by the button cannot be empty.';
            }
            $check = $pdo->prepare('SELECT COUNT(*) FROM chatbot_categories WHERE id = ?');
            $check->execute(array($categoryId));
            if ((int) $check->fetchColumn() === 0) {
                $errors[] = 'Please choose a valid category.';
            }

            if (empty($errors)) {
                if ($form['id'] > 0) {
                    $stmt = $pdo->prepare('UPDATE chatbot_options SET option_title = ?, option_value = ? WHERE id = ? AND category_id = ?');
                    $stmt->execute(array($form['option_title'], $form['option_value'], $form['id'], $categoryId));
                    set_flash('success', 'Option updated.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO chatbot_options (category_id, option_title, option_value) VALUES (?, ?, ?)');
                    $stmt->execute(array($categoryId, $form['option_title'], $form['option_value']));
                    set_flash('success', 'Option added.');
                }
                redirect('options.php?category_id=' . $categoryId);
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM chatbot_options WHERE id = ? AND category_id = ?');
            $stmt->execute(array(post_int('id'), $categoryId));
            set_flash('success', 'Option deleted.');
            redirect('options.php?category_id=' . $categoryId);
        }
    } catch (PDOException $ex) {
        error_log('UniAssist options error: ' . $ex->getMessage());
        $errors[] = 'Database error. The change was not saved.';
    }
}

if (!is_post() && get_int('edit') > 0) {
    $stmt = $pdo->prepare('SELECT id, option_title, option_value FROM chatbot_options WHERE id = ? AND category_id = ?');
    $stmt->execute(array(get_int('edit'), $categoryId));
    $row = $stmt->fetch();
    if ($row) {
        $form = $row;
        $form['id'] = (int) $row['id'];
    }
}

$options = array();
if ($categoryId > 0) {
    $stmt = $pdo->prepare('SELECT id, option_title, option_value FROM chatbot_options WHERE category_id = ? ORDER BY id');
    $stmt->execute(array($categoryId));
    $options = $stmt->fetchAll();
}

// Show which rule each button will trigger (so broken buttons are easy to spot).
$rules = fetch_active_rules($pdo);
$ruleCat = array();
foreach ($categories as $c) {
    $ruleCat[(int) $c['id']] = $c['category_name'];
}
foreach ($options as $k => $opt) {
    $best = RuleMatcher::best($rules, $opt['option_value'], $categoryId);
    $options[$k]['match'] = $best ? ($ruleCat[(int) $best['category_id']] ?? '?') . ' / rule #' . (int) $best['id'] : null;
}

$pageTitle = 'Follow-up Options';
$activePage = 'options';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="flash flash-error" role="alert"><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<div class="card">
    <form method="get" action="options.php" class="inline-form">
        <label for="catPick">Category</label>
        <select id="catPick" name="category_id" data-autosubmit>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $categoryId ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn" type="submit">Show</button></noscript>
    </form>
    <p class="hint">Options are the buttons shown under the chatbot's answers for this category. A button sends its <em>message</em> to the chatbot, so that message must match a rule keyword.</p>
</div>

<section class="grid-2 grid-form-first">
    <div class="card">
        <h2><?= $form['id'] > 0 ? 'Edit option' : 'Add option' ?></h2>
        <form method="post" action="options.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
            <input type="hidden" name="category_id" value="<?= (int) $categoryId ?>">

            <label for="option_title">Button text</label>
            <input type="text" id="option_title" name="option_title" maxlength="100" required value="<?= e($form['option_title']) ?>">

            <label for="option_value">Message sent when clicked</label>
            <input type="text" id="option_value" name="option_value" maxlength="255" required value="<?= e($form['option_value']) ?>">
            <p class="hint">Use a phrase that exists as a keyword in a rule, e.g. <code>registration steps</code>.</p>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save option</button>
                <?php if ($form['id'] > 0): ?><a class="btn" href="options.php?category_id=<?= (int) $categoryId ?>">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>
</section>

<div class="card">
    <h2>Options for this category (<?= count($options) ?>)</h2>
    <?php if (empty($options)): ?>
        <p class="muted empty">This category has no follow-up buttons yet.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Button text</th><th>Message sent</th><th>Triggers</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($options as $o): ?>
                <tr>
                    <td><strong><?= e($o['option_title']) ?></strong></td>
                    <td><code><?= e($o['option_value']) ?></code></td>
                    <td><?php if ($o['match']): ?><span class="badge badge-ok"><?= e($o['match']) ?></span><?php else: ?><span class="badge badge-warn">No rule matches!</span><?php endif; ?></td>
                    <td class="actions">
                        <a class="btn btn-sm" href="options.php?category_id=<?= (int) $categoryId ?>&amp;edit=<?= (int) $o['id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                        <form method="post" action="options.php" class="inline" data-confirm="Delete this option?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
                            <input type="hidden" name="category_id" value="<?= (int) $categoryId ?>">
                            <button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-trash"></i></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
