<?php
// student/submit_placement.php - Submit internship placement details

// Define page title
$pageTitle = 'Submit Placement';
$pageSubtitle = 'Submit your internship placement details and acceptance letter';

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
require_once dirname(__DIR__) . '/includes/internship_periods.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';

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

$applicationInput = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['application_id'] ?? $_GET['application_id'] ?? null)
    : ($_GET['application_id'] ?? null);
$requestedApplicationId = null;
if ($applicationInput !== null && $applicationInput !== '') {
    $requestedApplicationId = is_scalar($applicationInput)
        ? filter_var($applicationInput, FILTER_VALIDATE_INT)
        : false;
    if ($requestedApplicationId === false || $requestedApplicationId <= 0) {
        setFlash('error', 'Invalid approved application.');
        redirect(BASE_URL . '/student/my_applications.php');
        exit;
    }
}

$approvedPartnerApplications = dbFetchAll(
    "SELECT a.application_id, a.status, a.acceptance_letter_path,
            o.title AS opportunity_title, e.company_name
     FROM applications a
     JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
     JOIN employers e ON e.employer_id = o.employer_id
     WHERE a.student_id = ? AND a.status = 'approved'
     ORDER BY a.reviewed_at DESC, a.application_id DESC",
    [(int)$student['student_id']]
);
$approvedApplicationsById = [];
$availableDashboardLetters = [];
$applicationUploadRoot = realpath(APPLICATION_UPLOAD_PATH);
foreach ($approvedPartnerApplications as $application) {
    $applicationId = (int)$application['application_id'];
    $approvedApplicationsById[$applicationId] = $application;
    $expectedLetterPath = $applicationId . '/acceptance_letter.pdf';

    if (
        $application['acceptance_letter_path'] !== $expectedLetterPath
        || $applicationUploadRoot === false
    ) {
        continue;
    }

    $candidatePath = realpath(
        APPLICATION_UPLOAD_PATH . DIRECTORY_SEPARATOR
        . $applicationId . DIRECTORY_SEPARATOR . 'acceptance_letter.pdf'
    );
    if (
        $candidatePath !== false
        && strpos($candidatePath, $applicationUploadRoot . DIRECTORY_SEPARATOR) === 0
        && is_file($candidatePath)
        && is_readable($candidatePath)
    ) {
        $availableDashboardLetters[] = [
            'application' => $application,
            'path' => $candidatePath,
            'url' => acceptanceLetterUrl($expectedLetterPath),
        ];
    }
}

if ($requestedApplicationId !== null && !isset($approvedApplicationsById[$requestedApplicationId])) {
    setFlash('error', 'Only your approved partner-company applications can provide an acceptance letter.');
    redirect(BASE_URL . '/student/my_applications.php');
    exit;
}

$partnerApplication = null;
$dashboardLetterPath = null;
$dashboardLetterUrl = null;
if ($requestedApplicationId !== null) {
    $partnerApplication = $approvedApplicationsById[$requestedApplicationId];
} elseif ($availableDashboardLetters) {
    $partnerApplication = $availableDashboardLetters[0]['application'];
}

foreach ($availableDashboardLetters as $dashboardLetter) {
    if ((int)$dashboardLetter['application']['application_id'] === (int)($partnerApplication['application_id'] ?? 0)) {
        $partnerApplication = $dashboardLetter['application'];
        $dashboardLetterPath = $dashboardLetter['path'];
        $dashboardLetterUrl = $dashboardLetter['url'];
        break;
    }
}
if ($dashboardLetterPath === null && $availableDashboardLetters) {
    $partnerApplication = $availableDashboardLetters[0]['application'];
    $dashboardLetterPath = $availableDashboardLetters[0]['path'];
    $dashboardLetterUrl = $availableDashboardLetters[0]['url'];
}
$dashboardLetterAvailable = $dashboardLetterPath !== null;

$scheduleTableReady = internshipPeriodScheduleTableExists();
$currentPeriod = $scheduleTableReady ? getCurrentInternshipPeriod() : null;
$scheduledPeriodReady = $currentPeriod
    && validateDate($currentPeriod['start_date'])
    && validateDate($currentPeriod['end_date'])
    && strtotime($currentPeriod['end_date']) > strtotime($currentPeriod['start_date']);

// Check if student already has a pending placement
$existingPending = dbFetchOne(
    "SELECT placement_id FROM internship_placements 
     WHERE student_id = ? AND status = 'pending'",
    [$student['student_id']]
);
$approvedPlacement = dbFetchOne(
    "SELECT placement_id, resubmission_allowed
     FROM internship_placements
     WHERE student_id = ? AND status = 'approved'
     ORDER BY placement_id DESC
     LIMIT 1",
    [$student['student_id']]
);
$canSubmitPlacement = !$existingPending
    && (!$approvedPlacement || (int)$approvedPlacement['resubmission_allowed'] === 1);

// Initialize variables
$errors  = [];
$success = false;
$formData = ['company_name' => '', 'company_address' => ''];

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif ($existingPending) {
        $errors[] = 'You already have a pending placement submission. Please wait for it to be reviewed before submitting another.';
    } elseif ($approvedPlacement && (int)$approvedPlacement['resubmission_allowed'] !== 1) {
        $errors[] = 'Your placement has already been approved. Contact your administrator if you need to change your placement and resubmit your acceptance letter.';
    } else {
        // Get form data
        $company_name = is_string($_POST['company_name'] ?? null) ? trim($_POST['company_name']) : '';
        $company_address = is_string($_POST['company_address'] ?? null) ? trim($_POST['company_address']) : '';
        $letterSource = is_string($_POST['letter_source'] ?? null)
            ? trim($_POST['letter_source'])
            : ($dashboardLetterAvailable ? 'dashboard' : 'upload');

        $formData = [
            'company_name'     => $company_name,
            'company_address'  => $company_address,
        ];

        // Validation
        if (empty($company_name)) {
            $errors[] = 'Company name is required.';
        } elseif (strlen($company_name) < 2) {
            $errors[] = 'Company name must be at least 2 characters long.';
        } elseif (mb_strlen($company_name) > 150) {
            $errors[] = 'Organization name cannot exceed 150 characters.';
        }

        if ($company_address === '') {
            $errors[] = 'Organization address is required.';
        } elseif (mb_strlen($company_address) > 255) {
            $errors[] = 'Organization address cannot exceed 255 characters.';
        }

        // Use the accepted partner letter or upload a file from the device.
        $letterFilename = null;
        if (empty($errors)) {
            if ($letterSource === 'dashboard') {
                if (!$dashboardLetterAvailable) {
                    $errors[] = 'The acceptance letter from this approved application is no longer available. Choose a file to continue.';
                } elseif (
                    !is_dir(PLACEMENT_UPLOAD_PATH)
                    && !mkdir(PLACEMENT_UPLOAD_PATH, 0755, true)
                    && !is_dir(PLACEMENT_UPLOAD_PATH)
                ) {
                    $errors[] = 'The acceptance letter could not be saved. Please try again or contact an administrator.';
                } else {
                    $letterFilename = 'placement_app_' . (int)$partnerApplication['application_id']
                        . '_' . bin2hex(random_bytes(12)) . '.pdf';
                    $destinationPath = PLACEMENT_UPLOAD_PATH . DIRECTORY_SEPARATOR . $letterFilename;
                    if (!@copy($dashboardLetterPath, $destinationPath)) {
                        error_log('Could not forward the partner acceptance letter for application #' . (int)$partnerApplication['application_id']);
                        $letterFilename = null;
                        $errors[] = 'The acceptance letter could not be forwarded. Please choose a file to continue.';
                    }
                }
            } elseif ($letterSource === 'upload') {
                if (!isset($_FILES['acceptance_letter']) || $_FILES['acceptance_letter']['error'] === UPLOAD_ERR_NO_FILE) {
                    $errors[] = 'Please choose the acceptance letter from your files.';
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
            } else {
                $errors[] = 'Choose an acceptance letter source.';
            }
        }

        // Save to database
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                dbFetchOne(
                    'SELECT student_id FROM students WHERE student_id = ? FOR UPDATE',
                    [$student['student_id']]
                );
                $pendingPlacement = dbFetchOne(
                    "SELECT placement_id FROM internship_placements
                     WHERE student_id = ? AND status = 'pending'
                     LIMIT 1 FOR UPDATE",
                    [$student['student_id']]
                );
                $approvedPlacement = dbFetchOne(
                    "SELECT placement_id, resubmission_allowed
                     FROM internship_placements
                     WHERE student_id = ? AND status = 'approved'
                     ORDER BY placement_id DESC
                     LIMIT 1 FOR UPDATE",
                    [$student['student_id']]
                );
                if ($pendingPlacement) {
                    throw new DomainException('You already have a pending placement submission. Please wait for it to be reviewed before submitting another.');
                }
                if ($approvedPlacement && (int)$approvedPlacement['resubmission_allowed'] !== 1) {
                    throw new DomainException('Your placement has already been approved. Contact your administrator if you need to change your placement and resubmit your acceptance letter.');
                }

                $scheduledPeriod = $scheduleTableReady ? dbFetchOne(
                    "SELECT schedule_id, start_date, end_date
                     FROM internship_period_schedules
                     WHERE is_current = 1
                     ORDER BY schedule_id DESC
                     LIMIT 1
                     FOR UPDATE"
                ) : null;
                $start_date = null;
                $end_date = null;
                $academic_year = null;
                if ($scheduledPeriod) {
                    if (
                        !validateDate($scheduledPeriod['start_date'])
                        || !validateDate($scheduledPeriod['end_date'])
                        || strtotime($scheduledPeriod['end_date']) <= strtotime($scheduledPeriod['start_date'])
                    ) {
                        throw new RuntimeException('The active internship period has invalid dates.');
                    }

                    $start_date = $scheduledPeriod['start_date'];
                    $end_date = $scheduledPeriod['end_date'];
                    $academic_year = getAcademicYear($start_date);
                }

                $placementId = dbInsert('internship_placements', [
                    'student_id'        => $student['student_id'],
                    'faculty_id'        => $student['faculty_id'],
                    'company_name'      => $company_name,
                    'company_address'   => $company_address,
                    'supervisor_name'   => null,
                    'supervisor_email'  => null,
                    'supervisor_phone'  => null,
                    'start_date'        => $start_date,
                    'end_date'          => $end_date,
                    'academic_year'     => $academic_year,
                    'acceptance_letter' => $letterFilename,
                    'additional_notes'  => null,
                    'status'            => 'pending',
                    'submitted_at'      => date('Y-m-d H:i:s')
                ]);

                if (!$placementId) {
                    throw new Exception('Failed to save placement.');
                }

                if ($approvedPlacement) {
                    $permissionConsumed = dbUpdate(
                        'internship_placements',
                        ['resubmission_allowed' => 0],
                        'placement_id = ? AND resubmission_allowed = ?',
                        [$approvedPlacement['placement_id'], 1]
                    );
                    if (!$permissionConsumed || dbFetchOne(
                        'SELECT placement_id FROM internship_placements WHERE placement_id = ? AND resubmission_allowed = ?',
                        [$approvedPlacement['placement_id'], 1]
                    )) {
                        throw new Exception('Failed to consume the placement resubmission permission.');
                    }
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

            } catch (DomainException $e) {
                dbRollback();
                $canSubmitPlacement = false;

                if ($letterFilename) {
                    $path = PLACEMENT_UPLOAD_PATH . '/' . $letterFilename;
                    if (file_exists($path)) {
                        unlink($path);
                    }
                }

                $errors[] = $e->getMessage();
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
            <p>Enter the host organization name and address, then attach its acceptance letter. The internship dates are set by the administrators.</p>
            <?php if ($scheduledPeriodReady): ?>
                <p class="scheduled-period">
                    Scheduled internship period:
                    <strong><?php echo formatDate($currentPeriod['start_date'], 'd M Y'); ?> – <?php echo formatDate($currentPeriod['end_date'], 'd M Y'); ?></strong>
                </p>
            <?php else: ?>
                <p class="scheduled-period-warning">No period is scheduled yet. You can still submit your placement; administrators will add the internship dates when they schedule the period.</p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Pending Notice -->
    <?php if ($existingPending): ?>
        <div class="alert alert-warning">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>You already have a pending placement submission.</strong>
                    <p>Please wait for the internship office to review it before submitting another. 
                       You can check its status on the <a href="<?php echo BASE_URL; ?>/student/my_placements.php">My Placements</a> page.</p>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($approvedPlacement && (int)$approvedPlacement['resubmission_allowed'] !== 1): ?>
        <div class="alert alert-warning">
            <div class="alert-content">
                <span class="alert-icon">!</span>
                <div>
                    <strong>Your placement has already been approved.</strong>
                    <p>You cannot submit another placement or apply for another opportunity unless an administrator allows a one-time acceptance-letter resubmission.</p>
                </div>
            </div>
        </div>
    <?php elseif ($approvedPlacement && (int)$approvedPlacement['resubmission_allowed'] === 1): ?>
        <div class="alert alert-info">
            <div class="alert-content">
                <span class="alert-icon">i</span>
                <div>
                    <strong>Your administrator has allowed one resubmission.</strong>
                    <p>This permission will be used when you submit your replacement placement for review.</p>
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
    <?php if ($canSubmitPlacement): ?>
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
                           maxlength="150"
                           required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="company_address">
                        Address <span class="required">*</span>
                    </label>
                    <input type="text"
                           id="company_address"
                           name="company_address"
                           class="form-control"
                           value="<?php echo htmlspecialchars($formData['company_address'] ?? ''); ?>"
                           placeholder="Street, City, Country"
                           maxlength="255"
                           required>
                </div>
            </div>

            <!-- Acceptance Letter -->
            <h4 class="form-section-title">Acceptance Letter</h4>

            <div class="form-group">
                <label class="form-label" for="acceptance_letter">
                    Upload Acceptance Letter <span class="required">*</span>
                </label>
                <?php if ($dashboardLetterAvailable): ?>
                    <div class="acceptance-letter-options">
                        <label>
                            <input type="radio" name="letter_source" value="dashboard" checked>
                            <?php if (count($availableDashboardLetters) > 1): ?>
                                <span>Use an acceptance letter already on your student dashboard</span>
                            <?php else: ?>
                                <span>Use the acceptance letter already on your student dashboard for
                                    <strong><?php echo htmlspecialchars($partnerApplication['company_name']); ?></strong>
                                </span>
                            <?php endif; ?>
                        </label>
                        <?php if (count($availableDashboardLetters) > 1): ?>
                            <label for="dashboard_application_id">Choose the dashboard acceptance letter</label>
                            <select id="dashboard_application_id" name="application_id" class="form-control">
                                <?php foreach ($availableDashboardLetters as $dashboardLetter): ?>
                                    <?php $letterApplication = $dashboardLetter['application']; ?>
                                    <option value="<?php echo (int)$letterApplication['application_id']; ?>"
                                        data-url="<?php echo htmlspecialchars($dashboardLetter['url'], ENT_QUOTES, 'UTF-8'); ?>"
                                        <?php echo (int)$letterApplication['application_id'] === (int)$partnerApplication['application_id'] ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($letterApplication['company_name'] . ' — ' . $letterApplication['opportunity_title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <input type="hidden" name="application_id" value="<?php echo (int)$partnerApplication['application_id']; ?>">
                        <?php endif; ?>
                        <a id="dashboard-letter-preview" href="<?php echo htmlspecialchars($dashboardLetterUrl, ENT_QUOTES, 'UTF-8'); ?>"
                           target="_blank" rel="noopener">View existing acceptance letter</a>
                        <label>
                            <input type="radio" name="letter_source" value="upload">
                            <span>Choose an acceptance letter from your files</span>
                        </label>
                    </div>
                <?php endif; ?>
                <?php if (!$dashboardLetterAvailable && $partnerApplication): ?>
                    <input type="hidden" name="application_id" value="<?php echo (int)$partnerApplication['application_id']; ?>">
                <?php endif; ?>
                <div id="acceptance-letter-file-group" <?php echo $dashboardLetterAvailable ? 'hidden' : ''; ?>>
                <input type="file"
                       id="acceptance_letter"
                       name="acceptance_letter"
                       class="form-control-file"
                       accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"
                       <?php echo $dashboardLetterAvailable ? '' : 'required'; ?>>
                </div>
                <div class="form-hint">
                    <?php echo $dashboardLetterAvailable
                        ? 'Forward the letter already on your dashboard, or choose another copy from your files.'
                        : 'Upload the official acceptance letter from the host organization.'; ?>
                    Allowed: PDF, DOC, DOCX, JPG, PNG. Max size: 5MB.
                </div>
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
        <div class="info-icon"></div>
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

<?php if ($dashboardLetterAvailable): ?>
    <script>
        (function () {
            var sourceOptions = document.querySelectorAll('input[name="letter_source"]');
            var fileGroup = document.getElementById('acceptance-letter-file-group');
            var fileInput = document.getElementById('acceptance_letter');
            var applicationSelect = document.getElementById('dashboard_application_id');
            var letterPreview = document.getElementById('dashboard-letter-preview');
            if (!fileGroup || !fileInput) return;

            function updateLetterInput() {
                var selected = document.querySelector('input[name="letter_source"]:checked');
                var useDashboardLetter = selected && selected.value === 'dashboard';
                fileGroup.hidden = Boolean(useDashboardLetter);
                fileInput.disabled = Boolean(useDashboardLetter);
                fileInput.required = !useDashboardLetter;
            }

            sourceOptions.forEach(function (option) {
                option.addEventListener('change', updateLetterInput);
            });
            if (applicationSelect && letterPreview) {
                applicationSelect.addEventListener('change', function () {
                    letterPreview.href = applicationSelect.options[applicationSelect.selectedIndex].dataset.url;
                });
            }
            updateLetterInput();
        })();
    </script>
<?php endif; ?>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .submit-placement-page { max-width: 900px; margin: 0 auto; }
    .scheduled-period { margin-top: 8px; }
    .scheduled-period-warning { margin-top: 8px; color: var(--danger-color, #b42318); }
    .acceptance-letter-options { display: grid; gap: 10px; margin: 8px 0 12px; }
    .acceptance-letter-options label { display: flex; align-items: flex-start; gap: 8px; }
    .acceptance-letter-options a { margin-left: 26px; }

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