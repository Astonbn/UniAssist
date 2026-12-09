<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;
use UniAssist\Core\Permission;

/** Admissions workflow: statuses, transitions, document rules and enrolment (creates the student record). */
class Admissions
{
    const STATUSES = array('draft' => 'Draft', 'submitted' => 'Submitted', 'under_review' => 'Under review', 'info_requested' => 'More information requested',
        'accepted' => 'Accepted', 'rejected' => 'Not accepted', 'enrolled' => 'Enrolled', 'withdrawn' => 'Withdrawn');
    const BADGES = array('draft' => 'badge-off', 'submitted' => 'badge-info', 'under_review' => 'badge-info', 'info_requested' => 'badge-warn',
        'accepted' => 'badge-ok', 'rejected' => 'badge-off', 'enrolled' => 'badge-ok', 'withdrawn' => 'badge-off');
    const MODES = array('full_time' => 'Full time', 'part_time' => 'Part time', 'distance' => 'Distance');
    const GENDERS = array('female' => 'Female', 'male' => 'Male', 'other' => 'Other', 'undisclosed' => 'Prefer not to say');
    const DOC_TYPES = array('national_id' => 'National ID / passport', 'certificate' => 'Certificate / results slip', 'transcript' => 'Transcript', 'photo' => 'Passport photo', 'other' => 'Other');
    const REQUIRED_DOCS = array('national_id', 'certificate');

    /** status changes a STAFF member (applications.review) may make */
    const STAFF_MOVES = array(
        'submitted' => array('under_review', 'info_requested', 'accepted', 'rejected'),
        'under_review' => array('info_requested', 'accepted', 'rejected'),
        'info_requested' => array('rejected'),
    );

    public static function badge($status)
    {
        return '<span class="badge ' . (isset(self::BADGES[$status]) ? self::BADGES[$status] : 'badge-off') . '">' . e(isset(self::STATUSES[$status]) ? self::STATUSES[$status] : $status) . '</span>';
    }

    public static function isEditable($status)
    {
        return in_array($status, array('draft', 'info_requested'), true);
    }

    /** @return array|null the applicant row of a user */
    public static function applicantForUser($userId)
    {
        $st = db()->prepare('SELECT * FROM applicants WHERE user_id = ?');
        $st->execute(array((int) $userId));
        $r = $st->fetch();
        return $r ? $r : null;
    }

    public static function ensureApplicant($userId)
    {
        $a = self::applicantForUser($userId);
        if ($a) {
            return $a;
        }
        db()->prepare('INSERT IGNORE INTO applicants (user_id) VALUES (?)')->execute(array((int) $userId));
        return self::applicantForUser($userId);
    }

    public static function intakeIsOpen(array $intake)
    {
        $today = date('Y-m-d');
        return (int) $intake['is_active'] === 1 && $intake['opens_on'] <= $today && $intake['closes_on'] >= $today;
    }

    public static function openIntakes()
    {
        $st = db()->prepare('SELECT i.*, y.name AS year_name FROM intakes i JOIN academic_years y ON y.id = i.academic_year_id WHERE i.is_active = 1 AND i.opens_on <= CURDATE() AND i.closes_on >= CURDATE() ORDER BY i.closes_on');
        $st->execute();
        return $st->fetchAll();
    }

    private static function newNumber()
    {
        $st = db()->prepare('SELECT COUNT(*) FROM applications WHERE application_no = ?');
        for ($i = 0; $i < 20; $i++) {
            $no = 'APP' . date('y') . '-' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            $st->execute(array($no));
            if ((int) $st->fetchColumn() === 0) {
                return $no;
            }
        }
        throw new \RuntimeException('Could not allocate an application number.');
    }

    public static function history($appId, $from, $to, $note, $userId)
    {
        db()->prepare('INSERT INTO application_status_history (application_id, from_status, to_status, note, changed_by) VALUES (?,?,?,?,?)')
            ->execute(array((int) $appId, $from, $to, mb_substr($note, 0, 500), $userId ? (int) $userId : null));
    }

    /** @return array(ok, message, id) */
    public static function start($applicantId, $intakeId, $programmeId, $mode)
    {
        $pdo = db();
        $in = $pdo->prepare('SELECT * FROM intakes WHERE id = ?');
        $in->execute(array((int) $intakeId));
        $intake = $in->fetch();
        if (!$intake || !self::intakeIsOpen($intake)) {
            return array(false, 'That intake is not open for applications.', 0);
        }
        $p = $pdo->prepare("SELECT p.id, p.study_modes FROM programmes p JOIN departments d ON d.id = p.department_id JOIN faculties f ON f.id = d.faculty_id WHERE p.id = ? AND p.is_active = 1 AND d.is_active = 1 AND f.is_active = 1");
        $p->execute(array((int) $programmeId));
        $prog = $p->fetch();
        if (!$prog) {
            return array(false, 'Please choose a programme from the list.', 0);
        }
        if (!isset(self::MODES[$mode]) || !in_array($mode, explode(',', $prog['study_modes']), true)) {
            return array(false, 'That programme is not offered in the chosen study mode.', 0);
        }
        $dup = $pdo->prepare('SELECT application_no FROM applications WHERE applicant_id = ? AND intake_id = ? AND programme_id = ?');
        $dup->execute(array((int) $applicantId, (int) $intakeId, (int) $programmeId));
        if ($dup->fetchColumn()) {
            return array(false, 'You already have an application for this programme and intake.', 0);
        }
        $no = self::newNumber();
        $pdo->prepare('INSERT INTO applications (application_no, applicant_id, intake_id, programme_id, study_mode) VALUES (?,?,?,?,?)')
            ->execute(array($no, (int) $applicantId, (int) $intakeId, (int) $programmeId, $mode));
        $id = (int) $pdo->lastInsertId();
        self::history($id, '', 'draft', 'Application started', \UniAssist\Core\Auth::id());
        Audit::log('application.start', 'application', (string) $id, $no);
        return array(true, 'Application ' . $no . ' started. Complete the form, upload your documents and submit.', $id);
    }

    public static function documents($appId)
    {
        $st = db()->prepare('SELECT * FROM application_documents WHERE application_id = ? ORDER BY id');
        $st->execute(array((int) $appId));
        return $st->fetchAll();
    }

    /** @return array list of missing items (empty = ready to submit) */
    public static function problems(array $app, array $applicant)
    {
        $p = array();
        if (trim($app['previous_school']) === '') { $p[] = 'previous school'; }
        if (trim($app['qualification']) === '') { $p[] = 'highest qualification'; }
        if (trim((string) $app['results_summary']) === '') { $p[] = 'results summary'; }
        if (empty($applicant['date_of_birth'])) { $p[] = 'date of birth'; }
        if (trim($applicant['nationality']) === '') { $p[] = 'nationality'; }
        if (trim($applicant['national_id']) === '') { $p[] = 'national ID / passport number'; }
        if (trim($applicant['address']) === '') { $p[] = 'address'; }
        $have = array();
        foreach (self::documents($app['id']) as $d) {
            $have[$d['doc_type']] = true;
        }
        foreach (self::REQUIRED_DOCS as $t) {
            if (empty($have[$t])) { $p[] = 'document: ' . self::DOC_TYPES[$t]; }
        }
        return $p;
    }

    /** Atomic status change: only succeeds when the application is still in $from. */
    public static function move($appId, $from, $to, $note, $userId, $decision = false)
    {
        $sql = 'UPDATE applications SET status = ?' . ($to === 'submitted' ? ', submitted_at = NOW()' : '')
            . ($decision ? ', decided_at = NOW(), decided_by = ' . (int) $userId . ', decision_note = ' . db()->quote(mb_substr($note, 0, 500)) : '')
            . ' WHERE id = ? AND status = ?';
        $st = db()->prepare($sql);
        $st->execute(array($to, (int) $appId, $from));
        if ($st->rowCount() !== 1) {
            return false;
        }
        self::history($appId, $from, $to, $note, $userId);
        Audit::log('application.' . $to, 'application', (string) $appId, mb_substr($note, 0, 200), $userId);
        return true;
    }

    public static function studentNumber($year, $programmeCode)
    {
        $fmt = (string) setting('student_number_format', '{YEAR}{SEQ:5}');
        if (!preg_match('/\{SEQ(?::(\d{1,2}))?\}/', $fmt)) {
            $fmt = '{YEAR}{SEQ:5}';
        }
        $pdo = db();
        $pdo->prepare('INSERT INTO student_number_sequences (seq_year, last_seq) VALUES (?, 0) ON DUPLICATE KEY UPDATE seq_year = seq_year')->execute(array((int) $year));
        $st = $pdo->prepare('SELECT last_seq FROM student_number_sequences WHERE seq_year = ? FOR UPDATE');
        $st->execute(array((int) $year));
        $seq = (int) $st->fetchColumn() + 1;
        $pdo->prepare('UPDATE student_number_sequences SET last_seq = ? WHERE seq_year = ?')->execute(array($seq, (int) $year));
        $no = preg_replace_callback('/\{SEQ(?::(\d{1,2}))?\}/', function ($m) use ($seq) {
            return str_pad((string) $seq, isset($m[1]) && $m[1] !== '' ? (int) $m[1] : 5, '0', STR_PAD_LEFT);
        }, $fmt);
        $no = str_replace(array('{YEAR}', '{PROG}'), array((string) $year, preg_replace('/[^A-Z0-9]/', '', strtoupper($programmeCode))), $no);
        return substr($no, 0, 30);
    }

    /** Turns an ACCEPTED application into a student (one transaction). @return array(ok, message, studentId) */
    public static function enrol($appId, $actorId)
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $st = $pdo->prepare('SELECT a.*, ap.user_id, ap.date_of_birth, ap.gender, ap.nationality, ap.national_id, ap.address, ap.next_of_kin_name, ap.next_of_kin_phone,
                    p.code AS programme_code, y.start_date AS year_start FROM applications a JOIN applicants ap ON ap.id = a.applicant_id JOIN programmes p ON p.id = a.programme_id
                    JOIN intakes i ON i.id = a.intake_id JOIN academic_years y ON y.id = i.academic_year_id WHERE a.id = ? FOR UPDATE');
            $st->execute(array((int) $appId));
            $a = $st->fetch();
            if (!$a || $a['status'] !== 'accepted' || $a['student_id'] !== null) {
                $pdo->rollBack();
                return array(false, 'Only an accepted application that is not yet enrolled can be enrolled.', 0);
            }
            $has = $pdo->prepare('SELECT COUNT(*) FROM students WHERE user_id = ?');
            $has->execute(array((int) $a['user_id']));
            if ((int) $has->fetchColumn() > 0) {
                $pdo->rollBack();
                return array(false, 'This person already has a student record. Contact an administrator.', 0);
            }
            $no = self::studentNumber((int) substr($a['year_start'], 0, 4), $a['programme_code']);
            $pdo->prepare('INSERT INTO students (user_id, student_number, programme_id, intake_id, study_mode, enrolled_on, date_of_birth, gender, nationality, national_id, address, next_of_kin_name, next_of_kin_phone)
                VALUES (?,?,?,?,?,CURDATE(),?,?,?,?,?,?,?)')->execute(array((int) $a['user_id'], $no, (int) $a['programme_id'], (int) $a['intake_id'], $a['study_mode'],
                $a['date_of_birth'], $a['gender'], $a['nationality'], $a['national_id'], $a['address'], $a['next_of_kin_name'], $a['next_of_kin_phone']));
            $sid = (int) $pdo->lastInsertId();
            $pdo->prepare("UPDATE applications SET status = 'enrolled', student_id = ? WHERE id = ?")->execute(array($sid, (int) $appId));
            $pdo->prepare("INSERT IGNORE INTO user_roles (user_id, role_id) SELECT ?, id FROM roles WHERE role_key = 'student'")->execute(array((int) $a['user_id']));
            $pdo->prepare("DELETE ur FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? AND r.role_key = 'applicant'")->execute(array((int) $a['user_id']));
            self::history($appId, 'accepted', 'enrolled', 'Student number ' . $no, $actorId);
            $pdo->commit();
            Permission::forget((int) $a['user_id']);
            Audit::log('application.enrolled', 'student', (string) $sid, $no . ' from ' . $a['application_no'], $actorId);
            return array(true, 'Enrolled. Student number ' . $no . '.', $sid);
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('UniAssist enrol error: ' . $ex->getMessage());
            return array(false, 'Enrolment failed and nothing was changed. Please try again.', 0);
        }
    }
}
