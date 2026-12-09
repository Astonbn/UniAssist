<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;

/** Hostel applications and capacity-safe room allocation. */
class Accommodation
{
    public static function apply($studentId, $note)
    {
        $pdo = db();
        $sem = Registration::currentSemester();
        if (!$sem) {
            return array(false, 'There is no current semester yet.');
        }
        $s = $pdo->prepare('SELECT status FROM students WHERE id = ?');
        $s->execute(array((int) $studentId));
        if ($s->fetchColumn() !== 'active') {
            return array(false, 'Only active students can apply for accommodation.');
        }
        $note = mb_substr(trim($note), 0, 300);
        $ex = $pdo->prepare('SELECT id, status FROM accommodation_applications WHERE student_id = ? AND semester_id = ?');
        $ex->execute(array((int) $studentId, (int) $sem['id']));
        $row = $ex->fetch();
        if ($row && in_array($row['status'], array('pending', 'allocated'), true)) {
            return array(false, 'You already have an accommodation application for this semester.');
        }
        if ($row) {
            $up = $pdo->prepare("UPDATE accommodation_applications SET status = 'pending', note = ?, decision_note = '', decided_by = NULL, created_at = NOW() WHERE id = ? AND status IN ('rejected','cancelled')");
            $up->execute(array($note, (int) $row['id']));
        } else {
            try {
                $pdo->prepare('INSERT INTO accommodation_applications (student_id, semester_id, note) VALUES (?,?,?)')->execute(array((int) $studentId, (int) $sem['id'], $note));
            } catch (\PDOException $e) {
                return array(false, 'You already have an accommodation application for this semester.');
            }
        }
        Audit::log('accommodation.applied', 'student', (string) $studentId, 'semester ' . $sem['id']);
        return array(true, 'Your accommodation application was submitted.');
    }

    public static function cancel($studentId, $appId)
    {
        $st = db()->prepare("UPDATE accommodation_applications SET status = 'cancelled' WHERE id = ? AND student_id = ? AND status = 'pending'");
        $st->execute(array((int) $appId, (int) $studentId));
        return $st->rowCount() === 1 ? array(true, 'Application cancelled.') : array(false, 'Only a pending application can be cancelled.');
    }

    public static function roomOccupancy($roomId)
    {
        $st = db()->prepare("SELECT COUNT(*) FROM room_allocations WHERE room_id = ? AND status = 'active'");
        $st->execute(array((int) $roomId));
        return (int) $st->fetchColumn();
    }

    /** Allocate a room to a pending application. Room and application rows are locked so the last bed cannot be given twice. */
    public static function allocate($appId, $roomId, $userId)
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $a = $pdo->prepare("SELECT a.*, s.gender, s.status AS sstatus FROM accommodation_applications a JOIN students s ON s.id = a.student_id WHERE a.id = ? FOR UPDATE");
            $a->execute(array((int) $appId));
            $app = $a->fetch();
            $r = $pdo->prepare('SELECT r.*, h.gender AS hgender, h.name AS hname, h.is_active AS hactive FROM rooms r JOIN hostels h ON h.id = r.hostel_id WHERE r.id = ? FOR UPDATE');
            $r->execute(array((int) $roomId));
            $room = $r->fetch();
            $fail = function ($m) use ($pdo) {
                $pdo->rollBack();
                return array(false, $m);
            };
            if (!$app || $app['status'] !== 'pending') {
                return $fail('That application is no longer pending.');
            }
            if (!$room || (int) $room['is_active'] !== 1 || (int) $room['hactive'] !== 1) {
                return $fail('That room is not available.');
            }
            if ($app['sstatus'] !== 'active') {
                return $fail('The student is not active.');
            }
            if ($room['hgender'] !== 'mixed' && $room['hgender'] !== $app['gender']) {
                return $fail('This hostel is for ' . $room['hgender'] . ' students only.');
            }
            $n = $pdo->prepare("SELECT COUNT(*) FROM room_allocations WHERE room_id = ? AND status = 'active'");
            $n->execute(array((int) $roomId));
            if ((int) $n->fetchColumn() >= (int) $room['capacity']) {
                return $fail('That room is full.');
            }
            $pdo->prepare('INSERT INTO room_allocations (application_id, student_id, room_id, semester_id, allocated_by) VALUES (?,?,?,?,?)')
                ->execute(array((int) $appId, (int) $app['student_id'], (int) $roomId, (int) $app['semester_id'], (int) $userId));
            $pdo->prepare("UPDATE accommodation_applications SET status = 'allocated', decided_by = ? WHERE id = ?")->execute(array((int) $userId, (int) $appId));
            $inv = '';
            if ((float) $room['fee'] > 0) {
                list(, $no) = Finance::createInvoice((int) $app['student_id'], null, 'other', 'Accommodation - ' . $room['hname'] . ' room ' . $room['room_no'], array(array('Room fee', $room['fee'])), null, $userId);
                $inv = ' Invoice ' . $no . ' issued.';
            }
            $pdo->commit();
            Audit::log('accommodation.allocated', 'room', (string) $roomId, 'application ' . $appId, $userId);
            return array(true, 'Room allocated.' . $inv);
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('UniAssist allocate: ' . $ex->getMessage());
            return array(false, 'Allocation failed and nothing was changed.');
        }
    }

    public static function reject($appId, $note, $userId)
    {
        $note = trim($note);
        if ($note === '') {
            return array(false, 'Please give a reason.');
        }
        $st = db()->prepare("UPDATE accommodation_applications SET status = 'rejected', decision_note = ?, decided_by = ? WHERE id = ? AND status = 'pending'");
        $st->execute(array(mb_substr($note, 0, 300), (int) $userId, (int) $appId));
        if ($st->rowCount() !== 1) {
            return array(false, 'That application is no longer pending.');
        }
        Audit::log('accommodation.rejected', 'accommodation_application', (string) $appId, mb_substr($note, 0, 200), $userId);
        return array(true, 'Application rejected.');
    }

    public static function vacate($allocId, $userId)
    {
        $pdo = db();
        $st = $pdo->prepare("UPDATE room_allocations SET status = 'vacated', vacated_at = NOW() WHERE id = ? AND status = 'active'");
        $st->execute(array((int) $allocId));
        if ($st->rowCount() !== 1) {
            return array(false, 'That allocation is not active.');
        }
        Audit::log('accommodation.vacated', 'room_allocation', (string) $allocId, '', $userId);
        return array(true, 'Room vacated.');
    }
}
