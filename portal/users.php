<?php
/** Portal > Users: create, edit, disable accounts, assign roles, issue temporary passwords. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Crud;
use UniAssist\Core\Permission;
use UniAssist\Core\View;

$actor = Auth::requirePermission('users.manage');
$pdo = db();
$canRoles = Permission::can('roles.manage');
$actorIsSuper = Permission::hasRole('super_admin');
$self = 'portal/users.php';
$allRoles = $pdo->query('SELECT id, role_key, role_name FROM roles ORDER BY sort_order')->fetchAll();

/** Random temporary password that satisfies the password policy. */
function temp_password()
{
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
    $lower = 'abcdefghijkmnpqrstuvwxyz';
    $digit = '23456789';
    $pick = function ($set) {
        return $set[random_int(0, strlen($set) - 1)];
    };
    $chars = array($pick($upper), $pick($lower), $pick($digit));
    $all = $upper . $lower . $digit;
    while (count($chars) < 12) {
        $chars[] = $pick($all);
    }
    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        $t = $chars[$i];
        $chars[$i] = $chars[$j];
        $chars[$j] = $t;
    }
    return implode('', $chars);
}

function active_super_admins(PDO $pdo, $exceptUserId = 0)
{
    $st = $pdo->prepare("SELECT COUNT(DISTINCT u.id) FROM users u JOIN user_roles ur ON ur.user_id = u.id JOIN roles r ON r.id = ur.role_id WHERE r.role_key = 'super_admin' AND u.status = 'active' AND u.id <> ?");
    $st->execute(array((int) $exceptUserId));
    return (int) $st->fetchColumn();
}

$errors = array();
$values = array();
$editId = 0;

if (is_post()) {
    verify_csrf();
    $id = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;

    if (isset($_POST['reset_password'])) {
        $rid = ctype_digit((string) $_POST['reset_password']) ? (int) $_POST['reset_password'] : 0;
        $st = $pdo->prepare('SELECT username FROM users WHERE id = ?');
        $st->execute(array($rid));
        $name = $st->fetchColumn();
        if ($name === false) {
            set_flash('error', 'That user was not found.');
        } else {
            $tmp = temp_password();
            Auth::setPassword($rid, $tmp, true);
            $pdo->prepare('DELETE FROM login_attempts WHERE identifier = ?')->execute(array($name));
            Audit::log('user.password_reset_by_admin', 'user', (string) $rid, 'temporary password issued');
            set_flash('success', 'Temporary password for "' . $name . '": ' . $tmp . '  - give it to the user now; it is shown only once and must be changed at first login.');
        }
        redirect(url($self));
    }

    // ---- create / update
    $v = array(
        'username' => mb_strtolower(trim((string) ($_POST['f_username'] ?? ''))),
        'email' => mb_strtolower(trim((string) ($_POST['f_email'] ?? ''))),
        'full_name' => trim((string) ($_POST['f_full_name'] ?? '')),
        'phone' => trim((string) ($_POST['f_phone'] ?? '')),
        'status' => (string) ($_POST['f_status'] ?? 'active'),
    );
    $roleIds = isset($_POST['f_roles']) && is_array($_POST['f_roles']) ? array_map('intval', $_POST['f_roles']) : array();
    $values = $v + array('roles' => $roleIds);
    $editId = $id;

    if (!preg_match('/^[a-z0-9._-]{3,50}$/', $v['username'])) {
        $errors['username'] = 'Use 3-50 lowercase letters, digits, dots, hyphens or underscores.';
    }
    if (!filter_var($v['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($v['email']) > 150) {
        $errors['email'] = 'Enter a valid e-mail address.';
    }
    if ($v['full_name'] === '' || mb_strlen($v['full_name']) > 150) {
        $errors['full_name'] = 'Enter the full name (up to 150 characters).';
    }
    if (mb_strlen($v['phone']) > 40) {
        $errors['phone'] = 'The phone number is too long.';
    }
    if (!in_array($v['status'], array('active', 'disabled', 'pending'), true)) {
        $errors['status'] = 'Choose a valid status.';
    }
    $validRoleIds = array_map(function ($r) {
        return (int) $r['id'];
    }, $allRoles);
    $roleIds = array_values(array_intersect($validRoleIds, $roleIds));
    $superId = 0;
    foreach ($allRoles as $r) {
        if ($r['role_key'] === 'super_admin') {
            $superId = (int) $r['id'];
        }
    }

    $currentRoleIds = array();
    if ($id) {
        $st = $pdo->prepare('SELECT role_id FROM user_roles WHERE user_id = ?');
        $st->execute(array($id));
        $currentRoleIds = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
        if (!$canRoles) {
            $roleIds = $currentRoleIds;   // users.manage alone cannot change roles
        }
    } elseif (!$canRoles) {
        $roleIds = array();
    }
    if ($canRoles || !$id) {
        $touchesSuper = in_array($superId, $roleIds, true) !== in_array($superId, $currentRoleIds, true);
        if ($touchesSuper && !$actorIsSuper) {
            $errors['roles'] = 'Only a Super Administrator can grant or remove the Super Administrator role.';
        }
        if ($canRoles && !$roleIds && !$errors) {
            $errors['roles'] = 'Choose at least one role.';
        }
    }
    if ($id) {
        $losesSuper = in_array($superId, $currentRoleIds, true) && (!in_array($superId, $roleIds, true) || $v['status'] !== 'active');
        if ($losesSuper && active_super_admins($pdo, $id) < 1) {
            $errors['roles'] = 'You cannot remove or disable the last active Super Administrator.';
        }
        if ($id === (int) $actor['id'] && $v['status'] !== 'active') {
            $errors['status'] = 'You cannot disable your own account.';
        }
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $newTmp = '';
            if ($id) {
                $st = $pdo->prepare('UPDATE users SET username=?, email=?, full_name=?, phone=?, status=? WHERE id=?');
                $st->execute(array($v['username'], $v['email'], $v['full_name'], $v['phone'], $v['status'], $id));
                $action = 'user.updated';
            } else {
                $newTmp = temp_password();
                $st = $pdo->prepare('INSERT INTO users (username, email, password_hash, full_name, phone, status, must_change_password) VALUES (?,?,?,?,?,?,1)');
                $st->execute(array($v['username'], $v['email'], password_hash($newTmp, PASSWORD_DEFAULT), $v['full_name'], $v['phone'], $v['status']));
                $id = (int) $pdo->lastInsertId();
                $action = 'user.created';
            }
            if ($canRoles || $action === 'user.created') {
                $pdo->prepare('DELETE FROM user_roles WHERE user_id = ?')->execute(array($id));
                $ins = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (?, ?)');
                foreach ($roleIds as $rid) {
                    $ins->execute(array($id, $rid));
                }
            }
            $pdo->commit();
            Permission::forget();
            Audit::log($action, 'user', (string) $id, 'username=' . $v['username'] . '; status=' . $v['status'] . '; roles=' . implode(',', $roleIds));
            set_flash('success', $newTmp !== ''
                ? 'User "' . $v['username'] . '" created. Temporary password: ' . $newTmp . '  - give it to the user now; it is shown only once and must be changed at first login.'
                : 'User saved.');
            redirect(url($self));
        } catch (PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if (isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === 1062) {
                $errors['_form'] = 'That username or e-mail address is already used by another account.';
            } else {
                error_log('UniAssist users error: ' . $ex->getMessage());
                $errors['_form'] = 'The user could not be saved. Please try again.';
            }
        }
    }
}

$action = isset($_GET['action']) ? $_GET['action'] : 'list';
if (!is_post() && $action === 'edit') {
    $editId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
    $st = $pdo->prepare('SELECT id, username, email, full_name, phone, status FROM users WHERE id = ?');
    $st->execute(array($editId));
    $row = $st->fetch();
    if (!$row) {
        View::error(404, 'That user was not found.');
    }
    $st = $pdo->prepare('SELECT role_id FROM user_roles WHERE user_id = ?');
    $st->execute(array($editId));
    $values = $row + array('roles' => array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)));
}

if (is_post() || $action === 'new' || $action === 'edit') {
    View::portalHeader($editId ? 'Edit user' : 'New user', $self);
    $val = function ($k) use ($values) {
        return isset($values[$k]) ? $values[$k] : '';
    };
    $chosen = isset($values['roles']) ? array_map('intval', $values['roles']) : array();
    echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $editId . '">';
    if (!empty($errors['_form'])) {
        echo '<div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div>' . e($errors['_form']) . '</div></div>';
    } elseif ($errors) {
        echo '<div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div>Please correct the highlighted fields.</div></div>';
    }
    if (!$editId) {
        echo '<div class="ums-alert ums-alert-info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><div>A temporary password is generated when you save. The user must change it at the first login.</div></div>';
    }
    $field = function ($key, $label, $type, $max, $req) use ($val, $errors) {
        echo '<div class="field' . (isset($errors[$key]) ? ' has-error' : '') . '"><label for="f_' . $key . '">' . e($label) . ($req ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>';
        echo '<input type="' . $type . '" id="f_' . $key . '" name="f_' . $key . '" value="' . e($val($key)) . '" maxlength="' . $max . '"' . ($req ? ' required' : '') . ' autocomplete="off">';
        if (isset($errors[$key])) {
            echo '<small class="error-text" role="alert">' . e($errors[$key]) . '</small>';
        }
        echo '</div>';
    };
    echo '<div class="form-grid">';
    $field('full_name', 'Full name', 'text', 150, true);
    $field('username', 'Username', 'text', 50, true);
    $field('email', 'E-mail', 'email', 150, true);
    $field('phone', 'Phone', 'text', 40, false);
    echo '<div class="field"><label for="f_status">Status</label><select id="f_status" name="f_status">';
    foreach (array('active' => 'Active', 'pending' => 'Pending', 'disabled' => 'Disabled (cannot log in)') as $k => $l) {
        echo '<option value="' . $k . '"' . ($val('status') === $k || ($val('status') === '' && $k === 'active') ? ' selected' : '') . '>' . e($l) . '</option>';
    }
    echo '</select>' . (isset($errors['status']) ? '<small class="error-text" role="alert">' . e($errors['status']) . '</small>' : '') . '</div>';
    echo '<div class="field wide' . (isset($errors['roles']) ? ' has-error' : '') . '"><span class="label">Roles' . ($canRoles ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</span><div class="check-row">';
    foreach ($allRoles as $r) {
        $dis = !$canRoles || ($r['role_key'] === 'super_admin' && !$actorIsSuper);
        echo '<label class="check"><input type="checkbox" name="f_roles[]" value="' . (int) $r['id'] . '"' . (in_array((int) $r['id'], $chosen, true) ? ' checked' : '') . ($dis ? ' disabled' : '') . '> <span>' . e($r['role_name']) . '</span></label>';
    }
    echo '</div>' . (!$canRoles ? '<small class="help">You may edit the account details; changing roles needs the "roles.manage" permission.</small>' : '')
        . (isset($errors['roles']) ? '<small class="error-text" role="alert">' . e($errors['roles']) . '</small>' : '') . '</div>';
    echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save</button> <a class="btn btn-light" href="' . e(url($self)) . '">Cancel</a></div></form>';
    View::portalFooter();
    exit;
}

// ---- list
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 80)) : '';
$page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$params = array();
$where = '';
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where = ' WHERE (u.username LIKE ? OR u.email LIKE ? OR u.full_name LIKE ?)';
    $params = array($like, $like, $like);
}
$cnt = $pdo->prepare('SELECT COUNT(*) FROM users u' . $where);
$cnt->execute($params);
$total = (int) $cnt->fetchColumn();
$pages = max(1, (int) ceil($total / PAGE_SIZE));
$page = min($page, $pages);
$st = $pdo->prepare('SELECT u.id, u.username, u.email, u.full_name, u.status, u.last_login, (SELECT GROUP_CONCAT(r.role_name ORDER BY r.sort_order SEPARATOR ", ") FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = u.id) AS roles FROM users u' . $where . ' ORDER BY u.full_name LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
$st->execute($params);
$rows = $st->fetchAll();

View::portalHeader('Users', $self);
echo '<div class="ums-toolbar"><form method="get" class="search-form" role="search"><label class="sr-only" for="q">Search</label><input type="search" id="q" name="q" value="' . e($q) . '" placeholder="Search by name, username or e-mail..." maxlength="80"><button class="btn btn-light" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>' . ($q !== '' ? '<a class="btn btn-link" href="' . e(url($self)) . '">Clear</a>' : '') . '</form>';
echo '<a class="btn btn-primary" href="' . e(url($self . '?action=new')) . '"><i class="fa-solid fa-user-plus" aria-hidden="true"></i> Add user</a></div>';
echo '<div class="ums-card table-card">';
if (!$rows) {
    echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No matching users</h2></div>';
} else {
    $badge = array('active' => 'badge-ok', 'pending' => 'badge-warn', 'disabled' => 'badge-off');
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Name</th><th>Username</th><th>Roles</th><th>Status</th><th>Last login</th><th class="actions-col"><span class="sr-only">Actions</span></th></tr></thead><tbody>';
    foreach ($rows as $r) {
        echo '<tr><td data-label="Name"><strong>' . e($r['full_name']) . '</strong><br><span class="muted">' . e($r['email']) . '</span></td><td data-label="Username">' . e($r['username']) . '</td><td data-label="Roles">' . ($r['roles'] ? e($r['roles']) : '<span class="muted">none</span>') . '</td>';
        echo '<td data-label="Status"><span class="badge ' . $badge[$r['status']] . '">' . e(ucfirst($r['status'])) . '</span></td><td data-label="Last login">' . ($r['last_login'] ? e(date('j M Y, H:i', strtotime($r['last_login']))) : '<span class="muted">never</span>') . '</td>';
        echo '<td class="actions-col"><a class="btn btn-light btn-sm" href="' . e(url($self . '?action=edit&id=' . (int) $r['id'])) . '"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</a>';
        echo '<form method="post" class="inline-form" data-confirm="Issue a new temporary password for ' . e($r['username']) . '? Their current password will stop working.">' . csrf_field() . '<input type="hidden" name="reset_password" value="' . (int) $r['id'] . '"><button class="btn btn-light btn-sm" type="submit"><i class="fa-solid fa-key" aria-hidden="true"></i> Reset password</button></form></td></tr>';
    }
    echo '</tbody></table></div>';
}
echo '</div>';
Crud::pager($self, $q, $page, $pages, $total);
View::portalFooter();
