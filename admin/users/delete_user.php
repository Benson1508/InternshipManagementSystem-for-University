<?php
// admin/users/delete_user.php - Soft delete user (confirmation page)

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

// Include configuration and functions
// NOTE: this file is 2 levels deep (admin/users/), so dirname(__DIR__, 2) is required.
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
    "SELECT user_id, email, role, admin_scope, faculty_id, status 
     FROM users 
     WHERE user_id = ? AND is_deleted = 0",
    [$userId]
);

if (!$user) {
    setFlash('error', 'User not found.');
    redirect(BASE_URL . '/admin/users/list_users.php');
}

// Faculty scope check
$facultyScope = getFacultyScope();
if ($facultyScope !== null) {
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
        setFlash('error', 'You do not have permission to delete this user.');
        redirect(BASE_URL . '/admin/users/list_users.php');
    }
}

// Check if trying to delete self
if ($userId == $_SESSION['user_id']) {
    setFlash('error', 'You cannot delete your own account.');
    redirect(BASE_URL . '/admin/users/list_users.php');
}

// Check if trying to delete the last main admin
if ($user['role'] === 'admin' && $user['admin_scope'] === 'main') {
    $mainAdminCount = dbFetchValue(
        "SELECT COUNT(*) FROM users 
         WHERE role = 'admin' AND admin_scope = 'main' 
         AND is_deleted = 0 AND user_id != ?",
        [$userId]
    );
    if ($mainAdminCount == 0) {
        setFlash('error', 'Cannot delete the last main administrator. Please assign another main admin first.');
        redirect(BASE_URL . '/admin/users/list_users.php');
    }
}

// Process deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['confirm'])) {
    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
    } else {
        try {
            dbBeginTransaction();

            dbUpdate(
                'users',
                [
                    'is_deleted' => 1,
                    'deleted_at' => date('Y-m-d H:i:s'),
                    'status'     => 'disabled'
                ],
                'user_id = ?',
                [$userId]
            );

            logAction(
                $_SESSION['user_id'],
                'deleted_user',
                'user',
                $userId,
                "Soft deleted user with email: {$user['email']} (Role: {$user['role']})"
            );

            dbCommit();

            setFlash('success', 'User deleted successfully.');
            redirect(BASE_URL . '/admin/users/list_users.php');

        } catch (Exception $e) {
            dbRollback();
            error_log('Error deleting user: ' . $e->getMessage());
            setFlash('error', 'An error occurred while deleting the user: ' . $e->getMessage());
        }
    }
}

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- DELETE USER CONFIRMATION -->
<!-- ============================================ -->

<div class="delete-user-page">

    <div class="card confirmation-card">
        <div class="card-header">
            <h3 class="card-title"> Delete User</h3>
        </div>

        <div class="card-body">
            <div class="warning-icon"></div>

            <h2>Are you sure you want to delete this user?</h2>

            <div class="user-details">
                <div class="detail-row">
                    <span class="detail-label">User ID:</span>
                    <span class="detail-value"><?php echo $user['user_id']; ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($user['email']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Role:</span>
                    <span class="detail-value role-badge <?php echo $user['role']; ?>">
                        <?php echo ucfirst($user['role']); ?>
                    </span>
                </div>
                <?php if ($user['role'] === 'admin'): ?>
                    <div class="detail-row">
                        <span class="detail-label">Admin Scope:</span>
                        <span class="detail-value"><?php echo ucfirst($user['admin_scope'] ?? 'N/A'); ?></span>
                    </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Status:</span>
                    <span class="detail-value status-badge <?php echo $user['status']; ?>">
                        <?php echo ucfirst($user['status']); ?>
                    </span>
                </div>
            </div>

            <div class="warning-message">
                <p><strong>This action cannot be undone!</strong></p>
                <ul>
                    <li>The user account will be soft-deleted</li>
                    <li>The user will not be able to log in</li>
                    <?php if ($user['role'] === 'admin'): ?>
                        <li><strong>Warning:</strong> This is an administrator account</li>
                    <?php endif; ?>
                    <?php if ($user['role'] === 'student'): ?>
                        <li>All associated student data will be preserved but hidden</li>
                    <?php endif; ?>
                    <?php if ($user['role'] === 'employer'): ?>
                        <li>All associated employer data will be preserved but hidden</li>
                    <?php endif; ?>
                </ul>
            </div>

            <form method="POST" action="" class="delete-form">
                <?php echo csrfField(); ?>
                <input type="hidden" name="confirm" value="1">

                <div class="form-actions">
                    <button type="submit" class="btn btn-danger">
                        <span class="btn-icon"></span> Confirm Delete
                    </button>
                    <a href="<?php echo BASE_URL; ?>/admin/users/list_users.php" class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Related Data Warning -->
    <div class="card related-data-card">
        <div class="card-header">
            <h3 class="card-title"> Related Data</h3>
        </div>
        <div class="card-body">
            <?php
            $relatedCounts = [];

            if ($user['role'] === 'student') {
                $student = dbFetchOne("SELECT student_id FROM students WHERE user_id = ?", [$userId]);
                if ($student) {
                    $internships = dbCount('internships', 'student_id = ? AND is_deleted = 0', [$student['student_id']]);
                    $evaluations = dbCount('evaluations', 'student_id = ?', [$student['student_id']]);
                    $reports     = dbCount('internship_reports', 'student_id = ?', [$student['student_id']]);

                    if ($internships > 0) $relatedCounts[] = "$internships internship(s)";
                    if ($evaluations > 0) $relatedCounts[] = "$evaluations evaluation(s)";
                    if ($reports > 0)     $relatedCounts[] = "$reports report(s)";
                }
            } elseif ($user['role'] === 'employer') {
                $employer = dbFetchOne("SELECT employer_id FROM employers WHERE user_id = ?", [$userId]);
                if ($employer) {
                    $internships   = dbCount('internships', 'employer_id = ? AND is_deleted = 0', [$employer['employer_id']]);
                    $evaluations   = dbCount('evaluations', 'employer_id = ?', [$employer['employer_id']]);
                    $opportunities = dbCount('internship_opportunities', 'employer_id = ?', [$employer['employer_id']]);

                    if ($internships > 0)   $relatedCounts[] = "$internships internship(s)";
                    if ($evaluations > 0)   $relatedCounts[] = "$evaluations evaluation(s)";
                    if ($opportunities > 0) $relatedCounts[] = "$opportunities opportunity(ies)";
                }
            }
            ?>

            <?php if (!empty($relatedCounts)): ?>
                <p>This user has the following related data that will be preserved:</p>
                <ul>
                    <?php foreach ($relatedCounts as $count): ?>
                        <li>• <?php echo $count; ?></li>
                    <?php endforeach; ?>
                </ul>
                <p class="note">All related data will remain in the system but will be hidden from the user.</p>
            <?php else: ?>
                <p>This user has no related data.</p>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .delete-user-page { max-width: 700px; margin: 0 auto; }

    .confirmation-card .card-body {
        text-align: center;
        padding: 30px 24px;
    }

    .warning-icon { font-size: 64px; margin-bottom: 16px; }

    .confirmation-card h2 {
        font-size: 22px;
        color: var(--primary-text);
        margin-bottom: 24px;
    }

    .user-details {
        background: var(--page-bg);
        border-radius: 8px;
        padding: 16px 20px;
        margin-bottom: 24px;
        text-align: left;
        border: 1px solid var(--border-color);
    }

    .detail-row {
        display: flex;
        padding: 6px 0;
        border-bottom: 1px solid var(--border-color);
    }

    .detail-row:last-child { border-bottom: none; }

    .detail-label {
        font-weight: 600;
        color: var(--secondary-text);
        min-width: 120px;
    }

    .detail-value { color: var(--primary-text); }

    .role-badge, .status-badge {
        display: inline-block;
        padding: 2px 12px;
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

    .warning-message {
        background: #FDF0ED;
        border: 1px solid var(--danger);
        border-radius: 8px;
        padding: 16px 20px;
        margin-bottom: 24px;
        text-align: left;
    }

    .warning-message p {
        color: #8A4A3A;
        margin: 0 0 8px 0;
        font-weight: 600;
    }

    .warning-message ul {
        margin: 0;
        padding: 0 0 0 20px;
        color: #8A4A3A;
    }

    .warning-message ul li { margin-bottom: 4px; }

    .delete-form { display: flex; flex-direction: column; }

    .form-actions {
        display: flex;
        gap: 12px;
        justify-content: center;
        flex-wrap: wrap;
    }

    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 10px 24px;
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

    .btn-danger    { background: var(--danger); color: white; border-color: var(--danger); }
    .btn-danger:hover { background: #C0705A; border-color: #C0705A; color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-icon { font-size: 16px; }

    .related-data-card .card-body { padding: 16px 20px; }
    .related-data-card p { color: var(--primary-text); margin-bottom: 8px; }
    .related-data-card ul { margin: 0 0 8px 0; padding: 0 0 0 20px; color: var(--secondary-text); }
    .related-data-card ul li { margin-bottom: 2px; }
    .note { font-size: 13px; color: var(--secondary-text); font-style: italic; }

    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        overflow: hidden;
        margin-bottom: 20px;
    }

    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 20px;
        border-bottom: 1px solid var(--border-color);
        background: var(--page-bg);
    }

    .card-title { font-size: 16px; font-weight: 600; color: var(--primary-text); margin: 0; }

    @media (max-width: 600px) {
        .confirmation-card .card-body { padding: 20px 16px; }
        .detail-row { flex-direction: column; gap: 2px; }
        .detail-label { min-width: auto; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .confirmation-card h2 { font-size: 18px; }
        .warning-icon { font-size: 48px; }
    }
</style>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>