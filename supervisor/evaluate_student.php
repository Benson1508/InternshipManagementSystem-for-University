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
require_once dirname(__DIR__) . '/includes/evaluation_form_templates.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';

if (!universityEvaluationTableExists()) {
    setFlash('warning', 'University supervisor evaluations are not enabled yet. Please ask the administrator to import database/20261029_university_supervisor_evaluations.sql.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}
if (!evaluationFormTemplatesSchemaReady()) {
    setFlash('error', 'Evaluation form templates are not initialized. Import database/20261211_add_evaluation_form_templates.sql and database/20261212_expand_evaluation_form_templates.sql first.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}
$courseworkMarksReady = internshipMarksSchemaReady();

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

$courseworkMark = $courseworkMarksReady
    ? internshipMarksGetCourseworkMark((int)$assignment['student_id'], (int)$_SESSION['user_id'])
    : null;
$courseworkScoreLocked = $courseworkMark && (int)$courseworkMark['locked'] === 1;
$formRevision = $evaluation
    ? evaluationFormGetById('university_supervisor', $evaluation['form_template_id'])
    : evaluationFormGetPublished('university_supervisor', (int)$assignment['faculty_id']);
$criteria = universityEvaluationCriteria($formRevision['template']);
$canSave = (!$evaluation || in_array($evaluation['status'], ['draft', 'rejected'], true))
    && !$courseworkScoreLocked;
$supervisionLabel = $supervisionNumber === 1 ? 'First supervision' : 'Second supervision';
$errors = [];
$courseworkDraftSaved = false;
$savedResponses = [];
if ($evaluation && !empty($evaluation['form_responses_json'])) {
    $savedResponses = json_decode((string)$evaluation['form_responses_json'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($savedResponses)) {
        throw new RuntimeException('The saved evaluation responses are invalid.');
    }
}
$legacyCriteriaById = [];
foreach (universityEvaluationCriteria() as $legacyCriterion) {
    $legacyCriteriaById[$legacyCriterion['key']] = $legacyCriterion;
}
$formScores = [];
$formRemarks = [];
foreach ($criteria as $criterion) {
    $id = $criterion['id'];
    $legacyCriterion = $legacyCriteriaById[$id] ?? null;
    $legacyScore = $legacyCriterion !== null
        ? ($evaluation[$legacyCriterion['score_column']] ?? '')
        : '';
    $legacyRemark = $legacyCriterion !== null
        ? ($evaluation[$legacyCriterion['remark_column']] ?? '')
        : '';
    $response = $savedResponses[$id] ?? [];
    $postedScore = $_POST['scores'][$id] ?? null;
    $formScores[$id] = is_scalar($postedScore)
        ? (string)$postedScore
        : (is_scalar($response['score'] ?? null) ? (string)$response['score'] : (string)$legacyScore);
    $postedRemark = $_POST['remarks'][$id] ?? null;
    $formRemarks[$id] = is_string($postedRemark)
        ? $postedRemark
        : (is_string($response['remark'] ?? null) ? $response['remark'] : (string)$legacyRemark);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!$canSave) {
        setFlash(
            'error',
            $courseworkScoreLocked
                ? 'Coursework marks have been submitted and are locked; this evaluation cannot be changed.'
                : 'This evaluation has already been submitted for review and cannot be changed.'
        );
        redirect(BASE_URL . '/supervisor/evaluate_student.php?internship_id=' . $internshipId . '&supervision_number=' . $supervisionNumber);
        exit;
    }

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $postedTemplateId = $_POST['form_template_id'] ?? '';
        $expectedTemplateId = $formRevision['id'] === null ? '' : (string)$formRevision['id'];
        if (!is_string($postedTemplateId) || $postedTemplateId !== $expectedTemplateId) {
            $errors[] = 'The evaluation form changed. Reload the page before saving.';
        }

        $submittedScores = [];
        try {
            $submittedScores = evaluationFormValidateScores(
                $formRevision['template'],
                $_POST['scores'] ?? null
            );
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        }

        $submittedRemarks = [];
        $rawRemarks = is_array($_POST['remarks'] ?? null) ? $_POST['remarks'] : [];
        foreach ($criteria as $criterion) {
            $id = $criterion['id'];
            $rawRemark = $rawRemarks[$id] ?? '';
            $remark = is_string($rawRemark) ? trim($rawRemark) : '';
            $remarkLength = function_exists('mb_strlen') ? mb_strlen($remark, 'UTF-8') : strlen($remark);
            if (!is_string($rawRemark) || $remarkLength > 1000) {
                $errors[] = 'Remarks for ' . $criterion['label'] . ' must be 1,000 characters or fewer.';
            } else {
                $submittedRemarks[$id] = $remark !== '' ? $remark : null;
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
            $submitted = [];
            $responses = [];
            foreach ($criteria as $criterion) {
                $id = $criterion['id'];
                $responses[$id] = [
                    'score' => $submittedScores[$id],
                    'remark' => $submittedRemarks[$id],
                ];
            }
            foreach (universityEvaluationCriteria() as $legacyCriterion) {
                $id = $legacyCriterion['key'];
                $submitted[$legacyCriterion['score_column']] = (int)round((float)($submittedScores[$id] ?? 0));
                $submitted[$legacyCriterion['remark_column']] = $submittedRemarks[$id] ?? null;
            }
            $submitted['general_remarks'] = $generalRemarks !== '' ? $generalRemarks : null;
            $submitted['form_template_id'] = $formRevision['id'];
            $submitted['form_responses_json'] = json_encode($responses, JSON_THROW_ON_ERROR);
            $submitted['form_total_score'] = evaluationFormScoresTotal($submittedScores);

            try {
                dbBeginTransaction();
                $lockedStudent = dbFetchOne(
                    'SELECT student_id FROM students WHERE student_id = ? FOR UPDATE',
                    [(int)$assignment['student_id']]
                );
                if (!$lockedStudent) {
                    throw new DomainException('This student is no longer available.');
                }
                $lockedCourseworkMark = $courseworkMarksReady
                    ? internshipMarksGetCourseworkMark(
                        (int)$assignment['student_id'],
                        (int)$_SESSION['user_id'],
                        true
                    )
                    : null;
                if ($lockedCourseworkMark && (int)$lockedCourseworkMark['locked'] === 1) {
                    throw new DomainException(
                        'Coursework marks have been submitted and are locked; this evaluation cannot be changed.'
                    );
                }

                if ($evaluation) {
                    $updateColumns = [];
                    $updateParams = [];
                    foreach ($submitted as $column => $value) {
                        $updateColumns[] = $column . ' = ?';
                        $updateParams[] = $value;
                    }
                    $updateColumns[] = "status = 'draft'";
                    $updateColumns[] = 'submitted_at = ?';
                    $updateParams[] = date('Y-m-d H:i:s');
                    $updateColumns[] = 'reviewed_by = NULL';
                    $updateColumns[] = 'reviewed_at = NULL';
                    $updateColumns[] = 'review_reason = NULL';
                    $updateParams[] = (int)$evaluation['evaluation_id'];
                    $updateParams[] = (int)$supervisor['supervisor_id'];

                    $statement = dbExecute(
                        'UPDATE university_supervisor_evaluations SET ' . implode(', ', $updateColumns) .
                        " WHERE evaluation_id = ? AND supervisor_id = ? AND status IN ('draft', 'rejected')",
                        $updateParams
                    );
                    if ($statement->rowCount() !== 1 && !dbFetchOne(
                        "SELECT evaluation_id FROM university_supervisor_evaluations
                         WHERE evaluation_id = ? AND supervisor_id = ? AND status = 'draft'",
                        [(int)$evaluation['evaluation_id'], (int)$supervisor['supervisor_id']]
                    )) {
                        throw new RuntimeException('The evaluation draft could not be saved.');
                    }
                    $evaluationId = (int)$evaluation['evaluation_id'];
                } else {
                    $submitted['internship_id'] = (int)$assignment['internship_id'];
                    $submitted['student_id'] = (int)$assignment['student_id'];
                    $submitted['supervisor_id'] = (int)$supervisor['supervisor_id'];
                    $submitted['supervision_number'] = $supervisionNumber;
                    $submitted['faculty_id'] = (int)$assignment['faculty_id'];
                    $submitted['status'] = 'draft';
                    $submitted['submitted_at'] = date('Y-m-d H:i:s');
                    $evaluationId = (int)dbInsert('university_supervisor_evaluations', $submitted);
                }

                if ($courseworkMarksReady) {
                    internshipMarksSaveCourseworkDraft(
                        (int)$assignment['student_id'],
                        (int)$_SESSION['user_id'],
                        'supervisor',
                        $submitted['form_total_score']
                    );
                    $courseworkDraftSaved = true;
                }

                logAction(
                    (int)$_SESSION['user_id'],
                    'saved_university_supervisor_evaluation',
                    'university_supervisor_evaluation',
                    $evaluationId,
                    'Saved supervision evaluation draft for ' . $assignment['student_name']
                );
                dbCommit();

                $successMessage = $supervisionLabel . ' saved.';
                if ($courseworkDraftSaved) {
                    $successMessage .= ' The score is saved in Coursework Marks as a draft; review and submit it there to lock the mark.';
                } else {
                    $successMessage .= ' Coursework Marks are not initialized, so the score was not saved there.';
                }
                setFlash($courseworkDraftSaved ? 'success' : 'warning', $successMessage);
                redirect($courseworkMarksReady
                    ? BASE_URL . '/supervisor/coursework_marks.php'
                    : BASE_URL . '/supervisor/dashboard.php');
                exit;
            } catch (DomainException $e) {
                dbRollback();
                setFlash('error', $e->getMessage());
                redirect(BASE_URL . '/supervisor/evaluate_student.php?internship_id=' . $internshipId . '&supervision_number=' . $supervisionNumber);
                exit;
            } catch (Throwable $e) {
                dbRollback();
                error_log('Unable to save university supervisor evaluation: ' . $e->getMessage());
                $errors[] = 'The evaluation could not be saved. Please try again.';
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

    <?php if ($evaluation && in_array($evaluation['status'], ['pending', 'approved'], true)): ?>
        <div class="evaluation-notice">
            This evaluation has been <?php echo htmlspecialchars($evaluation['status']); ?> and is read-only.
        </div>
    <?php endif; ?>
    <?php if ($evaluation && $evaluation['status'] === 'draft'): ?>
        <div class="evaluation-notice evaluation-notice-warning">
            This evaluation is saved as a draft and has not been sent for faculty review.
        </div>
    <?php endif; ?>
    <?php if ($evaluation && $evaluation['status'] === 'rejected'): ?>
        <div class="evaluation-notice evaluation-notice-warning">
            <strong>Faculty administrator feedback:</strong>
            <?php echo htmlspecialchars($evaluation['review_reason'] ?? 'Please review the feedback before saving your changes.'); ?>
        </div>
    <?php endif; ?>
    <?php if ($courseworkScoreLocked): ?>
        <div class="evaluation-notice evaluation-notice-warning">
            Coursework marks have been submitted and locked. This evaluation is read-only.
        </div>
    <?php endif; ?>
    <?php if ($canSave): ?>
        <div class="evaluation-notice">
            Saving keeps this evaluation as a draft and does not send it to faculty review. Its score is added to Coursework Marks, where you can submit it separately.
        </div>
    <?php endif; ?>
    <?php foreach ($errors as $error): ?>
        <div class="evaluation-notice evaluation-notice-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endforeach; ?>
    <?php if (!$courseworkMarksReady): ?>
        <div class="evaluation-notice evaluation-notice-warning">
            Coursework Marks are not initialized. This evaluation can still be saved, but its score will not be added to Coursework Marks.
        </div>
    <?php endif; ?>

    <?php if ($canSave): ?>
        <form method="POST" action="" id="supervisor-score-sheet">
            <?php echo csrfField(); ?>
            <input type="hidden" name="form_template_id" value="<?php echo $formRevision['id'] === null ? '' : (int)$formRevision['id']; ?>">
    <?php endif; ?>
    <article class="score-sheet-paper">
        <h1>Department of Computer Science <span class="sheet-divider">||</span> <?php echo htmlspecialchars($formRevision['template']['title']); ?> — <?php echo htmlspecialchars($supervisionLabel); ?></h1>

        <h2>INTRODUCTION</h2>
        <p class="sheet-introduction">
            <?php echo htmlspecialchars($formRevision['template']['instructions']); ?>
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

        <?php
        $postedGeneralRemarks = $_POST['general_remarks'] ?? null;
        $generalRemarksValue = is_string($postedGeneralRemarks)
            ? $postedGeneralRemarks
            : (is_string($evaluation['general_remarks'] ?? null) ? $evaluation['general_remarks'] : '');
        $selectedTotal = array_sum(array_map('floatval', $formScores));
        ?>
        <table class="assessment-table">
            <colgroup>
                <col class="column-number">
                <col class="column-assessment">
                <col class="column-score">
                <col class="column-score">
                <col class="column-remarks">
            </colgroup>
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">ASSESSMENT SECTION</th>
                    <th scope="col">MAXIMUM</th>
                    <th scope="col">SCORE</th>
                    <th scope="col">REMARKS</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($criteria as $index => $criterion):
                    $criterionId = $criterion['id'];
                    $maximum = $criterion['max_marks'];
                    $description = $criterion['description'];
                ?>
                    <tr>
                        <th class="row-number" scope="row"><?php echo $index + 1; ?></th>
                        <td class="assessment-description">
                            <strong><?php echo htmlspecialchars($criterion['label']); ?></strong>
                            <?php if ($description !== ''): ?>
                                <span><?php echo htmlspecialchars($description); ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo htmlspecialchars(rtrim(rtrim(number_format((float)$maximum, 2, '.', ''), '0'), '.')); ?></td>
                        <td class="criterion-score">
                            <?php if ($canSave): ?>
                                <input class="university-score-input" type="number"
                                       name="scores[<?php echo htmlspecialchars($criterionId); ?>]"
                                       min="0" max="<?php echo htmlspecialchars((string)$maximum); ?>"
                                       step="0.01" value="<?php echo htmlspecialchars($formScores[$criterionId]); ?>"
                                       aria-label="<?php echo htmlspecialchars($criterion['label']); ?> score"
                                       aria-describedby="score-error-<?php echo htmlspecialchars($criterionId); ?>" required>
                                <span class="score-validation-error" id="score-error-<?php echo htmlspecialchars($criterionId); ?>" aria-live="polite"></span>
                            <?php else: ?>
                                <?php echo htmlspecialchars($formScores[$criterionId]); ?>
                            <?php endif; ?>
                        </td>
                        <td class="remarks-cell">
                            <?php if ($canSave): ?>
                                <textarea name="remarks[<?php echo htmlspecialchars($criterionId); ?>]"
                                          maxlength="1000"
                                          aria-label="Remarks for <?php echo htmlspecialchars($criterion['label']); ?>"><?php echo htmlspecialchars($formRemarks[$criterionId]); ?></textarea>
                            <?php else: ?>
                                <?php echo nl2br(htmlspecialchars($formRemarks[$criterionId])); ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <tr class="total-row">
                    <td></td>
                    <th scope="row">TOTAL SCORE</th>
                    <td>40</td>
                    <td id="total-score"><?php echo number_format($selectedTotal, 2); ?></td>
                    <td></td>
                </tr>
            </tbody>
        </table>

        <div class="general-remarks">
            <label for="general_remarks"><strong>General Remarks:</strong></label>
            <?php if ($canSave): ?>
                <textarea id="general_remarks" name="general_remarks" maxlength="3000"><?php echo htmlspecialchars($generalRemarksValue); ?></textarea>
            <?php else: ?>
                <div class="general-remarks-readonly"><?php echo nl2br(htmlspecialchars($generalRemarksValue)); ?></div>
            <?php endif; ?>
        </div>
    </article>
    <?php if ($canSave): ?>
            <div class="sheet-actions">
                <button class="btn btn-primary" type="submit">
                    Save Evaluation
                </button>
            </div>
        </form>
    <?php endif; ?>
    <?php if ($evaluation && in_array($evaluation['status'], ['pending', 'approved'], true)): ?>
        <p class="evaluation-outcome">
            <?php echo htmlspecialchars(universityEvaluationScoreOutcome($evaluation)); ?>.
            This score sheet contributes to the final grade; it is not the final course result.
        </p>
    <?php endif; ?>
    <?php if ($canSave): ?>
        <p class="evaluation-outcome">
            Passing score on this sheet: 20/40. The final course result also depends on other evaluation methods and the required report and presentation.
        </p>
    <?php endif; ?>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var scoreForm = document.getElementById('supervisor-score-sheet');
        var scoreInputs = document.querySelectorAll('#supervisor-score-sheet .university-score-input');
        var totalCell = document.getElementById('total-score');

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

        function updateScoreSheet() {
            var total = 0;
            var hasInvalidScore = false;
            var blockFollowingScores = false;
            scoreInputs.forEach(function (input) {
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
                total += Number(input.value || 0);
            });
            if (totalCell) {
                totalCell.textContent = hasInvalidScore ? '—' : total.toFixed(2);
            }
        }

        scoreInputs.forEach(function (input) {
            input.addEventListener('input', function () {
                updateScoreSheet();
            });
            input.addEventListener('change', function () {
                updateScoreSheet();
            });
        });
        if (scoreForm) {
            scoreForm.addEventListener('submit', function (event) {
                updateScoreSheet();
                if (!scoreForm.checkValidity()) {
                    event.preventDefault();
                    scoreForm.reportValidity();
                }
            });
        }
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
    .score-sheet-paper .assessment-table {
        margin: 0;
    }
    .assessment-table .column-number { width: 5.5%; }
    .assessment-table .column-assessment { width: 34%; }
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
    .criterion-score { text-align: center !important; font-weight: bold !important; }
    .score-validation-error {
        display: block;
        color: #b42318;
        font: 11px/1.2 Arial, sans-serif;
        font-weight: normal !important;
        text-align: left;
    }
    .score-validation-error:empty { display: none; }
    .criterion-score input { width: 100%; min-width: 46px; box-sizing: border-box; padding: 3px; font: inherit; }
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
