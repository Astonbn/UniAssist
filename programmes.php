<?php
require __DIR__ . '/app/bootstrap.php';

use UniAssist\Core\Crud;
use UniAssist\Core\View;

$pdo = db();
$levels = array('certificate' => 'Certificate', 'diploma' => 'Diploma', 'bachelor' => 'Bachelor', 'postgraduate_diploma' => 'Postgraduate diploma', 'masters' => 'Masters', 'doctorate' => 'Doctorate');
$modes = array('full_time' => 'Full time', 'part_time' => 'Part time', 'distance' => 'Distance');
$faculty = isset($_GET['faculty']) && ctype_digit((string) $_GET['faculty']) ? (int) $_GET['faculty'] : 0;
$level = isset($_GET['level']) && is_string($_GET['level']) && isset($levels[$_GET['level']]) ? $_GET['level'] : '';
$q = isset($_GET['q']) && is_string($_GET['q']) ? trim(mb_substr($_GET['q'], 0, 80)) : '';
$page = isset($_GET['page']) && ctype_digit((string) $_GET['page']) ? max(1, (int) $_GET['page']) : 1;

$where = 'WHERE p.is_active = 1 AND d.is_active = 1 AND f.is_active = 1';
$params = array();
if ($faculty) { $where .= ' AND f.id = ?'; $params[] = $faculty; }
if ($level !== '') { $where .= ' AND p.level = ?'; $params[] = $level; }
if ($q !== '') {
    $like = '%' . str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $q) . '%';
    $where .= ' AND (p.name LIKE ? OR p.code LIKE ?)'; $params[] = $like; $params[] = $like;
}
$from = ' FROM programmes p JOIN departments d ON d.id = p.department_id JOIN faculties f ON f.id = d.faculty_id ';
$cnt = $pdo->prepare('SELECT COUNT(*)' . $from . $where); $cnt->execute($params); $total = (int) $cnt->fetchColumn();
$per = 9; $pages = max(1, (int) ceil($total / $per)); $page = min($page, $pages);
$st = $pdo->prepare('SELECT p.name, p.code, p.level, p.duration_years, p.study_modes, p.total_credits, p.description, d.name AS department, f.name AS faculty' . $from . $where . ' ORDER BY p.name LIMIT ' . $per . ' OFFSET ' . (($page - 1) * $per));
$st->execute($params); $rows = $st->fetchAll();
$facs = $pdo->query('SELECT id, name FROM faculties WHERE is_active = 1 ORDER BY name')->fetchAll();

View::publicHeader('Programmes', 'programmes.php');
?>
<section class="page-hero"><?= View::heroPhoto('programmes') ?><div class="wrap"><h1>Academic programmes</h1><p class="lead">Find the programme that fits your goals.</p></div></section>
<section class="wrap section">
<form method="get" class="ums-card filter-bar" role="search">
    <div class="field"><label for="q">Search</label><input type="search" id="q" name="q" value="<?= e($q) ?>" maxlength="80" placeholder="Programme name or code"></div>
    <div class="field"><label for="faculty">Faculty</label><select id="faculty" name="faculty"><option value="">All faculties</option><?php foreach ($facs as $f): ?><option value="<?= (int) $f['id'] ?>"<?= $faculty === (int) $f['id'] ? ' selected' : '' ?>><?= e($f['name']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><label for="level">Level</label><select id="level" name="level"><option value="">All levels</option><?php foreach ($levels as $k => $l): ?><option value="<?= e($k) ?>"<?= $level === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select></div>
    <button class="btn btn-primary" type="submit"><i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i> Search</button>
</form>
<?php if (!$rows): ?><div class="ums-card empty"><i class="fa-regular fa-folder-open" aria-hidden="true"></i><h2>No programmes found</h2><p>Try a different search or filter.</p></div><?php else: ?>
<div class="card-grid"><?php foreach ($rows as $p): ?>
    <article class="ums-card info-card"><span class="badge badge-info"><?= e($levels[$p['level']]) ?></span><h3><?= e($p['name']) ?></h3>
        <p class="muted"><?= e($p['faculty']) ?><br><?= e($p['department']) ?></p>
        <ul class="facts"><li><i class="fa-regular fa-clock" aria-hidden="true"></i> <?= e(rtrim(rtrim($p['duration_years'], '0'), '.')) ?> years</li>
            <li><i class="fa-solid fa-chalkboard" aria-hidden="true"></i> <?= e(implode(', ', array_map(function ($m) use ($modes) { return $modes[$m]; }, array_filter(explode(',', $p['study_modes']))))) ?></li>
            <?php if ((int) $p['total_credits'] > 0): ?><li><i class="fa-solid fa-layer-group" aria-hidden="true"></i> <?= (int) $p['total_credits'] ?> credit units</li><?php endif; ?></ul>
        <?php if ($p['description'] !== ''): ?><p><?= e($p['description']) ?></p><?php endif; ?></article><?php endforeach; ?></div>
<?php endif;
$extra = ($faculty ? '&faculty=' . $faculty : '') . ($level !== '' ? '&level=' . rawurlencode($level) : '');
echo '<div class="pager"><span class="muted">' . $total . ' programme' . ($total === 1 ? '' : 's') . '</span>';
if ($pages > 1) {
    echo '<nav aria-label="Pages">';
    $base = 'programmes.php?' . ($q !== '' ? 'q=' . rawurlencode($q) . '&' : '') . ltrim($extra, '&') . ($extra !== '' ? '&' : '');
    if ($page > 1) { echo '<a class="btn btn-light btn-sm" href="' . e(url($base . 'page=' . ($page - 1))) . '">&laquo; Previous</a>'; }
    echo '<span class="pager-now">Page ' . $page . ' of ' . $pages . '</span>';
    if ($page < $pages) { echo '<a class="btn btn-light btn-sm" href="' . e(url($base . 'page=' . ($page + 1))) . '">Next &raquo;</a>'; }
    echo '</nav>';
}
echo '</div>'; ?>
</section>
<?php View::publicFooter();
