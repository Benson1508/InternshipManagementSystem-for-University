<?php
// supervisor/view_student.php
// Read-only detail view for a single student this supervisor is supervising.
// Opened from the "View details →" link on supervisor/dashboard.php cards.

$pageTitle = 'Student Details';
$pageSubtitle = 'Internship and supervision details';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/supervision_automation.php';

// ============================================
// Load this supervisor
// ============================================
$supervisor = dbFetchOne(
    "SELECT supervisor_id, full_name, title, department
     FROM university_supervisors
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$supervisor) {
    setFlash('error', 'Supervisor profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$supervisorId = (int)$supervisor['supervisor_id'];

// ============================================
// Load the internship — only if this supervisor is assigned to it
// ============================================
$internshipId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($internshipId <= 0) {
    setFlash('error', 'Invalid student reference.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$data = dbFetchOne(
    "SELECT
        i.internship_id, i.title AS internship_title,
        i.description AS internship_description,
        i.start_date AS internship_start, i.end_date AS internship_end,
        i.location AS internship_location,
        i.academic_year,
        i.status AS internship_status,
        i.supervisor_name AS workplace_supervisor_name,
        i.supervisor_email AS workplace_supervisor_email,
        i.created_at AS internship_created_at,

        s.student_id, s.full_name AS student_name,
        s.student_number, s.registration_number,
        s.course, s.phone AS student_phone, s.email AS student_email,
        s.resume_path,

        f.faculty_id, f.faculty_name,

        e.employer_id, e.company_name, e.industry,
        e.contact_name, e.contact_email, e.contact_phone,
        e.website AS company_website, e.address AS company_address,

        sa.assignment_id, sa.status AS assignment_status,
        sa.assigned_at, sa.notes AS assignment_notes
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     LEFT JOIN faculties f ON s.faculty_id = f.faculty_id
     JOIN employers e ON i.employer_id = e.employer_id
     JOIN supervisor_assignments sa
          ON sa.internship_id = i.internship_id
         AND sa.supervisor_id = ?
     WHERE i.internship_id = ?
       AND i.is_deleted = 0",
    [$supervisorId, $internshipId]
);

if (!$data) {
    setFlash('error', 'Student not found, or you are not assigned to this internship.');
    redirect(BASE_URL . '/supervisor/dashboard.php');
    exit;
}

$assignmentId = (int)$data['assignment_id'];

// ============================================
// Load supervision periods for this assignment
// ============================================
$periods = dbFetchAll(
    "SELECT * FROM supervision_periods
     WHERE assignment_id = ?
     ORDER BY period_number ASC",
    [$assignmentId]
);

$totalPeriods   = count($periods);
$donePeriods    = 0;
$pendingPeriods = 0;
foreach ($periods as $p) {
    if ($p['status'] === 'done')  $donePeriods++;
    else                          $pendingPeriods++;
}

// ============================================
// Load supervision history (audit log) — best-effort
// ============================================
$history = [];
try {
    $history = dbFetchAll(
        "SELECT sl.*, u.email AS actor_email
         FROM supervision_log sl
         LEFT JOIN users u ON sl.actor_id = u.user_id
         WHERE sl.assignment_id = ?
         ORDER BY sl.created_at DESC
         LIMIT 20",
        [$assignmentId]
    );
} catch (Throwable $e) {
    error_log('supervision_log query failed in view_student.php: ' . $e->getMessage());
    $history = [];
}

// ============================================
// Helper for initials on the avatar
// ============================================
$initials = '';
$nameParts = preg_split('/\s+/', trim($data['student_name']));
if (!empty($nameParts[0])) {
    $initials = strtoupper(substr($nameParts[0], 0, 1));
    if (isset($nameParts[1])) {
        $initials .= strtoupper(substr($nameParts[1], 0, 1));
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="view-student-page">

    <!-- Back link -->
    <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="back-link">
        ← Back to Dashboard
    </a>

    <!-- Header: student identity -->
    <div class="student-header">
        <div class="student-header-identity">
            <div class="student-header-avatar"><?php echo htmlspecialchars($initials); ?></div>
            <div class="student-header-text">
                <h1><?php echo htmlspecialchars($data['student_name']); ?></h1>
                <p class="student-header-sub">
                    <?php echo htmlspecialchars($data['student_number']); ?>
                    <?php if (!empty($data['course'])): ?>
                        · <?php echo htmlspecialchars($data['course']); ?>
                    <?php endif; ?>
                    <?php if (!empty($data['faculty_name'])): ?>
                        · <?php echo htmlspecialchars($data['faculty_name']); ?>
                    <?php endif; ?>
                </p>
            </div>
        </div>

        <div class="student-header-status">
            <?php
            $asgLabels = [
                'active'    => [' Active',    'badge-active'],
                'completed' => [' Completed', 'badge-completed'],
                'cancelled' => [' Cancelled', 'badge-cancelled'],
            ];
            $ab = $asgLabels[$data['assignment_status']] ?? [ucfirst($data['assignment_status']), 'badge-active'];
            ?>
            <span class="status-badge <?php echo $ab[1]; ?>"><?php echo $ab[0]; ?></span>
        </div>
    </div>

    <!-- Supervision progress strip -->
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
            <div class="progress-number"><?php echo formatDate($data['assigned_at'], 'd M Y'); ?></div>
            <div class="progress-label">Assigned on</div>
        </div>
    </div>

    <!-- Two-column details -->
    <div class="detail-grid">

        <!-- Student -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Student</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Full Name</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['student_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Student Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['student_number']); ?></span>
                </div>
                <?php if (!empty($data['registration_number'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Registration No.</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['registration_number']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['course'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Course</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['course']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['faculty_name'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['faculty_name']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['student_email'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($data['student_email']); ?>">
                            <?php echo htmlspecialchars($data['student_email']); ?>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['student_phone'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['student_phone']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['resume_path'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Resume</span>
                    <span class="detail-value">
                        <a href="<?php echo BASE_URL; ?>/student/download_resume.php?student_id=<?php echo (int)$data['student_id']; ?>"
                           target="_blank">
                             Download
                        </a>
                    </span>
                </div>
                <?php endif; ?>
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
                    <span class="detail-value"><?php echo htmlspecialchars($data['internship_title']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Status</span>
                    <span class="detail-value">
                        <?php echo ucfirst(str_replace('_', ' ', $data['internship_status'])); ?>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Dates</span>
                    <span class="detail-value">
                        <?php echo formatDate($data['internship_start'], 'd M Y'); ?>
                        –
                        <?php echo formatDate($data['internship_end'], 'd M Y'); ?>
                    </span>
                </div>
                <?php if (!empty($data['academic_year'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Academic Year</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['academic_year']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['internship_location'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Location</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['internship_location']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['workplace_supervisor_name'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Workplace Supervisor</span>
                    <span class="detail-value">
                        <?php echo htmlspecialchars($data['workplace_supervisor_name']); ?>
                        <?php if (!empty($data['workplace_supervisor_email'])): ?>
                            <br>
                            <a href="mailto:<?php echo htmlspecialchars($data['workplace_supervisor_email']); ?>">
                                <?php echo htmlspecialchars($data['workplace_supervisor_email']); ?>
                            </a>
                        <?php endif; ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Employer / Company -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Company</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Company</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['company_name']); ?></span>
                </div>
                <?php if (!empty($data['industry'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Industry</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['industry']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['contact_name'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Contact Person</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['contact_name']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['contact_email'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Contact Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($data['contact_email']); ?>">
                            <?php echo htmlspecialchars($data['contact_email']); ?>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['contact_phone'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Contact Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['contact_phone']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['company_website'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Website</span>
                    <span class="detail-value">
                        <a href="<?php echo htmlspecialchars($data['company_website']); ?>"
                           target="_blank" rel="noopener">
                            <?php echo htmlspecialchars($data['company_website']); ?>
                        </a>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($data['company_address'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Address</span>
                    <span class="detail-value"><?php echo htmlspecialchars($data['company_address']); ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Assignment meta -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Assignment</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Assigned On</span>
                    <span class="detail-value"><?php echo formatDate($data['assigned_at'], 'd M Y H:i'); ?></span>
                </div>
                <?php if (!empty($data['assignment_notes'])): ?>
                <div class="detail-row" style="flex-direction: column; align-items: flex-start;">
                    <span class="detail-label">Notes</span>
                    <span class="detail-value" style="text-align:left; margin-top:6px;">
                        <?php echo nl2br(htmlspecialchars($data['assignment_notes'])); ?>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Internship description (if any) -->
    <?php if (!empty($data['internship_description'])): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Internship Description</h3>
        </div>
        <div class="card-body">
            <div class="description-body">
                <?php echo nl2br(htmlspecialchars($data['internship_description'])); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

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
                    <p>No supervision periods have been set up for this assignment yet.</p>
                </div>
            <?php else: ?>
                <?php foreach ($periods as $p):
                    $isDone = ($p['status'] === 'done');
                    $isInactive = ($p['status'] === 'inactive');
                    $isExpired = !$isDone && ($isInactive || isSupervisionPeriodExpired($p['expected_end_date'] ?? null));
                ?>
                    <div class="period-row <?php echo $isDone ? 'period-done' : ($isExpired ? 'period-expired' : 'period-pending'); ?>">
                        <div class="period-main">
                            <div class="period-heading">
                                <span class="period-num"><?php echo (int)$p['period_number']; ?></span>
                                <span class="period-label">
                                    <?php echo htmlspecialchars($p['period_label']); ?>
                                </span>
                                <span class="period-badge <?php echo $isDone ? 'badge-done' : ($isExpired ? 'badge-expired' : 'badge-pending'); ?>">
                                    <?php echo $isDone ? 'Done' : ($isInactive ? 'Inactive — admin extension required' : ($isExpired ? 'Expired — admin extension required' : 'Pending')); ?>
                                </span>
                            </div>
                            <div class="period-dates">
                                 <?php echo formatDate($p['start_date'], 'd M Y'); ?>
                                <span class="dates-sep">→</span>
                                <?php echo formatDate($p['expected_end_date'], 'd M Y'); ?>
                            </div>

                            <?php if ($isDone): ?>
                                <div class="period-completion">
                                    Confirmed on
                                    <strong><?php echo formatDate($p['completed_at'], 'd M Y H:i'); ?></strong>
                                </div>
                                <?php if (!empty($p['supervisor_comment'])): ?>
                                    <div class="supervisor-comment">
                                        <div class="comment-label">Your comment</div>
                                        <div class="comment-text">
                                            <?php echo nl2br(htmlspecialchars($p['supervisor_comment'])); ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>

                        <div class="period-actions">
                            <?php if ($isExpired): ?>
                                <span class="btn btn-secondary btn-sm" aria-disabled="true" title="Only an administrator can extend this period">
                                    <?php echo $isInactive ? 'Inactive — contact admin' : 'Period ended — contact admin'; ?>
                                </span>
                            <?php else: ?>
                                <a href="<?php echo BASE_URL; ?>/supervisor/confirm_supervision.php?period_id=<?php echo (int)$p['period_id']; ?>"
                                   class="btn <?php echo $isDone ? 'btn-secondary' : 'btn-primary'; ?> btn-sm">
                                    <?php echo $isDone ? 'View / Reopen' : 'Confirm'; ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- History (audit trail) -->
    <?php if (!empty($history)): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Supervision History</h3>
            <span class="card-subtitle">Last <?php echo count($history); ?> actions</span>
        </div>
        <div class="card-body">
            <div class="history-list">
                <?php foreach ($history as $h):
                    $actionText = str_replace('_', ' ', $h['action']);
                    $actorText  = $h['actor_email'] ?? 'System';
                ?>
                    <div class="history-item">
                        <div class="history-icon">
                            <?php
                            switch ($h['action']) {
                                case 'confirmed': echo ''; break;
                                case 'reopened':  echo ''; break;
                                default:          echo '•';
                            }
                            ?>
                        </div>
                        <div class="history-body">
                            <div class="history-message">
                                <strong><?php echo htmlspecialchars($actorText); ?></strong>
                                <?php echo htmlspecialchars($actionText); ?>
                            </div>
                            <?php if (!empty($h['note'])): ?>
                                <div class="history-note">
                                    <?php echo htmlspecialchars($h['note']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="history-time">
                            <?php echo formatDate($h['created_at'], 'd M Y H:i'); ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<style>
    .view-student-page { max-width: 1100px; margin: 0 auto; }

    .back-link {
        display: inline-block; margin-bottom: 16px;
        color: var(--accent-color); text-decoration: none;
        font-size: 14px; font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    /* Student header */
    .student-header {
        display: flex; justify-content: space-between;
        align-items: center; gap: 16px;
        margin-bottom: 20px; flex-wrap: wrap;
    }
    .student-header-identity {
        display: flex; align-items: center; gap: 16px;
        min-width: 0; flex: 1;
    }
    .student-header-avatar {
        width: 56px; height: 56px; border-radius: 50%;
        background: var(--accent-color); color: white;
        display: flex; align-items: center; justify-content: center;
        font-size: 20px; font-weight: 700; flex-shrink: 0;
    }
    .student-header-text h1 {
        font-size: 24px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 4px 0;
    }
    .student-header-sub {
        font-size: 13.5px; color: var(--secondary-text);
        margin: 0;
    }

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

    /* Description body */
    .description-body {
        font-size: 14px; color: var(--primary-text);
        line-height: 1.7;
    }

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

    .period-main { flex: 1; min-width: 220px; }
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
    .badge-expired { background: #FCEDEC; color: #9B3D34; }
    .badge-pending { background: #FDF7EB; color: #8A6D2A; }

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

    /* History */
    .history-list { display: flex; flex-direction: column; gap: 4px; }
    .history-item {
        display: flex; gap: 12px; align-items: flex-start;
        padding: 10px 12px; border-radius: 6px;
        transition: background 0.15s ease;
    }
    .history-item:hover { background: var(--page-bg); }
    .history-icon { font-size: 16px; flex-shrink: 0; line-height: 1.5; }
    .history-body { flex: 1; min-width: 0; }
    .history-message {
        font-size: 13.5px; color: var(--primary-text);
        word-break: break-word;
    }
    .history-message strong { color: var(--accent-color); }
    .history-note {
        font-size: 13px; color: var(--secondary-text);
        margin-top: 4px; font-style: italic;
    }
    .history-time {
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
    .btn-sm { padding: 6px 12px; font-size: 12.5px; }

    @media (max-width: 900px) {
        .detail-grid { grid-template-columns: 1fr; }
        .progress-strip { flex-wrap: wrap; }
        .progress-block { min-width: 50%; border-bottom: 1px solid var(--border-color); }
    }

    @media (max-width: 640px) {
        .view-student-page { padding: 0 12px; }
        .card-body { padding: 14px 16px; }
        .card-header { padding: 12px 16px; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .period-row { flex-direction: column; align-items: stretch; }
        .period-actions { width: 100%; }
        .period-actions .btn { width: 100%; justify-content: center; }
        .student-header { flex-direction: column; align-items: flex-start; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>