<?php
// student/submit_placement.php - Submit internship placement details

// Define page title
$pageTitle = 'Submit Placement';
$pageSubtitle = 'Upload your internship placement details and acceptance letter';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';
require_once dirname(__DIR__) . '/includes/notify.php';

// Get student details
$student = dbFetchOne(
    "SELECT s.*, f.faculty_name
     FROM students s
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE s.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

// Check if student already has a pending placement
$existingPending = dbFetchOne(
    "SELECT placement_id FROM internship_placements 
     WHERE student_id = ? AND status = 'pending'",
    [$student['student_id']]
);

// Initialize variables
$errors  = [];
$success = false;
$formData = [];

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif ($existingPending) {
        $errors[] = 'You already have a pending placement submission. Please wait for it to be reviewed before submitting another.';
    } else {
        // Get form data
        $company_name     = trim($_POST['company_name'] ?? '');
        $company_address  = trim($_POST['company_address'] ?? '');
        $supervisor_name  = trim($_POST['supervisor_name'] ?? '');
        $supervisor_email = trim($_POST['supervisor_email'] ?? '');
        $supervisor_phone = trim($_POST['supervisor_phone'] ?? '');
        $start_date       = trim($_POST['start_date'] ?? '');
        $end_date         = trim($_POST['end_date'] ?? '');
        $academic_year    = trim($_POST['academic_year'] ?? '');
        $additional_notes = trim($_POST['additional_notes'] ?? '');

        $formData = [
            'company_name'     => $company_name,
            'company_address'  => $company_address,
            'supervisor_name'  => $supervisor_name,
            'supervisor_email' => $supervisor_email,
            'supervisor_phone' => $supervisor_phone,
            'start_date'       => $start_date,
            'end_date'         => $end_date,
            'academic_year'    => $academic_year,
            'additional_notes' => $additional_notes,
        ];

        // Validation
        if (empty($company_name)) {
            $errors[] = 'Company name is required.';
        } elseif (strlen($company_name) < 2) {
            $errors[] = 'Company name must be at least 2 characters long.';
        }

        if (empty($supervisor_name)) {
            $errors[] = 'Supervisor name is required.';
        }

        if (empty($start_date)) {
            $errors[] = 'Start date is required.';
        } elseif (!validateDate($start_date)) {
            $errors[] = 'Invalid start date format.';
        }

        if (empty($end_date)) {
            $errors[] = 'End date is required.';
        } elseif (!validateDate($end_date)) {
            $errors[] = 'Invalid end date format.';
        }

        if (!empty($start_date) && !empty($end_date) && validateDate($start_date) && validateDate($end_date)) {
            if (strtotime($end_date) <= strtotime($start_date)) {
                $errors[] = 'End date must be after start date.';
            }
        }

        if (empty($academic_year)) {
            $errors[] = 'Academic year is required.';
        }

        if (!empty($supervisor_email) && !validateEmail($supervisor_email)) {
            $errors[] = 'Please enter a valid supervisor email.';
        }

        if (!empty($supervisor_phone) && !validatePhone($supervisor_phone)) {
            $errors[] = 'Please enter a valid supervisor phone number.';
        }

        // Handle acceptance letter upload
        $letterFilename = null;
        if (empty($errors)) {
            if (!isset($_FILES['acceptance_letter']) || $_FILES['acceptance_letter']['error'] === UPLOAD_ERR_NO_FILE) {
                $errors[] = 'Please upload the acceptance letter from the host organization.';
            } else {
                $upload = uploadFile(
                    $_FILES['acceptance_letter'],
                    PLACEMENT_UPLOAD_PATH,
                    'placement_' . $student['student_number']
                );

                if ($upload['success']) {
                    $letterFilename = $upload['filename'];
                } else {
                    $errors = array_merge($errors, $upload['errors']);
                }
            }
        }

        // Save to database
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                $placementId = dbInsert('internship_placements', [
                    'student_id'        => $student['student_id'],
                    'faculty_id'        => $student['faculty_id'],
                    'company_name'      => $company_name,
                    'company_address'   => $company_address ?: null,
                    'supervisor_name'   => $supervisor_name,
                    'supervisor_email'  => $supervisor_email ?: null,
                    'supervisor_phone'  => $supervisor_phone ?: null,
                    'start_date'        => $start_date,
                    'end_date'          => $end_date,
                    'academic_year'     => $academic_year,
                    'acceptance_letter' => $letterFilename,
                    'additional_notes'  => $additional_notes ?: null,
                    'status'            => 'pending',
                    'submitted_at'      => date('Y-m-d H:i:s')
                ]);

                if (!$placementId) {
                    throw new Exception('Failed to save placement.');
                }

                // Audit log
                logAction(
                    $_SESSION['user_id'],
                    'submitted_placement',
                    'placement',
                    $placementId,
                    "Submitted placement at {$company_name} ({$academic_year})"
                );

                dbCommit();

                // Send notifications
                notifyPlacementSubmitted($placementId, $student['student_id']);

                $success = true;
                setFlash('success', 'Placement submitted successfully! It is now pending review.');
                redirect(BASE_URL . '/student/my_placements.php');

            } catch (Exception $e) {
                dbRollback();

                // Delete the uploaded file if the DB save failed
                if ($letterFilename) {
                    $path = PLACEMENT_UPLOAD_PATH . '/' . $letterFilename;
                    if (file_exists($path)) {
                        unlink($path);
                    }
                }

                $errors[] = 'An error occurred while submitting your placement: ' . $e->getMessage();
                error_log('Placement submission error: ' . $e->getMessage());
            }
        }
    }
}

// Get academic years for dropdown
$years = getYearsList();

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- SUBMIT PLACEMENT -->
<!-- ============================================ -->

<div class="submit-placement-page">

    <!-- Header Info -->
    <div class="info-banner">
        <div class="info-banner-icon"></div>
        <div class="info-banner-text">
            <h3>Submit Your Internship Placement</h3>
            <p>Upload the acceptance letter from your host organization and fill in the details below. 
               Your submission will be reviewed by the internship office and your faculty administrator.</p>
        </div>
    </div>

    <!-- Pending Notice -->
    <?php if ($existingPending): ?>
        <div class="alert alert-warning">
            <div class="alert-content">
                <span class="alert-icon">⏳</span>
                <div>
                    <strong>You already have a pending placement submission.</strong>
                    <p>Please wait for the internship office to review it before submitting another. 
                       You can check its status on the <a href="<?php echo BASE_URL; ?>/student/my_placements.php">My Placements</a> page.</p>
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

    <!-- Form -->
    <?php if (!$existingPending): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Placement Details</h3>
            <span class="card-subtitle">All fields marked * are required</span>
        </div>

        <form method="POST" action="" class="placement-form" enctype="multipart/form-data">
            <?php echo csrfField(); ?>

            <!-- Company Info -->
            <h4 class="form-section-title">Host Organization</h4>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="company_name">
                        Company / Organization Name <span class="required">*</span>
                    </label>
                    <input type="text"
                           id="company_name"
                           name="company_name"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['company_name'] ?? ''); ?>"
                           placeholder="e.g., Tech Corp Ltd"
                           required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="company_address">Address</label>
                    <input type="text"
                           id="company_address"
                           name="company_address"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['company_address'] ?? ''); ?>"
                           placeholder="Street, City, Country">
                </div>
            </div>

            <!-- Supervisor Info -->
            <h4 class="form-section-title">Supervisor Information</h4>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="supervisor_name">
                        Supervisor Name <span class="required">*</span>
                    </label>
                    <input type="text"
                           id="supervisor_name"
                           name="supervisor_name"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['supervisor_name'] ?? ''); ?>"
                           placeholder="e.g., Jane Smith"
                           required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="supervisor_email">Supervisor Email</label>
                    <input type="email"
                           id="supervisor_email"
                           name="supervisor_email"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['supervisor_email'] ?? ''); ?>"
                           placeholder="supervisor@company.com">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="supervisor_phone">Supervisor Phone</label>
                    <input type="tel"
                           id="supervisor_phone"
                           name="supervisor_phone"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['supervisor_phone'] ?? ''); ?>"
                           placeholder="e.g., 0712345678"
                           inputmode="numeric"
                           pattern="[0-9]{10}"
                           minlength="10"
                           maxlength="10"
                           title="Enter exactly 10 digits">
                </div>
            </div>

            <!-- Placement Period -->
            <h4 class="form-section-title">Placement Period</h4>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="start_date">
                        Start Date <span class="required">*</span>
                    </label>
                    <input type="date"
                           id="start_date"
                           name="start_date"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['start_date'] ?? ''); ?>"
                           required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="end_date">
                        End Date <span class="required">*</span>
                    </label>
                    <input type="date"
                           id="end_date"
                           name="end_date"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['end_date'] ?? ''); ?>"
                           required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="academic_year">
                        Academic Year <span class="required">*</span>
                    </label>
                    <select id="academic_year" name="academic_year" class="form-control" required>
                        <option value="">Select academic year...</option>
                        <?php foreach ($years as $year): ?>
                            <option value="<?php echo $year; ?>"
                                    <?php echo (isset($formData['academic_year']) && $formData['academic_year'] == $year) ? 'selected' : ''; ?>>
                                <?php echo $year; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <!-- Acceptance Letter -->
            <h4 class="form-section-title">Acceptance Letter</h4>

            <div class="form-group">
                <label class="form-label" for="acceptance_letter">
                    Upload Acceptance Letter <span class="required">*</span>
                </label>
                <input type="file"
                       id="acceptance_letter"
                       name="acceptance_letter"
                       class="form-control-file"
                       accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                       required>
                <div class="form-hint">
                    Upload the official acceptance letter from the host organization.
                    Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5MB.
                </div>
            </div>

            <!-- Additional Notes -->
            <div class="form-group">
                <label class="form-label" for="additional_notes">Additional Notes</label>
                <textarea id="additional_notes"
                          name="additional_notes"
                          class="form-control"
                          rows="3"
                          placeholder="Any additional information that might help with the review (optional)..."><?php echo htmlspecialchars($formData['additional_notes'] ?? ''); ?></textarea>
            </div>

            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Submit Placement
                </button>
                <a href="<?php echo BASE_URL; ?>/student/my_placements.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
    <?php endif; ?>

    <!-- Info Card -->
    <div class="info-card">
        <div class="info-icon">ℹ</div>
        <div class="info-content">
            <h4>About Placement Submission</h4>
            <ul>
                <li>You can only have <strong>one pending submission</strong> at a time</li>
                <li>Your submission is sent to the internship office and your faculty administrator</li>
                <li>Once approved, it becomes the official record of your placement</li>
                <li>If rejected, you'll see the reason and can submit a corrected version</li>
                <li>Keep a copy of the acceptance letter for your own records</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .submit-placement-page { max-width: 900px; margin: 0 auto; }

    /* Info Banner */
    .info-banner {
        display: flex;
        gap: 16px;
        align-items: flex-start;
        padding: 20px 24px;
        background: linear-gradient(135deg, var(--accent-light), var(--page-bg));
        border: 1px solid var(--border-color);
        border-radius: 12px;
        margin-bottom: 20px;
    }

    .info-banner-icon { font-size: 36px; flex-shrink: 0; }

    .info-banner-text h3 {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }

    .info-banner-text p {
        font-size: 14px;
        color: var(--secondary-text);
        margin: 0;
        line-height: 1.6;
    }

    /* Form */
    .placement-form { display: flex; flex-direction: column; gap: 16px; }

    .form-section-title {
        font-size: 14px;
        font-weight: 600;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin: 8px 0 4px 0;
        padding-bottom: 6px;
        border-bottom: 1px solid var(--border-color);
    }

    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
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
        transition: all 0.2s ease;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }

    textarea.form-control { resize: vertical; font-family: inherit; }
    select.form-control { cursor: pointer; }

    .form-control-file {
        display: block;
        padding: 8px 0;
        font-size: 14px;
        color: var(--primary-text);
        cursor: pointer;
        width: 100%;
    }

    .form-control-file::-webkit-file-upload-button {
        padding: 8px 16px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        background: var(--page-bg);
        color: var(--primary-text);
        cursor: pointer;
        font-family: inherit;
        font-size: 13px;
        transition: all 0.2s ease;
    }

    .form-control-file::-webkit-file-upload-button:hover {
        background: var(--border-color);
    }

    /* Card */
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

    .card-title { font-size: 16px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 13px; color: var(--secondary-text); }

    /* Form Actions */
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

    .btn-primary { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-icon { font-size: 16px; }

    /* Alerts */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
    }

    .alert-danger  { background: #FDF0ED; border-left-color: var(--danger);  color: #8A4A3A; }
    .alert-warning { background: #FDF7EB; border-left-color: var(--warning); color: #8A6D2A; }

    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }
    .alert-content ul li { margin-bottom: 2px; }
    .alert-content p { margin: 4px 0 0 0; }
    .alert-content a { color: inherit; font-weight: 600; text-decoration: underline; }

    /* Info Card */
    .info-card {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        background: #EBF2FA;
        border-radius: 12px;
        padding: 16px 20px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }

    .info-icon { font-size: 24px; flex-shrink: 0; }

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

    .info-content ul li { margin-bottom: 4px; }

    /* Responsive */
    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card { padding: 16px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .alert-content { flex-direction: column; }
        .info-card { flex-direction: column; }
        .info-banner { flex-direction: column; }
    }

    @media (max-width: 480px) {
        .form-control { font-size: 13px; padding: 8px 12px; }
        .card { padding: 12px; }
        .info-banner { padding: 16px; }
    }
</style>

<?php
require_once dirname(__DIR__) . '/includes/footer.php';
?>