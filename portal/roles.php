<?php
/** Portal > Roles and permissions: what each role may do. Only a Super Administrator may change the permission sets. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;

$user = Auth::requirePermission('roles.manage');
$pdo = db();
$self = 'portal/roles.php';
$isSuper = Permission::hasRole('super_admin');
$roles = $pdo->query('SELECT id, role_key, role_name, description FROM roles ORDER BY sort_order')->fetchAll();
$roleId = isset($_REQUEST['role']) && ctype_digit((string) $_REQUEST['role']) ? (int) $_REQUEST['role'] : (int) $roles[0]['id'];
$role = null;
foreach ($roles as $r) {
    if ((int) $r['id'] === $roleId) {
        $role = $r;
    }
}
if ($role === null) {
    View::error(404, 'That role was not found.');
}
$perms = $pdo->query('SELECT id, perm_key, module, description FROM permissions ORDER BY module, perm_key')->fetchAll();

if (is_post()) {
    verify_csrf();
    if (!$isSuper) {
        Audit::log('access.denied', 'role', (string) $roleId, 'permission change attempt');
        View::error(403, 'Only a Super Administrator can change what a role may do.');
    }
    if ($role['role_key'] === 'super_admin') {
        set_flash('warning', 'The Super Administrator role always has every permission and cannot be edited.');
        redirect(url($self . '?role=' . $roleId));
    }
    $valid = array_map(function ($p) {
        return (int) $p['id'];
    }, $perms);
    $chosen = isset($_POST['perms']) && is_array($_POST['perms']) ? array_values(array_intersect($valid, array_map('intval', $_POST['perms']))) : array();
    $pdo->beginTransaction();
    $pdo->prepare('DELETE FROM role_permissions WHERE role_id = ?')->execute(array($roleId));
    $ins = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
    foreach ($chosen as $pid) {
        $ins->execute(array($roleId, $pid));
    }
    $pdo->commit();
    Permission::forget();
    Audit::log('role.permissions_changed', 'role', (string) $roleId, $role['role_key'] . ': ' . count($chosen) . ' permissions');
    set_flash('success', 'Permissions for "' . $role['role_name'] . '" saved.');
    redirect(url($self . '?role=' . $roleId));
}

$st = $pdo->prepare('SELECT permission_id FROM role_permissions WHERE role_id = ?');
$st->execute(array($roleId));
$has = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
$cnt = $pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE role_id = ?');
$cnt->execute(array($roleId));
$members = (int) $cnt->fetchColumn();
$locked = $role['role_key'] === 'super_admin';

View::portalHeader('Roles & permissions', $self);
echo '<div class="role-layout"><nav class="ums-card role-list" aria-label="Roles">';
foreach ($roles as $r) {
    echo '<a href="' . e(url($self . '?role=' . (int) $r['id'])) . '"' . ((int) $r['id'] === $roleId ? ' class="active" aria-current="page"' : '') . '>' . e($r['role_name']) . '</a>';
}
echo '</nav><form method="post" class="ums-card form-card">' . csrf_field() . '<input type="hidden" name="role" value="' . $roleId . '">';
echo '<h2>' . e($role['role_name']) . '</h2><p class="muted">' . e($role['description']) . ' &middot; ' . $members . ' user' . ($members === 1 ? '' : 's') . ' with this role.</p>';
if ($locked) {
    echo '<div class="ums-alert ums-alert-info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><div>The Super Administrator always has every permission, including permissions added by future modules.</div></div>';
} elseif (!$isSuper) {
    echo '<div class="ums-alert ums-alert-info"><i class="fa-solid fa-circle-info" aria-hidden="true"></i><div>Only a Super Administrator can change what a role may do. You can see the current settings.</div></div>';
}
$module = '';
foreach ($perms as $p) {
    if ($p['module'] !== $module) {
        if ($module !== '') {
            echo '</div>';
        }
        $module = $p['module'];
        echo '<h3 class="perm-module">' . e(ucfirst($module)) . '</h3><div class="perm-grid">';
    }
    $checked = $locked || in_array((int) $p['id'], $has, true);
    echo '<label class="check perm"><input type="checkbox" name="perms[]" value="' . (int) $p['id'] . '"' . ($checked ? ' checked' : '') . (($locked || !$isSuper) ? ' disabled' : '') . '> <span><strong>' . e($p['perm_key']) . '</strong><small>' . e($p['description']) . '</small></span></label>';
}
echo '</div>';
if ($isSuper && !$locked) {
    echo '<div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save permissions</button></div>';
}
echo '</form></div>';
View::portalFooter();
