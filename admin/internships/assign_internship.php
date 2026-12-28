<?php
// admin/internships/assign_internship.php - Assign internship to student
// Scoped: a faculty admin can only assign to students in their own
// faculty. Both the student dropdown and the POST handler enforce this.

$pageTitle = 'Schedule Internship';
$pageSubtitle = 'Set the placement, internship period, employer, and supervising details';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/internship_periods.php';

// ============================================
// Faculty scope
// ============================================
$facultyScope = getFacultyScope();
$isMainAdmin  = ($facultyScope === null);
$sharedInternshipPeriod = getCurrentInternshipPeriod();

// ============================================
// Filters
// ============================================
$studentSearch  = isset($_GET['student_search'])  ? trim($_GET['student_search'])  : '';
$employerSearch = isset($_GET['employer_search']) ? trim($_GET['employer_search']) : '';
$opportunityId  = isset($_GET['opportunity_id'])  ? (int)$_GET['opportunity_id']   : null;

// ============================================
// Students without an active internship — scoped
// (Replaced HAVING with NOT EXISTS for portability and correctness.)
// ============================================
$studentWhere  = "1=1";
$studentParams = [];

if ($facultyScope !== null) {
    $studentWhere .= " AND s.faculty_id = ?";
    $studentParams[] = $facultyScope;
}

if (!empty($studentSearch)) {
    $studentWhere .= " AND (s.full_name LIKE ? OR s.student_number LIKE ?)";
    $searchParam = '%' . $studentSearch . '%';
    $studentParams[] = $searchParam;
    $studentParams[] = $searchParam;
}

$students = dbFetchAll(
    "SELECT s.*, f.faculty_name
     FROM students s
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE $studentWhere
       AND NOT EXISTS (
           SELECT 1 FROM internships i
           WHERE i.student_id = s.student_id
             AND i.status IN ('pending', 'in_progress')
             AND i.is_deleted = 0
       )
     ORDER BY s.full_name
     LIMIT 50",
    $studentParams
);

// ============================================
// Employers (global — employers aren't tied to a faculty)
// ============================================
$employerWhere  = "1=1";
$employerParams = [];

if (!empty($employerSearch)) {
    $employerWhere .= " AND (company_name LIKE ? OR contact_name LIKE ?)";
    $searchParam = '%' . $employerSearch . '%';
    $employerParams[] = $searchParam;
    $employerParams[] = $searchParam;
}

$employers = dbFetchAll(
    "SELECT employer_id, company_name, contact_name, contact_email, contact_phone, industry
     FROM employers
     WHERE $employerWhere
     ORDER BY company_name
     LIMIT 50",
    $employerParams
);

// ============================================
// Opportunities (open ones)
// ============================================
$opportunityWhere  = "o.status = 'open'";
$opportunityParams = [];

if ($opportunityId) {
    $opportunityWhere .= " AND o.opportunity_id = ?";
    $opportunityParams[] = $opportunityId;
}

$opportunities = dbFetchAll(
    "SELECT o.*, e.company_name
     FROM internship_opportunities o
     JOIN employers e ON o.employer_id = e.employer_id
     WHERE $opportunityWhere
     ORDER BY o.created_at DESC",
    $opportunityParams
);

// ============================================
// Handle POST
// ============================================
$errors = [];
$success = false;
$assignedInternshipId = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $student_id       = isset($_POST['student_id'])       ? (int)$_POST['student_id']       : 0;
        $employer_id      = isset($_POST['employer_id'])      ? (int)$_POST['employer_id']      : 0;
        $opportunity_id   = isset($_POST['opportunity_id'])   ? (int)$_POST['opportunity_id']   : null;
        $title            = trim($_POST['title'] ?? '');
        $description      = trim($_POST['description'] ?? '');
        $academic_year    = trim($_POST['academic_year'] ?? '');
        $start_date       = trim($_POST['start_date'] ?? '');
        $end_date         = trim($_POST['end_date'] ?? '');
        if ($sharedInternshipPeriod) {
            $start_date = $sharedInternshipPeriod['start_date'];
            $end_date = $sharedInternshipPeriod['end_date'];
        }
        $location         = trim($_POST['location'] ?? '');
        $supervisor_name  = trim($_POST['supervisor_name'] ?? '');
        $supervisor_email = trim($_POST['supervisor_email'] ?? '');

        // Basic validation
        if (empty($student_id))    $errors[] = 'Please select a student.';
        if (empty($employer_id))   $errors[] = 'Please select an employer.';
        if (empty($title))         $errors[] = 'Internship title is required.';
        if (empty($academic_year)) $errors[] = 'Academic year is required.';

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

        if (!empty($start_date) && !empty($end_date) && strtotime($end_date) <= strtotime($start_date)) {
            $errors[] = 'End date must be after start date.';
        }

        if (empty($location))        $errors[] = 'Location is required.';
        if (empty($supervisor_name)) $errors[] = 'Supervisor name is required.';

        if (empty($supervisor_email)) {
            $errors[] = 'Supervisor email is required.';
        } elseif (!validateEmail($supervisor_email)) {
            $errors[] = 'Please enter a valid supervisor email.';
        }

        // ============================================
        // Faculty scope guard — before any DB write
        // ============================================
        if (empty($errors) && $facultyScope !== null) {
            $studentBelongs = dbFetchOne(
                "SELECT student_id FROM students WHERE student_id = ? AND faculty_id = ?",
                [$student_id, $facultyScope]
            );
            if (!$studentBelongs) {
                $errors[] = 'That student is not in your faculty.';
            }
        }

        // Student must not already have an active internship
        if (empty($errors)) {
            $activeCheck = dbFetchOne(
                "SELECT internship_id FROM internships
                 WHERE student_id = ? AND status IN ('pending', 'in_progress') AND is_deleted = 0",
                [$student_id]
            );
            if ($activeCheck) {
                $errors[] = 'This student already has an active or pending internship.';
            }
        }

        // Opportunity slot check
        if (empty($errors) && $opportunity_id) {
            $opportunityCheck = dbFetchOne(
                "SELECT slots_available, status FROM internship_opportunities WHERE opportunity_id = ?",
                [$opportunity_id]
            );
            if ($opportunityCheck) {
                if ($opportunityCheck['status'] === 'closed') {
                    $errors[] = 'This opportunity is no longer open.';
                } elseif ($opportunityCheck['slots_available'] <= 0) {
                    $errors[] = 'No slots available for this opportunity.';
                }
            }
        }

        // Create the internship
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                if ($opportunity_id) {
                    $lockedOpportunity = dbFetchOne(
                        "SELECT opportunity_id, status, slots_available
                         FROM internship_opportunities
                         WHERE opportunity_id = ? FOR UPDATE",
                        [$opportunity_id]
                    );
                    if (!$lockedOpportunity || $lockedOpportunity['status'] !== 'open' || (int)$lockedOpportunity['slots_available'] <= 0) {
                        throw new Exception('This opportunity is no longer open or has no remaining slots.');
                    }
                }

                $studentLockSql = 'SELECT student_id FROM students WHERE student_id = ?';
                $studentLockParams = [$student_id];
                if ($facultyScope !== null) {
                    $studentLockSql .= ' AND faculty_id = ?';
                    $studentLockParams[] = $facultyScope;
                }
                $studentLockSql .= ' FOR UPDATE';
                if (!dbFetchOne($studentLockSql, $studentLockParams)) {
                    throw new Exception('The selected student is no longer available in your faculty.');
                }

                $activeCheck = dbFetchOne(
                    "SELECT internship_id FROM internships
                     WHERE student_id = ? AND status IN ('pending', 'in_progress') AND is_deleted = 0
                     LIMIT 1 FOR UPDATE",
                    [$student_id]
                );
                if ($activeCheck) {
                    throw new Exception('This student already has an active or pending internship.');
                }

                $internshipData = [
                    'student_id'       => $student_id,
                    'employer_id'      => $employer_id,
                    'opportunity_id'   => $opportunity_id ?: null,
                    'title'            => $title,
                    'description'      => $description,
                    'academic_year'    => $academic_year,
                    'start_date'       => $start_date,
                    'end_date'         => $end_date,
                    'location'         => $location,
                    'supervisor_name'  => $supervisor_name,
                    'supervisor_email' => $supervisor_email,
                    'status'           => 'pending',
                    'is_deleted'       => 0,
                    'created_at'       => date('Y-m-d H:i:s'),
                ];

                $internshipId = dbInsert('internships', $internshipData);

                if (!$internshipId) {
                    throw new Exception('Failed to create internship record.');
                }

                $assignedInternshipId = $internshipId;

                // Decrement opportunity slots
                if ($opportunity_id) {
                    $stmt = db()->prepare(
                        "UPDATE internship_opportunities
                         SET slots_available = slots_available - 1
                         WHERE opportunity_id = ? AND status = 'open' AND slots_available > 0"
                    );
                    $stmt->execute([$opportunity_id]);
                    if ($stmt->rowCount() !== 1) {
                        throw new Exception('Opportunity capacity changed during assignment.');
                    }
                }

                $student  = dbFetchOne("SELECT full_name, student_number FROM students WHERE student_id = ?", [$student_id]);
                $employer = dbFetchOne("SELECT company_name FROM employers WHERE employer_id = ?", [$employer_id]);

                logAction(
                    $_SESSION['user_id'],
                    'assigned_internship',
                    'internship',
                    $internshipId,
                    "Assigned {$student['full_name']} ({$student['student_number']}) to {$employer['company_name']} - {$title}"
                );

                if (!dbCommit()) {
                    throw new Exception('Failed to commit internship assignment.');
                }

                $success = true;

                if (function_exists('notifyInternshipAssigned')) {
                    notifyInternshipAssigned(
                        $internshipId,
                        $student_id,
                        $employer['company_name'],
                        $title,
                        $start_date
                    );
                }

                setFlash('success', 'Internship scheduled successfully!');

            } catch (Exception $e) {
                if (db()->inTransaction()) {
                    dbRollback();
                }
                $errors[] = 'An error occurred while assigning the internship.';
                error_log('Error assigning internship: ' . $e->getMessage());
            }
        }
    }
}

if ($success && $assignedInternshipId) {
    redirect(BASE_URL . '/admin/internships/view_internship.php?id=' . $assignedInternshipId);
    exit;
}

// ============================================
// Pre-selected student — must be in scope
// ============================================
$selectedStudent = null;
if (isset($_GET['student_id'])) {
    $candidateStudentId = (int)$_GET['student_id'];
    $paramsStudent = [$candidateStudentId];
    $scopeClause = '';
    if ($facultyScope !== null) {
        $scopeClause = ' AND s.faculty_id = ?';
        $paramsStudent[] = $facultyScope;
    }
    $selectedStudent = dbFetchOne(
        "SELECT s.*, f.faculty_name FROM students s
         JOIN faculties f ON s.faculty_id = f.faculty_id
         WHERE s.student_id = ?" . $scopeClause,
        $paramsStudent
    );
}

// ============================================
// Pre-selected employer
// ============================================
$selectedEmployer = null;
if (isset($_GET['employer_id'])) {
    $selectedEmployer = dbFetchOne(
        "SELECT * FROM employers WHERE employer_id = ?",
        [(int)$_GET['employer_id']]
    );
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="assign-internship-page">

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

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Schedule Internship</h3>
            <span class="card-subtitle">Complete the placement and period details</span>
        </div>

        <form method="POST" action="" class="internship-form" id="internshipForm">
            <?php echo csrfField(); ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="student_id">
                        Student <span class="required">*</span>
                    </label>
                    <select id="student_id" name="student_id" class="form-control" required>
                        <option value="">Select a student...</option>
                        <?php foreach ($students as $student): ?>
                            <option value="<?php echo (int)$student['student_id']; ?>"
                                    <?php echo (isset($_POST['student_id']) && $_POST['student_id'] == $student['student_id']) || (isset($_GET['student_id']) && $_GET['student_id'] == $student['student_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($student['full_name']); ?>
                                (<?php echo htmlspecialchars($student['student_number']); ?>)
                                - <?php echo htmlspecialchars($student['faculty_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">
                        Only students without active internships are shown
                        <?php echo $isMainAdmin ? '' : ' (your faculty only)'; ?>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="employer_id">
                        Employer <span class="required">*</span>
                    </label>
                    <select id="employer_id" name="employer_id" class="form-control" required>
                        <option value="">Select an employer...</option>
                        <?php foreach ($employers as $employer): ?>
                            <option value="<?php echo (int)$employer['employer_id']; ?>"
                                    <?php echo (isset($_POST['employer_id']) && $_POST['employer_id'] == $employer['employer_id']) || (isset($_GET['employer_id']) && $_GET['employer_id'] == $employer['employer_id']) ? 'selected' : ''; ?>>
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
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="opportunity_id">From Opportunity</label>
                    <select id="opportunity_id" name="opportunity_id" class="form-control" onchange="fillOpportunityDetails(this)">
                        <option value="">Manual entry (not from opportunity)</option>
                        <?php foreach ($opportunities as $opp): ?>
                            <option value="<?php echo (int)$opp['opportunity_id']; ?>"
                                    data-title="<?php echo htmlspecialchars($opp['title'], ENT_QUOTES); ?>"
                                    data-description="<?php echo htmlspecialchars($opp['description'], ENT_QUOTES); ?>"
                                    data-academic-year="<?php echo htmlspecialchars($opp['academic_year'], ENT_QUOTES); ?>"
                                    data-employer="<?php echo (int)$opp['employer_id']; ?>"
                                    <?php echo (isset($_POST['opportunity_id']) && $_POST['opportunity_id'] == $opp['opportunity_id']) || ($opportunityId && $opportunityId == $opp['opportunity_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($opp['title']); ?> -
                                <?php echo htmlspecialchars($opp['company_name']); ?>
                                (<?php echo (int)$opp['slots_available']; ?> slots)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">Selecting an opportunity will auto-fill the details below</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="academic_year">
                        Academic Year <span class="required">*</span>
                    </label>
                    <select id="academic_year" name="academic_year" class="form-control" required>
                        <option value="">Select academic year...</option>
                        <?php foreach (getYearsList() as $year): ?>
                            <option value="<?php echo htmlspecialchars($year); ?>"
                                    <?php echo (isset($_POST['academic_year']) && $_POST['academic_year'] == $year) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($year); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="title">
                    Internship Title <span class="required">*</span>
                </label>
                <input type="text" id="title" name="title" class="form-control"
                       value="<?php echo htmlspecialchars($_POST['title'] ?? ''); ?>"
                       placeholder="e.g., Software Developer Intern" required>
            </div>

            <div class="form-group">
                <label class="form-label" for="description">Description</label>
                <textarea id="description" name="description" class="form-control" rows="3"
                          placeholder="Brief description of the internship role and responsibilities..."><?php echo htmlspecialchars($_POST['description'] ?? ''); ?></textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="start_date">
                        Start Date <span class="required">*</span>
                    </label>
                    <input type="date" id="start_date" name="start_date" class="form-control"
                           min="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo htmlspecialchars($sharedInternshipPeriod['start_date'] ?? ($_POST['start_date'] ?? '')); ?>"
                           <?php echo $sharedInternshipPeriod ? 'readonly' : ''; ?> required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="end_date">
                        End Date <span class="required">*</span>
                    </label>
                    <input type="date" id="end_date" name="end_date" class="form-control"
                           min="<?php echo date('Y-m-d'); ?>"
                           value="<?php echo htmlspecialchars($sharedInternshipPeriod['end_date'] ?? ($_POST['end_date'] ?? '')); ?>"
                           <?php echo $sharedInternshipPeriod ? 'readonly' : ''; ?> required>
                </div>
            </div>
            <?php if ($sharedInternshipPeriod): ?>
                <p class="form-hint">The system-wide internship period is being used for this placement. Update it from Actions → Schedule Internship Period.</p>
            <?php endif; ?>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="location">
                        Location <span class="required">*</span>
                    </label>
                    <input type="text" id="location" name="location" class="form-control"
                           value="<?php echo htmlspecialchars($_POST['location'] ?? ''); ?>"
                           placeholder="e.g., Nairobi, Kenya" required>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="supervisor_name">
                        Supervisor Name <span class="required">*</span>
                    </label>
                    <input type="text" id="supervisor_name" name="supervisor_name" class="form-control"
                           value="<?php echo htmlspecialchars($_POST['supervisor_name'] ?? ''); ?>"
                           placeholder="e.g., Jane Smith" required>
                </div>

                <div class="form-group">
                    <label class="form-label" for="supervisor_email">
                        Supervisor Email <span class="required">*</span>
                    </label>
                    <input type="email" id="supervisor_email" name="supervisor_email" class="form-control"
                           value="<?php echo htmlspecialchars($_POST['supervisor_email'] ?? ''); ?>"
                           placeholder="e.g., supervisor@company.com" required>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Schedule Internship
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>

    <div class="quick-actions-card">
        <h4>Quick Actions</h4>
        <div class="quick-actions-grid">
            <a href="<?php echo BASE_URL; ?>/admin/students/list_students.php" class="quick-action">
                <span class="quick-icon">‍</span>
                <span>View All Students</span>
            </a>
            <a href="<?php echo BASE_URL; ?>/admin/employers/list_employers.php" class="quick-action">
                <span class="quick-icon"></span>
                <span>View All Employers</span>
            </a>
            <a href="<?php echo BASE_URL; ?>/admin/opportunities/add_opportunity.php" class="quick-action">
                <span class="quick-icon"></span>
                <span>Post Opportunity</span>
            </a>
        </div>
    </div>
</div>

<style>
    .assign-internship-page { max-width: 900px; margin: 0 auto; }

    .internship-form { display: flex; flex-direction: column; gap: 16px; }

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

    .quick-actions-card {
        background: var(--page-bg); border-radius: 12px;
        padding: 16px 20px; border: 1px solid var(--border-color);
    }
    .quick-actions-card h4 {
        font-size: 13px; font-weight: 600; color: var(--secondary-text);
        text-transform: uppercase; letter-spacing: 0.3px; margin: 0 0 12px 0;
    }
    .quick-actions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 10px;
    }
    .quick-action {
        display: flex; align-items: center; gap: 10px;
        padding: 10px 14px;
        background: var(--card-bg); border-radius: 8px;
        text-decoration: none; color: var(--primary-text);
        border: 1px solid var(--border-color);
        transition: all 0.2s ease;
        font-size: 14px; font-weight: 500;
    }
    .quick-action:hover {
        border-color: var(--accent-color);
        background: var(--accent-light);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }
    .quick-icon { font-size: 20px; }

    @media (max-width: 768px) {
        .form-row { grid-template-columns: 1fr; gap: 12px; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card { padding: 16px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .quick-actions-grid { grid-template-columns: 1fr; }
        .alert-content { flex-direction: column; }
    }
    @media (max-width: 480px) {
        .form-control { font-size: 13px; padding: 8px 12px; }
        .card { padding: 12px; }
    }
</style>

<script>
function fillOpportunityDetails(select) {
    var selected = select.options[select.selectedIndex];

    if (selected.value) {
        var title        = selected.getAttribute('data-title');
        var description  = selected.getAttribute('data-description');
        var academicYear = selected.getAttribute('data-academic-year');
        var employerId   = selected.getAttribute('data-employer');

        if (title)        document.getElementById('title').value         = title;
        if (description)  document.getElementById('description').value   = description;
        if (academicYear) document.getElementById('academic_year').value = academicYear;
        if (employerId)   document.getElementById('employer_id').value   = employerId;
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var opportunitySelect = document.getElementById('opportunity_id');
    if (opportunitySelect) {
        var selectedOption = opportunitySelect.options[opportunitySelect.selectedIndex];
        if (selectedOption && selectedOption.value) {
            fillOpportunityDetails(opportunitySelect);
        }
    }
});
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>