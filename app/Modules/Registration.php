<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;

/** Course registration rules: status, window, programme, prerequisites, credit limit, capacity. Used by the student pages only through these functions. */
class Registration
{
    public static function studentForUser($userId)
    {
        $st = db()->prepare('SELECT s.*, p.name AS programme_name, p.code AS programme_code FROM students s JOIN programmes p ON p.id = s.programme_id WHERE s.user_id = ?');
        $st->execute(array((int) $userId));
        $r = $st->fetch();
        return $r ? $r : null;
    }

    public static function currentSemester()
    {
        $r = db()->query('SELECT s.*, y.name AS year_name FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id WHERE s.is_current = 1 ORDER BY s.start_date DESC LIMIT 1')->fetch();
        return $r ? $r : null;
    }

    public static function windowOpen(array $semester)
    {
        $today = date('Y-m-d');
        return !empty($semester['registration_opens']) && !empty($semester['registration_closes'])
            && $semester['registration_opens'] <= $today && $semester['registration_closes'] >= $today;
    }

    public static function maxCredits()
    {
        $v = (int) setting('max_credits_per_semester', '24');
        return $v > 0 ? $v : 24;
    }

    public static function credits($studentId, $semesterId)
    {
        $st = db()->prepare("SELECT COALESCE(SUM(c.credits),0) FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id
            WHERE r.student_id = ? AND o.semester_id = ? AND r.status = 'registered'");
        $st->execute(array((int) $studentId, (int) $semesterId));
        return (int) $st->fetchColumn();
    }

    /** Offerings of a semester that belong to the student's programme, with the student's registration state. */
    public static function available($studentId, $programmeId, $semesterId)
    {
        $st = db()->prepare("SELECT o.id AS offering_id, o.capacity, o.is_open, c.id AS course_id, c.code, c.title, c.credits, pc.year_of_study, pc.is_core,
                (SELECT COUNT(*) FROM course_registrations x WHERE x.offering_id = o.id AND x.status = 'registered') AS taken,
                (SELECT r.id FROM course_registrations r WHERE r.offering_id = o.id AND r.student_id = ? AND r.status = 'registered') AS reg_id,
                (SELECT GROUP_CONCAT(pc2.code ORDER BY pc2.code SEPARATOR ', ') FROM course_prerequisites q JOIN courses pc2 ON pc2.id = q.prerequisite_course_id WHERE q.course_id = c.id) AS prerequisites
            FROM course_offerings o JOIN courses c ON c.id = o.course_id JOIN programme_courses pc ON pc.course_id = c.id AND pc.programme_id = ?
            WHERE o.semester_id = ? AND c.is_active = 1 ORDER BY pc.year_of_study, c.code");
        $st->execute(array((int) $studentId, (int) $programmeId, (int) $semesterId));
        return $st->fetchAll();
    }

    private static function unmetPrerequisites($studentId, $courseId)
    {
        $st = db()->prepare("SELECT c.code FROM course_prerequisites q JOIN courses c ON c.id = q.prerequisite_course_id WHERE q.course_id = ?
            AND NOT EXISTS (SELECT 1 FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id WHERE r.student_id = ? AND o.course_id = q.prerequisite_course_id AND r.outcome = 'passed')");
        $st->execute(array((int) $courseId, (int) $studentId));
        return $st->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** @return array(ok, message) */
    public static function register($studentId, $offeringId)
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $s = $pdo->prepare('SELECT id, status, programme_id FROM students WHERE id = ? FOR UPDATE');
            $s->execute(array((int) $studentId));
            $stu = $s->fetch();
            $o = $pdo->prepare('SELECT o.*, c.id AS cid, c.code, c.title, c.credits, c.is_active FROM course_offerings o JOIN courses c ON c.id = o.course_id WHERE o.id = ? FOR UPDATE');
            $o->execute(array((int) $offeringId));
            $off = $o->fetch();
            $fail = function ($msg) use ($pdo) {
                $pdo->rollBack();
                return array(false, $msg);
            };
            if (!$stu || !$off || (int) $off['is_active'] !== 1) {
                return $fail('That course is not available.');
            }
            if ($stu['status'] !== 'active') {
                return $fail('Your student status does not allow registration. Please contact the registrar.');
            }
            list($clearOk, $clearMsg) = Finance::cleared($studentId);
            if (!$clearOk) {
                return $fail($clearMsg);
            }
            $sem = $pdo->prepare('SELECT * FROM semesters WHERE id = ?');
            $sem->execute(array((int) $off['semester_id']));
            $semester = $sem->fetch();
            if (!$semester || !self::windowOpen($semester)) {
                return $fail('Registration for this semester is closed.' . ($semester && $semester['registration_opens'] ? ' It runs from ' . date('j M Y', strtotime($semester['registration_opens'])) . ' to ' . date('j M Y', strtotime($semester['registration_closes'])) . '.' : ''));
            }
            if ((int) $off['is_open'] !== 1) {
                return $fail($off['code'] . ' is not open for registration.');
            }
            $inProg = $pdo->prepare('SELECT COUNT(*) FROM programme_courses WHERE programme_id = ? AND course_id = ?');
            $inProg->execute(array((int) $stu['programme_id'], (int) $off['cid']));
            if ((int) $inProg->fetchColumn() === 0) {
                return $fail($off['code'] . ' is not part of your programme.');
            }
            $ex = $pdo->prepare('SELECT id, status FROM course_registrations WHERE student_id = ? AND offering_id = ? FOR UPDATE');
            $ex->execute(array((int) $studentId, (int) $offeringId));
            $existing = $ex->fetch();
            if ($existing && $existing['status'] === 'registered') {
                return $fail('You are already registered for ' . $off['code'] . '.');
            }
            $unmet = self::unmetPrerequisites($studentId, $off['cid']);
            if ($unmet) {
                return $fail('You must pass ' . implode(', ', $unmet) . ' before registering for ' . $off['code'] . '.');
            }
            if (self::credits($studentId, $off['semester_id']) + (int) $off['credits'] > self::maxCredits()) {
                return $fail('This would exceed the maximum of ' . self::maxCredits() . ' credits for the semester.');
            }
            if ((int) $off['capacity'] > 0) {
                $n = $pdo->prepare("SELECT COUNT(*) FROM course_registrations WHERE offering_id = ? AND status = 'registered'");
                $n->execute(array((int) $offeringId));
                if ((int) $n->fetchColumn() >= (int) $off['capacity']) {
                    return $fail($off['code'] . ' is full.');
                }
            }
            if ($existing) {
                $pdo->prepare("UPDATE course_registrations SET status = 'registered', dropped_at = NULL, registered_at = NOW() WHERE id = ?")->execute(array((int) $existing['id']));
            } else {
                $pdo->prepare('INSERT INTO course_registrations (student_id, offering_id) VALUES (?,?)')->execute(array((int) $studentId, (int) $offeringId));
            }
            $pdo->commit();
            Audit::log('registration.add', 'course_registration', (string) $offeringId, $off['code'] . ' student ' . $studentId);
            return array(true, 'Registered for ' . $off['code'] . ' - ' . $off['title'] . '.');
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('UniAssist registration error: ' . $ex->getMessage());
            return array(false, 'Registration failed and nothing was changed. Please try again.');
        }
    }

    /** @return array(ok, message) */
    public static function drop($studentId, $registrationId)
    {
        $pdo = db();
        $st = $pdo->prepare("SELECT r.id, c.code, o.semester_id FROM course_registrations r JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id
            WHERE r.id = ? AND r.student_id = ? AND r.status = 'registered'");
        $st->execute(array((int) $registrationId, (int) $studentId));
        $r = $st->fetch();
        if (!$r) {
            return array(false, 'That registration was not found.');
        }
        $sem = $pdo->prepare('SELECT * FROM semesters WHERE id = ?');
        $sem->execute(array((int) $r['semester_id']));
        $semester = $sem->fetch();
        if (!$semester || !self::windowOpen($semester)) {
            return array(false, 'The registration period is over, so courses can no longer be dropped online. Please contact the registrar.');
        }
        $pdo->prepare("UPDATE course_registrations SET status = 'dropped', dropped_at = NOW() WHERE id = ? AND student_id = ?")->execute(array((int) $registrationId, (int) $studentId));
        Audit::log('registration.drop', 'course_registration', (string) $registrationId, $r['code'] . ' student ' . $studentId);
        return array(true, 'Dropped ' . $r['code'] . '.');
    }
}
