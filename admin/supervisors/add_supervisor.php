<?php
// admin/supervisors/add_supervisor.php
// Create a single university supervisor account.

$pageTitle = 'Add University Supervisor';
$pageSubtitle = 'Create a new supervisor account with a temporary password';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// ============================================
// Faculty list for the dropdown
// ============================================
$faculties = dbFetchAll(
    "SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name"
);

// ============================================
// Form state
// ============================================
$errors         = [];
$success        = false;
$tempPassword   = '';
$newSupervisorId = null;
$newUserId      = null;

$values = [
    'title'      => '',
    'full_name'  => '',
    'email'      => '',
    'phone'      => '',
    'staff_id'   => '',
    'department' => '',
    'faculty_id' => 0,
];

// ============================================
// Handle POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Collect inputs
        $values['title']      = trim($_POST['title']      ?? '');
        $values['full_name']  = trim($_POST['full_name']  ?? '');
        $values['email']      = strtolower(trim($_POST['email'] ?? ''));
        $values['phone']      = trim($_POST['phone']      ?? '');
        $values['staff_id']   = trim($_POST['staff_id']   ?? '');
        $values['department'] = trim($_POST['department'] ?? '');
        $values['faculty_id'] = isset($_POST['faculty_id']) ? (int)$_POST['faculty_id'] : 0;

        // ---------- Validation ----------
        if ($values['full_name'] === '') {
            $errors[] = 'Full name is required.';
        } elseif (mb_strlen($values['full_name']) < 2) {
            $errors[] = 'Full name must be at least 2 characters.';
        } elseif (mb_strlen($values['full_name']) > 150) {
            $errors[] = 'Full name must be 150 characters or fewer.';
        }

        if ($values['email'] === '') {
            $errors[] = 'Email is required.';
        } elseif (!validateEmail($values['email'])) {
            $errors[] = 'Please enter a valid email address.';
        } else {
            $existingUser = getUserByEmail($values['email']);
            if ($existingUser) {
                $errors[] = 'A user with this email already exists.';
            }
        }

        if ($values['phone'] !== '' && !validatePhone($values['phone'])) {
            $errors[] = 'Please enter a valid phone number (10–15 digits).';
        }

        if ($values['title'] !== '' && mb_strlen($values['title']) > 50) {
            $errors[] = 'Title must be 50 characters or fewer.';
        }

        if ($values['staff_id'] !== '' && mb_strlen($values['staff_id']) > 50) {
            $errors[] = 'Staff ID must be 50 characters or fewer.';
        }

        if ($values['department'] !== '' && mb_strlen($values['department']) > 150) {
            $errors[] = 'Department must be 150 characters or fewer.';
        }

        if ($values['faculty_id'] > 0) {
            $facultyExists = dbFetchOne(
                "SELECT faculty_id FROM faculties WHERE faculty_id = ?",
                [$values['faculty_id']]
            );
            if (!$facultyExists) {
                $errors[] = 'The selected faculty does not exist.';
            }
        }

        // ---------- Insert ----------
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                // 1. Create the users row (role = supervisor, temp password)
                $userData = [
                    'full_name' => ($values['title'] !== '' ? $values['title'] . ' ' : '') . $values['full_name'],
                    'created_by' => $_SESSION['user_id'],
                ];

                $userResult = createUserWithTempPassword($values['email'], 'supervisor', $userData);

                if (!$userResult || empty($userResult['user_id'])) {
                    throw new Exception('Failed to create supervisor login account.');
                }

                $newUserId    = (int)$userResult['user_id'];
                $tempPassword = $userResult['temp_password'];

                // 2. Create the university_supervisors row
                $values['staff_id'] = generateStaffId();
                $supervisorId = dbInsert('university_supervisors', [
                    'user_id'    => $newUserId,
                    'full_name'  => $values['full_name'],
                    'staff_id'   => $values['staff_id']   ?: null,
                    'email'      => $values['email'],
                    'phone'      => $values['phone']      ?: null,
                    'department' => $values['department'] ?: null,
                    'faculty_id' => $values['faculty_id'] ?: null,
                    'title'      => $values['title']      ?: null,
                    'status'     => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);

                if (!$supervisorId) {
                    throw new Exception('Failed to create supervisor record.');
                }

                $newSupervisorId = (int)$supervisorId;

                // 3. Audit log
                logAction(
                    $_SESSION['user_id'],
                    'created_supervisor',
                    'supervisor',
                    $newSupervisorId,
                    "Created university supervisor: {$values['full_name']} ({$values['email']})"
                );

                dbCommit();
                $success = true;
                require_once dirname(__DIR__, 2) . '/includes/mailer.php';
                if (function_exists('sendWelcomeEmail')) {
                    sendWelcomeEmail(
                        $values['email'],
                        trim($values['title'] . ' ' . $values['full_name']),
                        'supervisor',
                        $tempPassword,
                        null,
                        $values['staff_id']
                    );
                }

            } catch (Throwable $e) {
                dbRollback();
                error_log('Error creating supervisor: ' . $e->getMessage());
                $errors[] = 'An error occurred while creating the supervisor account. Please try again.';
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="add-supervisor-page">

    <?php if ($success): ?>
        <!-- ============================================
             Success + one-time temp password panel
             ============================================ -->
        <div class="success-panel">
            <div class="success-icon"></div>
            <div class="success-body">
                <h2>Supervisor account created</h2>
                <p>
                    A login account has been created for
                    <strong><?php echo htmlspecialchars($values['title'] . ' ' . $values['full_name']); ?></strong>.
                </p>

                <div class="temp-password-box">
                    <div class="tp-label">Temporary password — shown ONCE</div>
                    <div class="tp-value" id="tempPasswordValue"><?php echo htmlspecialchars($tempPassword); ?></div>
                    <button type="button" class="tp-copy-btn" onclick="copyTempPassword()"> Copy</button>
                </div>
                <p><strong>Staff ID:</strong> <?php echo htmlspecialchars($values['staff_id']); ?></p>

                <div class="tp-warning">
                    <strong> Copy this now.</strong>
                    This password will not be shown again. Share it with the supervisor through a secure channel
                    (in person, on the phone, or via a signed email).
                    On first login, they will be required to set a new password.
                </div>

                <div class="success-actions">
                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/add_supervisor.php"
                       class="btn btn-primary">
                         Add Another Supervisor
                    </a>
                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                       class="btn btn-secondary">
                        View All Supervisors
                    </a>
                    <a href="<?php echo BASE_URL; ?>/admin/dashboard.php"
                       class="btn btn-secondary">
                        Back to Dashboard
                    </a>
                </div>
            </div>
        </div>

        <script>
        function copyTempPassword() {
            var el = document.getElementById('tempPasswordValue');
            if (!el) return;
            var text = el.textContent.trim();
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(function() {
                    var btn = document.querySelector('.tp-copy-btn');
                    var original = btn.textContent;
                    btn.textContent = ' Copied';
                    setTimeout(function() { btn.textContent = original; }, 1500);
                });
            } else {
                var range = document.createRange();
                range.selectNode(el);
                window.getSelection().removeAllRanges();
                window.getSelection().addRange(range);
                try { document.execCommand('copy'); } catch (e) {}
            }
        }
        </script>

    <?php else: ?>

        <!-- ============================================
             Error list
             ============================================ -->
        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger">
                <div class="alert-content">
                    <span class="alert-icon"></span>
                    <div>
                        <strong>Please fix the following:</strong>
                        <ul>
                            <?php foreach ($errors as $e): ?>
                                <li><?php echo htmlspecialchars($e); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <!-- ============================================
             Page intro
             ============================================ -->
        <div class="page-intro">
            <h1>Add University Supervisor</h1>
            <p>
                Create a supervisor account. They will be able to log in with their email and the temporary password
                you receive after saving, then confirm the supervisions you assign them.
            </p>
        </div>

        <!-- ============================================
             Form
             ============================================ -->
        <div class="card">
            <form method="POST" action="" class="supervisor-form">
                <?php echo csrfField(); ?>

                <!-- ============ Personal details ============ -->
                <div class="form-section-title">Personal Details</div>

                <div class="form-row three-cols">
                    <div class="form-group">
                        <label class="form-label" for="title">Title</label>
                        <select id="title" name="title" class="form-control">
                            <option value="">— None —</option>
                            <?php
                            $titles = ['Dr.', 'Prof.', 'Mr.', 'Mrs.', 'Ms.', 'Miss', 'Rev.', 'Eng.'];
                            foreach ($titles as $t):
                            ?>
                                <option value="<?php echo htmlspecialchars($t); ?>"
                                        <?php echo ($values['title'] === $t) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($t); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group span-2">
                        <label class="form-label" for="full_name">
                            Full Name <span class="required">*</span>
                        </label>
                        <input type="text"
                               id="full_name"
                               name="full_name"
                               class="form-control"
                               value="<?php echo htmlspecialchars($values['full_name']); ?>"
                               placeholder="e.g. Jane Doe"
                               maxlength="150"
                               required>
                        <div class="form-hint">Without the title — the title goes in the dropdown above.</div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="email">
                            Email Address <span class="required">*</span>
                        </label>
                        <input type="email"
                               id="email"
                               name="email"
                               class="form-control"
                               value="<?php echo htmlspecialchars($values['email']); ?>"
                               placeholder="e.g. jane.doe@university.ac.ug"
                               maxlength="150"
                               required>
                        <div class="form-hint">This becomes their login email.</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="phone">Phone Number</label>
                        <input type="tel"
                               id="phone"
                               name="phone"
                               class="form-control"
                               value="<?php echo htmlspecialchars($values['phone']); ?>"
                               placeholder="e.g. 0712345678"
                               inputmode="numeric"
                               pattern="[0-9]{10}"
                               minlength="10"
                               maxlength="10"
                               title="Enter exactly 10 digits">
                    </div>
                </div>

                <!-- ============ Academic details ============ -->
                <div class="form-section-title">Academic Details</div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="staff_id">Staff ID</label>
                        <input type="text"
                               id="staff_id"
                               name="staff_id"
                               class="form-control"
                               value="<?php echo htmlspecialchars($values['staff_id']); ?>"
                               placeholder="Assigned automatically"
                               readonly
                               maxlength="50">
                        <div class="form-hint">Generated automatically and included in the welcome email.</div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="department">Department</label>
                        <input type="text"
                               id="department"
                               name="department"
                               class="form-control"
                               value="<?php echo htmlspecialchars($values['department']); ?>"
                               placeholder="e.g. Computer Science"
                               maxlength="150">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="faculty_id">Faculty</label>
                    <select id="faculty_id" name="faculty_id" class="form-control">
                        <option value="">— Not assigned —</option>
                        <?php foreach ($faculties as $f): ?>
                            <option value="<?php echo (int)$f['faculty_id']; ?>"
                                    <?php echo ($values['faculty_id'] === (int)$f['faculty_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($f['faculty_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">
                        Optional. If set, this supervisor will be listed under that faculty.
                    </div>
                </div>

                <!-- ============ Info ============ -->
                <div class="info-note">
                    <span class="info-icon">ℹ</span>
                    <div>
                        <strong>A temporary password will be generated automatically.</strong>
                        <p>
                            After saving, the password is shown to you once. Share it securely with the supervisor.
                            They will be forced to change it on first login.
                        </p>
                    </div>
                </div>

                <!-- ============ Actions ============ -->
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary">
                        <span class="btn-icon"></span> Create Supervisor
                    </button>
                    <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                       class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>

        <!-- ============ Alternative: bulk upload ============ -->
        <div class="alternative-card">
            <div class="alt-icon"></div>
            <div class="alt-body">
                <strong>Have a list of lecturers?</strong>
                <p>
                    If you have a document (CSV, Excel, or Word with a table) containing many supervisors,
                    you can import them all at once.
                </p>
            </div>
            <div class="alt-action">
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/bulk_upload.php"
                   class="btn btn-secondary">
                    Upload Document
                </a>
            </div>
        </div>

    <?php endif; ?>
</div>

<style>
    .add-supervisor-page { max-width: 780px; margin: 0 auto; }

    .page-intro { margin-bottom: 22px; }
    .page-intro h1 {
        font-size: 22px; font-weight: 700; color: var(--primary-text);
        margin: 0 0 6px 0;
    }
    .page-intro p {
        font-size: 14px; color: var(--secondary-text);
        margin: 0; line-height: 1.6;
    }

    .card {
        background: var(--card-bg); border: 1px solid var(--border-color);
        border-radius: 12px; padding: 24px 26px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
    }

    .supervisor-form { display: flex; flex-direction: column; gap: 16px; }

    .form-section-title {
        font-size: 12.5px; font-weight: 700;
        color: var(--accent-color);
        text-transform: uppercase; letter-spacing: 0.5px;
        margin: 8px 0 4px 0;
        padding-bottom: 8px;
        border-bottom: 2px solid var(--accent-light, #E4ECF7);
    }

    .form-row {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 16px;
    }
    .form-row.three-cols { grid-template-columns: 1fr 2fr; }
    .form-row .span-2 { grid-column: span 1; }

    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    .form-control {
        padding: 10px 14px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        background: white;
        color: var(--primary-text);
        width: 100%;
        transition: all 0.15s ease;
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    select.form-control { cursor: pointer; }

    .info-note {
        display: flex; gap: 12px; align-items: flex-start;
        padding: 14px 18px;
        background: #EBF2FA; border: 1px solid rgba(62, 98, 145, 0.25);
        border-radius: 8px;
    }
    .info-icon { font-size: 20px; flex-shrink: 0; }
    .info-note strong {
        display: block; font-size: 14px; color: #2A4A6F; margin-bottom: 4px;
    }
    .info-note p {
        margin: 0; font-size: 13px; color: var(--secondary-text); line-height: 1.5;
    }

    .form-actions {
        display: flex; gap: 12px; flex-wrap: wrap;
        padding-top: 16px;
        border-top: 1px solid var(--border-color);
        margin-top: 4px;
    }

    /* Alternative card */
    .alternative-card {
        display: flex; align-items: center; gap: 16px;
        padding: 18px 22px;
        background: #FDF9EF;
        border: 1px solid #E4B75B;
        border-radius: 12px;
        flex-wrap: wrap;
    }
    .alt-icon { font-size: 28px; flex-shrink: 0; }
    .alt-body { flex: 1; min-width: 220px; }
    .alt-body strong { display: block; color: #8A6D2A; font-size: 15px; margin-bottom: 4px; }
    .alt-body p { margin: 0; font-size: 13px; color: #2F3B52; line-height: 1.5; }
    .alt-action { margin-left: auto; }

    /* Success panel */
    .success-panel {
        display: flex; gap: 20px; align-items: flex-start;
        padding: 28px 30px;
        background: #EDF7F3;
        border: 1px solid #7FB69E;
        border-left: 5px solid #7FB69E;
        border-radius: 12px;
        margin-bottom: 20px;
        flex-wrap: wrap;
    }
    .success-icon { font-size: 40px; flex-shrink: 0; }
    .success-body { flex: 1; min-width: 260px; }
    .success-body h2 {
        font-size: 20px; font-weight: 700; color: #2D6B56;
        margin: 0 0 8px 0;
    }
    .success-body p {
        font-size: 14px; color: #2F3B52; margin: 0 0 16px 0;
        line-height: 1.6;
    }

    .temp-password-box {
        background: white;
        border: 2px dashed #7FB69E;
        border-radius: 10px;
        padding: 16px 20px;
        margin-bottom: 14px;
        position: relative;
    }
    .tp-label {
        font-size: 11px; font-weight: 700;
        color: #2D6B56; text-transform: uppercase;
        letter-spacing: 0.4px; margin-bottom: 8px;
    }
    .tp-value {
        font-family: 'Monaco', 'Courier New', monospace;
        font-size: 22px; font-weight: 700;
        color: #1F2A37;
        word-break: break-all;
        padding-right: 90px;
    }
    .tp-copy-btn {
        position: absolute;
        right: 12px; top: 50%;
        transform: translateY(-50%);
        padding: 8px 14px;
        background: #2D6B56; color: white;
        border: none; border-radius: 6px;
        font-size: 12px; font-weight: 600;
        cursor: pointer;
        font-family: inherit;
    }
    .tp-copy-btn:hover { background: #245A48; }

    .tp-warning {
        font-size: 13px; color: #8A4A3A;
        background: #FDF0ED;
        border-left: 3px solid #D08770;
        border-radius: 6px;
        padding: 12px 16px;
        line-height: 1.6;
        margin-bottom: 18px;
    }

    .success-actions {
        display: flex; gap: 10px; flex-wrap: wrap;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 10px 22px; border-radius: 8px;
        font-size: 14px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-icon { font-size: 16px; }

    /* Alerts */
    .alert {
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger { background: #FDF0ED; border-left-color: var(--danger); color: #8A4A3A; }
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }

    @media (max-width: 640px) {
        .add-supervisor-page { padding: 0 12px; }
        .card { padding: 18px 16px; }
        .form-row, .form-row.three-cols { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .alternative-card { flex-direction: column; align-items: flex-start; }
        .alt-action { width: 100%; margin-left: 0; }
        .alt-action .btn { width: 100%; justify-content: center; }
        .success-panel { flex-direction: column; }
        .tp-value { font-size: 18px; padding-right: 0; }
        .tp-copy-btn { position: static; transform: none; margin-top: 12px; width: 100%; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>