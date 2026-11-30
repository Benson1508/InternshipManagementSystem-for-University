<?php
// admin/users/assign_admin_rights.php - Assign admin rights to a user

// Define page title
$pageTitle = 'Faculty Admin Access';
$pageSubtitle = 'Grant or update administrator access for a university supervisor';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true); // Only main admin can assign admin rights

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

// Get user ID from URL
$userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($userId <= 0) {
    setFlash('error', 'Invalid user ID.');
    redirect(BASE_URL . '/public/admin/supervisors/list_supervisors.php');
}

// Only university supervisors can be promoted to administrator.
$user = dbFetchOne(
    "SELECT u.user_id, u.email, u.role, u.admin_scope, u.faculty_id, u.status,
            us.supervisor_id, us.full_name AS supervisor_name, us.title,
            us.department, us.faculty_id AS supervisor_faculty_id,
            f.faculty_name AS supervisor_faculty_name
     FROM users u
     JOIN university_supervisors us ON us.user_id = u.user_id
     LEFT JOIN faculties f ON f.faculty_id = us.faculty_id
     WHERE u.user_id = ? AND u.is_deleted = 0 AND u.status = 'active'
       AND us.status = 'active'
       AND u.role IN ('supervisor', 'admin')",
    [$userId]
);

if (!$user) {
    setFlash('error', 'Only an active university supervisor can be given administrator access.');
    redirect(BASE_URL . '/public/admin/supervisors/list_supervisors.php');
}

$faculties = !empty($user['supervisor_faculty_id'])
    ? dbFetchAll(
        "SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ? ORDER BY faculty_name",
        [(int)$user['supervisor_faculty_id']]
    )
    : dbFetchAll("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");

// Initialize variables
$errors = [];
$success = false;
$selectedFacultyId = (int)($user['admin_scope'] === 'faculty'
    ? ($user['faculty_id'] ?? 0)
    : ($user['supervisor_faculty_id'] ?? 0));

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Get form data
        $admin_scope = 'faculty';
        $faculty_id = isset($_POST['faculty_id']) ? (int)$_POST['faculty_id'] : 0;
        $selectedFacultyId = $faculty_id;
        
        // Validation
        if (empty($faculty_id)) {
            $errors[] = 'Please select a faculty for the faculty admin.';
        }
        if ($faculty_id > 0
            && !dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$faculty_id])) {
            $errors[] = 'Select a valid faculty.';
        }
        if (!empty($user['supervisor_faculty_id'])
            && $faculty_id !== (int)$user['supervisor_faculty_id']) {
            $errors[] = 'The Faculty Admin must be assigned to the supervisor’s registered faculty.';
        }
        
        // Check if trying to demote self
        if ($userId == $_SESSION['user_id']) {
            $errors[] = 'You cannot modify your own admin rights.';
        }
        
        // Check if user is already admin and we're just updating
        $isExistingAdmin = ($user['admin_scope'] === 'faculty');
        
        // If no errors, assign admin rights
        if (empty($errors)) {
            try {
                // Start transaction
                dbBeginTransaction();
                
                if ($isExistingAdmin) {
                    // Update existing admin
                    $updateData = [
                        'role' => 'supervisor',
                        'admin_scope' => $admin_scope,
                        'faculty_id' => $faculty_id
                    ];
                    
                    dbUpdate('users', $updateData, 'user_id = ?', [$userId]);
                    
                    // Log the action
                    logAction(
                        $_SESSION['user_id'],
                        'updated_admin_rights',
                        'user',
                        $userId,
                        "Updated Faculty Admin rights for faculty ID: {$faculty_id}"
                    );
                    
                } else {
                    // Promote to admin
                    $updateData = [
                        'role' => 'supervisor',
                        'admin_scope' => $admin_scope,
                        'faculty_id' => $faculty_id
                    ];
                    
                    dbUpdate('users', $updateData, 'user_id = ?', [$userId]);
                    
                    // Log the action
                    logAction(
                        $_SESSION['user_id'],
                        'promoted_to_admin',
                        'user',
                        $userId,
                        "Granted Faculty Admin access while retaining supervisor role; faculty ID: {$faculty_id}"
                    );
                }
                
                // Commit transaction
                dbCommit();
                
                $success = true;
                
                // Refresh user data
                $user = dbFetchOne(
                    "SELECT u.user_id, u.email, u.role, u.admin_scope, u.faculty_id, u.status,
                            us.supervisor_id, us.full_name AS supervisor_name, us.title,
                            us.department, us.faculty_id AS supervisor_faculty_id,
                            f.faculty_name AS supervisor_faculty_name
                     FROM users u
                     JOIN university_supervisors us ON us.user_id = u.user_id
                     LEFT JOIN faculties f ON f.faculty_id = us.faculty_id
                     WHERE u.user_id = ? AND u.is_deleted = 0",
                    [$userId]
                );
                $selectedFacultyId = (int)$user['faculty_id'];
                
                setFlash('success', 'Faculty Admin access updated successfully!');
                
            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred: ' . $e->getMessage();
                error_log('Error assigning admin rights: ' . $e->getMessage());
            }
        }
    }
}

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- ASSIGN ADMIN RIGHTS FORM -->
<!-- ============================================ -->

<div class="assign-admin-page">
    
    <!-- Error Messages -->
    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Please fix the following errors:</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?php echo htmlspecialchars($error); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- User Info Card -->
    <div class="card user-info-card">
        <div class="card-header">
            <h3 class="card-title">University Supervisor</h3>
        </div>
        <div class="card-body">
            <div class="user-info-grid">
                <div class="info-item">
                    <span class="info-label">Email:</span>
                    <span class="info-value"><?php echo htmlspecialchars($user['email']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Name:</span>
                    <span class="info-value"><?php echo htmlspecialchars(trim(($user['title'] ?? '') . ' ' . $user['supervisor_name'])); ?></span>
                </div>
                <?php if (!empty($user['department'])): ?>
                    <div class="info-item">
                        <span class="info-label">Department:</span>
                        <span class="info-value"><?php echo htmlspecialchars($user['department']); ?></span>
                    </div>
                <?php endif; ?>
                <div class="info-item">
                    <span class="info-label">Supervisor Faculty:</span>
                    <span class="info-value"><?php echo htmlspecialchars($user['supervisor_faculty_name'] ?? 'Not assigned'); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label">Current Role:</span>
                    <span class="info-value role-badge supervisor">University Supervisor</span>
                </div>
                <?php if ($user['admin_scope'] === 'faculty'): ?>
                    <div class="info-item">
                        <span class="info-label">Admin Scope:</span>
                        <span class="info-value scope-badge <?php echo $user['admin_scope']; ?>">
                            <?php echo ucfirst($user['admin_scope'] ?? 'N/A'); ?>
                        </span>
                    </div>
                    <?php if ($user['admin_scope'] === 'faculty' && $user['faculty_id']): ?>
                        <?php 
                        $faculty = dbFetchOne("SELECT faculty_name FROM faculties WHERE faculty_id = ?", [$user['faculty_id']]);
                        ?>
                        <div class="info-item">
                            <span class="info-label">Faculty:</span>
                            <span class="info-value"><?php echo htmlspecialchars($faculty['faculty_name'] ?? 'N/A'); ?></span>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
                <div class="info-item">
                    <span class="info-label">Status:</span>
                    <span class="info-value status-badge <?php echo $user['status']; ?>">
                        <?php echo ucfirst($user['status']); ?>
                    </span>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Assign Admin Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">
                <?php echo ($user['role'] === 'admin') ? 'Manage Faculty Admin Access' : 'Grant Faculty Admin Access'; ?>
            </h3>
            <span class="card-subtitle">
                Choose the access level for this university supervisor.
            </span>
        </div>
        
        <form method="POST" action="" class="admin-form">
            <?php echo csrfField(); ?>
            
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label">Administrator Access</label>
                    <div class="form-control" style="height:auto;">Faculty Admin — limited to one faculty</div>
                    <div class="form-hint">
                        The account remains a University Supervisor and keeps access to supervision duties.
                    </div>
                </div>
                
                <div class="form-group" id="facultySelectGroup">
                    <label class="form-label" for="faculty_id">
                        Faculty <span class="required">*</span>
                    </label>
                    <select id="faculty_id" name="faculty_id" class="form-control">
                        <option value="">Select a faculty...</option>
                        <?php foreach ($faculties as $fac): ?>
                            <option value="<?php echo $fac['faculty_id']; ?>" 
                                    <?php echo $selectedFacultyId === (int)$fac['faculty_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($fac['faculty_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">
                        <?php if (!empty($user['supervisor_faculty_name'])): ?>
                            This supervisor is registered under <?php echo htmlspecialchars($user['supervisor_faculty_name']); ?>.
                        <?php else: ?>
                            Choose the faculty this supervisor will administer.
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            
            <!-- Warning for demoting self -->
            <?php if ($userId == $_SESSION['user_id']): ?>
                <div class="alert alert-warning">
                    <div class="alert-content">
                        <span class="alert-icon"></span>
                        <div>
                            <strong>Warning!</strong>
                            <p>You are trying to modify your own admin rights. This action is not allowed for security reasons.</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Confirmation for promoting a supervisor -->
            <?php if ($user['role'] !== 'admin'): ?>
                <div class="alert alert-info">
                    <div class="alert-content">
                        <span class="alert-icon">ℹ</span>
                        <div>
                            <strong>Granting admin access changes this supervisor’s account role</strong>
                            <p>They will sign in as an administrator and receive the access shown above.</p>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary" <?php echo ($userId == $_SESSION['user_id']) ? 'disabled' : ''; ?>>
                    <span class="btn-icon"><?php echo ($user['role'] === 'admin') ? '' : '⭐'; ?></span>
                    <?php echo ($user['role'] === 'admin') ? 'Save Admin Access' : 'Grant Faculty Admin Access'; ?>
                </button>
                <a href="<?php echo BASE_URL; ?>/public/admin/supervisors/list_supervisors.php" class="btn btn-secondary">
                    Back to Supervisors
                </a>
            </div>
        </form>
    </div>
    
    <!-- Admin Permissions Info -->
    <div class="card permissions-card">
        <div class="card-header">
            <h3 class="card-title"> Admin Permissions Overview</h3>
        </div>
        <div class="card-body">
            <div class="permissions-grid">
                <div class="permission-group">
                    <h4> Main Admin</h4>
                    <ul>
                        <li> Full access to all system features</li>
                        <li> Can view and manage all students, employers, internships</li>
                        <li> Can manage all users (create, edit, delete, promote)</li>
                        <li> Can manage faculties</li>
                        <li> Can manage site settings</li>
                        <li> Can view all analytics and reports</li>
                        <li> Can approve all evaluations and reports</li>
                        <li> Can export all data</li>
                    </ul>
                </div>
                <div class="permission-group">
                    <h4> Faculty Admin</h4>
                    <ul>
                        <li> Access limited to their assigned faculty</li>
                        <li> Can view and manage students in their faculty</li>
                        <li> Can view employers with students in their faculty</li>
                        <li> Can manage internships for their faculty</li>
                        <li> Can approve evaluations for their faculty</li>
                        <li> Can view reports from their faculty</li>
                        <li> Can view analytics for their faculty</li>
                        <li> Cannot manage faculties or site settings</li>
                        <li> Cannot promote users</li>
                        <li> Cannot view data outside their faculty</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       ASSIGN ADMIN PAGE
       ========================================== */
    .assign-admin-page {
        max-width: 900px;
        margin: 0 auto;
    }
    
    /* ==========================================
       USER INFO CARD
       ========================================== */
    .user-info-card .card-body {
        padding: 16px 20px;
    }
    
    .user-info-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }
    
    .info-item {
        display: flex;
        align-items: center;
        gap: 8px;
        padding: 6px 0;
        border-bottom: 1px solid var(--border-color);
    }
    
    .info-item:last-child,
    .info-item:nth-last-child(2) {
        border-bottom: none;
    }
    
    .info-label {
        font-weight: 600;
        color: var(--secondary-text);
        min-width: 110px;
    }
    
    .info-value {
        color: var(--primary-text);
    }
    
    .role-badge {
        display: inline-block;
        padding: 2px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }
    
    .role-badge.admin {
        background: #EBF2FA;
        color: #2A4A6F;
    }
    
    .role-badge.employer {
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    .role-badge.student {
        background: #FDF7EB;
        color: #8A6D2A;
    }
    
    .scope-badge {
        display: inline-block;
        padding: 2px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }
    
    .scope-badge.main {
        background: #EBF2FA;
        color: #2A4A6F;
    }
    
    .scope-badge.faculty {
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    .status-badge {
        display: inline-block;
        padding: 2px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }
    
    .status-badge.active {
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    .status-badge.disabled {
        background: #FDF0ED;
        color: #8A4A3A;
    }
    
    /* ==========================================
       FORM
       ========================================== */
    .admin-form {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }
    
    .form-group {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    
    .form-label {
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
    }
    
    .required {
        color: var(--danger);
    }
    
    .form-hint {
        font-size: 12px;
        color: var(--secondary-text);
        margin-top: 2px;
        line-height: 1.5;
    }
    
    .form-control {
        padding: 10px 14px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        transition: all 0.2s ease;
        background: white;
        color: var(--primary-text);
        width: 100%;
    }
    
    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    
    select.form-control {
        cursor: pointer;
    }
    
    /* ==========================================
       PERMISSIONS CARD
       ========================================== */
    .permissions-card .card-body {
        padding: 16px 20px;
    }
    
    .permissions-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 24px;
    }
    
    .permission-group h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 10px 0;
        padding-bottom: 8px;
        border-bottom: 1px solid var(--border-color);
    }
    
    .permission-group ul {
        margin: 0;
        padding: 0;
        list-style: none;
    }
    
    .permission-group ul li {
        padding: 4px 0;
        font-size: 14px;
        color: var(--primary-text);
    }
    
    .permission-group ul li:before {
        content: '';
        margin-right: 6px;
    }
    
    /* ==========================================
       CARD
       ========================================== */
    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 0;
        margin-bottom: 20px;
        overflow: hidden;
    }
    
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 16px 20px;
        border-bottom: 1px solid var(--border-color);
        background: var(--page-bg);
        flex-wrap: wrap;
        gap: 8px;
    }
    
    .card-title {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
    }
    
    .card-subtitle {
        font-size: 13px;
        color: var(--secondary-text);
    }
    
    .card-body {
        padding: 16px 20px;
    }
    
    /* ==========================================
       FORM ACTIONS
       ========================================== */
    .form-actions {
        display: flex;
        gap: 12px;
        padding: 16px 0 0 0;
        border-top: 1px solid var(--border-color);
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
    
    .btn-primary {
        background: var(--accent-color);
        color: white;
        border-color: var(--accent-color);
    }
    
    .btn-primary:hover {
        background: var(--accent-dark);
        border-color: var(--accent-dark);
        color: white;
    }
    
    .btn-primary:disabled {
        opacity: 0.5;
        cursor: not-allowed;
    }
    
    .btn-secondary {
        background: var(--page-bg);
        color: var(--primary-text);
        border-color: var(--border-color);
    }
    
    .btn-secondary:hover {
        background: var(--border-color);
    }
    
    .btn-icon {
        font-size: 16px;
    }
    
    /* ==========================================
       ALERT
       ========================================== */
    .alert {
        padding: 12px 16px;
        border-radius: 8px;
        margin-bottom: 12px;
        border-left: 4px solid transparent;
    }
    
    .alert-danger {
        background: #FDF0ED;
        border-left-color: var(--danger);
        color: #8A4A3A;
    }
    
    .alert-warning {
        background: #FDF7EB;
        border-left-color: var(--warning);
        color: #8A6D2A;
    }
    
    .alert-info {
        background: #EBF2FA;
        border-left-color: var(--accent-color);
        color: #2A4A6F;
    }
    
    .alert-content {
        display: flex;
        gap: 12px;
        align-items: flex-start;
    }
    
    .alert-icon {
        font-size: 20px;
        flex-shrink: 0;
    }
    
    .alert-content ul {
        margin: 6px 0 0 20px;
        padding: 0;
    }
    
    .alert-content ul li {
        margin-bottom: 2px;
    }
    
    .alert-content p {
        margin: 4px 0 0 0;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .user-info-grid {
            grid-template-columns: 1fr;
        }
        
        .info-item {
            border-bottom: 1px solid var(--border-color);
            padding: 4px 0;
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .form-row {
            grid-template-columns: 1fr;
            gap: 12px;
        }
        
        .permissions-grid {
            grid-template-columns: 1fr;
            gap: 16px;
        }
        
        .form-actions {
            flex-direction: column;
        }
        
        .form-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .card-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .alert-content {
            flex-direction: column;
        }
    }
    
    @media (max-width: 480px) {
        .form-control {
            font-size: 13px;
            padding: 8px 12px;
        }
        
        .card-body {
            padding: 12px 14px;
        }
        
        .info-label {
            min-width: 80px;
            font-size: 13px;
        }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function toggleFacultySelect() {
    var facultyGroup = document.getElementById('facultySelectGroup');
    if (facultyGroup) facultyGroup.style.display = 'block';
}
document.addEventListener('DOMContentLoaded', toggleFacultySelect);
</script>

<?php
// Include footer
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>