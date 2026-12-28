<?php
// admin/supervisors/view_assignment.php
// Detail view for a single supervisor assignment.
// Faculty admins can only open assignments for students in their faculty.

$pageTitle = 'View Assignment';
$pageSubtitle = 'Assignment details and supervision progress';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';
require_once dirname(__DIR__, 2) . '/includes/supervision_automation.php';

// ============================================
// Load the assignment
// ============================================
$assignmentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($assignmentId <= 0) {
    setFlash('error', 'Invalid assignment.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

$assignment = dbFetchOne(
    "SELECT sa.*,
            us.supervisor_id, us.user_id AS supervisor_user_id,
            us.full_name AS supervisor_name, us.title AS supervisor_title,
            us.email AS supervisor_email, us.phone AS supervisor_phone,
            us.department AS supervisor_department,
            us.staff_id AS supervisor_staff_id,
            f_sup.faculty_name AS supervisor_faculty,
            i.internship_id, i.title AS internship_title,
            i.description AS internship_description,
            i.start_date AS internship_start, i.end_date AS internship_end,
            i.location AS internship_location,
            i.academic_year,
            i.status AS internship_status,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.registration_number, s.course, s.phone AS student_phone,
            s.email AS student_email,
            f_stu.faculty_id, f_stu.faculty_name AS student_faculty,
            e.employer_id, e.company_name, e.industry, e.contact_name,
            e.contact_email, e.contact_phone,
            admin_user.email AS assigned_by_email, admin_user.full_name AS assigned_by_name
     FROM supervisor_assignments sa
     JOIN university_supervisors us ON sa.supervisor_id = us.supervisor_id
     LEFT JOIN faculties f_sup      ON us.faculty_id = f_sup.faculty_id
     JOIN internships i             ON sa.internship_id = i.internship_id
     JOIN students s                ON i.student_id    = s.student_id
     LEFT JOIN faculties f_stu      ON s.faculty_id    = f_stu.faculty_id
     JOIN employers e               ON i.employer_id   = e.employer_id
     LEFT JOIN users admin_user     ON sa.assigned_by  = admin_user.user_id
     WHERE sa.assignment_id = ?",
    [$assignmentId]
);

if (!$assignment) {
    setFlash('error', 'Assignment not found.');
    redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
    exit;
}

// ============================================
// Faculty scoping — a faculty admin can only view assignments
// where the student is in their faculty.
// ============================================
$facultyScope = getFacultyScope();
if ($facultyScope !== null) {
    if ((int)$assignment['faculty_id'] !== (int)$facultyScope) {
        setFlash('error', 'You do not have permission to view this assignment.');
        redirect(BASE_URL . '/admin/supervisors/list_assignments.php');
        exit;
    }
}

// ============================================
// Load periods
// ============================================
$periods = dbFetchAll(
    "SELECT * FROM supervision_periods
     WHERE assignment_id = ?
     ORDER BY period_number ASC",
    [$assignmentId]
);

// ============================================
// Load audit trail (log for this assignment)
// ============================================
$logs = [];
try {
    $logs = dbFetchAll(
        "SELECT sl.*, u.email AS actor_email, u.role AS actor_role
         FROM supervision_log sl
         LEFT JOIN users u ON sl.actor_id = u.user_id
         WHERE sl.assignment_id = ?
         ORDER BY sl.created_at DESC
         LIMIT 25",
        [$assignmentId]
    );
} catch (Throwable $e) {
    // supervision_log table may not exist in some deployments — fail soft.
    error_log('supervision_log query failed: ' . $e->getMessage());
    $logs = [];
}

// ============================================
// Summary stats
// ============================================
$totalPeriods   = count($periods);
$donePeriods    = 0;
$pendingPeriods = 0;
foreach ($periods as $p) {
    if ($p['status'] === 'done')  $donePeriods++;
    else                          $pendingPeriods++;
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="view-assignment-page">

    <!-- Back + actions -->
    <div class="top-bar">
        <a href="<?php echo BASE_URL; ?>/<?php echo (isMainAdmin() || isFacultyAdmin()) ? 'admin/supervisors/list_assignments.php' : 'supervisor/dashboard.php'; ?>"
           class="back-link">← Back to Assignments</a>

        <div class="top-actions">
            <?php if (isMainAdmin() || isFacultyAdmin()): ?>
                <a href="<?php echo BASE_URL; ?>/admin/supervisors/assign_supervisor.php?assignment_id=<?php echo $assignmentId; ?>"
                   class="btn btn-secondary"> Edit Assignment</a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Header summary -->
    <div class="page-header">
        <div class="page-header-main">
            <h1><?php echo htmlspecialchars($assignment['student_name']); ?></h1>
            <p class="header-sub">
                <?php echo htmlspecialchars($assignment['student_number']); ?>
                <?php if (!empty($assignment['course'])): ?>
                    · <?php echo htmlspecialchars($assignment['course']); ?>
                <?php endif; ?>
                <?php if (!empty($assignment['student_faculty'])): ?>
                    · <?php echo htmlspecialchars($assignment['student_faculty']); ?>
                <?php endif; ?>
            </p>
        </div>

        <div class="header-badges">
            <?php
            $statusLabels = [
                'active'    => [' Active',    'badge-active'],
                'completed' => [' Completed', 'badge-completed'],
                'cancelled' => [' Cancelled', 'badge-cancelled'],
            ];
            $badge = $statusLabels[$assignment['status']] ?? [ucfirst($assignment['status']), 'badge-active'];
            ?>
            <span class="status-badge <?php echo $badge[1]; ?>">
                <?php echo $badge[0]; ?>
            </span>
        </div>
    </div>

    <!-- Progress strip -->
    <div class="progress-strip">
        <div class="progress-block">
            <div class="progress-number"><?php echo $totalPeriods; ?></div>
            <div class="progress-label">Total periods</div>
        </div>
        <div class="progress-block done">
            <div class="progress-number"><?php echo $donePeriods; ?></div>
            <div class="progress-label">Confirmed</div>
        </div>
        <div class="progress-block pending">
            <div class="progress-number"><?php echo $pendingPeriods; ?></div>
            <div class="progress-label">Pending</div>
        </div>
        <div class="progress-block">
            <div class="progress-number">
                <?php echo formatDate($assignment['assigned_at'], 'd M Y'); ?>
            </div>
            <div class="progress-label">Assigned on</div>
        </div>
    </div>

    <!-- Two-column: details -->
    <div class="detail-grid">

        <!-- Student -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Student</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Full Name</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['student_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Student Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['student_number']); ?></span>
                </div>
                <?php if (!empty($assignment['registration_number'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Registration No.</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['registration_number']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($assignment['course'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Course</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['course']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($assignment['student_faculty'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['student_faculty']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($assignment['student_email'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($assignment['student_email']); ?>">
                            <?php echo htmlspecialchars($assignment['student_email']); ?>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($assignment['student_phone'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['student_phone']); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Supervisor -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">‍ University Supervisor</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Name</span>
                    <span class="detail-value">
                        <strong><?php echo htmlspecialchars(trim(($assignment['supervisor_title'] ?? '') . ' ' . $assignment['supervisor_name'])); ?></strong>
                    </span>
                </div>
                <?php if (!empty($assignment['supervisor_department'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Department</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['supervisor_department']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($assignment['supervisor_faculty'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['supervisor_faculty']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($assignment['supervisor_staff_id'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Staff ID</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['supervisor_staff_id']); ?></span>
                </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($assignment['supervisor_email']); ?>">
                            <?php echo htmlspecialchars($assignment['supervisor_email']); ?>
                        </a>
                    </span>
                </div>
                <?php if (!empty($assignment['supervisor_phone'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['supervisor_phone']); ?></span>
                </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Supervisor Profile</span>
                    <span class="detail-value">
                        <a href="<?php echo BASE_URL; ?>/admin/supervisors/edit_supervisor.php?id=<?php echo (int)$assignment['supervisor_id']; ?>">
                            View / Edit →
                        </a>
                    </span>
                </div>
            </div>
        </div>

        <!-- Internship -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Internship</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Title</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['internship_title']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Company</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['company_name']); ?></span>
                </div>
                <?php if (!empty($assignment['industry'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Industry</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['industry']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($assignment['internship_location'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Location</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['internship_location']); ?></span>
                </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Dates</span>
                    <span class="detail-value">
                        <?php echo formatDate($assignment['internship_start'], 'd M Y'); ?>
                        –
                        <?php echo formatDate($assignment['internship_end'], 'd M Y'); ?>
                    </span>
                </div>
                <?php if (!empty($assignment['academic_year'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Academic Year</span>
                    <span class="detail-value"><?php echo htmlspecialchars($assignment['academic_year']); ?></span>
                </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Internship Status</span>
                    <span class="detail-value">
                        <?php echo ucfirst(str_replace('_', ' ', $assignment['internship_status'])); ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Assignment meta -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Assignment</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Assigned By</span>
                    <span class="detail-value">
                        <?php
                        if (!empty($assignment['assigned_by_name'])) {
                            echo htmlspecialchars($assignment['assigned_by_name']);
                        } elseif (!empty($assignment['assigned_by_email'])) {
                            echo htmlspecialchars($assignment['assigned_by_email']);
                        } else {
                            echo '<span class="text-muted">—</span>';
                        }
                        ?>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Assigned On</span>
                    <span class="detail-value"><?php echo formatDate($assignment['assigned_at'], 'd M Y H:i'); ?></span>
                </div>
                <?php if (!empty($assignment['notes'])): ?>
                <div class="notes-box">
                    <div class="notes-label">Notes</div>
                    <div class="notes-text"><?php echo nl2br(htmlspecialchars($assignment['notes'])); ?></div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Supervision periods -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Supervision Periods</h3>
            <span class="card-subtitle">
                <?php echo $donePeriods; ?> of <?php echo $totalPeriods; ?> confirmed
            </span>
        </div>
        <div class="card-body">

            <?php if (empty($periods)): ?>
                <div class="empty-message">
                    <p>No supervision periods on record for this assignment.</p>
                </div>
            <?php else: ?>
                <?php foreach ($periods as $p):
                    $isDone = ($p['status'] === 'done');
                    $isInactive = ($p['status'] === 'inactive');
                    $isExpired = !$isDone && ($isInactive || isSupervisionPeriodExpired($p['expected_end_date'] ?? null));
                    $extensionMinDate = max(
                        date('Y-m-d'),
                        date('Y-m-d', strtotime($p['expected_end_date'] . ' +1 day'))
                    );
                ?>
                    <div class="period-row <?php echo $isDone ? 'period-done' : ($isExpired ? 'period-expired' : 'period-pending'); ?>">
                        <div class="period-main">
                            <div class="period-heading">
                                <span class="period-num"><?php echo (int)$p['period_number']; ?></span>
                                <span class="period-label">
                                    <?php echo htmlspecialchars($p['period_label']); ?>
                                </span>
                                <span class="period-badge <?php echo $isDone ? 'badge-done' : ($isExpired ? 'badge-expired' : 'badge-pending'); ?>">
                                    <?php echo $isDone ? 'Done' : ($isInactive ? 'Inactive — admin extension required' : ($isExpired ? 'Expired — unconfirmed' : 'Pending')); ?>
                                </span>
                            </div>
                            <div class="period-dates">
                                <span> <?php echo formatDate($p['start_date'], 'd M Y'); ?></span>
                                <span class="dates-sep">→</span>
                                <span><?php echo formatDate($p['expected_end_date'], 'd M Y'); ?></span>
                            </div>
                            <?php if ($isDone): ?>
                                <div class="period-completion">
                                    Confirmed on
                                    <strong><?php echo formatDate($p['completed_at'], 'd M Y H:i'); ?></strong>
                                </div>
                                <?php if (!empty($p['supervisor_comment'])): ?>
                                    <div class="supervisor-comment">
                                        <div class="comment-label">Supervisor's comment</div>
                                        <div class="comment-text">
                                            <?php echo nl2br(htmlspecialchars($p['supervisor_comment'])); ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>

                        <div class="period-actions">
                            <?php if ($isDone && isMainAdmin()): ?>
                                <form method="POST"
                                      action="<?php echo BASE_URL; ?>/admin/supervisors/reopen_period.php"
                                      onsubmit="return confirm('Reopen this supervision period? The confirmation will be cleared and the supervisor will be notified.');">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="period_id" value="<?php echo (int)$p['period_id']; ?>">
                                    <input type="hidden" name="assignment_id" value="<?php echo $assignmentId; ?>">
                                    <button type="submit" class="btn btn-warning btn-sm">
                                        Reopen
                                    </button>
                                </form>
                            <?php elseif ($isExpired && (isMainAdmin() || isFacultyAdmin())): ?>
                                <form method="POST"
                                      action="<?php echo BASE_URL; ?>/admin/supervisors/extend_single_period.php"
                                      onsubmit="return confirm('Extend this expired supervision period?');">
                                    <?php echo csrfField(); ?>
                                    <input type="hidden" name="period_id" value="<?php echo (int)$p['period_id']; ?>">
                                    <input type="hidden" name="assignment_id" value="<?php echo $assignmentId; ?>">
                                    <label for="extend-period-<?php echo (int)$p['period_id']; ?>">Extend until</label>
                                    <input id="extend-period-<?php echo (int)$p['period_id']; ?>"
                                           name="new_end_date" type="date" class="form-control"
                                           min="<?php echo htmlspecialchars($extensionMinDate); ?>" required>
                                    <button type="submit" class="btn btn-warning btn-sm">Extend Period</button>
                                </form>
                            <?php elseif (!$isDone): ?>
                                <span class="waiting-label">
                                    <?php echo $isExpired ? 'Expired — admin extension required' : 'Waiting on supervisor'; ?>
                                </span>
                            <?php else: ?>
                                <span class="waiting-label">Confirmed</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Audit trail -->
    <?php if (!empty($logs)): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Recent Activity</h3>
            <span class="card-subtitle">Last <?php echo count($logs); ?> actions</span>
        </div>
        <div class="card-body">
            <div class="activity-list">
                <?php foreach ($logs as $log):
                    $actionText = str_replace('_', ' ', $log['action']);
                    $actorText = $log['actor_email'] ?? 'System';
                ?>
                    <div class="activity-item">
                        <div class="activity-icon">
                            <?php
                            switch ($log['action']) {
                                case 'confirmed': echo ''; break;
                                case 'reopened':  echo ''; break;
                                case 'assigned':  echo ''; break;
                                default:          echo '•';
                            }
                            ?>
                        </div>
                        <div class="activity-body">
                            <div class="activity-message">
                                <strong><?php echo htmlspecialchars($actorText); ?></strong>
                                <?php echo htmlspecialchars($actionText); ?>
                            </div>
                            <?php if (!empty($log['note'])): ?>
                                <div class="activity-note">
                                    <?php echo htmlspecialchars($log['note']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="activity-time">
                            <?php echo formatDate($log['created_at'], 'd M Y H:i'); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<style>
    .view-assignment-page { max-width: 1200px; margin: 0 auto; }

    .top-bar {
        display: flex; justify-content: space-between;
        align-items: center; margin-bottom: 18px; flex-wrap: wrap; gap: 12px;
    }
    .back-link {
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }
    .top-actions { display: flex; gap: 8px; }

    /* Page header */
    .page-header {
        display: flex; justify-content: space-between;
        align-items: flex-start; gap: 16px;
        margin-bottom: 20px; flex-wrap: wrap;
    }
    .page-header-main h1 {
        font-size: 24px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 6px 0;
    }
    .header-sub {
        font-size: 14px; color: var(--secondary-text);
        margin: 0;
    }
    .header-badges { display: flex; gap: 8px; align-items: center; }

    /* Progress strip */
    .progress-strip {
        display: flex;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        margin-bottom: 20px;
        overflow: hidden;
        flex-wrap: wrap;
    }
    .progress-block {
        flex: 1 1 0; min-width: 130px;
        padding: 16px 18px;
        border-right: 1px solid var(--border-color);
        text-align: left;
    }
    .progress-block:last-child { border-right: none; }
    .progress-block.done    { background: #F1F8F4; }
    .progress-block.pending { background: #FDF9EF; }
    .progress-number {
        font-size: 22px; font-weight: 700;
        color: var(--primary-text); line-height: 1.2;
    }
    .progress-block.done .progress-number    { color: #2D6B56; }
    .progress-block.pending .progress-number { color: #8A6D2A; }
    .progress-label {
        font-size: 12px; color: var(--secondary-text);
        margin-top: 4px; text-transform: uppercase;
        letter-spacing: 0.3px;
    }

    /* Detail grid */
    .detail-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 18px;
        margin-bottom: 20px;
    }

    /* Card */
    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }
    .card-header {
        padding: 14px 22px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        display: flex; justify-content: space-between;
        align-items: center; flex-wrap: wrap; gap: 8px;
    }
    .card-title {
        font-size: 15px; font-weight: 600;
        color: var(--primary-text); margin: 0;
    }
    .card-subtitle {
        font-size: 12.5px; color: var(--secondary-text);
    }
    .card-body { padding: 16px 22px; }

    /* Detail rows */
    .detail-row {
        display: flex; justify-content: space-between;
        gap: 12px; padding: 8px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label {
        color: var(--secondary-text); font-weight: 500;
        flex-shrink: 0;
    }
    .detail-value {
        color: var(--primary-text); font-weight: 500;
        text-align: right; word-break: break-word;
    }
    .detail-value a {
        color: var(--accent-color); text-decoration: none;
    }
    .detail-value a:hover { text-decoration: underline; }
    .text-muted { color: var(--secondary-text); }

    .notes-box {
        margin-top: 12px;
        padding: 12px 14px;
        background: var(--page-bg);
        border-radius: 8px;
    }
    .notes-label {
        font-size: 11px; font-weight: 700;
        color: var(--secondary-text); text-transform: uppercase;
        letter-spacing: 0.4px; margin-bottom: 4px;
    }
    .notes-text { font-size: 14px; color: var(--primary-text); line-height: 1.6; }

    /* Status badges */
    .status-badge {
        display: inline-block;
        padding: 5px 14px; border-radius: 50px;
        font-size: 12px; font-weight: 700;
        letter-spacing: 0.3px;
    }
    .badge-active    { background: #EDF7F3; color: #2D6B56; }
    .badge-completed { background: #E8F1FA; color: #2A4A6F; }
    .badge-cancelled { background: #F0F1F3; color: #5A6472; }

    /* Periods */
    .period-row {
        display: flex; justify-content: space-between;
        align-items: flex-start; gap: 16px;
        padding: 16px 18px;
        background: var(--page-bg);
        border-radius: 10px;
        margin-bottom: 12px;
        border-left: 4px solid #E4B75B;
        flex-wrap: wrap;
    }
    .period-row:last-child { margin-bottom: 0; }
    .period-row.period-done    { border-left-color: #7FB69E; background: #F6FBF9; }
    .period-row.period-pending { border-left-color: #E4B75B; }
    .period-row.period-expired { border-left-color: #D08770; background: #FDF5F4; }

    .period-main { flex: 1; min-width: 240px; }
    .period-heading {
        display: flex; align-items: center; gap: 10px;
        flex-wrap: wrap; margin-bottom: 8px;
    }
    .period-num {
        width: 26px; height: 26px; border-radius: 50%;
        background: var(--accent-color); color: white;
        display: inline-flex; align-items: center; justify-content: center;
        font-size: 13px; font-weight: 700; flex-shrink: 0;
    }
    .period-label {
        font-size: 15px; font-weight: 700;
        color: var(--primary-text);
    }
    .period-badge {
        padding: 2px 10px; border-radius: 50px;
        font-size: 11.5px; font-weight: 700;
    }
    .badge-done    { background: #EDF7F3; color: #2D6B56; }
    .badge-pending { background: #FDF7EB; color: #8A6D2A; }
    .badge-expired { background: #FCEDEC; color: #9B3D34; }

    .period-dates {
        display: flex; align-items: center; gap: 8px;
        font-size: 13px; color: var(--secondary-text);
        margin-bottom: 6px;
    }
    .dates-sep { color: var(--secondary-text); }

    .period-completion {
        font-size: 13px; color: var(--secondary-text);
        margin-top: 6px;
    }
    .period-completion strong { color: var(--primary-text); }

    .supervisor-comment {
        margin-top: 12px;
        padding: 12px 14px;
        background: rgba(255,255,255,0.7);
        border-left: 3px solid #7FB69E;
        border-radius: 6px;
    }
    .comment-label {
        font-size: 11px; font-weight: 700;
        color: #2D6B56; text-transform: uppercase;
        letter-spacing: 0.4px; margin-bottom: 4px;
    }
    .comment-text {
        font-size: 14px; color: var(--primary-text);
        line-height: 1.6;
    }

    .period-actions { display: flex; align-items: center; gap: 8px; }
    .waiting-label {
        font-size: 12px; color: var(--secondary-text);
        font-style: italic;
    }

    /* Activity */
    .activity-list { display: flex; flex-direction: column; gap: 4px; }
    .activity-item {
        display: flex; gap: 12px; align-items: flex-start;
        padding: 10px 12px; border-radius: 6px;
        transition: background 0.15s ease;
    }
    .activity-item:hover { background: var(--page-bg); }
    .activity-icon { font-size: 16px; flex-shrink: 0; line-height: 1.5; }
    .activity-body { flex: 1; min-width: 0; }
    .activity-message {
        font-size: 13.5px; color: var(--primary-text);
        word-break: break-word;
    }
    .activity-message strong { color: var(--accent-color); }
    .activity-note {
        font-size: 13px; color: var(--secondary-text);
        margin-top: 4px; font-style: italic;
    }
    .activity-time {
        font-size: 12px; color: var(--secondary-text);
        flex-shrink: 0; white-space: nowrap;
    }

    .empty-message {
        text-align: center; padding: 20px;
        color: var(--secondary-text); font-size: 14px;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 9px 18px; border-radius: 8px;
        font-size: 13.5px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-warning   { background: #E4B75B; color: #4A3C15; border-color: #E4B75B; }
    .btn-warning:hover { background: #D4A94A; border-color: #D4A94A; }
    .btn-sm { padding: 6px 12px; font-size: 12.5px; }

    @media (max-width: 900px) {
        .detail-grid { grid-template-columns: 1fr; }
        .progress-strip { flex-wrap: wrap; }
        .progress-block { min-width: 50%; border-bottom: 1px solid var(--border-color); }
    }

    @media (max-width: 640px) {
        .view-assignment-page { padding: 0 12px; }
        .card-body { padding: 14px 16px; }
        .card-header { padding: 12px 16px; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .period-row { flex-direction: column; align-items: stretch; }
        .period-actions { width: 100%; }
        .period-actions .btn,
        .period-actions form { width: 100%; }
        .period-actions .btn { justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>