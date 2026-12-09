<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Results;

$user = Auth::requirePermission('results.self');
$stu = Registration::studentForUser((int) $user['id']);
if (!$stu) { View::error(403, 'No student record is linked to your account.'); }
list($sems, $cgpa, $earned) = Results::transcript((int) $stu['id']);
View::portalHeader('My results', 'portal/my-results.php');
echo '<div class="ums-card"><div class="row-between"><div><h2>Published results</h2><p class="muted">Only results approved and published by the registrar are shown.</p></div><div><a class="btn btn-light" href="' . e(url('portal/transcript.php')) . '"><i class="fa-solid fa-print" aria-hidden="true"></i> Transcript</a></div></div></div>';
if (!$sems) { echo '<div class="ums-card empty"><i class="fa-regular fa-file-lines" aria-hidden="true"></i><h2>No published results yet</h2></div>'; }
foreach (array_reverse($sems, true) as $s) {
    echo '<div class="ums-card table-card"><h3 class="card-h">' . e($s['label']) . ' <span class="badge badge-info">GPA ' . e($s['gpa']) . '</span></h3><div class="table-scroll"><table class="ums-table"><thead><tr><th>Course</th><th>Credits</th><th>Mark</th><th>Grade</th><th>Result</th></tr></thead><tbody>';
    foreach ($s['rows'] as $r) {
        echo '<tr><td data-label="Course"><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '</td><td data-label="Credits">' . (int) $r['credits'] . '</td><td data-label="Mark">' . e($r['final_mark']) . '</td><td data-label="Grade"><strong>' . e($r['grade']) . '</strong></td><td data-label="Result"><span class="badge ' . ((int) $r['is_pass'] ? 'badge-ok' : 'badge-warn') . '">' . ((int) $r['is_pass'] ? 'Pass' : 'Fail') . '</span></td></tr>';
    }
    echo '</tbody></table></div></div>';
}
if ($sems) { echo '<p class="muted">Cumulative GPA: <strong>' . e($cgpa) . '</strong> &middot; Credits earned: <strong>' . (int) $earned . '</strong></p>'; }
View::portalFooter();
