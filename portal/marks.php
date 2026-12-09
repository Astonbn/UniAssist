<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\View;
use UniAssist\Modules\Results;
use UniAssist\Modules\Teaching;
use UniAssist\Modules\Ui;

list($off, $edit, $user) = Teaching::open(get_int('offering'), 'results.view');
$pdo = db();
$oid = (int) $off['id'];
$self = 'portal/marks.php?offering=' . $oid;
$open = Results::marksOpen($oid);
if (is_post()) {
    verify_csrf();
    if (!$edit) {
        Audit::log('access.denied', 'course_offering', (string) $oid, 'marks write attempt');
        View::error(403, 'Only the assigned lecturer can change assessments and marks.');
    }
    if (!$open) {
        set_flash('error', 'Results were already submitted, so marks are locked. Ask the head of department to return them if a correction is needed.');
        redirect(url($self));
    }
    $action = post_str('action', 20);
    if ($action === 'add_component') {
        $name = post_str('name', 80);
        $w = isset($_POST['weight']) && is_numeric($_POST['weight']) ? round((float) $_POST['weight'], 2) : 0;
        $max = isset($_POST['max_mark']) && is_numeric($_POST['max_mark']) ? round((float) $_POST['max_mark'], 2) : 0;
        if ($name === '' || $w <= 0 || $w > 100 || $max <= 0 || $max > 1000) {
            set_flash('error', 'Enter a name, a weight between 0 and 100 and a maximum mark above 0.');
        } elseif (Results::weightTotal($oid) + $w > 100.0) {
            set_flash('error', 'The weights would exceed 100% (now ' . Results::weightTotal($oid) . '%).');
        } else {
            try {
                $pdo->prepare('INSERT INTO assessment_components (offering_id, name, weight, max_mark) VALUES (?,?,?,?)')->execute(array($oid, $name, $w, $max));
                Audit::log('assessment.component_added', 'course_offering', (string) $oid, $name . ' ' . $w . '%');
                set_flash('success', 'Assessment added.');
            } catch (PDOException $ex) {
                set_flash('error', $ex->getCode() === '23000' ? 'There is already an assessment with that name.' : 'The assessment could not be saved.');
            }
        }
    } elseif ($action === 'delete_component') {
        $pdo->prepare('DELETE FROM assessment_components WHERE id = ? AND offering_id = ?')->execute(array(post_int('component_id'), $oid));
        Audit::log('assessment.component_deleted', 'course_offering', (string) $oid, (string) post_int('component_id'));
        set_flash('success', 'Assessment removed (with its marks).');
    } elseif ($action === 'save_marks') {
        $comps = array();
        foreach (Results::components($oid) as $c) { $comps[(int) $c['id']] = $c; }
        $students = array();
        foreach (Teaching::registered($oid) as $s) { $students[(int) $s['student_id']] = true; }
        $in = isset($_POST['mark']) && is_array($_POST['mark']) ? $_POST['mark'] : array();
        $todo = array();
        $bad = '';
        foreach ($in as $cid => $byStudent) {
            if (!ctype_digit((string) $cid) || !isset($comps[(int) $cid]) || !is_array($byStudent)) { continue; }
            foreach ($byStudent as $sid => $v) {
                if (!ctype_digit((string) $sid) || !isset($students[(int) $sid]) || !is_string($v)) { continue; }
                $v = trim($v);
                if ($v === '') { $todo[] = array((int) $cid, (int) $sid, null); continue; }
                if (!is_numeric($v) || (float) $v < 0 || (float) $v > (float) $comps[(int) $cid]['max_mark']) {
                    $bad = 'Marks for "' . $comps[(int) $cid]['name'] . '" must be numbers from 0 to ' . (float) $comps[(int) $cid]['max_mark'] . '.';
                    break 2;
                }
                $todo[] = array((int) $cid, (int) $sid, round((float) $v, 2));
            }
        }
        if ($bad !== '') {
            set_flash('error', $bad . ' Nothing was saved.');
        } else {
            $pdo->beginTransaction();
            $up = $pdo->prepare('INSERT INTO assessment_marks (component_id, student_id, mark, entered_by) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE mark = VALUES(mark), entered_by = VALUES(entered_by)');
            $del = $pdo->prepare('DELETE FROM assessment_marks WHERE component_id = ? AND student_id = ?');
            foreach ($todo as $t) {
                if ($t[2] === null) { $del->execute(array($t[0], $t[1])); } else { $up->execute(array($t[0], $t[1], $t[2], (int) $user['id'])); }
            }
            $pdo->commit();
            Audit::log('marks.saved', 'course_offering', (string) $oid, $off['code'] . ': ' . count($todo) . ' entries');
            set_flash('success', 'Marks saved.');
        }
    }
    redirect(url($self));
}
$comps = Results::components($oid);
$table = Results::table($oid);
$weight = Results::weightTotal($oid);
$canEdit = $edit && $open;

View::portalHeader('Marks: ' . $off['code'], 'portal/my-courses.php');
echo '<div class="ums-card"><div class="row-between"><div><h2>' . e($off['code'] . ' ' . $off['title']) . '</h2><p class="muted">' . e($off['year_name'] . ' ' . $off['semester_name']) . '</p></div>'
    . '<div><a class="btn btn-light btn-sm" href="' . e(url('portal/results.php?offering=' . $oid)) . '">Results and approval</a></div></div>';
if (!$open) { echo Ui::alert('info', 'Results have been submitted, so marks are locked.'); }
if (!$edit) { echo Ui::alert('info', 'Read-only view.'); }
echo '</div>';
echo '<section class="ums-card"><h3>Assessments <span class="badge ' . ($weight == 100.0 ? 'badge-ok' : 'badge-warn') . '">' . $weight . '% of 100%</span></h3>';
if (!$comps) { echo '<p class="muted">No assessments defined yet (for example "Test 1", "Assignment", "Final exam").</p>'; }
else {
    echo '<ul class="doc-list">';
    foreach ($comps as $c) {
        echo '<li><strong>' . e($c['name']) . '</strong> <span class="muted">weight ' . (float) $c['weight'] . '% &middot; out of ' . (float) $c['max_mark'] . '</span>';
        if ($canEdit) {
            echo '<form method="post" class="inline-form" data-confirm="Remove this assessment and its marks?">' . csrf_field() . '<input type="hidden" name="action" value="delete_component"><input type="hidden" name="component_id" value="' . (int) $c['id'] . '"><button class="btn btn-danger-soft btn-sm" type="submit">Remove</button></form>';
        }
        echo '</li>';
    }
    echo '</ul>';
}
if ($canEdit) {
    echo '<form method="post" novalidate>' . csrf_field() . '<input type="hidden" name="action" value="add_component"><div class="form-grid">';
    Ui::input('name', 'Name', '', 'text', array('required' => true, 'max' => 80));
    Ui::input('weight', 'Weight (% of final mark)', '', 'number', array('required' => true, 'attrs' => 'min="0.01" max="100" step="0.01"'));
    Ui::input('max_mark', 'Maximum mark', '100', 'number', array('required' => true, 'attrs' => 'min="1" max="1000" step="0.01"'));
    echo '</div><div class="form-actions"><button class="btn btn-light" type="submit"><i class="fa-solid fa-plus" aria-hidden="true"></i> Add assessment</button></div></form>';
}
echo '</section>';
if ($comps && $table) {
    echo '<form method="post" class="ums-card table-card">' . csrf_field() . '<input type="hidden" name="action" value="save_marks"><h3 class="card-h">Marks</h3><div class="table-scroll"><table class="ums-table"><thead><tr><th>Student</th>';
    foreach ($comps as $c) { echo '<th>' . e($c['name']) . ' <small>/' . (float) $c['max_mark'] . '</small></th>'; }
    echo '<th>Total</th></tr></thead><tbody>';
    foreach ($table as $s) {
        echo '<tr><td data-label="Student"><strong>' . e($s['student_number']) . '</strong> ' . e($s['full_name']) . '</td>';
        foreach ($comps as $c) {
            $v = isset($s['marks'][$c['id']]) ? (float) $s['marks'][$c['id']] : '';
            echo '<td data-label="' . e($c['name']) . '">' . ($canEdit ? '<input type="number" class="mark-in" name="mark[' . (int) $c['id'] . '][' . (int) $s['student_id'] . ']" value="' . e($v) . '" min="0" max="' . (float) $c['max_mark'] . '" step="0.01" aria-label="' . e($c['name'] . ' - ' . $s['full_name']) . '">' : e($v === '' ? '-' : $v)) . '</td>';
        }
        echo '<td data-label="Total">' . ($s['total'] === null ? '<span class="muted">incomplete</span>' : '<strong>' . e($s['total']) . '</strong>') . '</td></tr>';
    }
    echo '</tbody></table></div>';
    if ($canEdit) { echo '<div class="form-actions" style="padding:1rem 1.25rem"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk" aria-hidden="true"></i> Save marks</button></div>'; }
    echo '</form>';
} elseif ($comps) { echo '<div class="ums-card empty"><p>No students are registered for this course yet.</p></div>'; }
View::portalFooter();
