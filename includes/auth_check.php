<?php
// includes/auth_check.php - Authentication and authorization checker
// Include this at the top of every protected page

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// ============================================
// SESSION START (safe, won't double-start)
// ============================================
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ============================================
// CHECK IF USER IS LOGGED IN
// ============================================
if (!function_exists('isLoggedIn')) {
    function isLoggedIn() {
        return isset($_SESSION['user_id']) &&
               isset($_SESSION['role']) &&
               !empty($_SESSION['user_id']);
    }
}

// ============================================
// CHECK IF USER IS ACTIVE
// ============================================
if (!function_exists('isUserActive')) {
    function isUserActive($userId) {
        try {
            $u = dbFetchOne(
                "SELECT status FROM users WHERE user_id = ? AND is_deleted = 0",
                [$userId]
            );
            return $u && $u['status'] === 'active';
        } catch (Exception $e) {
            error_log("Error checking user status: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// CHECK SESSION VALIDITY
// ============================================
if (!function_exists('validateSession')) {
    function validateSession() {
        if (!isLoggedIn()) {
            return false;
        }

        if (!isUserActive($_SESSION['user_id'])) {
            session_unset();
            session_destroy();
            return false;
        }

        if (isset($_SESSION['last_activity']) &&
            (time() - $_SESSION['last_activity'] > SESSION_TIMEOUT)) {
            session_unset();
            session_destroy();
            return false;
        }

        $_SESSION['last_activity'] = time();
        return true;
    }
}

// ============================================
// REQUIRE LOGIN
// ============================================
if (!function_exists('requireLogin')) {
    function requireLogin() {
        if (!validateSession()) {
            $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
            setFlash('warning', 'Please login to access this page.');
            redirect(BASE_URL . '/auth/login.php');
            exit;
        }
    }
}

// ============================================
// REQUIRE ROLE
// ============================================
if (!function_exists('requireRole')) {
    function requireRole($role) {
        requireLogin();

        if ($_SESSION['role'] !== $role) {
            error_log("Unauthorized access: User {$_SESSION['user_id']} attempted to access " .
                      $_SERVER['REQUEST_URI'] . " with role {$_SESSION['role']} (required: $role)");

            setFlash('error', 'You do not have permission to access this page.');

            $dashboardMap = [
                'admin'      => BASE_URL . '/admin/dashboard.php',
                'employer'   => BASE_URL . '/employer/dashboard.php',
                'student'    => BASE_URL . '/student/dashboard.php',
                'supervisor' => BASE_URL . '/supervisor/dashboard.php'
            ];

            $target = isset($dashboardMap[$_SESSION['role']])
                      ? $dashboardMap[$_SESSION['role']]
                      : BASE_URL . '/public/index.php';

            redirect($target);
            exit;
        }
    }
}

// ============================================
// REQUIRE ADMIN
// ============================================
if (!function_exists('requireAdmin')) {
    function requireAdmin() {
        requireLogin();

        if (!in_array($_SESSION['role'], ['admin', 'supervisor'], true)) {
            setFlash('error', 'Administrator access required.');
            redirect(BASE_URL . '/' . $_SESSION['role'] . '/dashboard.php');
            exit;
        }

        $admin = dbFetchOne(
            "SELECT role, admin_scope, faculty_id
             FROM users
             WHERE user_id = ? AND role IN ('admin', 'supervisor') AND is_deleted = 0 AND status = 'active'",
            [(int)$_SESSION['user_id']]
        );
        if (!$admin || !in_array($admin['admin_scope'], ['main', 'faculty'], true)) {
            setFlash('error', 'Administrator access is not configured correctly.');
            redirect(BASE_URL . '/auth/logout.php');
            exit;
        }

        if ($admin['role'] === 'supervisor') {
            $supervisor = dbFetchOne(
                "SELECT supervisor_id FROM university_supervisors
                 WHERE user_id = ? AND status = 'active'",
                [(int)$_SESSION['user_id']]
            );
            if (!$supervisor || $admin['admin_scope'] !== 'faculty') {
                setFlash('error', 'Administrator access is only available to assigned university supervisors.');
                redirect(BASE_URL . '/supervisor/dashboard.php');
                exit;
            }
        }

        if ($admin['admin_scope'] === 'faculty') {
            $facultyId = (int)($admin['faculty_id'] ?? 0);
            if ($facultyId <= 0 || !dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$facultyId])) {
                setFlash('error', 'This faculty administrator is not assigned to a valid faculty.');
                redirect(BASE_URL . '/auth/logout.php');
                exit;
            }
            $_SESSION['faculty_id'] = $facultyId;
        } else {
            $_SESSION['faculty_id'] = null;
        }
        $_SESSION['admin_scope'] = $admin['admin_scope'];
    }
}

// ============================================
// REQUIRE MAIN ADMIN
// ============================================
if (!function_exists('requireMainAdmin')) {
    function requireMainAdmin() {
        requireAdmin();

        if (!isset($_SESSION['admin_scope']) || $_SESSION['admin_scope'] !== 'main') {
            setFlash('error', 'Main administrator access required.');
            redirect(BASE_URL . '/admin/dashboard.php');
            exit;
        }
    }
}

// ============================================
// REQUIRE FACULTY ADMIN
// ============================================
if (!function_exists('requireFacultyAdmin')) {
    function requireFacultyAdmin() {
        requireAdmin();

        if (!isset($_SESSION['admin_scope']) || $_SESSION['admin_scope'] !== 'faculty') {
            setFlash('error', 'Faculty administrator access required.');
            redirect(BASE_URL . '/admin/dashboard.php');
            exit;
        }
    }
}

// ============================================
// REQUIRE SPECIFIC PERMISSION
// ============================================
if (!function_exists('requirePermission')) {
    function requirePermission($permission) {
        requireLogin();

        $permissions = [
            'admin' => [
                'view_all_students', 'view_all_employers', 'manage_users',
                'manage_faculties', 'manage_internships', 'approve_evaluations',
                'view_all_reports', 'manage_site_settings', 'export_data'
            ],
            'employer' => [
                'view_assigned_students', 'submit_evaluations', 'view_evaluation_history'
            ],
            'student' => [
                'view_own_profile', 'view_own_internships', 'submit_reports', 'view_own_evaluation'
            ],
            'supervisor' => [
                'view_assigned_students', 'confirm_supervisions'
            ]
        ];

        if ($_SESSION['role'] === 'admin' &&
            isset($_SESSION['admin_scope']) &&
            $_SESSION['admin_scope'] === 'main') {
            return true;
        }

        $rolePermissions = $permissions[$_SESSION['role']] ?? [];
        if (!in_array($permission, $rolePermissions)) {
            setFlash('error', 'You do not have permission to perform this action.');
            redirect(BASE_URL . '/' . $_SESSION['role'] . '/dashboard.php');
            exit;
        }

        return true;
    }
}

// ============================================
// CHECK PASSWORD CHANGE REQUIRED
// ============================================
if (!function_exists('checkPasswordChangeRequired')) {
    function checkPasswordChangeRequired() {
        $currentPage = basename($_SERVER['PHP_SELF']);
        $skipPages = ['login.php', 'logout.php', 'change_password.php', 'forgot_password.php'];

        if (in_array($currentPage, $skipPages)) {
            return;
        }

        if (isset($_SESSION['force_password_change']) && $_SESSION['force_password_change'] == 1) {
            setFlash('warning', 'You must change your password before continuing.');
            redirect(BASE_URL . '/auth/change_password.php');
            exit;
        }
    }
}

// ============================================
// GET FACULTY SCOPE FOR ADMIN
// ============================================
if (!function_exists('getFacultyScope')) {
    function getFacultyScope() {
        if (!isset($_SESSION['admin_scope']) || $_SESSION['admin_scope'] !== 'faculty') {
            return null;
        }
        return $_SESSION['faculty_id'] ?? null;
    }
}

// ============================================
// GET FACULTY FILTER FOR QUERIES
// ============================================
if (!function_exists('getFacultyFilter')) {
    function getFacultyFilter($tableAlias = '') {
        $facultyId = getFacultyScope();
        if ($facultyId === null) {
            return '';
        }

        $prefix = $tableAlias ? $tableAlias . '.' : '';
        return " AND {$prefix}faculty_id = " . intval($facultyId);
    }
}

// ============================================
// CHECK ACCESS TO STUDENT DATA
// NOTE: Every local variable inside these helpers uses a short,
// unique name ($s, $emp) so it can never collide with a page-level
// $student / $employer variable. The function-scope already prevents
// leakage, but the renames make it obvious at a glance.
// ============================================
if (!function_exists('canAccessStudent')) {
    function canAccessStudent($studentId) {
        if (isAdmin() &&
            isset($_SESSION['admin_scope']) &&
            $_SESSION['admin_scope'] === 'main') {
            return true;
        }

        if (isAdmin() &&
            isset($_SESSION['admin_scope']) &&
            $_SESSION['admin_scope'] === 'faculty') {
            $s = dbFetchOne(
                "SELECT faculty_id FROM students WHERE student_id = ?",
                [$studentId]
            );
            return $s && $s['faculty_id'] == $_SESSION['faculty_id'];
        }

        if (isset($_SESSION['role']) && $_SESSION['role'] === 'employer') {
            $emp = dbFetchOne(
                "SELECT employer_id FROM employers WHERE user_id = ?",
                [$_SESSION['user_id']]
            );
            if (!$emp) return false;

            $assigned = dbFetchOne(
                "SELECT 1 FROM internships 
                 WHERE student_id = ? AND employer_id = ? AND is_deleted = 0",
                [$studentId, $emp['employer_id']]
            );
            return $assigned !== false;
        }

        if (isset($_SESSION['role']) && $_SESSION['role'] === 'student') {
            $s = dbFetchOne(
                "SELECT student_id FROM students WHERE user_id = ?",
                [$_SESSION['user_id']]
            );
            return $s && $s['student_id'] == $studentId;
        }

        // Supervisor: true if this supervisor is assigned to an internship
        // that belongs to the given student.
        if (isset($_SESSION['role']) && $_SESSION['role'] === 'supervisor') {
            $sup = dbFetchOne(
                "SELECT supervisor_id FROM university_supervisors WHERE user_id = ?",
                [$_SESSION['user_id']]
            );
            if (!$sup) return false;

            $assigned = dbFetchOne(
                "SELECT 1
                 FROM supervisor_assignments sa
                 JOIN internships i ON sa.internship_id = i.internship_id
                 WHERE sa.supervisor_id = ? AND i.student_id = ? AND i.is_deleted = 0",
                [$sup['supervisor_id'], $studentId]
            );
            return $assigned !== false;
        }

        return false;
    }
}

// ============================================
// CHECK ACCESS TO EMPLOYER DATA
// ============================================
if (!function_exists('canAccessEmployer')) {
    function canAccessEmployer($employerId) {
        if (isset($_SESSION['role']) &&
            $_SESSION['role'] === 'admin' &&
            isset($_SESSION['admin_scope']) &&
            $_SESSION['admin_scope'] === 'main') {
            return true;
        }

        if (isset($_SESSION['role']) &&
            $_SESSION['role'] === 'admin' &&
            isset($_SESSION['admin_scope']) &&
            $_SESSION['admin_scope'] === 'faculty') {
            $hasStudent = dbFetchOne(
                "SELECT 1 FROM internships i 
                 JOIN students s ON i.student_id = s.student_id 
                 WHERE i.employer_id = ? AND s.faculty_id = ? AND i.is_deleted = 0",
                [$employerId, $_SESSION['faculty_id']]
            );
            return $hasStudent !== false;
        }

        if (isset($_SESSION['role']) && $_SESSION['role'] === 'employer') {
            $emp = dbFetchOne(
                "SELECT employer_id FROM employers WHERE user_id = ?",
                [$_SESSION['user_id']]
            );
            return $emp && $emp['employer_id'] == $employerId;
        }

        return false;
    }
}

// ============================================
// GET CURRENT USER DATA
// NOTE: Returns an array with a $u alias inside the helper so it
// doesn't affect any caller's variables.
// ============================================
if (!function_exists('getCurrentUserData')) {
    function getCurrentUserData() {
        if (!isLoggedIn()) {
            return null;
        }

        return dbFetchOne(
            "SELECT user_id, email, role, admin_scope, faculty_id, status, force_password_change 
             FROM users WHERE user_id = ? AND is_deleted = 0",
            [$_SESSION['user_id']]
        );
    }
}

// ============================================
// LOGIN ATTEMPT TRACKING
// ============================================
if (!function_exists('trackLoginAttempt')) {
    function trackLoginAttempt($identifier, $success = false) {
        $ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

        if (!isset($_SESSION['login_attempts'])) {
            $_SESSION['login_attempts'] = [];
        }

        $_SESSION['login_attempts'][] = [
            'time' => time(),
            'ip' => $ip,
            'success' => $success,
            'identifier' => $identifier
        ];

        if (count($_SESSION['login_attempts']) > 10) {
            array_shift($_SESSION['login_attempts']);
        }

        if (!$success) {
            error_log("Failed login attempt: $identifier from $ip");
        }
    }
}

if (!function_exists('isLoginBlocked')) {
    function isLoginBlocked() {
        if (!isset($_SESSION['login_attempts'])) {
            return false;
        }

        $failedAttempts = 0;
        $timeWindow = time() - LOGIN_LOCKOUT_TIME;

        foreach ($_SESSION['login_attempts'] as $attempt) {
            if ($attempt['time'] > $timeWindow && !$attempt['success']) {
                $failedAttempts++;
            }
        }

        if ($failedAttempts >= MAX_LOGIN_ATTEMPTS) {
            error_log("Login blocked for IP: {$_SERVER['REMOTE_ADDR']} - $failedAttempts failed attempts");
            return true;
        }

        return false;
    }
}

// ============================================
// SETUP USER SESSION
// ============================================
if (!function_exists('setupUserSession')) {
    function setupUserSession($userId) {
        $u = dbFetchOne(
            "SELECT user_id, email, role, admin_scope, faculty_id, force_password_change 
             FROM users WHERE user_id = ? AND is_deleted = 0 AND status = 'active'",
            [$userId]
        );

        if ($u) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $u['user_id'];
            $_SESSION['email'] = $u['email'];
            $_SESSION['role'] = $u['role'];
            $_SESSION['admin_scope'] = $u['admin_scope'];
            $_SESSION['faculty_id'] = $u['faculty_id'];
            $_SESSION['force_password_change'] = $u['force_password_change'];
            $_SESSION['last_activity'] = time();
            $_SESSION['login_time'] = time();

            unset($_SESSION['login_attempts']);

            return true;
        }

        return false;
    }
}

// ============================================
// LOGOUT FUNCTION
// ============================================
if (!function_exists('performLogout')) {
    function performLogout() {
        if (isset($_COOKIE['remember_token'])) {
            $token = $_COOKIE['remember_token'];
            dbDelete('user_tokens', 'token = ?', [$token]);
            setcookie('remember_token', '', time() - 3600, '/');
        }

        session_unset();
        session_destroy();
    }
}

// ============================================
// REMEMBER ME TOKEN VALIDATION
// ============================================
if (!function_exists('validateRememberMe')) {
    function validateRememberMe() {
        if (isset($_COOKIE['remember_token'])) {
            $token = $_COOKIE['remember_token'];

            $u = dbFetchOne(
                "SELECT u.user_id, u.email, u.role, u.admin_scope, u.faculty_id 
                 FROM users u
                 JOIN user_tokens t ON u.user_id = t.user_id
                 WHERE t.token = ? AND t.expires_at > NOW() AND u.is_deleted = 0 AND u.status = 'active'",
                [$token]
            );

            if ($u) {
                $_SESSION['user_id'] = $u['user_id'];
                $_SESSION['role'] = $u['role'];
                $_SESSION['email'] = $u['email'];
                $_SESSION['admin_scope'] = $u['admin_scope'];
                $_SESSION['faculty_id'] = $u['faculty_id'];
                $_SESSION['force_password_change'] = 0;
                $_SESSION['last_activity'] = time();

                $newToken = bin2hex(random_bytes(32));
                dbUpdate(
                    'user_tokens',
                    ['token' => $newToken, 'expires_at' => date('Y-m-d H:i:s', strtotime('+30 days'))],
                    'user_id = ?',
                    [$u['user_id']]
                );
                setcookie('remember_token', $newToken, time() + 2592000, '/', '', true, true);

                return true;
            } else {
                setcookie('remember_token', '', time() - 3600, '/');
            }
        }
        return false;
    }
}

// ============================================
// MAIN EXECUTION
// ============================================

if (!isLoggedIn()) {
    validateRememberMe();
}

if (defined('REQUIRE_LOGIN') && REQUIRE_LOGIN === true) {
    requireLogin();
}

if (defined('REQUIRE_ROLE')) {
    requireRole(REQUIRE_ROLE);
}

if (defined('REQUIRE_ADMIN') && REQUIRE_ADMIN === true) {
    requireAdmin();
}

if (defined('REQUIRE_MAIN_ADMIN') && REQUIRE_MAIN_ADMIN === true) {
    requireMainAdmin();
}

if (isLoggedIn() && in_array($_SESSION['role'], ['student', 'employer', 'supervisor'], true)) {
    $currentPage = basename($_SERVER['PHP_SELF'] ?? '');
    $isFacultyAdministrator = $_SESSION['role'] === 'supervisor'
        && ($_SESSION['admin_scope'] ?? null) === 'faculty';

    if (!$isFacultyAdministrator && $currentPage !== 'access_restricted.php') {
        require_once INCLUDES_PATH . '/participant_access.php';
        $accessLock = getParticipantAccessLock((int)$_SESSION['user_id'], $_SESSION['role']);
        if ($accessLock !== null) {
            setFlash(
                'warning',
                'The 14-day post-internship submission period has ended. Contact your university administrator to request more time.'
            );
            redirect(BASE_URL . '/public/access_restricted.php');
            exit;
        }
    }
}

if (isLoggedIn() && !defined('SKIP_PASSWORD_CHECK')) {
    checkPasswordChangeRequired();
}

if (
    isLoggedIn()
    && ($_SESSION['role'] ?? null) === 'student'
    && basename(dirname($_SERVER['PHP_SELF'])) === 'student'
    && basename($_SERVER['PHP_SELF']) !== 'attendance.php'
) {
    require_once INCLUDES_PATH . '/attendance.php';
    require_once INCLUDES_PATH . '/internship_periods.php';
    $attendanceGateStudentId = (int)dbFetchValue(
        'SELECT student_id FROM students WHERE user_id = ?',
        [(int)$_SESSION['user_id']]
    );
    if ($attendanceGateStudentId > 0 && attendanceCheckInIsRequired($attendanceGateStudentId)) {
        $_SESSION['attendance_gate_return_to'] = BASE_URL . '/student/dashboard.php';
        setFlash(
            'warning',
            "Record today's attendance check-in to continue. If your device cannot provide a location, submit an excused-day request on the Attendance page."
        );
        redirect(BASE_URL . '/student/attendance.php');
        exit;
    }
}

// ============================================
// END OF AUTH CHECK
// ============================================