<?php
// admin/users/edit_user.php - Edit user details
// Scoped: a faculty admin can only edit students and faculty admins
// from their own faculty. Employers are edited by main admins.

$pageTitle = 'Edit User';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// ============================================
// Faculty scope
// ============================================
$facultyScope = getFacultyScope();
$isMainAdmin  = ($facultyScope === null);

$pageSubtitle = $isMainAdmin
    ? 'Update user account details'
    : 'Update student or faculty admin details in your faculty';

$userId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($userId <= 0) {
    setFlash('error', 'Invalid user ID.');
    redirect(BASE_URL . '/admin/users/list_users.php');
    exit;
}

$user = dbFetchOne(
    "SELECT user_id, email, role, admin_scope, faculty_id, status,
            force_password_change, created_at, created_by
     FROM users
     WHERE user_id = ? AND is_deleted = 0",
    [$userId]
);

if (!$user) {
    setFlash('error', 'User not found.');
    redirect(BASE_URL . '/admin/users/list_users.php');
    exit;
}

// ============================================
// Faculty scope guard
// ============================================
if (!$isMainAdmin) {
    $allowed = false;

    if ($user['role'] === 'admin'
        && $user['admin_scope'] === 'faculty'
        && (int)$user['faculty_id'] === (int)$facultyScope) {
        $allowed = true;
    } elseif ($user['role'] === 'student') {
        $st = dbFetchOne(
            "SELECT faculty_id FROM students WHERE user_id = ?",
            [$userId]
        );
        if ($st && (int)$st['faculty_id'] === (int)$facultyScope) {
            $allowed = true;
        }
    }

    if (!$allowed) {
        setFlash('error', 'You do not have permission to edit this user.');
        redirect(BASE_URL . '/admin/users/list_users.php');
        exit;
    }
}

// Prevent editing the last main admin
$isLastMainAdmin = false;
if ($user['role'] === 'admin' && $user['admin_scope'] === 'main') {
    $otherMainAdmins = dbFetchValue(
        "SELECT COUNT(*) FROM users
         WHERE role = 'admin' AND admin_scope = 'main'
           AND is_deleted = 0 AND user_id != ?",
        [$userId]
    );
    $isLastMainAdmin = ($otherMainAdmins == 0);
}

// Role-specific details
$studentDetails  = null;
$employerDetails = null;

if ($user['role'] === 'student') {
    $studentDetails = dbFetchOne("SELECT * FROM students WHERE user_id = ?", [$userId]);
} elseif ($user['role'] === 'employer') {
    $employerDetails = dbFetchOne("SELECT * FROM employers WHERE user_id = ?", [$userId]);
}

// Faculties
if ($isMainAdmin) {
    $faculties = dbFetchAll("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");
} else {
    $faculties = dbFetchAll(
        "SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ?",
        [$facultyScope]
    );
}

$errors  = [];
$success = false;

// ============================================
// POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $email  = trim($_POST['email'] ?? '');
        $status = trim($_POST['status'] ?? 'active');

        $student_number      = trim($_POST['student_number'] ?? '');
        $registration_number = trim($_POST['registration_number'] ?? '');
        $full_name           = trim($_POST['full_name'] ?? '');
        $course              = trim($_POST['course'] ?? '');
        $phone               = trim($_POST['phone'] ?? '');
        $student_faculty_id  = isset($_POST['student_faculty_id']) ? (int)$_POST['student_faculty_id'] : 0;

        $company_name  = trim($_POST['company_name'] ?? '');
        $industry      = trim($_POST['industry'] ?? '');
        $contact_name  = trim($_POST['contact_name'] ?? '');
        $contact_phone = trim($_POST['contact_phone'] ?? '');
        $website       = trim($_POST['website'] ?? '');
        $address       = trim($_POST['address'] ?? '');
        $consent_listed = isset($_POST['consent_listed']) ? 1 : 0;

        if (empty($email)) {
            $errors[] = 'Email is required.';
        } elseif (!validateEmail($email)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (empty($errors) && $email !== $user['email']) {
            $existingUser = getUserByEmail($email);
            if ($existingUser && $existingUser['user_id'] != $userId) {
                $errors[] = 'A user with this email already exists.';
            }
        }

        if ($user['role'] === 'student') {
            // Faculty admin must keep student in their own faculty
            if (!$isMainAdmin) {
                $student_faculty_id = (int)$facultyScope;
            }

            if (empty($student_number)) {
                $errors[] = 'Student number is required.';
            } elseif (!validateStudentNumber($student_number)) {
                $errors[] = 'Student number must be exactly 10 digits.';
            }

            if (empty($registration_number)) {
                $errors[] = 'Registration number is required.';
            } elseif (!validateRegistrationNumber($registration_number)) {
                $errors[] = 'Invalid registration number format.';
            }

            if (empty($full_name)) $errors[] = 'Full name is required.';
            if (empty($course))    $errors[] = 'Course is required.';
            if (empty($student_faculty_id)) $errors[] = 'Please select a faculty.';

            if (empty($phone)) {
                $errors[] = 'Phone number is required.';
            } elseif (!validatePhone($phone)) {
                $errors[] = 'Please enter a valid phone number.';
            }

            if (empty($errors) && $studentDetails && $student_number !== $studentDetails['student_number']) {
                $dupe = dbFetchOne("SELECT student_id FROM students WHERE student_number = ?", [$student_number]);
                if ($dupe && $dupe['student_id'] != $studentDetails['student_id']) {
                    $errors[] = 'A student with this student number already exists.';
                }
            }

            if (empty($errors) && $studentDetails && $registration_number !== $studentDetails['registration_number']) {
                $dupe = dbFetchOne("SELECT student_id FROM students WHERE registration_number = ?", [$registration_number]);
                if ($dupe && $dupe['student_id'] != $studentDetails['student_id']) {
                    $errors[] = 'A student with this registration number already exists.';
                }
            }
        } elseif ($user['role'] === 'employer') {
            if (!$isMainAdmin) {
                $errors[] = 'You are not allowed to edit employers.';
            } else {
                if (empty($company_name)) $errors[] = 'Company name is required.';
                if (empty($industry))     $errors[] = 'Industry is required.';
                if (empty($contact_name)) $errors[] = 'Contact name is required.';
                if (empty($contact_phone)) {
                    $errors[] = 'Contact phone is required.';
                } elseif (!validatePhone($contact_phone)) {
                    $errors[] = 'Please enter a valid phone number.';
                }
            }
        }

        if (empty($errors)) {
            try {
                dbBeginTransaction();

                dbUpdate(
                    'users',
                    ['email' => $email, 'status' => $status],
                    'user_id = ?',
                    [$userId]
                );

                if ($user['role'] === 'student') {
                    dbUpdate(
                        'students',
                        [
                            'student_number'      => $student_number,
                            'registration_number' => $registration_number,
                            'full_name'           => $full_name,
                            'course'              => $course,
                            'faculty_id'          => $student_faculty_id,
                            'phone'               => $phone,
                            'email'               => $email,
                        ],
                        'user_id = ?',
                        [$userId]
                    );
                } elseif ($user['role'] === 'employer' && $isMainAdmin) {
                    dbUpdate(
                        'employers',
                        [
                            'company_name'   => $company_name,
                            'industry'       => $industry,
                            'contact_name'   => $contact_name,
                            'contact_email'  => $email,
                            'contact_phone'  => $contact_phone,
                            'website'        => $website ?: null,
                            'address'        => $address ?: null,
                            'consent_listed' => $consent_listed,
                        ],
                        'user_id = ?',
                        [$userId]
                    );
                }

                logAction(
                    $_SESSION['user_id'],
                    'updated_user',
                    'user',
                    $userId,
                    "Updated user details for email: {$email} (Role: {$user['role']})"
                );

                dbCommit();
                $success = true;

                // Refresh
                $user = dbFetchOne(
                    "SELECT user_id, email, role, admin_scope, faculty_id, status,
                            force_password_change, created_at, created_by
                     FROM users
                     WHERE user_id = ? AND is_deleted = 0",
                    [$userId]
                );

                if ($user['role'] === 'student') {
                    $studentDetails = dbFetchOne("SELECT * FROM students WHERE user_id = ?", [$userId]);
                } elseif ($user['role'] === 'employer') {
                    $employerDetails = dbFetchOne("SELECT * FROM employers WHERE user_id = ?", [$userId]);
                }

                setFlash('success', 'User updated successfully!');

            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred while updating the user.';
                error_log('Error updating user: ' . $e->getMessage());
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="edit-user-page">

    <div class="action-bar">
        <a href="<?php echo BASE_URL; ?>/admin/users/view_user.php?id=<?php echo (int)$userId; ?>" class="btn btn-secondary">
            ← Back to User
        </a>
        <a href="<?php echo BASE_URL; ?>/admin/users/list_users.php" class="btn btn-secondary">
            All Users
        </a>
    </div>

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

    <?php if ($success): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>User updated successfully!</strong>
                    <p>The user details have been saved.</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($isLastMainAdmin): ?>
        <div class="alert alert-warning">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>This is the last Main Admin account.</strong>
                    <p>You cannot disable or delete it. Assign another main admin first if you need to change this account.</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Edit User</h3>
            <span class="card-subtitle">
                Role: <strong><?php echo ucfirst(htmlspecialchars($user['role'])); ?></strong>
            </span>
        </div>

        <form method="POST" action="" class="user-form">
            <?php echo csrfField(); ?>

            <h4 class="form-section-title">Basic Information</h4>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="email">
                        Email Address <span class="required">*</span>
                    </label>
                    <input type="email" id="email" name="email" class="form-control"
                           value="<?php echo htmlspecialchars($user['email']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="status">Account Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="active"   <?php echo ($user['status'] === 'active')   ? 'selected' : ''; ?>>Active</option>
                        <option value="disabled" <?php echo ($user['status'] === 'disabled') ? 'selected' : ''; ?>>Disabled</option>
                    </select>
                    <div class="form-hint">Set to 'Disabled' to prevent login</div>
                </div>
            </div>

            <?php if ($user['role'] === 'student' && $studentDetails): ?>
                <h4 class="form-section-title">Student Information</h4>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="student_number">
                            Student Number <span class="required">*</span>
                        </label>
                        <input type="text" id="student_number" name="student_number" class="form-control"
                               value="<?php echo htmlspecialchars($studentDetails['student_number']); ?>"
                               pattern="[0-9]{10}">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="registration_number">
                            Registration Number <span class="required">*</span>
                        </label>
                        <input type="text" id="registration_number" name="registration_number" class="form-control"
                               value="<?php echo htmlspecialchars($studentDetails['registration_number']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="full_name">
                            Full Name <span class="required">*</span>
                        </label>
                        <input type="text" id="full_name" name="full_name" class="form-control"
                               value="<?php echo htmlspecialchars($studentDetails['full_name']); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="course">
                            Course <span class="required">*</span>
                        </label>
                        <input type="text" id="course" name="course" class="form-control"
                               value="<?php echo htmlspecialchars($studentDetails['course']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="student_faculty_id">
                            Faculty <span class="required">*</span>
                        </label>
                        <select id="student_faculty_id" name="student_faculty_id" class="form-control"
                                <?php echo $isMainAdmin ? '' : 'disabled'; ?> required>
                            <option value="">Select a faculty...</option>
                            <?php foreach ($faculties as $fac): ?>
                                <option value="<?php echo (int)$fac['faculty_id']; ?>"
                                        <?php echo ($studentDetails['faculty_id'] == $fac['faculty_id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($fac['faculty_name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if (!$isMainAdmin): ?>
                            <input type="hidden" name="student_faculty_id" value="<?php echo (int)$facultyScope; ?>">
                            <div class="form-hint">Locked to your faculty.</div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="phone">
                            Phone Number <span class="required">*</span>
                        </label>
                        <input type="tel" id="phone" name="phone" class="form-control"
                               value="<?php echo htmlspecialchars($studentDetails['phone']); ?>"
                               inputmode="numeric" pattern="[0-9]{10}" minlength="10" maxlength="10"
                               title="Enter exactly 10 digits">
                    </div>
                </div>
            <?php endif; ?>

            <?php if ($user['role'] === 'employer' && $employerDetails && $isMainAdmin): ?>
                <h4 class="form-section-title">Employer Information</h4>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="company_name">
                            Company Name <span class="required">*</span>
                        </label>
                        <input type="text" id="company_name" name="company_name" class="form-control"
                               value="<?php echo htmlspecialchars($employerDetails['company_name']); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="industry">
                            Industry <span class="required">*</span>
                        </label>
                        <input type="text" id="industry" name="industry" class="form-control"
                               value="<?php echo htmlspecialchars($employerDetails['industry']); ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="contact_name">
                            Contact Name <span class="required">*</span>
                        </label>
                        <input type="text" id="contact_name" name="contact_name" class="form-control"
                               value="<?php echo htmlspecialchars($employerDetails['contact_name']); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contact_phone">
                            Contact Phone <span class="required">*</span>
                        </label>
                        <input type="tel" id="contact_phone" name="contact_phone" class="form-control"
                               value="<?php echo htmlspecialchars($employerDetails['contact_phone']); ?>"
                               inputmode="numeric" pattern="[0-9]{10}" minlength="10" maxlength="10"
                               title="Enter exactly 10 digits">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="website">Website</label>
                        <input type="url" id="website" name="website" class="form-control"
                               value="<?php echo htmlspecialchars($employerDetails['website'] ?? ''); ?>">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="address">Address</label>
                        <input type="text" id="address" name="address" class="form-control"
                               value="<?php echo htmlspecialchars($employerDetails['address'] ?? ''); ?>">
                    </div>
                </div>

                <div class="form-group checkbox-group">
                    <label class="checkbox-label">
                        <input type="checkbox" name="consent_listed" value="1"
                               <?php echo $employerDetails['consent_listed'] ? 'checked' : ''; ?>>
                        <span>Consent to be listed on the public partner companies page</span>
                    </label>
                </div>
            <?php endif; ?>

            <div class="account-info">
                <div class="account-info-item">
                    <span class="account-info-label">User ID:</span>
                    <span class="account-info-value"><?php echo (int)$user['user_id']; ?></span>
                </div>
                <div class="account-info-item">
                    <span class="account-info-label">Role:</span>
                    <span class="account-info-value">
                        <span class="role-badge <?php echo htmlspecialchars($user['role']); ?>">
                            <?php echo ucfirst(htmlspecialchars($user['role'])); ?>
                        </span>
                    </span>
                </div>
                <div class="account-info-item">
                    <span class="account-info-label">Force Password Change:</span>
                    <span class="account-info-value <?php echo $user['force_password_change'] ? 'text-warning' : 'text-success'; ?>">
                        <?php echo $user['force_password_change'] ? 'Yes' : 'No'; ?>
                    </span>
                </div>
                <div class="account-info-item">
                    <span class="account-info-label">Created:</span>
                    <span class="account-info-value"><?php echo formatDateTime($user['created_at']); ?></span>
                </div>
            </div>

            <?php if ($user['role'] !== 'admin' && $isMainAdmin): ?>
                <div class="reset-password-section">
                    <h4> Reset Password</h4>
                    <p>Generate a new temporary password for this user. This will force them to change it on next login.</p>
                    <button type="button" class="btn btn-warning"
                            onclick="resetPassword(<?php echo (int)$user['user_id']; ?>)">
                        Reset Password
                    </button>
                    <div id="resetPasswordResult" style="margin-top: 10px;"></div>
                </div>
            <?php endif; ?>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Save Changes
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/users/view_user.php?id=<?php echo (int)$userId; ?>"
                   class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<style>
    .edit-user-page { max-width: 900px; margin: 0 auto; }
    .action-bar {
        display: flex; justify-content: space-between; align-items: center;
        margin-bottom: 20px; gap: 10px; flex-wrap: wrap;
    }
    .user-form { display: flex; flex-direction: column; gap: 16px; }
    .form-section-title {
        font-size: 14px; font-weight: 600; color: var(--secondary-text);
        text-transform: uppercase; letter-spacing: 0.5px;
        margin: 8px 0 4px 0; padding-bottom: 6px;
        border-bottom: 1px solid var(--border-color);
    }
    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }
    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        background: white; color: var(--primary-text); width: 100%;
        transition: all 0.2s ease;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    .form-control:disabled { background: var(--page-bg); cursor: not-allowed; }
    select.form-control { cursor: pointer; }
    .checkbox-group { padding: 8px 0; }
    .checkbox-label {
        display: flex; align-items: center; gap: 10px;
        font-size: 14px; color: var(--primary-text); cursor: pointer;
    }
    .checkbox-label input[type="checkbox"] {
        width: 18px; height: 18px; cursor: pointer; accent-color: var(--accent-color);
    }
    .account-info {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 8px 20px; padding: 12px 16px;
        background: var(--page-bg); border-radius: 8px;
        border: 1px solid var(--border-color);
    }
    .account-info-item { display: flex; gap: 6px; font-size: 14px; }
    .account-info-label { color: var(--secondary-text); font-weight: 500; }
    .account-info-value { color: var(--primary-text); font-weight: 500; }
    .role-badge {
        display: inline-block; padding: 2px 12px; border-radius: 50px;
        font-size: 12px; font-weight: 600; text-transform: capitalize;
    }
    .role-badge.admin    { background: #EBF2FA; color: #2A4A6F; }
    .role-badge.employer { background: #EDF7F3; color: #2D6B56; }
    .role-badge.student  { background: #FDF7EB; color: #8A6D2A; }
    .text-warning { color: var(--warning); }
    .text-success { color: var(--success); }
    .reset-password-section {
        padding: 16px; background: #FDF7EB;
        border-radius: 8px; border: 1px solid #E4B75B;
        display: flex; flex-direction: column; gap: 8px;
    }
    .reset-password-section h4 {
        font-size: 15px; font-weight: 600;
        color: var(--primary-text); margin: 0;
    }
    .reset-password-section p { font-size: 14px; color: var(--secondary-text); margin: 0; }
    .form-actions {
        display: flex; gap: 12px; padding-top: 16px;
        border-top: 1px solid var(--border-color); flex-wrap: wrap;
    }
    .card {
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 20px 24px; margin-bottom: 20px;
    }
    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        margin-bottom: 16px; padding-bottom: 12px;
        border-bottom: 1px solid var(--border-color);
        flex-wrap: wrap; gap: 8px;
    }
    .card-title { font-size: 16px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 13px; color: var(--secondary-text); }
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 10px 24px; border-radius: 8px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-warning { background: var(--warning); color: var(--primary-text); border-color: var(--warning); }
    .btn-warning:hover { background: #D4A94A; border-color: #D4A94A; }
    .btn-icon { font-size: 16px; }

    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
    }
    .alert-danger  { background: #FDF0ED; border-left-color: var(--danger);  color: #8A4A3A; }
    .alert-success { background: #EDF7F3; border-left-color: var(--success); color: #2D6B56; }
    .alert-warning { background: #FDF7EB; border-left-color: var(--warning); color: #8A6D2A; }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }
    .alert-content ul li { margin-bottom: 2px; }
    .alert-content p { margin: 4px 0 0 0; }

    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .account-info { grid-template-columns: 1fr; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card { padding: 16px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .alert-content { flex-direction: column; }
        .reset-password-section .btn { width: 100%; justify-content: center; }
    }
    @media (max-width: 480px) {
        .form-control { font-size: 13px; padding: 8px 12px; }
        .card { padding: 12px; }
        .account-info-item { font-size: 13px; }
    }
</style>

<script>
function resetPassword(userId) {
    if (!confirm('Reset the password for this user? They will be forced to change it on next login.')) return;

    var resultDiv = document.getElementById('resetPasswordResult');
    resultDiv.innerHTML = '<div style="color: var(--secondary-text);">⏳ Generating new password...</div>';

    var btn = document.querySelector('.reset-password-section .btn');
    btn.disabled = true;
    btn.textContent = 'Processing...';

    var xhr = new XMLHttpRequest();
    xhr.open('POST', '<?php echo BASE_URL; ?>/admin/users/ajax_reset_password.php', true);
    xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    xhr.onload = function() {
        btn.disabled = false;
        btn.textContent = 'Reset Password';
        if (xhr.status === 200) {
            try {
                var response = JSON.parse(xhr.responseText);
                if (response.success) {
                    resultDiv.innerHTML =
                        '<div style="background:#EDF7F3; border:1px solid #7FB69E; padding:12px; border-radius:8px;">' +
                            '<strong> Password reset successfully!</strong>' +
                            '<div style="margin-top:8px;">New temporary password: ' +
                            '<code style="background:white; padding:2px 8px; border-radius:4px;">' +
                            response.password + '</code></div>' +
                            '<div style="margin-top:8px; font-size:13px; color:#2D6B56;">' +
                            'Share this password with the user through a secure channel.</div>' +
                        '</div>';
                } else {
                    resultDiv.innerHTML = '<div style="color:#8A4A3A;"> ' + response.message + '</div>';
                }
            } catch (e) {
                resultDiv.innerHTML = '<div style="color:#8A4A3A;"> An error occurred. Please try again.</div>';
            }
        } else {
            resultDiv.innerHTML = '<div style="color:#8A4A3A;"> Server error. Please try again.</div>';
        }
    };
    xhr.onerror = function() {
        btn.disabled = false;
        btn.textContent = 'Reset Password';
        resultDiv.innerHTML = '<div style="color:#8A4A3A;"> Network error. Please try again.</div>';
    };
    xhr.send('user_id=' + userId + '&csrf_token=<?php echo generateCsrfToken(); ?>');
}
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>