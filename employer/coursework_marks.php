<?php
$pageTitle = 'Coursework Marks';
$pageSubtitle = 'Submit coursework scores for students at your company';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';
require_once dirname(__DIR__) . '/includes/notify.php';

if (!internshipMarksSchemaReady()) {
    setFlash('error', 'Internship marks are not initialized. Import the internship marks SQL files in database/ and reload this page.');
    redirect(BASE_URL . '/employer/dashboard.php');
    exit;
}

$employer = dbFetchOne(
    'SELECT employer_id FROM employers WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);
if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$errors = [];
$successMessage = '';
$warningMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : 'submit_score';
        $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$studentId || $studentId <= 0) {
            $errors[] = 'Choose a valid student.';
        } elseif ($action === 'submit_evaluation') {
            $evaluationId = null;
            try {
                dbBeginTransaction();
                $draftEvaluation = dbFetchOne(
                    "SELECT e.evaluation_id, e.assessment_total_score
                     FROM evaluations e
                     JOIN internships i ON i.internship_id = e.internship_id
                     WHERE e.student_id = ? AND e.employer_id = ? AND i.employer_id = ?
                       AND i.is_deleted = 0 AND e.status = 'draft'
                     ORDER BY e.evaluation_id DESC
                     LIMIT 1 FOR UPDATE",
                    [(int)$studentId, (int)$employer['employer_id'], (int)$employer['employer_id']]
                );
                if (!$draftEvaluation || $draftEvaluation['assessment_total_score'] === null) {
                    throw new InternshipMarksException('Complete all evaluation sections before submitting coursework marks.');
                }

                internshipMarksSaveCourseworkDraft(
                    (int)$studentId,
                    (int)$_SESSION['user_id'],
                    'employer',
                    $draftEvaluation['assessment_total_score']
                );
                internshipMarksLockCourseworkDraft(
                    (int)$studentId,
                    (int)$_SESSION['user_id'],
                    'employer'
                );

                $statement = dbExecute(
                    "UPDATE evaluations
                     SET status = 'pending', approved_by = NULL, approved_at = NULL,
                         rejection_reason = NULL, submitted_at = CURRENT_TIMESTAMP
                     WHERE evaluation_id = ? AND employer_id = ? AND status = 'draft'",
                    [(int)$draftEvaluation['evaluation_id'], (int)$employer['employer_id']]
                );
                if ($statement->rowCount() !== 1) {
                    throw new InternshipMarksException('The evaluation changed while submitting. Refresh and try again.');
                }
                $evaluationId = (int)$draftEvaluation['evaluation_id'];
                logAction(
                    (int)$_SESSION['user_id'],
                    'submitted_evaluation',
                    'evaluation',
                    $evaluationId,
                    'Submitted evaluation and coursework marks for student ID: ' . (int)$studentId
                );
                dbCommit();

                $notificationsSent = function_exists('notifyEvaluationSubmitted')
                    ? notifyEvaluationSubmitted($evaluationId, (int)$studentId, (int)$employer['employer_id'])
                    : true;
                $successMessage = 'Evaluation submitted for admin review and coursework marks locked.';
                if (!$notificationsSent) {
                    error_log('Evaluation notification delivery failed for evaluation #' . $evaluationId);
                    $warningMessage = 'The evaluation was submitted, but admin notifications could not be sent.';
                }
            } catch (Throwable $exception) {
                if (db()->getConnection()->inTransaction()) {
                    dbRollback();
                }
                if ($exception instanceof InvalidArgumentException || $exception instanceof InternshipMarksException) {
                    $errors[] = $exception->getMessage();
                } else {
                    error_log('Unable to submit employer coursework evaluation: ' . $exception->getMessage());
                    $errors[] = 'The evaluation could not be submitted. Please try again.';
                }
            }
        } elseif ($action !== 'submit_score') {
            $errors[] = 'Invalid coursework action.';
        } else {
            try {
                internshipMarksSubmitScore(
                    (int)$studentId,
                    (int)$_SESSION['user_id'],
                    'employer',
                    'coursework',
                    $_POST['score'] ?? null
                );
                $successMessage = 'Coursework score submitted and locked.';
            } catch (InvalidArgumentException $exception) {
                $errors[] = $exception->getMessage();
            } catch (InternshipMarksException $exception) {
                $errors[] = $exception->getMessage();
            }
        }
    }
}

$students = dbFetchAll(
    "SELECT DISTINCT i.internship_id, s.student_id, s.full_name, s.student_number,
            s.registration_number, s.course, i.title AS internship_title,
            ev.score AS my_score, ev.locked AS my_score_locked,
            draft_eval.evaluation_id AS draft_evaluation_id,
            draft_eval.assessment_total_score AS draft_score
     FROM internships i
     JOIN students s ON s.student_id = i.student_id
     LEFT JOIN internship_mark_evaluations ev
       ON ev.student_id = s.student_id
      AND ev.evaluator_id = ?
      AND ev.stage = 'coursework'
     LEFT JOIN evaluations draft_eval
       ON draft_eval.evaluation_id = (
            SELECT e.evaluation_id
            FROM evaluations e
            WHERE e.internship_id = i.internship_id
              AND e.employer_id = i.employer_id
              AND e.status = 'draft'
            ORDER BY e.evaluation_id DESC
            LIMIT 1
       )
     WHERE i.employer_id = ? AND i.is_deleted = 0
     ORDER BY s.full_name",
    [(int)$_SESSION['user_id'], (int)$employer['employer_id']]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="container marks-page">
    <h1>Coursework Marks</h1>
    <p>Employer evaluation drafts appear here. Submit a completed draft to lock the coursework mark and send the evaluation for admin review.</p>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endforeach; ?>
    <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($successMessage); ?></div>
    <?php endif; ?>
    <?php if ($warningMessage !== ''): ?>
        <div class="alert alert-warning"><?php echo htmlspecialchars($warningMessage); ?></div>
    <?php endif; ?>

    <div class="card">
        <div class="table-responsive">
            <table class="marks-table">
                <thead><tr><th>Student</th><th>Code / internship</th><th>Your score / 40</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($students as $student): ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($student['full_name']); ?></strong><br>
                            <span><?php echo htmlspecialchars($student['registration_number'] ?: $student['student_number']); ?></span>
                        </td>
                        <td><?php echo htmlspecialchars($student['course'] ?: $student['internship_title']); ?></td>
                        <td>
                            <?php if ($student['my_score'] !== null): ?>
                                <?php echo number_format((float)$student['my_score'], 2); ?> / 40
                                <?php echo (int)$student['my_score_locked'] === 1 ? '(submitted)' : '(ready to submit)'; ?>
                            <?php elseif ($student['draft_evaluation_id'] !== null): ?>
                                <?php echo $student['draft_score'] === null ? 'Incomplete draft' : number_format((float)$student['draft_score'], 2) . ' / 40'; ?>
                            <?php else: ?>
                                Not submitted
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($student['draft_evaluation_id'] !== null): ?>
                                <?php if ((int)($student['my_score_locked'] ?? 0) === 1): ?>
                                    <span class="muted">Submitted and locked</span>
                                <?php else: ?>
                                    <div class="score-actions">
                                        <a class="btn btn-secondary"
                                           href="<?php echo BASE_URL; ?>/employer/evaluate_student.php?evaluation_id=<?php echo (int)$student['draft_evaluation_id']; ?>">
                                            Edit
                                        </a>
                                        <?php if ($student['draft_score'] !== null): ?>
                                            <form method="post" onsubmit="return confirm('Submit this evaluation for admin review? The coursework mark will be locked.');">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="submit_evaluation">
                                                <input type="hidden" name="student_id" value="<?php echo (int)$student['student_id']; ?>">
                                                <button class="btn btn-primary" type="submit">Submit Marks</button>
                                            </form>
                                        <?php else: ?>
                                            <button class="btn btn-primary" type="button" disabled>Submit Marks</button>
                                            <span class="muted">Complete all evaluation sections first.</span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            <?php elseif ($student['my_score_locked'] === null || (int)$student['my_score_locked'] === 0): ?>
                                <form method="post" class="score-form" onsubmit="return confirm('Submit this coursework score? It will be locked after submission.');">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="submit_score">
                                    <input type="hidden" name="student_id" value="<?php echo (int)$student['student_id']; ?>">
                                    <label class="sr-only" for="score-<?php echo (int)$student['student_id']; ?>">Score out of 40</label>
                                    <input id="score-<?php echo (int)$student['student_id']; ?>" type="number" name="score" min="0" max="40" step="0.01" required>
                                    <button class="btn btn-primary" type="submit">Submit</button>
                                </form>
                            <?php else: ?>
                                <span class="muted">No changes allowed</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$students): ?>
                    <tr><td colspan="4">Your company has no assigned students.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<style>
    .marks-page { max-width: 1100px; margin: 0 auto; }
    .marks-table { width: 100%; }
    .marks-table th, .marks-table td { vertical-align: middle; }
    .marks-table td span, .muted { color: var(--secondary-text); }
    .score-form { display: flex; gap: 8px; align-items: center; }
    .score-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .score-actions form { margin: 0; }
    .score-form input { width: 105px; padding: 8px; border: 1px solid var(--border-color); border-radius: 5px; }
    .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
