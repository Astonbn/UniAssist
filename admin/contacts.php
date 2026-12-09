<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_admin();

$pdo = db();
$errors = array();
$form = array('id' => 0, 'department_name' => '', 'email' => '', 'phone' => '', 'office_location' => '', 'description' => '');

if (is_post()) {
    verify_csrf();
    $action = post_str('action', 20);

    try {
        if ($action === 'save') {
            $form['id'] = post_int('id');
            $form['department_name'] = post_str('department_name', 100);
            $form['email'] = post_str('email', 150);
            $form['phone'] = post_str('phone', 40);
            $form['office_location'] = post_str('office_location', 150);
            $form['description'] = post_str('description', 500);

            if (mb_strlen($form['department_name'], 'UTF-8') < 2) {
                $errors[] = 'Department name is required.';
            }
            if ($form['email'] !== '' && !filter_var($form['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[] = 'Please enter a valid email address or leave it empty.';
            }
            if ($form['phone'] !== '' && !preg_match('/^[0-9+()\-\s.\/]{3,40}$/', $form['phone'])) {
                $errors[] = 'Phone may only contain digits, spaces and + ( ) - . /';
            }

            if (empty($errors)) {
                if ($form['id'] > 0) {
                    $stmt = $pdo->prepare('UPDATE department_contacts SET department_name = ?, email = ?, phone = ?, office_location = ?, description = ? WHERE id = ?');
                    $stmt->execute(array($form['department_name'], $form['email'], $form['phone'], $form['office_location'], $form['description'], $form['id']));
                    set_flash('success', 'Contact updated.');
                } else {
                    $stmt = $pdo->prepare('INSERT INTO department_contacts (department_name, email, phone, office_location, description) VALUES (?, ?, ?, ?, ?)');
                    $stmt->execute(array($form['department_name'], $form['email'], $form['phone'], $form['office_location'], $form['description']));
                    set_flash('success', 'Contact added.');
                }
                redirect('contacts.php');
            }
        } elseif ($action === 'delete') {
            $stmt = $pdo->prepare('DELETE FROM department_contacts WHERE id = ?');
            $stmt->execute(array(post_int('id')));
            set_flash('success', 'Contact deleted.');
            redirect('contacts.php');
        }
    } catch (PDOException $ex) {
        error_log('UniAssist contacts error: ' . $ex->getMessage());
        $errors[] = 'Database error. The change was not saved.';
    }
}

if (!is_post() && get_int('edit') > 0) {
    $stmt = $pdo->prepare('SELECT id, department_name, email, phone, office_location, description FROM department_contacts WHERE id = ?');
    $stmt->execute(array(get_int('edit')));
    $row = $stmt->fetch();
    if ($row) {
        $form = $row;
        $form['id'] = (int) $row['id'];
    }
}

$contacts = $pdo->query('SELECT id, department_name, email, phone, office_location, description FROM department_contacts ORDER BY id')->fetchAll();

$pageTitle = 'Department Contacts';
$activePage = 'contacts';
require __DIR__ . '/../includes/header.php';
?>
<?php foreach ($errors as $err): ?>
    <div class="flash flash-error" role="alert"><span><?= e($err) ?></span></div>
<?php endforeach; ?>

<section class="grid-2 grid-form-first">
    <div class="card">
        <h2><?= $form['id'] > 0 ? 'Edit contact' : 'Add contact' ?></h2>
        <form method="post" action="contacts.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="id" value="<?= (int) $form['id'] ?>">

            <label for="department_name">Department name</label>
            <input type="text" id="department_name" name="department_name" maxlength="100" required value="<?= e($form['department_name']) ?>">

            <div class="form-row">
                <div>
                    <label for="email">Email</label>
                    <input type="email" id="email" name="email" maxlength="150" value="<?= e($form['email']) ?>">
                </div>
                <div>
                    <label for="phone">Phone</label>
                    <input type="text" id="phone" name="phone" maxlength="40" value="<?= e($form['phone']) ?>">
                </div>
            </div>

            <label for="office_location">Office location</label>
            <input type="text" id="office_location" name="office_location" maxlength="150" value="<?= e($form['office_location']) ?>">

            <label for="description">Description (optional)</label>
            <textarea id="description" name="description" rows="3" maxlength="500"><?= e($form['description']) ?></textarea>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary"><i class="fa-solid fa-floppy-disk"></i> Save contact</button>
                <?php if ($form['id'] > 0): ?><a class="btn" href="contacts.php">Cancel</a><?php endif; ?>
            </div>
        </form>
    </div>

    <div class="card card-note">
        <h2>How contacts are used</h2>
        <ul class="plain-list">
            <li>Rule responses use <code>{{contact:Finance}}</code>, <code>{{contact:ICT}}</code> etc. The text after the colon must appear in the <strong>department name</strong>.</li>
            <li>Keep names like "Finance Department", "Registrar's Office", "ICT Department", "Library", "Accommodation Office", "Student Affairs" and "Admissions Office" so the built-in answers keep working.</li>
            <li>The seeded details are placeholders (<code>.example</code> emails and <code>+000</code> phones). Replace them with real contacts.</li>
        </ul>
    </div>
</section>

<div class="card">
    <h2>All contacts (<?= count($contacts) ?>)</h2>
    <?php if (empty($contacts)): ?>
        <p class="muted empty">No contacts yet.</p>
    <?php else: ?>
    <div class="table-wrap">
    <table class="table">
        <thead><tr><th>Department</th><th>Email</th><th>Phone</th><th>Location</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach ($contacts as $c): ?>
            <tr>
                <td><strong><?= e($c['department_name']) ?></strong></td>
                <td><?= e($c['email']) ?></td>
                <td><?= e($c['phone']) ?></td>
                <td><?= e($c['office_location']) ?></td>
                <td class="actions">
                    <a class="btn btn-sm" href="contacts.php?edit=<?= (int) $c['id'] ?>"><i class="fa-solid fa-pen"></i> Edit</a>
                    <form method="post" action="contacts.php" class="inline" data-confirm="Delete '<?= e($c['department_name']) ?>'?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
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
