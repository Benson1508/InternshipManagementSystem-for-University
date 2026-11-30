<?php
// admin/faculties/add_faculty.php - Add new faculty

// Define page title
$pageTitle = 'Add Faculty';
$pageSubtitle = 'Create a new faculty in the system';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true); // Only main admin can manage faculties

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

// Initialize variables
$errors = [];
$success = false;
$newFacultyId = null;

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Get form data
        $faculty_name = trim($_POST['faculty_name'] ?? '');
        
        // Validation
        if (empty($faculty_name)) {
            $errors[] = 'Faculty name is required.';
        } elseif (strlen($faculty_name) < 3) {
            $errors[] = 'Faculty name must be at least 3 characters long.';
        }
        
        // Check if faculty already exists
        if (empty($errors)) {
            $existing = dbFetchOne(
                "SELECT faculty_id FROM faculties WHERE LOWER(faculty_name) = LOWER(?)",
                [$faculty_name]
            );
            if ($existing) {
                $errors[] = 'A faculty with this name already exists.';
            }
        }
        
        // If no errors, create the faculty
        if (empty($errors)) {
            try {
                // Start transaction
                dbBeginTransaction();
                
                // Insert faculty
                $facultyId = dbInsert('faculties', [
                    'faculty_name' => $faculty_name,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
                
                if (!$facultyId) {
                    throw new Exception('Failed to create faculty.');
                }
                
                $newFacultyId = $facultyId;
                
                // Log the action
                logAction(
                    $_SESSION['user_id'],
                    'created_faculty',
                    'faculty',
                    $facultyId,
                    "Created faculty: {$faculty_name}"
                );
                
                // Commit transaction
                dbCommit();
                
                $success = true;
                
                // Clear form data for new entry
                $_POST = [];
                
                setFlash('success', 'Faculty created successfully!');
                
            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred while creating the faculty: ' . $e->getMessage();
                error_log('Error creating faculty: ' . $e->getMessage());
            }
        }
    }
}

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- ADD FACULTY FORM -->
<!-- ============================================ -->

<div class="add-faculty-page">
    
    <!-- Success Message -->
    <?php if ($success && $newFacultyId): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Faculty created successfully!</strong>
                    <p>The faculty has been added to the system.</p>
                    <div class="alert-actions">
                        <a href="<?php echo BASE_URL; ?>/admin/faculties/list_faculties.php" class="btn btn-primary btn-sm">
                            View All Faculties
                        </a>
                        <a href="<?php echo BASE_URL; ?>/admin/faculties/add_faculty.php" class="btn btn-secondary btn-sm">
                            Add Another
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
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
    
    <!-- Add Faculty Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Create New Faculty</h3>
            <span class="card-subtitle">Add a new faculty to the system</span>
        </div>
        
        <form method="POST" action="" class="faculty-form">
            <?php echo csrfField(); ?>
            
            <div class="form-group">
                <label class="form-label" for="faculty_name">
                    Faculty Name <span class="required">*</span>
                </label>
                <input type="text" 
                       id="faculty_name" 
                       name="faculty_name" 
                       class="form-control <?php echo isset($errors) && in_array('Faculty name is required.', $errors) ? 'error' : ''; ?>"
                       value="<?php echo htmlspecialchars($_POST['faculty_name'] ?? ''); ?>"
                       placeholder="e.g., Faculty of Science"
                       required
                       autofocus>
                <div class="form-hint">Enter the full name of the faculty (e.g., Faculty of Engineering)</div>
            </div>
            
            <!-- Current Faculties List -->
            <div class="current-faculties">
                <h4>Existing Faculties</h4>
                <?php
                $faculties = dbFetchAll("SELECT faculty_id, faculty_name, created_at FROM faculties ORDER BY faculty_name");
                if (!empty($faculties)):
                ?>
                <div class="faculties-list">
                    <?php foreach ($faculties as $fac): ?>
                        <div class="faculty-item">
                            <span class="faculty-name"><?php echo htmlspecialchars($fac['faculty_name']); ?></span>
                            <span class="faculty-meta">Added: <?php echo formatDate($fac['created_at'], 'd M Y'); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <p class="text-muted">No faculties have been created yet.</p>
                <?php endif; ?>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Create Faculty
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/faculties/list_faculties.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
    
    <!-- Info Card -->
    <div class="info-card">
        <div class="info-icon">ℹ</div>
        <div class="info-content">
            <h4>About Faculties</h4>
            <ul>
                <li>Faculties are used to group students and assign faculty administrators</li>
                <li>Students are assigned to a faculty when an administrator uploads their account</li>
                <li>Faculty administrators can only see students in their assigned faculty</li>
                <li>Faculties can be managed by Main Administrators only</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       ADD FACULTY PAGE
       ========================================== */
    .add-faculty-page {
        max-width: 700px;
        margin: 0 auto;
    }
    
    /* ==========================================
       FORM
       ========================================== */
    .faculty-form {
        display: flex;
        flex-direction: column;
        gap: 20px;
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
    }
    
    .form-control {
        padding: 10px 14px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 15px;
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
    
    .form-control.error {
        border-color: var(--danger);
    }
    
    /* ==========================================
       CURRENT FACULTIES
       ========================================== */
    .current-faculties {
        padding: 16px;
        background: var(--page-bg);
        border-radius: 8px;
        border: 1px solid var(--border-color);
    }
    
    .current-faculties h4 {
        font-size: 13px;
        font-weight: 600;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.3px;
        margin: 0 0 12px 0;
    }
    
    .faculties-list {
        display: flex;
        flex-direction: column;
        gap: 6px;
    }
    
    .faculty-item {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 8px 12px;
        background: var(--card-bg);
        border-radius: 6px;
        border: 1px solid var(--border-color);
        font-size: 14px;
    }
    
    .faculty-name {
        font-weight: 500;
        color: var(--primary-text);
    }
    
    .faculty-meta {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    /* ==========================================
       FORM ACTIONS
       ========================================== */
    .form-actions {
        display: flex;
        gap: 12px;
        padding-top: 16px;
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
    
    .btn-secondary {
        background: var(--page-bg);
        color: var(--primary-text);
        border-color: var(--border-color);
    }
    
    .btn-secondary:hover {
        background: var(--border-color);
    }
    
    .btn-sm {
        padding: 6px 14px;
        font-size: 12px;
    }
    
    .btn-icon {
        font-size: 16px;
    }
    
    /* ==========================================
       ALERT
       ========================================== */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
    }
    
    .alert-success {
        background: #EDF7F3;
        border-left-color: var(--success);
        color: #2D6B56;
    }
    
    .alert-danger {
        background: #FDF0ED;
        border-left-color: var(--danger);
        color: #8A4A3A;
    }
    
    .alert-content {
        display: flex;
        gap: 12px;
        align-items: flex-start;
    }
    
    .alert-icon {
        font-size: 24px;
        flex-shrink: 0;
    }
    
    .alert-content ul {
        margin: 6px 0 0 20px;
        padding: 0;
    }
    
    .alert-content ul li {
        margin-bottom: 2px;
    }
    
    .alert-actions {
        display: flex;
        gap: 10px;
        margin-top: 12px;
        flex-wrap: wrap;
    }
    
    /* ==========================================
       INFO CARD
       ========================================== */
    .info-card {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        background: #EBF2FA;
        border-radius: 12px;
        padding: 16px 20px;
        margin-top: 20px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    
    .info-icon {
        font-size: 24px;
        flex-shrink: 0;
    }
    
    .info-content h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 6px 0;
    }
    
    .info-content ul {
        margin: 0;
        padding: 0 0 0 20px;
        font-size: 14px;
        color: var(--secondary-text);
    }
    
    .info-content ul li {
        margin-bottom: 4px;
    }
    
    /* ==========================================
       CARD
       ========================================== */
    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 20px 24px;
        margin-bottom: 20px;
    }
    
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 16px;
        padding-bottom: 12px;
        border-bottom: 1px solid var(--border-color);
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
    
    .text-muted {
        color: var(--secondary-text);
        font-style: italic;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .add-faculty-page {
            padding: 0 8px;
        }
        
        .card {
            padding: 16px;
        }
        
        .card-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .form-actions {
            flex-direction: column;
        }
        
        .form-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .alert-content {
            flex-direction: column;
        }
        
        .alert-actions {
            flex-direction: column;
        }
        
        .alert-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .faculty-item {
            flex-direction: column;
            align-items: flex-start;
            gap: 4px;
        }
        
        .info-card {
            flex-direction: column;
        }
    }
    
    @media (max-width: 480px) {
        .form-control {
            font-size: 14px;
            padding: 8px 12px;
        }
        
        .current-faculties {
            padding: 12px;
        }
    }
</style>

<?php
// Include footer
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>