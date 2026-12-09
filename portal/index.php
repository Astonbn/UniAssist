<?php
/** Portal dashboard. Every number comes from the database; nothing is hard-coded. */
require __DIR__ . '/../app/bootstrap.php';

use UniAssist\Core\Auth;
use UniAssist\Core\Avatar;
use UniAssist\Core\Notice;
use UniAssist\Core\Permission;
use UniAssist\Core\View;
use UniAssist\Modules\Admissions;
use UniAssist\Modules\Finance;
use UniAssist\Modules\Registration;
use UniAssist\Modules\Results;

$user = Auth::requireLogin();
$pdo = db();
$uid = (int) $user['id'];
$count = function ($sql) use ($pdo) {
    return (int) $pdo->query($sql)->fetchColumn();
};
$one = function ($sql, array $args) use ($pdo) {
    $st = $pdo->prepare($sql);
    $st->execute($args);
    return $st->fetchColumn();
};
$charts = array();   // id => chart definition, rendered as JSON for assets/js/dash.js
$tile = function ($label, $value, $icon, $href = null, $note = '') {
    $inner = '<span class="stat-icon"><i class="fa-solid ' . e($icon) . '" aria-hidden="true"></i></span><span><strong>' . e((string) $value) . '</strong><small>' . e($label) . '</small>' . ($note !== '' ? '<em>' . e($note) . '</em>' : '') . '</span>';
    return $href ? '<a class="stat ums-card" href="' . e(url($href)) . '">' . $inner . '</a>' : '<div class="stat ums-card">' . $inner . '</div>';
};
$link = function ($label, $icon, $href) {
    return '<a class="quick-link" href="' . e(url($href)) . '"><i class="fa-solid ' . e($icon) . '" aria-hidden="true"></i><span>' . e($label) . '</span></a>';
};

$roleNames = array();
$rk = Permission::roleKeys($uid);
if ($rk) {
    $st = $pdo->prepare('SELECT role_name FROM roles WHERE role_key IN (' . implode(',', array_fill(0, count($rk), '?')) . ') ORDER BY sort_order');
    $st->execute($rk);
    $roleNames = $st->fetchAll(PDO::FETCH_COLUMN);
}
$stu = Permission::can('registration.self') ? Registration::studentForUser($uid) : null;
$sem = Registration::currentSemester();
$first = explode(' ', trim($user['full_name']))[0];

View::portalHeader('Dashboard', 'portal/index.php');

/* ------------------------------------------------------------------ welcome banner */
echo '<section class="dash-banner">' . View::heroPhoto('campus') . '<div class="dash-banner-in">';
echo '<span class="dash-avatar">' . Avatar::badge($uid, $user['full_name']) . '</span><div><p class="eyebrow">' . e(implode(', ', $roleNames)) . '</p><h2>Welcome, ' . e($first) . '</h2><p class="dash-sub">';
if ($stu) {
    echo e($stu['programme_name']) . ' &middot; Year ' . (int) $stu['year_of_study'] . ' &middot; ' . e($stu['student_number']);
} else {
    echo $user['last_login'] ? 'Last login: ' . e(date('j M Y, H:i', strtotime($user['last_login']))) : 'This is your first login.';
}
echo '</p></div></div></section>';

/* ------------------------------------------------------------------ student */
if ($stu) {
    $sid = (int) $stu['id'];
    $tiles = '';
    if (Permission::can('finance.self')) {
        $t = Finance::totals($sid);
        $tiles .= $tile($t['balance'] < 0 ? 'Fee credit' : 'Fee balance', Finance::money(abs($t['balance'])), 'fa-wallet', 'portal/my-fees.php');
    }
    if ($sem) {
        $tiles .= $tile('Credits registered', Registration::credits($sid, (int) $sem['id']), 'fa-list-check', 'portal/registration.php', $sem['name'] . ': registration ' . (Registration::windowOpen($sem) ? 'open' : 'closed'));
    }
    list($sems, $cgpa, $earned) = Results::transcript($sid);
    if ($sems) {
        $tiles .= $tile('Cumulative GPA', $cgpa, 'fa-chart-line', 'portal/my-results.php', (int) $earned . ' credits earned');
    } else {
        $tiles .= $tile('Credits earned', 0, 'fa-award', 'portal/my-results.php', 'No published results yet');
    }
    if (Permission::can('finance.self')) {
        $tiles .= $tile('Open requests', (int) $one("SELECT COUNT(*) FROM student_requests WHERE student_id = ? AND status IN ('submitted','in_progress')", array($sid)), 'fa-inbox', 'portal/my-requests.php');
    }
    echo '<div class="stat-grid">' . $tiles . '</div>';

    echo '<div class="dash-cols"><section class="ums-card pad"><h3>Today\'s classes</h3>';
    $rows = array();
    if ($sem) {
        $q = $pdo->prepare("SELECT TIME_FORMAT(t.start_time,'%H:%i') AS st, TIME_FORMAT(t.end_time,'%H:%i') AS et, c.code, c.title, v.code AS venue
            FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id JOIN timetable_slots t ON t.offering_id = o.id JOIN venues v ON v.id = t.venue_id
            WHERE r.student_id = ? AND r.status = 'registered' AND o.semester_id = ? AND t.day_of_week = ? ORDER BY t.start_time");
        $q->execute(array($sid, (int) $sem['id'], (int) date('N')));
        $rows = $q->fetchAll();
    }
    if (!$rows) {
        echo '<p class="muted">No classes scheduled today (' . e(date('l')) . ').</p>';
    } else {
        echo '<ul class="timeline-list">';
        foreach ($rows as $r) {
            echo '<li><time>' . e($r['st']) . ' - ' . e($r['et']) . '</time><span><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '<small>' . e($r['venue']) . '</small></span></li>';
        }
        echo '</ul>';
    }
    echo '<a class="btn btn-link" href="' . e(url('portal/my-timetable.php')) . '">Full timetable <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>';
    echo '<h3 class="sub-h">Examinations</h3><p class="muted">The examination timetable is not published in this system yet. Watch the announcements for exam dates.</p></section>';

    echo '<section class="ums-card pad"><h3>Quick actions</h3><div class="quick-grid">'
        . $link('Course registration', 'fa-list-check', 'portal/registration.php') . $link('My results', 'fa-square-poll-vertical', 'portal/my-results.php') . $link('My fees', 'fa-receipt', 'portal/my-fees.php')
        . $link('Timetable', 'fa-calendar-days', 'portal/my-timetable.php') . $link('Requests', 'fa-inbox', 'portal/my-requests.php') . $link('Accommodation', 'fa-bed', 'portal/my-accommodation.php')
        . $link('Library', 'fa-book-open', 'portal/my-library.php') . $link('My profile', 'fa-user', 'portal/profile.php') . '</div></section></div>';
}

/* ------------------------------------------------------------------ announcements (everyone) */
$ann = Notice::forUser($uid, 4);
ob_start();
echo '<section class="ums-card pad"><div class="section-head tight"><h3>Recent announcements</h3><a class="btn btn-link" href="' . e(url('portal/announcements.php')) . '">All announcements <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a></div>';
if (!$ann) {
    echo '<p class="muted">No announcements for you right now.</p>';
} else {
    echo '<ul class="ann-list">';
    foreach ($ann as $a) {
        echo '<li><time datetime="' . e(date('Y-m-d', strtotime($a['published_at']))) . '">' . e(date('j M', strtotime($a['published_at']))) . '</time><div><strong>' . e($a['title']) . '</strong><p>' . e(mb_strlen($a['body']) > 140 ? mb_substr($a['body'], 0, 140) . '...' : $a['body']) . '</p></div></li>';
    }
    echo '</ul>';
}
echo '</section>';
$annHtml = ob_get_clean();
if ($stu) { echo $annHtml; $annHtml = ''; }

/* ------------------------------------------------------------------ lecturer */
if (Permission::can('teaching.own') && (Permission::hasRole('lecturer', $uid) || $pdo->query('SELECT COUNT(*) FROM course_lecturers WHERE user_id = ' . $uid)->fetchColumn() > 0)) {
    $q = $pdo->prepare("SELECT o.id, c.code, c.title, (SELECT COUNT(*) FROM course_registrations r WHERE r.offering_id = o.id AND r.status = 'registered') AS n
        FROM course_lecturers cl JOIN course_offerings o ON o.id = cl.offering_id JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id WHERE cl.user_id = ? AND s.is_current = 1 ORDER BY c.code");
    $q->execute(array($uid));
    $courses = $q->fetchAll();
    $today = $pdo->prepare("SELECT TIME_FORMAT(t.start_time,'%H:%i') AS st, TIME_FORMAT(t.end_time,'%H:%i') AS et, c.code, c.title, v.code AS venue
        FROM course_lecturers cl JOIN course_offerings o ON o.id = cl.offering_id JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id JOIN timetable_slots t ON t.offering_id = o.id JOIN venues v ON v.id = t.venue_id
        WHERE cl.user_id = ? AND s.is_current = 1 AND t.day_of_week = ? ORDER BY t.start_time");
    $today->execute(array($uid, (int) date('N')));
    $slots = $today->fetchAll();
    $students = 0;
    foreach ($courses as $c) { $students += (int) $c['n']; }
    echo '<h2 class="dash-h">Teaching</h2><div class="stat-grid">' . $tile('Courses this semester', count($courses), 'fa-chalkboard-user', 'portal/my-courses.php') . $tile('Registered students', $students, 'fa-users', 'portal/my-courses.php') . $tile('Classes today', count($slots), 'fa-calendar-day', 'portal/timetable.php') . '</div>';
    echo '<div class="dash-cols"><section class="ums-card pad"><h3>Assigned courses</h3>';
    if (!$courses) { echo '<p class="muted">No courses are assigned to you this semester.</p>'; } else {
        echo '<ul class="plain-rows">';
        foreach ($courses as $c) { echo '<li><span><strong>' . e($c['code']) . '</strong> ' . e($c['title']) . '</span><span class="muted">' . (int) $c['n'] . ' students</span></li>'; }
        echo '</ul>';
    }
    echo '<a class="btn btn-primary" href="' . e(url('portal/my-courses.php')) . '">Open my courses</a></section><section class="ums-card pad"><h3>Today\'s schedule</h3>';
    if (!$slots) { echo '<p class="muted">No classes to teach today.</p>'; } else {
        echo '<ul class="timeline-list">';
        foreach ($slots as $r) { echo '<li><time>' . e($r['st']) . ' - ' . e($r['et']) . '</time><span><strong>' . e($r['code']) . '</strong> ' . e($r['title']) . '<small>' . e($r['venue']) . '</small></span></li>'; }
        echo '</ul>';
    }
    echo '</section></div>';
}

/* ------------------------------------------------------------------ administration */
$isAdmin = Permission::can('users.manage') || Permission::can('audit.view');
if ($isAdmin) {
    $tiles = $tile('Users', $count('SELECT COUNT(*) FROM users'), 'fa-users', Permission::can('users.manage') ? 'portal/users.php' : null)
        . $tile('Active students', $count("SELECT COUNT(*) FROM students WHERE status = 'active'"), 'fa-user-graduate', Permission::can('students.view') ? 'portal/students.php' : null)
        . $tile('Programmes', $count('SELECT COUNT(*) FROM programmes WHERE is_active = 1'), 'fa-graduation-cap', Permission::can('structure.view') ? 'portal/programmes.php' : null)
        . $tile('Pending applications', $count("SELECT COUNT(*) FROM applications WHERE status IN ('submitted','under_review','info_requested')"), 'fa-file-signature', Permission::can('applications.view') ? 'portal/applications.php' : null);
    echo '<h2 class="dash-h">Administration</h2><div class="stat-grid">' . $tiles . '</div>';

    $enr = $pdo->query("SELECT p.code, COUNT(s.id) n FROM programmes p LEFT JOIN students s ON s.programme_id = p.id AND s.status = 'active' WHERE p.is_active = 1 GROUP BY p.id, p.code ORDER BY p.code")->fetchAll(PDO::FETCH_NUM);
    $apps = $pdo->query("SELECT status, COUNT(*) FROM applications GROUP BY status ORDER BY FIELD(status,'draft','submitted','under_review','info_requested','accepted','rejected','enrolled','withdrawn')")->fetchAll(PDO::FETCH_NUM);
    $charts['enrol'] = array('type' => 'bar', 'title' => 'Active students by programme', 'labels' => array_column($enr, 0), 'datasets' => array(array('label' => 'Students', 'data' => array_map('intval', array_column($enr, 1)))));
    $charts['apps'] = array('type' => 'doughnut', 'title' => 'Applications by status', 'labels' => array_map(function ($r) { return ucfirst(str_replace('_', ' ', $r[0])); }, $apps), 'datasets' => array(array('label' => 'Applications', 'data' => array_map('intval', array_column($apps, 1)))));
    echo '<div class="dash-cols"><section class="ums-card pad"><h3>Student enrolment</h3>' . ($enr && array_sum(array_column($enr, 1)) > 0 ? '<div class="chart-box"><canvas data-chart="enrol" role="img" aria-label="Active students by programme"></canvas></div>' : '<p class="muted">No students are enrolled yet.</p>') . '</section>'
        . '<section class="ums-card pad"><h3>Admissions</h3>' . ($apps ? '<div class="chart-box"><canvas data-chart="apps" role="img" aria-label="Applications by status"></canvas></div>' : '<p class="muted">No applications yet.</p>') . '</section></div>';

    $byRole = $pdo->query('SELECT r.role_name, COUNT(DISTINCT u.id) AS n FROM roles r LEFT JOIN user_roles ur ON ur.role_id = r.id LEFT JOIN users u ON u.id = ur.user_id AND u.status = \'active\' GROUP BY r.id, r.role_name, r.sort_order ORDER BY r.sort_order')->fetchAll();
    $max = 1;
    foreach ($byRole as $r) { $max = max($max, (int) $r['n']); }
    echo '<div class="dash-cols"><section class="ums-card pad"><h3>Active users by role</h3><ul class="bars">';
    foreach ($byRole as $r) {
        echo '<li><span class="bar-label">' . e($r['role_name']) . '</span><span class="bar"><i style="width:' . (int) round(100 * $r['n'] / $max) . '%"></i></span><span class="bar-n">' . (int) $r['n'] . '</span></li>';
    }
    echo '</ul></section>';
    if (Permission::can('audit.view')) {
        $rows = $pdo->query('SELECT a.created_at, a.action, u.username FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 8')->fetchAll();
        echo '<section class="ums-card pad"><h3>Recent activity</h3>';
        if (!$rows) { echo '<p class="muted">No activity recorded yet.</p>'; } else {
            echo '<ul class="activity">';
            foreach ($rows as $r) { echo '<li><code>' . e($r['action']) . '</code><span class="muted">' . e($r['username'] !== null ? $r['username'] : 'system') . ' &middot; ' . e(date('j M, H:i', strtotime($r['created_at']))) . '</span></li>'; }
            echo '</ul><a class="btn btn-link" href="' . e(url('portal/audit.php')) . '">Open the audit log <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>';
        }
        echo '</section>';
    }
    echo '</div>';
}

/* ------------------------------------------------------------------ admissions staff */
if (Permission::can('applications.view') && !$isAdmin) {
    $byStatus = $pdo->query('SELECT status, COUNT(*) FROM applications GROUP BY status')->fetchAll(PDO::FETCH_KEY_PAIR);
    echo '<h2 class="dash-h">Admissions</h2><div class="stat-grid">'
        . $tile('Awaiting review', (int) ($byStatus['submitted'] ?? 0), 'fa-inbox', 'portal/applications.php?status=submitted') . $tile('Under review', (int) ($byStatus['under_review'] ?? 0), 'fa-magnifying-glass', 'portal/applications.php?status=under_review')
        . $tile('Accepted (to enrol)', (int) ($byStatus['accepted'] ?? 0), 'fa-circle-check', 'portal/applications.php?status=accepted') . $tile('Students', $count('SELECT COUNT(*) FROM students'), 'fa-user-graduate', 'portal/students.php') . '</div>';
}
if (Permission::can('applications.apply')) {
    $ap = $pdo->prepare('SELECT a.id, a.application_no, a.status, p.name AS programme_name FROM applications a JOIN applicants x ON x.id = a.applicant_id JOIN programmes p ON p.id = a.programme_id WHERE x.user_id = ? ORDER BY a.id DESC LIMIT 5');
    $ap->execute(array($uid));
    echo '<section class="ums-card pad"><h3>Your applications</h3>';
    $mine = $ap->fetchAll();
    if (!$mine) { echo '<p class="muted">You have not started an application yet.</p>'; }
    foreach ($mine as $a) {
        echo '<article class="mini-notice"><strong>' . e($a['programme_name']) . '</strong> ' . Admissions::badge($a['status']) . '<p class="muted">' . e($a['application_no']) . ' &middot; <a href="' . e(url('portal/application.php?id=' . (int) $a['id'])) . '">Open</a></p></article>';
    }
    echo '<a class="btn btn-primary" href="' . e(url('portal/my-applications.php')) . '">Applications and new application</a></section>';
}

/* ------------------------------------------------------------------ results approval */
if (Permission::can('results.approve') || Permission::can('results.publish')) {
    $pend = 0;
    $q = $pdo->query("SELECT o.id, SUM(cr.status = 'submitted') AS a, SUM(cr.status = 'approved') AS b FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id JOIN course_offerings o ON o.id = g.offering_id GROUP BY o.id HAVING a > 0 OR b > 0");
    foreach ($q->fetchAll() as $r) {
        if (((int) $r['a'] > 0 && Results::canApprove($uid, (int) $r['id'])) || ((int) $r['b'] > 0 && Permission::can('results.publish'))) { $pend++; }
    }
    echo '<section class="ums-card pad"><h3>Examination results</h3><p><strong>' . $pend . '</strong> course(s) waiting for your action.</p><a class="btn btn-primary" href="' . e(url('portal/results-queue.php')) . '">Open the queue</a></section>';
}

/* ------------------------------------------------------------------ finance */
if (Permission::can('finance.view')) {
    $inv = (float) $pdo->query("SELECT COALESCE(SUM(total),0) FROM invoices WHERE status = 'issued'")->fetchColumn();
    $pay = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'valid'")->fetchColumn();
    $month = (float) $pdo->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status = 'valid' AND paid_on >= DATE_FORMAT(CURDATE(), '%Y-%m-01')")->fetchColumn();
    echo '<h2 class="dash-h">Finance</h2><div class="stat-grid">' . $tile('Total invoiced', Finance::money($inv), 'fa-file-invoice-dollar', 'portal/invoices.php') . $tile('Total received', Finance::money($pay), 'fa-money-bill-wave', 'portal/payments.php')
        . $tile('Outstanding', Finance::money(max(0, $inv - $pay)), 'fa-scale-unbalanced', 'portal/invoices.php') . $tile('Received this month', Finance::money($month), 'fa-calendar-check', 'portal/payments.php') . '</div>';
    $m = $pdo->query("SELECT DATE_FORMAT(paid_on, '%b %Y') lbl, DATE_FORMAT(paid_on, '%Y-%m') k, SUM(amount) FROM payments WHERE status = 'valid' AND paid_on >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH) GROUP BY k, lbl ORDER BY k")->fetchAll(PDO::FETCH_NUM);
    $charts['pay'] = array('type' => 'bar', 'title' => 'Payments received, last 6 months', 'labels' => array_column($m, 0), 'datasets' => array(array('label' => 'Received', 'data' => array_map('floatval', array_column($m, 2)))));
    $charts['col'] = array('type' => 'doughnut', 'title' => 'Collected and outstanding', 'labels' => array('Received', 'Outstanding'), 'datasets' => array(array('label' => 'Amount', 'data' => array(round($pay, 2), round(max(0, $inv - $pay), 2)))));
    $recent = $pdo->query("SELECT y.id, y.receipt_no, y.amount, y.method, y.paid_on, s.student_number FROM payments y JOIN students s ON s.id = y.student_id WHERE y.status = 'valid' ORDER BY y.id DESC LIMIT 6")->fetchAll();
    echo '<div class="dash-cols"><section class="ums-card pad"><h3>Revenue</h3>' . ($m ? '<div class="chart-box"><canvas data-chart="pay" role="img" aria-label="Payments received per month"></canvas></div>' : '<p class="muted">No payments recorded yet.</p>') . '</section>'
        . '<section class="ums-card pad"><h3>Fee collection</h3>' . ($inv > 0 ? '<div class="chart-box"><canvas data-chart="col" role="img" aria-label="Collected against outstanding fees"></canvas></div>' : '<p class="muted">No invoices have been issued yet.</p>') . '</section></div>';
    echo '<section class="ums-card table-card"><h3 class="card-h">Recent payments</h3>';
    if (!$recent) { echo '<p class="muted pad">No payments recorded yet.</p>'; } else {
        echo '<div class="table-scroll"><table class="ums-table"><thead><tr><th>Receipt</th><th>Student</th><th>Date</th><th>Method</th><th class="num">Amount</th></tr></thead><tbody>';
        foreach ($recent as $r) {
            echo '<tr><td data-label="Receipt"><a href="' . e(url('portal/payment.php?id=' . (int) $r['id'])) . '">' . e($r['receipt_no']) . '</a></td><td data-label="Student">' . e($r['student_number']) . '</td><td data-label="Date">' . e(date('j M Y', strtotime($r['paid_on']))) . '</td><td data-label="Method">' . e(Finance::METHODS[$r['method']]) . '</td><td class="num" data-label="Amount">' . Finance::money($r['amount']) . '</td></tr>';
        }
        echo '</tbody></table></div>';
    }
    echo '</section>';
}

/* ------------------------------------------------------------------ other offices */
echo $annHtml;
$office = '';
if (Permission::can('accommodation.manage')) {
    $office .= '<section class="ums-card pad"><h3>Accommodation</h3><p><strong>' . $count("SELECT COUNT(*) FROM accommodation_applications WHERE status = 'pending'") . '</strong> application(s) waiting, <strong>' . $count("SELECT COUNT(*) FROM room_allocations WHERE status = 'active'") . '</strong> bed(s) occupied.</p><a class="btn btn-primary" href="' . e(url('portal/accommodation.php')) . '">Open</a></section>';
}
if (Permission::can('library.manage')) {
    $office .= '<section class="ums-card pad"><h3>Library</h3><p><strong>' . $count('SELECT COUNT(*) FROM library_loans WHERE returned_on IS NULL') . '</strong> item(s) on loan, <strong>' . $count('SELECT COUNT(*) FROM library_loans WHERE returned_on IS NULL AND due_on < CURDATE()') . '</strong> overdue.</p><a class="btn btn-primary" href="' . e(url('portal/library-loans.php')) . '">Open loans</a></section>';
}
if (Permission::can('requests.manage')) {
    $office .= '<section class="ums-card pad"><h3>Student requests</h3><p><strong>' . $count("SELECT COUNT(*) FROM student_requests WHERE status IN ('submitted','in_progress')") . '</strong> open request(s).</p><a class="btn btn-primary" href="' . e(url('portal/requests.php')) . '">Open queue</a></section>';
}
if (Permission::can('hr.manage')) {
    $office .= '<section class="ums-card pad"><h3>Human resources</h3><p><strong>' . $count("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'") . '</strong> leave request(s) pending, <strong>' . $count("SELECT COUNT(*) FROM staff_profiles WHERE status = 'active'") . '</strong> active staff.</p><a class="btn btn-primary" href="' . e(url('portal/leave-requests.php')) . '">Leave requests</a></section>';
}
if (Permission::can('hr.self')) {
    $left = 0;
    foreach (\UniAssist\Modules\Hr::balances($uid, (int) date('Y')) as $b) { if ($b['name'] === 'Annual leave') { $left = $b['left']; } }
    $office .= '<section class="ums-card pad"><h3>My leave</h3><p>Annual leave remaining this year: <strong>' . (int) $left . '</strong> day(s).</p><a class="btn btn-primary" href="' . e(url('portal/my-leave.php')) . '">My leave</a></section>';
}
if ($office !== '') {
    echo '<div class="dash-cards">' . $office . '</div>';
}

if ($charts) {
    echo '<script type="application/json" id="dash-charts">' . json_encode($charts, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR) . '</script>';
    echo '<script src="' . e(asset('assets/vendor/chart.umd.js')) . '"></script><script src="' . e(asset('assets/js/dash.js')) . '"></script>';
}
View::portalFooter();
