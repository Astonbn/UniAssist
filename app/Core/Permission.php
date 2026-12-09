<?php
namespace UniAssist\Core;

/** Role-based access control. Permissions are read from the database on every request (never cached in the session), so a revoked role stops working at once. */
class Permission
{
    private static $cache = array();

    /** @return array permission keys of a user ('*' for a super administrator) */
    public static function forUser($userId)
    {
        $userId = (int) $userId;
        if ($userId <= 0) {
            return array();
        }
        if (!isset(self::$cache[$userId])) {
            $roles = self::roleKeys($userId);
            if (in_array('super_admin', $roles, true)) {
                self::$cache[$userId] = array('*');
            } else {
                $stmt = db()->prepare('SELECT DISTINCT p.perm_key FROM user_roles ur JOIN role_permissions rp ON rp.role_id = ur.role_id JOIN permissions p ON p.id = rp.permission_id WHERE ur.user_id = ?');
                $stmt->execute(array($userId));
                self::$cache[$userId] = $stmt->fetchAll(\PDO::FETCH_COLUMN);
            }
        }
        return self::$cache[$userId];
    }

    public static function can($permKey, $userId = null)
    {
        $userId = $userId === null ? Auth::id() : (int) $userId;
        $perms = self::forUser($userId);
        return in_array('*', $perms, true) || in_array($permKey, $perms, true);
    }

    /** @return array role keys of a user, most senior first */
    public static function roleKeys($userId)
    {
        $stmt = db()->prepare('SELECT r.role_key FROM user_roles ur JOIN roles r ON r.id = ur.role_id WHERE ur.user_id = ? ORDER BY r.sort_order');
        $stmt->execute(array((int) $userId));
        return $stmt->fetchAll(\PDO::FETCH_COLUMN);
    }

    public static function hasRole($roleKey, $userId = null)
    {
        return in_array($roleKey, self::roleKeys($userId === null ? Auth::id() : (int) $userId), true);
    }

    public static function forget($userId = null)
    {
        if ($userId === null) {
            self::$cache = array();
        } else {
            unset(self::$cache[(int) $userId]);
        }
    }
}
