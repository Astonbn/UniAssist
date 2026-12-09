<?php
namespace UniAssist\Core;

/** Which announcements a signed-in user may see, and public news for the website. */
class Notice
{
    const CATEGORIES = array('news' => 'News', 'announcement' => 'Announcement', 'examination' => 'Examination notice', 'registration' => 'Registration reminder', 'fees' => 'Fee reminder', 'admission' => 'Admission notice');

    /** SQL condition (without WHERE) + parameters for the announcements visible to a user. Targeted (faculty/department/programme) notices go to staff and to students of that faculty/department/programme. */
    public static function visibleCondition($userId)
    {
        $roles = Permission::roleKeys($userId);
        $isStudent = (bool) array_intersect($roles, array('student', 'applicant'));
        $isStaff = (bool) array_diff($roles, array('student', 'applicant'));
        $aud = array("'all'");
        if ($isStudent) {
            $aud[] = "'students'";
        }
        if ($isStaff) {
            $aud = array_merge($aud, array("'staff'", "'faculty'", "'department'", "'programme'"));
        }
        $scope = '';
        if ($isStudent && !$isStaff) {
            $st = db()->prepare('SELECT s.programme_id, p.department_id, d.faculty_id FROM students s JOIN programmes p ON p.id = s.programme_id JOIN departments d ON d.id = p.department_id WHERE s.user_id = ?');
            $st->execute(array((int) $userId));
            if ($r = $st->fetch()) {
                $scope = ' OR (a.audience = \'faculty\' AND a.faculty_id = ' . (int) $r['faculty_id'] . ') OR (a.audience = \'department\' AND a.department_id = ' . (int) $r['department_id'] . ') OR (a.audience = \'programme\' AND a.programme_id = ' . (int) $r['programme_id'] . ')';
            }
        }
        return "a.is_published = 1 AND a.published_at <= NOW() AND (a.expires_at IS NULL OR a.expires_at > NOW()) AND (a.audience IN (" . implode(',', $aud) . ")" . $scope . ")";
    }

    public static function forUser($userId, $limit, $offset = 0)
    {
        $st = db()->prepare('SELECT a.id, a.title, a.body, a.category, a.audience, a.published_at, f.name AS faculty_name, d.name AS department_name, p.name AS programme_name
            FROM announcements a LEFT JOIN faculties f ON f.id = a.faculty_id LEFT JOIN departments d ON d.id = a.department_id LEFT JOIN programmes p ON p.id = a.programme_id
            WHERE ' . self::visibleCondition($userId) . ' ORDER BY a.published_at DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset);
        $st->execute();
        return $st->fetchAll();
    }

    public static function countForUser($userId)
    {
        return (int) db()->query('SELECT COUNT(*) FROM announcements a WHERE ' . self::visibleCondition($userId))->fetchColumn();
    }

    public static function publicNews($limit, $offset = 0)
    {
        return db()->query('SELECT a.id, a.title, a.body, a.category, a.published_at FROM announcements a
            WHERE a.is_public = 1 AND a.is_published = 1 AND a.published_at <= NOW() AND (a.expires_at IS NULL OR a.expires_at > NOW())
            ORDER BY a.published_at DESC LIMIT ' . (int) $limit . ' OFFSET ' . (int) $offset)->fetchAll();
    }

    public static function publicCount()
    {
        return (int) db()->query('SELECT COUNT(*) FROM announcements a WHERE a.is_public = 1 AND a.is_published = 1 AND a.published_at <= NOW() AND (a.expires_at IS NULL OR a.expires_at > NOW())')->fetchColumn();
    }

    public static function target(array $a)
    {
        switch ($a['audience']) {
            case 'students': return 'Students';
            case 'staff': return 'Staff';
            case 'faculty': return 'Faculty: ' . $a['faculty_name'];
            case 'department': return 'Department: ' . $a['department_name'];
            case 'programme': return 'Programme: ' . $a['programme_name'];
        }
        return 'Everyone';
    }
}
