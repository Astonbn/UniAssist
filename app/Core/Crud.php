<?php
namespace UniAssist\Core;

/**
 * Generic, secure list / create / edit / delete page driven by a configuration array.
 * Every request is checked for login, permission and (on POST) a CSRF token. Only configured fields are ever written,
 * all SQL uses prepared statements, all output is escaped, every change is written to the audit log.
 */
class Crud
{
    public static function run(array $c)
    {
        $c += array('joins' => '', 'search' => array(), 'order' => 't.id DESC', 'delete' => true, 'defaults_insert' => array(),
            'after_save' => null, 'before_delete' => null, 'intro' => '', 'name_field' => 'name', 'extra_list_html' => null);
        $pdo = db();
        $user = Auth::requirePermission($c['view_perm']);
        $canManage = Permission::can($c['manage_perm'], (int) $user['id']);
        $self = $c['self'];

        if (is_post()) {
            verify_csrf();
            if (!$canManage) {
                Audit::log('access.denied', $c['entity'], '', 'write attempt without permission');
                View::error(403, 'You do not have permission to change this information.');
            }
            if (isset($_POST['delete_id'])) {
                self::handleDelete($c, $pdo, $self);
            }
            $id = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
            list($data, $errors) = self::validate($c, $pdo, $id);
            if (!$errors) {
                self::save($c, $pdo, $id, $data, $self);   // redirects on success; returns on a database error
                $errors['_form'] = self::$lastError;
            }
            self::form($c, $pdo, $id, $_POST, $errors);
            return;
        }

        $action = isset($_GET['action']) ? $_GET['action'] : 'list';
        if ($action === 'new' || $action === 'edit') {
            if (!$canManage) {
                View::error(403, 'You do not have permission to change this information.');
            }
            $id = 0;
            $values = array();
            if ($action === 'edit') {
                $id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
                $stmt = $pdo->prepare('SELECT * FROM ' . $c['table'] . ' WHERE id = ?');
                $stmt->execute(array($id));
                $row = $stmt->fetch();
                if (!$row) {
                    View::error(404, 'That record was not found.');
                }
                $values = $row;
            }
            self::form($c, $pdo, $id, $values, array());
            return;
        }
        self::listing($c, $pdo, $canManage);
    }

    private static $lastError = '';

    /* ------------------------------------------------------------ list */

    private static function listing(array $c, \PDO $pdo, $canManage)
    {
        $q = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 80)) : '';
        $page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;
        $where = '';
        $params = array();
        if ($q !== '' && $c['search']) {
            $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
            $parts = array();
            foreach ($c['search'] as $col) {
                $parts[] = $col . ' LIKE ?';
                $params[] = $like;
            }
            $where = ' WHERE (' . implode(' OR ', $parts) . ')';
        }
        $from = ' FROM ' . $c['table'] . ' t ' . $c['joins'] . $where;
        $count = $pdo->prepare('SELECT COUNT(*)' . $from);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / PAGE_SIZE));
        $page = min($page, $pages);
        $stmt = $pdo->prepare('SELECT ' . $c['select'] . $from . ' ORDER BY ' . $c['order'] . ' LIMIT ' . (int) PAGE_SIZE . ' OFFSET ' . (int) (($page - 1) * PAGE_SIZE));
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        View::portalHeader($c['title'], $c['active']);
        echo '<div class="ums-toolbar"><form method="get" class="search-form" role="search"><label class="sr-only" for="q">Search</label>';
        echo '<input type="search" id="q" name="q" value="' . e($q) . '" placeholder="Search ' . e(mb_strtolower($c['title'])) . '..." maxlength="80"><button class="btn btn-light" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>';
        if ($q !== '') {
            echo '<a class="btn btn-link" href="' . e(url($c['self'])) . '">Clear</a>';
        }
        echo '</form>';
        if ($canManage) {
            echo '<a class="btn btn-primary" href="' . e(url($c['self'] . '?action=new')) . '"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add new</a>';
        }
        echo '</div>';
        if ($c['intro'] !== '') {
            echo '<p class="muted">' . e($c['intro']) . '</p>';
        }
        echo '<div class="ums-card table-card">';
        if (!$rows) {
            echo '<div class="empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>' . ($q !== '' ? 'No matching records' : 'Nothing here yet') . '</h2><p>'
                . ($q !== '' ? 'Try a different search.' : ($canManage ? 'Use "Add new" to create the first record.' : 'No records have been added yet.')) . '</p></div>';
        } else {
            echo '<div class="table-scroll"><table class="ums-table"><thead><tr>';
            foreach ($c['columns'] as $col) {
                echo '<th scope="col">' . e($col[1]) . '</th>';
            }
            if ($canManage) {
                echo '<th scope="col" class="actions-col"><span class="sr-only">Actions</span></th>';
            }
            echo '</tr></thead><tbody>';
            foreach ($rows as $r) {
                echo '<tr>';
                foreach ($c['columns'] as $col) {
                    echo '<td data-label="' . e($col[1]) . '">' . self::cell($r[$col[0]], isset($col[2]) ? $col[2] : 'text', isset($col[3]) ? $col[3] : null) . '</td>';
                }
                if ($canManage) {
                    echo '<td class="actions-col"><a class="btn btn-light btn-sm" href="' . e(url($c['self'] . '?action=edit&id=' . (int) $r['id'])) . '"><i class="fa-solid fa-pen" aria-hidden="true"></i> Edit</a>';
                    if ($c['delete']) {
                        echo '<form method="post" class="inline-form" data-confirm="Delete this record? This cannot be undone.">' . csrf_field()
                            . '<input type="hidden" name="delete_id" value="' . (int) $r['id'] . '"><button class="btn btn-danger-soft btn-sm" type="submit"><i class="fa-regular fa-trash-can" aria-hidden="true"></i> Delete</button></form>';
                    }
                    echo '</td>';
                }
                echo '</tr>';
            }
            echo '</tbody></table></div>';
        }
        echo '</div>';
        self::pager($c['self'], $q, $page, $pages, $total);
        View::portalFooter();
    }

    private static function cell($value, $type, $map)
    {
        if ($value === null || $value === '') {
            return '<span class="muted">-</span>';
        }
        switch ($type) {
            case 'bool':
                return (int) $value === 1 ? '<span class="badge badge-ok">Active</span>' : '<span class="badge badge-off">Inactive</span>';
            case 'yesno':
                return (int) $value === 1 ? '<span class="badge badge-ok">Yes</span>' : '<span class="badge badge-off">No</span>';
            case 'map':
                return e(isset($map[$value]) ? $map[$value] : $value);
            case 'date':
                $t = strtotime((string) $value);
                return $t ? e(date('j M Y', $t)) : e($value);
            case 'datetime':
                $t = strtotime((string) $value);
                return $t ? e(date('j M Y, H:i', $t)) : e($value);
            case 'short':
                return e(mb_strlen($value) > 90 ? mb_substr($value, 0, 90) . '...' : $value);
            default:
                return e($value);
        }
    }

    public static function pager($self, $q, $page, $pages, $total)
    {
        echo '<div class="pager"><span class="muted">' . (int) $total . ' record' . ($total === 1 ? '' : 's') . '</span>';
        if ($pages > 1) {
            echo '<nav aria-label="Pages">';
            $base = $self . '?' . ($q !== '' ? 'q=' . rawurlencode($q) . '&' : '');
            if ($page > 1) {
                echo '<a class="btn btn-light btn-sm" href="' . e(url($base . 'page=' . ($page - 1))) . '">&laquo; Previous</a>';
            }
            echo '<span class="pager-now">Page ' . (int) $page . ' of ' . (int) $pages . '</span>';
            if ($page < $pages) {
                echo '<a class="btn btn-light btn-sm" href="' . e(url($base . 'page=' . ($page + 1))) . '">Next &raquo;</a>';
            }
            echo '</nav>';
        }
        echo '</div>';
    }

    /* ------------------------------------------------------------ form */

    private static function options(array $f, \PDO $pdo)
    {
        if (isset($f['options'])) {
            return $f['options'];
        }
        $out = array();
        if (isset($f['options_sql'])) {
            foreach ($pdo->query($f['options_sql'])->fetchAll(\PDO::FETCH_NUM) as $r) {
                $out[$r[0]] = $r[1];
            }
        }
        return $out;
    }

    private static function form(array $c, \PDO $pdo, $id, array $values, array $errors)
    {
        View::portalHeader(($id ? 'Edit ' : 'New ') . $c['singular'], $c['active']);
        echo '<form method="post" class="ums-card form-card" novalidate>' . csrf_field() . '<input type="hidden" name="id" value="' . (int) $id . '">';
        if (!empty($errors['_form'])) {
            echo '<div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div>' . e($errors['_form']) . '</div></div>';
        } elseif ($errors) {
            echo '<div class="ums-alert ums-alert-error" role="alert"><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i><div>Please correct the highlighted fields.</div></div>';
        }
        echo '<div class="form-grid">';
        foreach ($c['fields'] as $f) {
            $name = $f['name'];
            $fid = 'f_' . $name;
            $raw = array_key_exists($fid, $values) ? $values[$fid] : (array_key_exists($name, $values) ? $values[$name] : (isset($f['default']) && !$id ? $f['default'] : ''));
            $err = isset($errors[$name]) ? $errors[$name] : '';
            $req = !empty($f['required']);
            $wide = in_array($f['type'], array('textarea', 'set'), true) ? ' wide' : '';
            echo '<div class="field' . $wide . ($err ? ' has-error' : '') . '">';
            if ($f['type'] === 'bool') {
                $checked = $raw === '' ? (!empty($f['default'])) : ((string) $raw === '1' || $raw === true || $raw === 'on');
                echo '<label class="check"><input type="checkbox" id="' . e($fid) . '" name="' . e($fid) . '" value="1"' . ($checked ? ' checked' : '') . '> <span>' . e($f['label']) . '</span></label>';
            } else {
                echo '<label for="' . e($fid) . '">' . e($f['label']) . ($req ? ' <span class="req" aria-hidden="true">*</span>' : '') . '</label>';
                switch ($f['type']) {
                    case 'textarea':
                        echo '<textarea id="' . e($fid) . '" name="' . e($fid) . '" rows="' . (int) (isset($f['rows']) ? $f['rows'] : 4) . '" maxlength="' . (int) (isset($f['max']) ? $f['max'] : 2000) . '"' . ($req ? ' required' : '') . '>' . e($raw) . '</textarea>';
                        break;
                    case 'select':
                        echo '<select id="' . e($fid) . '" name="' . e($fid) . '"' . ($req ? ' required' : '') . '>';
                        if (!$req || !empty($f['nullable'])) {
                            echo '<option value="">' . e(isset($f['blank']) ? $f['blank'] : '- choose -') . '</option>';
                        }
                        foreach (self::options($f, $pdo) as $k => $label) {
                            echo '<option value="' . e($k) . '"' . ((string) $raw === (string) $k ? ' selected' : '') . '>' . e($label) . '</option>';
                        }
                        echo '</select>';
                        break;
                    case 'set':
                        $chosen = is_array($raw) ? $raw : array_filter(explode(',', (string) $raw));
                        echo '<div class="check-row">';
                        foreach (self::options($f, $pdo) as $k => $label) {
                            echo '<label class="check"><input type="checkbox" name="' . e($fid) . '[]" value="' . e($k) . '"' . (in_array((string) $k, array_map('strval', $chosen), true) ? ' checked' : '') . '> <span>' . e($label) . '</span></label>';
                        }
                        echo '</div>';
                        break;
                    case 'date':
                        echo '<input type="date" id="' . e($fid) . '" name="' . e($fid) . '" value="' . e($raw) . '"' . ($req ? ' required' : '') . '>';
                        break;
                    case 'datetime':
                        $v = (string) $raw;
                        if ($v !== '' && strpos($v, 'T') === false && ($t = strtotime($v))) {
                            $v = date('Y-m-d\TH:i', $t);
                        }
                        echo '<input type="datetime-local" id="' . e($fid) . '" name="' . e($fid) . '" value="' . e($v) . '"' . ($req ? ' required' : '') . '>';
                        break;
                    case 'number':
                        echo '<input type="number" id="' . e($fid) . '" name="' . e($fid) . '" value="' . e($raw) . '"'
                            . (isset($f['min']) ? ' min="' . e($f['min']) . '"' : '') . (isset($f['max']) ? ' max="' . e($f['max']) . '"' : '')
                            . ' step="' . e(isset($f['step']) ? $f['step'] : '1') . '"' . ($req ? ' required' : '') . '>';
                        break;
                    default:   // text, email
                        echo '<input type="' . ($f['type'] === 'email' ? 'email' : 'text') . '" id="' . e($fid) . '" name="' . e($fid) . '" value="' . e($raw) . '" maxlength="' . (int) (isset($f['max']) ? $f['max'] : 150) . '"' . ($req ? ' required' : '') . ' autocomplete="off">';
                }
            }
            if (!empty($f['help'])) {
                echo '<small class="help">' . e($f['help']) . '</small>';
            }
            if ($err) {
                echo '<small class="error-text" role="alert">' . e($err) . '</small>';
            }
            echo '</div>';
        }
        echo '</div><div class="form-actions"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save</button> <a class="btn btn-light" href="' . e(url($c['self'])) . '">Cancel</a></div></form>';
        View::portalFooter();
    }

    /* ------------------------------------------------------------ validate / save / delete */

    private static function validate(array $c, \PDO $pdo, $id = 0)
    {
        $data = array();
        $errors = array();
        foreach ($c['fields'] as $f) {
            $name = $f['name'];
            $fid = 'f_' . $name;
            $label = $f['label'];
            $req = !empty($f['required']);
            $raw = isset($_POST[$fid]) ? $_POST[$fid] : '';
            if ($f['type'] === 'bool') {
                $data[$name] = isset($_POST[$fid]) && $_POST[$fid] === '1' ? 1 : 0;
                continue;
            }
            if ($f['type'] === 'set') {
                $vals = isset($_POST[$fid]) && is_array($_POST[$fid]) ? array_map('strval', $_POST[$fid]) : array();
                $allowed = array_map('strval', array_keys(self::options($f, $pdo)));
                $vals = array_values(array_intersect($allowed, $vals));
                if ($req && !$vals) {
                    $errors[$name] = 'Choose at least one option.';
                }
                $data[$name] = implode(',', $vals);
                continue;
            }
            if (is_array($raw)) {
                $errors[$name] = 'Invalid value.';
                continue;
            }
            $v = trim((string) $raw);
            if ($v === '') {
                if ($req) {
                    $errors[$name] = $label . ' is required.';
                }
                $data[$name] = in_array($f['type'], array('text', 'textarea', 'email'), true) && empty($f['nullable']) ? '' : null;
                continue;
            }
            switch ($f['type']) {
                case 'text':
                case 'textarea':
                case 'email':
                    if (!mb_check_encoding($v, 'UTF-8')) {
                        $errors[$name] = 'Invalid characters.';
                    } elseif (mb_strlen($v) > (isset($f['max']) ? $f['max'] : ($f['type'] === 'textarea' ? 2000 : 150))) {
                        $errors[$name] = $label . ' is too long.';
                    } elseif ($f['type'] === 'email' && !filter_var($v, FILTER_VALIDATE_EMAIL)) {
                        $errors[$name] = 'Enter a valid e-mail address.';
                    } elseif (isset($f['pattern']) && !preg_match($f['pattern'], $v)) {
                        $errors[$name] = isset($f['pattern_msg']) ? $f['pattern_msg'] : 'Invalid format.';
                    }
                    if (!empty($f['upper'])) {
                        $v = mb_strtoupper($v);
                    }
                    $data[$name] = $v;
                    break;
                case 'number':
                    if (!is_numeric($v)) {
                        $errors[$name] = $label . ' must be a number.';
                    } elseif ((isset($f['min']) && $v < $f['min']) || (isset($f['max']) && $v > $f['max'])) {
                        $errors[$name] = $label . ' must be between ' . $f['min'] . ' and ' . $f['max'] . '.';
                    }
                    $data[$name] = $v;
                    break;
                case 'date':
                    $d = \DateTime::createFromFormat('Y-m-d', $v);
                    if (!$d || $d->format('Y-m-d') !== $v) {
                        $errors[$name] = 'Enter a valid date.';
                    }
                    $data[$name] = $v;
                    break;
                case 'datetime':
                    $d = \DateTime::createFromFormat('Y-m-d\TH:i', $v);
                    if (!$d || $d->format('Y-m-d\TH:i') !== $v) {
                        $errors[$name] = 'Enter a valid date and time.';
                        $data[$name] = null;
                    } else {
                        $data[$name] = $d->format('Y-m-d H:i:00');
                    }
                    break;
                case 'select':
                    $opts = self::options($f, $pdo);
                    if (!array_key_exists($v, $opts)) {
                        $errors[$name] = 'Choose a valid option.';
                    }
                    $data[$name] = $v;
                    break;
                default:
                    $errors[$name] = 'Unsupported field.';
            }
        }
        if (!$errors && isset($c['validate']) && is_callable($c['validate'])) {
            $extra = call_user_func($c['validate'], $data, (int) $id);
            if (is_array($extra)) {
                $errors = $extra;
            }
        }
        return array($data, $errors);
    }

    private static function save(array $c, \PDO $pdo, $id, array $data, $self)
    {
        try {
            $pdo->beginTransaction();
            if ($id > 0) {
                $exists = $pdo->prepare('SELECT 1 FROM ' . $c['table'] . ' WHERE id = ?');
                $exists->execute(array($id));
                if (!$exists->fetchColumn()) {
                    $pdo->rollBack();
                    self::$lastError = 'That record no longer exists. It may have been deleted by someone else.';
                    return;
                }
                $sets = array();
                foreach ($data as $k => $v) {
                    $sets[] = '`' . $k . '` = ?';
                }
                $stmt = $pdo->prepare('UPDATE ' . $c['table'] . ' SET ' . implode(', ', $sets) . ' WHERE id = ?');
                $stmt->execute(array_merge(array_values($data), array($id)));
                $action = $c['entity'] . '.updated';
            } else {
                $all = $data + $c['defaults_insert'];
                if ($c['defaults_insert'] && in_array('created_by', array_keys($c['defaults_insert']), true)) {
                    $all['created_by'] = Auth::id();
                }
                $cols = array_map(function ($k) {
                    return '`' . $k . '`';
                }, array_keys($all));
                $stmt = $pdo->prepare('INSERT INTO ' . $c['table'] . ' (' . implode(',', $cols) . ') VALUES (' . implode(',', array_fill(0, count($all), '?')) . ')');
                $stmt->execute(array_values($all));
                $id = (int) $pdo->lastInsertId();
                $action = $c['entity'] . '.created';
            }
            if ($c['after_save']) {
                call_user_func($c['after_save'], $pdo, $id, $data);
            }
            $pdo->commit();
        } catch (\PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $code = isset($ex->errorInfo[1]) ? (int) $ex->errorInfo[1] : 0;
            if ($code === 1062) {
                self::$lastError = 'A record with the same code or name already exists.';
            } elseif ($code === 1452) {
                self::$lastError = 'A selected related record no longer exists. Reload the page and try again.';
            } else {
                error_log('UniAssist CRUD error: ' . $ex->getMessage());
                self::$lastError = 'The record could not be saved. Please try again.';
            }
            return;
        }
        Audit::log($action, $c['entity'], (string) $id, self::summary($data));
        set_flash('success', $c['singular'] . ' saved.');
        redirect(url($self));
    }

    private static function handleDelete(array $c, \PDO $pdo, $self)
    {
        $id = ctype_digit((string) $_POST['delete_id']) ? (int) $_POST['delete_id'] : 0;
        if (!$c['delete'] || $id <= 0) {
            View::error(400, 'Invalid request.');
        }
        try {
            if ($c['before_delete']) {
                $msg = call_user_func($c['before_delete'], $pdo, $id);
                if (is_string($msg)) {
                    set_flash('error', $msg);
                    redirect(url($self));
                }
            }
            $stmt = $pdo->prepare('DELETE FROM ' . $c['table'] . ' WHERE id = ?');
            $stmt->execute(array($id));
            if ($stmt->rowCount() === 1) {
                Audit::log($c['entity'] . '.deleted', $c['entity'], (string) $id);
                set_flash('success', $c['singular'] . ' deleted.');
            } else {
                set_flash('warning', 'That record no longer exists.');
            }
        } catch (\PDOException $ex) {
            if (isset($ex->errorInfo[1]) && (int) $ex->errorInfo[1] === 1451) {
                set_flash('error', 'This record cannot be deleted because other records depend on it. Mark it as inactive instead.');
            } else {
                error_log('UniAssist CRUD delete error: ' . $ex->getMessage());
                set_flash('error', 'The record could not be deleted.');
            }
        }
        redirect(url($self));
    }

    /** Short, password-free description of the saved values for the audit log. */
    private static function summary(array $data)
    {
        $parts = array();
        foreach ($data as $k => $v) {
            if ($v === null || $v === '' || stripos($k, 'password') !== false) {
                continue;
            }
            $parts[] = $k . '=' . mb_substr((string) $v, 0, 40);
        }
        return mb_substr(implode('; ', $parts), 0, 900);
    }
}
