<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;

/** Leave: working days are Monday-Friday (public holidays are not modelled; the approver can reject or adjust). */
class Hr
{
    public static function workingDays($start, $end)
    {
        $d = strtotime($start);
        $e = strtotime($end);
        $n = 0;
        for (; $d <= $e; $d = strtotime('+1 day', $d)) {
            if ((int) date('N', $d) <= 5) {
                $n++;
            }
        }
        return $n;
    }

    /** Days used (approved + pending) for a type in a calendar year. */
    public static function used($userId, $typeId, $year, $excludeId = 0)
    {
        $st = db()->prepare("SELECT COALESCE(SUM(days),0) FROM leave_requests WHERE user_id = ? AND leave_type_id = ? AND YEAR(start_date) = ? AND status IN ('pending','approved') AND id <> ?");
        $st->execute(array((int) $userId, (int) $typeId, (int) $year, (int) $excludeId));
        return (int) $st->fetchColumn();
    }

    public static function balances($userId, $year)
    {
        $out = array();
        foreach (db()->query('SELECT id, name, days_per_year FROM leave_types WHERE is_active = 1 ORDER BY name')->fetchAll() as $t) {
            $u = self::used($userId, $t['id'], $year);
            $out[] = array('id' => $t['id'], 'name' => $t['name'], 'entitled' => (int) $t['days_per_year'], 'used' => $u, 'left' => (int) $t['days_per_year'] - $u);
        }
        return $out;
    }

    public static function apply($userId, $typeId, $start, $end, $reason)
    {
        $pdo = db();
        if (!is_valid_date($start) || !is_valid_date($end)) {
            return array(false, 'Enter valid start and end dates.');
        }
        if ($start < date('Y-m-d')) {
            return array(false, 'Leave cannot start in the past.');
        }
        if ($end < $start) {
            return array(false, 'The end date cannot be before the start date.');
        }
        if (substr($start, 0, 4) !== substr($end, 0, 4)) {
            return array(false, 'A leave request cannot span two calendar years. Please submit one request for each year.');
        }
        $t = $pdo->prepare('SELECT * FROM leave_types WHERE id = ? AND is_active = 1');
        $t->execute(array((int) $typeId));
        $type = $t->fetch();
        if (!$type) {
            return array(false, 'Choose a leave type.');
        }
        $days = self::workingDays($start, $end);
        if ($days < 1) {
            return array(false, 'The selected dates contain no working days.');
        }
        try {
            $pdo->beginTransaction();
            $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE')->execute(array((int) $userId)); // serialise this user's requests
            $ov = $pdo->prepare("SELECT COUNT(*) FROM leave_requests WHERE user_id = ? AND status IN ('pending','approved') AND start_date <= ? AND end_date >= ?");
            $ov->execute(array((int) $userId, $end, $start));
            if ((int) $ov->fetchColumn() > 0) {
                $pdo->rollBack();
                return array(false, 'These dates overlap another pending or approved leave request.');
            }
            $left = (int) $type['days_per_year'] - self::used($userId, $type['id'], substr($start, 0, 4));
            if ($days > $left) {
                $pdo->rollBack();
                return array(false, 'You asked for ' . $days . ' working day(s) but only ' . max(0, $left) . ' of ' . $type['name'] . ' remain for ' . substr($start, 0, 4) . '.');
            }
            $pdo->prepare('INSERT INTO leave_requests (user_id, leave_type_id, start_date, end_date, days, reason) VALUES (?,?,?,?,?,?)')
                ->execute(array((int) $userId, (int) $type['id'], $start, $end, $days, mb_substr(trim($reason), 0, 300)));
            $pdo->commit();
            Audit::log('leave.applied', 'leave_request', (string) $pdo->lastInsertId(), $type['name'] . ' ' . $days . ' days', $userId);
            return array(true, 'Leave request submitted (' . $days . ' working day(s)).');
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('UniAssist leave: ' . $ex->getMessage());
            return array(false, 'The request failed and nothing was saved.');
        }
    }

    public static function cancel($userId, $id)
    {
        $st = db()->prepare("UPDATE leave_requests SET status = 'cancelled' WHERE id = ? AND user_id = ? AND (status = 'pending' OR (status = 'approved' AND start_date > CURDATE()))");
        $st->execute(array((int) $id, (int) $userId));
        return $st->rowCount() === 1 ? array(true, 'Leave request cancelled.') : array(false, 'This request can no longer be cancelled.');
    }

    public static function decide($id, $approve, $note, $deciderId)
    {
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM leave_requests WHERE id = ?');
        $st->execute(array((int) $id));
        $r = $st->fetch();
        if (!$r || $r['status'] !== 'pending') {
            return array(false, 'That request is no longer pending.');
        }
        if ((int) $r['user_id'] === (int) $deciderId) {
            return array(false, 'You cannot decide your own leave request.');
        }
        $note = trim($note);
        if (!$approve && $note === '') {
            return array(false, 'Please give a reason for rejecting.');
        }
        $up = $pdo->prepare("UPDATE leave_requests SET status = ?, decision_note = ?, decided_by = ? WHERE id = ? AND status = 'pending'");
        $up->execute(array($approve ? 'approved' : 'rejected', mb_substr($note, 0, 300), (int) $deciderId, (int) $id));
        if ($up->rowCount() !== 1) {
            return array(false, 'That request is no longer pending.');
        }
        Audit::log($approve ? 'leave.approved' : 'leave.rejected', 'leave_request', (string) $id, '', $deciderId);
        return array(true, $approve ? 'Leave approved.' : 'Leave rejected.');
    }
}
