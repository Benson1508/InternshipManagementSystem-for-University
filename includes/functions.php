<?php
// includes/functions.php - Core helper functions

// ============================================
// VALIDATION FUNCTIONS
// ============================================

/**
 * Validate student number format (10 digits)
 */
function validateStudentNumber($number) {
    return preg_match(STUDENT_NUMBER_REGEX, $number) === 1;
}

/**
 * Validate registration number format
 * Examples: 24/U/2676/GIW/PS or 24/U/2675/GIM
 */
function validateRegistrationNumber($number) {
    return preg_match(REGISTRATION_NUMBER_REGEX, $number) === 1;
}

/**
 * Validate email format
 */
function validateEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false
        && preg_match(EMAIL_REGEX, $email) === 1;
}

/**
 * Validate a phone number as exactly 10 digits.
 */
function validatePhone($phone) {
    return preg_match('/^[0-9]{10}$/', (string)$phone) === 1;
}

/**
 * Validate date format (YYYY-MM-DD)
 */
function validateDate($date) {
    $d = DateTime::createFromFormat('Y-m-d', $date);
    return $d && $d->format('Y-m-d') === $date;
}

function validateDateNotInPast($date) {
    return is_string($date) && validateDate($date) && $date >= date('Y-m-d');
}

/**
 * Validate file upload
 */
function validateFileUpload($file, $maxSize = MAX_FILE_SIZE) {
    $errors = [];

    if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'No file was uploaded.';
        return $errors;
    }

    if ($file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'File upload failed with error code: ' . $file['error'];
        return $errors;
    }

    if ($file['size'] > $maxSize) {
        $errors[] = 'File size exceeds the maximum allowed size of ' . ($maxSize / 1024 / 1024) . 'MB.';
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mimeType = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);

    if (!in_array($mimeType, ALLOWED_MIME_TYPES)) {
        $errors[] = 'File type not allowed. Allowed types: PDF, DOCX, DOC, JPG, JPEG, PNG.';
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ALLOWED_EXTENSIONS)) {
        $errors[] = 'File extension not allowed. Allowed extensions: ' . implode(', ', ALLOWED_EXTENSIONS);
    }

    return $errors;
}

// ============================================
// FACULTY SCOPE FUNCTIONS
// ============================================

/**
 * Get faculty scope for current admin user
 */
function getFacultyScope() {
    if (!isset($_SESSION['user_id'])) {
        return null;
    }

    $user = dbFetchOne("SELECT admin_scope, faculty_id FROM users WHERE user_id = ?", [$_SESSION['user_id']]);

    if (!$user || $user['admin_scope'] === 'main') {
        return null;
    }

    return $user['faculty_id'];
}

/**
 * Get faculty filter for SQL queries
 */
function getFacultyFilter() {
    $facultyId = getFacultyScope();
    if ($facultyId === null) {
        return '';
    }
    return " AND faculty_id = " . intval($facultyId);
}

// ============================================
// USER ROLE FUNCTIONS
// ============================================

function isLoggedIn() {
    return isset($_SESSION['user_id']) && isset($_SESSION['role']);
}

function hasRole($role) {
    if ($role === 'admin') {
        return isAdmin();
    }
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

function isAdmin() {
    return isset($_SESSION['role']) && (
        $_SESSION['role'] === 'admin'
        || ($_SESSION['role'] === 'supervisor' && ($_SESSION['admin_scope'] ?? null) === 'faculty')
    );
}

function isMainAdmin() {
    return isset($_SESSION['role'], $_SESSION['admin_scope'])
        && $_SESSION['role'] === 'admin'
        && $_SESSION['admin_scope'] === 'main';
}

function isFacultyAdmin() {
    return isAdmin() && isset($_SESSION['admin_scope']) && $_SESSION['admin_scope'] === 'faculty';
}

function needsPasswordChange() {
    return isset($_SESSION['force_password_change']) && $_SESSION['force_password_change'] == 1;
}

function getRoleLabel($role) {
    if ($role === 'supervisor' && isFacultyAdmin()) {
        return 'Faculty Administrator & Supervisor';
    }
    if ($role === 'admin' && isFacultyAdmin()) {
        return 'Faculty Administrator';
    }

    $labels = [
        'admin' => 'Main Administrator',
        'employer' => 'Employer',
        'student' => 'Student'
    ];
    return $labels[$role] ?? ucfirst($role);
}

function getCurrentUser() {
    if (!isLoggedIn()) {
        return null;
    }

    return dbFetchOne(
        "SELECT user_id, email, role, admin_scope, faculty_id, status, force_password_change 
         FROM users WHERE user_id = ? AND is_deleted = 0",
        [$_SESSION['user_id']]
    );
}

// ============================================
// NOTIFICATION FUNCTIONS
// ============================================

function createNotification($userId, $message, $link = null) {
    return dbInsert('notifications', [
        'user_id' => $userId,
        'message' => $message,
        'link' => $link,
        'is_read' => 0,
        'created_at' => date('Y-m-d H:i:s')
    ]);
}

function getUnreadNotificationCount($userId) {
    return dbCount('notifications', 'user_id = ? AND is_read = 0', [$userId]);
}

function getUserNotifications($userId, $limit = 10) {
    return dbFetchAll(
        "SELECT * FROM notifications 
         WHERE user_id = ? 
         ORDER BY created_at DESC 
         LIMIT ?",
        [$userId, $limit]
    );
}

function markNotificationRead($notificationId, $userId) {
    return dbUpdate(
        'notifications',
        ['is_read' => 1],
        'notification_id = ? AND user_id = ?',
        [$notificationId, $userId]
    );
}

function markAllNotificationsRead($userId) {
    $stmt = db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0");
    return $stmt->execute([$userId]);
}

// ============================================
// AUDIT LOG FUNCTIONS
// ============================================

function logAction($actorId, $action, $entityType, $entityId, $details = null) {
    return dbInsert('audit_logs', [
        'actor_id' => $actorId,
        'action' => $action,
        'entity_type' => $entityType,
        'entity_id' => $entityId,
        'details' => $details,
        'created_at' => date('Y-m-d H:i:s')
    ]);
}

function getAuditLogs($entityType, $entityId) {
    return dbFetchAll(
        "SELECT al.*, u.email as actor_email 
         FROM audit_logs al
         LEFT JOIN users u ON al.actor_id = u.user_id
         WHERE al.entity_type = ? AND al.entity_id = ?
         ORDER BY al.created_at DESC",
        [$entityType, $entityId]
    );
}

// ============================================
// INTERNSHIP FUNCTIONS
// ============================================

function getInternshipStatusTimeline($internshipId) {
    $statuses = dbFetchAll(
        "SELECT * FROM internship_status_log 
         WHERE internship_id = ? 
         ORDER BY changed_at ASC",
        [$internshipId]
    );

    if (empty($statuses)) {
        $internship = dbFetchOne(
            "SELECT status, created_at FROM internships WHERE internship_id = ?",
            [$internshipId]
        );
        if ($internship) {
            return [[
                'status' => $internship['status'],
                'changed_at' => $internship['created_at'],
                'changed_by_name' => 'System'
            ]];
        }
    }

    return $statuses;
}

function updateInternshipStatus($internshipId, $newStatus, $changedBy) {
    $current = dbFetchOne(
        "SELECT status FROM internships WHERE internship_id = ?",
        [$internshipId]
    );

    if (!$current || $current['status'] === $newStatus) {
        return false;
    }

    dbBeginTransaction();

    try {
        dbUpdate(
            'internships',
            ['status' => $newStatus],
            'internship_id = ?',
            [$internshipId]
        );

        dbInsert('internship_status_log', [
            'internship_id' => $internshipId,
            'old_status' => $current['status'],
            'new_status' => $newStatus,
            'changed_by' => $changedBy,
            'changed_at' => date('Y-m-d H:i:s')
        ]);

        dbCommit();
        return true;
    } catch (Exception $e) {
        dbRollback();
        error_log("Failed to update internship status: " . $e->getMessage());
        return false;
    }
}

// ============================================
// EVALUATION FUNCTIONS
// ============================================

function calculateAverageScore($scores) {
    $total = $scores['score_performance'] +
             $scores['score_communication'] +
             $scores['score_initiative'] +
             $scores['score_teamwork'] +
             $scores['score_professionalism'];

    return round($total / 5, 2);
}

function getEvaluationStatusLabel($status) {
    $labels = [
        'pending' => 'Pending Review',
        'approved' => 'Approved',
        'rejected' => 'Rejected'
    ];
    return $labels[$status] ?? ucfirst($status);
}

function getEvaluationStatusBadge($status) {
    $classes = [
        'pending' => 'badge-warning',
        'approved' => 'badge-success',
        'rejected' => 'badge-danger'
    ];
    return $classes[$status] ?? 'badge-secondary';
}

// ============================================
// USER MANAGEMENT FUNCTIONS
// ============================================

function createUserWithTempPassword($email, $role, $data = []) {
    $tempPassword = generateTempPassword();
    $hashedPassword = password_hash($tempPassword, PASSWORD_DEFAULT);

    $userData = [
        'email' => $email,
        'password_hash' => $hashedPassword,
        'role' => $role,
        'status' => 'active',
        'force_password_change' => 1,
        'created_at' => date('Y-m-d H:i:s')
    ];

    if ($role === 'admin') {
        $userData['admin_scope'] = $data['admin_scope'] ?? 'faculty';
        if ($userData['admin_scope'] === 'faculty') {
            $userData['faculty_id'] = $data['faculty_id'] ?? null;
        }
    }

    if (isset($data['created_by'])) {
        $userData['created_by'] = $data['created_by'];
    }

    $userId = dbInsert('users', $userData);

    if (isset($data['created_by'])) {
        logAction(
            $data['created_by'],
            'created_user',
            'user',
            $userId,
            "Created {$role} account with email: {$email}"
        );
    }

    return [
        'user_id' => $userId,
        'temp_password' => $tempPassword
    ];
}

function generateStaffId() {
    $year = date('Y');
    $prefix = 'STF-' . $year . '-';
    $last = dbFetchValue(
        "SELECT staff_id FROM university_supervisors
         WHERE staff_id LIKE ?
         ORDER BY CAST(SUBSTRING_INDEX(staff_id, '-', -1) AS UNSIGNED) DESC
         LIMIT 1",
        [$prefix . '%']
    );

    $next = 1;
    if ($last && preg_match('/-(\d+)$/', (string)$last, $matches)) {
        $next = ((int)$matches[1]) + 1;
    }

    do {
        $staffId = $prefix . str_pad((string)$next, 4, '0', STR_PAD_LEFT);
        $exists = dbFetchValue(
            'SELECT supervisor_id FROM university_supervisors WHERE staff_id = ? LIMIT 1',
            [$staffId]
        );
        $next++;
    } while ($exists);

    return $staffId;
}

function permanentlyDeleteSupervisor($supervisorId, $deletedBy) {
    $supervisor = dbFetchOne(
        'SELECT us.supervisor_id, us.user_id, us.full_name, us.email, us.title
         FROM university_supervisors us
         JOIN users u ON u.user_id = us.user_id
         WHERE us.supervisor_id = ? AND u.is_deleted = 0',
        [(int)$supervisorId]
    );
    if (!$supervisor) {
        throw new RuntimeException('Supervisor not found.');
    }

    $blockingReferences = dbFetchOne(
        'SELECT
            (SELECT COUNT(*) FROM employers WHERE added_by_admin_id = ?) AS employer_count,
            (SELECT COUNT(*) FROM internship_opportunities WHERE posted_by = ?) AS opportunity_count',
        [(int)$supervisor['user_id'], (int)$supervisor['user_id']]
    );
    if ((int)$blockingReferences['employer_count'] > 0 || (int)$blockingReferences['opportunity_count'] > 0) {
        throw new RuntimeException('This supervisor is referenced as the creator of employer or opportunity records and cannot be permanently deleted.');
    }

    dbBeginTransaction();
    try {
        dbUpdate('applications', ['reviewed_by' => null], 'reviewed_by = ?', [(int)$supervisor['user_id']]);
        logAction(
            (int)$deletedBy,
            'deleted_supervisor',
            'supervisor',
            (int)$supervisor['supervisor_id'],
            'Permanently deleted supervisor account and related supervision history: ' . $supervisor['email']
        );
        if (!dbDelete('users', 'user_id = ?', [(int)$supervisor['user_id']])) {
            throw new RuntimeException('Supervisor account could not be deleted.');
        }
        dbCommit();
        return $supervisor;
    } catch (Throwable $e) {
        dbRollback();
        throw $e;
    }
}

function changeUserPassword($userId, $newPassword) {
    $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);

    $result = dbUpdate(
        'users',
        [
            'password_hash' => $hashedPassword,
            'force_password_change' => 0
        ],
        'user_id = ?',
        [$userId]
    );

    if ($result && isLoggedIn()) {
        logAction(
            $_SESSION['user_id'],
            'changed_password',
            'user',
            $userId,
            'Password changed successfully'
        );
    }

    return $result;
}

function verifyUserPassword($userId, $password) {
    $user = dbFetchOne(
        "SELECT password_hash FROM users WHERE user_id = ?",
        [$userId]
    );

    if (!$user) {
        return false;
    }

    return password_verify($password, $user['password_hash']);
}

function getUserByEmail($email) {
    return dbFetchOne(
        "SELECT * FROM users WHERE email = ? AND is_deleted = 0",
        [$email]
    );
}

function getUserByStudentNumber($studentNumber) {
    $student = dbFetchOne(
        "SELECT user_id FROM students WHERE student_number = ?",
        [$studentNumber]
    );

    if (!$student) {
        return null;
    }

    return dbFetchOne(
        "SELECT u.* FROM users u 
         WHERE u.user_id = ? AND u.is_deleted = 0",
        [$student['user_id']]
    );
}

// ============================================
// FILE HANDLING FUNCTIONS
// ============================================

function uploadFile($file, $targetDir, $prefix = '') {
    $errors = validateFileUpload($file);
    if (!empty($errors)) {
        return ['success' => false, 'errors' => $errors];
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    $filename = $prefix . '_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
    $targetPath = $targetDir . '/' . $filename;

    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    if (move_uploaded_file($file['tmp_name'], $targetPath)) {
        return [
            'success' => true,
            'filename' => $filename,
            'path' => $targetPath,
            'url' => uploadUrl($filename)
        ];
    }

    return ['success' => false, 'errors' => ['Failed to move uploaded file.']];
}

function deleteFile($filePath) {
    if (file_exists($filePath) && is_file($filePath)) {
        return unlink($filePath);
    }
    return false;
}

function getFileSize($bytes) {
    if ($bytes >= 1073741824) {
        return number_format($bytes / 1073741824, 2) . ' GB';
    } elseif ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    } elseif ($bytes >= 1024) {
        return number_format($bytes / 1024, 2) . ' KB';
    } elseif ($bytes > 1) {
        return $bytes . ' bytes';
    }
    return '0 bytes';
}

// ============================================
// DATA FORMATTING FUNCTIONS
// ============================================

function formatDate($date, $format = 'd M Y') {
    if (!$date) return 'N/A';
    $timestamp = strtotime($date);
    return date($format, $timestamp);
}

function formatDateTime($date) {
    return formatDate($date, 'd M Y H:i');
}

function truncateText($text, $length = 100) {
    if (strlen($text) <= $length) {
        return $text;
    }
    return substr($text, 0, $length) . '...';
}

function generateSlug($string) {
    $string = strtolower($string);
    $string = preg_replace('/[^a-z0-9-]/', '-', $string);
    $string = preg_replace('/-+/', '-', $string);
    return trim($string, '-');
}

// ============================================
// URL HELPERS
// ============================================

function getCurrentUrl() {
    $protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
    return $protocol . '://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
}

function redirectBack() {
    if (isset($_SERVER['HTTP_REFERER'])) {
        redirect($_SERVER['HTTP_REFERER']);
    }
    redirect(BASE_URL);
}

// ============================================
// SESSION HELPERS
// ============================================

function setFlash($type, $message) {
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function getFlash() {
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

function displayFlash() {
    $flash = getFlash();
    if ($flash) {
        $alertClass = $flash['type'] === 'success' ? 'alert-success' :
                      ($flash['type'] === 'error' ? 'alert-danger' : 'alert-warning');
        echo '<div class="alert ' . $alertClass . ' alert-dismissible fade show" role="alert">';
        echo htmlspecialchars($flash['message']);
        echo '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>';
        echo '</div>';
    }
}

// ============================================
// CSRF PROTECTION
// ============================================

function csrfField() {
    return '<input type="hidden" name="csrf_token" value="' . generateCsrfToken() . '">';
}

function validateCsrf() {
    $token = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? null;
    if (!$token || !verifyCsrfToken($token)) {
        setFlash('error', 'Security validation failed. Please try again.');
        return false;
    }
    return true;
}

// ============================================
// SITE SETTINGS FUNCTIONS
// NOTE: getSiteSettings() lives here (not only in settings_helper.php)
// because config.php loads functions.php before settings_helper.php,
// and various pages call it very early. The $forceRefresh parameter
// lets callers bypass the per-request static cache — this is what
// makes a freshly-uploaded logo appear immediately on the same page.
// ============================================

if (!function_exists('getSiteSettings')) {
    /**
     * Get site settings from database.
     *
     * @param bool $forceRefresh  When true, clears the static cache and
     *                            re-reads the row from the database.
     * @return array|false
     */
    function getSiteSettings($forceRefresh = false) {
        static $settings = null;

        if ($forceRefresh === true) {
            $settings = null;
        }

        if ($settings === null) {
            $settings = dbFetchOne("SELECT * FROM site_settings WHERE setting_id = 1");

            if (!$settings) {
                dbInsert('site_settings', [
                    'setting_id'     => 1,
                    'site_name'      => DEFAULT_SITE_NAME,
                    'site_logo_path' => DEFAULT_LOGO_PATH,
                    'site_motto'     => DEFAULT_MOTTO
                ]);
                $settings = dbFetchOne("SELECT * FROM site_settings WHERE setting_id = 1");
            }
        }

        return $settings;
    }
}

/**
 * Get site name
 */
if (!function_exists('getSiteName')) {
    function getSiteName() {
        $settings = getSiteSettings();
        return $settings['site_name'] ?? DEFAULT_SITE_NAME;
    }
}

/**
 * Get site logo path (raw filename or URL from DB)
 */
if (!function_exists('getSiteLogo')) {
    function getSiteLogo() {
        $settings = getSiteSettings();
        return $settings['site_logo_path'] ?? DEFAULT_LOGO_PATH;
    }
}

/**
 * Get site motto
 */
if (!function_exists('getSiteMotto')) {
    function getSiteMotto() {
        $settings = getSiteSettings();
        return $settings['site_motto'] ?? DEFAULT_MOTTO;
    }
}

// ============================================
// DASHBOARD STATISTICS FUNCTIONS
// ============================================

function getAdminStats($facultyId = null) {
    $params = [];
    $facultyFilter = '';

    if ($facultyId) {
        $facultyFilter = " AND s.faculty_id = ?";
        $params[] = $facultyId;
    }

    $stats = [];

    $stats['total_students'] = dbFetchValue(
        "SELECT COUNT(*) FROM students s WHERE 1=1" . $facultyFilter,
        $params
    );

    $stats['total_employers'] = $facultyId
        ? dbFetchValue(
            "SELECT COUNT(DISTINCT i.employer_id) FROM internships i
             JOIN students s ON s.student_id = i.student_id
             WHERE s.faculty_id = ? AND i.is_deleted = 0",
            [$facultyId]
        )
        : dbFetchValue("SELECT COUNT(*) FROM employers");

    $stats['active_internships'] = dbFetchValue(
        "SELECT COUNT(*) FROM internships i 
         JOIN students s ON i.student_id = s.student_id 
         WHERE i.status = 'in_progress' AND i.is_deleted = 0" . str_replace('s.', 's.', $facultyFilter),
        $params
    );

    $stats['pending_evaluations'] = dbFetchValue(
        "SELECT COUNT(*) FROM evaluations e 
         JOIN students s ON e.student_id = s.student_id 
         WHERE e.status = 'pending'" . str_replace('s.', 's.', $facultyFilter),
        $params
    );

    $stats['pending_reports'] = dbFetchValue(
        "SELECT COUNT(*) FROM internship_reports r 
         JOIN students s ON r.student_id = s.student_id 
         WHERE r.status = 'submitted'" . str_replace('s.', 's.', $facultyFilter),
        $params
    );

    $stats['avg_score'] = dbFetchValue(
        "SELECT AVG(overall_score) FROM evaluations e 
         JOIN students s ON e.student_id = s.student_id 
         WHERE e.status = 'approved'" . str_replace('s.', 's.', $facultyFilter),
        $params
    ) ?: 0;

    return $stats;
}

function getStudentStats($studentId) {
    $stats = [];

    $stats['total_internships'] = dbCount(
        'internships',
        'student_id = ? AND is_deleted = 0',
        [$studentId]
    );

    $stats['active_internships'] = dbCount(
        'internships',
        'student_id = ? AND status = "in_progress" AND is_deleted = 0',
        [$studentId]
    );

    $stats['completed_internships'] = dbCount(
        'internships',
        'student_id = ? AND status = "completed" AND is_deleted = 0',
        [$studentId]
    );

    $stats['pending_evaluations'] = dbCount(
        'evaluations',
        'student_id = ? AND status = "pending"',
        [$studentId]
    );

    $stats['approved_evaluations'] = dbCount(
        'evaluations',
        'student_id = ? AND status = "approved"',
        [$studentId]
    );

    return $stats;
}

function getEmployerStats($employerId) {
    $stats = [];

    $stats['total_students'] = dbCount(
        'internships',
        'employer_id = ? AND is_deleted = 0',
        [$employerId]
    );

    $stats['active_students'] = dbCount(
        'internships',
        'employer_id = ? AND status = "in_progress" AND is_deleted = 0',
        [$employerId]
    );

    $stats['completed_internships'] = dbCount(
        'internships',
        'employer_id = ? AND status = "completed" AND is_deleted = 0',
        [$employerId]
    );

    $stats['evaluations_submitted'] = dbCount(
        'evaluations',
        'employer_id = ? AND (status IS NULL OR status != "draft")',
        [$employerId]
    );

    return $stats;
}

// ============================================
// ADDITIONAL HELPER FUNCTIONS
// ============================================

function getAcademicYear($date = null) {
    if (!$date) {
        $date = date('Y-m-d');
    }
    $year = date('Y', strtotime($date));
    $month = date('m', strtotime($date));

    if ($month >= 7) {
        return $year . '/' . ($year + 1);
    } else {
        return ($year - 1) . '/' . $year;
    }
}

function getCurrentCalendarAcademicYear() {
    $currentYear = (int)date('Y');
    return $currentYear . '/' . ($currentYear + 1);
}

function randomString($length = 32) {
    return bin2hex(random_bytes($length / 2));
}

function isAlphaSpace($string) {
    return preg_match('/^[a-zA-Z\s]+$/', $string) === 1;
}

function getYearsList($startYear = 2020) {
    $currentYear = date('Y');
    $years = [];
    for ($i = $startYear; $i <= $currentYear + 1; $i++) {
        $years[$i . '/' . ($i + 1)] = $i . '/' . ($i + 1);
    }
    return $years;
}

// ============================================
// END OF FUNCTIONS
// ============================================