<?php
// employer/evaluate_student.php - Submit evaluation for a student

// Define page title
$pageTitle = 'Evaluate Student';
$pageSubtitle = 'Submit internship evaluation for a student';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/industry_assessment.php';

// Get employer ID from user session
$employer = dbFetchOne(
    "SELECT employer_id, company_name, contact_name FROM employers WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

$employerId = $employer['employer_id'];

// Get student ID from URL or POST
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : (isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0);

// Get internship for this student and employer
$internship = null;
$selectedStudent = null;

if ($studentId > 0) {
    $internship = dbFetchOne(
        "SELECT i.*, s.full_name as student_name, s.student_number, s.course, s.email as student_email,
                f.faculty_name
         FROM internships i
         JOIN students s ON i.student_id = s.student_id
         JOIN faculties f ON s.faculty_id = f.faculty_id
         WHERE i.student_id = ? AND i.employer_id = ? AND i.is_deleted = 0 AND i.status != 'completed'",
        [$studentId, $employerId]
    );
    
    if ($internship) {
        $selectedStudent = dbFetchOne(
            "SELECT * FROM students WHERE student_id = ?",
            [$studentId]
        );
        
        // Check if evaluation already exists
        $existingEvaluation = dbFetchOne(
            "SELECT evaluation_id FROM evaluations WHERE internship_id = ?",
            [$internship['internship_id']]
        );
        if ($existingEvaluation) {
            setFlash('warning', 'An evaluation has already been submitted for this student.');
            redirect(BASE_URL . '/employer/my_students.php');
        }
    }
}

// Get all assigned students for dropdown
$assignedStudents = dbFetchAll(
    "SELECT s.student_id, s.full_name, s.student_number, s.course,
            i.internship_id, i.title as internship_title, i.status as internship_status
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     WHERE i.employer_id = ? AND i.is_deleted = 0 AND i.status != 'completed'
     AND NOT EXISTS (
         SELECT 1 FROM evaluations e WHERE e.internship_id = i.internship_id
     )
     ORDER BY s.full_name",
    [$employerId]
);

// Initialize variables
$errors = [];
$success = false;
$evaluationId = null;

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        // Get form data
        $student_id = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
        $internship_id = isset($_POST['internship_id']) ? (int)$_POST['internship_id'] : 0;
        $evaluation_date = trim($_POST['evaluation_date'] ?? '');
        $supervisor_name = trim($_POST['supervisor_name'] ?? '');
        $supervisor_signature = trim(is_string($_POST['supervisor_signature'] ?? null) ? $_POST['supervisor_signature'] : '');
        $assessmentScores = [];
        
        // Validation
        if (empty($student_id)) {
            $errors[] = 'Please select a student.';
        }
        
        if (empty($internship_id)) {
            $errors[] = 'Invalid internship.';
        }
        
        if (empty($evaluation_date)) {
            $errors[] = 'Evaluation date is required.';
        } elseif (!validateDate($evaluation_date)) {
            $errors[] = 'Invalid date format.';
        }
        
        if (empty($supervisor_name)) {
            $errors[] = 'Supervisor name is required.';
        }
        
        if (empty($supervisor_signature)) {
            $errors[] = 'Supervisor signature or stamp details are required.';
        } elseif (strlen($supervisor_signature) > 255) {
            $errors[] = 'Supervisor signature or stamp details must be 255 characters or fewer.';
        }

        foreach (industryAssessmentObjectives() as $objective => $label) {
            $submittedValue = $_POST['assessment_scores'][$objective] ?? '';
            $value = is_scalar($submittedValue) ? (string)$submittedValue : '';
            if (!in_array($value, ['1', '2', '3', '4', 'not_tested'], true)) {
                $errors[] = 'Please select a rating or “Not tested” for ' . $label . '.';
                continue;
            }
            $assessmentScores[$objective] = $value === 'not_tested' ? null : (int)$value;
        }
        
        // Verify internship belongs to this employer
        if (empty($errors)) {
            $verify = dbFetchOne(
                "SELECT internship_id FROM internships 
                 WHERE internship_id = ? AND employer_id = ? AND student_id = ? AND is_deleted = 0",
                [$internship_id, $employerId, $student_id]
            );
            if (!$verify) {
                $errors[] = 'Invalid internship assignment.';
            }
        }
        
        // Check if evaluation already exists
        if (empty($errors)) {
            $existing = dbFetchOne(
                "SELECT evaluation_id FROM evaluations WHERE internship_id = ?",
                [$internship_id]
            );
            if ($existing) {
                $errors[] = 'An evaluation has already been submitted for this internship.';
            }
        }
        
        // If no errors, save evaluation
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                $legacyScores = industryAssessmentLegacyScores($assessmentScores);
                
                // Insert evaluation
                $evaluationData = [
                    'internship_id' => $internship_id,
                    'employer_id' => $employerId,
                    'student_id' => $student_id,
                    'evaluation_date' => $evaluation_date,
                    'supervisor_name' => $supervisor_name,
                    'supervisor_title' => 'Industry Supervisor',
                    'supervisor_signature' => $supervisor_signature,
                    'score_performance' => $legacyScores['score_performance'],
                    'score_communication' => $legacyScores['score_communication'],
                    'score_initiative' => $legacyScores['score_initiative'],
                    'score_teamwork' => $legacyScores['score_teamwork'],
                    'score_professionalism' => $legacyScores['score_professionalism'],
                    'assessment_scores' => json_encode($assessmentScores, JSON_THROW_ON_ERROR),
                    'comments' => '',
                    'attachment_path' => null,
                    'status' => 'pending',
                    'submitted_at' => date('Y-m-d H:i:s')
                ];
                
                $evaluationId = dbInsert('evaluations', $evaluationData);
                
                if (!$evaluationId) {
                    throw new Exception('Failed to save evaluation.');
                }
                
                // Log the action
                logAction(
                    $_SESSION['user_id'],
                    'submitted_evaluation',
                    'evaluation',
                    $evaluationId,
                    "Submitted evaluation for student ID: {$student_id}"
                );
                
                if (!dbCommit()) {
                    throw new Exception('Failed to commit evaluation.');
                }
                
                // Send notifications
                if (function_exists('notifyEvaluationSubmitted')) {
                    notifyEvaluationSubmitted($evaluationId, $student_id, $employerId);
                }
                
                $success = true;
                
                // Redirect to success page
                setFlash('success', 'Evaluation submitted successfully! It is now pending review by the administrator.');
                redirect(BASE_URL . '/employer/evaluation_history.php');
                
            } catch (Exception $e) {
                if (db()->inTransaction()) {
                    dbRollback();
                }
                $errors[] = 'An error occurred while submitting the evaluation. Please try again.';
                error_log('Error submitting evaluation: ' . $e->getMessage());
            }
        }
    }
}

// If student is pre-selected but internship not found, show error
if ($studentId > 0 && !$internship && empty($_POST)) {
    setFlash('error', 'No active internship found for this student.');
    redirect(BASE_URL . '/employer/my_students.php');
}

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- EVALUATE STUDENT FORM -->
<!-- ============================================ -->

<div class="evaluate-student-page">
    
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
    
    <!-- Success Message -->
    <?php if ($success): ?>
        <div class="alert alert-success">
            <div class="alert-content">
                <span class="alert-icon"></span>
                <div>
                    <strong>Evaluation submitted successfully!</strong>
                    <p>Your evaluation has been submitted and is pending review by the administrator.</p>
                    <div class="alert-actions">
                        <a href="<?php echo BASE_URL; ?>/employer/evaluation_history.php" class="btn btn-primary btn-sm">
                            View History
                        </a>
                        <a href="<?php echo BASE_URL; ?>/employer/evaluate_student.php" class="btn btn-secondary btn-sm">
                            Evaluate Another
                        </a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
    
    <!-- Evaluation Form -->
    <?php if (!$success): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Submit Evaluation</h3>
            <span class="card-subtitle">Provide feedback for <?php echo $internship ? htmlspecialchars($internship['student_name']) : 'a student'; ?></span>
        </div>
        
        <form method="POST" action="" class="evaluation-form">
            <?php echo csrfField(); ?>
            
            <!-- Student Selection -->
            <div class="form-group">
                <label class="form-label" for="student_id">
                    Student Name <span class="required">*</span>
                </label>
                <?php if ($internship): ?>
                    <input type="hidden" name="student_id" value="<?php echo $internship['student_id']; ?>">
                    <input type="hidden" name="internship_id" value="<?php echo $internship['internship_id']; ?>">
                    <div class="selected-student">
                        <div class="student-card">
                            <div class="student-avatar"><?php echo strtoupper(substr($internship['student_name'], 0, 1)); ?></div>
                            <div class="student-details">
                                <div class="student-name"><?php echo htmlspecialchars($internship['student_name']); ?></div>
                                <div class="student-meta">
                                    <span><?php echo htmlspecialchars($internship['student_number']); ?></span>
                                    <span>•</span>
                                    <span><?php echo htmlspecialchars($internship['course']); ?></span>
                                    <span>•</span>
                                    <span><?php echo htmlspecialchars($internship['faculty_name']); ?></span>
                                </div>
                                <div class="student-internship"> <?php echo htmlspecialchars($internship['title']); ?></div>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <select id="student_id" name="student_id" class="form-control" required onchange="this.form.submit()">
                        <option value="">Select a student...</option>
                        <?php foreach ($assignedStudents as $student): ?>
                            <option value="<?php echo $student['student_id']; ?>" 
                                    data-internship="<?php echo $student['internship_id']; ?>"
                                    <?php echo (isset($_POST['student_id']) && $_POST['student_id'] == $student['student_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($student['full_name']); ?> 
                                (<?php echo htmlspecialchars($student['student_number']); ?>)
                                - <?php echo htmlspecialchars($student['internship_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-hint">Only students with active internships and no existing evaluation are shown.</div>
                <?php endif; ?>
            </div>
            
            <!-- Assessment details -->
            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="evaluation_date">
                        Date <span class="required">*</span>
                    </label>
                    <input type="date" 
                           id="evaluation_date" 
                           name="evaluation_date" 
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['evaluation_date'] ?? date('Y-m-d')); ?>"
                           required>
                </div>
                
                <div class="form-group">
                    <label class="form-label" for="supervisor_name">
                        Supervisor Name <span class="required">*</span>
                    </label>
                    <input type="text" 
                           id="supervisor_name" 
                           name="supervisor_name" 
                           class="form-control"
                           value="<?php echo htmlspecialchars($_POST['supervisor_name'] ?? $employer['contact_name']); ?>"
                           placeholder="Full name of supervisor"
                           required>
                </div>
            </div>
            
            <h4 class="form-section-title">Industry Supervisor Assessment Form</h4>
            <p class="form-section-desc">This form is to be used as a self-assessment tool and a possible evaluation aid for discussion with your line manager and visiting tutor/supervisor. The industry supervisor will hand this form to you in a sealed envelope at the end of the training period. Rate the level of achievement of the objectives on a scale of 1 to 4, with 1 being the lowest and 4 being the highest, or select “Not tested”.</p>
            <div class="assessment-table-wrapper">
                <table class="assessment-table">
                    <thead>
                        <tr><th>Objective</th><th>1</th><th>2</th><th>3</th><th>4</th><th>Not tested</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach (industryAssessmentObjectives() as $objective => $label): ?>
                        <tr>
                            <th scope="row"><?php echo htmlspecialchars($label); ?></th>
                            <?php foreach (['1', '2', '3', '4', 'not_tested'] as $rating): ?>
                                <td>
                                    <label class="assessment-choice">
                                        <input type="radio"
                                               name="assessment_scores[<?php echo htmlspecialchars($objective); ?>]"
                                               value="<?php echo htmlspecialchars($rating); ?>"
                                               <?php echo (string)($_POST['assessment_scores'][$objective] ?? '') === $rating ? 'checked' : ''; ?>
                                               required>
                                        <span class="sr-only"><?php echo $rating === 'not_tested' ? 'Not tested' : $rating; ?></span>
                                    </label>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th colspan="6">Total Score <span id="assessment-total">0</span> / 40</th></tr></tfoot>
                </table>
            </div>

            <div class="form-group">
                <label class="form-label" for="supervisor_signature">Supervisor Sign &amp; Stamp <span class="required">*</span></label>
                <input type="text" id="supervisor_signature" name="supervisor_signature" class="form-control"
                       maxlength="255" value="<?php echo htmlspecialchars($_POST['supervisor_signature'] ?? ''); ?>"
                       placeholder="Enter signature name or stamp details" required>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Submit Evaluation
                </button>
                <a href="<?php echo BASE_URL; ?>/employer/dashboard.php" class="btn btn-secondary">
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
            <h4>About Evaluations</h4>
            <ul>
                <li>Evaluations help students understand their performance and areas for improvement</li>
                <li>Each objective is rated from 1 (lowest) to 4 (highest), with a “Not tested” option</li>
                <li>Evaluations are submitted to the administrator for review and approval</li>
                <li>Students can view their evaluations once approved</li>
                <li>Each student can only be evaluated once per internship</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       EVALUATE STUDENT PAGE
       ========================================== */
    .evaluate-student-page {
        max-width: 900px;
        margin: 0 auto;
    }
    
    /* ==========================================
       FORM
       ========================================== */
    .evaluation-form {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }
    
    .form-section-title {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 8px 0 2px 0;
    }
    
    .form-section-desc {
        font-size: 13px;
        color: var(--secondary-text);
        margin: 0 0 8px 0;
    }

    .assessment-table-wrapper {
        overflow-x: auto;
        border: 1px solid var(--border-color);
        border-radius: 8px;
    }

    .assessment-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 620px;
    }

    .assessment-table th,
    .assessment-table td {
        border-bottom: 1px solid var(--border-color);
        padding: 10px 12px;
        text-align: center;
    }

    .assessment-table thead th,
    .assessment-table tfoot th {
        background: var(--page-bg);
        font-weight: 600;
    }

    .assessment-table tbody th {
        text-align: left;
        font-weight: 500;
    }

    .assessment-choice {
        display: block;
        cursor: pointer;
    }

    .assessment-choice input {
        width: 18px;
        height: 18px;
        accent-color: var(--accent-color);
        cursor: pointer;
    }

    .assessment-total {
        font-weight: 700;
        color: var(--accent-color);
    }

    .sr-only {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }
    
    .form-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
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
        font-size: 14px;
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
    
    textarea.form-control {
        resize: vertical;
        font-family: inherit;
    }
    
    select.form-control {
        cursor: pointer;
    }
    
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
    
    /* ==========================================
       SELECTED STUDENT
       ========================================== */
    .selected-student {
        padding: 12px 16px;
        background: #EBF2FA;
        border-radius: 8px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    
    .student-card {
        display: flex;
        align-items: center;
        gap: 16px;
    }
    
    .student-avatar {
        width: 48px;
        height: 48px;
        border-radius: 50%;
        background: var(--accent-color);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        font-weight: 700;
        flex-shrink: 0;
    }
    
    .student-details {
        flex: 1;
    }
    
    .student-name {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text);
    }
    
    .student-meta {
        font-size: 13px;
        color: var(--secondary-text);
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
    }
    
    .student-internship {
        font-size: 13px;
        color: var(--accent-color);
        font-weight: 500;
        margin-top: 2px;
    }
    
    /* ==========================================
       SCORES
       ========================================== */
    .scores-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
    }
    
    .score-group {
        padding: 12px 16px;
        background: var(--page-bg);
        border-radius: 8px;
        border: 1px solid var(--border-color);
    }
    
    .score-input {
        display: flex;
        align-items: center;
        gap: 12px;
        margin: 4px 0;
    }
    
    .score-slider {
        flex: 1;
        -webkit-appearance: none;
        height: 6px;
        border-radius: 3px;
        background: var(--border-color);
        outline: none;
        transition: all 0.2s ease;
    }
    
    .score-slider::-webkit-slider-thumb {
        -webkit-appearance: none;
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: var(--accent-color);
        cursor: pointer;
        transition: all 0.2s ease;
    }
    
    .score-slider::-webkit-slider-thumb:hover {
        transform: scale(1.1);
    }
    
    .score-slider::-moz-range-thumb {
        width: 18px;
        height: 18px;
        border-radius: 50%;
        background: var(--accent-color);
        cursor: pointer;
        border: none;
    }
    
    .score-value {
        font-size: 20px;
        font-weight: 700;
        color: var(--accent-color);
        min-width: 30px;
        text-align: center;
    }
    
    .score-description {
        font-size: 12px;
        color: var(--secondary-text);
        text-align: center;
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
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .form-row {
            grid-template-columns: 1fr;
            gap: 12px;
        }
        
        .scores-grid {
            grid-template-columns: 1fr;
        }
        
        .form-actions {
            flex-direction: column;
        }
        
        .form-actions .btn {
            width: 100%;
            justify-content: center;
        }
        
        .card {
            padding: 16px;
        }
        
        .card-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .student-card {
            flex-wrap: wrap;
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
        
        .info-card {
            flex-direction: column;
        }
    }
    
    @media (max-width: 480px) {
        .form-control {
            font-size: 13px;
            padding: 8px 12px;
        }
        
        .card {
            padding: 12px;
        }
        
        .student-avatar {
            width: 40px;
            height: 40px;
            font-size: 16px;
        }
        
        .student-name {
            font-size: 14px;
        }
        
        .student-meta {
            font-size: 12px;
        }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
document.addEventListener('DOMContentLoaded', function() {
    var total = document.getElementById('assessment-total');
    var radioInputs = document.querySelectorAll('.assessment-table input[type="radio"]');
    function updateAssessmentTotal() {
        var score = 0;
        document.querySelectorAll('.assessment-table input[type="radio"]:checked').forEach(function(input) {
            if (input.value !== 'not_tested') {
                score += Number(input.value);
            }
        });
        if (total) {
            total.textContent = score;
        }
    }
    radioInputs.forEach(function(input) {
        input.addEventListener('change', updateAssessmentTotal);
    });
    updateAssessmentTotal();
});
</script>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>