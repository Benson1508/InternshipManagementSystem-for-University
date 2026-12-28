<?php
// admin/opportunities/add_opportunity.php - Add new internship opportunity

// Define page title
$pageTitle = 'Post Opportunity';
$pageSubtitle = 'Create a new internship opportunity for students';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';

// Get all employers for dropdown
$employers = dbFetchAll(
    "SELECT employer_id, company_name, contact_name, contact_email
     FROM employers
     ORDER BY company_name"
);

// Initialize variables
$errors = [];
$success = false;
$newOpportunityId = null;
$application_deadline = date('Y-m-d', strtotime('+25 days'));

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Get form data
        $employer_id     = isset($_POST['employer_id'])     ? (int)$_POST['employer_id']     : 0;
        $title           = trim($_POST['title'] ?? '');
        $description     = trim($_POST['description'] ?? '');
        $slots_available = isset($_POST['slots_available']) ? (int)$_POST['slots_available'] : 0;
        $academic_year   = trim($_POST['academic_year'] ?? '');
        $application_deadline = trim($_POST['application_deadline'] ?? '');
        $application_url = trim($_POST['application_url'] ?? '');
        $status          = trim($_POST['status'] ?? 'open');

        // Design B fields (required for approval + acceptance letter generation)
        $start_date       = trim($_POST['start_date']       ?? '');
        $end_date         = trim($_POST['end_date']         ?? '');
        $location         = trim($_POST['location']         ?? '');
        $supervisor_name  = trim($_POST['supervisor_name']  ?? '');
        $supervisor_email = trim($_POST['supervisor_email'] ?? '');

        // Validation
        if (empty($employer_id)) {
            $errors[] = 'Please select an employer.';
        }

        if (empty($title)) {
            $errors[] = 'Opportunity title is required.';
        } elseif (strlen($title) < 3) {
            $errors[] = 'Title must be at least 3 characters long.';
        }

        if (empty($description)) {
            $errors[] = 'Description is required.';
        } elseif (strlen($description) < 20) {
            $errors[] = 'Description must be at least 20 characters long.';
        }

        if ($slots_available < 1) {
            $errors[] = 'At least 1 slot must be available.';
        } elseif ($slots_available > 100) {
            $errors[] = 'Maximum 100 slots allowed.';
        }

        if (empty($academic_year)) {
            $errors[] = 'Academic year is required.';
        }

        if (!validateDateNotInPast($application_deadline)) {
            $errors[] = 'Choose a valid application deadline that is today or later.';
        }

        if ($application_url !== '') {
            $applicationUrlParts = parse_url($application_url);
            if (filter_var($application_url, FILTER_VALIDATE_URL) === false
                || strlen($application_url) > 2048
                || !is_array($applicationUrlParts)
                || !isset($applicationUrlParts['scheme'])
                || !in_array(strtolower($applicationUrlParts['scheme']), ['http', 'https'], true)) {
                $errors[] = 'Enter a valid application link beginning with http:// or https://.';
            }
        }

        // Design B validation
        if (empty($start_date)) {
            $errors[] = 'Start date is required.';
        } elseif (!validateDate($start_date)) {
            $errors[] = 'Invalid start date format.';
        } elseif (!validateDateNotInPast($start_date)) {
            $errors[] = 'Start date cannot be in the past.';
        }

        if (empty($end_date)) {
            $errors[] = 'End date is required.';
        } elseif (!validateDate($end_date)) {
            $errors[] = 'Invalid end date format.';
        } elseif (!validateDateNotInPast($end_date)) {
            $errors[] = 'End date cannot be in the past.';
        }

        if (!empty($start_date) && !empty($end_date)
            && strtotime($end_date) <= strtotime($start_date)) {
            $errors[] = 'End date must be after start date.';
        }

        if (empty($location)) {
            $errors[] = 'Location is required.';
        }

        if (empty($supervisor_name)) {
            $errors[] = 'Supervisor name is required.';
        }

        if (empty($supervisor_email)) {
            $errors[] = 'Supervisor email is required.';
        } elseif (!validateEmail($supervisor_email)) {
            $errors[] = 'Please enter a valid supervisor email.';
        }

        // If no errors, create the opportunity
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                $opportunityData = [
                    'employer_id'      => $employer_id,
                    'title'            => $title,
                    'description'      => $description,
                    'slots_available'  => $slots_available,
                    'academic_year'    => $academic_year,
                    'application_deadline' => $application_deadline,
                    'application_url'  => $application_url ?: null,
                    'start_date'       => $start_date,
                    'end_date'         => $end_date,
                    'location'         => $location,
                    'supervisor_name'  => $supervisor_name,
                    'supervisor_email' => $supervisor_email,
                    'status'           => $status,
                    'posted_by'        => $_SESSION['user_id'],
                    'created_at'       => date('Y-m-d H:i:s'),
                ];

                $opportunityId = dbInsert('internship_opportunities', $opportunityData);

                if (!$opportunityId) {
                    throw new Exception('Failed to create opportunity.');
                }

                $newOpportunityId = $opportunityId;

                // Get employer name for logging
                $employer = dbFetchOne(
                    "SELECT company_name FROM employers WHERE employer_id = ?",
                    [$employer_id]
                );

                $employerName = $employer['company_name'] ?? 'employer';

                // Log the action
                logAction(
                    $_SESSION['user_id'],
                    'created_opportunity',
                    'opportunity',
                    $opportunityId,
                    "Posted opportunity: {$title} for {$employerName} ({$slots_available} slots)"
                );

                dbCommit();

                $success = true;

                $_POST = [];

                setFlash('success', 'Opportunity posted successfully!');

            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred while posting the opportunity: ' . $e->getMessage();
                error_log('Error posting opportunity: ' . $e->getMessage());
            }
        }
    }
}

// If success, redirect to view
if ($success && $newOpportunityId) {
    redirect(BASE_URL . '/admin/opportunities/view_opportunity.php?id=' . $newOpportunityId);
    exit;
}

// Get years for dropdown
$years = getYearsList();

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- ADD OPPORTUNITY FORM -->
<!-- ============================================ -->

<div class="add-opportunity-page">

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

    <!-- Add Opportunity Form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Post Internship Opportunity</h3>
            <span class="card-subtitle">Create a new opportunity for students to apply</span>
        </div>

        <form method="POST" action="" class="opportunity-form">
            <?php echo csrfField(); ?>

            <!-- ============================================
                 Position basics
                 ============================================ -->
            <h4 class="form-section-title">Position Details</h4>

            <div class="form-row">
                <!-- Employer Selection -->
                <div class="form-group">
                    <label class="form-label" for="employer_id">
                        Employer <span class="required">*</span>
                    </label>
                    <select id="employer_id" name="employer_id" class="form-control" required>
                        <option value="">Select an employer...</option>
                        <?php foreach ($employers as $employer): ?>
                            <option value="<?php echo (int)$employer['employer_id']; ?>"
                                    <?php echo (isset($_POST['employer_id']) && $_POST['employer_id'] == $employer['employer_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($employer['company_name']); ?>
                                (<?php echo htmlspecialchars($employer['contact_name']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">
                        <a href="<?php echo BASE_URL; ?>/admin/employers/add_employer.php" target="_blank">
                            + Add new employer
                        </a>
                    </div>
                </div>

                <!-- Academic Year -->
                <div class="form-group">
                    <label class="form-label" for="academic_year">
                        Academic Year <span class="required">*</span>
                    </label>
                    <select id="academic_year" name="academic_year" class="form-control" required>
                        <option value="">Select academic year...</option>
                        <?php foreach ($years as $year): ?>
                            <option value="<?php echo htmlspecialchars($year); ?>"
                                    <?php echo (isset($_POST['academic_year']) && $_POST['academic_year'] == $year) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($year); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="application_deadline">Application Deadline <span class="required">*</span></label>
                <input type="date" id="application_deadline" name="application_deadline" class="form-control"
                       min="<?php echo date('Y-m-d'); ?>"
                       value="<?php echo htmlspecialchars($_POST['application_deadline'] ?? $application_deadline); ?>" required>
                <div class="form-hint">Applications close at the end of this date. Defaults to 25 days from today.</div>
            </div>

            <div class="form-group">
                <label class="form-label" for="application_url">Company Application Link</label>
                <input type="url" id="application_url" name="application_url" class="form-control"
                       value="<?php echo htmlspecialchars($_POST['application_url'] ?? ''); ?>"
                       placeholder="https://company.example/apply">
                <div class="form-hint">Optional. Students will see this on the opportunity in their dashboard.</div>
            </div>

            <div class="form-row">
                <!-- Title -->
                <div class="form-group">
                    <label class="form-label" for="title">
                        Opportunity Title <span class="required">*</span>
                    </label>
                    <input type="text"
                           id="title"
                           name="title"
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                           placeholder="e.g., Software Development Intern"
                           required>
                </div>

                <!-- Slots Available -->
                <div class="form-group">
                    <label class="form-label" for="slots_available">
                        Number of Slots <span class="required">*</span>
                    </label>
                    <input type="number"
                           id="slots_available"
                           name="slots_available"
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['slots_available'] ?? 1); ?>"
                           min="1"
                           max="100"
                           required>
                    <div class="form-hint">How many students can be placed in this opportunity?</div>
                </div>
            </div>

            <!-- Description -->
            <div class="form-group">
                <label class="form-label" for="description">
                    Description <span class="required">*</span>
                </label>
                <textarea id="description"
                          name="description"
                          class="form-control"
                          rows="5"
                          placeholder="Describe the internship opportunity including responsibilities, requirements, and benefits..."
                          required><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
                <div class="form-hint">Provide a detailed description to help students understand the opportunity.</div>
            </div>

            <!-- ============================================
                 Placement details (Design B)
                 ============================================ -->
            <h4 class="form-section-title">Placement Details</h4>
            <p class="form-section-note">
                These go into the acceptance letter when a student is approved.
            </p>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="start_date">
                        Start Date <span class="required">*</span>
                    </label>
                    <input type="date" id="start_date" name="start_date" class="form-control"
                           min="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo htmlspecialchars($_POST['start_date'] ?? ''); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="end_date">
                        End Date <span class="required">*</span>
                    </label>
                    <input type="date" id="end_date" name="end_date" class="form-control"
                           min="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo htmlspecialchars($_POST['end_date'] ?? ''); ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="location">
                    Location <span class="required">*</span>
                </label>
                <input type="text" id="location" name="location" class="form-control"
                       value="<?php echo htmlspecialchars($_POST['location'] ?? ''); ?>"
                       placeholder="e.g. Kampala, Uganda / Remote" required>
            </div>

            <!-- ============================================
                 Supervisor (Design B)
                 ============================================ -->
            <h4 class="form-section-title">Supervisor</h4>
            <p class="form-section-note">
                The person at the company who will supervise and evaluate the student.
            </p>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="supervisor_name">
                        Supervisor Name <span class="required">*</span>
                    </label>
                    <input type="text" id="supervisor_name" name="supervisor_name" class="form-control"
                           value="<?php echo htmlspecialchars($_POST['supervisor_name'] ?? ''); ?>"
                           placeholder="e.g. Jane Smith" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="supervisor_email">
                        Supervisor Email <span class="required">*</span>
                    </label>
                    <input type="email" id="supervisor_email" name="supervisor_email" class="form-control"
                           value="<?php echo htmlspecialchars($_POST['supervisor_email'] ?? ''); ?>"
                           placeholder="e.g. jane.smith@company.com" required>
                </div>
            </div>

            <!-- ============================================
                 Status
                 ============================================ -->
            <h4 class="form-section-title">Visibility</h4>

            <div class="form-group">
                <label class="form-label" for="status">Status</label>
                <select id="status" name="status" class="form-control">
                    <option value="open"   <?php echo (isset($_POST['status']) && $_POST['status'] === 'open')   ? 'selected' : ''; ?>>Open</option>
                    <option value="closed" <?php echo (isset($_POST['status']) && $_POST['status'] === 'closed') ? 'selected' : ''; ?>>Closed</option>
                </select>
                <div class="form-hint">Open opportunities are visible to students. Closed opportunities are hidden.</div>
            </div>

            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Post Opportunity
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/opportunities/list_opportunities.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>

    <!-- Info Card -->
    <div class="info-card">
        <div class="info-icon"></div>
        <div class="info-content">
            <h4>About Internship Opportunities</h4>
            <ul>
                <li>Opportunities are visible to students on their dashboard</li>
                <li>Students can browse and apply for open opportunities</li>
                <li>Each opportunity can have multiple slots available</li>
                <li>Once all slots are filled, the opportunity will be automatically closed</li>
                <li>You can also manually close an opportunity at any time</li>
                <li>Placement dates and supervisor details are used on the acceptance letter when the employer approves a student</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .add-opportunity-page { max-width: 900px; margin: 0 auto; }

    .opportunity-form { display: flex; flex-direction: column; gap: 16px; }

    .form-section-title {
        font-size: 13px;
        font-weight: 700;
        color: var(--accent-color);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin: 8px 0 4px 0;
        padding-bottom: 8px;
        border-bottom: 2px solid var(--accent-light, #E4ECF7);
    }
    .form-section-note {
        font-size: 13px;
        color: var(--secondary-text);
        margin: -8px 0 8px 0;
        line-height: 1.6;
    }

    .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }
    .form-hint a { color: var(--accent-color); text-decoration: none; }
    .form-hint a:hover { text-decoration: underline; }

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
    textarea.form-control { resize: vertical; font-family: inherit; }
    select.form-control { cursor: pointer; }

    input[type="number"].form-control { -moz-appearance: textfield; }
    input[type="number"].form-control::-webkit-outer-spin-button,
    input[type="number"].form-control::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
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
    .alert-content { display: flex; gap: 12px; align-items: flex-start; }
    .alert-icon { font-size: 24px; flex-shrink: 0; }
    .alert-content ul { margin: 6px 0 0 20px; padding: 0; }
    .alert-content ul li { margin-bottom: 2px; }

    .info-card {
        display: flex; align-items: flex-start; gap: 14px;
        background: #EBF2FA; border-radius: 12px;
        padding: 16px 20px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    .info-icon { font-size: 24px; flex-shrink: 0; }
    .info-content h4 {
        font-size: 15px; font-weight: 600;
        color: var(--primary-text); margin: 0 0 6px 0;
    }
    .info-content ul {
        margin: 0; padding: 0 0 0 20px;
        font-size: 14px; color: var(--secondary-text);
    }
    .info-content ul li { margin-bottom: 4px; }

    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card { padding: 16px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .alert-content { flex-direction: column; }
        .info-card { flex-direction: column; }
    }
    @media (max-width: 480px) {
        .form-control { font-size: 13px; padding: 8px 12px; }
        .card { padding: 12px; }
    }
</style>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>