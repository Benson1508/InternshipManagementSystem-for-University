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
require_once dirname(__DIR__) . '/includes/notify.php';
require_once dirname(__DIR__) . '/includes/industry_assessment.php';
require_once dirname(__DIR__) . '/includes/evaluation_form_templates.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';

if (!evaluationFormTemplatesSchemaReady()) {
    setFlash('error', 'Evaluation form templates are not initialized. Import database/20261211_add_evaluation_form_templates.sql and database/20261212_expand_evaluation_form_templates.sql first.');
    redirect(BASE_URL . '/employer/dashboard.php');
    exit;
}
$courseworkMarksReady = internshipMarksSchemaReady();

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

// Draft and rejected evaluations can only be edited by the submitting employer.
$resubmissionId = isset($_GET['evaluation_id'])
    ? (int)$_GET['evaluation_id']
    : (isset($_POST['evaluation_id']) ? (int)$_POST['evaluation_id'] : 0);
$resubmission = null;
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : (isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0);

// Get internship for this student and employer
$internship = null;
$selectedStudent = null;

if ($resubmissionId > 0) {
    $resubmission = dbFetchOne(
        "SELECT * FROM evaluations
         WHERE evaluation_id = ? AND employer_id = ? AND status IN ('draft', 'rejected')",
        [$resubmissionId, (int)$employerId]
    );
    if (!$resubmission) {
        setFlash('error', 'This evaluation is no longer available for editing.');
        redirect(BASE_URL . '/employer/evaluation_history.php');
        exit;
    }

    $internship = dbFetchOne(
        "SELECT i.*, s.full_name AS student_name, s.student_number, s.course, s.email AS student_email,
                f.faculty_name
         FROM internships i
         JOIN students s ON s.student_id = i.student_id
         JOIN faculties f ON f.faculty_id = s.faculty_id
         WHERE i.internship_id = ? AND i.employer_id = ? AND i.student_id = ? AND i.is_deleted = 0",
        [(int)$resubmission['internship_id'], (int)$employerId, (int)$resubmission['student_id']]
    );
    if (!$internship) {
        setFlash('error', 'The internship connected to this evaluation is no longer available.');
        redirect(BASE_URL . '/employer/evaluation_history.php');
        exit;
    }
    $studentId = (int)$internship['student_id'];
    $selectedStudent = dbFetchOne("SELECT * FROM students WHERE student_id = ?", [$studentId]);
    if ($courseworkMarksReady) {
        $courseworkMark = internshipMarksGetCourseworkMark($studentId, (int)$_SESSION['user_id']);
        if ($courseworkMark && (int)$courseworkMark['locked'] === 1) {
            setFlash('error', 'Coursework marks have been submitted and are locked; this evaluation cannot be changed.');
            redirect(BASE_URL . '/employer/coursework_marks.php');
            exit;
        }
    }
} elseif ($studentId > 0) {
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
        
        // Drafts and returned evaluations should open directly in their edit form.
        $existingEvaluation = dbFetchOne(
            "SELECT evaluation_id, status FROM evaluations WHERE internship_id = ?",
            [$internship['internship_id']]
        );
        if ($existingEvaluation) {
            if (in_array($existingEvaluation['status'], ['draft', 'rejected'], true)) {
                redirect(BASE_URL . '/employer/evaluate_student.php?evaluation_id=' . (int)$existingEvaluation['evaluation_id']);
            } else {
                setFlash('warning', 'An evaluation has already been submitted for this student.');
                redirect(BASE_URL . '/employer/my_students.php');
            }
            exit;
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

$formRevision = $resubmission
    ? evaluationFormGetById('employer', $resubmission['form_template_id'] ?? null)
    : evaluationFormGetPublished(
        'employer',
        $selectedStudent ? (int)$selectedStudent['faculty_id'] : null
    );
$savedAssessmentValues = [];
if ($resubmission && !empty($resubmission['assessment_responses_json'])) {
    $savedAssessmentValues = $resubmission['status'] === 'draft'
        ? evaluationFormDecodeDraftScores($resubmission['assessment_responses_json'], $formRevision['template'])
        : evaluationFormDecodeScores($resubmission['assessment_responses_json'], $formRevision['template']);
}
if ($resubmission) {
    if ($resubmission['status'] === 'draft') {
        $pageTitle = 'Edit Evaluation Draft';
        $pageSubtitle = 'Continue your saved evaluation and submit it when ready';
    } else {
        $pageTitle = 'Revise Evaluation';
        $pageSubtitle = 'Update the evaluation using the faculty administrator’s feedback';
    }
}

// Initialize variables
$errors = [];
$success = false;
$evaluationId = null;
$postedScores = is_array($_POST['scores'] ?? null) ? $_POST['scores'] : [];
$formEvaluationDate = is_string($_POST['evaluation_date'] ?? null)
    ? $_POST['evaluation_date']
    : ($resubmission['evaluation_date'] ?? date('Y-m-d'));
$formSupervisorName = is_string($_POST['supervisor_name'] ?? null)
    ? $_POST['supervisor_name']
    : ($resubmission['supervisor_name'] ?? $employer['contact_name']);
$formSupervisorSignature = is_string($_POST['supervisor_signature'] ?? null)
    ? $_POST['supervisor_signature']
    : ($resubmission['supervisor_signature'] ?? '');

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $action = is_string($_POST['action'] ?? null) ? trim($_POST['action']) : 'submit';
        $isDraftSave = $action === 'save_draft';
        if (!in_array($action, ['save_draft', 'submit'], true)) {
            $errors[] = 'Choose whether to save a draft or submit the evaluation.';
        }

        $postedTemplateId = $_POST['form_template_id'] ?? '';
        $expectedTemplateId = $formRevision['id'] === null ? '' : (string)$formRevision['id'];
        if (!is_string($postedTemplateId) || $postedTemplateId !== $expectedTemplateId) {
            $errors[] = 'The evaluation form changed. Reload the page before saving.';
        }

        // Get form data
        $student_id = isset($_POST['student_id']) ? (int)$_POST['student_id'] : 0;
        $internship_id = isset($_POST['internship_id']) ? (int)$_POST['internship_id'] : 0;
        $postedResubmissionId = isset($_POST['evaluation_id']) ? (int)$_POST['evaluation_id'] : 0;
        $evaluation_date = is_string($_POST['evaluation_date'] ?? null) ? trim($_POST['evaluation_date']) : '';
        $supervisor_name = is_string($_POST['supervisor_name'] ?? null) ? trim($_POST['supervisor_name']) : '';
        $supervisor_signature = trim(is_string($_POST['supervisor_signature'] ?? null) ? $_POST['supervisor_signature'] : '');
        $assessmentValues = [];
        if ($isDraftSave && $evaluation_date === '') {
            $evaluation_date = date('Y-m-d');
            $formEvaluationDate = $evaluation_date;
        }
        
        // Validation
        if (empty($student_id)) {
            $errors[] = 'Please select a student.';
        }
        
        if (empty($internship_id)) {
            $errors[] = 'Invalid internship.';
        }
        if ($resubmission && $postedResubmissionId !== (int)$resubmission['evaluation_id']) {
            $errors[] = 'The evaluation selected for revision is invalid.';
        } elseif (!$resubmission && $postedResubmissionId > 0) {
            $errors[] = 'The evaluation selected for revision is invalid.';
        }
        
        if (empty($evaluation_date)) {
            $errors[] = 'Evaluation date is required.';
        } elseif (!validateDate($evaluation_date)) {
            $errors[] = 'Invalid date format.';
        }
        
        if (!$isDraftSave && empty($supervisor_name)) {
            $errors[] = 'Supervisor name is required.';
        }
        
        if (!$isDraftSave && empty($supervisor_signature)) {
            $errors[] = 'Supervisor signature or stamp details are required.';
        }
        if (strlen($supervisor_signature) > 255) {
            $errors[] = 'Supervisor signature or stamp details must be 255 characters or fewer.';
        }

        try {
            $submittedScores = is_array($_POST['scores'] ?? null) ? $_POST['scores'] : [];
            $assessmentValues = $isDraftSave
                ? evaluationFormValidateDraftScores($formRevision['template'], $submittedScores)
                : evaluationFormValidateScores($formRevision['template'], $submittedScores);
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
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

        if (empty($errors) && $courseworkMarksReady) {
            $courseworkMark = internshipMarksGetCourseworkMark($student_id, (int)$_SESSION['user_id']);
            if ($courseworkMark && (int)$courseworkMark['locked'] === 1) {
                $errors[] = 'Coursework marks have been submitted and are locked; this evaluation cannot be changed.';
            }
        }
        
        // Drafts and rejected evaluations may be updated by their submitting employer.
        if (empty($errors)) {
            $existing = dbFetchOne(
                "SELECT evaluation_id, status FROM evaluations WHERE internship_id = ?",
                [$internship_id]
            );
            if ($resubmission) {
                if (!$existing
                    || (int)$existing['evaluation_id'] !== (int)$resubmission['evaluation_id']
                    || !in_array($existing['status'], ['draft', 'rejected'], true)) {
                    $errors[] = 'This evaluation is no longer available for editing.';
                }
            } elseif ($existing) {
                $errors[] = 'An evaluation has already been submitted for this internship.';
            }
        }
        
        // If no errors, save evaluation
        if (empty($errors)) {
            try {
                dbBeginTransaction();

                if ($resubmission && !dbFetchOne(
                    "SELECT evaluation_id FROM evaluations
                     WHERE evaluation_id = ? AND employer_id = ? AND status IN ('draft', 'rejected')
                     FOR UPDATE",
                    [(int)$resubmission['evaluation_id'], (int)$employerId]
                )) {
                    throw new DomainException('This evaluation is no longer available for editing.');
                }

                $assessmentScores = industryAssessmentLegacyRatings($assessmentValues, $formRevision['template']);
                $legacyScores = industryAssessmentLegacyScores($assessmentScores);
                $hasCompleteAssessment = count($assessmentValues) === count($formRevision['template']['criteria']);
                $statusToSave = $isDraftSave ? 'draft' : 'pending';
                
                $evaluationData = [
                    'internship_id' => $internship_id,
                    'employer_id' => $employerId,
                    'student_id' => $student_id,
                    'evaluation_date' => $evaluation_date,
                    'supervisor_name' => $supervisor_name,
                    'supervisor_title' => 'Industry Supervisor',
                    'supervisor_signature' => $supervisor_signature !== '' ? $supervisor_signature : null,
                    'score_performance' => $legacyScores['score_performance'],
                    'score_communication' => $legacyScores['score_communication'],
                    'score_initiative' => $legacyScores['score_initiative'],
                    'score_teamwork' => $legacyScores['score_teamwork'],
                    'score_professionalism' => $legacyScores['score_professionalism'],
                    'assessment_scores' => json_encode($assessmentScores, JSON_THROW_ON_ERROR),
                    'assessment_responses_json' => json_encode($assessmentValues, JSON_THROW_ON_ERROR),
                    'assessment_total_score' => $hasCompleteAssessment
                        ? evaluationFormScoresTotal($assessmentValues)
                        : null,
                    'form_template_id' => $formRevision['id'],
                    'comments' => '',
                    'attachment_path' => null,
                    'status' => $statusToSave,
                    'approved_by' => null,
                    'approved_at' => null,
                    'rejection_reason' => $isDraftSave && $resubmission
                        ? $resubmission['rejection_reason']
                        : null,
                    'submitted_at' => date('Y-m-d H:i:s')
                ];
                
                if ($resubmission) {
                    $updateStatement = db()->prepare(
                        "UPDATE evaluations SET
                            evaluation_date = ?, supervisor_name = ?, supervisor_title = ?,
                            supervisor_signature = ?, score_performance = ?, score_communication = ?,
                            score_initiative = ?, score_teamwork = ?, score_professionalism = ?,
                            assessment_scores = ?, assessment_responses_json = ?, assessment_total_score = ?,
                            form_template_id = ?, comments = ?, attachment_path = ?, status = ?,
                            approved_by = NULL, approved_at = NULL, rejection_reason = ?, submitted_at = ?
                         WHERE evaluation_id = ? AND employer_id = ? AND status IN ('draft', 'rejected')"
                    );
                    $updateStatement->execute([
                        $evaluationData['evaluation_date'],
                        $evaluationData['supervisor_name'],
                        $evaluationData['supervisor_title'],
                        $evaluationData['supervisor_signature'],
                        $evaluationData['score_performance'],
                        $evaluationData['score_communication'],
                        $evaluationData['score_initiative'],
                        $evaluationData['score_teamwork'],
                        $evaluationData['score_professionalism'],
                        $evaluationData['assessment_scores'],
                        $evaluationData['assessment_responses_json'],
                        $evaluationData['assessment_total_score'],
                        $evaluationData['form_template_id'],
                        $evaluationData['comments'],
                        $evaluationData['attachment_path'],
                        $evaluationData['status'],
                        $evaluationData['rejection_reason'],
                        $evaluationData['submitted_at'],
                        (int)$resubmission['evaluation_id'],
                        (int)$employerId,
                    ]);
                    if ($updateStatement->rowCount() !== 1 && !dbFetchOne(
                        'SELECT evaluation_id FROM evaluations
                         WHERE evaluation_id = ? AND employer_id = ? AND status = ?',
                        [(int)$resubmission['evaluation_id'], (int)$employerId, $statusToSave]
                    )) {
                        throw new Exception('The evaluation could not be saved.');
                    }
                    $evaluationId = (int)$resubmission['evaluation_id'];
                } else {
                    $evaluationId = dbInsert('evaluations', $evaluationData);
                }
                
                if (!$evaluationId) {
                    throw new Exception('Failed to save evaluation.');
                }

                if ($courseworkMarksReady) {
                    if ($evaluationData['assessment_total_score'] === null) {
                        internshipMarksDeleteCourseworkDraft(
                            $student_id,
                            (int)$_SESSION['user_id'],
                            'employer'
                        );
                    } else {
                        internshipMarksSaveCourseworkDraft(
                            $student_id,
                            (int)$_SESSION['user_id'],
                            'employer',
                            $evaluationData['assessment_total_score']
                        );
                        if (!$isDraftSave) {
                            internshipMarksLockCourseworkDraft(
                                $student_id,
                                (int)$_SESSION['user_id'],
                                'employer'
                            );
                        }
                    }
                }
                
                // Log the action
                logAction(
                    $_SESSION['user_id'],
                    $isDraftSave
                        ? 'saved_evaluation_draft'
                        : ($resubmission && $resubmission['status'] === 'rejected'
                            ? 'resubmitted_evaluation'
                            : 'submitted_evaluation'),
                    'evaluation',
                    $evaluationId,
                    ($isDraftSave ? 'Saved draft' : ($resubmission ? 'Resubmitted' : 'Submitted')) .
                        " evaluation for student ID: {$student_id}"
                );
                
                if (!dbCommit()) {
                    throw new Exception('Failed to commit evaluation.');
                }

                if ($isDraftSave) {
                    if ($courseworkMarksReady) {
                        $draftMessage = $evaluationData['assessment_total_score'] === null
                            ? 'Evaluation draft saved. Complete all sections before submitting the coursework mark.'
                            : 'Evaluation draft saved to Coursework Marks. Submit it there to lock the score and send it for admin review.';
                        setFlash('success', $draftMessage);
                        redirect(BASE_URL . '/employer/coursework_marks.php');
                    } else {
                        setFlash('warning', 'Evaluation draft saved, but Coursework Marks are not initialized.');
                        redirect(BASE_URL . '/employer/dashboard.php');
                    }
                    exit;
                }
                
                $notificationsSent = true;
                if (function_exists('notifyEvaluationSubmitted')) {
                    $notificationsSent = notifyEvaluationSubmitted($evaluationId, $student_id, $employerId);
                }
                
                $success = true;
                
                // Redirect to success page
                $successMessage = $resubmission && $resubmission['status'] === 'rejected'
                    ? 'Evaluation revised and resubmitted. It is now pending review by the administrator.'
                    : 'Evaluation submitted successfully! It is now pending review by the administrator.';
                if (!$notificationsSent) {
                    error_log('Evaluation notification delivery failed for evaluation #' . (int)$evaluationId);
                    setFlash('warning', $successMessage . ' Notifications could not be sent; please contact the administrator.');
                } else {
                    setFlash('success', $successMessage);
                }
                redirect(BASE_URL . '/employer/dashboard.php');
                exit;
                
            } catch (Exception $e) {
                if (db()->getConnection()->inTransaction()) {
                    dbRollback();
                }
                if ($e instanceof DomainException || $e instanceof InternshipMarksException) {
                    $errors[] = $e->getMessage();
                } else {
                    $errors[] = 'An error occurred while submitting the evaluation. Please try again.';
                    error_log('Error submitting evaluation: ' . $e->getMessage());
                }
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
            <h3 class="card-title"><?php echo $resubmission ? 'Revise Evaluation' : 'Submit Evaluation'; ?></h3>
            <span class="card-subtitle">Provide feedback for <?php echo $internship ? htmlspecialchars($internship['student_name']) : 'a student'; ?></span>
        </div>
        
        <form method="POST" action="" class="evaluation-form">
            <?php echo csrfField(); ?>
            <?php if ($resubmission): ?>
                <input type="hidden" name="evaluation_id" value="<?php echo (int)$resubmission['evaluation_id']; ?>">
            <?php endif; ?>

            <?php if ($resubmission && !empty($resubmission['rejection_reason'])): ?>
                <div class="alert alert-warning">
                    <strong>Faculty administrator feedback</strong>
                    <p><?php echo nl2br(htmlspecialchars($resubmission['rejection_reason'])); ?></p>
                </div>
            <?php endif; ?>
            
            <!-- Student Selection -->
            <div class="form-group">
                <label class="form-label" for="student_id">
                    Student Name <span class="required">*</span>
                </label>
                <?php if ($internship): ?>
                    <input type="hidden" name="student_id" value="<?php echo $internship['student_id']; ?>">
                    <input type="hidden" name="internship_id" value="<?php echo $internship['internship_id']; ?>">
                    <input type="hidden" name="form_template_id" value="<?php echo $formRevision['id'] === null ? '' : (int)$formRevision['id']; ?>">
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
                    <select id="student_id" name="student_id" class="form-control" required
                            onchange="if (this.value) window.location.href = '<?php echo BASE_URL; ?>/employer/evaluate_student.php?student_id=' + encodeURIComponent(this.value);">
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
                           value="<?php echo htmlspecialchars($formEvaluationDate); ?>"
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
                           value="<?php echo htmlspecialchars($formSupervisorName); ?>"
                           placeholder="Full name of supervisor"
                           required>
                </div>
            </div>
            
            <h4 class="form-section-title"><?php echo htmlspecialchars($formRevision['template']['title']); ?></h4>
            <p class="form-section-desc"><?php echo htmlspecialchars($formRevision['template']['instructions']); ?></p>
            <div class="assessment-table-wrapper">
                <table class="assessment-table">
                    <thead>
                        <tr><th>Section</th><th>Description</th><th>Maximum marks</th><th>Score</th></tr>
                    </thead>
                    <tbody>
                    <?php foreach ($formRevision['template']['criteria'] as $criterion):
                        $criterionId = $criterion['id'];
                        $postedScore = $postedScores[$criterionId] ?? ($savedAssessmentValues[$criterionId] ?? '');
                    ?>
                        <tr>
                            <th scope="row"><?php echo htmlspecialchars($criterion['label']); ?></th>
                            <td><?php echo htmlspecialchars($criterion['description']); ?></td>
                            <td><?php echo htmlspecialchars((string)$criterion['max_marks']); ?></td>
                            <td>
                                <input class="assessment-score-input" type="number"
                                       name="scores[<?php echo htmlspecialchars($criterionId); ?>]"
                                       min="0" max="<?php echo htmlspecialchars((string)$criterion['max_marks']); ?>"
                                       step="0.01" value="<?php echo htmlspecialchars(is_scalar($postedScore) ? (string)$postedScore : ''); ?>"
                                       aria-label="<?php echo htmlspecialchars($criterion['label']); ?> score"
                                       aria-describedby="assessment-score-error-<?php echo htmlspecialchars($criterionId); ?>" required>
                                <span class="assessment-score-error" id="assessment-score-error-<?php echo htmlspecialchars($criterionId); ?>" aria-live="polite"></span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                    <tfoot><tr><th colspan="4">Total Score <span id="assessment-total">0</span> / 40</th></tr></tfoot>
                </table>
            </div>

            <div class="form-group">
                <label class="form-label" for="supervisor_signature">Supervisor Sign &amp; Stamp <span class="required">*</span></label>
                <input type="text" id="supervisor_signature" name="supervisor_signature" class="form-control"
                       maxlength="255" value="<?php echo htmlspecialchars($formSupervisorSignature); ?>"
                       placeholder="Enter signature name or stamp details" required>
            </div>
            
            <!-- Form Actions -->
            <div class="form-actions">
                <button type="submit" name="action" value="save_draft" class="btn btn-secondary"
                        formnovalidate <?php echo !$internship ? 'disabled' : ''; ?>>
                    Save Draft
                </button>
                <button type="submit" name="action" value="submit" class="btn btn-primary"
                        <?php echo !$internship ? 'disabled' : ''; ?>>
                    <span class="btn-icon"></span>
                    <?php echo $resubmission && $resubmission['status'] === 'rejected' ? 'Resubmit Evaluation' : 'Submit Evaluation'; ?>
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
        <div class="info-icon"></div>
        <div class="info-content">
            <h4>About Evaluations</h4>
            <ul>
                <li>Evaluations help students understand their performance and areas for improvement</li>
                <li>Each section is scored from zero up to the marks allocated to it</li>
                <li>Evaluations are submitted to the administrator for review and approval</li>
                <li>Save a draft to finish later; submitted evaluations remain available to view but cannot be edited</li>
                <li>Students can view their evaluations once approved</li>
                <li>Each internship can have one evaluation; a returned evaluation can be revised and resubmitted</li>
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

    .assessment-score-input {
        width: 100%;
        min-width: 90px;
        padding: 8px;
        border: 1px solid var(--border-color);
        border-radius: 6px;
        color: var(--primary-text);
        background: var(--card-bg);
    }

    .assessment-score-error {
        display: block;
        color: #b42318;
        font-size: 12px;
        text-align: left;
    }

    .assessment-score-error:empty {
        display: none;
    }

    #assessment-total {
        font-weight: 700;
        color: var(--accent-color);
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
    var scoreForm = document.querySelector('.evaluation-form');
    var total = document.getElementById('assessment-total');
    var scoreInputs = document.querySelectorAll('.assessment-score-input');

    function validateScoreInput(input) {
        var message = input.validity.rangeOverflow
            ? 'Score cannot exceed ' + input.max + '.'
            : '';
        var errorMessage = document.getElementById(input.getAttribute('aria-describedby'));

        input.setCustomValidity(message);
        input.setAttribute('aria-invalid', message ? 'true' : 'false');
        if (errorMessage) {
            errorMessage.textContent = message;
        }
        return message === '';
    }

    function clearScoreInputError(input) {
        var errorMessage = document.getElementById(input.getAttribute('aria-describedby'));
        input.setCustomValidity('');
        input.setAttribute('aria-invalid', 'false');
        if (errorMessage) {
            errorMessage.textContent = '';
        }
    }

    function updateAssessmentTotal() {
        var score = 0;
        var hasInvalidScore = false;
        var blockFollowingScores = false;
        scoreInputs.forEach(function(input) {
            if (blockFollowingScores) {
                input.disabled = true;
                clearScoreInputError(input);
                return;
            }

            input.disabled = false;
            if (!validateScoreInput(input)) {
                hasInvalidScore = true;
                blockFollowingScores = true;
                return;
            }
            score += Number(input.value || 0);
        });
        if (total) {
            total.textContent = hasInvalidScore
                ? '—'
                : score.toFixed(2).replace(/\.00$/, '').replace(/(\.\d)0$/, '$1');
        }
    }

    scoreInputs.forEach(function(input) {
        input.addEventListener('input', updateAssessmentTotal);
        input.addEventListener('change', updateAssessmentTotal);
    });

    if (scoreForm) {
        scoreForm.addEventListener('submit', function(event) {
            updateAssessmentTotal();
            var isDraftSave = event.submitter
                && event.submitter.name === 'action'
                && event.submitter.value === 'save_draft';
            if (isDraftSave) {
                var overLimitInput = Array.prototype.find.call(scoreInputs, function(input) {
                    return input.validity.rangeOverflow;
                });
                if (overLimitInput) {
                    event.preventDefault();
                    overLimitInput.reportValidity();
                }
                return;
            }
            if (!scoreForm.checkValidity()) {
                event.preventDefault();
                scoreForm.reportValidity();
            }
        });
    }
    updateAssessmentTotal();
});
</script>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>