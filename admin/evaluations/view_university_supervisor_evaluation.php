<?php
$pageTitle = 'University Supervisor Evaluation';
$pageSubtitle = 'Score sheet details and faculty approval';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

if (!universityEvaluationTableExists()) {
    setFlash('warning', 'University supervisor evaluations are not enabled yet. Import database/20261029_university_supervisor_evaluations.sql, then reload this page.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$facultyScope = getFacultyScope();
$isMainAdmin = isMainAdmin();
$evaluationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($evaluationId <= 0) {
    setFlash('error', 'Invalid evaluation ID.');
    redirect(BASE_URL . '/admin/evaluations/university_supervisor_evaluations.php');
    exit;
}

$where = 'ue.evaluation_id = ?';
$where .= " AND ue.status <> 'draft'";
$params = [$evaluationId];
if ($facultyScope !== null) {
    $where .= ' AND ue.faculty_id = ?';
    $params[] = (int)$facultyScope;
}
if ($isMainAdmin) {
    $where .= " AND ue.status = 'approved'";
}

$evaluation = dbFetchOne(
    "SELECT ue.*, s.full_name AS student_name, s.student_number,
            s.registration_number, s.phone AS student_phone, s.email AS student_email,
            s.course, s.faculty_id, f.faculty_name,
            i.title AS internship_title, i.location, e.company_name,
            us.full_name AS supervisor_name, us.title AS supervisor_title,
            us.phone AS supervisor_phone, us.email AS supervisor_email,
            us.user_id AS supervisor_user_id,
            reviewer.email AS reviewer_email
     FROM university_supervisor_evaluations ue
     JOIN students s ON s.student_id = ue.student_id
     JOIN faculties f ON f.faculty_id = ue.faculty_id
     JOIN internships i ON i.internship_id = ue.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN university_supervisors us ON us.supervisor_id = ue.supervisor_id
     LEFT JOIN users reviewer ON reviewer.user_id = ue.reviewed_by
     WHERE $where",
    $params
);

if (!$evaluation) {
    setFlash('error', 'Evaluation not found or you do not have permission to view it.');
    redirect(BASE_URL . '/admin/evaluations/university_supervisor_evaluations.php');
    exit;
}

$errors = [];
$formRevision = evaluationFormGetById(
    'university_supervisor',
    $evaluation['form_template_id'] ?? null
);
$criteria = universityEvaluationCriteria($formRevision['template']);
$savedResponses = !empty($evaluation['form_responses_json'])
    ? json_decode((string)$evaluation['form_responses_json'], true, 512, JSON_THROW_ON_ERROR)
    : [];
if (!is_array($savedResponses)) {
    throw new RuntimeException('The saved evaluation responses are invalid.');
}
$legacyCriteriaById = [];
foreach (universityEvaluationCriteria() as $legacyCriterion) {
    $legacyCriteriaById[$legacyCriterion['key']] = $legacyCriterion;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isMainAdmin) {
        setFlash('error', 'Only a faculty administrator can review this evaluation.');
        redirect(BASE_URL . '/admin/evaluations/university_supervisor_evaluations.php');
        exit;
    }

    $action = is_string($_POST['status'] ?? null) ? $_POST['status'] : '';
    $reasonValue = $_POST['reason'] ?? '';
    $reason = is_string($reasonValue) ? trim($reasonValue) : '';
    $reasonLength = function_exists('mb_strlen') ? mb_strlen($reason, 'UTF-8') : strlen($reason);

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }
    if ($evaluation['status'] !== 'pending') {
        $errors[] = 'Only pending evaluations can be reviewed.';
    }
    if (!in_array($action, ['approved', 'rejected'], true)) {
        $errors[] = 'Choose whether to approve or reject this evaluation.';
    }
    if ($action === 'rejected' && $reason === '') {
        $errors[] = 'Provide feedback when rejecting an evaluation.';
    }
    if (!is_string($reasonValue) || $reasonLength > 3000) {
        $errors[] = 'Review feedback must be 3,000 characters or fewer.';
    }

    if (!$errors) {
        try {
            dbBeginTransaction();
            $statement = dbExecute(
                "UPDATE university_supervisor_evaluations
                 SET status = ?, reviewed_by = ?, reviewed_at = ?, review_reason = ?
                 WHERE evaluation_id = ? AND faculty_id = ? AND status = 'pending'",
                [
                    $action,
                    (int)$_SESSION['user_id'],
                    date('Y-m-d H:i:s'),
                    $action === 'rejected' ? $reason : null,
                    $evaluationId,
                    (int)$facultyScope
                ]
            );
            if ($statement->rowCount() !== 1) {
                throw new RuntimeException('The pending evaluation could not be updated.');
            }

            logAction(
                (int)$_SESSION['user_id'],
                $action === 'approved'
                    ? 'approved_university_supervisor_evaluation'
                    : 'rejected_university_supervisor_evaluation',
                'university_supervisor_evaluation',
                $evaluationId,
                ucfirst($action) . ' university supervisor evaluation for ' . $evaluation['student_name']
            );
            dbCommit();

            if ($action === 'rejected') {
                $roundName = (int)$evaluation['supervision_number'] === 1
                    ? 'First supervision'
                    : 'Second supervision';
                $message = $roundName . ' evaluation for ' . $evaluation['student_name']
                    . ' was returned for revision. Open it to review faculty feedback.';
                $evaluationUrl = BASE_URL . '/supervisor/evaluate_student.php?internship_id='
                    . (int)$evaluation['internship_id'] . '&supervision_number='
                    . (int)$evaluation['supervision_number'];
                try {
                    if (!createNotification((int)$evaluation['supervisor_user_id'], $message, $evaluationUrl)) {
                        error_log('Unable to notify supervisor about returned evaluation #' . $evaluationId . '.');
                    }
                } catch (Throwable $notificationError) {
                    error_log('Supervisor evaluation notification failed for evaluation #' . $evaluationId . ': '
                        . $notificationError->getMessage());
                }
            }

            setFlash(
                $action === 'approved' ? 'success' : 'warning',
                $action === 'approved'
                    ? 'Evaluation approved and made available to main administrators.'
                    : 'Evaluation returned to the supervisor with your feedback.'
            );
            redirect(BASE_URL . '/admin/evaluations/view_university_supervisor_evaluation.php?id=' . $evaluationId);
            exit;
        } catch (Throwable $e) {
            dbRollback();
            error_log('Unable to review university supervisor evaluation: ' . $e->getMessage());
            $errors[] = 'The evaluation could not be reviewed. Please try again.';
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="university-evaluation-detail">
    <div class="page-actions-top">
        <a href="<?php echo BASE_URL; ?>/admin/evaluations/university_supervisor_evaluations.php" class="btn btn-secondary">Back to scores</a>
        <?php if ($isMainAdmin && $evaluation['status'] === 'approved'): ?>
            <a href="<?php echo BASE_URL; ?>/admin/evaluations/export_university_supervisor_evaluations.php" class="btn btn-primary">Download all results (CSV/Excel)</a>
        <?php endif; ?>
    </div>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title"><?php echo htmlspecialchars($formRevision['template']['title']); ?></h2>
            <span class="badge"><?php echo htmlspecialchars(ucfirst($evaluation['status'])); ?></span>
        </div>
        <div class="card-body">
            <p><?php echo htmlspecialchars($formRevision['template']['instructions']); ?></p>
            <div class="info-grid">
                <div><strong>University supervisor:</strong> <?php echo htmlspecialchars(trim(($evaluation['supervisor_title'] ?? '') . ' ' . $evaluation['supervisor_name'])); ?></div>
                <div><strong>Supervisor telephone:</strong> <?php echo htmlspecialchars($evaluation['supervisor_phone'] ?? 'Not provided'); ?></div>
                <div><strong>Student:</strong> <?php echo htmlspecialchars($evaluation['student_name']); ?></div>
                <div><strong>Registration number:</strong> <?php echo htmlspecialchars($evaluation['registration_number'] ?: $evaluation['student_number']); ?></div>
                <div><strong>Student telephone:</strong> <?php echo htmlspecialchars($evaluation['student_phone'] ?? 'Not provided'); ?></div>
                <div><strong>Location:</strong> <?php echo htmlspecialchars($evaluation['location'] ?? 'Not provided'); ?></div>
                <div><strong>Course:</strong> <?php echo htmlspecialchars($evaluation['course']); ?></div>
                <div><strong>Internship:</strong> <?php echo htmlspecialchars($evaluation['internship_title']); ?> · <?php echo htmlspecialchars($evaluation['company_name']); ?></div>
                <div><strong>Supervision round:</strong> <?php echo (int)$evaluation['supervision_number'] === 1 ? 'First supervision' : 'Second supervision'; ?></div>
                <div><strong>Faculty:</strong> <?php echo htmlspecialchars($evaluation['faculty_name']); ?></div>
                <div><strong>Submitted:</strong> <?php echo htmlspecialchars(formatDate($evaluation['submitted_at'], 'd M Y H:i')); ?></div>
            </div>

            <?php if ($evaluation['status'] === 'rejected'): ?>
                <div class="alert alert-warning">
                    <strong>Faculty feedback:</strong> <?php echo nl2br(htmlspecialchars($evaluation['review_reason'] ?? '')); ?>
                </div>
            <?php elseif ($evaluation['status'] === 'approved'): ?>
                <div class="alert alert-success">
                    Approved by <?php echo htmlspecialchars($evaluation['reviewer_email'] ?? 'Faculty administrator'); ?>
                    on <?php echo htmlspecialchars(formatDate($evaluation['reviewed_at'], 'd M Y H:i')); ?>.
                    This approved result is visible to main administrators.
                </div>
            <?php endif; ?>

            <?php foreach ($errors as $error): ?>
                <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
            <?php endforeach; ?>

            <div class="score-list">
                <?php foreach ($criteria as $criterion):
                    $id = $criterion['id'];
                    $response = $savedResponses[$id] ?? [];
                    $legacyCriterion = $legacyCriteriaById[$id] ?? null;
                    $score = is_array($response) && array_key_exists('score', $response)
                        ? $response['score']
                        : ($legacyCriterion !== null ? ($evaluation[$legacyCriterion['score_column']] ?? 0) : 0);
                    $remark = is_array($response) && array_key_exists('remark', $response)
                        ? $response['remark']
                        : ($legacyCriterion !== null ? ($evaluation[$legacyCriterion['remark_column']] ?? '') : '');
                    $maximum = $criterion['max_marks'] ?? $criterion['maximum'] ?? 0;
                    $description = $criterion['description'] ?? $criterion['example'] ?? '';
                ?>
                    <section class="score-item">
                        <div>
                            <strong><?php echo htmlspecialchars($criterion['label']); ?></strong>
                            <?php if ($description !== ''): ?><p><?php echo htmlspecialchars($description); ?></p><?php endif; ?>
                        </div>
                        <strong><?php echo htmlspecialchars((string)$score); ?> / <?php echo htmlspecialchars((string)$maximum); ?></strong>
                        <div class="score-remark"><?php echo nl2br(htmlspecialchars(is_string($remark) ? $remark : '')); ?></div>
                    </section>
                <?php endforeach; ?>
            </div>
            <p class="total-score"><strong>Total score: <?php echo universityEvaluationTotal($evaluation); ?> / 40</strong></p>
            <p><?php echo htmlspecialchars(universityEvaluationScoreOutcome($evaluation)); ?>. The final course result also depends on other evaluation methods and the required report and presentation.</p>
            <div class="general-remarks">
                <strong>General remarks</strong>
                <p><?php echo nl2br(htmlspecialchars($evaluation['general_remarks'] ?? '')); ?></p>
            </div>

            <?php if (!$isMainAdmin && $evaluation['status'] === 'pending'): ?>
                <form method="POST" class="review-form">
                    <?php echo csrfField(); ?>
                    <label for="reason">Feedback (required when rejecting)</label>
                    <textarea id="reason" name="reason" maxlength="3000" rows="3"><?php
                        $reasonForForm = $_POST['reason'] ?? '';
                        echo htmlspecialchars(is_string($reasonForForm) ? $reasonForForm : '');
                    ?></textarea>
                    <div class="review-actions">
                        <button class="btn btn-danger" name="status" value="rejected" type="submit">Reject and return for revision</button>
                        <button class="btn btn-primary" name="status" value="approved" type="submit">Approve and send to main administrators</button>
                    </div>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<style>
    .university-evaluation-detail { max-width: 1000px; margin: 0 auto; }
    .university-evaluation-detail .page-actions-top { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 18px; flex-wrap: wrap; }
    .university-evaluation-detail .info-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 12px 20px; margin-bottom: 20px; }
    .university-evaluation-detail .score-list { display: grid; gap: 10px; }
    .university-evaluation-detail .score-item { display: grid; grid-template-columns: minmax(180px, 2fr) minmax(75px, auto) minmax(160px, 2fr); gap: 14px; align-items: start; padding: 14px; border: 1px solid var(--border-color); border-radius: 8px; }
    .university-evaluation-detail .score-item p, .university-evaluation-detail .general-remarks p { margin: 5px 0 0; color: var(--secondary-text); }
    .university-evaluation-detail .score-remark { white-space: pre-wrap; overflow-wrap: anywhere; }
    .university-evaluation-detail .total-score { text-align: right; font-size: 18px; margin: 18px 0; }
    .university-evaluation-detail .general-remarks { padding: 14px; background: var(--page-bg); border-radius: 8px; }
    .university-evaluation-detail .review-form { margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 18px; }
    .university-evaluation-detail .review-form label { display: block; font-weight: 600; margin-bottom: 6px; }
    .university-evaluation-detail .review-form textarea { width: 100%; padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--card-bg); color: var(--primary-text); }
    .university-evaluation-detail .review-actions { display: flex; gap: 10px; margin-top: 12px; flex-wrap: wrap; }
    @media (max-width: 650px) { .university-evaluation-detail .score-item { grid-template-columns: 1fr; } }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
