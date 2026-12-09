<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;
use UniAssist\Core\Auth;
use UniAssist\Core\Permission;
use UniAssist\Core\View;

/** Lecturer access rules, timetable clash checks and attendance. */
class Teaching
{
    const DAYS = array(1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday');
    const ATT = array('present' => 'Present', 'absent' => 'Absent', 'late' => 'Late', 'excused' => 'Excused');

    public static function offering($id)
    {
        $st = db()->prepare('SELECT o.*, c.code, c.title, c.credits, c.department_id, s.name AS semester_name, s.start_date, s.end_date, y.name AS year_name
            FROM course_offerings o JOIN courses c ON c.id = o.course_id JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id WHERE o.id = ?');
        $st->execute(array((int) $id));
        $r = $st->fetch();
        return $r ? $r : null;
    }

    public static function isAssigned($userId, $offeringId)
    {
        $st = db()->prepare('SELECT COUNT(*) FROM course_lecturers WHERE user_id = ? AND offering_id = ?');
        $st->execute(array((int) $userId, (int) $offeringId));
        return (int) $st->fetchColumn() > 0;
    }

    /**
     * Opens an offering for the current user. Returns array(offering, canEdit).
     * canEdit = a lecturer with teaching.own who is assigned to this offering. Read-only = staff with $viewPerm. Anyone else: 403 (and audited).
     */
    public static function open($offeringId, $viewPerm, $alsoIf = null)
    {
        $user = Auth::requireLogin();
        $off = self::offering($offeringId);
        if (!$off) {
            View::error(404, 'That course offering was not found.');
        }
        $uid = (int) $user['id'];
        $edit = Permission::can('teaching.own', $uid) && self::isAssigned($uid, $off['id']);
        $view = $edit || Permission::can($viewPerm, $uid) || ($alsoIf !== null && call_user_func($alsoIf, $uid, (int) $off['id']));
        if (!$view) {
            Audit::log('access.denied', 'course_offering', (string) $off['id'], 'teaching page without assignment');
            View::error(403, 'You are not assigned to this course.');
        }
        return array($off, $edit, $user);
    }

    public static function registered($offeringId)
    {
        $st = db()->prepare("SELECT r.id AS registration_id, s.id AS student_id, s.student_number, u.full_name FROM course_registrations r JOIN students s ON s.id = r.student_id JOIN users u ON u.id = s.user_id
            WHERE r.offering_id = ? AND r.status = 'registered' ORDER BY s.student_number");
        $st->execute(array((int) $offeringId));
        return $st->fetchAll();
    }

    public static function lecturers($offeringId)
    {
        $st = db()->prepare('SELECT u.id, u.full_name, cl.is_lead FROM course_lecturers cl JOIN users u ON u.id = cl.user_id WHERE cl.offering_id = ? ORDER BY cl.is_lead DESC, u.full_name');
        $st->execute(array((int) $offeringId));
        return $st->fetchAll();
    }

    /* ------------------------------------------------------------ timetable */

    public static function toSeconds($t)
    {
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim((string) $t), $m) || (int) $m[1] > 23 || (int) $m[2] > 59) {
            return null;
        }
        return (int) $m[1] * 3600 + (int) $m[2] * 60 + (isset($m[3]) ? (int) $m[3] : 0);
    }

    /** @return array error messages (empty = no clash). $excludeId = the slot being edited. */
    public static function slotProblems($offeringId, $venueId, $lecturerId, $day, $start, $end, $excludeId)
    {
        $pdo = db();
        $errors = array();
        $s = self::toSeconds($start);
        $e = self::toSeconds($end);
        if ($s === null || $e === null) {
            return array('start_time' => 'Enter times as HH:MM, for example 08:00.');
        }
        if ($e <= $s) {
            return array('end_time' => 'The end time must be after the start time.');
        }
        if ($s < 6 * 3600 || $e > 22 * 3600) {
            return array('start_time' => 'Classes must be between 06:00 and 22:00.');
        }
        $off = self::offering($offeringId);
        if (!$off) {
            return array('offering_id' => 'Choose a course offering.');
        }
        $sf = gmdate('H:i:s', $s);
        $ef = gmdate('H:i:s', $e);
        $base = 'SELECT t.id, c.code, TIME_FORMAT(t.start_time, \'%H:%i\') AS st, TIME_FORMAT(t.end_time, \'%H:%i\') AS et FROM timetable_slots t JOIN course_offerings o ON o.id = t.offering_id JOIN courses c ON c.id = o.course_id
            WHERE o.semester_id = ? AND t.day_of_week = ? AND t.start_time < ? AND t.end_time > ? AND t.id <> ? ';
        $args = array((int) $off['semester_id'], (int) $day, $ef, $sf, (int) $excludeId);

        $q = $pdo->prepare($base . 'AND t.venue_id = ? LIMIT 1');
        $q->execute(array_merge($args, array((int) $venueId)));
        if ($r = $q->fetch()) {
            $errors['venue_id'] = 'This venue is already used by ' . $r['code'] . ' from ' . $r['st'] . ' to ' . $r['et'] . ' on that day.';
        }
        if ($lecturerId) {
            $q = $pdo->prepare($base . 'AND t.lecturer_user_id = ? LIMIT 1');
            $q->execute(array_merge($args, array((int) $lecturerId)));
            if ($r = $q->fetch()) {
                $errors['lecturer_user_id'] = 'This lecturer already teaches ' . $r['code'] . ' from ' . $r['st'] . ' to ' . $r['et'] . ' on that day.';
            }
        }
        // students of the same programme and year cannot be in two core courses at once
        $q = $pdo->prepare($base . 'AND t.offering_id <> ? AND EXISTS (SELECT 1 FROM programme_courses a JOIN programme_courses b ON b.programme_id = a.programme_id AND b.year_of_study = a.year_of_study
            WHERE a.course_id = ? AND b.course_id = o.course_id AND a.is_core = 1 AND b.is_core = 1) LIMIT 1');
        $q->execute(array_merge($args, array((int) $offeringId, (int) $off['course_id'])));
        if ($r = $q->fetch()) {
            $errors['offering_id'] = 'Clash for students: core course ' . $r['code'] . ' of the same programme and year runs from ' . $r['st'] . ' to ' . $r['et'] . ' at that time.';
        }
        return $errors;
    }

    /* ------------------------------------------------------------ attendance */

    public static function session($sessionId)
    {
        $st = db()->prepare('SELECT * FROM class_sessions WHERE id = ?');
        $st->execute(array((int) $sessionId));
        $r = $st->fetch();
        return $r ? $r : null;
    }

    /** attendance summary for one student in one offering: array(sessions counted, attended, percent|null) – excused sessions are not counted. */
    public static function summary($studentId, $offeringId)
    {
        $st = db()->prepare("SELECT COALESCE(SUM(a.status IN ('present','late','absent')),0) AS counted, COALESCE(SUM(a.status IN ('present','late')),0) AS attended
            FROM attendance_records a JOIN class_sessions cs ON cs.id = a.session_id WHERE a.student_id = ? AND cs.offering_id = ?");
        $st->execute(array((int) $studentId, (int) $offeringId));
        $r = $st->fetch();
        $counted = (int) $r['counted'];
        return array($counted, (int) $r['attended'], $counted > 0 ? round(100 * $r['attended'] / $counted, 1) : null);
    }
}
