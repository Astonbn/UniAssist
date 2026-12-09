<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;
use UniAssist\Core\Permission;

/** Assessments, result computation and the approval workflow: lecturer submits -> head of department approves -> registrar publishes. */
class Results
{
    const STATUS = array('submitted' => 'Awaiting approval', 'approved' => 'Approved - awaiting publication', 'published' => 'Published');

    public static function scale()
    {
        return db()->query('SELECT * FROM grade_scale ORDER BY min_mark DESC')->fetchAll();
    }

    /** @return array(grade, points, is_pass) for a mark */
    public static function gradeFor($mark)
    {
        foreach (self::scale() as $g) {
            if ((float) $mark >= (float) $g['min_mark']) {
                return array($g['grade'], (float) $g['points'], (int) $g['is_pass']);
            }
        }
        return array('F', 0.0, 0);
    }

    public static function components($offeringId)
    {
        $st = db()->prepare('SELECT * FROM assessment_components WHERE offering_id = ? ORDER BY id');
        $st->execute(array((int) $offeringId));
        return $st->fetchAll();
    }

    public static function weightTotal($offeringId)
    {
        $st = db()->prepare('SELECT COALESCE(SUM(weight),0) FROM assessment_components WHERE offering_id = ?');
        $st->execute(array((int) $offeringId));
        return round((float) $st->fetchColumn(), 2);
    }

    /** true when marks can be changed: no result rows exist for this offering */
    public static function marksOpen($offeringId)
    {
        $st = db()->prepare('SELECT COUNT(*) FROM course_results r JOIN course_registrations g ON g.id = r.registration_id WHERE g.offering_id = ?');
        $st->execute(array((int) $offeringId));
        return (int) $st->fetchColumn() === 0;
    }

    /** rows: each registered student with marks[componentId], total (null when incomplete), missing[], result row (or null) */
    public static function table($offeringId)
    {
        $pdo = db();
        $comps = self::components($offeringId);
        $marks = array();
        $st = $pdo->prepare('SELECT m.component_id, m.student_id, m.mark FROM assessment_marks m JOIN assessment_components c ON c.id = m.component_id WHERE c.offering_id = ?');
        $st->execute(array((int) $offeringId));
        foreach ($st->fetchAll() as $m) {
            $marks[$m['student_id']][$m['component_id']] = (float) $m['mark'];
        }
        $res = array();
        $st = $pdo->prepare('SELECT r.*, g.student_id FROM course_results r JOIN course_registrations g ON g.id = r.registration_id WHERE g.offering_id = ?');
        $st->execute(array((int) $offeringId));
        foreach ($st->fetchAll() as $r) {
            $res[$r['registration_id']] = $r;
        }
        $out = array();
        foreach (Teaching::registered($offeringId) as $s) {
            $total = 0.0;
            $missing = array();
            foreach ($comps as $c) {
                if (isset($marks[$s['student_id']][$c['id']])) {
                    $total += $marks[$s['student_id']][$c['id']] / (float) $c['max_mark'] * (float) $c['weight'];
                } else {
                    $missing[] = $c['name'];
                }
            }
            $s['marks'] = isset($marks[$s['student_id']]) ? $marks[$s['student_id']] : array();
            $s['missing'] = $missing;
            $s['total'] = $comps && !$missing ? round($total, 1) : null;
            $s['result'] = isset($res[$s['registration_id']]) ? $res[$s['registration_id']] : null;
            $out[] = $s;
        }
        return $out;
    }

    public static function history($offeringId, $regId, $action, $note, $userId, $oldMark = null, $newMark = null, $oldGrade = null, $newGrade = null)
    {
        db()->prepare('INSERT INTO result_history (offering_id, registration_id, action, old_mark, new_mark, old_grade, new_grade, note, changed_by) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute(array((int) $offeringId, $regId, $action, $oldMark, $newMark, $oldGrade, $newGrade, mb_substr($note, 0, 500), (int) $userId));
    }

    /** Lecturer: turns complete marks into SUBMITTED results for students that have none yet. @return array(ok, message) */
    public static function submit($offeringId, $userId)
    {
        $pdo = db();
        if (self::weightTotal($offeringId) != 100.0) {
            return array(false, 'The assessment weights must add up to exactly 100% (now ' . self::weightTotal($offeringId) . '%).');
        }
        $rows = array_filter(self::table($offeringId), function ($r) { return $r['result'] === null; });
        if (!$rows) {
            return array(false, 'There are no students without a result.');
        }
        foreach ($rows as $r) {
            if ($r['total'] === null) {
                return array(false, 'Marks are missing for ' . $r['student_number'] . ' (' . implode(', ', $r['missing']) . '). Enter every mark (use 0 for no mark) before submitting.');
            }
        }
        try {
            $pdo->beginTransaction();
            $ins = $pdo->prepare("INSERT INTO course_results (registration_id, final_mark, grade, grade_points, is_pass, status, submitted_by, submitted_at) VALUES (?,?,?,?,?, 'submitted', ?, NOW())");
            foreach ($rows as $r) {
                list($g, $pts, $pass) = self::gradeFor($r['total']);
                $ins->execute(array((int) $r['registration_id'], $r['total'], $g, $pts, $pass, (int) $userId));
                self::history($offeringId, (int) $r['registration_id'], 'submitted', '', $userId, null, $r['total'], null, $g);
            }
            $pdo->commit();
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('UniAssist results submit: ' . $ex->getMessage());
            return array(false, 'The results could not be submitted. Nothing was changed.');
        }
        Audit::log('results.submitted', 'course_offering', (string) $offeringId, count($rows) . ' results', $userId);
        return array(true, count($rows) . ' result(s) submitted for approval.');
    }

    /** May this user approve results of this offering? Head of the course's department, dean of its faculty, or a super administrator. */
    public static function canApprove($userId, $offeringId)
    {
        if (!Permission::can('results.approve', (int) $userId)) {
            return false;
        }
        if (Permission::hasRole('super_admin', (int) $userId)) {
            return true;
        }
        $st = db()->prepare('SELECT COUNT(*) FROM course_offerings o JOIN courses c ON c.id = o.course_id JOIN departments d ON d.id = c.department_id JOIN faculties f ON f.id = d.faculty_id
            WHERE o.id = ? AND (d.head_user_id = ? OR f.dean_user_id = ?)');
        $st->execute(array((int) $offeringId, (int) $userId, (int) $userId));
        return (int) $st->fetchColumn() > 0;
    }

    private static function bulk($offeringId, $from, $to, $setSql, $action, $userId, $note)
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT cr.registration_id FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id WHERE g.offering_id = ? AND cr.status = ? FOR UPDATE');
            $st->execute(array((int) $offeringId, $from));
            $ids = $st->fetchAll(\PDO::FETCH_COLUMN);
            if (!$ids) {
                $pdo->rollBack();
                return 0;
            }
            $in = implode(',', array_map('intval', $ids));
            $pdo->exec("UPDATE course_results SET status = '" . $to . "'" . $setSql . ' WHERE registration_id IN (' . $in . ") AND status = '" . $from . "'");
            if ($to === 'published') {
                $pdo->exec("UPDATE course_registrations g JOIN course_results r ON r.registration_id = g.id SET g.outcome = IF(r.is_pass = 1, 'passed', 'failed') WHERE g.id IN (" . $in . ')');
            }
            self::history($offeringId, null, $action, $note, $userId);
            $pdo->commit();
            Audit::log('results.' . $action, 'course_offering', (string) $offeringId, count($ids) . ' results' . ($note !== '' ? ': ' . mb_substr($note, 0, 150) : ''), $userId);
            return count($ids);
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('UniAssist results ' . $action . ': ' . $ex->getMessage());
            return 0;
        }
    }

    /** @return int number approved, or -1 when the approver submitted these results themselves (separation of duties) */
    public static function approve($offeringId, $userId)
    {
        $own = db()->prepare("SELECT COUNT(*) FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id WHERE g.offering_id = ? AND cr.status = 'submitted' AND cr.submitted_by = ?");
        $own->execute(array((int) $offeringId, (int) $userId));
        if ((int) $own->fetchColumn() > 0) {
            return -1;
        }
        return self::bulk($offeringId, 'submitted', 'approved', ', approved_by = ' . (int) $userId . ', approved_at = NOW()', 'approved', $userId, '');
    }

    public static function publish($offeringId, $userId)
    {
        return self::bulk($offeringId, 'approved', 'published', ', published_by = ' . (int) $userId . ', published_at = NOW()', 'published', $userId, '');
    }

    /** Send submitted/approved results back to the lecturer: the result rows are removed so marks can be corrected. Published results cannot be returned (amend them instead). */
    public static function sendBack($offeringId, $userId, $note)
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT cr.registration_id FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id WHERE g.offering_id = ? AND cr.status IN ('submitted','approved') FOR UPDATE");
            $st->execute(array((int) $offeringId));
            $ids = $st->fetchAll(\PDO::FETCH_COLUMN);
            if (!$ids) {
                $pdo->rollBack();
                return 0;
            }
            $pdo->exec('DELETE FROM course_results WHERE registration_id IN (' . implode(',', array_map('intval', $ids)) . ") AND status IN ('submitted','approved')");
            self::history($offeringId, null, 'returned', $note, $userId);
            $pdo->commit();
            Audit::log('results.returned', 'course_offering', (string) $offeringId, mb_substr($note, 0, 200), $userId);
            return count($ids);
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('UniAssist results return: ' . $ex->getMessage());
            return 0;
        }
    }

    /** Registrar: change the final mark of a PUBLISHED result. A reason is mandatory; old and new values are kept in the history. @return array(ok, message) */
    public static function amend($registrationId, $newMark, $reason, $userId)
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) < 5) {
            return array(false, 'Please give the reason for the change (at least 5 characters).');
        }
        if (!is_numeric($newMark) || $newMark < 0 || $newMark > 100) {
            return array(false, 'The mark must be a number from 0 to 100.');
        }
        $newMark = round((float) $newMark, 1);
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT cr.*, g.offering_id FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id WHERE cr.registration_id = ? AND cr.status = 'published' FOR UPDATE");
            $st->execute(array((int) $registrationId));
            $r = $st->fetch();
            if (!$r) {
                $pdo->rollBack();
                return array(false, 'Only a published result can be amended.');
            }
            list($g, $pts, $pass) = self::gradeFor($newMark);
            $pdo->prepare('UPDATE course_results SET final_mark = ?, grade = ?, grade_points = ?, is_pass = ? WHERE registration_id = ?')->execute(array($newMark, $g, $pts, $pass, (int) $registrationId));
            $pdo->prepare("UPDATE course_registrations SET outcome = ? WHERE id = ?")->execute(array($pass ? 'passed' : 'failed', (int) $registrationId));
            self::history($r['offering_id'], (int) $registrationId, 'amended', $reason, $userId, $r['final_mark'], $newMark, $r['grade'], $g);
            $pdo->commit();
            Audit::log('results.amended', 'course_registration', (string) $registrationId, $r['final_mark'] . '->' . $newMark . ': ' . mb_substr($reason, 0, 150), $userId);
            return array(true, 'Result amended: ' . $r['final_mark'] . ' (' . $r['grade'] . ') changed to ' . $newMark . ' (' . $g . ').');
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            error_log('UniAssist amend: ' . $ex->getMessage());
            return array(false, 'The result could not be changed.');
        }
    }

    /** Published results of a student grouped by semester with semester and cumulative GPA. */
    public static function transcript($studentId)
    {
        $st = db()->prepare("SELECT c.code, c.title, c.credits, cr.final_mark, cr.grade, cr.grade_points, cr.is_pass, s.id AS semester_id, s.name AS semester_name, s.start_date, y.name AS year_name
            FROM course_results cr JOIN course_registrations g ON g.id = cr.registration_id JOIN course_offerings o ON o.id = g.offering_id JOIN courses c ON c.id = o.course_id
            JOIN semesters s ON s.id = o.semester_id JOIN academic_years y ON y.id = s.academic_year_id WHERE g.student_id = ? AND cr.status = 'published' ORDER BY s.start_date, c.code");
        $st->execute(array((int) $studentId));
        $sems = array();
        $cumPoints = 0.0;
        $cumCredits = 0;
        $earned = 0;
        foreach ($st->fetchAll() as $r) {
            $k = $r['semester_id'];
            if (!isset($sems[$k])) {
                $sems[$k] = array('label' => $r['year_name'] . ' - ' . $r['semester_name'], 'rows' => array(), 'points' => 0.0, 'credits' => 0);
            }
            $sems[$k]['rows'][] = $r;
            $sems[$k]['points'] += $r['grade_points'] * $r['credits'];
            $sems[$k]['credits'] += (int) $r['credits'];
        }
        foreach ($sems as $k => $s) {
            $cumPoints += $s['points'];
            $cumCredits += $s['credits'];
            $sems[$k]['gpa'] = $s['credits'] > 0 ? round($s['points'] / $s['credits'], 2) : null;
            $sems[$k]['cgpa'] = $cumCredits > 0 ? round($cumPoints / $cumCredits, 2) : null;
            foreach ($s['rows'] as $r) {
                if ((int) $r['is_pass'] === 1) { $earned += (int) $r['credits']; }
            }
        }
        return array($sems, $cumCredits > 0 ? round($cumPoints / $cumCredits, 2) : null, $earned);
    }
}
