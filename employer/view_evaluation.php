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

$assessmentScores = json_decode((string)($evaluation['assessment_scores'] ?? ''), true);
if (!is_array($assessmentScores)) {
    $assessmentScores = [];
}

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
    </dl>

    <h2>Assessment</h2>
    <dl>
        <?php foreach (industryAssessmentObjectives() as $objective => $label): ?>
            <?php
            $score = $assessmentScores[$objective] ?? null;
            $rating = $score === null || $score === '' ? 'Not tested' : (string)$score . ' / 4';
            ?>
            <dt><?php echo htmlspecialchars($label); ?></dt>
            <dd><?php echo htmlspecialchars($rating); ?></dd>
        <?php endforeach; ?>
    </dl>

    <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/employer/evaluation_history.php">Back to Evaluation History</a>
</div>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
