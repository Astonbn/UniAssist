<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/matcher.php';
require_once __DIR__ . '/../includes/chat_service.php';
require_admin();

$pdo = db();
$errors = array();

$categories = $pdo->query('SELECT id, category_name FROM chatbot_categories ORDER BY id')->fetchAll();
$catNames = array();
foreach ($categories as $c) {
    $catNames[(int) $c['id']] = $c['category_name'];
}

/** Escape LIKE wildcards with "|" (used together with ESCAPE '|'). */
function like_escape($text)
{
    return str_replace(array('|', '%', '_'), array('||', '|%', '|_'), $text);
}

/** Clean "a, b\nc" into "a, b, c" (trimmed, unique, case-insensitive). */
function clean_keywords($raw)
{
    $parts = preg_split('/[,\n\r]+/', (string) $raw);
    $out = array();
    $seen = array();
    foreach ($parts === false ? array() : $parts as $p) {
        $p = trim(preg_replace('/\s+/u', ' ', $p));
        $key = mb_strtolower($p, 'UTF-8');
        if ($p !== '' && !isset($seen[$key])) {
            $seen[$key] = true;
            $out[] = $p;
        }
    }
    return implode(', ', $out);
}

$form = array('id' => 0, 'category_id' => 0, 'keyword' => '', 'response' => '', 'priority' => 2, 'is_active' => 1);
$showForm = false;

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);
    $back = 'rules.php' . (post_int('filter_category') > 0 ? '?category_id=' . post_int('filter_category') : '');

    try {
        if ($action === 'save') {
            $showForm = true;
            $form['id'] = post_int('id');
            $form['category_id'] = post_int('category_id');
            $form['keyword'] = clean_keywords(post_str('keyword', 5000));
            $form['response'] = post_str('response', 5000);
            $form['priority'] = post_int('priority', 2);
            $form['is_active'] = isset($_POST['is_active']) ? 1 : 0;

            if (!isset($catNames[$form['category_id']])) {
                $errors[] = 'Please choose a category.';
            }
            if (count(RuleMatcher::splitKeywords($form['keyword'])) === 0) {
                $errors[] = 'Add at least one keyword or phrase (separate several with commas).';
            }
            if ($form['response'] === '') {
                $errors[] = 'The response text cannot be empty.';
            }
            if ($form['priority'] < 0 || $form['priority'] > 50) {
                $errors[] = 'Priority must be a number from 0 to 50.';
            }

            if (empty($errors)) {
                if ($form['id'] > 0) {
                    $stmt = $pdo->prepare('UPDATE chatbot_rules SET category_id = ?, keyword = ?, response = ?, priority = ?, is_active = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
                    $stmt->execute(array($form['category_id'], $form['keyword'], $form['response'], $form['priority'], $form['is_active'], $form['id']));
                    set_flash('success', 'Rule updated.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO chatbot_rules (category_id, keyword, response, priority, is_active) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute(array($form['category_id'], $form['keyword'], $form['response'], $form['priority'], $form['is_active']));
                    set_flash('success', 'Rule added. Use "Test a question" below to check it.');
                }
                redirect('rules.php?category_id=' . $form['category_id']);
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM chatbot_rules WHERE id = ?');
            $stmt->execute(array(post_int('id')));
            set_flash('success', 'Rule deleted.');
            redirect($back);
        } elseif ($action === 'toggle') {
            $stmt = $pdo->prepare('UPDATE chatbot_rules SET is_active = 1 - is_active, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            $stmt->execute(array(post_int('id')));
            set_flash('success', 'Rule status changed.');
            redirect($back);
        }
    } catch (PDOException $ex) {
        error_log('UniAssist rules error: ' . $ex->getMessage());
        $errors[] = 'Database error. The change was not saved.';
    }
}

// New / edit form via GET
if (!is_post()) {
    if (get_int('edit') > 0) {
        $stmt = $pdo->prepare('SELECT id, category_id, keyword, response, priority, is_active FROM chatbot_rules WHERE id = ?');
        $stmt->execute(array(get_int('edit')));
        $row = $stmt->fetch();
        if ($row) {
            $form = array(
                'id' => (int) $row['id'], 'category_id' => (int) $row['category_id'], 'keyword' => $row['keyword'],
                'response' => $row['response'], 'priority' => (int) $row['priority'], 'is_active' => (int) $row['is_active'],
            );
            $showForm = true;
        }
    } elseif (get_int('new') === 1) {
        $showForm = true;
        $form['keyword'] = get_str('keyword', 300);
        $form['category_id'] = get_int('category_id');
    }
}

// Filters + pagination
$filterCategory = get_int('category_id');
$search = get_str('q', 100);
$page = max(1, get_int('page', 1));
$perPage = 25;

$where = array();
$params = array();
if ($filterCategory > 0) {
    $where[] = 'r.category_id = ?';
    $params[] = $filterCategory;
}
if ($search !== '') {
    $where[] = "(r.keyword LIKE ? ESCAPE '|' OR r.response LIKE ? ESCAPE '|')";
    $like = '%' . like_escape($search) . '%';
    $params[] = $like;
    $params[] = $like;
}
$whereSql = empty($where) ? '' : ' WHERE ' . implode(' AND ', $where);

$stmt = $pdo->prepare('SELECT COUNT(*) FROM chatbot_rules r' . $whereSql);
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    'SELECT r.id, r.category_id, r.keyword, r.response, r.priority, r.is_active, c.category_name
     FROM chatbot_rules r JOIN chatbot_categories c ON c.id = r.category_id'
    . $whereSql . ' ORDER BY r.category_id, r.id LIMIT ' . (int) $perPage . ' OFFSET ' . (int) $offset
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Question tester
$testQuestion = get_str('test', 300);
$testContext = get_int('ctx');
$testResult = null;
$testRan = false;
if ($testQuestion !== '') {
    $testRan = true;
    $testResult = RuleMatcher::best(fetch_active_rules($pdo), $testQuestion, $testContext > 0 ? $testContext : null);
}

function page_url($page, $filterCategory, $search)
{
    $q = array('page' => $page);
    if ($filterCategory > 0) { $q['category_id'] = $filterCategory; }
    if ($search !== '') { $q['q'] = $search; }
    return 'rules.php?' . http_build_query($q);
}

$pageTitle = 'Chatbot Rules';
$activePage = 'rules';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="flash flash-error" role="alert"><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<?php if ($showForm): ?>
<div class="card" id="ruleForm">
    <h2><?= $form['id'] > 0 ? 'Edit rule #' . (int) $form['id'] : 'Add rule' ?></h2>
    <form method="post" action="rules.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

        <div class="form-row">
            <div>
                <label for="category_id">Category</label>
                <select id="category_id" name="category_id" required>
                    <option value="">- choose -</option>
                    <?php foreach ($categories as $c): ?>
                        <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === (int) $form['category_id'] ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="priority">Priority (0-50)</label>
                <input type="number" id="priority" name="priority" min="0" max="50" value="<?= (int) $form['priority'] ?>">
            </div>
            <div class="check-field">
                <label><input type="checkbox" name="is_active" value="1" <?= $form['is_active'] ? 'checked' : '' ?>> Active</label>
            </div>
        </div>

        <label for="keyword">Keywords and phrases <span class="muted">(separate with commas)</span></label>
        <textarea id="keyword" name="keyword" rows="4" maxlength="5000" required placeholder="how do i register, registration process, help me register"><?= e($form['keyword']) ?></textarea>
        <p class="hint">Add several variations. Matching ignores capital letters and punctuation. Single words of 4 letters or fewer (like <code>help</code>) only match when they are the whole message.</p>

        <label for="response">Response</label>
        <textarea id="response" name="response" rows="8" maxlength="5000" required data-counter="5000"><?= e($form['response']) ?></textarea>
        <p class="hint">
            Formatting: <code>**bold**</code>, lines starting with <code>- </code> make bullets, lines starting with <code>1. </code> make numbered steps.<br>
            Live data placeholders: <code>{{calendar}}</code>, <code>{{calendar:exam|break}}</code>, <code>{{contacts}}</code>, <code>{{contact:Finance}}</code>, <code>{{info:Title of an information entry}}</code>.
        </p>

        <div class="form-actions">
            <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save rule</button>
            <a class="btn" href="rules.php">Cancel</a>
        </div>
    </form>
</div>
<?php else: ?>
<div class="card toolbar">
    <a class="btn btn-primary" href="rules.php?new=1<?= $filterCategory > 0 ? '&amp;category_id=' . $filterCategory : '' ?>"><i class="fa-solid fa-plus"></i> Add rule</a>
    <form method="get" action="rules.php" class="inline-form grow">
        <select name="category_id" aria-label="Filter by category" data-autosubmit>
            <option value="0">All categories</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $filterCategory ? 'selected' : '' ?>><?= e($c['category_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search keywords or responses" aria-label="Search rules">
        <button type="submit" class="btn"><i class="fa-solid fa-magnifying-glass"></i> Search</button>
    </form>
</div>
<?php endif; ?>

<div class="card">
    <h2>Rules (<?= (int) $total ?>)</h2>
    <?php if (empty($rows)): ?>
        <p class="muted empty">No rules found.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>#</th><th>Category</th><th>Keywords</th><th>Response preview</th><th class="num">Priority</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr class="<?= $r['is_active'] ? '' : 'row-off' ?>">
                <td><?= (int) $r['id'] ?></td>
                <td><?= e($r['category_name']) ?></td>
                <td class="wrap"><?= e(mb_strimwidth($r['keyword'], 0, 130, '...', 'UTF-8')) ?></td>
                <td class="wrap muted"><?= e(mb_strimwidth(str_replace("\n", ' ', $r['response']), 0, 110, '...', 'UTF-8')) ?></td>
                <td class="num"><?= (int) $r['priority'] ?></td>
                <td><span class="badge <?= $r['is_active'] ? 'badge-ok' : 'badge-off' ?>"><?= $r['is_active'] ? 'Active' : 'Off' ?></span></td>
                <td class="actions">
                    <a class="btn btn-sm" href="rules.php?edit=<?= (int) $r['id'] ?>"><i class="fa-solid fa-pen"></i></a>
                    <form method="post" action="rules.php" class="inline">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="filter_category" value="<?= (int) $filterCategory ?>">
                        <button type="submit" class="btn btn-sm" title="Turn on/off"><i class="fa-solid fa-power-off"></i></button>
                    </form>
                    <form method="post" action="rules.php" class="inline" data-confirm="Delete rule #<?= (int) $r['id'] ?>?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="filter_category" value="<?= (int) $filterCategory ?>">
                        <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fa-solid fa-trash"></i></button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php if ($pages > 1): ?>
        <nav class="pager" aria-label="Pages">
            <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= e(page_url($page - 1, $filterCategory, $search)) ?>">&laquo; Prev</a><?php endif; ?>
            <span>Page <?= (int) $page ?> of <?= (int) $pages ?></span>
            <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= e(page_url($page + 1, $filterCategory, $search)) ?>">Next &raquo;</a><?php endif; ?>
        </nav>
    <?php endif; ?>
    <?php endif; ?>
</div>

<div class="card" id="tester">
    <h2><i class="fa-solid fa-vial"></i> Test a question</h2>
    <p class="hint">Type a student question to see which rule the chatbot would use. Optionally pick the category of the previous answer to test follow-up questions.</p>
    <form method="get" action="rules.php#tester" class="inline-form wrap-form">
        <input type="text" name="test" value="<?= e($testQuestion) ?>" maxlength="300" placeholder="e.g. how do i pay my fees" aria-label="Question to test">
        <select name="ctx" aria-label="Previous category (context)">
            <option value="0">No previous topic</option>
            <?php foreach ($categories as $c): ?>
                <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $testContext ? 'selected' : '' ?>>After: <?= e($c['category_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="btn btn-primary">Test</button>
    </form>
    <?php if ($testRan): ?>
        <?php if ($testResult): ?>
            <div class="test-result ok">
                <strong>Matches rule #<?= (int) $testResult['id'] ?></strong> in
                <strong><?= e(isset($catNames[(int) $testResult['category_id']]) ? $catNames[(int) $testResult['category_id']] : '?') ?></strong>
                (score <?= (int) $testResult['score'] ?>).
                <div class="muted"><?= e(mb_strimwidth(str_replace("\n", ' ', $testResult['response']), 0, 220, '...', 'UTF-8')) ?></div>
                <a href="rules.php?edit=<?= (int) $testResult['id'] ?>">Edit this rule</a>
            </div>
        <?php else: ?>
            <div class="test-result miss">
                <strong>No rule matches.</strong> The chatbot would show the fallback message.
                <a href="rules.php?new=1&amp;keyword=<?= e(rawurlencode($testQuestion)) ?>">Create a rule for this question</a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
