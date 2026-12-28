<?php
// employer/opportunities/add_opportunity.php
// Post a new internship opportunity.

$pageTitle = 'Post Opportunity';
$pageSubtitle = 'Create a new internship position for students to apply to';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

if (!function_exists('logAction')) {
    require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
}

// ============================================
// Load employer
// ============================================
$employer = dbFetchOne(
    "SELECT employer_id, company_name, contact_name
     FROM employers
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$employerId = (int)$employer['employer_id'];

// ============================================
// Form state
// ============================================
$errors = [];
$values = [
    'title'            => '',
    'description'      => '',
    'slots_available'  => 1,
    'academic_year'    => getAcademicYear(),
    'start_date'       => '',
    'end_date'         => '',
    'location'         => '',
    'supervisor_name'  => '',
    'supervisor_email' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Collect inputs
        foreach ($values as $k => $_) {
            $values[$k] = trim($_POST[$k] ?? '');
        }
        $values['slots_available'] = (int)($values['slots_available'] ?: 1);

        // ---------- Validation ----------
        if ($values['title'] === '') {
            $errors[] = 'Position title is required.';
        } elseif (mb_strlen($values['title']) > 150) {
            $errors[] = 'Title must be 150 characters or fewer.';
        }

        if ($values['description'] === '') {
            $errors[] = 'Description is required.';
        }

        if ($values['slots_available'] < 1 || $values['slots_available'] > 100) {
            $errors[] = 'Slots available must be between 1 and 100.';
        }

        if ($values['academic_year'] === '') {
            $errors[] = 'Academic year is required.';
        }

        if ($values['start_date'] === '' || !validateDate($values['start_date'])) {
            $errors[] = 'Valid start date is required.';
        } elseif (!validateDateNotInPast($values['start_date'])) {
            $errors[] = 'Start date cannot be in the past.';
        }

        if ($values['end_date'] === '' || !validateDate($values['end_date'])) {
            $errors[] = 'Valid end date is required.';
        } elseif (!validateDateNotInPast($values['end_date'])) {
            $errors[] = 'End date cannot be in the past.';
        }

        if (!empty($values['start_date']) && !empty($values['end_date'])
            && strtotime($values['end_date']) <= strtotime($values['start_date'])) {
            $errors[] = 'End date must be after start date.';
        }

        if ($values['location'] === '') {
            $errors[] = 'Location is required.';
        }

        if ($values['supervisor_name'] === '') {
            $errors[] = 'Supervisor name is required.';
        }

        if ($values['supervisor_email'] === '' || !validateEmail($values['supervisor_email'])) {
            $errors[] = 'Valid supervisor email is required.';
        }

        // ---------- Insert ----------
        if (empty($errors)) {
            try {
                $opportunityId = dbInsert('internship_opportunities', [
                    'employer_id'       => $employerId,
                    'title'             => $values['title'],
                    'description'       => $values['description'],
                    'slots_available'   => (int)$values['slots_available'],
                    'academic_year'     => $values['academic_year'],
                    'start_date'        => $values['start_date'],
                    'end_date'          => $values['end_date'],
                    'location'          => $values['location'],
                    'supervisor_name'   => $values['supervisor_name'],
                    'supervisor_email'  => $values['supervisor_email'],
                    'status'            => 'open',
                    'posted_by'         => $_SESSION['user_id'],
                    'created_at'        => date('Y-m-d H:i:s'),
                ]);

                if (!$opportunityId) {
                    throw new Exception('Failed to create opportunity.');
                }

                if (function_exists('logAction')) {
                    logAction(
                        $_SESSION['user_id'],
                        'created_opportunity',
                        'opportunity',
                        $opportunityId,
                        "Posted opportunity: {$values['title']}"
                    );
                }

                setFlash('success', 'Opportunity posted successfully. Students can now apply.');
                redirect(BASE_URL . '/employer/opportunities/list_opportunities.php');
                exit;

            } catch (Throwable $e) {
                error_log('Error posting opportunity: ' . $e->getMessage());
                $errors[] = 'An error occurred while posting the opportunity. Please try again.';
            }
        }
    }
}

// Academic years list for the dropdown
$yearsList = [];
$currentYear = (int)date('Y');
for ($i = -1; $i <= 2; $i++) {
    $y = $currentYear + $i;
    $yearsList[] = $y . '/' . ($y + 1);
}
if (!in_array($values['academic_year'], $yearsList, true) && $values['academic_year'] !== '') {
    $yearsList[] = $values['academic_year'];
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="emp-add-opp-page">

    <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php" class="back-link">
        ← Back to My Opportunities
    </a>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach ($errors as $e): ?>
                    <li><?php echo htmlspecialchars($e); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="page-intro">
        <h1>Post a New Internship Opportunity</h1>
        <p>Fill in the position details below. Once posted, students will see your opportunity on the
           <strong>Browse Opportunities</strong> page and can apply with their documents.</p>
    </div>

    <form method="POST" action="" class="opp-form">
        <?php echo csrfField(); ?>

        <!-- ============================================
             Position details
             ============================================ -->
        <div class="form-card">
            <div class="card-section-title">Position Details</div>

            <div class="form-group">
                <label class="form-label" for="title">
                    Position Title <span class="required">*</span>
                </label>
                <input type="text" id="title" name="title" class="form-control"
                       value="<?php echo htmlspecialchars($values['title']); ?>"
                       placeholder="e.g. Software Developer Intern"
                       maxlength="150" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="description">
                    Description <span class="required">*</span>
                </label>
                <textarea id="description" name="description" class="form-control" rows="6"
                          placeholder="Describe the role, responsibilities, and any qualifications you're looking for..."
                          required><?php echo htmlspecialchars($values['description']); ?></textarea>
                <div class="form-hint">
                    Tell students what the role involves. Clear descriptions attract better applications.
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="slots_available">
                        Slots Available <span class="required">*</span>
                    </label>
                    <input type="number" id="slots_available" name="slots_available" class="form-control"
                           value="<?php echo (int)$values['slots_available']; ?>"
                           min="1" max="100" required>
                    <div class="form-hint">How many students can you take for this role?</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="academic_year">
                        Academic Year <span class="required">*</span>
                    </label>
                    <select id="academic_year" name="academic_year" class="form-control" required>
                        <?php foreach ($yearsList as $y): ?>
                            <option value="<?php echo htmlspecialchars($y); ?>"
                                    <?php echo ($values['academic_year'] === $y) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>

        <!-- ============================================
             Placement details
             ============================================ -->
        <div class="form-card">
            <div class="card-section-title">Placement Details</div>
            <p class="card-section-note">
                These details go into the acceptance letter when you approve an applicant.
            </p>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="start_date">
                        Start Date <span class="required">*</span>
                    </label>
                    <input type="date" id="start_date" name="start_date" class="form-control"
                           min="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo htmlspecialchars($values['start_date']); ?>" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="end_date">
                        End Date <span class="required">*</span>
                    </label>
                    <input type="date" id="end_date" name="end_date" class="form-control"
                           min="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo htmlspecialchars($values['end_date']); ?>" required>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="location">
                    Location <span class="required">*</span>
                </label>
                <input type="text" id="location" name="location" class="form-control"
                       value="<?php echo htmlspecialchars($values['location']); ?>"
                       placeholder="e.g. Kampala, Uganda / Remote" required>
            </div>
        </div>

        <!-- ============================================
             Supervisor
             ============================================ -->
        <div class="form-card">
            <div class="card-section-title">Supervisor</div>
            <p class="card-section-note">
                The person at your company who will supervise and evaluate the student.
            </p>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="supervisor_name">
                        Supervisor Name <span class="required">*</span>
                    </label>
                    <input type="text" id="supervisor_name" name="supervisor_name" class="form-control"
                           value="<?php echo htmlspecialchars($values['supervisor_name']); ?>"
                           placeholder="e.g. Jane Smith" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="supervisor_email">
                        Supervisor Email <span class="required">*</span>
                    </label>
                    <input type="email" id="supervisor_email" name="supervisor_email" class="form-control"
                           value="<?php echo htmlspecialchars($values['supervisor_email']); ?>"
                           placeholder="e.g. jane.smith@company.com" required>
                </div>
            </div>
        </div>

        <!-- ============================================
             Actions
             ============================================ -->
        <div class="form-actions">
            <button type="submit" class="btn btn-primary">
                 Post Opportunity
            </button>
            <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php"
               class="btn btn-secondary">
                Cancel
            </a>
        </div>
    </form>
</div>

<style>
    .emp-add-opp-page { max-width: 780px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    .page-intro { margin-bottom: 22px; }
    .page-intro h1 {
        font-size: 22px; font-weight: 700; color: var(--primary-text);
        margin: 0 0 6px 0;
    }
    .page-intro p {
        font-size: 14px; color: var(--secondary-text);
        margin: 0; line-height: 1.6;
    }

    .opp-form { display: flex; flex-direction: column; gap: 20px; }

    .form-card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 22px 24px;
    }

    .card-section-title {
        font-size: 13px; font-weight: 700;
        color: var(--accent-color);
        text-transform: uppercase; letter-spacing: 0.5px;
        margin: 0 0 16px 0;
        padding-bottom: 8px;
        border-bottom: 2px solid var(--accent-light, #E4ECF7);
    }
    .card-section-note {
        font-size: 13px; color: var(--secondary-text);
        margin: -8px 0 16px 0; line-height: 1.6;
    }

    .form-group { display: flex; flex-direction: column; gap: 4px; margin-bottom: 16px; }
    .form-group:last-child { margin-bottom: 0; }

    .form-label {
        font-size: 14px; font-weight: 600;
        color: var(--primary-text);
    }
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
    textarea.form-control { resize: vertical; font-family: inherit; min-height: 120px; }
    select.form-control { cursor: pointer; }

    .form-row {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 16px;
    }

    .form-actions {
        display: flex; gap: 12px; flex-wrap: wrap;
        padding-top: 8px;
        border-top: 1px solid var(--border-color);
        margin-top: 4px;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 11px 24px; border-radius: 8px;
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
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 20px; border-left: 4px solid transparent;
        font-size: 14px;
    }
    .alert-danger { background: #FDF0ED; border-left-color: var(--danger); color: #8A4A3A; }
    .alert ul { margin: 8px 0 0 20px; padding: 0; }

    @media (max-width: 640px) {
        .emp-add-opp-page { padding: 0 12px; }
        .form-card { padding: 18px 16px; }
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>