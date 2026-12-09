<?php
namespace UniAssist\Modules;

use UniAssist\Core\Audit;

/** Fees, invoices, payments and balances. Payments are recorded by finance staff only; nothing is "paid online" here (mobile money / bank gateways are pending configuration). */
class Finance
{
    const METHODS = array('cash' => 'Cash', 'bank_deposit' => 'Bank deposit', 'cheque' => 'Cheque');

    public static function money($v)
    {
        return e(setting('currency', 'ZMW')) . ' ' . number_format((float) $v, 2);
    }

    /** Insert a row with a unique placeholder number, then set the real number from the new id (race-safe, no gaps logic needed). */
    private static function numbered($table, $col, $prefix, $columns, array $values)
    {
        $pdo = db();
        $tmp = 'TMP' . bin2hex(random_bytes(6));
        $cols = array_merge(array($col), $columns);
        $ph = implode(',', array_fill(0, count($cols), '?'));
        $pdo->prepare('INSERT INTO ' . $table . ' (' . implode(',', $cols) . ') VALUES (' . $ph . ')')->execute(array_merge(array($tmp), $values));
        $id = (int) $pdo->lastInsertId();
        $no = $prefix . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
        $pdo->prepare('UPDATE ' . $table . ' SET ' . $col . ' = ? WHERE id = ?')->execute(array($no, $id));
        return array($id, $no);
    }

    /** Create an invoice with lines. Does not open its own transaction, so callers may wrap it. @return array(id, invoice_no) */
    public static function createInvoice($studentId, $semesterId, $type, $description, array $lines, $dueDate, $userId)
    {
        $total = 0.0;
        foreach ($lines as $l) {
            $total += (float) $l[1];
        }
        list($id, $no) = self::numbered('invoices', 'invoice_no', 'INV-', array('student_id', 'semester_id', 'invoice_type', 'description', 'total', 'due_date', 'created_by'),
            array((int) $studentId, $semesterId ? (int) $semesterId : null, $type, mb_substr($description, 0, 190), round($total, 2), $dueDate ?: null, $userId ? (int) $userId : null));
        $ins = db()->prepare('INSERT INTO invoice_lines (invoice_id, description, amount) VALUES (?,?,?)');
        foreach ($lines as $l) {
            $ins->execute(array($id, mb_substr($l[0], 0, 190), round((float) $l[1], 2)));
        }
        return array($id, $no);
    }

    public static function totals($studentId)
    {
        $pdo = db();
        $a = $pdo->prepare("SELECT COALESCE(SUM(total),0) FROM invoices WHERE student_id = ? AND status = 'issued'");
        $a->execute(array((int) $studentId));
        $b = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE student_id = ? AND status = 'valid'");
        $b->execute(array((int) $studentId));
        $invoiced = (float) $a->fetchColumn();
        $paid = (float) $b->fetchColumn();
        return array('invoiced' => $invoiced, 'paid' => $paid, 'balance' => round($invoiced - $paid, 2));
    }

    /** Registration clearance: true when the student has paid at least the configured percent of everything invoiced. @return array(ok, message) */
    public static function cleared($studentId)
    {
        $pct = (float) setting('registration_clearance_percent', '0');
        if ($pct <= 0) {
            return array(true, '');
        }
        $t = self::totals($studentId);
        if ($t['invoiced'] <= 0) {
            return array(true, '');
        }
        $need = round($t['invoiced'] * min(100.0, $pct) / 100, 2);
        if ($t['paid'] + 0.004 >= $need) {
            return array(true, '');
        }
        return array(false, 'Registration needs at least ' . rtrim(rtrim(number_format($pct, 2), '0'), '.') . '% of your fees paid (' . strip_tags(self::money($need)) . '). You have paid ' . strip_tags(self::money($t['paid'])) . '. Please see the finance office.');
    }

    /** Generate fee invoices for active students from active fee structures. @return array(created, skipped_existing, skipped_nofees) */
    public static function generate($semesterId, $programmeId, $userId)
    {
        $pdo = db();
        $sem = $pdo->prepare('SELECT s.id, s.name, y.name AS yname, s.start_date FROM semesters s JOIN academic_years y ON y.id = s.academic_year_id WHERE s.id = ?');
        $sem->execute(array((int) $semesterId));
        $semester = $sem->fetch();
        if (!$semester) {
            return array(0, 0, 0);
        }
        $sql = "SELECT id, programme_id, year_of_study FROM students WHERE status = 'active'" . ($programmeId > 0 ? ' AND programme_id = ?' : '');
        $st = $pdo->prepare($sql);
        $st->execute($programmeId > 0 ? array((int) $programmeId) : array());
        $fees = $pdo->prepare('SELECT name, amount FROM fee_structures WHERE programme_id = ? AND is_active = 1 AND (year_of_study = 0 OR year_of_study = ?) AND amount > 0 ORDER BY name');
        $exists = $pdo->prepare("SELECT COUNT(*) FROM invoices WHERE student_id = ? AND semester_id = ? AND invoice_type = 'fees'");
        $created = $skipE = $skipF = 0;
        foreach ($st->fetchAll() as $s) {
            $exists->execute(array((int) $s['id'], (int) $semesterId));
            if ((int) $exists->fetchColumn() > 0) {
                $skipE++;
                continue;
            }
            $fees->execute(array((int) $s['programme_id'], (int) $s['year_of_study']));
            $lines = array();
            foreach ($fees->fetchAll() as $f) {
                $lines[] = array($f['name'], $f['amount']);
            }
            if (!$lines) {
                $skipF++;
                continue;
            }
            try {
                $pdo->beginTransaction();
                self::createInvoice((int) $s['id'], (int) $semesterId, 'fees', 'Tuition and fees - ' . $semester['yname'] . ' ' . $semester['name'], $lines, null, $userId);
                $pdo->commit();
                $created++;
            } catch (\Exception $ex) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (strpos($ex->getMessage(), '1062') !== false) {
                    $skipE++; // another request created it first
                } else {
                    error_log('UniAssist invoice generation: ' . $ex->getMessage());
                }
            }
        }
        Audit::log('invoices.generated', 'semester', (string) $semesterId, 'created ' . $created . ', existing ' . $skipE . ', no fees ' . $skipF, $userId);
        return array($created, $skipE, $skipF);
    }

    public static function cancelInvoice($invoiceId, $reason, $userId)
    {
        $reason = trim($reason);
        if ($reason === '') {
            return array(false, 'Please give a reason for cancelling the invoice.');
        }
        $st = db()->prepare("UPDATE invoices SET status = 'cancelled', cancel_reason = ? WHERE id = ? AND status = 'issued'");
        $st->execute(array(mb_substr($reason, 0, 300), (int) $invoiceId));
        if ($st->rowCount() !== 1) {
            return array(false, 'That invoice is already cancelled or does not exist.');
        }
        Audit::log('invoice.cancelled', 'invoice', (string) $invoiceId, mb_substr($reason, 0, 200), $userId);
        return array(true, 'Invoice cancelled.');
    }

    /** @return array(ok, message, paymentId) */
    public static function recordPayment($studentId, $amount, $method, $reference, $paidOn, $userId)
    {
        $amount = round((float) $amount, 2);
        $reference = trim($reference);
        if ($amount <= 0 || $amount > 99999999) {
            return array(false, 'Enter an amount greater than zero.', 0);
        }
        if (!isset(self::METHODS[$method])) {
            return array(false, 'Choose a payment method.', 0);
        }
        if (!is_valid_date($paidOn) || $paidOn > date('Y-m-d')) {
            return array(false, 'The payment date must be a valid date that is not in the future.', 0);
        }
        if ($method !== 'cash' && $reference === '') {
            return array(false, 'A bank slip or cheque number is required for this method.', 0);
        }
        $pdo = db();
        $stu = $pdo->prepare('SELECT id FROM students WHERE id = ?');
        $stu->execute(array((int) $studentId));
        if (!$stu->fetch()) {
            return array(false, 'Student not found.', 0);
        }
        $lock = null;
        if ($reference !== '') {
            $lock = 'uapay:' . md5($method . '|' . $reference);
            $g = $pdo->prepare('SELECT GET_LOCK(?, 5)');
            $g->execute(array($lock));
            if ((int) $g->fetchColumn() !== 1) {
                return array(false, 'The system is busy. Please try again.', 0);
            }
        }
        try {
            if ($reference !== '') {
                $dup = $pdo->prepare("SELECT receipt_no FROM payments WHERE method = ? AND reference = ? AND status = 'valid' LIMIT 1");
                $dup->execute(array($method, $reference));
                $d = $dup->fetchColumn();
                if ($d) {
                    return array(false, 'This reference was already recorded on receipt ' . $d . '. Duplicate payments are not allowed.', 0);
                }
            }
            list($id, $no) = self::numbered('payments', 'receipt_no', 'RCT-', array('student_id', 'amount', 'method', 'reference', 'paid_on', 'recorded_by'),
                array((int) $studentId, $amount, $method, mb_substr($reference, 0, 80), $paidOn, (int) $userId));
        } finally {
            if ($lock !== null) {
                $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute(array($lock));
            }
        }
        Audit::log('payment.recorded', 'payment', (string) $id, $no . ' ' . $amount . ' ' . $method . ' student ' . $studentId, $userId);
        return array(true, 'Payment recorded. Receipt ' . $no . '.', $id);
    }

    public static function reversePayment($paymentId, $reason, $userId)
    {
        $reason = trim($reason);
        if ($reason === '') {
            return array(false, 'Please give a reason for reversing the payment.');
        }
        $st = db()->prepare("UPDATE payments SET status = 'reversed', reversed_reason = ?, reversed_by = ? WHERE id = ? AND status = 'valid'");
        $st->execute(array(mb_substr($reason, 0, 300), (int) $userId, (int) $paymentId));
        if ($st->rowCount() !== 1) {
            return array(false, 'That payment is already reversed or does not exist.');
        }
        Audit::log('payment.reversed', 'payment', (string) $paymentId, mb_substr($reason, 0, 200), $userId);
        return array(true, 'Payment reversed.');
    }

    public static function findStudentByNumber($number)
    {
        $st = db()->prepare('SELECT s.id, s.student_number, s.status, u.full_name, p.name AS programme_name FROM students s JOIN users u ON u.id = s.user_id JOIN programmes p ON p.id = s.programme_id WHERE s.student_number = ?');
        $st->execute(array(trim($number)));
        $r = $st->fetch();
        return $r ? $r : null;
    }

    /** Chronological ledger of an account. */
    public static function ledger($studentId)
    {
        $pdo = db();
        $rows = array();
        $a = $pdo->prepare("SELECT id, invoice_no AS ref, description, total AS amount, created_at AS at FROM invoices WHERE student_id = ? AND status = 'issued'");
        $a->execute(array((int) $studentId));
        foreach ($a->fetchAll() as $r) {
            $rows[] = array('at' => $r['at'], 'ref' => $r['ref'], 'text' => $r['description'], 'debit' => (float) $r['amount'], 'credit' => 0.0);
        }
        $b = $pdo->prepare("SELECT id, receipt_no AS ref, method, reference, amount, paid_on AS at FROM payments WHERE student_id = ? AND status = 'valid'");
        $b->execute(array((int) $studentId));
        foreach ($b->fetchAll() as $r) {
            $rows[] = array('at' => $r['at'], 'ref' => $r['ref'], 'text' => 'Payment - ' . self::METHODS[$r['method']] . ($r['reference'] !== '' ? ' (' . $r['reference'] . ')' : ''), 'debit' => 0.0, 'credit' => (float) $r['amount']);
        }
        usort($rows, function ($x, $y) {
            return strcmp($x['at'], $y['at']) ?: strcmp($x['ref'], $y['ref']);
        });
        $bal = 0.0;
        foreach ($rows as &$r) {
            $bal += $r['debit'] - $r['credit'];
            $r['balance'] = round($bal, 2);
        }
        return $rows;
    }

    /** Finance staff may see any account; a student only their own. */
    public static function canSee($userId, $studentId)
    {
        if (\UniAssist\Core\Permission::can('finance.view', (int) $userId)) {
            return true;
        }
        if (!\UniAssist\Core\Permission::can('finance.self', (int) $userId)) {
            return false;
        }
        $st = db()->prepare('SELECT COUNT(*) FROM students WHERE id = ? AND user_id = ?');
        $st->execute(array((int) $studentId, (int) $userId));
        return (int) $st->fetchColumn() === 1;
    }
}
