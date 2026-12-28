<?php
$pageTitle = 'Coursework Marks';
$pageSubtitle = 'Review evaluated coursework scores and submit them';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';
require_once dirname(__DIR__) . '/includes/university_evaluations.php';

if (!internshipMarksSchemaReady()) {
    setFlash('error', 'Internship marks are not initialized. Import the internship marks SQL files in database/ and reload this page.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$supervisor = dbFetchOne(
    "SELECT supervisor_id FROM university_supervisors
     WHERE user_id = ? AND status = 'active'",
    [(int)$_SESSION['user_id']]
);
if (!$supervisor) {
    setFlash('error', 'An active supervisor profile is required to score coursework.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$errors = [];
$successMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);
        if ($action !== 'submit') {
            $errors[] = 'Invalid coursework action.';
        } elseif (!$studentId || $studentId <= 0) {
            $errors[] = 'Choose a valid student.';
        } else {
            try {
                internshipMarksLockCourseworkDraft(
                    (int)$studentId,
                    (int)$_SESSION['user_id'],
                    'supervisor'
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

$facultyFilterSql = ($_SESSION['admin_scope'] ?? null) === 'faculty'
    ? ' AND s.faculty_id = ?'
    : '';
$studentParams = [(int)$_SESSION['user_id'], (int)$supervisor['supervisor_id']];
if (($_SESSION['admin_scope'] ?? null) === 'faculty') {
    $studentParams[] = (int)($_SESSION['faculty_id'] ?? 0);
}
$students = dbFetchAll(
    "SELECT DISTINCT i.internship_id, s.student_id, s.full_name, s.student_number,
            s.registration_number, s.course, i.title AS internship_title,
            ev.score AS my_score, ev.locked AS my_score_locked
     FROM supervisor_assignments sa
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN students s ON s.student_id = i.student_id
     LEFT JOIN internship_mark_evaluations ev
       ON ev.student_id = s.student_id
      AND ev.evaluator_id = ?
      AND ev.stage = 'coursework'
     WHERE sa.supervisor_id = ? AND sa.status = 'active'
       AND i.is_deleted = 0
       {$facultyFilterSql}
     ORDER BY s.full_name",
    $studentParams
);

$editableSupervisionByInternship = [];
if (universityEvaluationTableExists()) {
    $editableEvaluations = dbFetchAll(
        "SELECT internship_id, supervision_number, status
         FROM university_supervisor_evaluations
         WHERE supervisor_id = ?
         ORDER BY submitted_at DESC, evaluation_id DESC",
        [(int)$supervisor['supervisor_id']]
    );
    $seenEvaluationInternships = [];
    foreach ($editableEvaluations as $editableEvaluation) {
        $internshipId = (int)$editableEvaluation['internship_id'];
        if (isset($seenEvaluationInternships[$internshipId])) {
            continue;
        }
        $seenEvaluationInternships[$internshipId] = true;
        if (in_array($editableEvaluation['status'], ['draft', 'rejected'], true)) {
            $editableSupervisionByInternship[$internshipId] = (int)$editableEvaluation['supervision_number'];
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="container marks-page">
    <h1>Coursework Marks</h1>
    <p>Scores saved from My Students appear here as drafts. Edit them before submission; submitted marks are locked.</p>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endforeach; ?>
    <?php if ($successMessage !== ''): ?>
        <div class="alert alert-success"><?php echo htmlspecialchars($successMessage); ?></div>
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
                            <?php else: ?>
                                Not evaluated
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($student['my_score_locked'] === null): ?>
                                <button class="btn btn-primary" type="button" disabled>Submit Marks</button>
                                <span class="muted">Save this student's evaluation from My Students first.</span>
                            <?php elseif ((int)$student['my_score_locked'] === 0): ?>
                                <div class="score-actions">
                                    <?php if (isset($editableSupervisionByInternship[(int)$student['internship_id']])): ?>
                                        <a class="btn btn-secondary"
                                           href="<?php echo BASE_URL; ?>/supervisor/evaluate_student.php?internship_id=<?php echo (int)$student['internship_id']; ?>&supervision_number=<?php echo $editableSupervisionByInternship[(int)$student['internship_id']]; ?>">
                                            Edit
                                        </a>
                                    <?php endif; ?>
                                    <form method="post" onsubmit="return confirm('Submit this coursework score? It will be locked after submission.');">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="action" value="submit">
                                    <input type="hidden" name="student_id" value="<?php echo (int)$student['student_id']; ?>">
                                    <button class="btn btn-primary" type="submit">Submit Marks</button>
                                    </form>
                                </div>
                            <?php else: ?>
                                <span class="muted">Submitted and locked</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$students): ?>
                    <tr><td colspan="4">You have no currently assigned students.</td></tr>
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
    .score-actions { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
    .score-actions form { margin: 0; }
    .sr-only { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0,0,0,0); white-space: nowrap; border: 0; }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
