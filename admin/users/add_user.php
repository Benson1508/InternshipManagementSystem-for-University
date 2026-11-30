<?php
// admin/users/add_user.php - Add new user
// Administrator access is granted only through university supervisor records.

$pageTitle = 'Add User';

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
    ? 'Create a new user account in the system'
    : 'Create a student in your faculty';

// Which roles can this admin create?
$allowedRoles = $isMainAdmin
    ? ['employer', 'student']
    : ['student'];

// Pre-selected role from URL — must be allowed
$selectedRole = isset($_GET['role']) ? trim($_GET['role']) : '';
if (!in_array($selectedRole, $allowedRoles, true)) {
    $selectedRole = '';
}

// Faculties dropdown — faculty admins only see their own
if ($isMainAdmin) {
    $faculties = dbFetchAll("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");
} else {
    $faculties = dbFetchAll(
        "SELECT faculty_id, faculty_name FROM faculties WHERE faculty_id = ?",
        [$facultyScope]
    );
}

$errors       = [];
$success      = false;
$tempPassword = '';
$newUserId    = null;
$newRole      = '';

// ============================================
// POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $email = trim($_POST['email'] ?? '');
        $role  = trim($_POST['role'] ?? '');

        $status      = trim($_POST['status'] ?? 'active');

        // Student fields
        $student_number      = trim($_POST['student_number'] ?? '');
        $registration_number = trim($_POST['registration_number'] ?? '');
        $full_name           = trim($_POST['full_name'] ?? '');
        $course              = trim($_POST['course'] ?? '');
        $phone               = trim($_POST['phone'] ?? '');
        $student_faculty_id  = isset($_POST['student_faculty_id']) ? (int)$_POST['student_faculty_id'] : 0;

        // Employer fields
        $company_name   = trim($_POST['company_name'] ?? '');
        $industry       = trim($_POST['industry'] ?? '');
        $contact_name   = trim($_POST['contact_name'] ?? '');
        $contact_phone  = trim($_POST['contact_phone'] ?? '');
        $website        = trim($_POST['website'] ?? '');
        $address        = trim($_POST['address'] ?? '');
        $consent_listed = isset($_POST['consent_listed']) ? 1 : 0;

        // ---------------- Validation ----------------
        if (empty($email)) {
            $errors[] = 'Email is required.';
        } elseif (!validateEmail($email)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if (empty($role)) {
            $errors[] = 'Please select a role.';
        } elseif (!in_array($role, $allowedRoles, true)) {
            $errors[] = 'You are not allowed to create users with that role.';
        }

        if (empty($errors)) {
            $existingUser = getUserByEmail($email);
            if ($existingUser) {
                $errors[] = 'A user with this email already exists.';
            }
        }

        if (empty($errors) && $role === 'student') {
            // Faculty admins must use their own faculty
            if (!$isMainAdmin) {
                $student_faculty_id = (int)$facultyScope;   // force it
            }

            if (empty($student_number)) {
                $errors[] = 'Student number is required.';
            } elseif (!validateStudentNumber($student_number)) {
                $errors[] = 'Student number must be exactly 10 digits.';
            }

            if (empty($registration_number)) {
                $errors[] = 'Registration number is required.';
            } elseif (!validateRegistrationNumber($registration_number)) {
                $errors[] = 'Invalid registration number format. Example: 24/U/2676/GIW/PS';
            }

            if (empty($full_name)) $errors[] = 'Full name is required.';
            if (empty($course))    $errors[] = 'Course is required.';

            if (empty($student_faculty_id)) {
                $errors[] = 'Please select a faculty.';
            }

            if (empty($phone)) {
                $errors[] = 'Phone number is required.';
            } elseif (!validatePhone($phone)) {
                $errors[] = 'Please enter a valid phone number.';
            }

            if (empty($errors)) {
                $existingStudent = dbFetchOne(
                    "SELECT student_id FROM students WHERE student_number = ?",
                    [$student_number]
                );
                if ($existingStudent) {
                    $errors[] = 'A student with this student number already exists.';
                }
            }

            if (empty($errors)) {
                $existingReg = dbFetchOne(
                    "SELECT student_id FROM students WHERE registration_number = ?",
                    [$registration_number]
                );
                if ($existingReg) {
                    $errors[] = 'A student with this registration number already exists.';
                }
            }
        }

        if (empty($errors) && $role === 'employer') {
            // Only main admins reach this branch, but guard anyway.
            if (!$isMainAdmin) {
                $errors[] = 'You are not allowed to create employers.';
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

        // ---------------- Create ----------------
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                $userData = ['created_by' => $_SESSION['user_id']];

                $userResult = createUserWithTempPassword($email, $role, $userData);

                if (!$userResult) {
                    throw new Exception('Failed to create user account.');
                }

                $userId       = $userResult['user_id'];
                $tempPassword = $userResult['temp_password'];
                $newUserId    = $userId;
                $newRole      = $role;

                if ($status !== 'active') {
                    dbUpdate('users', ['status' => $status], 'user_id = ?', [$userId]);
                }

                if ($role === 'student') {
                    $studentId = dbInsert('students', [
                        'user_id'             => $userId,
                        'student_number'      => $student_number,
                        'registration_number' => $registration_number,
                        'full_name'           => $full_name,
                        'course'              => $course,
                        'faculty_id'          => $student_faculty_id,
                        'phone'               => $phone,
                        'email'               => $email,
                        'created_at'          => date('Y-m-d H:i:s')
                    ]);

                    if (!$studentId) {
                        throw new Exception('Failed to create student record.');
                    }
                } elseif ($role === 'employer') {
                    $employerId = dbInsert('employers', [
                        'user_id'           => $userId,
                        'company_name'      => $company_name,
                        'industry'          => $industry,
                        'contact_name'      => $contact_name,
                        'contact_email'     => $email,
                        'contact_phone'     => $contact_phone,
                        'website'           => $website ?: null,
                        'address'           => $address ?: null,
                        'consent_listed'    => $consent_listed,
                        'added_by_admin_id' => $_SESSION['user_id'],
                        'created_at'        => date('Y-m-d H:i:s')
                    ]);

                    if (!$employerId) {
                        throw new Exception('Failed to create employer record.');
                    }
                }

                logAction(
                    $_SESSION['user_id'],
                    'created_user',
                    'user',
                    $userId,
                    "Created {$role} account with email: {$email}"
                );

                dbCommit();

                $success = true;
                require_once dirname(__DIR__, 2) . '/includes/mailer.php';
                if ($role === 'student') {
                    sendWelcomeEmail(
                        $email,
                        $full_name,
                        'student',
                        $tempPassword,
                        $student_number,
                        null,
                        $registration_number
                    );
                } elseif ($role === 'employer') {
                    sendWelcomeEmail($email, $contact_name, 'employer', $tempPassword);
                }
                $_POST = [];

            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred while creating the user.';
                error_log('Error creating user: ' . $e->getMessage());
            }
        }
    }
}

if ($success && $newUserId) {
    $_SESSION['created_user_temp_password'] = $tempPassword;
    $_SESSION['created_user_id']            = $newUserId;
    $_SESSION['created_user_role']          = $newRole;

    redirect(BASE_URL . '/admin/users/user_created.php?id=' . $newUserId);
    exit;
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="add-user-page">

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

    <?php if (!$isMainAdmin): ?>
        <div class="alert alert-info">
            <div class="alert-content">
                <span class="alert-icon">ℹ</span>
                <div>
                    <strong>Faculty scope</strong>
                    <p>You can create students in your faculty. Faculty Admin access can only be granted to an existing university supervisor by a Main Admin.</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Create New User</h3>
            <span class="card-subtitle">Create a new user account with role-specific details</span>
        </div>

        <form method="POST" action="" class="user-form">
            <?php echo csrfField(); ?>

            <h4 class="form-section-title">Basic Information</h4>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="email">
                        Email Address <span class="required">*</span>
                    </label>
                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>"
                           placeholder="user@example.com"
                           required>
                    <div class="form-hint">This will be the login email</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="role">
                        Role <span class="required">*</span>
                    </label>
                    <select id="role" name="role" class="form-control" required onchange="toggleRoleFields()">
                        <option value="">Select a role...</option>
                        <?php if ($isMainAdmin): ?>
                        <option value="employer" <?php echo ($selectedRole === 'employer' || (isset($_POST['role']) && $_POST['role'] === 'employer')) ? 'selected' : ''; ?>>Employer</option>
                        <?php endif; ?>
                        <option value="student"  <?php echo ($selectedRole === 'student'  || (isset($_POST['role']) && $_POST['role'] === 'student'))  ? 'selected' : ''; ?>>Student</option>
                    </select>

                    <div class="form-hint role-supervisor-hint">
                        Adding a <strong>University Supervisor</strong>?
                        Use the
                        <a href="<?php echo BASE_URL; ?>/admin/supervisors/add_supervisor.php">
                            dedicated Add Supervisor page
                        </a>
                        — it captures staff ID, department, and title, and handles bulk uploads.
                    </div>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="status">Account Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="active">Active</option>
                        <option value="disabled">Disabled</option>
                    </select>
                    <div class="form-hint">Set to 'Disabled' to prevent login</div>
                </div>
            </div>

            <!-- Student Fields -->
            <div id="studentFields" class="role-fields" style="display: none;">
                <h4 class="form-section-title">Student Information</h4>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="student_number">
                            Student Number <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="student_number"
                               name="student_number"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['student_number'] ?? ''); ?>"
                               placeholder="2401002675">
                        <div class="form-hint">Exactly 10 digits</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="registration_number">
                            Registration Number <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="registration_number"
                               name="registration_number"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['registration_number'] ?? ''); ?>"
                               placeholder="24/U/2676/GIW/PS">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="full_name">
                            Full Name <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="full_name"
                               name="full_name"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>"
                               placeholder="John Doe">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="course">
                            Course <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="course"
                               name="course"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['course'] ?? ''); ?>"
                               placeholder="BSc Computer Science">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="student_faculty_id">
                            Faculty <span class="required">*</span>
                        </label>
                        <select id="student_faculty_id" name="student_faculty_id" class="form-control"
                                <?php echo $isMainAdmin ? '' : 'disabled'; ?>>
                            <option value="">Select a faculty...</option>
                            <?php foreach ($faculties as $fac): ?>
                                <option value="<?php echo (int)$fac['faculty_id']; ?>"
                                        <?php echo ((isset($_POST['student_faculty_id']) && $_POST['student_faculty_id'] == $fac['faculty_id'])
                                                    || (!$isMainAdmin && (int)$fac['faculty_id'] === (int)$facultyScope))
                                                    ? 'selected' : ''; ?>>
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
                        <input type="tel"
                               id="phone"
                               name="phone"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>"
                               placeholder="0712345678"
                               inputmode="numeric"
                               pattern="[0-9]{10}"
                               minlength="10"
                               maxlength="10"
                               title="Enter exactly 10 digits">
                    </div>
                </div>
            </div>

            <!-- Employer Fields — main admin only -->
            <?php if ($isMainAdmin): ?>
            <div id="employerFields" class="role-fields" style="display: none;">
                <h4 class="form-section-title">Employer Information</h4>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="company_name">
                            Company Name <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="company_name"
                               name="company_name"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['company_name'] ?? ''); ?>"
                               placeholder="Tech Corp">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="industry">
                            Industry <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="industry"
                               name="industry"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['industry'] ?? ''); ?>"
                               placeholder="Technology">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="contact_name">
                            Contact Name <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="contact_name"
                               name="contact_name"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['contact_name'] ?? ''); ?>"
                               placeholder="Jane Smith">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="contact_phone">
                            Contact Phone <span class="required">*</span>
                        </label>
                        <input type="tel"
                               id="contact_phone"
                               name="contact_phone"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['contact_phone'] ?? ''); ?>"
                               placeholder="0712345678"
                               inputmode="numeric"
                               pattern="[0-9]{10}"
                               minlength="10"
                               maxlength="10"
                               title="Enter exactly 10 digits">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="website">Website</label>
                        <input type="url"
                               id="website"
                               name="website"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['website'] ?? ''); ?>"
                               placeholder="https://www.example.com">
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="address">Address</label>
                        <input type="text"
                               id="address"
                               name="address"
                               class="form-control"
                               value="<?php echo htmlspecialchars($_POST['address'] ?? ''); ?>"
                               placeholder="Street, City, Country">
                    </div>
                </div>

                <div class="form-group checkbox-group">
                    <label class="checkbox-label">
                        <input type="checkbox"
                               name="consent_listed"
                               value="1"
                               <?php echo isset($_POST['consent_listed']) ? 'checked' : ''; ?>>
                        <span>Consent to be listed on the public partner companies page</span>
                    </label>
                </div>
            </div>
            <?php endif; ?>

            <div class="info-note">
                <span class="info-icon">ℹ</span>
                <div>
                    <strong>A temporary password will be generated automatically.</strong>
                    <p>After clicking "Create User", the password will be shown to you once.
                       Share it securely with the new user; they will be forced to change it on first login.</p>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Create User
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/users/list_users.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<style>
    .add-user-page { max-width: 900px; margin: 0 auto; }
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

    /* Supervisor redirection hint under the Role dropdown */
    .role-supervisor-hint {
        margin-top: 6px;
        padding: 8px 12px;
        background: #F7F9FC;
        border-left: 3px solid var(--accent-color);
        border-radius: 6px;
        font-size: 12.5px;
        line-height: 1.55;
        color: var(--secondary-text);
    }
    .role-supervisor-hint a {
        color: var(--accent-color);
        font-weight: 600;
        text-decoration: none;
    }
    .role-supervisor-hint a:hover { text-decoration: underline; }
    .role-supervisor-hint strong { color: var(--primary-text); }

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
    .info-note {
        display: flex; gap: 12px; align-items: flex-start;
        padding: 14px 18px;
        background: #EBF2FA; border: 1px solid rgba(62, 98, 145, 0.25);
        border-radius: 8px;
    }
    .info-icon { font-size: 20px; flex-shrink: 0; }
    .info-note strong { display: block; font-size: 14px; color: #2A4A6F; margin-bottom: 4px; }
    .info-note p { margin: 0; font-size: 13px; color: var(--secondary-text); line-height: 1.5; }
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
    .form-actions {
        display: flex; gap: 12px; padding-top: 16px;
        border-top: 1px solid var(--border-color); flex-wrap: wrap;
    }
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
    .btn-icon { font-size: 16px; }

    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
    }
    .alert-danger { background: #FDF0ED; border-left-color: var(--danger); color: #8A4A3A; }
    .alert-info   { background: #EBF2FA; border-left-color: var(--accent-color); color: #2A4A6F; }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }
    .alert-content ul li { margin-bottom: 2px; }
    .alert-content p { margin: 4px 0 0 0; font-size: 13px; }

    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card { padding: 16px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .alert-content { flex-direction: column; }
    }
    @media (max-width: 480px) {
        .form-control { font-size: 13px; padding: 8px 12px; }
        .card { padding: 12px; }
    }
</style>

<script>
function toggleRoleFields() {
    var role = document.getElementById('role').value;
    var studentF  = document.getElementById('studentFields');
    var employerF = document.getElementById('employerFields');
    if (studentF)  studentF.style.display  = 'none';
    if (employerF) employerF.style.display = 'none';

    if (role === 'student' && studentF) {
        studentF.style.display = 'block';
    } else if (role === 'employer' && employerF) {
        employerF.style.display = 'block';
    }
}

document.addEventListener('DOMContentLoaded', function() {
    toggleRoleFields();

    var urlParams = new URLSearchParams(window.location.search);
    var roleParam = urlParams.get('role');
    if (roleParam) {
        var roleEl = document.getElementById('role');
        // Only set it if that option exists in the dropdown
        var hasOption = Array.from(roleEl.options).some(function(o){ return o.value === roleParam; });
        if (hasOption) {
            roleEl.value = roleParam;
            toggleRoleFields();
        }
    }
});
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>