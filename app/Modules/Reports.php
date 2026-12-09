<?php
namespace UniAssist\Modules;

use UniAssist\Core\Permission;

/**
 * Report catalogue and data. Every number is computed from the database by prepared queries.
 * A report is visible only to users who hold reports.view AND the report's own module permission.
 * Reports contain no free text typed by users (no chatbot messages, no request details).
 *
 * run() returns: array('columns' => [[key,label,type]], 'rows' => [[...]], 'summary' => [label => value], 'chart' => null|array(type,labels,datasets), 'notes' => string)
 * column types: text, int, money, percent, date
 */
class Reports
{
    const MAX_ROWS = 50000;

    public static function catalogue()
    {
        return array(
            'enrolment'        => array('Enrolment by programme and status', 'Students', 'students.view', 'Number of students in each programme by status.', array('programme')),
            'enrolment_gender' => array('Students by year of study and gender', 'Students', 'students.view', 'Year of study against gender, active students only.', array('programme')),
            'applications'     => array('Applications by programme and status', 'Admissions', 'applications.view', 'How applications are moving through the admissions workflow.', array('intake', 'programme')),
            'fees_summary'     => array('Fees: invoiced, paid and outstanding by programme', 'Finance', 'finance.view', 'Valid invoices and payments per programme.', array('programme')),
            'fees_outstanding' => array('Fees: students with an outstanding balance', 'Finance', 'finance.view', 'Students who owe money, largest balance first.', array('programme')),
            'payments'         => array('Payments received by month and method', 'Finance', 'finance.view', 'Valid payments in the date range (default: last 12 months).', array('from', 'to')),
            'registrations'    => array('Course registrations and seat usage', 'Academics', 'registration.view', 'Registered students against capacity for each course offered in a semester.', array('semester')),
            'results_pass'     => array('Results: pass rate by course', 'Academics', 'results.view', 'Published results only: students graded, passed, failed and average mark.', array('semester')),
            'grades'           => array('Results: grade distribution', 'Academics', 'results.view', 'Published results only: how many students got each grade.', array('semester')),
            'attendance'       => array('Attendance by course', 'Academics', 'attendance.view', 'Attendance rate per course and students below the warning percentage.', array('semester')),
            'accommodation'    => array('Accommodation occupancy by hostel', 'Campus services', 'accommodation.manage', 'Beds, occupied beds and pending applications per hostel.', array()),
            'library'          => array('Library: most borrowed titles', 'Campus services', 'library.manage', 'Loans per title in the date range (default: last 12 months).', array('from', 'to')),
            'requests'         => array('Student requests by type and status', 'Campus services', 'requests.manage', 'Requests in the date range (default: last 12 months).', array('from', 'to')),
            'leave'            => array('Leave taken by leave type', 'Human resources', 'hr.manage', 'Requests and working days per leave type for a year.', array('year')),
            'chatbot'          => array('Chatbot usage by day', 'System', 'chatbot.manage', 'Questions asked and answered per day. Message text is never included.', array('from', 'to')),
        );
    }

    /** Catalogue entries the user may open. */
    public static function available($uid)
    {
        if (!Permission::can('reports.view', $uid)) {
            return array();
        }
        $out = array();
        foreach (self::catalogue() as $k => $r) {
            if (Permission::can($r[2], $uid)) {
                $out[$k] = $r;
            }
        }
        return $out;
    }

    /** Validate raw GET values into clean filters for a report. */
    public static function filters($key, array $raw)
    {
        $def = self::catalogue()[$key][4];
        $f = array();
        $pdo = db();
        foreach ($def as $name) {
            $v = isset($raw[$name]) && is_string($raw[$name]) ? trim($raw[$name]) : '';
            if ($name === 'semester') {
                $id = ctype_digit($v) ? (int) $v : 0;
                if ($id <= 0) {
                    $cur = Registration::currentSemester();
                    $id = $cur ? (int) $cur['id'] : 0;
                }
                $f['semester'] = $id;
            } elseif ($name === 'programme' || $name === 'intake') {
                $f[$name] = ctype_digit($v) ? (int) $v : 0;
            } elseif ($name === 'year') {
                $y = ctype_digit($v) ? (int) $v : (int) date('Y');
                $f['year'] = ($y >= 2000 && $y <= 2100) ? $y : (int) date('Y');
            } elseif ($name === 'from' || $name === 'to') {
                $f[$name] = is_valid_date($v) ? $v : '';
            }
        }
        if (array_key_exists('from', $f) && $f['from'] === '') {
            $f['from'] = date('Y-m-d', strtotime('-12 months'));
        }
        if (array_key_exists('to', $f) && $f['to'] === '') {
            $f['to'] = date('Y-m-d');
        }
        if (isset($f['from'], $f['to']) && $f['from'] > $f['to']) {
            list($f['from'], $f['to']) = array($f['to'], $f['from']);
        }
        return $f;
    }

    public static function filterLabels($key, array $f)
    {
        $pdo = db();
        $out = array();
        foreach ($f as $k => $v) {
            if ($k === 'semester' && $v) {
                $st = $pdo->prepare('SELECT CONCAT(y.name, " - ", s.name) FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id WHERE s.id = ?');
                $st->execute(array($v));
                $out['Semester'] = (string) $st->fetchColumn();
            } elseif ($k === 'programme') {
                $name = 'All programmes';
                if ($v) {
                    $st = $pdo->prepare('SELECT name FROM programmes WHERE id = ?');
                    $st->execute(array($v));
                    $name = (string) $st->fetchColumn();
                }
                $out['Programme'] = $name;
            } elseif ($k === 'intake') {
                $name = 'All intakes';
                if ($v) {
                    $st = $pdo->prepare('SELECT name FROM intakes WHERE id = ?');
                    $st->execute(array($v));
                    $name = (string) $st->fetchColumn();
                }
                $out['Intake'] = $name;
            } elseif ($k === 'year') {
                $out['Year'] = (string) $v;
            } elseif ($k === 'from') {
                $out['From'] = $v;
            } elseif ($k === 'to') {
                $out['To'] = $v;
            }
        }
        return $out;
    }

    private static function res(array $cols, array $rows, array $summary = array(), $chart = null, $notes = '')
    {
        return array('columns' => $cols, 'rows' => $rows, 'summary' => $summary, 'chart' => $chart, 'notes' => $notes);
    }

    private static function bar(array $rows, $labelIdx, array $series, $title, $type = 'bar')
    {
        $labels = array();
        foreach ($rows as $r) {
            $labels[] = (string) $r[$labelIdx];
        }
        $ds = array();
        foreach ($series as $label => $idx) {
            $d = array();
            foreach ($rows as $r) {
                $d[] = (float) $r[$idx];
            }
            $ds[] = array('label' => $label, 'data' => $d);
        }
        return array('type' => $type, 'title' => $title, 'labels' => $labels, 'datasets' => $ds);
    }

    public static function run($key, array $f)
    {
        $fn = 'r_' . $key;
        if (!isset(self::catalogue()[$key]) || !method_exists(__CLASS__, $fn)) {
            return null;
        }
        return self::$fn($f);
    }

    /* ------------------------------------------------------------------ reports */

    private static function r_enrolment(array $f)
    {
        $st = db()->prepare("SELECT p.name, SUM(s.status='active') a, SUM(s.status='suspended') su, SUM(s.status='deferred') d, SUM(s.status='withdrawn') w, SUM(s.status='graduated') g, COUNT(s.id) t
            FROM programmes p LEFT JOIN students s ON s.programme_id = p.id WHERE (? = 0 OR p.id = ?) GROUP BY p.id, p.name HAVING t > 0 ORDER BY p.name");
        $st->execute(array($f['programme'], $f['programme']));
        $rows = array();
        $tot = 0;
        $act = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array($r[0], (int) $r[1], (int) $r[2], (int) $r[3], (int) $r[4], (int) $r[5], (int) $r[6]);
            $tot += (int) $r[6];
            $act += (int) $r[1];
        }
        $cols = array(array('p', 'Programme', 'text'), array('a', 'Active', 'int'), array('s', 'Suspended', 'int'), array('d', 'Deferred', 'int'), array('w', 'Withdrawn', 'int'), array('g', 'Graduated', 'int'), array('t', 'Total', 'int'));
        return self::res($cols, $rows, array('Students' => $tot, 'Active' => $act), self::bar($rows, 0, array('Active' => 1, 'Total' => 6), 'Students per programme'));
    }

    private static function r_enrolment_gender(array $f)
    {
        $st = db()->prepare("SELECT year_of_study, SUM(gender='female'), SUM(gender='male'), SUM(gender IN ('other','undisclosed')), COUNT(*) FROM students WHERE status = 'active' AND (? = 0 OR programme_id = ?) GROUP BY year_of_study ORDER BY year_of_study");
        $st->execute(array($f['programme'], $f['programme']));
        $rows = array();
        $tot = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array('Year ' . (int) $r[0], (int) $r[1], (int) $r[2], (int) $r[3], (int) $r[4]);
            $tot += (int) $r[4];
        }
        $cols = array(array('y', 'Year of study', 'text'), array('f', 'Female', 'int'), array('m', 'Male', 'int'), array('o', 'Other / not stated', 'int'), array('t', 'Total', 'int'));
        return self::res($cols, $rows, array('Active students' => $tot), self::bar($rows, 0, array('Female' => 1, 'Male' => 2, 'Other / not stated' => 3), 'Active students by year and gender'));
    }

    private static function r_applications(array $f)
    {
        $statuses = array('draft', 'submitted', 'under_review', 'info_requested', 'accepted', 'rejected', 'enrolled', 'withdrawn');
        $sel = '';
        foreach ($statuses as $s) {
            $sel .= ", SUM(a.status = '" . $s . "')";
        }
        $st = db()->prepare('SELECT p.name' . $sel . ', COUNT(a.id) FROM applications a JOIN programmes p ON p.id = a.programme_id WHERE (? = 0 OR a.intake_id = ?) AND (? = 0 OR a.programme_id = ?) GROUP BY p.id, p.name ORDER BY p.name');
        $st->execute(array($f['intake'], $f['intake'], $f['programme'], $f['programme']));
        $rows = array();
        $tot = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $row = array($r[0]);
            for ($i = 1; $i <= 9; $i++) {
                $row[] = (int) $r[$i];
            }
            $rows[] = $row;
            $tot += (int) $r[9];
        }
        $cols = array(array('p', 'Programme', 'text'));
        foreach ($statuses as $s) {
            $cols[] = array($s, ucfirst(str_replace('_', ' ', $s)), 'int');
        }
        $cols[] = array('t', 'Total', 'int');
        return self::res($cols, $rows, array('Applications' => $tot), self::bar($rows, 0, array('Submitted' => 2, 'Accepted' => 5, 'Enrolled' => 7), 'Applications by programme'));
    }

    private static function feeTotals(array $f)
    {
        $st = db()->prepare("SELECT p.id, p.name, COUNT(DISTINCT s.id) n,
              COALESCE((SELECT SUM(i.total) FROM invoices i JOIN students s2 ON s2.id = i.student_id WHERE s2.programme_id = p.id AND i.status = 'issued'),0) inv,
              COALESCE((SELECT SUM(y.amount) FROM payments y JOIN students s3 ON s3.id = y.student_id WHERE s3.programme_id = p.id AND y.status = 'valid'),0) paid
            FROM programmes p JOIN students s ON s.programme_id = p.id WHERE (? = 0 OR p.id = ?) GROUP BY p.id, p.name ORDER BY p.name");
        $st->execute(array($f['programme'], $f['programme']));
        return $st->fetchAll(\PDO::FETCH_NUM);
    }

    private static function r_fees_summary(array $f)
    {
        $rows = array();
        $ti = $tp = 0.0;
        foreach (self::feeTotals($f) as $r) {
            $rows[] = array($r[1], (int) $r[2], round((float) $r[3], 2), round((float) $r[4], 2), round((float) $r[3] - (float) $r[4], 2), (float) $r[3] > 0 ? round(100 * (float) $r[4] / (float) $r[3], 1) : 0.0);
            $ti += (float) $r[3];
            $tp += (float) $r[4];
        }
        $cols = array(array('p', 'Programme', 'text'), array('n', 'Students', 'int'), array('i', 'Invoiced', 'money'), array('pd', 'Paid', 'money'), array('o', 'Outstanding', 'money'), array('r', 'Collected', 'percent'));
        $sum = array('Invoiced' => number_format($ti, 2), 'Paid' => number_format($tp, 2), 'Outstanding' => number_format($ti - $tp, 2), 'Collection rate' => ($ti > 0 ? round(100 * $tp / $ti, 1) : 0) . '%');
        return self::res($cols, $rows, $sum, self::bar($rows, 0, array('Invoiced' => 2, 'Paid' => 3), 'Invoiced and paid by programme'), 'Amounts are in ' . setting('currency', 'ZMW') . '. A programme row includes all of its students\' invoices and payments.');
    }

    private static function r_fees_outstanding(array $f)
    {
        $st = db()->prepare("SELECT s.student_number, u.full_name, p.name,
              COALESCE((SELECT SUM(i.total) FROM invoices i WHERE i.student_id = s.id AND i.status = 'issued'),0) inv,
              COALESCE((SELECT SUM(y.amount) FROM payments y WHERE y.student_id = s.id AND y.status = 'valid'),0) paid
            FROM students s JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id WHERE (? = 0 OR s.programme_id = ?)
            HAVING inv - paid > 0.004 ORDER BY inv - paid DESC, s.student_number LIMIT " . (int) self::MAX_ROWS);
        $st->execute(array($f['programme'], $f['programme']));
        $rows = array();
        $sum = 0.0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $bal = round((float) $r[3] - (float) $r[4], 2);
            $rows[] = array($r[0], $r[1], $r[2], round((float) $r[3], 2), round((float) $r[4], 2), $bal);
            $sum += $bal;
        }
        $cols = array(array('n', 'Student number', 'text'), array('u', 'Name', 'text'), array('p', 'Programme', 'text'), array('i', 'Invoiced', 'money'), array('pd', 'Paid', 'money'), array('b', 'Balance due', 'money'));
        return self::res($cols, $rows, array('Students owing' => count($rows), 'Total owed' => number_format($sum, 2)), null, 'Contains personal financial data. Handle according to the university\'s data protection rules.');
    }

    private static function r_payments(array $f)
    {
        $st = db()->prepare("SELECT DATE_FORMAT(paid_on, '%Y-%m') m, SUM(CASE WHEN method='cash' THEN amount ELSE 0 END), SUM(CASE WHEN method='bank_deposit' THEN amount ELSE 0 END), SUM(CASE WHEN method='cheque' THEN amount ELSE 0 END), SUM(amount), COUNT(*)
            FROM payments WHERE status = 'valid' AND paid_on BETWEEN ? AND ? GROUP BY m ORDER BY m");
        $st->execute(array($f['from'], $f['to']));
        $rows = array();
        $tot = 0.0;
        $n = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array($r[0], round((float) $r[1], 2), round((float) $r[2], 2), round((float) $r[3], 2), round((float) $r[4], 2), (int) $r[5]);
            $tot += (float) $r[4];
            $n += (int) $r[5];
        }
        $cols = array(array('m', 'Month', 'text'), array('c', 'Cash', 'money'), array('b', 'Bank deposit', 'money'), array('q', 'Cheque', 'money'), array('t', 'Total', 'money'), array('n', 'Receipts', 'int'));
        return self::res($cols, $rows, array('Total received' => number_format($tot, 2), 'Receipts' => $n), self::bar($rows, 0, array('Total' => 4), 'Payments received per month', 'bar'), 'Reversed payments are excluded. Amounts are in ' . setting('currency', 'ZMW') . '.');
    }

    private static function r_registrations(array $f)
    {
        $st = db()->prepare("SELECT c.code, c.title, o.capacity, (SELECT COUNT(*) FROM course_registrations r WHERE r.offering_id = o.id AND r.status = 'registered') reg
            FROM course_offerings o JOIN courses c ON c.id = o.course_id WHERE o.semester_id = ? ORDER BY c.code");
        $st->execute(array($f['semester']));
        $rows = array();
        $tot = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $cap = (int) $r[2];
            $rows[] = array($r[0], $r[1], $cap > 0 ? $cap : null, (int) $r[3], $cap > 0 ? round(100 * (int) $r[3] / $cap, 1) : null);
            $tot += (int) $r[3];
        }
        $cols = array(array('c', 'Course', 'text'), array('t', 'Title', 'text'), array('cap', 'Capacity', 'int'), array('r', 'Registered', 'int'), array('u', 'Seats used', 'percent'));
        return self::res($cols, $rows, array('Courses offered' => count($rows), 'Registrations' => $tot), self::bar($rows, 0, array('Registered' => 3), 'Registered students per course'), 'Capacity 0 means no limit (shown blank).');
    }

    private static function r_results_pass(array $f)
    {
        $st = db()->prepare("SELECT c.code, c.title, COUNT(cr.id), SUM(cr.is_pass = 1), SUM(cr.is_pass = 0), AVG(cr.final_mark)
            FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id JOIN course_offerings o ON o.id = g.offering_id JOIN courses c ON c.id = o.course_id
            WHERE cr.status = 'published' AND o.semester_id = ? GROUP BY c.id, c.code, c.title ORDER BY c.code");
        $st->execute(array($f['semester']));
        $rows = array();
        $n = $p = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array($r[0], $r[1], (int) $r[2], (int) $r[3], (int) $r[4], (int) $r[2] > 0 ? round(100 * (int) $r[3] / (int) $r[2], 1) : 0.0, round((float) $r[5], 1));
            $n += (int) $r[2];
            $p += (int) $r[3];
        }
        $cols = array(array('c', 'Course', 'text'), array('t', 'Title', 'text'), array('n', 'Graded', 'int'), array('p', 'Passed', 'int'), array('f', 'Failed', 'int'), array('r', 'Pass rate', 'percent'), array('a', 'Average mark', 'money'));
        return self::res($cols, $rows, array('Results published' => $n, 'Overall pass rate' => ($n > 0 ? round(100 * $p / $n, 1) : 0) . '%'), self::bar($rows, 0, array('Pass rate %' => 5), 'Pass rate by course'));
    }

    private static function r_grades(array $f)
    {
        $st = db()->prepare("SELECT cr.grade, COUNT(*) FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id JOIN course_offerings o ON o.id = g.offering_id
            WHERE cr.status = 'published' AND o.semester_id = ? GROUP BY cr.grade ORDER BY MIN(cr.final_mark) DESC");
        $st->execute(array($f['semester']));
        $data = $st->fetchAll(\PDO::FETCH_NUM);
        $tot = 0;
        foreach ($data as $r) {
            $tot += (int) $r[1];
        }
        $rows = array();
        foreach ($data as $r) {
            $rows[] = array($r[0], (int) $r[1], $tot > 0 ? round(100 * (int) $r[1] / $tot, 1) : 0.0);
        }
        $cols = array(array('g', 'Grade', 'text'), array('n', 'Students', 'int'), array('p', 'Share', 'percent'));
        return self::res($cols, $rows, array('Results published' => $tot), self::bar($rows, 0, array('Students' => 1), 'Grade distribution', 'pie'));
    }

    private static function r_attendance(array $f)
    {
        $warn = (int) setting('attendance_warning_percent', '75');
        $st = db()->prepare("SELECT c.code, c.title, COUNT(DISTINCT cs.id) sessions,
               SUM(a.status IN ('present','late','absent')) counted, SUM(a.status IN ('present','late')) attended
            FROM course_offerings o JOIN courses c ON c.id = o.course_id LEFT JOIN class_sessions cs ON cs.offering_id = o.id LEFT JOIN attendance_records a ON a.session_id = cs.id
            WHERE o.semester_id = ? GROUP BY o.id, c.code, c.title ORDER BY c.code");
        $st->execute(array($f['semester']));
        $below = db()->prepare("SELECT COUNT(*) FROM (SELECT a.student_id, 100 * SUM(a.status IN ('present','late')) / NULLIF(SUM(a.status IN ('present','late','absent')),0) pct
            FROM attendance_records a JOIN class_sessions cs ON cs.id = a.session_id WHERE cs.offering_id = ? GROUP BY a.student_id HAVING pct < ?) x");
        $ids = db()->prepare('SELECT o.id FROM course_offerings o JOIN courses c ON c.id = o.course_id WHERE o.semester_id = ? ORDER BY c.code');
        $ids->execute(array($f['semester']));
        $oid = $ids->fetchAll(\PDO::FETCH_COLUMN);
        $rows = array();
        $i = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $below->execute(array((int) $oid[$i++], $warn));
            $counted = (int) $r[3];
            $rows[] = array($r[0], $r[1], (int) $r[2], $counted > 0 ? round(100 * (int) $r[4] / $counted, 1) : null, (int) $below->fetchColumn());
        }
        $cols = array(array('c', 'Course', 'text'), array('t', 'Title', 'text'), array('s', 'Sessions held', 'int'), array('r', 'Attendance rate', 'percent'), array('b', 'Students below ' . $warn . '%', 'int'));
        return self::res($cols, $rows, array('Courses' => count($rows)), self::bar(array_values(array_filter($rows, function ($x) { return $x[3] !== null; })), 0, array('Attendance %' => 3), 'Attendance rate by course'), 'Excused absences are not counted; late counts as attended.');
    }

    private static function r_accommodation(array $f)
    {
        $st = db()->query("SELECT h.name, h.gender, COUNT(r.id) rooms, COALESCE(SUM(r.capacity),0) beds,
              (SELECT COUNT(*) FROM room_allocations a JOIN rooms r2 ON r2.id = a.room_id WHERE r2.hostel_id = h.id AND a.status = 'active') occ
            FROM hostels h LEFT JOIN rooms r ON r.hostel_id = h.id AND r.is_active = 1 WHERE h.is_active = 1 GROUP BY h.id, h.name, h.gender ORDER BY h.name");
        $rows = array();
        $beds = $occ = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array($r[0], ucfirst($r[1]), (int) $r[2], (int) $r[3], (int) $r[4], (int) $r[3] - (int) $r[4], (int) $r[3] > 0 ? round(100 * (int) $r[4] / (int) $r[3], 1) : 0.0);
            $beds += (int) $r[3];
            $occ += (int) $r[4];
        }
        $pending = (int) db()->query("SELECT COUNT(*) FROM accommodation_applications WHERE status = 'pending'")->fetchColumn();
        $cols = array(array('h', 'Hostel', 'text'), array('g', 'For', 'text'), array('r', 'Rooms', 'int'), array('b', 'Beds', 'int'), array('o', 'Occupied', 'int'), array('f', 'Free', 'int'), array('p', 'Occupancy', 'percent'));
        return self::res($cols, $rows, array('Beds' => $beds, 'Occupied' => $occ, 'Pending applications' => $pending), self::bar($rows, 0, array('Occupied' => 4, 'Free' => 5), 'Beds by hostel'));
    }

    private static function r_library(array $f)
    {
        $st = db()->prepare("SELECT i.accession, i.title, i.copies, COUNT(l.id) loans, SUM(l.returned_on IS NULL) now
            FROM library_items i JOIN library_loans l ON l.item_id = i.id AND l.borrowed_on BETWEEN ? AND ? GROUP BY i.id, i.accession, i.title, i.copies ORDER BY loans DESC, i.title LIMIT 500");
        $st->execute(array($f['from'], $f['to']));
        $rows = array();
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array($r[0], $r[1], (int) $r[2], (int) $r[3], (int) $r[4]);
        }
        $over = (int) db()->query('SELECT COUNT(*) FROM library_loans WHERE returned_on IS NULL AND due_on < CURDATE()')->fetchColumn();
        $fines = (float) db()->query("SELECT COALESCE(SUM(fine_amount),0) FROM library_loans WHERE fine_status = 'unpaid'")->fetchColumn();
        $loans = 0;
        foreach ($rows as $r) {
            $loans += $r[3];
        }
        $cols = array(array('a', 'Accession', 'text'), array('t', 'Title', 'text'), array('c', 'Copies', 'int'), array('l', 'Loans in period', 'int'), array('n', 'On loan now', 'int'));
        $top = array_slice($rows, 0, 10);
        return self::res($cols, $rows, array('Loans in period' => $loans, 'Overdue now' => $over, 'Unpaid fines' => number_format($fines, 2)), self::bar($top, 1, array('Loans' => 3), 'Top borrowed titles'));
    }

    private static function r_requests(array $f)
    {
        $st = db()->prepare("SELECT t.name, SUM(r.status='submitted'), SUM(r.status='in_progress'), SUM(r.status='approved'), SUM(r.status='completed'), SUM(r.status='rejected'), SUM(r.status='cancelled'), COUNT(r.id)
            FROM request_types t JOIN student_requests r ON r.type_id = t.id AND DATE(r.created_at) BETWEEN ? AND ? GROUP BY t.id, t.name ORDER BY t.name");
        $st->execute(array($f['from'], $f['to']));
        $rows = array();
        $tot = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $row = array($r[0]);
            for ($i = 1; $i <= 7; $i++) {
                $row[] = (int) $r[$i];
            }
            $rows[] = $row;
            $tot += (int) $r[7];
        }
        $cols = array(array('t', 'Request type', 'text'), array('s', 'Submitted', 'int'), array('i', 'In progress', 'int'), array('a', 'Approved', 'int'), array('c', 'Completed', 'int'), array('r', 'Rejected', 'int'), array('x', 'Cancelled', 'int'), array('n', 'Total', 'int'));
        return self::res($cols, $rows, array('Requests' => $tot), self::bar($rows, 0, array('Total' => 7), 'Requests by type'));
    }

    private static function r_leave(array $f)
    {
        $st = db()->prepare("SELECT t.name, t.days_per_year, COUNT(r.id), COALESCE(SUM(CASE WHEN r.status='approved' THEN r.days END),0), COALESCE(SUM(CASE WHEN r.status='pending' THEN r.days END),0)
            FROM leave_types t LEFT JOIN leave_requests r ON r.leave_type_id = t.id AND YEAR(r.start_date) = ? AND r.status IN ('approved','pending') WHERE t.is_active = 1 GROUP BY t.id, t.name, t.days_per_year ORDER BY t.name");
        $st->execute(array($f['year']));
        $rows = array();
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array($r[0], (int) $r[1], (int) $r[2], (int) $r[3], (int) $r[4]);
        }
        $cols = array(array('t', 'Leave type', 'text'), array('e', 'Days per person per year', 'int'), array('n', 'Requests', 'int'), array('a', 'Approved days', 'int'), array('p', 'Pending days', 'int'));
        return self::res($cols, $rows, array('Year' => $f['year']), self::bar($rows, 0, array('Approved days' => 3, 'Pending days' => 4), 'Leave days by type'), 'Cancelled and rejected requests are excluded. No names are shown.');
    }

    private static function r_chatbot(array $f)
    {
        $st = db()->prepare("SELECT DATE(created_at) d, COUNT(*), SUM(was_matched = 1), SUM(method = 'personal') FROM chatbot_logs WHERE DATE(created_at) BETWEEN ? AND ? GROUP BY d ORDER BY d");
        $st->execute(array($f['from'], $f['to']));
        $rows = array();
        $q = $m = 0;
        foreach ($st->fetchAll(\PDO::FETCH_NUM) as $r) {
            $rows[] = array($r[0], (int) $r[1], (int) $r[2], (int) $r[1] > 0 ? round(100 * (int) $r[2] / (int) $r[1], 1) : 0.0, (int) $r[3]);
            $q += (int) $r[1];
            $m += (int) $r[2];
        }
        $cols = array(array('d', 'Date', 'date'), array('q', 'Questions', 'int'), array('a', 'Answered', 'int'), array('r', 'Answer rate', 'percent'), array('p', 'Personal answers', 'int'));
        return self::res($cols, $rows, array('Questions' => $q, 'Answer rate' => ($q > 0 ? round(100 * $m / $q, 1) : 0) . '%'), self::bar($rows, 0, array('Questions' => 1, 'Answered' => 2), 'Chatbot questions per day', 'line'));
    }
}
