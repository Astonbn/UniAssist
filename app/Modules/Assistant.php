<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;

/**
 * Personalised chatbot answers and navigation.
 *
 * Security rules (every one is tested):
 *  - The person is ALWAYS the logged-in user taken from the session. Nothing in the message (a student number, a name, an id) ever selects whose data is shown.
 *  - A personal answer needs a first-person question ("my balance", "have I paid", "am I registered"). Questions about someone else are refused.
 *  - How-to questions ("how do I pay my fees") are not personal: they go to the normal rule-based chatbot.
 *  - Every figure comes from the same module functions the portal pages use, so the chatbot can never show more than the portal.
 *  - Navigation buttons are built only from the portal menu and only for pages the user's permissions allow. Links are fixed paths, never taken from the message.
 *  - Answers are marked private (the browser does not keep their text), are sent no-store, and only the TOPIC (never the message) is written to the audit log.
 */
class Assistant
{
    /** @return array|null array(reply, options, actions, topic) or null when the message is not for this module */
    public static function answer($message)
    {
        if (setting('chatbot_personal_enabled', '1') !== '1') {
            return null;
        }
        $n = normalize_text($message);
        if ($n === '') {
            return null;
        }
        $nav = self::isNavigation($n);
        $topic = $nav ? null : self::personalTopic($n);
        if (!$nav && $topic === null) {
            // "what is the balance of ZT123?" has no first person but still asks for someone's record: refuse instead of guessing
            if (!self::isHowTo($n) && self::personalTopic($n, true) !== null && self::aboutSomeoneElse($n, self::viewerId())) {
                return self::reply('I can only show you your own information. If you need to look at another person\'s record, staff can do that in the portal with the right permissions.', array(), 'refused', 0, false);
            }
            return null;
        }
        $user = self::currentUser();
        if (!$user) {
            return self::needLogin($nav ? 'navigation' : $topic);
        }
        $uid = (int) $user['id'];
        if ($nav) {
            $r = self::navigate($n, $uid);
            if ($r === null) {
                return null;
            }
            Audit::log('chatbot.navigation', 'chatbot', 'navigation', '', $uid);
            return $r;
        }
        if (self::aboutSomeoneElse($n, $uid)) {
            return self::reply('I can only show you your own information. If you need to look at another person\'s record, staff can do that in the portal with the right permissions.', array(), 'refused', $uid, false);
        }
        $fn = 'topic_' . $topic;
        $r = self::$fn($user);
        Audit::log('chatbot.personal', 'chatbot', $topic, '', $uid);
        return $r;
    }

    /** Id of the logged-in user, or 0. */
    private static function viewerId()
    {
        $u = self::currentUser();
        return $u ? (int) $u['id'] : 0;
    }

    /** The logged-in user from the session cookie only. No cookie = nobody, and no session is created for anonymous visitors. */
    private static function currentUser()
    {
        if (empty($_COOKIE['UNIASSIST_ADMIN'])) {
            return null;
        }
        $u = Auth::user();
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();   // do not hold the session lock while answering
        }
        return $u;
    }

    /* ------------------------------------------------------------ detection */

    private static function tokens($n)
    {
        return $n === '' ? array() : explode(' ', $n);
    }

    private static function hasFirstPerson($n)
    {
        return (bool) preg_match('/\b(my|mine|me|myself)\b/', $n) || (bool) preg_match('/\b(do i|have i|am i|did i|can i see|will i|i have|i owe|i am|im|i m)\b/', $n);
    }

    private static function isHowTo($n)
    {
        return (bool) preg_match('/^(how do i|how can i|how to|how should i|where do i|where can i|what is the process|what are the steps|when can i|when do i|why |what is the deadline|can you explain|explain )/', $n)
            || (bool) preg_match('/\b(how to|process of|steps to|requirements? for|deadline for)\b/', $n);
    }

    private static function aboutSomeoneElse($n, $uid = 0)
    {
        if (preg_match('/\b(his|her|their|someone|somebody|another|other student|classmate|friend|brother|sister|colleague|lecturer s|owner)\b/', $n)) {
            return true;
        }
        // a code that looks like a student number (letters+digits, 5+ chars) typed in the message
        if (preg_match('/\b[a-z]{1,4}\d{5,}\b|\b\d{6,}\b/', $n)) {
            return true;
        }
        // any token that is an existing student number which is not the user's own
        $own = db()->prepare('SELECT LOWER(student_number) FROM students WHERE user_id = ?');
        $own->execute(array((int) $uid));
        $mine = $own->fetchColumn();
        $q = db()->prepare('SELECT COUNT(*) FROM students WHERE LOWER(student_number) = ?');
        foreach (self::tokens($n) as $t) {
            if (strlen($t) >= 4 && strlen($t) <= 30 && preg_match('/\d/', $t) && $t !== $mine) {
                $q->execute(array($t));
                if ((int) $q->fetchColumn() > 0) {
                    return true;
                }
            }
        }
        return false;
    }

    private static function isNavigation($n)
    {
        return (bool) preg_match('/^(please )?(open|go to|goto|take me to|navigate to|bring me to|bring up|link to|show me the page|i want to open|i want to go to|where is the|where can i find the)\b/', $n);
    }

    /** Ordered: the first topic whose words are present wins. */
    private static function personalTopic($n, $ignoreFirstPerson = false)
    {
        if (self::isHowTo($n) || (!$ignoreFirstPerson && !self::hasFirstPerson($n))) {
            return null;
        }
        $map = array(
            'fees'          => '/\b(fee|fees|balance|owe|owing|outstanding|invoice|invoices|receipt|receipts|paid|payment|payments|tuition|arrears|clearance)\b/',
            'results'       => '/\b(result|results|grade|grades|gpa|cgpa|transcript|marks?|pass|passed|failed)\b/',
            'attendance'    => '/\b(attendance|attended|absent|absences)\b/',
            'timetable'     => '/\b(timetable|schedule|classes|class|lectures?)\b/',
            'registration'  => '/\b(registration|registered|register|courses?|credits?|modules?|enrolled|enrolment|enrollment)\b/',
            'library'       => '/\b(library|loan|loans|books?|borrowed|borrowing|fine|fines|overdue)\b/',
            'accommodation' => '/\b(hostel|room|accommodation|bed)\b/',
            'requests'      => '/\b(requests?|letter)\b/',
            'leave'         => '/\b(leave|holiday|vacation)\b/',
            'application'   => '/\b(application|applications|applied|admission)\b/',
            'workload'      => '/\b(pending|waiting|to do|todo|tasks?|queue|attention|awaiting)\b/',
            'profile'       => '/\b(profile|programme|program|year of study|who am i|student number|account|details|status)\b/',
        );
        // an explicit library fine must not be read as a fee question
        if (preg_match('/\b(library|book|books|loan|loans)\b/', $n) && preg_match('/\b(fine|fines|owe|balance|overdue)\b/', $n)) {
            return 'library';
        }
        foreach ($map as $topic => $re) {
            if (preg_match($re, $n)) {
                return $topic;
            }
        }
        return null;
    }

    /* ------------------------------------------------------------ building blocks */

    private static function money($v)
    {
        return setting('currency', 'ZMW') . ' ' . number_format((float) $v, 2);
    }

    private static function date($v)
    {
        return $v ? date('j M Y', strtotime($v)) : '-';
    }

    /** Link buttons: path + label, only for pages the user may open. */
    private static function link($label, $path, $perm, $uid)
    {
        if ($perm !== null && !Permission::can($perm, $uid)) {
            return null;
        }
        return array('label' => $label, 'url' => url($path));
    }

    private static function reply($text, array $actions, $topic, $uid, $private = true)
    {
        return array('reply' => $text, 'options' => array(), 'actions' => array_values(array_filter($actions)), 'topic' => $topic, 'private' => $private, 'matched' => true);
    }

    private static function needLogin($topic)
    {
        return array('reply' => "That is personal information, so I need to know who you are first. Please log in to the portal and ask me again.\n\nI never show personal records to anyone who is not logged in.",
            'options' => array(), 'actions' => array(array('label' => 'Log in', 'url' => url('login.php'))), 'topic' => 'login_required', 'private' => false, 'matched' => true);
    }

    private static function student($user)
    {
        return Permission::can('registration.self', (int) $user['id']) ? Registration::studentForUser((int) $user['id']) : null;
    }

    private static function notStudent($what, $uid)
    {
        return self::reply('I cannot find a student record linked to your account, so I have no ' . $what . ' to show. If you are a student, please contact the registrar. Staff accounts do not have student fees, results or registrations.', array(self::link('My profile', 'portal/profile.php', null, $uid)), 'no_student', $uid);
    }

    /* ------------------------------------------------------------ topics */

    private static function topic_fees($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        if (!$s || !Permission::can('finance.self', $uid)) {
            return self::notStudent('fee account', $uid);
        }
        $t = Finance::totals((int) $s['id']);
        $last = db()->prepare("SELECT receipt_no, amount, paid_on FROM payments WHERE student_id = ? AND status = 'valid' ORDER BY paid_on DESC, id DESC LIMIT 1");
        $last->execute(array((int) $s['id']));
        $lp = $last->fetch();
        $txt = 'Fee account for ' . $s['student_number'] . ":\n- Invoiced: " . self::money($t['invoiced']) . "\n- Paid: " . self::money($t['paid']) . "\n";
        if ($t['invoiced'] <= 0 && $t['paid'] <= 0) {
            $txt = 'No fees have been invoiced to you yet. Invoices are issued by the finance office each semester.';
        } else {
            $txt .= $t['balance'] > 0 ? '- Balance due: ' . self::money($t['balance']) : ($t['balance'] < 0 ? '- You are in credit by ' . self::money(-$t['balance']) : '- Balance: ' . self::money(0) . ' (fully paid)');
            if ($lp) {
                $txt .= "\nYour last payment was " . self::money($lp['amount']) . ' on ' . self::date($lp['paid_on']) . ' (receipt ' . $lp['receipt_no'] . ').';
            }
        }
        list($ok, $msg) = Finance::cleared((int) $s['id']);
        if (!$ok) {
            $txt .= "\n\nNote: " . $msg;
        }
        return self::reply($txt, array(self::link('My fees and receipts', 'portal/my-fees.php', 'finance.self', $uid)), 'fees', $uid);
    }

    private static function topic_registration($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        if (!$s) {
            return self::notStudent('course registration', $uid);
        }
        $sem = Registration::currentSemester();
        if (!$sem) {
            return self::reply('There is no current semester set yet, so there is nothing to register for.', array(), 'registration', $uid);
        }
        $st = db()->prepare("SELECT c.code, c.title, c.credits FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id WHERE r.student_id = ? AND r.status = 'registered' AND o.semester_id = ? ORDER BY c.code");
        $st->execute(array((int) $s['id'], (int) $sem['id']));
        $rows = $st->fetchAll();
        $open = Registration::windowOpen($sem);
        $txt = $sem['year_name'] . ' - ' . $sem['name'] . ': registration is ' . ($open ? 'open until ' . self::date($sem['registration_closes']) : 'closed') . '.';
        if (!$rows) {
            $txt .= "\nYou are not registered for any course yet.";
        } else {
            $txt .= "\nYou are registered for " . count($rows) . ' course(s), ' . Registration::credits((int) $s['id'], (int) $sem['id']) . ' of ' . Registration::maxCredits() . " credits:\n";
            foreach (array_slice($rows, 0, 10) as $r) {
                $txt .= '- ' . $r['code'] . ' ' . $r['title'] . ' (' . (int) $r['credits'] . ")\n";
            }
        }
        list($ok, $msg) = Finance::cleared((int) $s['id']);
        if (!$ok) {
            $txt .= "\nRegistration is currently blocked for you: " . $msg;
        }
        return self::reply(trim($txt), array(self::link('Course registration', 'portal/registration.php', 'registration.self', $uid)), 'registration', $uid);
    }

    private static function topic_results($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        if (!$s || !Permission::can('results.self', $uid)) {
            return self::notStudent('results', $uid);
        }
        list($sems, $cgpa, $earned) = Results::transcript((int) $s['id']);
        if (!$sems) {
            return self::reply('No results have been published for you yet. Results appear here only after the registrar publishes them.', array(self::link('My results', 'portal/my-results.php', 'results.self', $uid)), 'results', $uid);
        }
        $latest = end($sems);
        $txt = 'Latest published semester: ' . $latest['label'] . ' (GPA ' . $latest['gpa'] . ")\n";
        foreach (array_slice($latest['rows'], 0, 10) as $r) {
            $txt .= '- ' . $r['code'] . ': ' . $r['grade'] . ((int) $r['is_pass'] ? '' : ' (fail)') . "\n";
        }
        $txt .= "\nCumulative GPA: " . $cgpa . '. Credits earned: ' . (int) $earned . '.';
        return self::reply($txt, array(self::link('My results', 'portal/my-results.php', 'results.self', $uid), self::link('Transcript', 'portal/transcript.php', 'results.self', $uid)), 'results', $uid);
    }

    private static function topic_attendance($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        $sem = Registration::currentSemester();
        if (!$s || !Permission::can('results.self', $uid)) {
            return self::notStudent('attendance record', $uid);
        }
        if (!$sem) {
            return self::reply('There is no current semester set yet.', array(), 'attendance', $uid);
        }
        $st = db()->prepare("SELECT o.id, c.code FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id WHERE r.student_id = ? AND r.status = 'registered' AND o.semester_id = ? ORDER BY c.code");
        $st->execute(array((int) $s['id'], (int) $sem['id']));
        $rows = $st->fetchAll();
        if (!$rows) {
            return self::reply('You are not registered for any course this semester, so there is no attendance to show.', array(), 'attendance', $uid);
        }
        $warn = (int) setting('attendance_warning_percent', '75');
        $txt = "Your attendance this semester:\n";
        foreach ($rows as $r) {
            list($counted, $att, $pct) = Teaching::summary((int) $s['id'], (int) $r['id']);
            $txt .= '- ' . $r['code'] . ': ' . ($pct === null ? 'no sessions recorded yet' : $att . ' of ' . $counted . ' sessions (' . $pct . '%)' . ($pct < $warn ? ' - below the ' . $warn . '% requirement' : '')) . "\n";
        }
        return self::reply(trim($txt), array(self::link('My attendance', 'portal/my-attendance.php', 'results.self', $uid)), 'attendance', $uid);
    }

    private static function topic_timetable($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        $sem = Registration::currentSemester();
        if (!$s || !Permission::can('results.self', $uid)) {
            return self::notStudent('timetable', $uid);
        }
        if (!$sem) {
            return self::reply('There is no current semester set yet.', array(), 'timetable', $uid);
        }
        $day = (int) date('N');
        $st = db()->prepare("SELECT TIME_FORMAT(t.start_time,'%H:%i') AS st, TIME_FORMAT(t.end_time,'%H:%i') AS et, c.code, c.title, v.code AS venue
            FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id JOIN timetable_slots t ON t.offering_id = o.id JOIN venues v ON v.id = t.venue_id
            WHERE r.student_id = ? AND r.status = 'registered' AND o.semester_id = ? AND t.day_of_week = ? ORDER BY t.start_time");
        $st->execute(array((int) $s['id'], (int) $sem['id'], $day));
        $rows = $st->fetchAll();
        if (!$rows) {
            $txt = 'You have no classes scheduled today (' . date('l') . ').';
        } else {
            $txt = "Your classes today (" . date('l') . "):\n";
            foreach ($rows as $r) {
                $txt .= '- ' . $r['st'] . '-' . $r['et'] . ' ' . $r['code'] . ' ' . $r['title'] . ' in ' . $r['venue'] . "\n";
            }
        }
        return self::reply(trim($txt), array(self::link('Full timetable', 'portal/my-timetable.php', 'results.self', $uid)), 'timetable', $uid);
    }

    private static function topic_library($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        if (!$s || !Permission::can('library.self', $uid)) {
            return self::notStudent('library account', $uid);
        }
        $st = db()->prepare('SELECT i.title, l.due_on FROM library_loans l JOIN library_items i ON i.id = l.item_id WHERE l.student_id = ? AND l.returned_on IS NULL ORDER BY l.due_on');
        $st->execute(array((int) $s['id']));
        $rows = $st->fetchAll();
        $txt = !$rows ? 'You have no items on loan.' : "Items on loan:\n";
        foreach ($rows as $r) {
            $od = Library::overdueDays($r['due_on']);
            $txt .= '- ' . $r['title'] . ', due ' . self::date($r['due_on']) . ($od > 0 ? ' (' . $od . ' day(s) overdue)' : '') . "\n";
        }
        $fines = Library::unpaidFines((int) $s['id']);
        $txt = trim($txt) . ($fines > 0 ? "\n\nUnpaid library fines: " . self::money($fines) . '. You cannot borrow until they are settled.' : "\n\nYou have no unpaid library fines.");
        return self::reply($txt, array(self::link('My library', 'portal/my-library.php', 'library.self', $uid)), 'library', $uid);
    }

    private static function topic_accommodation($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        if (!$s || !Permission::can('accommodation.self', $uid)) {
            return self::notStudent('accommodation record', $uid);
        }
        $st = db()->prepare("SELECT a.status, a.decision_note, h.name AS hostel, r.room_no, l.status AS lstatus FROM accommodation_applications a LEFT JOIN room_allocations l ON l.application_id = a.id LEFT JOIN rooms r ON r.id = l.room_id LEFT JOIN hostels h ON h.id = r.hostel_id WHERE a.student_id = ? ORDER BY a.id DESC LIMIT 1");
        $st->execute(array((int) $s['id']));
        $a = $st->fetch();
        if (!$a) {
            $txt = 'You have not applied for accommodation. You can apply from the accommodation page.';
        } elseif ($a['status'] === 'allocated' && $a['hostel']) {
            $txt = 'You have a room: ' . $a['hostel'] . ', room ' . $a['room_no'] . ($a['lstatus'] === 'vacated' ? ' (marked as vacated).' : '.');
        } elseif ($a['status'] === 'pending') {
            $txt = 'Your accommodation application is pending. The accommodation officer has not allocated a room yet.';
        } else {
            $txt = 'Your latest accommodation application was ' . $a['status'] . ($a['decision_note'] !== '' ? ': ' . $a['decision_note'] : '.');
        }
        return self::reply($txt, array(self::link('My accommodation', 'portal/my-accommodation.php', 'accommodation.self', $uid)), 'accommodation', $uid);
    }

    private static function topic_requests($user)
    {
        $uid = (int) $user['id'];
        $s = self::student($user);
        if (!$s || !Permission::can('requests.self', $uid)) {
            return self::notStudent('requests', $uid);
        }
        $st = db()->prepare('SELECT r.request_no, r.subject, r.status FROM student_requests r WHERE r.student_id = ? ORDER BY r.id DESC LIMIT 5');
        $st->execute(array((int) $s['id']));
        $rows = $st->fetchAll();
        $txt = !$rows ? 'You have not made any requests.' : "Your latest requests:\n";
        foreach ($rows as $r) {
            $txt .= '- ' . $r['request_no'] . ' ' . $r['subject'] . ': ' . Requests::STATUS[$r['status']] . "\n";
        }
        return self::reply(trim($txt), array(self::link('My requests', 'portal/my-requests.php', 'requests.self', $uid)), 'requests', $uid);
    }

    private static function topic_leave($user)
    {
        $uid = (int) $user['id'];
        if (!Permission::can('hr.self', $uid)) {
            return self::reply('Leave requests are for staff accounts. Your account does not have a staff leave balance.', array(), 'leave', $uid);
        }
        $txt = 'Your leave balance for ' . date('Y') . ":\n";
        foreach (Hr::balances($uid, (int) date('Y')) as $b) {
            $txt .= '- ' . $b['name'] . ': ' . $b['left'] . ' of ' . $b['entitled'] . " working day(s) left\n";
        }
        $p = db()->prepare("SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND status = 'pending'");
        $p->execute(array($uid));
        $n = (int) $p->fetchColumn();
        if ($n > 0) {
            $txt .= "\nYou have " . $n . ' leave request(s) waiting for approval.';
        }
        return self::reply(trim($txt), array(self::link('My leave', 'portal/my-leave.php', 'hr.self', $uid)), 'leave', $uid);
    }

    private static function topic_application($user)
    {
        $uid = (int) $user['id'];
        if (!Permission::can('applications.apply', $uid)) {
            return self::reply('Admission applications are for applicants. Your account is not an applicant account.', array(), 'application', $uid);
        }
        $st = db()->prepare('SELECT a.application_no, a.status, p.name AS programme_name FROM applications a JOIN applicants x ON x.id = a.applicant_id JOIN programmes p ON p.id = a.programme_id WHERE x.user_id = ? ORDER BY a.id DESC LIMIT 3');
        $st->execute(array($uid));
        $rows = $st->fetchAll();
        $txt = !$rows ? 'You have not started an application yet.' : "Your applications:\n";
        foreach ($rows as $r) {
            $txt .= '- ' . $r['application_no'] . ' (' . $r['programme_name'] . '): ' . ucfirst(str_replace('_', ' ', $r['status'])) . "\n";
        }
        return self::reply(trim($txt), array(self::link('My applications', 'portal/my-applications.php', 'applications.apply', $uid)), 'application', $uid);
    }

    private static function topic_profile($user)
    {
        $uid = (int) $user['id'];
        $roles = db()->prepare('SELECT r.role_name FROM roles r JOIN user_roles ur ON ur.role_id = r.id WHERE ur.user_id = ? ORDER BY r.sort_order');
        $roles->execute(array($uid));
        $txt = 'You are signed in as ' . $user['full_name'] . ' (' . $user['username'] . '). Role: ' . implode(', ', $roles->fetchAll(\PDO::FETCH_COLUMN)) . '.';
        $s = self::student($user);
        if ($s) {
            $txt .= "\nStudent number: " . $s['student_number'] . "\nProgramme: " . $s['programme_name'] . "\nYear of study: " . (int) $s['year_of_study'] . "\nStatus: " . ucfirst($s['status']);
        }
        return self::reply($txt, array(self::link('My profile', 'portal/profile.php', null, $uid)), 'profile', $uid);
    }

    /** Counts for staff, each only if the permission allows it. */
    private static function topic_workload($user)
    {
        $uid = (int) $user['id'];
        $pdo = db();
        $one = function ($sql) use ($pdo) { return (int) $pdo->query($sql)->fetchColumn(); };
        $lines = array();
        $acts = array();
        if (Permission::can('applications.view', $uid)) {
            $lines[] = '- ' . $one("SELECT COUNT(*) FROM applications WHERE status IN ('submitted','under_review')") . ' application(s) to review';
            $acts[] = self::link('Applications', 'portal/applications.php', 'applications.view', $uid);
        }
        if (Permission::can('requests.manage', $uid)) {
            $lines[] = '- ' . $one("SELECT COUNT(*) FROM student_requests WHERE status IN ('submitted','in_progress')") . ' open student request(s)';
            $acts[] = self::link('Student requests', 'portal/requests.php', 'requests.manage', $uid);
        }
        if (Permission::can('hr.manage', $uid)) {
            $lines[] = '- ' . $one("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'") . ' leave request(s) to decide';
            $acts[] = self::link('Leave requests', 'portal/leave-requests.php', 'hr.manage', $uid);
        }
        if (Permission::can('accommodation.manage', $uid)) {
            $lines[] = '- ' . $one("SELECT COUNT(*) FROM accommodation_applications WHERE status = 'pending'") . ' accommodation application(s) waiting';
            $acts[] = self::link('Accommodation', 'portal/accommodation.php', 'accommodation.manage', $uid);
        }
        if (Permission::can('library.manage', $uid)) {
            $lines[] = '- ' . $one('SELECT COUNT(*) FROM library_loans WHERE returned_on IS NULL AND due_on < CURDATE()') . ' overdue library item(s)';
            $acts[] = self::link('Library loans', 'portal/library-loans.php', 'library.manage', $uid);
        }
        if (Permission::can('results.publish', $uid)) {
            $lines[] = '- ' . $one("SELECT COUNT(DISTINCT g.offering_id) FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id WHERE cr.status = 'approved'") . ' course(s) with approved results waiting to be published';
            $acts[] = self::link('Results queue', 'portal/results-queue.php', 'results.publish', $uid);
        }
        if (Permission::can('hr.self', $uid)) {
            $p = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND status = 'pending'");
            $p->execute(array($uid));
            $n = (int) $p->fetchColumn();
            if ($n > 0) {
                $lines[] = '- ' . $n . ' of your own leave request(s) waiting for approval';
            }
        }
        if (!$lines) {
            return self::reply('Nothing is waiting for you in the portal right now, or your role has no approval queues.', array(), 'workload', $uid);
        }
        return self::reply("Waiting for you:\n" . implode("\n", $lines), $acts, 'workload', $uid);
    }

    /* ------------------------------------------------------------ navigation */

    private static $synonyms = array('grades' => 'results', 'grade' => 'results', 'marks' => 'results', 'hostel' => 'accommodation', 'hostels' => 'hostels', 'roster' => 'timetable', 'schedule' => 'timetable', 'books' => 'library', 'leaves' => 'leave');

    /** Pages come from the portal menu, so a user is only ever offered pages their permissions allow. */
    private static function navigate($n, $uid)
    {
        $stop = array('the', 'a', 'an', 'page', 'to', 'my', 'me', 'please', 'open', 'go', 'goto', 'take', 'navigate', 'bring', 'up', 'link', 'show', 'i', 'want', 'where', 'is', 'can', 'find');
        $words = array();
        foreach (self::tokens($n) as $w) {
            if (in_array($w, $stop, true)) {
                continue;
            }
            $words[] = isset(self::$synonyms[$w]) ? self::$synonyms[$w] : $w;
        }
        if (!$words) {
            return null;
        }
        $allowed = array();
        $loose = array();
        $denied = false;
        $deniedLen = 0;
        foreach (View::portalMenu() as $group) {
            foreach ($group[1] as $item) {
                $lw = array_values(array_diff(self::tokens(normalize_text($item[1])), $stop));
                if (!$lw) {
                    continue;
                }
                $stems = array();
                foreach ($words as $mw) {
                    $stems[rtrim($mw, 's')] = true;
                }
                $labelStems = array();
                foreach ($lw as $w) {
                    $labelStems[rtrim($w, 's')] = true;
                }
                $all = count(array_diff_key($labelStems, $stems)) === 0;           // every label word was typed
                $sub = count(array_diff_key($stems, $labelStems)) === 0;           // everything typed belongs to the label
                if (!$all && !$sub) {
                    continue;
                }
                if ($item[3] !== null && !Permission::can($item[3], $uid)) {
                    $denied = true;
                    if ($all) {
                        $deniedLen = max($deniedLen, count($lw));
                    }
                    continue;
                }
                $entry = array('label' => $item[1], 'url' => url($item[0]), 'n' => count($lw));
                if ($all) {
                    $allowed[$item[0]] = $entry;
                } else {
                    $loose[$item[0]] = $entry;
                }
            }
        }
        if (!$allowed) {
            $allowed = $loose;
        }
        // the user asked for a specific page they may not open: do not quietly offer a different, shorter-named one
        foreach ($allowed as $k => $a) {
            if ($a['n'] < $deniedLen) {
                unset($allowed[$k]);
            }
            unset($allowed[$k]['n']);
        }
        if ($allowed) {
            // prefer the most specific (longest label) matches, at most 3
            uasort($allowed, function ($a, $b) {
                return strlen($b['label']) - strlen($a['label']);
            });
            return array('reply' => 'Here you go:', 'options' => array(), 'actions' => array_slice(array_values($allowed), 0, 3), 'topic' => 'navigation', 'private' => false, 'matched' => true);
        }
        if ($denied) {
            return array('reply' => 'Your account does not have access to that page. If you think it should, please contact the administrator.', 'options' => array(), 'actions' => array(), 'topic' => 'navigation_denied', 'private' => false, 'matched' => true);
        }
        return null;
    }
}
