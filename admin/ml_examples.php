<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ml_admin.php';
require_admin();

$pdo = db();
ml_require_tables($pdo);
$intents = ml_intents($pdo);
$errors = array();

const ML_IMPORT_MAX_BYTES = 1048576;
const ML_IMPORT_MAX_ROWS = 5000;

/** Make a cell safe to open in Excel (prevents formula injection). */
function csv_safe($v)
{
    $v = (string) $v;
    return ($v !== '' && strpos("=+-@\t\r", $v[0]) !== false) ? "'" . $v : $v;
}

$filterIntent = get_str('intent', 60);
$filterState = get_str('state', 10);          // approved | pending | ''
$search = get_str('q', 100);

function ex_where(array $intents, $filterIntent, $filterState, $search, array &$params)
{
    $w = array('1=1');
    if ($filterIntent !== '' && isset($intents[$filterIntent])) {
        $w[] = 'intent = ?';
        $params[] = $filterIntent;
    }
    if ($filterState === 'approved') {
        $w[] = 'is_approved = 1';
    } elseif ($filterState === 'pending') {
        $w[] = 'is_approved = 0';
    }
    if ($search !== '') {
        $w[] = "text LIKE ? ESCAPE '|'";
        $params[] = '%' . like_escape($search) . '%';
    }
    return implode(' AND ', $w);
}

// ---- export (GET) ----
if (get_int('export') === 1) {
    $params = array();
    $where = ex_where($intents, $filterIntent, $filterState, $search, $params);
    $stmt = $pdo->prepare('SELECT text, intent, is_approved, source FROM ml_training_examples WHERE ' . $where . ' ORDER BY intent, id');
    $stmt->execute($params);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="uniassist_training_examples.csv"');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fputcsv($out, array('text', 'intent', 'is_approved', 'source'));
    while ($r = $stmt->fetch()) {
        fputcsv($out, array(csv_safe($r['text']), $r['intent'], (int) $r['is_approved'], $r['source']));
    }
    fclose($out);
    exit;
}

$form = array('id' => 0, 'text' => '', 'intent' => '', 'is_approved' => 1);
$showForm = get_int('new') === 1 || get_int('edit') > 0;

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);
    $back = 'ml_examples.php?' . http_build_query(array_filter(array('intent' => post_str('f_intent', 60), 'state' => post_str('f_state', 10), 'q' => post_str('f_q', 100))));
    try {
        if ($action === 'save') {
            $form = array('id' => post_int('id'), 'text' => post_str('text', 300), 'intent' => post_str('intent', 60), 'is_approved' => isset($_POST['is_approved']) ? 1 : 0);
            $norm = normalize_text($form['text']);
            if ($norm === '') {
                $errors[] = 'Please type the question.';
            }
            if (!isset($intents[$form['intent']])) {
                $errors[] = 'Please choose an intent.';
            }
            if (empty($errors)) {
                $dup = $pdo->prepare('SELECT id, intent FROM ml_training_examples WHERE text_norm = ? AND id <> ?');
                $dup->execute(array($norm, $form['id']));
                if ($row = $dup->fetch()) {
                    $errors[] = 'This question already exists (#' . (int) $row['id'] . ', intent ' . $row['intent'] . ').';
                }
            }
            if (empty($errors)) {
                if ($form['id'] > 0) {
                    $pdo->prepare('UPDATE ml_training_examples SET text = ?, text_norm = ?, intent = ?, is_approved = ? WHERE id = ?')
                        ->execute(array($form['text'], $norm, $form['intent'], $form['is_approved'], $form['id']));
                    set_flash('success', 'Example updated.');
                } else {
                    $pdo->prepare('INSERT INTO ml_training_examples (text, text_norm, intent, is_approved, source) VALUES (?, ?, ?, ?, ?)')
                        ->execute(array($form['text'], $norm, $form['intent'], $form['is_approved'], 'admin'));
                    set_flash('success', 'Example added.');
                }
                redirect($back);
            }
            $showForm = true;
        } elseif ($action === 'toggle') {
            $pdo->prepare('UPDATE ml_training_examples SET is_approved = 1 - is_approved WHERE id = ?')->execute(array(post_int('id')));
            redirect($back);
        } elseif ($action === 'delete') {
            $pdo->prepare('DELETE FROM ml_training_examples WHERE id = ?')->execute(array(post_int('id')));
            set_flash('success', 'Example deleted.');
            redirect($back);
        } elseif ($action === 'approve_pending') {
            $n = $pdo->exec('UPDATE ml_training_examples SET is_approved = 1 WHERE is_approved = 0');
            set_flash('success', (int) $n . ' pending example(s) approved.');
            redirect($back);
        } elseif ($action === 'import') {
            $approve = isset($_POST['approve_import']) ? 1 : 0;
            $f = isset($_FILES['csv_file']) ? $_FILES['csv_file'] : null;
            if (!$f || $f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
                $errors[] = 'Please choose a CSV file.';
            } elseif ($f['size'] > ML_IMPORT_MAX_BYTES) {
                $errors[] = 'The file is larger than 1 MB.';
            } elseif (strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION)) !== 'csv') {
                $errors[] = 'Only .csv files are accepted.';
            } else {
                $fh = fopen($f['tmp_name'], 'r');
                $head = fgetcsv($fh);
                if (is_array($head) && isset($head[0])) {
                    $head[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $head[0]);
                }
                $cols = is_array($head) ? array_map(function ($h) { return strtolower(trim((string) $h)); }, $head) : array();
                $ti = array_search('text', $cols, true);
                $ii = array_search('intent', $cols, true);
                if ($ti === false || $ii === false) {
                    $errors[] = 'The first row must contain the column names "text" and "intent".';
                } else {
                    $ins = $pdo->prepare('INSERT IGNORE INTO ml_training_examples (text, text_norm, intent, is_approved, source) VALUES (?, ?, ?, ?, ?)');
                    $added = $skipped = $bad = 0;
                    $line = 1;
                    $problems = array();
                    $pdo->beginTransaction();
                    while (($row = fgetcsv($fh)) !== false) {
                        $line++;
                        if ($line - 1 > ML_IMPORT_MAX_ROWS) {
                            $problems[] = 'Stopped after ' . ML_IMPORT_MAX_ROWS . ' rows.';
                            break;
                        }
                        if (count($row) === 1 && trim((string) $row[0]) === '') {
                            continue;
                        }
                        $text = isset($row[$ti]) ? trim(str_replace("\0", '', (string) $row[$ti])) : '';
                        $intent = isset($row[$ii]) ? trim((string) $row[$ii]) : '';
                        $norm = normalize_text($text);
                        if ($norm === '' || mb_strlen($text, 'UTF-8') > 300 || !mb_check_encoding($text, 'UTF-8')) {
                            $bad++;
                            if (count($problems) < 8) { $problems[] = 'Line ' . $line . ': empty, too long (max 300) or invalid text.'; }
                            continue;
                        }
                        if (!isset($intents[$intent])) {
                            $bad++;
                            if (count($problems) < 8) { $problems[] = 'Line ' . $line . ': unknown intent "' . mb_substr($intent, 0, 40, 'UTF-8') . '".'; }
                            continue;
                        }
                        $ins->execute(array($text, $norm, $intent, $approve, 'csv_import'));
                        if ($ins->rowCount() > 0) { $added++; } else { $skipped++; }
                    }
                    $pdo->commit();
                    set_flash($bad > 0 ? 'warning' : 'success', 'Import finished: ' . $added . ' added, ' . $skipped . ' already existed, ' . $bad . ' rejected.' . ($problems ? ' ' . implode(' ', $problems) : '') . ($approve ? '' : ' New examples are PENDING until you approve them.'));
                    redirect($back);
                }
                fclose($fh);
            }
        }
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('UniAssist ml_examples error: ' . $ex->getMessage());
        $errors[] = 'The database could not save the change.';
    }
}

if ($showForm && $form['id'] === 0 && get_int('edit') > 0 && !is_post()) {
    $stmt = $pdo->prepare('SELECT id, text, intent, is_approved FROM ml_training_examples WHERE id = ?');
    $stmt->execute(array(get_int('edit')));
    if ($row = $stmt->fetch()) {
        $form = array('id' => (int) $row['id'], 'text' => $row['text'], 'intent' => $row['intent'], 'is_approved' => (int) $row['is_approved']);
    }
}
if ($showForm && $form['text'] === '' && get_str('text', 300) !== '' && !is_post()) {
    $form['text'] = get_str('text', 300);
}

$perPage = 25;
$page = max(1, get_int('page', 1));
$params = array();
$where = ex_where($intents, $filterIntent, $filterState, $search, $params);
$cnt = $pdo->prepare('SELECT COUNT(*) FROM ml_training_examples WHERE ' . $where);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$stmt = $pdo->prepare('SELECT id, text, intent, is_approved, source, updated_at FROM ml_training_examples WHERE ' . $where . ' ORDER BY id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage));
$stmt->execute($params);
$rows = $stmt->fetchAll();

$summary = $pdo->query('SELECT intent, SUM(is_approved = 1) AS ok, SUM(is_approved = 0) AS pending FROM ml_training_examples GROUP BY intent')->fetchAll();
$sum = array();
foreach ($summary as $s) { $sum[$s['intent']] = $s; }

function ex_url(array $over = array())
{
    global $filterIntent, $filterState, $search, $page;
    $q = array_merge(array('intent' => $filterIntent, 'state' => $filterState, 'q' => $search, 'page' => $page), $over);
    return 'ml_examples.php?' . http_build_query(array_filter($q, function ($v) { return $v !== '' && $v !== 0 && $v !== null; }));
}

$pageTitle = 'Training Examples';
$activePage = 'ml_examples';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $er): ?><div class="flash flash-error"><span><?= e($er) ?></span></div><?php endforeach; ?>
<p class="lead">Labelled questions the model learns from. <strong>Only approved examples are used for training.</strong> Questions logged from students are never added automatically - review them under <a href="ml_review.php">Review Questions</a>. After changing examples, retrain on the <a href="ml.php">ML Overview</a> page.</p>

<div class="card">
    <h2>Examples by intent</h2>
    <div class="table-wrap"><table class="table table-compact">
        <thead><tr><th>Intent</th><th>Category</th><th class="num">Approved</th><th class="num">Pending</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($intents as $name => $i): $s = isset($sum[$name]) ? $sum[$name] : array('ok' => 0, 'pending' => 0); ?>
            <tr><td><?= e($name) ?></td><td><?= e($i['category_name']) ?></td><td class="num"><?= (int) $s['ok'] ?></td><td class="num"><?= (int) $s['pending'] ?></td>
                <td class="actions"><a class="btn btn-sm" href="<?= e(ex_url(array('intent' => $name, 'page' => 1))) ?>">View</a></td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</div>

<?php if ($showForm): ?>
<div class="card">
    <h2><?= $form['id'] > 0 ? 'Edit example #' . (int) $form['id'] : 'Add training example' ?></h2>
    <form method="post" action="ml_examples.php">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save">
        <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">
        <label for="text">Student question</label>
        <input type="text" id="text" name="text" maxlength="300" required value="<?= e($form['text']) ?>" placeholder="e.g. how can I enrol for my semester">
        <div class="form-row">
            <div><label for="intent">Intent</label>
                <select id="intent" name="intent" required>
                    <option value="">- choose -</option>
                    <?php foreach ($intents as $name => $i): ?><option value="<?= e($name) ?>" <?= $name === $form['intent'] ? 'selected' : '' ?>><?= e($name) ?> (<?= e($i['category_name']) ?>)</option><?php endforeach; ?>
                </select></div>
            <div class="check-field"><label><input type="checkbox" name="is_approved" value="1" <?= $form['is_approved'] ? 'checked' : '' ?>> Approved for training</label></div>
        </div>
        <div class="form-actions"><button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save</button> <a class="btn" href="ml_examples.php">Cancel</a></div>
    </form>
</div>
<?php else: ?>
<div class="card toolbar">
    <a class="btn btn-primary" href="ml_examples.php?new=1"><i class="fa-solid fa-plus"></i> Add example</a>
    <form method="get" action="ml_examples.php" class="inline-form grow">
        <select name="intent" aria-label="Intent" data-autosubmit>
            <option value="">All intents</option>
            <?php foreach ($intents as $name => $i): ?><option value="<?= e($name) ?>" <?= $name === $filterIntent ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
        </select>
        <select name="state" aria-label="Status" data-autosubmit>
            <option value="">Approved + pending</option>
            <option value="approved" <?= $filterState === 'approved' ? 'selected' : '' ?>>Approved</option>
            <option value="pending" <?= $filterState === 'pending' ? 'selected' : '' ?>>Pending</option>
        </select>
        <input type="search" name="q" value="<?= e($search) ?>" placeholder="Search questions" aria-label="Search">
        <button type="submit" class="btn"><i class="fa-solid fa-magnifying-glass"></i></button>
    </form>
    <a class="btn" href="<?= e(ex_url(array('export' => 1, 'page' => 1))) ?>"><i class="fa-solid fa-file-export"></i> Export CSV</a>
</div>
<?php endif; ?>

<div class="card">
    <h2>Examples (<?= (int) $total ?>)</h2>
    <?php if (empty($rows)): ?><p class="muted empty">No examples found.</p><?php else: ?>
    <div class="table-wrap"><table class="table">
        <thead><tr><th>#</th><th>Question</th><th>Intent</th><th>Status</th><th>Source</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr class="<?= $r['is_approved'] ? '' : 'row-off' ?>">
                <td><?= (int) $r['id'] ?></td><td class="wrap"><?= e($r['text']) ?></td><td><?= e($r['intent']) ?></td>
                <td><span class="badge <?= $r['is_approved'] ? 'badge-ok' : 'badge-warn' ?>"><?= $r['is_approved'] ? 'Approved' : 'Pending' ?></span></td>
                <td class="muted"><?= e($r['source']) ?></td>
                <td class="actions">
                    <a class="btn btn-sm" href="ml_examples.php?edit=<?= (int) $r['id'] ?>" title="Edit"><i class="fa-solid fa-pen"></i></a>
                    <form method="post" action="ml_examples.php" class="inline"><?= csrf_field() ?>
                        <input type="hidden" name="action" value="toggle"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="f_intent" value="<?= e($filterIntent) ?>"><input type="hidden" name="f_state" value="<?= e($filterState) ?>"><input type="hidden" name="f_q" value="<?= e($search) ?>">
                        <button type="submit" class="btn btn-sm" title="Approve / reject"><i class="fa-solid fa-check"></i></button></form>
                    <form method="post" action="ml_examples.php" class="inline" data-confirm="Delete example #<?= (int) $r['id'] ?>?"><?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                        <input type="hidden" name="f_intent" value="<?= e($filterIntent) ?>"><input type="hidden" name="f_state" value="<?= e($filterState) ?>"><input type="hidden" name="f_q" value="<?= e($search) ?>">
                        <button type="submit" class="btn btn-sm btn-danger" title="Delete"><i class="fa-solid fa-trash"></i></button></form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if ($pages > 1): ?>
    <nav class="pager"><?php if ($page > 1): ?><a class="btn btn-sm" href="<?= e(ex_url(array('page' => $page - 1))) ?>">&laquo; Prev</a><?php endif; ?>
        <span>Page <?= (int) $page ?> of <?= (int) $pages ?></span>
        <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= e(ex_url(array('page' => $page + 1))) ?>">Next &raquo;</a><?php endif; ?></nav>
    <?php endif; endif; ?>
</div>

<div class="card">
    <h2>Import CSV</h2>
    <p class="hint">Columns: <code>text,intent</code> (max 1 MB, 5000 rows, 300 characters per question). Unknown intents and empty rows are rejected; questions that already exist are skipped.</p>
    <form method="post" action="ml_examples.php" enctype="multipart/form-data" class="inline-form wrap-form">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="import">
        <input type="file" name="csv_file" accept=".csv,text/csv" required>
        <label><input type="checkbox" name="approve_import" value="1"> Mark as approved (only if you have reviewed the file)</label>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-file-import"></i> Import</button>
    </form>
    <form method="post" action="ml_examples.php" class="inline" data-confirm="Approve ALL pending examples?"><?= csrf_field() ?>
        <input type="hidden" name="action" value="approve_pending">
        <button type="submit" class="btn btn-sm"><i class="fa-solid fa-check-double"></i> Approve all pending</button></form>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
