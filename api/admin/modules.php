<?php
require_once dirname(__DIR__) . '/bootstrap.php';
require_once dirname(__DIR__) . '/middleware/verify_token.php';
require_once dirname(__DIR__, 2) . '/includes/settings_helper.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';
require_once dirname(__DIR__, 2) . '/includes/internship_start_notification.php';

$admin = requireApiUser();
if (empty($admin['is_admin'])) apiJson(['success' => false, 'message' => 'Administrator access required.'], 403);
$facultyId = ($admin['admin_scope'] ?? null) === 'faculty' ? (int)($admin['faculty_id'] ?? 0) : null;
$module = $_GET['module'] ?? 'users';
$search = trim($_GET['search'] ?? '');
$limit = 250;

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if ($module === 'users') {
        $params = [];
        $scopeSql = '';
        if ($facultyId !== null) {
            $scopeSql = " AND ((u.role IN ('admin', 'supervisor') AND u.admin_scope = 'faculty' AND u.faculty_id = ?) OR (u.role = 'student' AND EXISTS (SELECT 1 FROM students st WHERE st.user_id = u.user_id AND st.faculty_id = ?)))";
            $params = [$facultyId, $facultyId];
        }
        $idSql = '';
        $userId = (int)($_GET['id'] ?? 0);
        if ($userId > 0) {
            $idSql = ' AND u.user_id = ?';
            $params[] = $userId;
        }
        $searchSql = '';
        if ($search !== '') {
            $searchSql = " AND (u.email LIKE ? OR EXISTS (SELECT 1 FROM students sx WHERE sx.user_id = u.user_id AND (sx.full_name LIKE ? OR sx.student_number LIKE ?))";
            if ($facultyId === null) {
                $searchSql .= " OR EXISTS (SELECT 1 FROM employers ex WHERE ex.user_id = u.user_id AND (ex.company_name LIKE ? OR ex.contact_name LIKE ?))";
            }
            $searchSql .= ')';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
            if ($facultyId === null) array_push($params, $like, $like);
        }
        $rows = dbFetchAll("SELECT u.user_id, u.email, u.role, u.status, u.admin_scope, u.faculty_id, u.force_password_change, u.created_at, s.student_id, s.faculty_id AS student_faculty_id, f.faculty_name, s.full_name AS student_name, s.student_number, s.registration_number, s.course AS student_course, s.phone AS student_phone, s.email AS student_email, e.employer_id, e.company_name, e.industry, e.contact_name, e.contact_phone FROM users u LEFT JOIN students s ON s.user_id = u.user_id LEFT JOIN faculties f ON f.faculty_id = s.faculty_id LEFT JOIN employers e ON e.user_id = u.user_id WHERE u.is_deleted = 0" . $scopeSql . $idSql . $searchSql . " ORDER BY u.created_at DESC LIMIT {$limit}", $params);
        apiJson(['success' => true, 'rows' => $rows, 'can_manage_faculties' => $facultyId === null]);
    }

    if ($module === 'employers') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Employer management is available to main admins only.'], 403);
        $rows = dbFetchAll("SELECT e.employer_id, e.company_name, e.industry, e.contact_name, e.contact_email, e.contact_phone, e.website, e.address, e.consent_listed, u.status AS user_status, u.email FROM employers e JOIN users u ON e.user_id = u.user_id ORDER BY e.company_name LIMIT {$limit}");
        apiJson(['success' => true, 'rows' => $rows]);
    }

    if ($module === 'faculties') {
        $facultyFilter = $facultyId === null ? '' : ' WHERE f.faculty_id = ' . $facultyId;
        $rows = dbFetchAll("SELECT f.faculty_id, f.faculty_name, f.created_at, (SELECT COUNT(*) FROM students s WHERE s.faculty_id = f.faculty_id) AS student_count FROM faculties f" . $facultyFilter . " ORDER BY f.faculty_name");
        apiJson(['success' => true, 'rows' => $rows, 'read_only' => $facultyId !== null]);
    }

    if ($module === 'internships') {
        $params = $facultyId === null ? [] : [$facultyId];
        $filter = $facultyId === null ? 'i.is_deleted = 0' : 's.faculty_id = ? AND i.is_deleted = 0';
        if ($search !== '') {
            $filter .= ' AND (s.full_name LIKE ? OR s.student_number LIKE ? OR e.company_name LIKE ? OR i.title LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }
        $rows = dbFetchAll("SELECT i.internship_id, i.title, i.status, i.academic_year, i.start_date, i.end_date, i.location, s.full_name AS student_name, s.student_number, s.faculty_id, f.faculty_name, e.company_name FROM internships i JOIN students s ON s.student_id = i.student_id JOIN faculties f ON f.faculty_id = s.faculty_id JOIN employers e ON e.employer_id = i.employer_id WHERE {$filter} ORDER BY i.created_at DESC LIMIT {$limit}", $params);
        apiJson(['success' => true, 'rows' => $rows]);
    }

    if ($module === 'placements') {
        $params = $facultyId === null ? [] : [$facultyId];
        $filter = $facultyId === null ? '1 = 1' : 'p.faculty_id = ?';
        if ($search !== '') {
            $filter .= ' AND (s.full_name LIKE ? OR s.student_number LIKE ? OR p.company_name LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like);
        }
        $rows = dbFetchAll("SELECT p.placement_id, p.company_name, p.company_address, p.supervisor_name, p.supervisor_email, p.supervisor_phone, p.start_date, p.end_date, p.academic_year, p.status, p.admin_remarks, p.additional_notes, p.acceptance_letter, p.submitted_at, s.full_name AS student_name, s.student_number, s.faculty_id FROM internship_placements p JOIN students s ON s.student_id = p.student_id WHERE {$filter} ORDER BY p.submitted_at DESC LIMIT {$limit}", $params);
        apiJson(['success' => true, 'rows' => $rows]);
    }

    if ($module === 'opportunities') {
        $opportunityFilter = $facultyId === null
            ? ''
            : " WHERE o.status = 'open' AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())";
        $rows = dbFetchAll("SELECT o.opportunity_id, o.title, o.status, o.academic_year, o.slots_available, o.start_date, o.end_date, e.company_name FROM internship_opportunities o JOIN employers e ON e.employer_id = o.employer_id" . $opportunityFilter . " ORDER BY o.created_at DESC LIMIT {$limit}");
        apiJson(['success' => true, 'rows' => $rows]);
    }

    if ($module === 'reports') {
        $params = $facultyId === null ? [] : [$facultyId];
        $filter = $facultyId === null ? '1 = 1' : 's.faculty_id = ?';
        if ($search !== '') { $filter .= ' AND (s.full_name LIKE ? OR s.student_number LIKE ? OR r.title LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
        $rows = dbFetchAll("SELECT r.report_id, r.title, r.report_type, r.status, r.submission_date, r.admin_remarks, s.full_name AS student_name, s.student_number, s.faculty_id, i.title AS internship_title, e.company_name FROM internship_reports r JOIN students s ON s.student_id = r.student_id JOIN internships i ON i.internship_id = r.internship_id JOIN employers e ON e.employer_id = i.employer_id WHERE {$filter} ORDER BY r.submission_date DESC LIMIT {$limit}", $params);
        apiJson(['success' => true, 'rows' => $rows]);
    }

    if ($module === 'evaluations') {
        $params = $facultyId === null ? [] : [$facultyId];
        $filter = $facultyId === null ? "ev.status = 'approved'" : "s.faculty_id = ? AND (ev.status IS NULL OR ev.status <> 'draft')";
        if ($search !== '') { $filter .= ' AND (s.full_name LIKE ? OR s.student_number LIKE ? OR e.company_name LIKE ?)'; $like = '%' . $search . '%'; array_push($params, $like, $like, $like); }
        $rows = dbFetchAll("SELECT ev.evaluation_id, ev.status, ev.overall_score, ev.submitted_at, s.full_name AS student_name, s.student_number, s.faculty_id, i.title AS internship_title, e.company_name FROM evaluations ev JOIN students s ON s.student_id = ev.student_id JOIN internships i ON i.internship_id = ev.internship_id JOIN employers e ON e.employer_id = ev.employer_id WHERE {$filter} ORDER BY ev.submitted_at DESC LIMIT {$limit}", $params);
        apiJson(['success' => true, 'rows' => $rows]);
    }

    if ($module === 'university_evaluations') {
        if (!universityEvaluationTableExists()) {
            apiJson(['success' => false, 'message' => 'University supervisor evaluations are not enabled yet.'], 503);
        }
        $params = [];
        $filter = $facultyId === null
            ? "ue.status = 'approved'"
            : "ue.faculty_id = ? AND ue.status <> 'draft'";
        if ($facultyId !== null) $params[] = $facultyId;
        $status = $_GET['status'] ?? '';
        if ($facultyId !== null && in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $filter .= ' AND ue.status = ?';
            $params[] = $status;
        }
        if ($search !== '') {
            $filter .= ' AND (s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ? OR us.full_name LIKE ? OR i.title LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like, $like);
        }
        $rows = dbFetchAll(
            "SELECT ue.evaluation_id, ue.internship_id, ue.student_id, ue.supervisor_id,
                    ue.supervision_number, ue.status, ue.submitted_at, ue.review_reason,
                    ue.score_technical_learning, ue.remark_technical_learning,
                    ue.score_planning_organising, ue.remark_planning_organising,
                    ue.score_professionalism, ue.remark_professionalism,
                    ue.score_communication, ue.remark_communication,
                    ue.score_motivation_commitment, ue.remark_motivation_commitment,
                    ue.score_responsiveness_flexibility, ue.remark_responsiveness_flexibility,
                    ue.score_analysis_judgement, ue.remark_analysis_judgement,
                    ue.general_remarks,
                    (ue.score_technical_learning + ue.score_planning_organising
                     + ue.score_professionalism + ue.score_communication
                     + ue.score_motivation_commitment + ue.score_responsiveness_flexibility
                     + ue.score_analysis_judgement) AS overall_score,
                    s.full_name AS student_name, s.student_number, s.registration_number,
                    i.title AS internship_title, e.company_name,
                    us.full_name AS supervisor_name
             FROM university_supervisor_evaluations ue
             JOIN students s ON s.student_id = ue.student_id
             JOIN internships i ON i.internship_id = ue.internship_id
             JOIN employers e ON e.employer_id = i.employer_id
             JOIN university_supervisors us ON us.supervisor_id = ue.supervisor_id
             WHERE {$filter}
             ORDER BY ue.submitted_at DESC
             LIMIT {$limit}",
            $params
        );
        apiJson(['success' => true, 'rows' => $rows, 'read_only' => $facultyId === null]);
    }

    if ($module === 'marks_register') {
        if (!universityEvaluationTableExists()) {
            apiJson(['success' => false, 'message' => 'University supervisor evaluations are not enabled yet.'], 503);
        }
        apiJson([
            'success' => true,
            'rows' => getUniversityEvaluationMarksRegisterRows($facultyId, null, $search, $limit),
            'read_only' => true,
        ]);
    }

    if ($module === 'supervisors') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Supervisor management is available to main admins only.'], 403);
        $supervisorParams = [];
        $supervisorFilter = 'u.is_deleted = 0';
        if ($facultyId !== null) {
            $supervisorFilter .= ' AND us.faculty_id = ?';
            $supervisorParams[] = $facultyId;
        }
        $rows = dbFetchAll("SELECT us.supervisor_id, us.full_name, us.email, us.staff_id, us.department, us.status, us.faculty_id, f.faculty_name FROM university_supervisors us JOIN users u ON u.user_id = us.user_id LEFT JOIN faculties f ON f.faculty_id = us.faculty_id WHERE {$supervisorFilter} ORDER BY us.full_name LIMIT {$limit}", $supervisorParams);
        apiJson(['success' => true, 'rows' => $rows]);
    }

    if ($module === 'analytics') {
        $requestedFaculty = $facultyId === null && isset($_GET['faculty']) && ctype_digit((string)$_GET['faculty']) && (int)$_GET['faculty'] > 0
            ? (int)$_GET['faculty']
            : null;
        $facultyFilter = $facultyId ?? $requestedFaculty;
        $yearFilter = isset($_GET['year']) && ctype_digit((string)$_GET['year'])
            ? (int)$_GET['year']
            : (int)date('Y');
        if ($yearFilter < 2000 || $yearFilter > 2100) $yearFilter = (int)date('Y');
        $facultyWhere = $facultyFilter === null ? '' : ' AND s.faculty_id = ?';
        $facultyParams = $facultyFilter === null ? [] : [$facultyFilter];

        $totalEmployers = $facultyFilter === null
            ? dbFetchValue('SELECT COUNT(*) FROM employers')
            : dbFetchValue(
                'SELECT COUNT(DISTINCT e.employer_id) FROM employers e JOIN internships i ON e.employer_id = i.employer_id AND i.is_deleted = 0 JOIN students s ON i.student_id = s.student_id WHERE s.faculty_id = ?',
                [$facultyFilter]
            );
        $stats = [
            'total_students' => (int)dbFetchValue('SELECT COUNT(*) FROM students s WHERE 1 = 1' . $facultyWhere, $facultyParams),
            'total_employers' => (int)$totalEmployers,
            'total_internships' => (int)dbFetchValue('SELECT COUNT(*) FROM internships i JOIN students s ON i.student_id = s.student_id WHERE i.is_deleted = 0' . $facultyWhere, $facultyParams),
            'total_evaluations' => (int)dbFetchValue('SELECT COUNT(*) FROM evaluations e JOIN students s ON e.student_id = s.student_id WHERE (e.status IS NULL OR e.status <> \'draft\')' . $facultyWhere, $facultyParams),
            'total_reports' => (int)dbFetchValue('SELECT COUNT(*) FROM internship_reports r JOIN students s ON r.student_id = s.student_id WHERE 1 = 1' . $facultyWhere, $facultyParams),
        ];
        $statusStats = [
            'internships' => dbFetchAll('SELECT i.status, COUNT(*) AS count FROM internships i JOIN students s ON i.student_id = s.student_id WHERE i.is_deleted = 0' . $facultyWhere . ' GROUP BY i.status', $facultyParams),
            'evaluations' => dbFetchAll('SELECT e.status, COUNT(*) AS count FROM evaluations e JOIN students s ON e.student_id = s.student_id WHERE (e.status IS NULL OR e.status <> \'draft\')' . $facultyWhere . ' GROUP BY e.status', $facultyParams),
            'reports' => dbFetchAll('SELECT r.status, COUNT(*) AS count FROM internship_reports r JOIN students s ON r.student_id = s.student_id WHERE 1 = 1' . $facultyWhere . ' GROUP BY r.status', $facultyParams),
        ];

        $yearlyData = [];
        for ($month = 1; $month <= 12; $month++) {
            $yearlyData[] = [
                'month' => date('M', mktime(0, 0, 0, $month, 1, $yearFilter)),
                'internships' => (int)dbFetchValue('SELECT COUNT(*) FROM internships i JOIN students s ON i.student_id = s.student_id WHERE YEAR(i.created_at) = ? AND MONTH(i.created_at) = ? AND i.is_deleted = 0' . $facultyWhere, array_merge([$yearFilter, $month], $facultyParams)),
                'students' => (int)dbFetchValue('SELECT COUNT(*) FROM students s WHERE YEAR(s.created_at) = ? AND MONTH(s.created_at) = ?' . $facultyWhere, array_merge([$yearFilter, $month], $facultyParams)),
                'evaluations' => (int)dbFetchValue('SELECT COUNT(*) FROM evaluations e JOIN students s ON e.student_id = s.student_id WHERE YEAR(e.submitted_at) = ? AND MONTH(e.submitted_at) = ? AND (e.status IS NULL OR e.status <> \'draft\')' . $facultyWhere, array_merge([$yearFilter, $month], $facultyParams)),
            ];
        }

        $facultyStats = $facultyFilter === null
            ? dbFetchAll("SELECT f.faculty_name, COUNT(DISTINCT s.student_id) AS student_count, COUNT(DISTINCT i.internship_id) AS internship_count, COUNT(DISTINCT e.evaluation_id) AS evaluation_count, AVG(e.overall_score) AS avg_score FROM faculties f LEFT JOIN students s ON f.faculty_id = s.faculty_id LEFT JOIN internships i ON s.student_id = i.student_id AND i.is_deleted = 0 LEFT JOIN evaluations e ON s.student_id = e.student_id AND (e.status IS NULL OR e.status <> 'draft') GROUP BY f.faculty_id ORDER BY student_count DESC")
            : [];
        $topEmployersSql = "SELECT e.company_name, COUNT(DISTINCT i.internship_id) AS internship_count, COUNT(DISTINCT i.student_id) AS student_count, AVG(ev.overall_score) AS avg_score FROM employers e JOIN internships i ON e.employer_id = i.employer_id AND i.is_deleted = 0 JOIN students s ON i.student_id = s.student_id LEFT JOIN evaluations ev ON i.internship_id = ev.internship_id AND ev.status = 'approved'";
        $topEmployers = $facultyFilter === null
            ? dbFetchAll($topEmployersSql . ' GROUP BY e.employer_id ORDER BY internship_count DESC LIMIT 10')
            : dbFetchAll($topEmployersSql . ' WHERE s.faculty_id = ? GROUP BY e.employer_id ORDER BY internship_count DESC LIMIT 10', [$facultyFilter]);
        $topStudents = dbFetchAll("SELECT s.full_name, s.student_number, s.course, AVG(e.overall_score) AS avg_score, COUNT(e.evaluation_id) AS evaluation_count FROM students s JOIN evaluations e ON s.student_id = e.student_id WHERE e.status = 'approved'" . $facultyWhere . ' GROUP BY s.student_id ORDER BY avg_score DESC LIMIT 10', $facultyParams);
        $industrySql = 'SELECT e.industry, COUNT(DISTINCT e.employer_id) AS count FROM employers e';
        $industryStats = $facultyFilter === null
            ? dbFetchAll($industrySql . ' WHERE e.consent_listed = 1 GROUP BY e.industry ORDER BY count DESC LIMIT 10')
            : dbFetchAll($industrySql . ' JOIN internships i ON e.employer_id = i.employer_id AND i.is_deleted = 0 JOIN students s ON i.student_id = s.student_id WHERE e.consent_listed = 1 AND s.faculty_id = ? GROUP BY e.industry ORDER BY count DESC LIMIT 10', [$facultyFilter]);
        $academicYears = dbFetchAll('SELECT i.academic_year, COUNT(*) AS count FROM internships i JOIN students s ON i.student_id = s.student_id WHERE i.is_deleted = 0' . $facultyWhere . ' GROUP BY i.academic_year ORDER BY i.academic_year DESC', $facultyParams);
        $availableYears = $facultyFilter === null
            ? dbFetchAll('SELECT DISTINCT year FROM (SELECT YEAR(created_at) AS year FROM internships UNION SELECT YEAR(created_at) AS year FROM students) AS combined ORDER BY year DESC')
            : dbFetchAll('SELECT DISTINCT year FROM (SELECT YEAR(i.created_at) AS year FROM internships i JOIN students s ON i.student_id = s.student_id WHERE s.faculty_id = ? UNION SELECT YEAR(s.created_at) AS year FROM students s WHERE s.faculty_id = ?) AS combined ORDER BY year DESC', [$facultyFilter, $facultyFilter]);
        $faculties = $facultyId === null
            ? dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name')
            : [];

        apiJson([
            'success' => true,
            'stats' => $stats,
            'status_stats' => $statusStats,
            'yearly_data' => $yearlyData,
            'faculty_stats' => $facultyStats,
            'top_employers' => $topEmployers,
            'top_students' => $topStudents,
            'industry_stats' => $industryStats,
            'academic_years' => $academicYears,
            'available_years' => array_map(static function ($row) { return (int)$row['year']; }, $availableYears),
            'faculties' => $faculties,
            'selected_year' => $yearFilter,
            'selected_faculty' => $facultyFilter,
        ]);
    }

    if ($module === 'profile') {
        $profile = dbFetchOne('SELECT user_id, email, full_name, role, admin_scope, faculty_id, profile_photo, created_at FROM users WHERE user_id = ? AND is_deleted = 0', [(int)$admin['sub']]);
        apiJson(['success' => true, 'profile' => $profile]);
    }

    if ($module === 'settings') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Site settings are available to main admins only.'], 403);
        apiJson(['success' => true, 'settings' => getSiteSettings(true)]);
    }

    if ($module === 'audit') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Audit logs are available to main admins only.'], 403);
        $rows = dbFetchAll("SELECT al.log_id, al.action, al.entity_type, al.entity_id, al.details, al.created_at, u.email AS actor_email, u.role AS actor_role FROM audit_logs al LEFT JOIN users u ON u.user_id = al.actor_id ORDER BY al.created_at DESC LIMIT {$limit}");
        apiJson(['success' => true, 'rows' => $rows]);
    }

    apiJson(['success' => false, 'message' => 'Unknown admin module.'], 404);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') apiJson(['success' => false, 'message' => 'GET or POST is required.'], 405);
$body = apiRequestBody();
$action = $body['action'] ?? '';
$id = (int)($body['id'] ?? 0);

try {
    if ($action === 'review_university_evaluation') {
        if ($facultyId === null) apiJson(['success' => false, 'message' => 'Only faculty administrators can review university supervisor evaluations.'], 403);
        if (!universityEvaluationTableExists()) apiJson(['success' => false, 'message' => 'University supervisor evaluations are not enabled yet.'], 503);
        $decision = $body['decision'] ?? '';
        $reason = trim((string)($body['reason'] ?? ''));
        if (!in_array($decision, ['approved', 'rejected'], true) || ($decision === 'rejected' && $reason === '') || mb_strlen($reason) > 3000) {
            apiJson(['success' => false, 'message' => 'Choose a valid decision and include rejection feedback of up to 3,000 characters.'], 422);
        }
        $evaluation = dbFetchOne(
            'SELECT evaluation_id, faculty_id FROM university_supervisor_evaluations WHERE evaluation_id = ?',
            [$id]
        );
        if (!$evaluation || (int)$evaluation['faculty_id'] !== $facultyId) {
            apiJson(['success' => false, 'message' => 'Evaluation not found or outside your faculty scope.'], 404);
        }
        db()->beginTransaction();
        $updated = dbExecute(
            "UPDATE university_supervisor_evaluations
             SET status = ?, reviewed_by = ?, reviewed_at = ?, review_reason = ?
             WHERE evaluation_id = ? AND faculty_id = ? AND status = 'pending'",
            [$decision, (int)$admin['sub'], date('Y-m-d H:i:s'), $decision === 'rejected' ? $reason : null, $id, $facultyId]
        );
        if ($updated->rowCount() !== 1) {
            db()->rollBack();
            apiJson(['success' => false, 'message' => 'Only pending evaluations can be reviewed.'], 422);
        }
        logAction(
            (int)$admin['sub'],
            $decision . '_university_supervisor_evaluation',
            'university_supervisor_evaluation',
            $id,
            ucfirst($decision) . ' university supervisor evaluation'
        );
        db()->commit();
        apiJson(['success' => true, 'message' => $decision === 'approved' ? 'Evaluation approved.' : 'Evaluation returned to the supervisor with your feedback.']);
    }

    if ($action === 'set_user_status') {
        $status = $body['status'] ?? '';
        if (!in_array($status, ['active', 'disabled'], true)) apiJson(['success' => false, 'message' => 'Invalid user status.'], 422);
        $user = dbFetchOne('SELECT user_id, role, admin_scope, faculty_id FROM users WHERE user_id = ? AND is_deleted = 0', [$id]);
        if (!$user) apiJson(['success' => false, 'message' => 'User not found.'], 404);
        if ($status === 'disabled' && $id === (int)$admin['sub']) apiJson(['success' => false, 'message' => 'You cannot disable your own account.'], 422);
        if ($status === 'disabled' && $user['role'] === 'admin' && $user['admin_scope'] === 'main') {
            $remainingMainAdmins = (int)dbFetchValue("SELECT COUNT(*) FROM users WHERE role = 'admin' AND admin_scope = 'main' AND is_deleted = 0 AND status = 'active' AND user_id != ?", [$id]);
            if ($remainingMainAdmins < 1) apiJson(['success' => false, 'message' => 'Cannot disable the last active main administrator.'], 422);
        }
        if ($facultyId !== null) {
            $inScope = ($user['role'] === 'admin' && $user['admin_scope'] === 'faculty' && (int)$user['faculty_id'] === $facultyId)
                || ($user['role'] === 'student' && dbFetchOne('SELECT student_id FROM students WHERE user_id = ? AND faculty_id = ?', [$id, $facultyId]));
            if (!$inScope) apiJson(['success' => false, 'message' => 'User is outside your faculty scope.'], 403);
        }
        dbUpdate('users', ['status' => $status], 'user_id = ?', [$id]);
        logAction((int)$admin['sub'], 'changed_user_status', 'user', $id, 'Set user status to ' . $status);
        apiJson(['success' => true, 'message' => 'User status updated.']);
    }

    if ($action === 'update_user') {
        $target = dbFetchOne('SELECT user_id, role, admin_scope, faculty_id FROM users WHERE user_id = ? AND is_deleted = 0', [$id]);
        if (!$target) apiJson(['success' => false, 'message' => 'User not found.'], 404);
        if ($facultyId !== null) {
            $inScope = ($target['role'] === 'admin' && $target['admin_scope'] === 'faculty' && (int)$target['faculty_id'] === $facultyId)
                || ($target['role'] === 'student' && dbFetchOne('SELECT student_id FROM students WHERE user_id = ? AND faculty_id = ?', [$id, $facultyId]));
            if (!$inScope) apiJson(['success' => false, 'message' => 'User is outside your faculty scope.'], 403);
        }
        $email = strtolower(trim($body['email'] ?? ''));
        if (!validateEmail($email)) apiJson(['success' => false, 'message' => 'A valid email is required.'], 422);
        $duplicate = getUserByEmail($email);
        if ($duplicate && (int)$duplicate['user_id'] !== $id) apiJson(['success' => false, 'message' => 'That email is already in use.'], 422);
        $student = null;
        $studentChanges = null;
        $newFacultyName = null;
        if ($target['role'] === 'student') {
            $student = dbFetchOne('SELECT student_id, faculty_id FROM students WHERE user_id = ?', [$id]);
            $studentFaculty = (int)($body['faculty_id'] ?? ($student['faculty_id'] ?? 0));
            $facultyName = trim((string)($body['faculty_name'] ?? ''));
            if ($facultyId !== null) {
                if ($facultyName !== '') apiJson(['success' => false, 'message' => 'Faculty admins cannot create faculties.'], 403);
                $studentFaculty = $facultyId;
            } elseif ($facultyName !== '') {
                if (mb_strlen($facultyName) < 3 || mb_strlen($facultyName) > 120) apiJson(['success' => false, 'message' => 'Faculty name must be between 3 and 120 characters.'], 422);
                $existingFaculty = dbFetchOne('SELECT faculty_id FROM faculties WHERE LOWER(faculty_name) = LOWER(?) LIMIT 1', [$facultyName]);
                if ($existingFaculty) $studentFaculty = (int)$existingFaculty['faculty_id'];
                else { $studentFaculty = 0; $newFacultyName = $facultyName; }
            }
            $fullName = trim($body['full_name'] ?? '');
            $course = trim($body['course'] ?? '');
            $phone = trim($body['phone'] ?? '');
            $facultyExists = $newFacultyName !== null || ($studentFaculty > 0 && dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$studentFaculty]));
            if (!$student || $fullName === '' || $course === '' || !validatePhone($phone) || !$facultyExists) apiJson(['success' => false, 'message' => 'Complete the student name, course, phone, and faculty.'], 422);
            $studentChanges = ['full_name' => $fullName, 'email' => $email, 'course' => $course, 'phone' => $phone, 'faculty_id' => $studentFaculty];
        }
        db()->beginTransaction();
        dbUpdate('users', ['email' => $email], 'user_id = ?', [$id]);
        if ($target['role'] === 'student') {
            if ($newFacultyName !== null) {
                $existingFaculty = dbFetchOne('SELECT faculty_id FROM faculties WHERE LOWER(faculty_name) = LOWER(?) LIMIT 1', [$newFacultyName]);
                $studentChanges['faculty_id'] = $existingFaculty
                    ? (int)$existingFaculty['faculty_id']
                    : (int)dbInsert('faculties', ['faculty_name' => $newFacultyName, 'created_at' => date('Y-m-d H:i:s')]);
            }
            dbUpdate('students', $studentChanges, 'student_id = ?', [(int)$student['student_id']]);
        } elseif ($target['role'] === 'employer') {
            $employer = dbFetchOne('SELECT employer_id FROM employers WHERE user_id = ?', [$id]);
            if ($employer) {
                $contactName = trim($body['contact_name'] ?? '');
                if ($contactName !== '') dbUpdate('employers', ['contact_email' => $email, 'contact_name' => $contactName], 'employer_id = ?', [(int)$employer['employer_id']]);
                else dbUpdate('employers', ['contact_email' => $email], 'employer_id = ?', [(int)$employer['employer_id']]);
            }
        }
        logAction((int)$admin['sub'], 'updated_user', 'user', $id, 'Updated account details from mobile admin');
        db()->commit();
        apiJson(['success' => true, 'message' => 'User details updated.']);
    }

    if ($action === 'soft_delete_user') {
        $target = dbFetchOne('SELECT user_id, role, admin_scope, faculty_id FROM users WHERE user_id = ? AND is_deleted = 0', [$id]);
        if (!$target || $id === (int)$admin['sub']) apiJson(['success' => false, 'message' => 'User cannot be deleted.'], 422);
        if ($target['role'] === 'admin' && $target['admin_scope'] === 'main') {
            $remainingMainAdmins = (int)dbFetchValue("SELECT COUNT(*) FROM users WHERE role = 'admin' AND admin_scope = 'main' AND is_deleted = 0 AND user_id != ?", [$id]);
            if ($remainingMainAdmins < 1) apiJson(['success' => false, 'message' => 'Cannot delete the last main administrator.'], 422);
        }
        if ($facultyId !== null) {
            $inScope = ($target['role'] === 'admin' && $target['admin_scope'] === 'faculty' && (int)$target['faculty_id'] === $facultyId)
                || ($target['role'] === 'student' && dbFetchOne('SELECT student_id FROM students WHERE user_id = ? AND faculty_id = ?', [$id, $facultyId]));
            if (!$inScope) apiJson(['success' => false, 'message' => 'User is outside your faculty scope.'], 403);
        }
        dbUpdate('users', ['is_deleted' => 1, 'deleted_at' => date('Y-m-d H:i:s'), 'status' => 'disabled'], 'user_id = ?', [$id]);
        logAction((int)$admin['sub'], 'deleted_user', 'user', $id, 'Soft-deleted user from mobile admin');
        apiJson(['success' => true, 'message' => 'User soft-deleted.']);
    }

    if ($action === 'set_opportunity_status') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Only main admins can manage internship opportunities.'], 403);
        $status = $body['status'] ?? '';
        if (!in_array($status, ['open', 'closed'], true)) apiJson(['success' => false, 'message' => 'Invalid opportunity status.'], 422);
        if (!dbFetchOne('SELECT opportunity_id FROM internship_opportunities WHERE opportunity_id = ?', [$id])) apiJson(['success' => false, 'message' => 'Opportunity not found.'], 404);
        dbUpdate('internship_opportunities', ['status' => $status], 'opportunity_id = ?', [$id]);
        logAction((int)$admin['sub'], 'changed_opportunity_status', 'opportunity', $id, 'Set opportunity status to ' . $status);
        apiJson(['success' => true, 'message' => 'Opportunity status updated.']);
    }

    if ($action === 'advance_internship') {
        $targetStatus = $body['status'] ?? '';
        $internship = dbFetchOne(
            'SELECT i.internship_id, i.status, i.student_id, i.is_deleted, i.title,
                    s.user_id AS student_user_id, s.full_name AS student_name, s.faculty_id,
                    u.email AS student_email, e.company_name
             FROM internships i
             JOIN students s ON s.student_id = i.student_id
             JOIN users u ON u.user_id = s.user_id
             JOIN employers e ON e.employer_id = i.employer_id
             WHERE i.internship_id = ?',
            [$id]
        );
        if (!$internship || (int)$internship['is_deleted'] === 1) apiJson(['success' => false, 'message' => 'Internship not found.'], 404);
        if ($facultyId !== null && (int)$internship['faculty_id'] !== $facultyId) apiJson(['success' => false, 'message' => 'Internship is outside your faculty scope.'], 403);
        $next = ['pending' => 'in_progress', 'in_progress' => 'completed'];
        if (($next[$internship['status']] ?? null) !== $targetStatus) apiJson(['success' => false, 'message' => 'Only pending to in progress and in progress to completed transitions are allowed.'], 422);
        db()->beginTransaction();
        dbUpdate('internships', ['status' => $targetStatus], 'internship_id = ?', [$id]);
        if (dbFetchValue("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'internship_status_log'")) dbInsert('internship_status_log', ['internship_id' => $id, 'old_status' => $internship['status'], 'new_status' => $targetStatus, 'changed_by' => (int)$admin['sub'], 'changed_at' => date('Y-m-d H:i:s')]);
        logAction((int)$admin['sub'], 'changed_internship_status', 'internship', $id, 'Changed status to ' . $targetStatus);
        db()->commit();
        $message = 'Internship status updated.';
        $notificationDelivery = null;
        if ($targetStatus === 'in_progress') {
            $notificationDelivery = notifyStudentInternshipStarted(
                $id,
                (int)$internship['student_user_id'],
                (string)$internship['student_email'],
                (string)$internship['student_name'],
                (string)$internship['title'],
                (string)$internship['company_name']
            );
            if ($notificationDelivery['dashboard'] && $notificationDelivery['email_queued']) {
                $message .= ' The student was notified on the dashboard and an email was queued.';
            } else {
                $message .= ' One or more student notifications could not be sent; check the application logs.';
            }
        } elseif (function_exists('notifyInternshipStatusChanged')) {
            notifyInternshipStatusChanged($id, (int)$internship['student_id'], $internship['status'], $targetStatus);
        }
        apiJson([
            'success' => true,
            'message' => $message,
            'notifications' => $notificationDelivery,
        ]);
    }

    if ($action === 'mark_report_reviewed') {
        $report = dbFetchOne('SELECT r.report_id, s.faculty_id FROM internship_reports r JOIN students s ON s.student_id = r.student_id WHERE r.report_id = ?', [$id]);
        if (!$report || ($facultyId !== null && (int)$report['faculty_id'] !== $facultyId)) apiJson(['success' => false, 'message' => 'Report not found or outside your scope.'], 404);
        $result = dbUpdate('internship_reports', ['status' => 'reviewed', 'admin_remarks' => trim($body['remarks'] ?? '') ?: null], 'report_id = ? AND status = ?', [$id, 'submitted']);
        if (!$result) apiJson(['success' => false, 'message' => 'Only submitted reports can be marked reviewed.'], 422);
        logAction((int)$admin['sub'], 'reviewed_report', 'report', $id, trim($body['remarks'] ?? '') ?: 'Marked reviewed from mobile admin');
        apiJson(['success' => true, 'message' => 'Report marked reviewed.']);
    }

    if ($action === 'review_placement') {
        $decision = $body['decision'] ?? '';
        $remarks = trim($body['remarks'] ?? '');
        if (!in_array($decision, ['approved', 'rejected'], true) || ($decision === 'rejected' && $remarks === '') || mb_strlen($remarks) > 2000) apiJson(['success' => false, 'message' => 'Select a valid decision and include rejection remarks (up to 2000 characters).'], 422);
        $placement = dbFetchOne('SELECT p.placement_id, p.student_id, p.status, p.faculty_id, s.full_name, s.student_number FROM internship_placements p JOIN students s ON s.student_id = p.student_id WHERE p.placement_id = ?', [$id]);
        if (!$placement || ($facultyId !== null && (int)$placement['faculty_id'] !== $facultyId)) apiJson(['success' => false, 'message' => 'Placement is outside your faculty scope.'], 404);
        if ($placement['status'] !== 'pending') apiJson(['success' => false, 'message' => 'Only pending placements can be reviewed.'], 422);
        db()->beginTransaction();
        dbFetchOne('SELECT student_id FROM students WHERE student_id = ? FOR UPDATE', [(int)$placement['student_id']]);
        dbUpdate('internship_placements', ['status' => $decision, 'admin_remarks' => $remarks ?: null, 'reviewed_by' => (int)$admin['sub'], 'reviewed_at' => date('Y-m-d H:i:s')], 'placement_id = ? AND status = ?', [$id, 'pending']);
        logAction((int)$admin['sub'], $decision . '_placement', 'placement', $id, 'Reviewed placement for ' . $placement['full_name'] . ($remarks ? ': ' . $remarks : ''));
        db()->commit();
        if (function_exists('notifyPlacementReviewed')) notifyPlacementReviewed($id, (int)$placement['student_id'], $decision, $decision === 'rejected' ? $remarks : null);
        apiJson(['success' => true, 'message' => 'Placement reviewed and student notified.']);
    }

    if ($action === 'update_employer') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Only main admins can edit employers.'], 403);
        $employer = dbFetchOne('SELECT employer_id, user_id FROM employers WHERE employer_id = ?', [$id]);
        if (!$employer) apiJson(['success' => false, 'message' => 'Employer not found.'], 404);
        $update = [];
        foreach (['company_name', 'industry', 'contact_name', 'contact_phone', 'website', 'address'] as $field) if (array_key_exists($field, $body)) $update[$field] = trim((string)$body[$field]);
        if (!$update || (isset($update['company_name']) && $update['company_name'] === '')) apiJson(['success' => false, 'message' => 'Company name is required.'], 422);
        if (!empty($body['email'])) {
            $email = trim($body['email']);
            if (!validateEmail($email)) apiJson(['success' => false, 'message' => 'Invalid account email.'], 422);
            $existing = getUserByEmail($email);
            if ($existing && (int)$existing['user_id'] !== (int)$employer['user_id']) apiJson(['success' => false, 'message' => 'That email is already in use.'], 422);
            db()->beginTransaction();
            dbUpdate('users', ['email' => $email], 'user_id = ?', [(int)$employer['user_id']]);
            dbUpdate('employers', ['contact_email' => $email], 'employer_id = ?', [$id]);
        }
        dbUpdate('employers', $update, 'employer_id = ?', [$id]);
        if (!empty($body['email']) && db()->getConnection()->inTransaction()) db()->commit();
        logAction((int)$admin['sub'], 'updated_employer', 'employer', $id, 'Updated employer details from mobile admin');
        apiJson(['success' => true, 'message' => 'Employer updated.']);
    }

    if ($action === 'update_faculty') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Only main admins can manage faculties.'], 403);
        $name = trim($body['faculty_name'] ?? '');
        if ($id <= 0 || mb_strlen($name) < 3) apiJson(['success' => false, 'message' => 'Faculty name must be at least 3 characters.'], 422);
        dbUpdate('faculties', ['faculty_name' => $name], 'faculty_id = ?', [$id]);
        logAction((int)$admin['sub'], 'updated_faculty', 'faculty', $id, 'Updated faculty name');
        apiJson(['success' => true, 'message' => 'Faculty updated.']);
    }

    if ($action === 'delete_supervisor') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Only main admins can manage university supervisors.'], 403);
        $supervisor = dbFetchOne(
            'SELECT us.supervisor_id, us.user_id, us.faculty_id, us.full_name, us.email, us.title
             FROM university_supervisors us JOIN users u ON u.user_id = us.user_id
             WHERE us.supervisor_id = ? AND u.is_deleted = 0',
            [$id]
        );
        if (!$supervisor) apiJson(['success' => false, 'message' => 'Supervisor not found.'], 404);
        if ($facultyId !== null && (int)$supervisor['faculty_id'] !== $facultyId) apiJson(['success' => false, 'message' => 'Supervisor is outside your faculty scope.'], 403);
        try {
            permanentlyDeleteSupervisor($id, (int)$admin['sub']);
        } catch (RuntimeException $error) {
            apiJson(['success' => false, 'message' => $error->getMessage()], 409);
        }
        apiJson(['success' => true, 'message' => 'Supervisor and related supervision history were permanently deleted.']);
    }

    if ($action === 'set_supervisor_status') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Only main admins can manage university supervisors.'], 403);
        $status = $body['status'] ?? '';
        if (!in_array($status, ['active', 'inactive'], true)) apiJson(['success' => false, 'message' => 'Invalid supervisor status.'], 422);
        $supervisor = dbFetchOne('SELECT supervisor_id FROM university_supervisors WHERE supervisor_id = ?', [$id]);
        if (!$supervisor) apiJson(['success' => false, 'message' => 'Supervisor not found.'], 404);
        dbUpdate('university_supervisors', ['status' => $status], 'supervisor_id = ?', [$id]);
        logAction((int)$admin['sub'], 'changed_supervisor_status', 'supervisor', $id, 'Set supervisor status to ' . $status);
        apiJson(['success' => true, 'message' => 'Supervisor status updated.']);
    }

    if ($action === 'upload_logo') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Site settings are for main admins only.'], 403);
        if (!isset($_FILES['site_logo'])) apiJson(['success' => false, 'message' => 'Select a logo image.'], 422);
        $result = uploadSiteLogo($_FILES['site_logo'], (int)$admin['sub']);
        if (empty($result['success'])) apiJson(['success' => false, 'message' => $result['message']], 422);
        apiJson(['success' => true, 'message' => $result['message']]);
    }

    if ($action === 'delete_logo') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Site settings are for main admins only.'], 403);
        if (!deleteSiteLogo((int)$admin['sub'])) apiJson(['success' => false, 'message' => 'Custom logo could not be removed.'], 422);
        apiJson(['success' => true, 'message' => 'Custom logo removed.']);
    }

    if ($action === 'update_settings' || $action === 'reset_settings') {
        if ($facultyId !== null) apiJson(['success' => false, 'message' => 'Site settings are for main admins only.'], 403);
        $ok = $action === 'reset_settings' ? resetSiteSettings((int)$admin['sub']) : (mb_strlen(trim($body['site_name'] ?? '')) >= 3 && updateSiteSettings(['site_name' => trim($body['site_name']), 'site_motto' => trim($body['site_motto'] ?? '')], (int)$admin['sub']));
        if (!$ok) apiJson(['success' => false, 'message' => 'Settings could not be saved.'], 422);
        apiJson(['success' => true, 'message' => $action === 'reset_settings' ? 'Settings reset to defaults.' : 'Settings updated.']);
    }

    if ($action === 'update_profile') {
        $name = trim($body['full_name'] ?? '');
        if (mb_strlen($name) < 2 || mb_strlen($name) > 150) apiJson(['success' => false, 'message' => 'Name must be between 2 and 150 characters.'], 422);
        dbUpdate('users', ['full_name' => $name], 'user_id = ?', [(int)$admin['sub']]);
        logAction((int)$admin['sub'], 'updated_profile', 'user', (int)$admin['sub'], 'Updated admin profile from mobile');
        apiJson(['success' => true, 'message' => 'Profile updated.']);
    }

    if ($action === 'upload_profile_photo') {
        if (!isset($_FILES['profile_photo']) || $_FILES['profile_photo']['error'] !== UPLOAD_ERR_OK) apiJson(['success' => false, 'message' => 'Select a profile image.'], 422);
        $file = $_FILES['profile_photo'];
        if ($file['size'] > MAX_FILE_SIZE) apiJson(['success' => false, 'message' => 'Profile photo exceeds 5 MB.'], 422);
        $image = @getimagesize($file['tmp_name']);
        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/webp' => 'webp'];
        if (!$image || !isset($extensions[$image['mime']])) apiJson(['success' => false, 'message' => 'Only JPG, PNG, GIF, and WEBP images are allowed.'], 422);
        $filename = 'avatar_admin_' . (int)$admin['sub'] . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extensions[$image['mime']];
        $path = AVATAR_UPLOAD_PATH . '/' . $filename;
        if (!is_dir(AVATAR_UPLOAD_PATH)) mkdir(AVATAR_UPLOAD_PATH, 0755, true);
        if (!move_uploaded_file($file['tmp_name'], $path)) apiJson(['success' => false, 'message' => 'Could not save profile photo.'], 500);
        $old = dbFetchValue('SELECT profile_photo FROM users WHERE user_id = ?', [(int)$admin['sub']]);
        dbUpdate('users', ['profile_photo' => $filename], 'user_id = ?', [(int)$admin['sub']]);
        if ($old) { $oldPath = AVATAR_UPLOAD_PATH . '/' . basename((string)$old); if (is_file($oldPath)) @unlink($oldPath); }
        logAction((int)$admin['sub'], 'uploaded_profile_photo', 'user', (int)$admin['sub'], 'Updated admin profile photo from mobile');
        apiJson(['success' => true, 'message' => 'Profile photo updated.', 'profile_photo' => $filename]);
    }

    if ($action === 'delete_profile_photo') {
        $old = dbFetchValue('SELECT profile_photo FROM users WHERE user_id = ?', [(int)$admin['sub']]);
        if ($old) {
            dbUpdate('users', ['profile_photo' => null], 'user_id = ?', [(int)$admin['sub']]);
            $oldPath = AVATAR_UPLOAD_PATH . '/' . basename((string)$old);
            if (is_file($oldPath)) @unlink($oldPath);
            logAction((int)$admin['sub'], 'deleted_profile_photo', 'user', (int)$admin['sub'], 'Removed admin profile photo from mobile');
        }
        apiJson(['success' => true, 'message' => 'Profile photo removed.']);
    }

    apiJson(['success' => false, 'message' => 'Unknown admin module action.'], 422);
} catch (Throwable $error) {
    if (db()->getConnection()->inTransaction()) db()->rollBack();
    error_log('Admin modules API failure: ' . $error->getMessage());
    apiJson(['success' => false, 'message' => 'Admin action could not be completed.'], 500);
}