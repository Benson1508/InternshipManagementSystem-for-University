<?php
// admin/evaluations/approve_evaluation.php - Approve or reject an evaluation
// Scoped: a faculty admin can only act on evaluations from students in
// their own faculty. The guard runs before any UPDATE.

$pageTitle = 'Approve Evaluation';
$pageSubtitle = 'Review and approve employer evaluation';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/industry_assessment.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

$facultyScope = getFacultyScope();
if (isMainAdmin()) {
    setFlash('error', 'Only a faculty administrator can review and approve evaluations.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

$evaluationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($evaluationId <= 0) {
    setFlash('error', 'Invalid evaluation ID.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

// Fetch — include s.faculty_id so we can enforce scope
$evaluation = dbFetchOne(
    "SELECT e.*,
            s.full_name as student_name,
            s.student_number,
            s.course,
            s.faculty_id,
            s.email as student_email,
            emp.user_id AS employer_user_id,
            emp.company_name,
            emp.contact_name as employer_contact,
            i.title as internship_title,
            i.start_date,
            i.end_date,
            i.supervisor_name,
            i.supervisor_email
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     JOIN internships i ON e.internship_id = i.internship_id
     WHERE e.evaluation_id = ?",
    [$evaluationId]
);

if (!$evaluation) {
    setFlash('error', 'Evaluation not found.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

// ============================================
// Faculty scope guard — runs BEFORE any UPDATE
// ============================================
if ($facultyScope !== null && (int)$evaluation['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to approve that evaluation.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

if ($evaluation['status'] === 'draft') {
    setFlash('error', 'Evaluation not found.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

if ($evaluation['status'] !== 'pending') {
    setFlash('warning', 'This evaluation has already been ' . $evaluation['status'] . '.');
    redirect(BASE_URL . '/admin/evaluations/view_evaluation.php?id=' . $evaluationId);
    exit;
}
$formRevision = evaluationFormGetById('employer', $evaluation['form_template_id'] ?? null);
$hasDynamicResponses = !empty($evaluation['assessment_responses_json']);
$assessmentScores = $hasDynamicResponses
    ? evaluationFormDecodeScores($evaluation['assessment_responses_json'], $formRevision['template'])
    : decodeIndustryAssessment($evaluation['assessment_scores'] ?? null);
$assessmentTotal = isset($evaluation['assessment_total_score']) && $evaluation['assessment_total_score'] !== null
    ? (float)$evaluation['assessment_total_score']
    : ($assessmentScores !== null ? industryAssessmentTotal($assessmentScores) : null);

// ============================================
// POST handler
// ============================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        setFlash('error', 'Security validation failed. Please try again.');
    } else {
        $status = $_POST['status'] ?? '';
        $reason = trim($_POST['reason'] ?? '');

        if ($status === 'approved') {
            try {
                dbBeginTransaction();

                dbUpdate(
                    'evaluations',
                    [
                        'status'      => 'approved',
                        'approved_by' => $_SESSION['user_id'],
                        'approved_at' => date('Y-m-d H:i:s'),
                        'rejection_reason' => null
                    ],
                    'evaluation_id = ?',
                    [$evaluationId]
                );

                logAction(
                    $_SESSION['user_id'],
                    'approved_evaluation',
                    'evaluation',
                    $evaluationId,
                    "Approved evaluation for student: {$evaluation['student_name']} from {$evaluation['company_name']}"
                );

                dbCommit();

                if (function_exists('notifyEvaluationApproved')) {
                    notifyEvaluationApproved(
                        $evaluationId,
                        $evaluation['student_id'],
                        $evaluation['company_name']
                    );
                }

                setFlash('success', 'Evaluation approved successfully!');
                redirect(BASE_URL . '/admin/evaluations/view_evaluation.php?id=' . $evaluationId);

            } catch (Exception $e) {
                dbRollback();
                error_log('Error approving evaluation: ' . $e->getMessage());
                setFlash('error', 'An error occurred while approving the evaluation.');
            }

        } elseif ($status === 'rejected') {
            if (empty($reason)) {
                setFlash('error', 'Please provide a reason for rejecting the evaluation.');
            } elseif (strlen($reason) > 5000) {
                setFlash('error', 'The rejection reason must be 5,000 characters or fewer.');
            } else {
                try {
                    dbBeginTransaction();

                    dbUpdate(
                        'evaluations',
                        [
                            'status'      => 'rejected',
                            'approved_by' => $_SESSION['user_id'],
                            'approved_at' => date('Y-m-d H:i:s'),
                            'rejection_reason' => $reason
                        ],
                        'evaluation_id = ?',
                        [$evaluationId]
                    );

                    logAction(
                        $_SESSION['user_id'],
                        'rejected_evaluation',
                        'evaluation',
                        $evaluationId,
                        "Rejected evaluation for student: {$evaluation['student_name']}. Reason: {$reason}"
                    );

                    dbCommit();

                    createNotification(
                        (int)$evaluation['employer_user_id'],
                        'The evaluation for ' . $evaluation['student_name'] . ' was returned for revision. Feedback: ' . $reason,
                        BASE_URL . '/employer/evaluate_student.php?evaluation_id=' . $evaluationId
                    );

                    setFlash('warning', 'Evaluation rejected successfully.');
                    redirect(BASE_URL . '/admin/evaluations/view_evaluation.php?id=' . $evaluationId);

                } catch (Exception $e) {
                    dbRollback();
                    error_log('Error rejecting evaluation: ' . $e->getMessage());
                    setFlash('error', 'An error occurred while rejecting the evaluation.');
                }
            }
        } else {
            setFlash('error', 'Invalid action.');
        }
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="approve-evaluation-page">

    <div class="card evaluation-details">
        <div class="card-header">
            <h3 class="card-title"> Evaluation Details</h3>
            <span class="card-subtitle">From <?php echo htmlspecialchars($evaluation['company_name']); ?></span>
        </div>

        <div class="details-grid">
            <div class="details-section">
                <h4>‍ Student Information</h4>
                <div class="detail-row">
                    <span class="detail-label">Name:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['student_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Student Number:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['student_number']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Course:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['course']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['student_email']); ?></span>
                </div>
            </div>

            <div class="details-section">
                <h4> Internship Information</h4>
                <div class="detail-row">
                    <span class="detail-label">Title:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['internship_title']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Company:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['company_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Supervisor:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['supervisor_name'] ?? ''); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Period:</span>
                    <span class="detail-value">
                        <?php echo formatDate($evaluation['start_date']); ?> - <?php echo formatDate($evaluation['end_date']); ?>
                    </span>
                </div>
            </div>

            <div class="details-section full-width">
                <h4><?php echo htmlspecialchars($formRevision['template']['title']); ?></h4>
                <p><?php echo htmlspecialchars($formRevision['template']['instructions']); ?></p>
                <table class="assessment-table">
                    <thead><tr><th>Section</th><th>Maximum marks</th><th>Score</th></tr></thead>
                    <tbody>
                    <?php foreach ($formRevision['template']['criteria'] as $criterion):
                        $score = $assessmentScores[$criterion['id']] ?? null;
                        $maximum = $hasDynamicResponses ? (float)$criterion['max_marks'] : 4;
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
            </div>

            <div class="details-section full-width">
                <h4> Supervisor Comments</h4>
                <div class="comments-box">
                    <?php echo nl2br(htmlspecialchars($evaluation['comments'] ?? '')); ?>
                </div>
            </div>

            <?php if (!empty($evaluation['attachment_path'])): ?>
            <div class="details-section">
                <h4> Attachment</h4>
                <a href="<?php echo BASE_URL; ?>/evaluation_document.php?id=<?php echo (int)$evaluation['evaluation_id']; ?>&amp;type=attachment"
                   target="_blank" class="btn btn-secondary btn-sm">
                     View Attachment
                </a>
            </div>
            <?php endif; ?>

            <div class="details-section">
                <h4> Submitted</h4>
                <div class="detail-row">
                    <span class="detail-label">Date:</span>
                    <span class="detail-value"><?php echo formatDateTime($evaluation['submitted_at']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">By:</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['employer_contact']); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="card approval-form">
        <div class="card-header">
            <h3 class="card-title"> Review Decision</h3>
            <span class="card-subtitle">Approve or reject this evaluation</span>
        </div>

        <form method="POST" action="" class="decision-form">
            <?php echo csrfField(); ?>

            <div class="decision-options">
                <div class="decision-option">
                    <input type="radio" id="approve" name="status" value="approved" checked>
                    <label for="approve" class="decision-label approve">
                        <span class="decision-icon"></span>
                        <div>
                            <strong>Approve</strong>
                            <span class="decision-desc">This evaluation meets all requirements and is ready for finalization</span>
                        </div>
                    </label>
                </div>

                <div class="decision-option">
                    <input type="radio" id="reject" name="status" value="rejected">
                    <label for="reject" class="decision-label reject">
                        <span class="decision-icon"></span>
                        <div>
                            <strong>Reject</strong>
                            <span class="decision-desc">This evaluation needs revision or does not meet requirements</span>
                        </div>
                    </label>
                </div>
            </div>

            <div class="rejection-reason" id="rejectionReason" style="display: none;">
                <div class="form-group">
                    <label class="form-label" for="reason">
                        Rejection Reason <span class="required">*</span>
                    </label>
                    <textarea id="reason" name="reason" class="form-control" rows="3"
                              placeholder="Please provide a detailed reason for rejecting this evaluation..."></textarea>
                    <div class="form-hint">The employer will be notified and can revise and resubmit this evaluation.</div>
                </div>
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">
                    <span class="btn-icon"></span> Submit Decision
                </button>
                <a href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php" class="btn btn-secondary">
                    Cancel
                </a>
            </div>
        </form>
    </div>
</div>

<style>
    .approve-evaluation-page { max-width: 1000px; margin: 0 auto; }

    .details-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 24px; }
    .details-section { display: flex; flex-direction: column; gap: 6px; }
    .details-section.full-width { grid-column: 1 / -1; }
    .details-section h4 {
        font-size: 14px; font-weight: 600;
        color: var(--secondary-text); text-transform: uppercase;
        letter-spacing: 0.3px; margin: 0 0 8px 0;
        padding-bottom: 6px; border-bottom: 1px solid var(--border-color);
    }

    .detail-row { display: flex; gap: 8px; font-size: 14px; padding: 2px 0; }
    .detail-label { color: var(--secondary-text); font-weight: 500; min-width: 120px; }
    .detail-value { color: var(--primary-text); font-weight: 500; }

    .scores-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px; }
    .score-item {
        display: flex; flex-direction: column; gap: 4px;
        padding: 10px 12px; background: var(--page-bg); border-radius: 8px;
    }
    .score-item.overall {
        background: var(--accent-light);
        border: 1px solid var(--accent-color);
        justify-content: center; align-items: center;
    }
    .score-label {
        font-size: 12px; color: var(--secondary-text);
        font-weight: 500; text-transform: uppercase; letter-spacing: 0.3px;
    }
    .score-value { font-size: 18px; font-weight: 700; color: var(--primary-text); }
    .overall-score { font-size: 24px; color: var(--accent-color); }
    .score-bar { width: 100%; height: 6px; background: var(--border-color); border-radius: 3px; overflow: hidden; }
    .score-fill { height: 100%; background: var(--accent-color); border-radius: 3px; transition: width 0.6s ease; }

    .comments-box {
        padding: 12px 16px; background: var(--page-bg); border-radius: 8px;
        border: 1px solid var(--border-color); font-size: 14px;
        line-height: 1.7; color: var(--primary-text); min-height: 60px;
    }

    .decision-options { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px; }
    .decision-option { position: relative; }
    .decision-option input[type="radio"] { position: absolute; opacity: 0; width: 0; height: 0; }
    .decision-label {
        display: flex; align-items: center; gap: 12px;
        padding: 16px 20px; border: 2px solid var(--border-color);
        border-radius: 12px; cursor: pointer;
        transition: all 0.3s ease; background: var(--card-bg);
    }
    .decision-label:hover { border-color: var(--accent-color); background: var(--page-bg); }
    .decision-option input[type="radio"]:checked + .decision-label {
        border-color: var(--accent-color); background: var(--accent-light);
        box-shadow: 0 0 0 4px rgba(62, 98, 145, 0.1);
    }
    .decision-option input[type="radio"]:checked + .decision-label.approve {
        border-color: var(--success); background: #EDF7F3;
    }
    .decision-option input[type="radio"]:checked + .decision-label.reject {
        border-color: var(--danger); background: #FDF0ED;
    }
    .decision-icon { font-size: 28px; flex-shrink: 0; }
    .decision-label strong { font-size: 16px; color: var(--primary-text); display: block; }
    .decision-desc { font-size: 13px; color: var(--secondary-text); }

    .rejection-reason {
        padding: 16px; background: #FDF0ED; border-radius: 8px;
        border: 1px solid var(--danger); margin-bottom: 16px;
    }
    .rejection-reason .form-label { color: var(--danger); }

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
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 6px 14px; font-size: 12px; }
    .btn-icon { font-size: 16px; }

    .form-group { display: flex; flex-direction: column; gap: 4px; }
    .form-label { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .required { color: var(--danger); }
    .form-control {
        padding: 10px 14px; border: 1px solid var(--border-color);
        border-radius: 8px; font-size: 14px; font-family: inherit;
        transition: all 0.2s ease; background: white;
        color: var(--primary-text); width: 100%;
    }
    .form-control:focus {
        outline: none; border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }
    textarea.form-control { resize: vertical; font-family: inherit; }
    .form-hint { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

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

    @media (max-width: 768px) {
        .details-grid { grid-template-columns: 1fr; gap: 16px; }
        .scores-grid { grid-template-columns: 1fr 1fr; }
        .decision-options { grid-template-columns: 1fr; }
        .decision-label { padding: 12px 16px; }
        .detail-row { flex-direction: column; gap: 2px; }
        .detail-label { min-width: auto; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card { padding: 16px; }
    }
    @media (max-width: 480px) {
        .scores-grid { grid-template-columns: 1fr; }
        .score-item.overall { grid-column: 1; }
        .score-value { font-size: 16px; }
        .overall-score { font-size: 20px; }
        .card { padding: 12px; }
        .card-header { flex-direction: column; align-items: flex-start; }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var approveRadio    = document.getElementById('approve');
    var rejectRadio     = document.getElementById('reject');
    var rejectionReason = document.getElementById('rejectionReason');

    function toggleRejectionReason() {
        rejectionReason.style.display = rejectRadio.checked ? 'block' : 'none';
    }
    approveRadio.addEventListener('change', toggleRejectionReason);
    rejectRadio.addEventListener('change', toggleRejectionReason);

    var form = document.querySelector('.decision-form');
    form.addEventListener('submit', function(e) {
        if (rejectRadio.checked) {
            var reason = document.getElementById('reason');
            if (!reason.value.trim()) {
                e.preventDefault();
                reason.classList.add('error');
                alert('Please provide a reason for rejecting the evaluation.');
            } else {
                reason.classList.remove('error');
            }
        }
    });
});
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>