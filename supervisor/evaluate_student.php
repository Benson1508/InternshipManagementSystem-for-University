<?php
$pageTitle = 'Internship Supervision Evaluation';
$pageSubtitle = 'University supervisor score sheet';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/university_evaluations.php';

if (!universityEvaluationTableExists()) {
    setFlash('warning', 'University supervisor evaluations are not enabled yet. Please ask the administrator to import database/20261029_university_supervisor_evaluations.sql.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$supervisor = dbFetchOne(
    "SELECT supervisor_id, full_name, title, phone, faculty_id
     FROM university_supervisors
     WHERE user_id = ? AND status = 'active'",
    [(int)$_SESSION['user_id']]
);

if (!$supervisor) {
    setFlash('error', 'Active supervisor profile not found.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$internshipId = isset($_GET['internship_id']) ? (int)$_GET['internship_id'] : 0;
$requestedSupervision = $_GET['supervision_number'] ?? 1;
$supervisionNumber = is_scalar($requestedSupervision)
    ? filter_var((string)$requestedSupervision, FILTER_VALIDATE_INT)
    : false;
if (!in_array($supervisionNumber, [1, 2], true)) {
    $supervisionNumber = 0;
}
if ($internshipId <= 0 || $supervisionNumber === 0) {
    setFlash('error', 'Invalid internship.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$assignment = dbFetchOne(
    "SELECT sa.assignment_id, i.internship_id, i.title AS internship_title,
            i.location, s.student_id, s.full_name AS student_name,
            s.registration_number, s.student_number, s.phone AS student_phone,
            s.faculty_id, e.company_name
     FROM supervisor_assignments sa
     JOIN internships i ON i.internship_id = sa.internship_id
     JOIN students s ON s.student_id = i.student_id
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE sa.supervisor_id = ? AND sa.status = 'active'
       AND i.internship_id = ? AND i.is_deleted = 0",
    [(int)$supervisor['supervisor_id'], $internshipId]
);

if (!$assignment) {
    setFlash('error', 'This internship is not currently assigned to you.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$evaluation = dbFetchOne(
    "SELECT * FROM university_supervisor_evaluations
     WHERE internship_id = ? AND supervisor_id = ? AND supervision_number = ?",
    [$internshipId, (int)$supervisor['supervisor_id'], $supervisionNumber]
);

$criteria = universityEvaluationCriteria();
$canSubmit = !$evaluation || $evaluation['status'] === 'rejected';
$supervisionLabel = $supervisionNumber === 1 ? 'First supervision' : 'Second supervision';
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canSubmit) {
        setFlash('error', 'This evaluation has already been submitted and cannot be changed.');
        redirect(BASE_URL . '/supervisor/evaluate_student.php?internship_id=' . $internshipId . '&supervision_number=' . $supervisionNumber);
        exit;
    }

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $submitted = [];
        foreach ($criteria as $criterion) {
            $rawScore = $_POST[$criterion['score_column']] ?? '';
            $score = is_scalar($rawScore)
                ? filter_var((string)$rawScore, FILTER_VALIDATE_INT)
                : false;
            if ($score === false || !in_array((int)$score, $criterion['allowed_scores'], true)) {
                $errors[] = 'Choose a valid score for ' . $criterion['label'] . '.';
            } else {
                $submitted[$criterion['score_column']] = (int)$score;
            }

            $rawRemark = $_POST[$criterion['remark_column']] ?? '';
            $remark = is_string($rawRemark) ? trim($rawRemark) : '';
            $remarkLength = function_exists('mb_strlen') ? mb_strlen($remark, 'UTF-8') : strlen($remark);
            if (!is_string($rawRemark) || $remarkLength > 1000) {
                $errors[] = 'Remarks for ' . $criterion['label'] . ' must be 1,000 characters or fewer.';
            } else {
                $submitted[$criterion['remark_column']] = $remark !== '' ? $remark : null;
            }
        }

        $rawGeneralRemarks = $_POST['general_remarks'] ?? '';
        $generalRemarks = is_string($rawGeneralRemarks) ? trim($rawGeneralRemarks) : '';
        $generalRemarksLength = function_exists('mb_strlen')
            ? mb_strlen($generalRemarks, 'UTF-8')
            : strlen($generalRemarks);
        if (!is_string($rawGeneralRemarks) || $generalRemarksLength > 3000) {
            $errors[] = 'General remarks must be 3,000 characters or fewer.';
        }

        if (!$errors) {
            $submitted['general_remarks'] = $generalRemarks !== '' ? $generalRemarks : null;

            try {
                dbBeginTransaction();
                if ($evaluation) {
                    $updateColumns = [];
                    $updateParams = [];
                    foreach ($submitted as $column => $value) {
                        $updateColumns[] = $column . ' = ?';
                        $updateParams[] = $value;
                    }
                    $updateColumns[] = "status = 'pending'";
                    $updateColumns[] = 'submitted_at = ?';
                    $updateParams[] = date('Y-m-d H:i:s');
                    $updateColumns[] = 'reviewed_by = NULL';
                    $updateColumns[] = 'reviewed_at = NULL';
                    $updateColumns[] = 'review_reason = NULL';
                    $updateParams[] = (int)$evaluation['evaluation_id'];
                    $updateParams[] = (int)$supervisor['supervisor_id'];

                    $statement = dbExecute(
                        'UPDATE university_supervisor_evaluations SET ' . implode(', ', $updateColumns) .
                        " WHERE evaluation_id = ? AND supervisor_id = ? AND status = 'rejected'",
                        $updateParams
                    );
                    if ($statement->rowCount() !== 1) {
                        throw new RuntimeException('The rejected evaluation could not be resubmitted.');
                    }
                    $evaluationId = (int)$evaluation['evaluation_id'];
                } else {
                    $submitted['internship_id'] = (int)$assignment['internship_id'];
                    $submitted['student_id'] = (int)$assignment['student_id'];
                    $submitted['supervisor_id'] = (int)$supervisor['supervisor_id'];
                    $submitted['supervision_number'] = $supervisionNumber;
                    $submitted['faculty_id'] = (int)$assignment['faculty_id'];
                    $submitted['status'] = 'pending';
                    $submitted['submitted_at'] = date('Y-m-d H:i:s');
                    $evaluationId = (int)dbInsert('university_supervisor_evaluations', $submitted);
                }

                logAction(
                    (int)$_SESSION['user_id'],
                    'submitted_university_supervisor_evaluation',
                    'university_supervisor_evaluation',
                    $evaluationId,
                    'Submitted supervision evaluation for ' . $assignment['student_name']
                );
                dbCommit();

                setFlash('success', $supervisionLabel . ' submitted to your faculty administrator.');
                redirect(BASE_URL . '/supervisor/dashboard.php');
                exit;
            } catch (Throwable $e) {
                dbRollback();
                error_log('Unable to submit university supervisor evaluation: ' . $e->getMessage());
                $errors[] = 'The evaluation could not be submitted. Please try again.';
            }
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="evaluation-form-page">
    <div class="page-actions-top">
        <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">Back to dashboard</a>
        <button type="button" class="btn btn-secondary" onclick="window.print()">Print score sheet</button>
    </div>

    <?php if ($evaluation && $evaluation['status'] !== 'rejected'): ?>
        <div class="evaluation-notice">
            This evaluation has been <?php echo htmlspecialchars($evaluation['status']); ?> and is read-only.
        </div>
    <?php endif; ?>
    <?php if ($evaluation && $evaluation['status'] === 'rejected'): ?>
        <div class="evaluation-notice evaluation-notice-warning">
            <strong>Faculty administrator feedback:</strong>
            <?php echo htmlspecialchars($evaluation['review_reason'] ?? 'Please review and resubmit the evaluation.'); ?>
        </div>
    <?php endif; ?>
    <?php foreach ($errors as $error): ?>
        <div class="evaluation-notice evaluation-notice-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endforeach; ?>

    <?php if ($canSubmit): ?>
        <form method="POST" action="" id="supervisor-score-sheet">
            <?php echo csrfField(); ?>
    <?php endif; ?>
    <article class="score-sheet-paper">
        <h1>Department of Computer Science <span class="sheet-divider">||</span> Internship Supervision Score Sheet — <?php echo htmlspecialchars($supervisionLabel); ?></h1>

        <h2>INTRODUCTION</h2>
        <p class="sheet-introduction">
            At the end of Industrial Training period, students will be assessed to determine their grade. The grade will be based on marks acquired from all evaluation methods and the minimum passing percentage is 50%. Fail grade will also be given to those who fail to submit the industrial training full report or turn up for presentation.
        </p>

        <table class="student-details-table">
            <tbody>
                <tr>
                    <th scope="row">A.</th>
                    <td><span>Name of Supervisor:</span> <?php echo htmlspecialchars(trim(($supervisor['title'] ?? '') . ' ' . $supervisor['full_name'])); ?></td>
                    <td class="supervisor-telephone"><span>Telephone:</span> <?php echo htmlspecialchars($supervisor['phone'] ?? ''); ?></td>
                </tr>
                <tr>
                    <th scope="row">B.</th>
                    <td colspan="2"><span>Student's Name:</span> <?php echo htmlspecialchars($assignment['student_name']); ?></td>
                </tr>
                <tr>
                    <th scope="row">C.</th>
                    <td colspan="2"><span>Registration No.</span> <?php echo htmlspecialchars($assignment['registration_number'] ?: $assignment['student_number']); ?></td>
                </tr>
                <tr>
                    <th scope="row">D.</th>
                    <td colspan="2"><span>Telephone:</span> <?php echo htmlspecialchars($assignment['student_phone'] ?? ''); ?></td>
                </tr>
                <tr>
                    <th scope="row">E.</th>
                    <td colspan="2"><span>Location:</span> <?php echo htmlspecialchars($assignment['location'] ?? ''); ?></td>
                </tr>
            </tbody>
        </table>

        <p class="score-key">
            <strong>KEY:</strong>
            <span>A --&gt; Excellent</span>
            <span>B --&gt; Good</span>
            <span>C --&gt; Competent</span>
            <span>D --&gt; Below Average</span>
            <span>E --&gt; Poor</span>
        </p>

        <?php
        $formScores = [];
        $formRemarks = [];
        foreach ($criteria as $criterion) {
            $postedScore = $_POST[$criterion['score_column']] ?? null;
            $storedScore = $evaluation[$criterion['score_column']] ?? null;
            $score = is_scalar($postedScore) ? (string)$postedScore : (is_scalar($storedScore) ? (string)$storedScore : '');
            $formScores[$criterion['score_column']] = in_array($score, array_map('strval', $criterion['allowed_scores']), true)
                ? (int)$score
                : null;

            $postedRemark = $_POST[$criterion['remark_column']] ?? null;
            $storedRemark = $evaluation[$criterion['remark_column']] ?? '';
            $formRemarks[$criterion['remark_column']] = is_string($postedRemark)
                ? $postedRemark
                : (is_string($storedRemark) ? $storedRemark : '');
        }
        $postedGeneralRemarks = $_POST['general_remarks'] ?? null;
        $generalRemarksValue = is_string($postedGeneralRemarks)
            ? $postedGeneralRemarks
            : (is_string($evaluation['general_remarks'] ?? null) ? $evaluation['general_remarks'] : '');
        $selectedTotal = array_sum(array_map(function ($score) {
            return (int)$score;
        }, $formScores));
        $allScoresSelected = !in_array(null, $formScores, true);
        ?>
        <table class="assessment-table">
            <colgroup>
                <col class="column-number">
                <col class="column-assessment">
                <col class="column-rating">
                <col class="column-rating">
                <col class="column-rating">
                <col class="column-rating">
                <col class="column-rating">
                <col class="column-score">
                <col class="column-remarks">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col">S/N</th>
                    <th scope="col">ASSESSMENT ON STUDENT</th>
                    <th scope="col">A</th>
                    <th scope="col">B</th>
                    <th scope="col">C</th>
                    <th scope="col">D</th>
                    <th scope="col">E</th>
                    <th scope="col">SCORE</th>
                    <th scope="col">Remarks</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($criteria as $index => $criterion):
                    $scoreColumn = $criterion['score_column'];
                    $remarkColumn = $criterion['remark_column'];
                ?>
                    <tr>
                        <th class="row-number" scope="row"><?php echo $index + 1; ?></th>
                        <td class="assessment-description">
                            <strong><?php echo htmlspecialchars($criterion['label']); ?></strong>
                            <span><?php echo htmlspecialchars($criterion['example']); ?></span>
                        </td>
                        <?php foreach ($criterion['score_labels'] as $score => $gradeLabel):
                            $isSelected = $formScores[$scoreColumn] === $score;
                        ?>
                            <td class="rating-cell">
                                <label class="rating-choice" title="<?php echo htmlspecialchars($gradeLabel); ?>">
                                    <input type="radio"
                                           name="<?php echo htmlspecialchars($scoreColumn); ?>"
                                           value="<?php echo (int)$score; ?>"
                                           aria-label="<?php echo htmlspecialchars($gradeLabel . ', score ' . $score); ?>"
                                           <?php echo $isSelected ? 'checked' : ''; ?>
                                           <?php echo $canSubmit ? 'required' : 'disabled'; ?>>
                                    <span><?php echo (int)$score; ?></span>
                                </label>
                            </td>
                        <?php endforeach; ?>
                        <td class="criterion-score" data-score-column="<?php echo htmlspecialchars($scoreColumn); ?>">
                            <?php echo $formScores[$scoreColumn] !== null ? (int)$formScores[$scoreColumn] : ''; ?>
                        </td>
                        <td class="remarks-cell">
                            <?php if ($canSubmit): ?>
                                <textarea name="<?php echo htmlspecialchars($remarkColumn); ?>"
                                          maxlength="1000"
                                          aria-label="Remarks for <?php echo htmlspecialchars($criterion['label']); ?>"><?php echo htmlspecialchars($formRemarks[$remarkColumn]); ?></textarea>
                            <?php else: ?>
                                <?php echo nl2br(htmlspecialchars($formRemarks[$remarkColumn])); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td></td>
                    <th scope="row">TOTAL SCORE</th>
                    <td colspan="5"></td>
                    <td id="total-score"><?php echo $allScoresSelected || $selectedTotal > 0 ? $selectedTotal : '40'; ?></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="general-remarks">
            <label for="general_remarks"><strong>General Remarks:</strong></label>
            <?php if ($canSubmit): ?>
                <textarea id="general_remarks" name="general_remarks" maxlength="3000"><?php echo htmlspecialchars($generalRemarksValue); ?></textarea>
            <?php else: ?>
                <div class="general-remarks-readonly"><?php echo nl2br(htmlspecialchars($generalRemarksValue)); ?></div>
            <?php endif; ?>
        </div>
    </article>
    <?php if ($canSubmit): ?>
            <div class="sheet-actions">
                <button class="btn btn-primary" type="submit">
                    <?php echo $evaluation ? 'Resubmit evaluation to faculty admin' : 'Submit evaluation to faculty admin'; ?>
                </button>
            </div>
        </form>
    <?php endif; ?>
    <?php if ($evaluation && $evaluation['status'] !== 'rejected'): ?>
        <p class="evaluation-outcome">
            <?php echo htmlspecialchars(universityEvaluationScoreOutcome($evaluation)); ?>.
            This score sheet contributes to the final grade; it is not the final course result.
        </p>
    <?php endif; ?>
    <?php if ($canSubmit): ?>
        <p class="evaluation-outcome">
            Passing score on this sheet: 20/40. The final course result also depends on other evaluation methods and the required report and presentation.
        </p>
    <?php endif; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var scoreInputs = document.querySelectorAll('#supervisor-score-sheet .rating-choice input');
        var totalCell = document.getElementById('total-score');

        function updateScoreSheet() {
            var total = 0;
            var selectedCount = 0;
            scoreInputs.forEach(function (input) {
                if (!input.checked) {
                    return;
                }
                total += Number(input.value);
                selectedCount++;

                var scoreCell = document.querySelector(
                    '[data-score-column="' + input.name + '"]'
                );
                if (scoreCell) {
                    scoreCell.textContent = input.value;
                }
            });
            if (totalCell && selectedCount) {
                totalCell.textContent = total;
            }
        }

        scoreInputs.forEach(function (input) {
            input.addEventListener('change', updateScoreSheet);
        });
        updateScoreSheet();
    });
</script>

<style>
    .evaluation-form-page {
        max-width: 860px;
        margin: 0 auto;
        color: #000;
    }
    .evaluation-form-page .page-actions-top {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 14px;
    }
    .evaluation-notice {
        max-width: 760px;
        margin: 0 auto 12px;
        padding: 10px 14px;
        border: 1px solid #d5dce3;
        background: #f7f9fc;
        font: 14px Arial, sans-serif;
    }
    .evaluation-notice-warning { border-color: #e4b75b; background: #fdf9ef; }
    .evaluation-notice-error { border-color: #d08770; background: #fff4f0; }
    .score-sheet-paper {
        width: 100%;
        max-width: 760px;
        margin: 0 auto;
        padding: 42px 44px 36px;
        background: #fff;
        border: 1px solid #e1e1e1;
        box-shadow: 0 2px 12px rgba(0, 0, 0, .08);
        color: #000;
        font-family: "Times New Roman", Times, serif;
        font-size: 13px;
        line-height: 1.22;
    }
    .evaluation-form-page .score-sheet-paper h1 {
        margin: 0 0 13px;
        color: #000;
        font: bold 16px/1.2 "Times New Roman", Times, serif;
        text-align: center;
        text-transform: none;
        letter-spacing: 0;
    }
    .score-sheet-paper .sheet-divider { color: #8b1641; }
    .evaluation-form-page .score-sheet-paper h2 {
        margin: 0 0 5px;
        color: #000;
        font: bold 13px/1.2 "Times New Roman", Times, serif;
        letter-spacing: 0;
    }
    .score-sheet-paper .sheet-introduction {
        margin: 0 0 14px;
        font-size: 12px;
        line-height: 1.24;
    }
    .evaluation-form-page .score-sheet-paper table {
        width: 100%;
        border-collapse: collapse;
        table-layout: fixed;
        color: #000;
        background: #fff;
        font: 12px/1.15 "Times New Roman", Times, serif;
        text-transform: none;
        letter-spacing: 0;
    }
    .evaluation-form-page .score-sheet-paper table th,
    .evaluation-form-page .score-sheet-paper table td {
        padding: 3px 4px;
        border: 1px solid #111;
        background: #fff;
        color: #000;
        text-align: left;
        vertical-align: middle;
        font: inherit;
        text-transform: none;
        letter-spacing: 0;
    }
    .evaluation-form-page .student-details-table {
        margin: 0 0 4px;
    }
    .evaluation-form-page .student-details-table th {
        width: 34px;
        padding-left: 2px;
        padding-right: 2px;
        border: 0;
        white-space: nowrap;
    }
    .evaluation-form-page .student-details-table td {
        height: 25px;
    }
    .student-details-table td span { white-space: nowrap; }
    .student-details-table .supervisor-telephone { width: 34%; }
    .score-sheet-paper .score-key {
        display: flex;
        justify-content: space-around;
        flex-wrap: wrap;
        gap: 4px 10px;
        margin: 4px 0 14px;
        font-size: 11px;
        text-align: center;
    }
    .score-sheet-paper .assessment-table {
        margin: 0;
    }
    .assessment-table .column-number { width: 5.5%; }
    .assessment-table .column-assessment { width: 34%; }
    .assessment-table .column-rating { width: 4.2%; }
    .assessment-table .column-score { width: 8%; }
    .assessment-table .column-remarks { width: 31.5%; }
    .evaluation-form-page .assessment-table thead th {
        padding: 3px 2px;
        font-weight: bold;
        text-align: center;
        white-space: nowrap;
    }
    .evaluation-form-page .assessment-table thead th:nth-child(2) { text-align: left; }
    .evaluation-form-page .assessment-table tbody tr { height: 73px; }
    .evaluation-form-page .assessment-table tbody tr:nth-child(7) { height: 88px; }
    .evaluation-form-page .assessment-table .row-number {
        padding: 3px 1px;
        text-align: center;
        font-weight: normal;
    }
    .assessment-description strong,
    .assessment-description span {
        display: block;
        font-weight: normal;
    }
    .assessment-description strong { margin-bottom: 2px; }
    .assessment-table .rating-cell {
        padding: 2px 0;
        text-align: center;
    }
    .rating-choice {
        position: relative;
        display: inline-flex;
        width: 100%;
        min-height: 38px;
        align-items: center;
        justify-content: center;
        cursor: pointer;
    }
    .rating-choice input {
        position: absolute;
        width: 1px;
        height: 1px;
        margin: 0;
        opacity: 0;
    }
    .rating-choice span {
        display: inline-flex;
        width: 23px;
        height: 23px;
        align-items: center;
        justify-content: center;
        border: 1px solid transparent;
        border-radius: 50%;
        font-size: 12px;
    }
    .rating-choice input:checked + span { border-color: #111; font-weight: bold; }
    .rating-choice input:focus-visible + span { outline: 2px solid #3e6291; }
    .criterion-score { text-align: center !important; font-weight: bold !important; }
    .remarks-cell { vertical-align: top !important; }
    .remarks-cell textarea {
        display: block;
        width: 100%;
        height: 66px;
        padding: 2px;
        resize: vertical;
        border: 0;
        outline: 0;
        background: transparent;
        color: #000;
        font: 12px/1.2 "Times New Roman", Times, serif;
    }
    .total-row { height: 25px !important; }
    .evaluation-form-page .assessment-table .total-row th,
    .evaluation-form-page .assessment-table .total-row td {
        padding: 3px;
        font-weight: bold;
    }
    .total-row th { text-align: right !important; }
    #total-score { text-align: center !important; }
    .general-remarks { margin-top: 3px; }
    .general-remarks label { display: block; font-size: 16px; }
    .general-remarks textarea {
        display: block;
        width: 100%;
        height: 55px;
        padding: 14px 4px 4px;
        resize: vertical;
        border: 0;
        background-image: radial-gradient(circle, #444 .6px, transparent .8px);
        background-size: 4px 23px;
        background-position: left 22px;
        color: #000;
        font: 13px "Times New Roman", Times, serif;
    }
    .general-remarks-readonly {
        min-height: 48px;
        padding: 12px 4px 4px;
        white-space: pre-wrap;
        background-image: radial-gradient(circle, #444 .6px, transparent .8px);
        background-size: 4px 23px;
        background-position: left 22px;
    }
    .evaluation-form-page .sheet-actions {
        max-width: 760px;
        margin: 14px auto;
        text-align: right;
    }
    .evaluation-outcome {
        max-width: 760px;
        margin: 10px auto;
        color: var(--secondary-text);
        font: 13px/1.5 Arial, sans-serif;
    }
    @media (max-width: 700px) {
        .score-sheet-paper { padding: 24px 12px; }
        .evaluation-form-page .score-sheet-paper h1 { font-size: 14px; }
        .evaluation-form-page .score-sheet-paper table { font-size: 10px; }
        .evaluation-form-page .score-sheet-paper table th,
        .evaluation-form-page .score-sheet-paper table td { padding: 2px 1px; }
        .student-details-table .supervisor-telephone { width: 40%; }
        .assessment-description strong { font-size: 9px; }
        .assessment-description span { font-size: 9px; }
        .score-sheet-paper .score-key { font-size: 9px; }
        .rating-choice span { width: 18px; height: 18px; font-size: 10px; }
        .remarks-cell textarea { font-size: 10px; }
    }
    @media print {
        @page { size: A4 portrait; margin: 12mm; }
        body { display: block; background: #fff !important; }
        .navbar, .breadcrumb, .page-actions, .page-actions-top, .site-footer,
        .evaluation-notice, .sheet-actions, .evaluation-outcome { display: none !important; }
        .page-wrapper, .main-content { display: block; width: 100%; margin: 0; padding: 0 !important; overflow: visible; }
        .evaluation-form-page { max-width: none; margin: 0; }
        .score-sheet-paper {
            max-width: none;
            padding: 0;
            border: 0;
            box-shadow: none;
            print-color-adjust: exact;
            -webkit-print-color-adjust: exact;
        }
        .evaluation-form-page .assessment-table tbody tr,
        .evaluation-form-page .assessment-table tbody tr:nth-child(7) { height: 58px; }
        .remarks-cell textarea, .general-remarks textarea { resize: none; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
