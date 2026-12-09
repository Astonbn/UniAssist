<?php
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\View;
use UniAssist\Modules\Export;
use UniAssist\Modules\Reports;
use UniAssist\Modules\Ui;

$user = Auth::requireLogin();
$uid = (int) $user['id'];
$key = get_str('r');
$avail = Reports::available($uid);
if (!isset($avail[$key])) {
    Audit::log('access.denied', 'report', $key, 'report not available');
    View::error(403, 'You do not have permission to open this report.');
}
$def = $avail[$key];
$f = Reports::filters($key, $_GET);
$res = Reports::run($key, $f);
if ($res === null) {
    View::error(404, 'Report not found.');
}
$labels = Reports::filterLabels($key, $f);
$title = $def[0];

$export = get_str('export');
if ($export !== '') {
    if (!in_array($export, array('csv', 'xlsx', 'pdf'), true)) {
        View::error(400, 'Unknown export format.');
    }
    $bytes = null;
    $mime = '';
    if ($export === 'csv') { $bytes = Export::csv($title, $res, $labels); $mime = 'text/csv; charset=UTF-8'; }
    elseif ($export === 'xlsx') { $bytes = Export::xlsx($title, $res, $labels); $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'; }
    else { $bytes = Export::pdf($title, $res, $labels); $mime = 'application/pdf'; }
    if ($bytes === null) {
        View::error(501, 'This export format is not available on this server (PHP zip extension missing).');
    }
    Audit::log('report.export', 'report', $key, $export . ', ' . count($res['rows']) . ' rows');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . Export::filename($key, $export) . '"');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $bytes;
    exit;
}
Audit::log('report.view', 'report', $key, '');

$pdo = db();
$qs = array('r' => $key);
foreach ($f as $k => $v) { if ($v !== '' && $v !== 0) { $qs[$k] = $v; } }
$exportUrl = function ($fmt) use ($qs) { return url('portal/report.php?' . http_build_query($qs + array('export' => $fmt))); };

View::portalHeader($title, 'portal/reports.php');
echo '<p><a href="' . e(url('portal/reports.php')) . '">&larr; All reports</a></p>';
echo '<p class="muted">' . e($def[3]) . '</p>';

// filters
if ($f) {
    echo '<form method="get" class="ums-card pad filter-bar report-filter"><input type="hidden" name="r" value="' . e($key) . '">';
    foreach ($f as $name => $val) {
        if ($name === 'semester') {
            $opts = array();
            foreach ($pdo->query('SELECT s.id, CONCAT(y.name, " - ", s.name) n FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id ORDER BY y.id DESC, s.id DESC')->fetchAll() as $o) { $opts[$o['id']] = $o['n']; }
            Ui::select('semester', 'Semester', $opts, (string) $val);
        } elseif ($name === 'programme') {
            $opts = array('' => 'All programmes');
            foreach ($pdo->query('SELECT id, name FROM programmes ORDER BY name')->fetchAll() as $o) { $opts[$o['id']] = $o['name']; }
            Ui::select('programme', 'Programme', $opts, (string) ($val ?: ''));
        } elseif ($name === 'intake') {
            $opts = array('' => 'All intakes');
            foreach ($pdo->query('SELECT id, name FROM intakes ORDER BY id DESC')->fetchAll() as $o) { $opts[$o['id']] = $o['name']; }
            Ui::select('intake', 'Intake', $opts, (string) ($val ?: ''));
        } elseif ($name === 'year') {
            Ui::input('year', 'Year', (string) $val, 'number');
        } else {
            Ui::input($name, $name === 'from' ? 'From' : 'To', (string) $val, 'date');
        }
    }
    echo '<button class="btn btn-primary" type="submit">Apply</button></form>';
}

echo '<div class="report-actions"><a class="btn btn-outline" href="' . e($exportUrl('pdf')) . '"><i class="fa-solid fa-file-pdf"></i> PDF</a> <a class="btn btn-outline" href="' . e($exportUrl('xlsx')) . '"><i class="fa-solid fa-file-excel"></i> Excel</a> <a class="btn btn-outline" href="' . e($exportUrl('csv')) . '"><i class="fa-solid fa-file-csv"></i> CSV</a> <button class="btn btn-outline" type="button" data-print><i class="fa-solid fa-print"></i> Print</button></div>';

if ($res['summary']) {
    echo '<div class="stat-grid">';
    foreach ($res['summary'] as $k => $v) {
        echo '<div class="stat ums-card"><span><strong>' . e((string) $v) . '</strong><small>' . e($k) . '</small></span></div>';
    }
    echo '</div>';
}

if ($res['chart'] && $res['rows']) {
    echo '<div class="ums-card pad"><h3 class="card-h">' . e($res['chart']['title']) . '</h3><div class="chart-box"><canvas id="report-chart" role="img" aria-label="' . e($res['chart']['title']) . '"></canvas></div>';
    echo '<script type="application/json" id="report-chart-data">' . json_encode($res['chart'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) . '</script></div>';
}

$cap = 300;
echo '<div class="ums-card table-card"><h3 class="card-h">Data</h3>';
if (!$res['rows']) {
    echo '<p class="muted pad">No data for the selected filters.</p>';
} else {
    echo '<div class="table-scroll"><table class="ums-table"><thead><tr>';
    foreach ($res['columns'] as $c) { echo '<th' . ($c[2] === 'text' || $c[2] === 'date' ? '' : ' class="num"') . '>' . e($c[1]) . '</th>'; }
    echo '</tr></thead><tbody>';
    foreach (array_slice($res['rows'], 0, $cap) as $r) {
        echo '<tr>';
        foreach ($res['columns'] as $i => $c) {
            echo '<td data-label="' . e($c[1]) . '"' . ($c[2] === 'text' || $c[2] === 'date' ? '' : ' class="num"') . '>' . e(Export::text($r[$i], $c[2])) . '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    if (count($res['rows']) > $cap) {
        echo '<p class="muted pad">Showing the first ' . $cap . ' of ' . count($res['rows']) . ' rows. Export to see all rows.</p>';
    }
}
echo '</div>';
if ($res['notes']) { echo '<p class="muted">' . e($res['notes']) . '</p>'; }
echo '<script src="' . e(asset('assets/vendor/chart.umd.js')) . '"></script><script src="' . e(asset('assets/js/reports.js')) . '"></script>';
View::portalFooter();
