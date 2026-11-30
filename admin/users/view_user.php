<?php
// admin/users/view_user.php - View user details

// Define page title
$pageTitle = 'View User';
$pageSubtitle = 'User account details';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// Get user ID from URL
$userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($userId <= 0) {
    setFlash('error', 'Invalid user ID.');
    redirect(BASE_URL . '/admin/users/list_users.php');
}

// Get user details
$user = dbFetchOne(
    "SELECT u.*,
            f.faculty_name,
            EXISTS (SELECT 1 FROM university_supervisors us
                    WHERE us.user_id = u.user_id AND us.status = 'active') AS has_supervisor
     FROM users u
     LEFT JOIN faculties f ON u.faculty_id = f.faculty_id
     WHERE u.user_id = ? AND u.is_deleted = 0",
    [$userId]
);

if (!$user) {
    setFlash('error', 'User not found.');
    redirect(BASE_URL . '/admin/users/list_users.php');
}

// Faculty scope check — faculty admins can only view users in their faculty
$facultyScope = getFacultyScope();
$isMainAdmin = ($facultyScope === null);
if ($facultyScope !== null) {
    // Faculty admins can view students of their faculty and admins of their faculty
    $allowed = false;

    if ($user['role'] === 'student') {
        $student = dbFetchOne(
            "SELECT faculty_id FROM students WHERE user_id = ?",
            [$userId]
        );
        if ($student && $student['faculty_id'] == $facultyScope) {
            $allowed = true;
        }
    } elseif ($user['role'] === 'admin'
        && $user['admin_scope'] === 'faculty'
        && (int)$user['faculty_id'] === (int)$facultyScope) {
        $allowed = true;
    }

    if (!$allowed) {
        setFlash('error', 'You do not have permission to view this user.');
        redirect(BASE_URL . '/admin/users/list_users.php');
    }
}

// Fetch role-specific details
$studentDetails  = null;
$employerDetails = null;
$supervisorDetails = null;

if ($user['role'] === 'student') {
    $studentDetails = dbFetchOne(
        "SELECT s.*, f.faculty_name
         FROM students s
         JOIN faculties f ON s.faculty_id = f.faculty_id
         WHERE s.user_id = ?",
        [$userId]
    );
} elseif ($user['role'] === 'employer') {
    $employerDetails = dbFetchOne(
        "SELECT * FROM employers WHERE user_id = ?",
        [$userId]
    );
} elseif (in_array($user['role'], ['supervisor', 'admin'], true)) {
    $supervisorDetails = dbFetchOne(
        "SELECT us.*, f.faculty_name
         FROM university_supervisors us
         LEFT JOIN faculties f ON us.faculty_id = f.faculty_id
         WHERE us.user_id = ?",
        [$userId]
    );
}

// Get audit logs for this user (their own actions)
$userActivity = [];
if (function_exists('getAuditLogsForUser')) {
    $userActivity = getAuditLogsForUser($userId, 10, 0);
}

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- VIEW USER -->
<!-- ============================================ -->

<div class="view-user-page">

    <!-- Action bar -->
    <div class="action-bar">
        <a href="<?php echo BASE_URL; ?>/admin/users/list_users.php" class="btn btn-secondary">
            ← Back to Users
        </a>

        <div class="action-bar-right">
            <a href="<?php echo BASE_URL; ?>/admin/users/edit_user.php?id=<?php echo $user['user_id']; ?>"
               class="btn btn-primary">
                 Edit User
            </a>

            <?php if ($isMainAdmin && $user['has_supervisor'] && in_array($user['role'], ['supervisor', 'admin'], true)): ?>
                <a href="<?php echo BASE_URL; ?>/admin/users/assign_admin_rights.php?id=<?php echo $user['user_id']; ?>"
                   class="btn <?php echo $user['role'] === 'admin' ? 'btn-warning' : 'btn-success'; ?>">
                    <?php echo $user['role'] === 'admin' ? 'Manage Admin Access' : 'Grant Faculty Admin Access'; ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Profile header -->
    <div class="user-header">
        <div class="user-avatar-large">
            <?php echo strtoupper(substr($user['email'], 0, 1)); ?>
        </div>
        <div class="user-header-info">
            <h2>
                <?php
                if ($studentDetails) {
                    echo htmlspecialchars($studentDetails['full_name']);
                } elseif ($employerDetails) {
                    echo htmlspecialchars($employerDetails['company_name']);
                } elseif ($supervisorDetails) {
                    echo htmlspecialchars(trim(($supervisorDetails['title'] ?? '') . ' ' . $supervisorDetails['full_name']));
                } elseif (!empty($user['full_name'])) {
                    echo htmlspecialchars($user['full_name']);
                } else {
                    echo htmlspecialchars($user['email']);
                }
                ?>
            </h2>
            <div class="user-header-meta">
                <span class="role-badge <?php echo $user['role']; ?>">
                    <?php echo ucfirst($user['role']); ?>
                </span>
                <span class="status-badge <?php echo $user['status']; ?>">
                    <?php echo ucfirst($user['status']); ?>
                </span>
                <?php if ($user['force_password_change']): ?>
                    <span class="status-badge warning">Pending Password Change</span>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Info grid -->
    <div class="info-grid">

        <!-- Account information -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Account Information</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">User ID</span>
                    <span class="detail-value"><?php echo $user['user_id']; ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($user['email']); ?>">
                            <?php echo htmlspecialchars($user['email']); ?>
                        </a>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Role</span>
                    <span class="detail-value"><?php echo ucfirst($user['role']); ?></span>
                </div>
                <?php if ($user['role'] === 'admin'): ?>
                    <div class="detail-row">
                        <span class="detail-label">Admin Scope</span>
                        <span class="detail-value">
                            <?php echo $user['admin_scope'] === 'main' ? ' Main Admin' : ' Faculty Admin'; ?>
                        </span>
                    </div>
                <?php endif; ?>
                <?php if (!empty($user['faculty_name'])): ?>
                    <div class="detail-row">
                        <span class="detail-label">Faculty</span>
                        <span class="detail-value"><?php echo htmlspecialchars($user['faculty_name']); ?></span>
                    </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Status</span>
                    <span class="detail-value">
                        <span class="status-badge <?php echo $user['status']; ?>">
                            <?php echo ucfirst($user['status']); ?>
                        </span>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Force Password Change</span>
                    <span class="detail-value">
                        <?php echo $user['force_password_change'] ? 'Yes' : 'No'; ?>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Created</span>
                    <span class="detail-value"><?php echo formatDateTime($user['created_at']); ?></span>
                </div>
            </div>
        </div>

        <!-- Role-specific info -->
        <?php if ($studentDetails): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">‍ Student Details</h3>
                </div>
                <div class="card-body">
                    <div class="detail-row">
                        <span class="detail-label">Full Name</span>
                        <span class="detail-value"><?php echo htmlspecialchars($studentDetails['full_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Student Number</span>
                        <span class="detail-value"><?php echo htmlspecialchars($studentDetails['student_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Registration Number</span>
                        <span class="detail-value"><?php echo htmlspecialchars($studentDetails['registration_number']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Course</span>
                        <span class="detail-value"><?php echo htmlspecialchars($studentDetails['course']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Faculty</span>
                        <span class="detail-value"><?php echo htmlspecialchars($studentDetails['faculty_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Phone</span>
                        <span class="detail-value"><?php echo htmlspecialchars($studentDetails['phone']); ?></span>
                    </div>
                    <?php if (!empty($studentDetails['resume_path'])): ?>
                        <div class="detail-row">
                            <span class="detail-label">Resume</span>
                            <span class="detail-value">
                                <a href="<?php echo BASE_URL; ?>/public/uploads/resumes/<?php echo htmlspecialchars($studentDetails['resume_path']); ?>"
                                   target="_blank" class="btn btn-sm btn-secondary">
                                     View Resume
                                </a>
                            </span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

        <?php elseif ($employerDetails): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Employer Details</h3>
                </div>
                <div class="card-body">
                    <div class="detail-row">
                        <span class="detail-label">Company Name</span>
                        <span class="detail-value"><?php echo htmlspecialchars($employerDetails['company_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Industry</span>
                        <span class="detail-value"><?php echo htmlspecialchars($employerDetails['industry']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Contact Name</span>
                        <span class="detail-value"><?php echo htmlspecialchars($employerDetails['contact_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Contact Email</span>
                        <span class="detail-value">
                            <a href="mailto:<?php echo htmlspecialchars($employerDetails['contact_email']); ?>">
                                <?php echo htmlspecialchars($employerDetails['contact_email']); ?>
                            </a>
                        </span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Contact Phone</span>
                        <span class="detail-value"><?php echo htmlspecialchars($employerDetails['contact_phone']); ?></span>
                    </div>
                    <?php if (!empty($employerDetails['website'])): ?>
                        <div class="detail-row">
                            <span class="detail-label">Website</span>
                            <span class="detail-value">
                                <a href="<?php echo htmlspecialchars($employerDetails['website']); ?>" target="_blank">
                                    <?php echo htmlspecialchars($employerDetails['website']); ?>
                                </a>
                            </span>
                        </div>
                    <?php endif; ?>
                    <?php if (!empty($employerDetails['address'])): ?>
                        <div class="detail-row">
                            <span class="detail-label">Address</span>
                            <span class="detail-value"><?php echo htmlspecialchars($employerDetails['address']); ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="detail-row">
                        <span class="detail-label">Consent Listed</span>
                        <span class="detail-value">
                            <?php echo $employerDetails['consent_listed'] ? ' Yes' : ' No'; ?>
                        </span>
                    </div>
                </div>
            </div>

        <?php elseif ($supervisorDetails): ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> University Supervisor Details</h3>
                </div>
                <div class="card-body">
                    <div class="detail-row">
                        <span class="detail-label">Full Name</span>
                        <span class="detail-value"><?php echo htmlspecialchars(trim(($supervisorDetails['title'] ?? '') . ' ' . $supervisorDetails['full_name'])); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Staff ID</span>
                        <span class="detail-value"><?php echo htmlspecialchars($supervisorDetails['staff_id'] ?? ''); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Department</span>
                        <span class="detail-value"><?php echo htmlspecialchars($supervisorDetails['department'] ?? ''); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Faculty</span>
                        <span class="detail-value"><?php echo htmlspecialchars($supervisorDetails['faculty_name'] ?? ''); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Phone</span>
                        <span class="detail-value"><?php echo htmlspecialchars($supervisorDetails['phone'] ?? ''); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Supervisor Status</span>
                        <span class="detail-value"><?php echo ucfirst($supervisorDetails['status']); ?></span>
                    </div>
                </div>
            </div>

        <?php else: ?>
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Administrator</h3>
                </div>
                <div class="card-body">
                    <p class="text-muted">
                        This is an administrator account. Admin access is granted only to university supervisors from the University Supervisors page.
                    </p>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Recent activity -->
    <?php if (!empty($userActivity)): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Recent Activity</h3>
        </div>
        <div class="card-body">
            <div class="activity-list">
                <?php foreach ($userActivity as $log): ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <?php
                            $icon = '';
                            if (strpos($log['action'], 'created') !== false) $icon = '';
                            elseif (strpos($log['action'], 'approved') !== false) $icon = '';
                            elseif (strpos($log['action'], 'rejected') !== false) $icon = '';
                            elseif (strpos($log['action'], 'changed') !== false) $icon = '';
                            elseif (strpos($log['action'], 'login') !== false) $icon = '';
                            elseif (strpos($log['action'], 'logout') !== false) $icon = '';
                            echo $icon;
                            ?>
                        </div>
                        <div class="activity-content">
                            <div class="activity-message">
                                <?php echo htmlspecialchars(str_replace('_', ' ', $log['action'])); ?>
                                <?php echo htmlspecialchars($log['entity_type']); ?>
                                <?php if (!empty($log['details'])): ?>
                                    <span class="activity-detail">— <?php echo htmlspecialchars($log['details']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="activity-time"><?php echo formatDateTime($log['created_at']); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .view-user-page { max-width: 1100px; margin: 0 auto; }

    /* Action bar */
    .action-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        flex-wrap: wrap;
        gap: 10px;
    }

    .action-bar-right {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    /* User header */
    .user-header {
        display: flex;
        gap: 20px;
        align-items: center;
        padding: 24px 28px;
        background: linear-gradient(135deg, var(--accent-light), var(--page-bg));
        border: 1px solid var(--border-color);
        border-radius: 12px;
        margin-bottom: 24px;
    }

    .user-avatar-large {
        width: 80px;
        height: 80px;
        border-radius: 50%;
        background: var(--accent-color);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 32px;
        font-weight: 700;
        flex-shrink: 0;
    }

    .user-header-info h2 {
        font-size: 22px;
        font-weight: 700;
        color: var(--primary-text);
        margin: 0 0 8px 0;
    }

    .user-header-meta {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    /* Info grid */
    .info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    /* Cards */
    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }

    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 20px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        gap: 8px;
        flex-wrap: wrap;
    }

    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-body { padding: 16px 20px; }

    /* Detail rows */
    .detail-row {
        display: flex;
        justify-content: space-between;
        padding: 8px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
        gap: 12px;
    }

    .detail-row:last-child { border-bottom: none; }

    .detail-label {
        color: var(--secondary-text);
        font-weight: 500;
        flex-shrink: 0;
    }

    .detail-value {
        color: var(--primary-text);
        font-weight: 500;
        text-align: right;
        word-break: break-word;
    }

    .detail-value a {
        color: var(--accent-color);
        text-decoration: none;
    }

    .detail-value a:hover { text-decoration: underline; }

    /* Badges */
    .role-badge, .status-badge {
        display: inline-block;
        padding: 3px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }

    .role-badge.admin    { background: #EBF2FA; color: #2A4A6F; }
    .role-badge.employer { background: #EDF7F3; color: #2D6B56; }
    .role-badge.student  { background: #FDF7EB; color: #8A6D2A; }

    .status-badge.active   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.disabled { background: #FDF0ED; color: #8A4A3A; }
    .status-badge.warning  { background: #FDF7EB; color: #8A6D2A; }

    /* Activity list */
    .activity-list {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .activity-item {
        display: flex;
        gap: 12px;
        padding: 8px 10px;
        border-radius: 6px;
        align-items: flex-start;
    }

    .activity-item:hover { background: var(--page-bg); }

    .activity-icon {
        font-size: 18px;
        flex-shrink: 0;
        width: 28px;
        text-align: center;
    }

    .activity-content { flex: 1; min-width: 0; }

    .activity-message {
        font-size: 14px;
        color: var(--primary-text);
        word-break: break-word;
    }

    .activity-detail {
        color: var(--secondary-text);
        font-size: 13px;
    }

    .activity-time {
        font-size: 12px;
        color: var(--secondary-text);
        margin-top: 2px;
    }

    .text-muted {
        color: var(--secondary-text);
        font-size: 14px;
    }

    .text-muted a {
        color: var(--accent-color);
        text-decoration: none;
    }

    .text-muted a:hover { text-decoration: underline; }

    /* Buttons */
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 18px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
    }

    .btn-primary { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-success { background: var(--success); color: white; border-color: var(--success); }
    .btn-success:hover { background: #6BA68C; border-color: #6BA68C; }
    .btn-warning { background: var(--warning); color: var(--primary-text); border-color: var(--warning); }
    .btn-warning:hover { background: #D4A94A; border-color: #D4A94A; }
    .btn-sm { padding: 5px 12px; font-size: 13px; }

    /* Responsive */
    @media (max-width: 768px) {
        .info-grid { grid-template-columns: 1fr; gap: 16px; }
        .action-bar { flex-direction: column; align-items: stretch; }
        .action-bar .btn,
        .action-bar-right .btn { width: 100%; justify-content: center; }
        .action-bar-right { flex-direction: column; }
        .user-header { flex-direction: column; text-align: center; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .card-body { padding: 12px 16px; }
    }

    @media (max-width: 480px) {
        .user-avatar-large { width: 60px; height: 60px; font-size: 24px; }
        .user-header-info h2 { font-size: 18px; }
        .card-body { padding: 12px 14px; }
        .detail-row { font-size: 13px; }
    }
</style>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>