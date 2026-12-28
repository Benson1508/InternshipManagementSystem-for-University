<?php
$pageTitle = 'Evaluation Details';
$pageSubtitle = 'View an evaluation submitted by your company';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/industry_assessment.php';
require_once dirname(__DIR__) . '/includes/evaluation_form_templates.php';

$employer = dbFetchOne(
    "SELECT employer_id FROM employers WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$evaluationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$evaluation = $evaluationId > 0 ? dbFetchOne(
    "SELECT e.*, s.full_name AS student_name, s.student_number,
            i.title AS internship_title
     FROM evaluations e
     JOIN students s ON s.student_id = e.student_id
     JOIN internships i ON i.internship_id = e.internship_id
     WHERE e.evaluation_id = ? AND e.employer_id = ? AND i.employer_id = ?",
    [$evaluationId, (int)$employer['employer_id'], (int)$employer['employer_id']]
) : null;

if (!$evaluation) {
    setFlash('error', 'Evaluation not found.');
    redirect(BASE_URL . '/employer/evaluation_history.php');
    exit;
}

if ($evaluation['status'] === 'draft') {
    redirect(BASE_URL . '/employer/evaluate_student.php?evaluation_id=' . (int)$evaluation['evaluation_id']);
    exit;
}

$formRevision = evaluationFormGetById('employer', $evaluation['form_template_id'] ?? null);
$hasDynamicResponses = !empty($evaluation['assessment_responses_json']);
$assessmentScores = $hasDynamicResponses
    ? evaluationFormDecodeScores($evaluation['assessment_responses_json'], $formRevision['template'])
    : decodeIndustryAssessment($evaluation['assessment_scores'] ?? null);
$assessmentTotal = $evaluation['assessment_total_score'] !== null
    ? (float)$evaluation['assessment_total_score']
    : ($assessmentScores !== null ? industryAssessmentTotal($assessmentScores) : null);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="container">
    <h1><?php echo htmlspecialchars($evaluation['student_name']); ?></h1>
    <p><?php echo htmlspecialchars($evaluation['student_number']); ?> &mdash;
       <?php echo htmlspecialchars($evaluation['internship_title']); ?></p>

    <dl>
        <dt>Evaluation Date</dt>
        <dd><?php echo htmlspecialchars($evaluation['evaluation_date'] ?? ''); ?></dd>
        <dt>Industry Supervisor</dt>
        <dd><?php echo htmlspecialchars($evaluation['supervisor_name'] ?? ''); ?></dd>
        <dt>Signature / Stamp</dt>
        <dd><?php echo htmlspecialchars($evaluation['supervisor_signature'] ?? ''); ?></dd>
        <dt>Status</dt>
        <dd><?php echo htmlspecialchars(ucfirst($evaluation['status'])); ?></dd>
        <?php if ($evaluation['status'] === 'rejected' && !empty($evaluation['rejection_reason'])): ?>
            <dt>Faculty administrator feedback</dt>
            <dd><?php echo nl2br(htmlspecialchars($evaluation['rejection_reason'])); ?></dd>
        <?php endif; ?>
    </dl>

    <h2><?php echo htmlspecialchars($formRevision['template']['title']); ?></h2>
    <p><?php echo htmlspecialchars($formRevision['template']['instructions']); ?></p>
    <table class="assessment-table">
        <thead><tr><th>Section</th><th>Maximum marks</th><th>Score</th></tr></thead>
        <tbody>
        <?php foreach ($formRevision['template']['criteria'] as $criterion):
            $score = $assessmentScores[$criterion['id']] ?? null;
            $maximum = $hasDynamicResponses
                ? (float)$criterion['max_marks']
                : 4;
        ?>
            <tr>
                <th scope="row">
                    <?php echo htmlspecialchars($criterion['label']); ?>
                    <?php if ($criterion['description'] !== ''): ?><small><?php echo htmlspecialchars($criterion['description']); ?></small><?php endif; ?>
                </th>
                <td><?php echo htmlspecialchars((string)$maximum); ?></td>
                <td><?php echo $score === null ? 'Not tested' : htmlspecialchars((string)$score); ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><th colspan="2">Total score</th><th><?php echo $assessmentTotal === null ? 'Not available' : number_format($assessmentTotal, 2) . ' / 40'; ?></th></tr></tfoot>
    </table>

    <div class="evaluation-detail-actions">
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/employer/evaluation_history.php">Back to Evaluation History</a>
        <?php if ($evaluation['status'] === 'rejected'): ?>
            <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/employer/evaluate_student.php?evaluation_id=<?php echo (int)$evaluation['evaluation_id']; ?>">Revise and Resubmit</a>
        <?php endif; ?>
    </div>
</div>

<style>
    .evaluation-detail-actions { display:flex; flex-wrap:wrap; gap:10px; margin-top:20px; }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
