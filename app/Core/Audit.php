<?php
namespace UniAssist\Core;

/** Audit trail: who did what, when, from which address. Never stores passwords or tokens. */
class Audit
{
    public static function log($action, $entity = '', $entityId = '', $details = '', $userId = null)
    {
        try {
            if ($userId === null) {
                $userId = Auth::id();
            }
            $stmt = db()->prepare('INSERT INTO audit_logs (user_id, action, entity, entity_id, details, ip_address) VALUES (?,?,?,?,?,?)');
            $stmt->execute(array($userId, substr((string) $action, 0, 80), substr((string) $entity, 0, 60), substr((string) $entityId, 0, 40),
                mb_substr((string) $details, 0, 1000), client_ip()));
        } catch (\Exception $ex) {
            error_log('UniAssist audit failure: ' . $ex->getMessage());
        }
    }
}
