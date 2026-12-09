<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;

/** Student requests: submit, follow, handle. Internal staff notes never reach the student. */
class Requests
{
    const STATUS = array('submitted' => 'Submitted', 'in_progress' => 'In progress', 'approved' => 'Approved', 'rejected' => 'Rejected', 'completed' => 'Completed', 'cancelled' => 'Cancelled');
    const NEXT = array('submitted' => array('in_progress', 'approved', 'rejected', 'completed'), 'in_progress' => array('approved', 'rejected', 'completed'), 'approved' => array('completed'));

    public static function badge($s)
    {
        $c = array('submitted' => 'badge-info', 'in_progress' => 'badge-warn', 'approved' => 'badge-ok', 'completed' => 'badge-ok', 'rejected' => 'badge-off', 'cancelled' => 'badge-off');
        return '<span class="badge ' . (isset($c[$s]) ? $c[$s] : 'badge-off') . '">' . e(isset(self::STATUS[$s]) ? self::STATUS[$s] : $s) . '</span>';
    }

    public static function submit($studentId, $typeId, $subject, $details)
    {
        $pdo = db();
        $subject = trim($subject);
        $details = trim($details);
        if ($subject === '' || mb_strlen($subject) > 160 || $details === '' || mb_strlen($details) > 3000) {
            return array(false, 'Enter a subject (up to 160 characters) and the details (up to 3000 characters).', 0);
        }
        $t = $pdo->prepare('SELECT id FROM request_types WHERE id = ? AND is_active = 1');
        $t->execute(array((int) $typeId));
        if (!$t->fetch()) {
            return array(false, 'Choose a request type.', 0);
        }
        $open = $pdo->prepare("SELECT COUNT(*) FROM student_requests WHERE student_id = ? AND status IN ('submitted','in_progress')");
        $open->execute(array((int) $studentId));
        if ((int) $open->fetchColumn() >= 5) {
            return array(false, 'You already have 5 open requests. Please wait for them to be handled.', 0);
        }
        $tmp = 'TMP' . bin2hex(random_bytes(6));
        $pdo->prepare('INSERT INTO student_requests (request_no, student_id, type_id, subject, details) VALUES (?,?,?,?,?)')->execute(array($tmp, (int) $studentId, (int) $typeId, $subject, $details));
        $id = (int) $pdo->lastInsertId();
        $no = 'REQ-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE student_requests SET request_no = ? WHERE id = ?')->execute(array($no, $id));
        Audit::log('request.submitted', 'student_request', (string) $id, $no);
        return array(true, 'Request ' . $no . ' submitted.', $id);
    }

    public static function cancel($studentId, $id)
    {
        $st = db()->prepare("UPDATE student_requests SET status = 'cancelled' WHERE id = ? AND student_id = ? AND status = 'submitted'");
        $st->execute(array((int) $id, (int) $studentId));
        return $st->rowCount() === 1 ? array(true, 'Request cancelled.') : array(false, 'Only a request that has not been picked up yet can be cancelled.');
    }

    public static function setStatus($id, $to, $note, $userId)
    {
        $pdo = db();
        $cur = $pdo->prepare('SELECT status FROM student_requests WHERE id = ?');
        $cur->execute(array((int) $id));
        $from = $cur->fetchColumn();
        if ($from === false || !isset(self::NEXT[$from]) || !in_array($to, self::NEXT[$from], true)) {
            return array(false, 'That status change is not allowed.');
        }
        $note = trim($note);
        if (in_array($to, array('rejected'), true) && $note === '') {
            return array(false, 'Please explain the rejection to the student.');
        }
        $st = $pdo->prepare('UPDATE student_requests SET status = ?, resolution_note = IF(? = \'\', resolution_note, ?), handled_by = ? WHERE id = ? AND status = ?');
        $st->execute(array($to, mb_substr($note, 0, 500), mb_substr($note, 0, 500), (int) $userId, (int) $id, $from));
        if ($st->rowCount() !== 1) {
            return array(false, 'The request was changed by someone else. Please reload.');
        }
        Audit::log('request.status', 'student_request', (string) $id, $from . '->' . $to, $userId);
        return array(true, 'Status updated.');
    }

    public static function comment($id, $userId, $body, $internal)
    {
        $body = trim($body);
        if ($body === '' || mb_strlen($body) > 1000) {
            return array(false, 'Write a comment of up to 1000 characters.');
        }
        db()->prepare('INSERT INTO request_comments (request_id, user_id, body, is_internal) VALUES (?,?,?,?)')->execute(array((int) $id, (int) $userId, $body, $internal ? 1 : 0));
        return array(true, 'Comment added.');
    }
}
