<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;

/** Local loans. Koha is not connected: nothing here pretends to talk to it. */
class Library
{
    public static function maxLoans() { return max(1, (int) setting('library_max_loans', '3')); }
    public static function loanDays() { return max(1, (int) setting('library_loan_days', '14')); }
    public static function maxRenewals() { return max(0, (int) setting('library_max_renewals', '1')); }
    public static function finePerDay() { return max(0.0, (float) setting('library_fine_per_day', '1.00')); }

    public static function onLoan($itemId)
    {
        $st = db()->prepare('SELECT COUNT(*) FROM library_loans WHERE item_id = ? AND returned_on IS NULL');
        $st->execute(array((int) $itemId));
        return (int) $st->fetchColumn();
    }

    public static function unpaidFines($studentId)
    {
        $st = db()->prepare("SELECT COALESCE(SUM(fine_amount),0) FROM library_loans WHERE student_id = ? AND fine_status = 'unpaid'");
        $st->execute(array((int) $studentId));
        return (float) $st->fetchColumn();
    }

    public static function overdueDays($dueOn, $until = null)
    {
        $until = $until ?: date('Y-m-d');
        $d = (int) floor((strtotime($until) - strtotime($dueOn)) / 86400);
        return max(0, $d);
    }

    public static function issue($studentId, $itemId, $userId)
    {
        $pdo = db();
        try {
            $pdo->beginTransaction();
            $i = $pdo->prepare('SELECT * FROM library_items WHERE id = ? FOR UPDATE');
            $i->execute(array((int) $itemId));
            $item = $i->fetch();
            $s = $pdo->prepare('SELECT id, status FROM students WHERE id = ? FOR UPDATE');
            $s->execute(array((int) $studentId));
            $stu = $s->fetch();
            $fail = function ($m) use ($pdo) {
                $pdo->rollBack();
                return array(false, $m);
            };
            if (!$item || (int) $item['is_active'] !== 1) {
                return $fail('That item is not available.');
            }
            if (!$stu || $stu['status'] !== 'active') {
                return $fail('Only active students can borrow.');
            }
            if (self::onLoan($itemId) >= (int) $item['copies']) {
                return $fail('All copies of this item are on loan.');
            }
            $c = $pdo->prepare('SELECT COUNT(*) FROM library_loans WHERE student_id = ? AND returned_on IS NULL');
            $c->execute(array((int) $studentId));
            if ((int) $c->fetchColumn() >= self::maxLoans()) {
                return $fail('The student already has the maximum of ' . self::maxLoans() . ' items on loan.');
            }
            $d = $pdo->prepare('SELECT COUNT(*) FROM library_loans WHERE student_id = ? AND item_id = ? AND returned_on IS NULL');
            $d->execute(array((int) $studentId, (int) $itemId));
            if ((int) $d->fetchColumn() > 0) {
                return $fail('The student already has this item on loan.');
            }
            $ov = $pdo->prepare('SELECT COUNT(*) FROM library_loans WHERE student_id = ? AND returned_on IS NULL AND due_on < CURDATE()');
            $ov->execute(array((int) $studentId));
            if ((int) $ov->fetchColumn() > 0) {
                return $fail('The student has overdue items. They must be returned first.');
            }
            if (self::unpaidFines($studentId) > 0) {
                return $fail('The student has unpaid library fines (' . strip_tags(Finance::money(self::unpaidFines($studentId))) . ').');
            }
            $pdo->prepare('INSERT INTO library_loans (item_id, student_id, borrowed_on, due_on, issued_by) VALUES (?,?,CURDATE(),DATE_ADD(CURDATE(), INTERVAL ? DAY),?)')
                ->execute(array((int) $itemId, (int) $studentId, self::loanDays(), (int) $userId));
            $pdo->commit();
            Audit::log('library.issued', 'library_item', (string) $itemId, 'student ' . $studentId, $userId);
            return array(true, 'Issued "' . $item['title'] . '". Due in ' . self::loanDays() . ' days.');
        } catch (\Exception $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('UniAssist library issue: ' . $ex->getMessage());
            return array(false, 'Issuing failed and nothing was changed.');
        }
    }

    public static function renew($loanId, $userId)
    {
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM library_loans WHERE id = ? AND returned_on IS NULL');
        $st->execute(array((int) $loanId));
        $l = $st->fetch();
        if (!$l) {
            return array(false, 'That loan is not open.');
        }
        if ($l['due_on'] < date('Y-m-d')) {
            return array(false, 'Overdue items cannot be renewed. Please return the item.');
        }
        if ((int) $l['renewals'] >= self::maxRenewals()) {
            return array(false, 'The renewal limit (' . self::maxRenewals() . ') has been reached.');
        }
        $up = $pdo->prepare('UPDATE library_loans SET renewals = renewals + 1, due_on = DATE_ADD(due_on, INTERVAL ? DAY) WHERE id = ? AND returned_on IS NULL AND renewals = ?');
        $up->execute(array(self::loanDays(), (int) $loanId, (int) $l['renewals']));
        if ($up->rowCount() !== 1) {
            return array(false, 'The loan changed. Please try again.');
        }
        Audit::log('library.renewed', 'library_loan', (string) $loanId, '', $userId);
        return array(true, 'Loan renewed for another ' . self::loanDays() . ' days.');
    }

    public static function returnItem($loanId, $userId)
    {
        $pdo = db();
        $st = $pdo->prepare('SELECT * FROM library_loans WHERE id = ? AND returned_on IS NULL');
        $st->execute(array((int) $loanId));
        $l = $st->fetch();
        if (!$l) {
            return array(false, 'That loan is already closed.');
        }
        $days = self::overdueDays($l['due_on']);
        $fine = round($days * self::finePerDay(), 2);
        $up = $pdo->prepare("UPDATE library_loans SET returned_on = CURDATE(), fine_amount = ?, fine_status = ? WHERE id = ? AND returned_on IS NULL");
        $up->execute(array($fine, $fine > 0 ? 'unpaid' : 'none', (int) $loanId));
        if ($up->rowCount() !== 1) {
            return array(false, 'That loan is already closed.');
        }
        Audit::log('library.returned', 'library_loan', (string) $loanId, 'fine ' . $fine, $userId);
        return array(true, 'Item returned.' . ($fine > 0 ? ' Overdue by ' . $days . ' day(s): fine ' . strip_tags(Finance::money($fine)) . '.' : ''));
    }

    public static function settleFine($loanId, $how, $userId)
    {
        if (!in_array($how, array('paid', 'waived'), true)) {
            return array(false, 'Unknown action.');
        }
        $st = db()->prepare("UPDATE library_loans SET fine_status = ? WHERE id = ? AND fine_status = 'unpaid'");
        $st->execute(array($how, (int) $loanId));
        if ($st->rowCount() !== 1) {
            return array(false, 'There is no unpaid fine on that loan.');
        }
        Audit::log('library.fine.' . $how, 'library_loan', (string) $loanId, '', $userId);
        return array(true, 'Fine marked as ' . $how . '.');
    }
}
