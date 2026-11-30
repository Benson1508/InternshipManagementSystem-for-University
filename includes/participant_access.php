<?php
// includes/participant_access.php - Grace periods and admin access extensions

if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

if (!function_exists('participantAccessGroupGrantsTableExists')) {
    function participantAccessGroupGrantsTableExists() {
        static $tableExists = null;
        if ($tableExists === null) {
            $tableExists = (bool)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = ?",
                ['participant_access_group_grants']
            );
        }

        return $tableExists;
    }
}

if (!function_exists('hasParticipantAccessGroupGrant')) {
    function hasParticipantAccessGroupGrant($userId, $role) {
        if (!participantAccessGroupGrantsTableExists()) {
            return false;
        }

        $facultyQueries = [
            'student' => "SELECT DISTINCT faculty_id
                          FROM students
                          WHERE user_id = ? AND faculty_id IS NOT NULL",
            'employer' => "SELECT DISTINCT s.faculty_id
                           FROM employers e
                           JOIN internships i ON i.employer_id = e.employer_id
                           JOIN students s ON s.student_id = i.student_id
                           WHERE e.user_id = ? AND i.is_deleted = 0
                             AND s.faculty_id IS NOT NULL",
            'supervisor' => "SELECT DISTINCT s.faculty_id
                             FROM university_supervisors us
                             JOIN supervisor_assignments sa ON sa.supervisor_id = us.supervisor_id
                             JOIN internships i ON i.internship_id = sa.internship_id
                             JOIN students s ON s.student_id = i.student_id
                             WHERE us.user_id = ? AND i.is_deleted = 0
                               AND s.faculty_id IS NOT NULL",
        ];

        if (!isset($facultyQueries[$role])) {
            return false;
        }

        $facultyRows = dbFetchAll($facultyQueries[$role], [(int)$userId]);
        $facultyIds = array_values(array_unique(array_map(
            'intval',
            array_column($facultyRows, 'faculty_id')
        )));

        $facultyCondition = 'faculty_id IS NULL';
        $params = [$role];
        if ($facultyIds) {
            $facultyCondition .= ' OR faculty_id IN (' . implode(', ', array_fill(0, count($facultyIds), '?')) . ')';
            $params = array_merge($params, $facultyIds);
        }

        return (bool)dbFetchValue(
            "SELECT COUNT(*)
             FROM participant_access_group_grants
             WHERE role IN (?, 'all')
               AND access_until > NOW()
               AND ({$facultyCondition})",
            $params
        );
    }
}

if (!function_exists('getParticipantAccessLock')) {
    function getParticipantAccessLock($userId, $role) {
        $profileTables = [
            'student' => [
                'sql' => "SELECT COUNT(*) AS internship_count,
                                 SUM(CASE WHEN i.status NOT IN ('completed', 'cancelled') THEN 1 ELSE 0 END) AS unfinished_count,
                                 MAX(CASE WHEN i.status = 'completed'
                                               AND i.end_date IS NOT NULL
                                               AND i.end_date <> '0000-00-00'
                                          THEN i.end_date END) AS last_end_date
                          FROM students p
                          JOIN internships i ON i.student_id = p.student_id
                          WHERE p.user_id = ? AND i.is_deleted = 0",
            ],
            'employer' => [
                'sql' => "SELECT COUNT(*) AS internship_count,
                                 SUM(CASE WHEN i.status NOT IN ('completed', 'cancelled') THEN 1 ELSE 0 END) AS unfinished_count,
                                 MAX(CASE WHEN i.status = 'completed'
                                               AND i.end_date IS NOT NULL
                                               AND i.end_date <> '0000-00-00'
                                          THEN i.end_date END) AS last_end_date
                          FROM employers p
                          JOIN internships i ON i.employer_id = p.employer_id
                          WHERE p.user_id = ? AND i.is_deleted = 0",
            ],
            'supervisor' => [
                'sql' => "SELECT COUNT(DISTINCT i.internship_id) AS internship_count,
                                 SUM(CASE WHEN i.status NOT IN ('completed', 'cancelled') THEN 1 ELSE 0 END) AS unfinished_count,
                                 MAX(CASE WHEN i.status = 'completed'
                                               AND i.end_date IS NOT NULL
                                               AND i.end_date <> '0000-00-00'
                                          THEN i.end_date END) AS last_end_date
                          FROM university_supervisors p
                          JOIN supervisor_assignments sa ON sa.supervisor_id = p.supervisor_id
                          JOIN internships i ON i.internship_id = sa.internship_id
                          WHERE p.user_id = ? AND i.is_deleted = 0",
            ],
        ];

        if (!isset($profileTables[$role])) {
            return null;
        }

        $internships = dbFetchOne($profileTables[$role]['sql'], [(int)$userId]);
        if (!$internships
            || (int)$internships['internship_count'] === 0
            || (int)($internships['unfinished_count'] ?? 0) > 0
            || empty($internships['last_end_date'])) {
            return null;
        }

        $grace = dbFetchOne(
            "SELECT DATE_ADD(?, INTERVAL 14 DAY) AS grace_end_date,
                    DATE_ADD(?, INTERVAL 15 DAY) AS lock_start_date,
                    (? < DATE_SUB(CURDATE(), INTERVAL 14 DAY)) AS is_expired",
            [
                $internships['last_end_date'],
                $internships['last_end_date'],
                $internships['last_end_date'],
            ]
        );

        if (!$grace || !(int)$grace['is_expired']) {
            return null;
        }

        $extension = dbFetchOne(
            "SELECT access_until
             FROM user_access_extensions
             WHERE user_id = ? AND access_until > NOW()
             ORDER BY access_until DESC
             LIMIT 1",
            [(int)$userId]
        );
        if ($extension) {
            return null;
        }

        if (hasParticipantAccessGroupGrant((int)$userId, $role)) {
            return null;
        }

        return [
            'last_end_date' => $internships['last_end_date'],
            'grace_end_date' => $grace['grace_end_date'],
            'lock_start_date' => $grace['lock_start_date'],
        ];
    }
}

if (!function_exists('getParticipantAccessCandidates')) {
    function getParticipantAccessCandidates($facultyId = null) {
        $facultyFilter = '';
        $params = [];
        if ($facultyId !== null) {
            $facultyFilter = ' AND s.faculty_id = ?';
            $params[] = (int)$facultyId;
        }

        $students = dbFetchAll(
            "SELECT DISTINCT u.user_id, u.email, u.role, s.full_name AS participant_name,
                    s.faculty_id
             FROM users u
             JOIN students s ON s.user_id = u.user_id
             JOIN internships i ON i.student_id = s.student_id
             WHERE u.role = 'student' AND u.status = 'active' AND u.is_deleted = 0
               AND i.is_deleted = 0 AND i.end_date IS NOT NULL AND i.end_date <> '0000-00-00'
               AND i.status = 'completed'
               AND i.end_date < DATE_SUB(CURDATE(), INTERVAL 14 DAY)"
             . $facultyFilter,
            $params
        );

        $employers = dbFetchAll(
            "SELECT DISTINCT u.user_id, u.email, u.role, e.company_name AS participant_name,
                    s.faculty_id
             FROM users u
             JOIN employers e ON e.user_id = u.user_id
             JOIN internships i ON i.employer_id = e.employer_id
             JOIN students s ON s.student_id = i.student_id
             WHERE u.role = 'employer' AND u.status = 'active' AND u.is_deleted = 0
               AND i.is_deleted = 0 AND i.end_date IS NOT NULL AND i.end_date <> '0000-00-00'
               AND i.status = 'completed'
               AND i.end_date < DATE_SUB(CURDATE(), INTERVAL 14 DAY)"
             . $facultyFilter,
            $params
        );

        $supervisors = dbFetchAll(
            "SELECT DISTINCT u.user_id, u.email, u.role,
                    CONCAT(COALESCE(us.title, ''), ' ', us.full_name) AS participant_name,
                    s.faculty_id
             FROM users u
             JOIN university_supervisors us ON us.user_id = u.user_id
             JOIN supervisor_assignments sa ON sa.supervisor_id = us.supervisor_id
             JOIN internships i ON i.internship_id = sa.internship_id
             JOIN students s ON s.student_id = i.student_id
             WHERE u.role = 'supervisor' AND u.admin_scope IS NULL
               AND u.status = 'active' AND u.is_deleted = 0
               AND i.is_deleted = 0 AND i.status = 'completed'
               AND i.end_date IS NOT NULL AND i.end_date <> '0000-00-00'
               AND i.end_date < DATE_SUB(CURDATE(), INTERVAL 14 DAY)"
             . $facultyFilter,
            $params
        );

        $candidates = [];
        foreach (array_merge($students, $employers, $supervisors) as $candidate) {
            $userId = (int)$candidate['user_id'];
            $lock = getParticipantAccessLock($userId, $candidate['role']);
            if ($lock === null) {
                continue;
            }

            if (!isset($candidates[$userId])) {
                $candidate['access_lock'] = $lock;
                $candidates[$userId] = $candidate;
            }
        }

        return array_values($candidates);
    }
}
