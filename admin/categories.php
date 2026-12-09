<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo = db();
$errors = array();
$form = array('id' => 0, 'category_name' => '', 'description' => '', 'icon' => 'fa-solid fa-circle-question');

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);

    try {
        if ($action === 'save') {
            $form['id'] = post_int('id');
            $form['category_name'] = post_str('category_name', 100);
            $form['description'] = post_str('description', 255);
            $form['icon'] = post_str('icon', 60);
            if ($form['icon'] === '') {
                $form['icon'] = 'fa-solid fa-circle-question';
            }

            if (mb_strlen($form['category_name'], 'UTF-8') < 2) {
                $errors[] = 'Category name must be at least 2 characters.';
            }
            if (!preg_match('/^[a-z0-9 \-]+$/i', $form['icon'])) {
                $errors[] = 'Icon may only contain letters, numbers, spaces and hyphens (e.g. "fa-solid fa-book").';
            }

            if (empty($errors)) {
                if ($form['id'] > 0) {
                    $stmt = $pdo->prepare('UPDATE chatbot_categories SET category_name = ?, description = ?, icon = ? WHERE id = ?');
                    $stmt->execute(array($form['category_name'], $form['description'], $form['icon'], $form['id']));
                    set_flash('success', 'Category updated.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO chatbot_categories (category_name, description, icon) VALUES (?, ?, ?)');
                    $stmt->execute(array($form['category_name'], $form['description'], $form['icon']));
                    set_flash('success', 'Category added. Now add rules and follow-up options for it.');
                }
                redirect('categories.php');
            }
        } elseif ($action === 'delete') {
            $id = post_int('id');
            $stmt = $pdo->prepare('SELECT category_name FROM chatbot_categories WHERE id = ?');
            $stmt->execute(array($id));
            $cat = $stmt->fetch();
            if (!$cat) {
                set_flash('error', 'Category not found.');
            } elseif ($cat['category_name'] === UNIASSIST_GENERAL_CATEGORY) {
                set_flash('error', 'The "General" category holds greetings and menus and cannot be deleted.');
            } else {
                $stmt = $pdo->prepare('DELETE FROM chatbot_categories WHERE id = ?');
                $stmt->execute(array($id));
                set_flash('success', 'Category deleted together with its rules and options.');
            }
            redirect('categories.php');
        }
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            $errors[] = 'A category with this name already exists.';
        } else {
            error_log('UniAssist categories error: ' . $ex->getMessage());
            $errors[] = 'Database error. The change was not saved.';
        }
    }
}

// Edit mode (GET ?edit=ID)
if (!is_post() && get_int('edit') > 0) {
    $stmt = $pdo->prepare('SELECT id, category_name, description, icon FROM chatbot_categories WHERE id = ?');
    $stmt->execute(array(get_int('edit')));
    $row = $stmt->fetch();
    if ($row) {
        $form = $row;
        $form['id'] = (int) $row['id'];
    }
}

$categories = $pdo->query(
    'SELECT c.id, c.category_name, c.description, c.icon,
            (SELECT COUNT(*) FROM chatbot_rules r WHERE r.category_id = c.id) AS rule_count,
            (SELECT COUNT(*) FROM chatbot_options o WHERE o.category_id = c.id) AS option_count
     FROM chatbot_categories c ORDER BY c.id'
)->fetchAll();

$pageTitle = 'Categories';
$activePage = 'categories';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="flash flash-error" role="alert"><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<section class="grid-2 grid-form-first">
    <div class="card">
        <h2><?= $form['id'] > 0 ? 'Edit category' : 'Add category' ?></h2>
        <form method="post" action="categories.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

            <label for="category_name">Category name</label>
            <input type="text" id="category_name" name="category_name" maxlength="100" required value="<?= e($form['category_name']) ?>">

            <label for="description">Description</label>
            <input type="text" id="description" name="description" maxlength="255" value="<?= e($form['description']) ?>">

            <label for="icon">Font Awesome icon classes</label>
            <div class="icon-field">
                <span class="icon-preview"><i id="iconPreview" class="<?= e($form['icon']) ?>"></i></span>
                <input type="text" id="icon" name="icon" maxlength="60" value="<?= e($form['icon']) ?>" data-icon-input>
            </div>
            <p class="hint">Example: <code>fa-solid fa-book-open</code>. Browse icons at fontawesome.com/icons (free set).</p>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save category</button>
                <?php if ($form['id'] > 0): ?><a class="btn" href="categories.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card card-note">
        <h2>How categories work</h2>
        <ul class="plain-list">
            <li>Each category (except <strong>General</strong>) becomes a clickable service card on the chatbot.</li>
            <li>Rules belong to a category. The category's <em>follow-up options</em> appear as buttons under every answer from that category.</li>
            <li>The card sends the category name as a message, so the category needs a rule with a keyword equal to its name (for example <code>tuition fees</code>).</li>
            <li>Deleting a category also deletes its rules and options.</li>
        </ul>
    </div>
</section>

<div class="card">
    <h2>All categories (<?= count($categories) ?>)</h2>
    <?php if (empty($categories)): ?>
        <p class="muted empty">No categories yet. Add the first one above.</p>
    <?php else: ?>
        <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Icon</th><th>Name</th><th>Description</th><th class="num">Rules</th><th class="num">Options</th><th>Actions</th></tr></thead>
            <tbody>
            <?php foreach ($categories as $c): ?>
                <tr>
                    <td class="icon-cell"><i class="<?= e($c['icon']) ?>"></i></td>
                    <td><strong><?= e($c['category_name']) ?></strong></td>
                    <td><?= e($c['description']) ?></td>
                    <td class="num"><a href="rules.php?category_id=<?= (int) $c['id'] ?>"><?= (int) $c['rule_count'] ?></a></td>
                    <td class="num"><a href="options.php?category_id=<?= (int) $c['id'] ?>"><?= (int) $c['option_count'] ?></a></td>
                    <td class="actions">
                        <a class="btn btn-sm" href="categories.php?edit=<?= (int) $c['id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                        <?php if ($c['category_name'] !== UNIASSIST_GENERAL_CATEGORY): ?>
                        <form method="post" action="categories.php" class="inline" data-confirm="Delete the category '<?= e($c['category_name']) ?>' and ALL of its rules and options?">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-danger"><i class="fa-solid fa-trash"></i> Delete</button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
