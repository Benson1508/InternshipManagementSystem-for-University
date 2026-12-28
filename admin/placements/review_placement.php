<?php
// admin/placements/review_placement.php - Approve or reject a placement submission

// Define page title
$pageTitle = 'Review Placement';
$pageSubtitle = 'Approve or reject the internship placement submission';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';

// Get placement ID from URL
$placementId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($placementId <= 0) {
    setFlash('error', 'Invalid placement ID.');
    redirect(BASE_URL . '/admin/placements/list_placements.php');
}

// Get placement details
$placement = dbFetchOne(
    "SELECT p.*,
            s.full_name as student_name,
            s.student_number,
            s.course,
            f.faculty_name
     FROM internship_placements p
     JOIN students s ON p.student_id = s.student_id
     JOIN faculties f ON p.faculty_id = f.faculty_id
     WHERE p.placement_id = ?",
    [$placementId]
);

if (!$placement) {
    setFlash('error', 'Placement not found.');
    redirect(BASE_URL . '/admin/placements/list_placements.php');
}

// Faculty scope check
$facultyScope = getFacultyScope();
if ($facultyScope !== null && $placement['faculty_id'] != $facultyScope) {
    setFlash('error', 'You do not have permission to review this placement.');
    redirect(BASE_URL . '/admin/placements/list_placements.php');
}

// Only pending placements can be reviewed
if ($placement['status'] !== 'pending') {
    setFlash('warning', 'This placement has already been ' . $placement['status'] . '.');
    redirect(BASE_URL . '/admin/placements/view_placement.php?id=' . $placementId);
}

$placementHasScheduledPeriod = !empty($placement['start_date'])
    && !empty($placement['end_date'])
    && !empty($placement['academic_year']);

// Initialize variables
$errors = [];

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $decision = trim($_POST['decision'] ?? '');
        $remarks  = trim($_POST['admin_remarks'] ?? '');

        // Validate decision
        if (!in_array($decision, ['approved', 'rejected'])) {
            $errors[] = 'Please choose to approve or reject the placement.';
        }
        if ($decision === 'approved' && !$placementHasScheduledPeriod) {
            $errors[] = 'This placement cannot be approved until administrators schedule the internship period.';
        }

        // Remarks required for rejections
        if ($decision === 'rejected' && empty($remarks)) {
            $errors[] = 'Please provide a reason when rejecting a placement.';
        }

        // Length guard
        if (strlen($remarks) > 2000) {
            $errors[] = 'Admin remarks cannot exceed 2000 characters.';
        }

        if (empty($errors)) {
            try {
                dbBeginTransaction();

                dbFetchOne(
                    'SELECT student_id FROM students WHERE student_id = ? FOR UPDATE',
                    [$placement['student_id']]
                );
                $lockedPlacement = dbFetchOne(
                    'SELECT status, start_date, end_date, academic_year
                     FROM internship_placements
                     WHERE placement_id = ?
                     FOR UPDATE',
                    [$placementId]
                );
                if (!$lockedPlacement || $lockedPlacement['status'] !== 'pending') {
                    throw new DomainException('This placement has already been reviewed. Refresh the page.');
                }
                if (
                    $decision === 'approved'
                    && (empty($lockedPlacement['start_date']) || empty($lockedPlacement['end_date']) || empty($lockedPlacement['academic_year']))
                ) {
                    throw new DomainException('This placement cannot be approved until administrators schedule the internship period.');
                }

                $result = dbUpdate(
                    'internship_placements',
                    [
                        'status'        => $decision,
                        'admin_remarks' => $remarks ?: null,
                        'reviewed_by'   => $_SESSION['user_id'],
                        'reviewed_at'   => date('Y-m-d H:i:s')
                    ],
                    'placement_id = ? AND status = ?',
                    [$placementId, 'pending']
                );

                if ($result === false || $result === 0) {
                    throw new Exception('Failed to update placement (it may have already been reviewed).');
                }

                // Audit log
                logAction(
                    $_SESSION['user_id'],
                    $decision === 'approved' ? 'approved_placement' : 'rejected_placement',
                    'placement',
                    $placementId,
                    "Placement for {$placement['student_name']} ({$placement['student_number']}) " 
                    . ($decision === 'approved' ? 'approved' : 'rejected')
                    . ($remarks ? " - Reason: {$remarks}" : "")
                );

                dbCommit();

                // Notify the student
                notifyPlacementReviewed(
                    $placementId,
                    $placement['student_id'],
                    $decision,
                    $decision === 'rejected' ? $remarks : null
                );

                setFlash(
                    'success',
                    'Placement ' . $decision . ' successfully. The student has been notified.'
                );

                redirect(BASE_URL . '/admin/placements/view_placement.php?id=' . $placementId);

            } catch (DomainException $e) {
                dbRollback();
                $errors[] = $e->getMessage();
            } catch (Exception $e) {
                dbRollback();
                $errors[] = 'An error occurred: ' . $e->getMessage();
                error_log('Placement review error: ' . $e->getMessage());
            }
        }
    }
}

// Include header
require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- REVIEW PLACEMENT -->
<!-- ============================================ -->

<div class="review-placement-page">

    <!-- Action bar -->
    <div class="action-bar">
        <a href="<?php echo BASE_URL; ?>/admin/placements/view_placement.php?id=<?php echo $placementId; ?>"
           class="btn btn-secondary">
            ← Back to Details
        </a>
    </div>

    <!-- Error messages -->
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

    <!-- Summary card -->
    <div class="card summary-card">
        <div class="card-header">
            <h3 class="card-title"> Placement Summary</h3>
            <span class="status-badge pending">Pending Review</span>
        </div>
        <div class="card-body">
            <div class="summary-grid">
                <div class="summary-item">
                    <span class="summary-label">Student</span>
                    <span class="summary-value">
                        <?php echo htmlspecialchars($placement['student_name']); ?>
                        (<?php echo htmlspecialchars($placement['student_number']); ?>)
                    </span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Course</span>
                    <span class="summary-value"><?php echo htmlspecialchars($placement['course']); ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Faculty</span>
                    <span class="summary-value"><?php echo htmlspecialchars($placement['faculty_name']); ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Company</span>
                    <span class="summary-value"><?php echo htmlspecialchars($placement['company_name']); ?></span>
                </div>
                <?php if (!empty($placement['supervisor_name'])): ?>
                    <div class="summary-item">
                        <span class="summary-label">Supervisor</span>
                        <span class="summary-value"><?php echo htmlspecialchars($placement['supervisor_name']); ?></span>
                    </div>
                <?php endif; ?>
                <div class="summary-item">
                    <span class="summary-label">Period</span>
                    <span class="summary-value">
                        <?php if ($placementHasScheduledPeriod): ?>
                            <?php echo formatDate($placement['start_date'], 'd M Y'); ?>
                            → <?php echo formatDate($placement['end_date'], 'd M Y'); ?>
                        <?php else: ?>
                            Awaiting admin schedule
                        <?php endif; ?>
                    </span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Academic Year</span>
                    <span class="summary-value"><?php echo !empty($placement['academic_year']) ? htmlspecialchars($placement['academic_year']) : 'Pending schedule'; ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Acceptance Letter</span>
                    <span class="summary-value">
                        <a href="<?php echo BASE_URL; ?>/public/uploads/placements/<?php echo htmlspecialchars($placement['acceptance_letter']); ?>"
                           target="_blank" class="inline-link">
                             View
                        </a>
                    </span>
                </div>
            </div>
        </div>
    </div>

    <!-- Review form -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Decision</h3>
            <span class="card-subtitle">Approve or reject this placement</span>
        </div>
        <div class="card-body">
            <?php if (!$placementHasScheduledPeriod): ?>
                <div class="alert alert-warning">
                    Approval will be available after administrators schedule the internship period. You can still reject the submission if needed.
                </div>
            <?php endif; ?>
            <form method="POST" action="" class="review-form" id="reviewForm">
                <?php echo csrfField(); ?>

                <!-- Decision options -->
                <div class="decision-options">
                    <label class="decision-option approve-option">
                        <input type="radio"
                               name="decision"
                               value="approved"
                               id="decision_approve"
                               <?php echo !$placementHasScheduledPeriod ? 'disabled' : ''; ?>
                               onchange="updateRemarksUI()">
                        <div class="decision-content">
                            <span class="decision-icon"></span>
                            <div>
                                <div class="decision-title">Approve</div>
                                <div class="decision-desc">The placement meets requirements and is approved.</div>
                            </div>
                        </div>
                    </label>

                    <label class="decision-option reject-option">
                        <input type="radio"
                               name="decision"
                               value="rejected"
                               id="decision_reject"
                               onchange="updateRemarksUI()">
                        <div class="decision-content">
                            <span class="decision-icon"></span>
                            <div>
                                <div class="decision-title">Reject</div>
                                <div class="decision-desc">The placement doesn't meet requirements. A reason is required.</div>
                            </div>
                        </div>
                    </label>
                </div>

                <!-- Admin remarks -->
                <div class="form-group">
                    <label class="form-label" for="admin_remarks">
                        Admin Remarks
                        <span class="required" id="remarksRequired" style="display:none;">*</span>
                    </label>
                    <textarea id="admin_remarks"
                              name="admin_remarks"
                              class="form-control"
                              rows="5"
                              maxlength="2000"
                              placeholder="Optional when approving. Required when rejecting — explain why."><?php echo htmlspecialchars($_POST['admin_remarks'] ?? ''); ?></textarea>
                    <div class="form-hint">
                        This message is visible to the student on their My Placements page.
                        Max 2000 characters.
                    </div>
                </div>

                <!-- Actions -->
                <div class="form-actions">
                    <button type="submit" class="btn btn-primary" id="submitBtn" disabled>
                        <span class="btn-icon"></span> Submit Decision
                    </button>
                    <a href="<?php echo BASE_URL; ?>/admin/placements/view_placement.php?id=<?php echo $placementId; ?>"
                       class="btn btn-secondary">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>

    <!-- Info card -->
    <div class="info-card">
        <div class="info-icon"></div>
        <div class="info-content">
            <h4>What happens when you submit?</h4>
            <ul>
                <li>The placement status is updated to <strong>Approved</strong> or <strong>Rejected</strong>.</li>
                <li>The student is notified automatically (dashboard bell + email).</li>
                <li>An audit entry is written to <code>audit_logs</code> with your user ID.</li>
                <li>The decision is recorded permanently — it cannot be undone from this page.</li>
                <li>A rejected student can submit a corrected version.</li>
            </ul>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    .review-placement-page { max-width: 900px; margin: 0 auto; }

    .action-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
        flex-wrap: wrap;
        gap: 10px;
    }

    /* Cards */
    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }

    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 20px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        gap: 8px;
        flex-wrap: wrap;
    }

    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 13px; color: var(--secondary-text); }

    .card-body { padding: 20px 24px; }

    /* Summary grid */
    .summary-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px 24px;
    }

    .summary-item {
        display: flex;
        justify-content: space-between;
        gap: 10px;
        padding: 6px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }

    .summary-item:last-child,
    .summary-item:nth-last-child(2) {
        border-bottom: none;
    }

    .summary-label {
        color: var(--secondary-text);
        font-weight: 500;
        flex-shrink: 0;
    }

    .summary-value {
        color: var(--primary-text);
        font-weight: 500;
        text-align: right;
    }

    .inline-link {
        color: var(--accent-color);
        text-decoration: none;
    }

    .inline-link:hover { text-decoration: underline; }

    /* Status badge */
    .status-badge {
        display: inline-block;
        padding: 3px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: capitalize;
    }

    .status-badge.pending  { background: #FDF7EB; color: #8A6D2A; }

    /* Decision options */
    .decision-options {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        margin-bottom: 20px;
    }

    .decision-option {
        display: block;
        cursor: pointer;
        border: 2px solid var(--border-color);
        border-radius: 12px;
        padding: 16px 20px;
        transition: all 0.2s ease;
        background: var(--card-bg);
        position: relative;
    }

    .decision-option:hover {
        border-color: var(--accent-color);
        background: var(--page-bg);
    }

    .decision-option input[type="radio"] {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    .decision-content {
        display: flex;
        gap: 14px;
        align-items: center;
    }

    .decision-icon { font-size: 28px; flex-shrink: 0; }

    .decision-title {
        font-size: 15px;
        font-weight: 700;
        color: var(--primary-text);
        margin-bottom: 2px;
    }

    .decision-desc {
        font-size: 13px;
        color: var(--secondary-text);
        line-height: 1.4;
    }

    /* Selected states */
    .approve-option:has(input:checked) {
        border-color: var(--success);
        background: #EDF7F3;
    }

    .reject-option:has(input:checked) {
        border-color: var(--danger);
        background: #FDF0ED;
    }

    /* Fallback for browsers without :has */
    .decision-option.selected-approve {
        border-color: var(--success);
        background: #EDF7F3;
    }

    .decision-option.selected-reject {
        border-color: var(--danger);
        background: #FDF0ED;
    }

    /* Form group */
    .form-group { margin-bottom: 16px; }

    .form-label {
        display: block;
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
        margin-bottom: 6px;
    }

    .required { color: var(--danger); }

    .form-control {
        width: 100%;
        padding: 10px 14px;
        border: 1px solid var(--border-color);
        border-radius: 8px;
        font-size: 14px;
        font-family: inherit;
        background: white;
        color: var(--primary-text);
        transition: all 0.2s ease;
        resize: vertical;
    }

    .form-control:focus {
        outline: none;
        border-color: var(--accent-color);
        box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
    }

    .form-hint {
        font-size: 12px;
        color: var(--secondary-text);
        margin-top: 6px;
    }

    /* Actions */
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

    .btn-primary { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover:not(:disabled) { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-primary:disabled { opacity: 0.5; cursor: not-allowed; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-icon { font-size: 16px; }

    /* Alert */
    .alert {
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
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

    .alert-icon { font-size: 24px; flex-shrink: 0; }

    .alert-content ul {
        margin: 6px 0 0 20px;
        padding: 0;
    }

    /* Info card */
    .info-card {
        display: flex;
        gap: 14px;
        align-items: flex-start;
        background: #EBF2FA;
        border-radius: 12px;
        padding: 16px 20px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }

    .info-icon { font-size: 24px; flex-shrink: 0; }

    .info-content h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 8px 0;
    }

    .info-content ul {
        margin: 0;
        padding: 0 0 0 20px;
        font-size: 14px;
        color: var(--secondary-text);
    }

    .info-content ul li { margin-bottom: 4px; }

    .info-content code {
        background: rgba(255,255,255,0.6);
        padding: 1px 6px;
        border-radius: 3px;
        font-size: 12px;
        color: var(--accent-color);
    }

    /* Responsive */
    @media (max-width: 768px) {
        .summary-grid { grid-template-columns: 1fr; }
        .decision-options { grid-template-columns: 1fr; }
        .summary-item { flex-direction: column; align-items: flex-start; gap: 2px; }
        .summary-value { text-align: left; }
        .form-actions { flex-direction: column; }
        .form-actions .btn { width: 100%; justify-content: center; }
        .card-body { padding: 16px; }
        .alert-content { flex-direction: column; }
        .info-card { flex-direction: column; }
    }

    @media (max-width: 480px) {
        .card-body { padding: 12px 14px; }
        .decision-option { padding: 14px 16px; }
        .decision-icon { font-size: 24px; }
        .form-control { font-size: 13px; padding: 8px 12px; }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function updateRemarksUI() {
    var approveRadio = document.getElementById('decision_approve');
    var rejectRadio  = document.getElementById('decision_reject');
    var remarksField = document.getElementById('admin_remarks');
    var requiredMark = document.getElementById('remarksRequired');
    var submitBtn    = document.getElementById('submitBtn');

    // Remove previous selected-state classes
    document.querySelectorAll('.decision-option').forEach(function(el) {
        el.classList.remove('selected-approve', 'selected-reject');
    });

    if (approveRadio.checked) {
        approveRadio.closest('.decision-option').classList.add('selected-approve');
        requiredMark.style.display = 'none';
        remarksField.placeholder = 'Optional when approving. Explain anything the student should know.';
        submitBtn.disabled = false;
    } else if (rejectRadio.checked) {
        rejectRadio.closest('.decision-option').classList.add('selected-reject');
        requiredMark.style.display = 'inline';
        remarksField.placeholder = 'Required when rejecting — explain why this placement cannot be approved.';
        submitBtn.disabled = false;
    } else {
        requiredMark.style.display = 'none';
        submitBtn.disabled = true;
    }
}

// Initial state on page load
document.addEventListener('DOMContentLoaded', function() {
    updateRemarksUI();

    // Prevent accidental double-submit
    var form = document.getElementById('reviewForm');
    if (form) {
        form.addEventListener('submit', function() {
            var btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.innerHTML = 'Submitting...';
        });
    }
});
</script>

<?php
require_once dirname(__DIR__, 2) . '/includes/footer.php';
?>