<?php
// admin/supervisors/edit_supervisor.php
// Edit a university supervisor's details.
// Does NOT change the login password — that's a separate action.

$pageTitle = 'Edit University Supervisor';
$pageSubtitle = 'Update supervisor details';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// ============================================
// Load the supervisor
// ============================================
$supervisorId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($supervisorId <= 0) {
    setFlash('error', 'Invalid supervisor.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

$supervisor = dbFetchOne(
    "SELECT us.*, u.email AS login_email, u.status AS user_status
     FROM university_supervisors us
     LEFT JOIN users u ON us.user_id = u.user_id
     WHERE us.supervisor_id = ?",
    [$supervisorId]
);

if (!$supervisor) {
    setFlash('error', 'Supervisor not found.');
    redirect(BASE_URL . '/admin/supervisors/list_supervisors.php');
    exit;
}

// ============================================
// Faculties for the dropdown
// ============================================
$faculties = dbFetchAll(
    "SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name"
);

// ============================================
// Form state — pre-filled from the DB, then overwritten by POST on error
// ============================================
$values = [
    'title'      => $supervisor['title']      ?? '',
    'full_name'  => $supervisor['full_name']  ?? '',
    'email'      => $supervisor['email']      ?? '',
    'phone'      => $supervisor['phone']      ?? '',
    'staff_id'   => $supervisor['staff_id']   ?? '',
    'department' => $supervisor['department'] ?? '',
    'faculty_id' => (int)($supervisor['faculty_id'] ?? 0),
    'status'     => $supervisor['status'] ?? 'active',
];

$errors  = [];
$success = false;

// ============================================
// Handle POST
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Collect
        $values['title']      = trim($_POST['title']      ?? '');
        $values['full_name']  = trim($_POST['full_name']  ?? '');
        $values['email']      = strtolower(trim($_POST['email'] ?? ''));
        $values['phone']      = trim($_POST['phone']      ?? '');
        $values['staff_id']   = trim($_POST['staff_id']   ?? '');
        $values['department'] = trim($_POST['department'] ?? '');
        $values['faculty_id'] = isset($_POST['faculty_id']) ? (int)$_POST['faculty_id'] : 0;
        $values['status']     = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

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
            // Uniqueness — must not collide with a *different* user
            $clash = dbFetchOne(
                "SELECT user_id FROM users WHERE email = ? AND is_deleted = 0 AND user_id <> ?",
                [$values['email'], (int)$supervisor['user_id']]
            );
            if ($clash) {
                $errors[] = 'Another user already uses this email address.';
            }

            // Also can't collide with a different supervisor row
            $clashSup = dbFetchOne(
                "SELECT supervisor_id FROM university_supervisors WHERE email = ? AND supervisor_id <> ?",
                [$values['email'], $supervisorId]
            );
            if ($clashSup) {
                $errors[] = 'Another supervisor already uses this email address.';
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

        // ---------- Save ----------
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                if ($values['staff_id'] === '') {
                    $values['staff_id'] = generateStaffId();
                }

                // 1. Update the university_supervisors row
                dbUpdate(
                    'university_supervisors',
                    [
                        'full_name'  => $values['full_name'],
                        'email'      => $values['email'],
                        'phone'      => $values['phone']      ?: null,
                        'staff_id'   => $values['staff_id']   ?: null,
                        'department' => $values['department'] ?: null,
                        'faculty_id' => $values['faculty_id'] ?: null,
                        'title'      => $values['title']      ?: null,
                        'status'     => $values['status'],
                    ],
                    'supervisor_id = ?',
                    [$supervisorId]
                );

                // 2. Keep the users row in sync — display name and email are
                //    shared between the two tables for the navbar and login.
                $newDisplayName = trim(
                    ($values['title'] !== '' ? $values['title'] . ' ' : '') . $values['full_name']
                );

                dbUpdate(
                    'users',
                    [
                        'email'     => $values['email'],
                        'full_name' => $newDisplayName,
                    ],
                    'user_id = ?',
                    [(int)$supervisor['user_id']]
                );

                // 3. Audit log
                logAction(
                    $_SESSION['user_id'],
                    'updated_supervisor',
                    'supervisor',
                    $supervisorId,
                    "Updated university supervisor: {$newDisplayName} ({$values['email']})"
                );

                dbCommit();
                $success = true;

                // Refresh the in-page record so the header shows the new values
                $supervisor['title']      = $values['title'];
                $supervisor['full_name']  = $values['full_name'];
                $supervisor['email']      = $values['email'];
                $supervisor['status']     = $values['status'];

            } catch (Throwable $e) {
                dbRollback();
                error_log('Error updating supervisor: ' . $e->getMessage());
                $errors[] = 'An error occurred while saving. Please try again.';
            }
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="edit-supervisor-page">

    <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php" class="back-link">
        ← Back to Supervisors
    </a>

    <?php if ($success): ?>
        <div class="alert alert-success">
            <span class="alert-icon"></span>
            <div>
                <strong>Changes saved.</strong>
                <p>The supervisor's details have been updated.</p>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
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
    <?php endif; ?>

    <div class="page-intro">
        <h1>
            Edit:
            <?php
            $title = trim(($supervisor['title'] ?? '') . ' ' . ($supervisor['full_name'] ?? ''));
            echo htmlspecialchars($title);
            ?>
        </h1>
        <p>
            Update this supervisor's details. To change their login password, use
            <em>Reset Password</em> from the supervisors list.
        </p>
    </div>

    <div class="card">
        <form method="POST" action="" class="supervisor-form">
            <?php echo csrfField(); ?>

            <!-- ============ Personal Details ============ -->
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
                           maxlength="150"
                           required>
                    <div class="form-hint">Without the title — the title goes in the dropdown to the left.</div>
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
                           maxlength="150"
                           required>
                    <div class="form-hint">
                        This is also the login email. Changing it updates both the supervisor
                        record and their login account.
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="phone">Phone Number</label>
                    <input type="tel"
                           id="phone"
                           name="phone"
                           class="form-control"
                           value="<?php echo htmlspecialchars($values['phone']); ?>"
                           inputmode="numeric"
                           pattern="[0-9]{10}"
                           minlength="10"
                           maxlength="10"
                           title="Enter exactly 10 digits">
                </div>
            </div>

            <!-- ============ Academic Details ============ -->
            <div class="form-section-title">Academic Details</div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="staff_id">Staff ID</label>
                    <input type="text"
                           id="staff_id"
                           name="staff_id"
                           class="form-control"
                           value="<?php echo htmlspecialchars($values['staff_id']); ?>"
                           readonly
                           maxlength="50">
                </div>

                <div class="form-group">
                    <label class="form-label" for="department">Department</label>
                    <input type="text"
                           id="department"
                           name="department"
                           class="form-control"
                           value="<?php echo htmlspecialchars($values['department']); ?>"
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
            </div>

            <!-- ============ Status ============ -->
            <div class="form-section-title">Status</div>

            <div class="form-group">
                <label class="form-label">Supervisor Status</label>
                <div class="status-options">
                    <label class="status-option <?php echo $values['status'] === 'active' ? 'selected' : ''; ?>">
                        <input type="radio" name="status" value="active"
                               <?php echo $values['status'] === 'active' ? 'checked' : ''; ?>>
                        <span class="status-dot active"></span>
                        <span class="status-text">
                            <strong>Active</strong>
                            <span>Can be assigned to supervise internships.</span>
                        </span>
                    </label>
                    <label class="status-option <?php echo $values['status'] === 'inactive' ? 'selected' : ''; ?>">
                        <input type="radio" name="status" value="inactive"
                               <?php echo $values['status'] === 'inactive' ? 'checked' : ''; ?>>
                        <span class="status-dot inactive"></span>
                        <span class="status-text">
                            <strong>Inactive</strong>
                            <span>Hidden from the assignment dropdown. Existing assignments stay in place.</span>
                        </span>
                    </label>
                </div>
                <div class="form-hint">
                    This controls whether the supervisor can be newly assigned. It does not
                    affect their ability to log in — that's managed separately on the users page.
                </div>
            </div>

            <!-- ============ Actions ============ -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                     Save Changes
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/list_supervisors.php"
                   class="btn btn-secondary">Cancel</a>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/view_assignment.php"
                   class="btn btn-secondary"
                   style="margin-left:auto;"
                   onclick="this.href='<?php echo BASE_URL; ?>/admin/supervisors/list_assignments.php?supervisor_id=<?php echo $supervisorId; ?>';">
                    View Assignments →
                </a>
            </div>
        </form>
    </div>

</div>

<style>
    .edit-supervisor-page { max-width: 780px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    .page-intro { margin-bottom: 20px; }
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
    .form-section-title:first-child { margin-top: 0; }

    .form-row {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 16px;
    }
    .form-row.three-cols { grid-template-columns: 1fr 2fr; }
    .form-row .span-2 { grid-column: span 1; }

    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; line-height: 1.5; }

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

    /* Status radio cards */
    .status-options {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 10px;
    }
    .status-option {
        display: flex; align-items: flex-start; gap: 12px;
        padding: 14px 16px;
        border: 2px solid var(--border-color);
        border-radius: 10px;
        cursor: pointer;
        transition: all 0.15s ease;
        background: white;
    }
    .status-option:hover { border-color: var(--accent-color); }
    .status-option.selected {
        border-color: var(--accent-color);
        background: var(--accent-light, #E4ECF7);
    }
    .status-option input[type="radio"] {
        position: absolute; opacity: 0; pointer-events: none;
    }
    .status-dot {
        width: 12px; height: 12px; border-radius: 50%;
        flex-shrink: 0; margin-top: 4px;
    }
    .status-dot.active   { background: #7FB69E; }
    .status-dot.inactive { background: #B0B7C3; }
    .status-text {
        display: flex; flex-direction: column; gap: 2px;
    }
    .status-text strong {
        font-size: 14px; color: var(--primary-text);
    }
    .status-text span {
        font-size: 12px; color: var(--secondary-text);
        line-height: 1.45;
    }

    .form-actions {
        display: flex; gap: 12px; flex-wrap: wrap; align-items: center;
        padding-top: 16px;
        border-top: 1px solid var(--border-color);
        margin-top: 4px;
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

    /* Alerts */
    .alert {
        display: flex; gap: 12px; align-items: flex-start;
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-icon { font-size: 22px; flex-shrink: 0; line-height: 1.2; }
    .alert-success { background: #EDF7F3; border-left-color: #7FB69E; color: #2D6B56; }
    .alert-success strong { color: #2D6B56; }
    .alert-success p { margin: 4px 0 0 0; color: #2F3B52; }
    .alert-danger  { background: #FDF0ED; border-left-color: #D08770; color: #8A4A3A; }
    .alert ul { margin: 6px 0 0 20px; padding: 0; }

    @media (max-width: 640px) {
        .edit-supervisor-page { padding: 0 12px; }
        .card { padding: 18px 16px; }
        .form-row, .form-row.three-cols { grid-template-columns: 1fr; gap: 12px; }
        .status-options { grid-template-columns: 1fr; }
        .form-actions { flex-direction: column; align-items: stretch; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .form-actions .btn[style] { margin-left: 0 !important; }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Highlight the selected status card
    var options = document.querySelectorAll('.status-option');
    options.forEach(function(opt) {
        opt.addEventListener('click', function() {
            options.forEach(function(o) { o.classList.remove('selected'); });
            opt.classList.add('selected');
            var radio = opt.querySelector('input[type="radio"]');
            if (radio) radio.checked = true;
        });
    });
});
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>