<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo = db();
$errors = array();
$form = array('id' => 0, 'event_name' => '', 'event_description' => '', 'event_date' => '', 'academic_year' => '');

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);

    try {
        if ($action === 'save') {
            $form['id'] = post_int('id');
            $form['event_name'] = post_str('event_name', 150);
            $form['event_description'] = post_str('event_description', 500);
            $form['event_date'] = post_str('event_date', 10);
            $form['academic_year'] = post_str('academic_year', 20);

            if ($form['event_name'] === '') {
                $errors[] = 'Event name is required.';
            }
            if (!is_valid_date($form['event_date'])) {
                $errors[] = 'Please enter a valid date.';
            }
            if (!preg_match('/^[0-9]{4}\s*\/\s*[0-9]{4}$|^[0-9]{4}$/', $form['academic_year'])) {
                $errors[] = 'Academic year must look like 2026/2027.';
            }

            if (empty($errors)) {
                $form['academic_year'] = preg_replace('/\s+/', '', $form['academic_year']);
                if ($form['id'] > 0) {
                    $stmt = $pdo->prepare('UPDATE academic_calendar SET event_name = ?, event_description = ?, event_date = ?, academic_year = ? WHERE id = ?');
                    $stmt->execute(array($form['event_name'], $form['event_description'], $form['event_date'], $form['academic_year'], $form['id']));
                    set_flash('success', 'Event updated.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO academic_calendar (event_name, event_description, event_date, academic_year) VALUES (?, ?, ?, ?)');
                    $stmt->execute(array($form['event_name'], $form['event_description'], $form['event_date'], $form['academic_year']));
                    set_flash('success', 'Event added.');
                }
                redirect('calendar.php');
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM academic_calendar WHERE id = ?');
            $stmt->execute(array(post_int('id')));
            set_flash('success', 'Event deleted.');
            redirect('calendar.php');
        }
    } catch (PDOException $ex) {
        error_log('UniAssist calendar error: ' . $ex->getMessage());
        $errors[] = 'Database error. The change was not saved.';
    }
}

if (!is_post() && get_int('edit') > 0) {
    $stmt = $pdo->prepare('SELECT id, event_name, event_description, event_date, academic_year FROM academic_calendar WHERE id = ?');
    $stmt->execute(array(get_int('edit')));
    $row = $stmt->fetch();
    if ($row) {
        $form = $row;
        $form['id'] = (int) $row['id'];
    }
}

$events = $pdo->query('SELECT id, event_name, event_description, event_date, academic_year FROM academic_calendar ORDER BY event_date, id')->fetchAll();

$pageTitle = 'Academic Calendar';
$activePage = 'calendar';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="flash flash-error" role="alert"><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<section class="grid-2 grid-form-first">
    <div class="card">
        <h2><?= $form['id'] > 0 ? 'Edit event' : 'Add event' ?></h2>
        <form method="post" action="calendar.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

            <label for="event_name">Event name</label>
            <input type="text" id="event_name" name="event_name" maxlength="150" required value="<?= e($form['event_name']) ?>">

            <div class="form-row">
                <div>
                    <label for="event_date">Date</label>
                    <input type="date" id="event_date" name="event_date" required value="<?= e($form['event_date']) ?>">
                </div>
                <div>
                    <label for="academic_year">Academic year</label>
                    <input type="text" id="academic_year" name="academic_year" maxlength="20" placeholder="2026/2027" required value="<?= e($form['academic_year']) ?>">
                </div>
            </div>

            <label for="event_description">Description (optional)</label>
            <textarea id="event_description" name="event_description" rows="3" maxlength="500"><?= e($form['event_description']) ?></textarea>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save event</button>
                <?php if ($form['id'] > 0): ?><a class="btn" href="calendar.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card card-note">
        <h2>Naming tips</h2>
        <p>The chatbot picks events by words in the <strong>event name</strong>:</p>
        <ul class="plain-list">
            <li><code>lectures</code> - semester dates (e.g. "Lectures Begin - Semester 2")</li>
            <li><code>registration</code> - registration periods and deadlines</li>
            <li><code>examinations</code> - examination periods; <code>examination entry</code> - exam entry deadline</li>
            <li><code>holiday</code>, <code>break</code> - holidays and academic breaks</li>
            <li><code>deadline</code> or <code>close</code> - important deadlines</li>
            <li><code>application</code>, <code>supplementary</code>, <code>results</code></li>
        </ul>
        <p class="hint">The seeded dates are labelled "(Sample)". Replace them with your university's official dates.</p>
    </div>
</section>

<div class="card">
    <h2>All events (<?= count($events) ?>)</h2>
    <?php if (empty($events)): ?>
        <p class="muted empty">No calendar events yet. The chatbot will tell students to consult the official academic calendar.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Date</th><th>Event</th><th>Academic year</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($events as $ev): ?>
            <tr>
                <td class="nowrap"><?= e($ev['event_date']) ?></td>
                <td><strong><?= e($ev['event_name']) ?></strong><?php if ($ev['event_description'] !== ''): ?><div class="muted small"><?= e($ev['event_description']) ?></div><?php endif; ?></td>
                <td><?= e($ev['academic_year']) ?></td>
                <td class="actions">
                    <a class="btn btn-sm" href="calendar.php?edit=<?= (int) $ev['id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                    <form method="post" action="calendar.php" class="inline" data-confirm="Delete '<?= e($ev['event_name']) ?>'?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $ev['id'] ?>">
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
