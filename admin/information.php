<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/functions.php';
require_admin();

$pdo = db();
$errors = array();
$form = array('id' => 0, 'information_category' => '', 'title' => '', 'content' => '');

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);

    try {
        if ($action === 'save') {
            $form['id'] = post_int('id');
            $form['information_category'] = post_str('information_category', 100);
            $form['title'] = post_str('title', 150);
            $form['content'] = post_str('content', 10000);

            if ($form['information_category'] === '') {
                $errors[] = 'Category is required (for example "Library" or "Registration").';
            }
            if ($form['title'] === '') {
                $errors[] = 'Title is required.';
            }
            if ($form['content'] === '') {
                $errors[] = 'Content is required.';
            }

            if (empty($errors)) {
                if ($form['id'] > 0) {
                    $stmt = $pdo->prepare('UPDATE university_information SET information_category = ?, title = ?, content = ?, last_updated = CURRENT_TIMESTAMP WHERE id = ?');
                    $stmt->execute(array($form['information_category'], $form['title'], $form['content'], $form['id']));
                    set_flash('success', 'Information updated.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO university_information (information_category, title, content) VALUES (?, ?, ?)');
                    $stmt->execute(array($form['information_category'], $form['title'], $form['content']));
                    set_flash('success', 'Information added.');
                }
                redirect('information.php');
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM university_information WHERE id = ?');
            $stmt->execute(array(post_int('id')));
            set_flash('success', 'Information deleted.');
            redirect('information.php');
        }
    } catch (PDOException $ex) {
        if ($ex->getCode() === '23000') {
            $errors[] = 'An entry with this category and title already exists.';
        } else {
            error_log('UniAssist information error: ' . $ex->getMessage());
            $errors[] = 'Database error. The change was not saved.';
        }
    }
}

if (!is_post() && get_int('edit') > 0) {
    $stmt = $pdo->prepare('SELECT id, information_category, title, content FROM university_information WHERE id = ?');
    $stmt->execute(array(get_int('edit')));
    $row = $stmt->fetch();
    if ($row) {
        $form = $row;
        $form['id'] = (int) $row['id'];
    }
}

$rows = $pdo->query('SELECT id, information_category, title, content, last_updated FROM university_information ORDER BY information_category, title')->fetchAll();
$categoryList = array();
foreach ($rows as $r) {
    $categoryList[$r['information_category']] = true;
}

$pageTitle = 'University Information';
$activePage = 'information';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="flash flash-error" role="alert"><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<section class="grid-2 grid-form-first">
    <div class="card">
        <h2><?= $form['id'] > 0 ? 'Edit entry' : 'Add entry' ?></h2>
        <form method="post" action="information.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

            <label for="information_category">Category</label>
            <input type="text" id="information_category" name="information_category" list="infoCategories" maxlength="100" required value="<?= e($form['information_category']) ?>">
            <datalist id="infoCategories">
                <?php foreach (array_keys($categoryList) as $cat): ?><option value="<?= e($cat) ?>"><?php endforeach; ?>
            </datalist>

            <label for="title">Title</label>
            <input type="text" id="title" name="title" maxlength="150" required value="<?= e($form['title']) ?>">

            <label for="content">Content</label>
            <textarea id="content" name="content" rows="8" maxlength="10000" required data-counter="10000"><?= e($form['content']) ?></textarea>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button>
                <?php if ($form['id'] > 0): ?><a class="btn" href="information.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card card-note">
        <h2>How this is used</h2>
        <ul class="plain-list">
            <li>Insert an entry into any rule response with <code>{{info:Exact Title}}</code>. Editing the entry here updates every answer that uses it.</li>
            <li><strong>Chatbot Setting</strong> entries <em>Welcome Message</em> and <em>Fallback Message</em> control the greeting and the "I couldn't find an answer" text.</li>
            <li><strong>Suggested Question</strong> entries (the title is the question) appear as clickable chips on the welcome screen.</li>
            <li>The other entries are open to the public through <code>api/information.php</code>. Do not store private data here.</li>
        </ul>
    </div>
</section>

<div class="card">
    <h2>All entries (<?= count($rows) ?>)</h2>
    <?php if (empty($rows)): ?>
        <p class="muted empty">No information entries yet.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Category</th><th>Title</th><th>Content</th><th>Updated</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><?= e($r['information_category']) ?></td>
                <td><strong><?= e($r['title']) ?></strong></td>
                <td class="wrap muted"><?= e(mb_strimwidth(str_replace("\n", ' ', $r['content']), 0, 110, '...', 'UTF-8')) ?></td>
                <td><?= e(substr((string) $r['last_updated'], 0, 10)) ?></td>
                <td class="actions">
                    <a class="btn btn-sm" href="information.php?edit=<?= (int) $r['id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                    <form method="post" action="information.php" class="inline" data-confirm="Delete '<?= e($r['title']) ?>'?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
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
