<?php
// employer/dashboard.php - Employer Dashboard

$pageTitle = 'Employer Dashboard';
$pageSubtitle = 'Overview of your internship placements and students';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/attendance.php';

// ============================================
// Load this employer
// ============================================
$employer = dbFetchOne(
    "SELECT e.*, u.email, u.status AS user_status
     FROM employers e
     JOIN users u ON e.user_id = u.user_id
     WHERE e.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer || !is_array($employer)) {
    setFlash('error', 'Employer profile not found. Please contact the administrator.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

if (empty($employer['employer_id'])) {
    setFlash('error', 'Employer profile is incomplete. Please contact the administrator.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$employerName    = $employer['contact_name']   ?? $employer['contact_email'] ?? 'Employer';
$employerCompany = $employer['company_name']   ?? 'Your Company';
$employerStatus  = $employer['user_status']    ?? 'active';

$employerId = (int)$employer['employer_id'];

// ============================================
// Statistics
// ============================================
$stats = getEmployerStats($employerId);

$applicationPipeline = dbFetchOne(
    "SELECT COUNT(*) AS total,
            SUM(a.status = 'submitted') AS submitted,
            SUM(a.status = 'under_review') AS under_review,
            SUM(a.status = 'approved') AS approved,
            SUM(a.status = 'rejected') AS rejected,
            AVG(CASE WHEN a.reviewed_at IS NOT NULL
                THEN TIMESTAMPDIFF(HOUR, a.submitted_at, a.reviewed_at) END) AS average_review_hours
     FROM applications a
     JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
     WHERE o.employer_id = ?",
    [$employerId]
) ?: [];
$pendingApplicationsCount = (int)($applicationPipeline['submitted'] ?? 0);

// Surface the longest-waiting applications first.
$pendingApplications = dbFetchAll(
    "SELECT a.application_id, a.submitted_at,
            DATEDIFF(CURDATE(), DATE(a.submitted_at)) AS waiting_days,
            s.full_name AS student_name, s.student_number, s.course,
            o.opportunity_id, o.title AS opportunity_title
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN students s                 ON a.student_id     = s.student_id
     WHERE o.employer_id = ? AND a.status = 'submitted'
     ORDER BY a.submitted_at ASC
     LIMIT 5",
    [$employerId]
);

$recentApprovedApplications = dbFetchAll(
    "SELECT a.application_id, a.acceptance_letter_path, a.reviewed_at,
            s.full_name AS student_name, s.email AS student_email,
            o.title AS opportunity_title
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN students s ON a.student_id = s.student_id
     WHERE o.employer_id = ? AND a.status = 'approved'
     ORDER BY a.reviewed_at DESC, a.application_id DESC
     LIMIT 5",
    [$employerId]
);

$opportunities = dbFetchAll(
    "SELECT o.opportunity_id, o.title, o.status, o.slots_available,
            o.start_date, o.end_date, o.application_deadline,
            (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.opportunity_id) AS application_count,
            (SELECT COUNT(*) FROM applications a WHERE a.opportunity_id = o.opportunity_id AND a.status = 'submitted') AS submitted_count,
            (SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) AS assigned_count
     FROM internship_opportunities o
     WHERE o.employer_id = ?
     ORDER BY (o.status = 'open') DESC, o.application_deadline ASC, o.created_at DESC
     LIMIT 5",
    [$employerId]
);
$openOpportunityCount = (int)(dbFetchValue(
    "SELECT COUNT(*) FROM internship_opportunities WHERE employer_id = ? AND status = 'open'",
    [$employerId]
) ?: 0);
$openSlotsCount = (int)(dbFetchValue(
    "SELECT COALESCE(SUM(GREATEST(0, o.slots_available - (
                SELECT COUNT(*) FROM internships i
                WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0
            ))), 0)
     FROM internship_opportunities o
     WHERE o.employer_id = ? AND o.status = 'open'",
    [$employerId]
) ?: 0);

// ============================================
// Assigned students
// ============================================
$assignedStudents = dbFetchAll(
    "SELECT i.internship_id, i.title as internship_title, i.status as internship_status,
            i.start_date, i.end_date, i.location, i.supervisor_name, i.supervisor_email,
            s.student_id, s.full_name as student_name, s.student_number, s.course,
            s.email as student_email, s.phone as student_phone,
            f.faculty_name,
            (SELECT COUNT(*) FROM evaluations ev WHERE ev.internship_id = i.internship_id) as evaluation_count,
            (SELECT COUNT(*) FROM internship_reports r WHERE r.internship_id = i.internship_id) as report_count,
            (SELECT MAX(r.submission_date) FROM internship_reports r WHERE r.internship_id = i.internship_id) as latest_report_at,
            (SELECT COUNT(*) FROM internship_reports r
             WHERE r.internship_id = i.internship_id AND r.status = 'submitted') as pending_report_count
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE i.employer_id = ? AND i.is_deleted = 0
     ORDER BY i.status = 'in_progress' DESC, i.start_date ASC",
    [$employerId]
);

$attendanceByInternship = [];
$attendanceSchemaAvailable = attendanceTableExists();
$assignedInternshipIds = array_map(static function ($student) {
    return (int)$student['internship_id'];
}, $assignedStudents);
if ($attendanceSchemaAvailable && $assignedInternshipIds) {
    $attendancePlaceholders = implode(',', array_fill(0, count($assignedInternshipIds), '?'));
    $attendanceSummaries = dbFetchAll(
        "SELECT internship_id,
                SUM(status = 'absent' AND attendance_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)) AS absences_last_30_days,
                SUM(status = 'needs_review') AS flagged_records
         FROM internship_attendance
         WHERE employer_id = ? AND internship_id IN ($attendancePlaceholders)
         GROUP BY internship_id",
        array_merge([$employerId], $assignedInternshipIds)
    );
    foreach ($attendanceSummaries as $summary) {
        $attendanceByInternship[(int)$summary['internship_id']] = $summary;
    }
}

$evaluationPipeline = dbFetchOne(
    "SELECT COUNT(*) AS total,
            SUM(status = 'pending') AS awaiting_approval,
            SUM(status = 'approved') AS approved,
            SUM(status = 'rejected') AS needs_revision
     FROM evaluations
     WHERE employer_id = ?",
    [$employerId]
) ?: [];
$pendingEvaluationCount = (int)($evaluationPipeline['awaiting_approval'] ?? 0);

// ============================================
// Pending evaluations
// ============================================
$pendingEvaluations = dbFetchAll(
    "SELECT e.*, s.full_name as student_name, s.student_number,
            i.title as internship_title
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN internships i ON e.internship_id = i.internship_id
     WHERE e.employer_id = ? AND e.status = 'pending'
     ORDER BY e.submitted_at DESC
     LIMIT 5",
    [$employerId]
);

$rejectedEvaluations = dbFetchAll(
    "SELECT e.evaluation_id, e.submitted_at, e.rejection_reason,
            s.full_name AS student_name, s.student_number,
            i.title AS internship_title
     FROM evaluations e
     JOIN students s ON s.student_id = e.student_id
     JOIN internships i ON i.internship_id = e.internship_id
     WHERE e.employer_id = ? AND e.status = 'rejected'
     ORDER BY e.approved_at DESC, e.submitted_at DESC
     LIMIT 5",
    [$employerId]
);

// ============================================
// Evaluation history
// ============================================
$evaluationHistory = dbFetchAll(
    "SELECT e.*, s.full_name as student_name, s.student_number,
            i.title as internship_title
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN internships i ON e.internship_id = i.internship_id
     WHERE e.employer_id = ? AND e.status IN ('draft', 'approved', 'rejected')
     ORDER BY e.submitted_at DESC
     LIMIT 5",
    [$employerId]
);

// ============================================
// Recent activity
// ============================================
$recentActivity = dbFetchAll(
    "SELECT al.*, u.email as actor_email
     FROM audit_logs al
     JOIN users u ON al.actor_id = u.user_id
     WHERE al.entity_type = 'employer' AND al.entity_id = ?
        OR al.entity_type = 'internship' AND al.entity_id IN (
            SELECT internship_id FROM internships WHERE employer_id = ?
        )
     ORDER BY al.created_at DESC
     LIMIT 10",
    [$employerId, $employerId]
);

$evaluationDueStudents = dbFetchAll(
    "SELECT i.internship_id, i.title AS internship_title, i.end_date,
            s.student_id, s.full_name AS student_name
     FROM internships i
     JOIN students s ON s.student_id = i.student_id
     WHERE i.employer_id = ? AND i.is_deleted = 0 AND i.status = 'in_progress'
       AND i.end_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY)
       AND NOT EXISTS (
           SELECT 1 FROM evaluations e WHERE e.internship_id = i.internship_id
       )
     ORDER BY i.end_date ASC
     LIMIT 5",
    [$employerId]
);

$internshipMilestones = dbFetchAll(
    "SELECT i.internship_id, i.title AS internship_title, i.status, s.student_id,
            i.start_date, i.end_date, s.full_name AS student_name
     FROM internships i
     JOIN students s ON s.student_id = i.student_id
     WHERE i.employer_id = ? AND i.is_deleted = 0
       AND (
           (i.status = 'pending' AND i.start_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY))
           OR (i.status = 'in_progress' AND i.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 30 DAY))
       )
     ORDER BY CASE WHEN i.status = 'pending' THEN i.start_date ELSE i.end_date END ASC
     LIMIT 5",
    [$employerId]
);

$employerTasks = [];
foreach ($pendingApplications as $application) {
    $employerTasks[] = [
        'priority' => 1,
        'sort_at' => (string)$application['submitted_at'],
        'kind' => 'application',
        'title' => 'Review ' . $application['student_name'] . '\'s application',
        'detail' => $application['opportunity_title'] . ' · waiting '
            . (int)$application['waiting_days'] . ' day' . ((int)$application['waiting_days'] === 1 ? '' : 's'),
        'url' => BASE_URL . '/employer/view_application.php?id=' . (int)$application['application_id'],
        'action' => 'Review application',
    ];
}
foreach ($rejectedEvaluations as $evaluation) {
    $employerTasks[] = [
        'priority' => 1,
        'sort_at' => (string)($evaluation['submitted_at'] ?? ''),
        'kind' => 'evaluation',
        'title' => 'Revise evaluation for ' . $evaluation['student_name'],
        'detail' => $evaluation['internship_title'] . ' · returned by the faculty administrator',
        'url' => BASE_URL . '/employer/evaluate_student.php?evaluation_id=' . (int)$evaluation['evaluation_id'],
        'action' => 'Revise evaluation',
    ];
}
foreach ($evaluationDueStudents as $student) {
    $employerTasks[] = [
        'priority' => 2,
        'sort_at' => (string)$student['end_date'],
        'kind' => 'evaluation-due',
        'title' => 'Evaluation due for ' . $student['student_name'],
        'detail' => $student['internship_title'] . ' · internship ends ' . formatDate($student['end_date'], 'd M Y'),
        'url' => BASE_URL . '/employer/evaluate_student.php?student_id=' . (int)$student['student_id'],
        'action' => 'Start evaluation',
    ];
}
foreach ($opportunities as $opportunity) {
    if ($opportunity['status'] !== 'open'
        || empty($opportunity['application_deadline'])
        || $opportunity['application_deadline'] < date('Y-m-d')
        || $opportunity['application_deadline'] > date('Y-m-d', strtotime('+14 days'))) {
        continue;
    }
    $employerTasks[] = [
        'priority' => 2,
        'sort_at' => (string)$opportunity['application_deadline'],
        'kind' => 'deadline',
        'title' => 'Opportunity closing soon: ' . $opportunity['title'],
        'detail' => 'Application deadline ' . formatDate($opportunity['application_deadline'], 'd M Y')
            . ' · ' . (int)$opportunity['submitted_count'] . ' new applications',
        'url' => BASE_URL . '/employer/applications.php?opportunity_id=' . (int)$opportunity['opportunity_id'],
        'action' => 'View applicants',
    ];
}
foreach ($internshipMilestones as $milestone) {
    $milestoneDate = $milestone['status'] === 'pending' ? $milestone['start_date'] : $milestone['end_date'];
    $milestoneLabel = $milestone['status'] === 'pending' ? 'Internship starts' : 'Internship ends';
    $employerTasks[] = [
        'priority' => 3,
        'sort_at' => (string)$milestoneDate,
        'kind' => 'milestone',
        'title' => $milestoneLabel . ' soon: ' . $milestone['student_name'],
        'detail' => $milestone['internship_title'] . ' · ' . formatDate($milestoneDate, 'd M Y'),
        'url' => BASE_URL . '/employer/view_student.php?id=' . (int)$milestone['student_id'],
        'action' => 'View intern',
    ];
}
usort($employerTasks, static function ($left, $right) {
    if ($left['priority'] !== $right['priority']) {
        return $left['priority'] - $right['priority'];
    }
    return strcmp($left['sort_at'], $right['sort_at']);
});

$profileVerificationStatus = $employer['profile_verification_status'] ?? 'unverified';
$profileChecklist = [
    !empty($employer['company_name']),
    !empty($employer['industry']),
    !empty($employer['website']),
    !empty($employer['address']),
    !empty($employer['company_description']),
    !empty($employer['contact_email']),
    !empty($employer['contact_phone']),
];
$profileCompleteness = (int)round(count(array_filter($profileChecklist)) / count($profileChecklist) * 100);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="employer-dashboard">

    <!-- Welcome Banner -->
    <div class="welcome-banner">
        <div class="welcome-content">
            <div class="welcome-text">
                <h2>Welcome back, <?php echo htmlspecialchars($employerName); ?></h2>
                <p><?php echo htmlspecialchars($employerCompany); ?> — Manage your internship placements and student evaluations.</p>
            </div>
            <div class="company-badge">
                <span class="company-name"><?php echo htmlspecialchars($employerCompany); ?></span>
                <span class="company-status <?php echo htmlspecialchars($employerStatus); ?>">
                    <?php echo ucfirst(htmlspecialchars($employerStatus)); ?>
                </span>
            </div>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="stats-grid">
        <a href="<?php echo BASE_URL; ?>/employer/my_students.php" class="stat-card stat-card-primary stat-card-link">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['total_students'] ?? 0); ?></div>
                <div class="stat-label">Total Students</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/employer/my_students.php?status=in_progress" class="stat-card stat-card-info stat-card-link">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['active_students'] ?? 0); ?></div>
                <div class="stat-label">Active Internships</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/employer/my_students.php?status=completed" class="stat-card stat-card-success stat-card-link">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['completed_internships'] ?? 0); ?></div>
                <div class="stat-label">Completed</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/employer/applications.php?status=submitted" class="stat-card stat-card-attention stat-card-link<?php echo $pendingApplicationsCount > 0 ? ' has-attention' : ''; ?>">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($pendingApplicationsCount); ?></div>
                <div class="stat-label">Pending Applications</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/employer/evaluation_history.php" class="stat-card stat-card-warning stat-card-link">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['evaluations_submitted'] ?? 0); ?></div>
                <div class="stat-label">Evaluations Submitted</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php?status=open" class="stat-card stat-card-info stat-card-link">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($openOpportunityCount); ?></div>
                <div class="stat-label">Open Opportunities</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php?status=open" class="stat-card stat-card-success stat-card-link">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($openSlotsCount); ?></div>
                <div class="stat-label">Available Slots</div>
            </div>
        </a>
    </div>

    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card action-queue-card">
                <div class="card-header">
                    <h3 class="card-title">Action Queue</h3>
                    <span class="card-subtitle">Prioritized reviews, evaluations, and upcoming milestones</span>
                </div>
                <?php if ($employerTasks): ?>
                    <div class="action-queue-list">
                        <?php foreach (array_slice($employerTasks, 0, 7) as $task): ?>
                            <div class="action-queue-item">
                                <span class="action-queue-marker <?php echo htmlspecialchars($task['kind']); ?>" aria-hidden="true"></span>
                                <div class="action-queue-copy">
                                    <strong><?php echo htmlspecialchars($task['title']); ?></strong>
                                    <span><?php echo htmlspecialchars($task['detail']); ?></span>
                                </div>
                                <a class="btn btn-sm btn-primary" href="<?php echo htmlspecialchars($task['url']); ?>">
                                    <?php echo htmlspecialchars($task['action']); ?>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">
                        <span>You are all caught up.</span>
                        <p>New application reviews and important internship milestones will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="dashboard-row">
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Recruitment Pipeline</h3>
                    <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="btn btn-sm btn-secondary">Manage applications</a>
                </div>
                <div class="pipeline-grid">
                    <div><strong><?php echo number_format((int)($applicationPipeline['submitted'] ?? 0)); ?></strong><span>New</span></div>
                    <div><strong><?php echo number_format((int)($applicationPipeline['under_review'] ?? 0)); ?></strong><span>Under review</span></div>
                    <div><strong><?php echo number_format((int)($applicationPipeline['approved'] ?? 0)); ?></strong><span>Approved</span></div>
                    <div><strong><?php echo number_format((int)($applicationPipeline['rejected'] ?? 0)); ?></strong><span>Not selected</span></div>
                </div>
                <p class="pipeline-response-time">
                    Average time to decide:
                    <strong><?php
                        $averageReviewHours = $applicationPipeline['average_review_hours'] ?? null;
                        echo $averageReviewHours === null
                            ? 'Not available yet'
                            : ((float)$averageReviewHours >= 24
                                ? number_format((float)$averageReviewHours / 24, 1) . ' days'
                                : number_format((float)$averageReviewHours, 1) . ' hours');
                    ?></strong>
                </p>
            </div>
        </div>
        <div class="dashboard-col">
            <div class="card company-profile-card">
                <div class="card-header">
                    <h3 class="card-title">Company Profile</h3>
                    <a href="<?php echo BASE_URL; ?>/employer/profile.php" class="btn btn-sm btn-secondary">Edit profile</a>
                </div>
                <div class="company-profile-status">
                    <span class="status-badge <?php echo htmlspecialchars($profileVerificationStatus); ?>">
                        <?php echo htmlspecialchars(ucfirst($profileVerificationStatus)); ?>
                    </span>
                    <span><?php echo $profileCompleteness; ?>% complete</span>
                </div>
                <p>
                    <?php
                    $profileStatusMessage = [
                        'unverified' => 'Complete your company details and request faculty verification.',
                        'pending' => 'Your company profile is awaiting faculty review.',
                        'verified' => 'Your company profile is verified.',
                        'rejected' => $employer['profile_review_reason'] ?? 'Please update your profile and request another review.',
                    ];
                    echo htmlspecialchars($profileStatusMessage[$profileVerificationStatus] ?? 'Keep your company information up to date.');
                    ?>
                </p>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions-section">
        <div class="quick-actions-grid">
            <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="quick-action">
                <div>
                    <div class="action-title">Applications</div>
                    <div class="action-desc">
                        Review students who applied
                        <?php if ($pendingApplicationsCount > 0): ?>
                            <span class="action-badge"><?php echo $pendingApplicationsCount; ?> new</span>
                        <?php endif; ?>
                    </div>
                </div>
            </a>
            <a href="<?php echo BASE_URL; ?>/employer/evaluate_student.php" class="quick-action">
                <div>
                    <div class="action-title">Evaluate Student</div>
                    <div class="action-desc">Submit a new evaluation for a student</div>
                </div>
            </a>
            <a href="<?php echo BASE_URL; ?>/employer/my_students.php" class="quick-action">
                <div>
                    <div class="action-title">My Students</div>
                    <div class="action-desc">View all assigned students</div>
                </div>
            </a>
            <a href="<?php echo BASE_URL; ?>/employer/evaluation_history.php" class="quick-action">
                <div>
                    <div class="action-title">Evaluation History</div>
                    <div class="action-desc">View past evaluations</div>
                </div>
            </a>
            <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php" class="quick-action">
                <div>
                    <div class="action-title">Manage Opportunities</div>
                    <div class="action-desc"><?php echo number_format($openOpportunityCount); ?> open · <?php echo number_format($openSlotsCount); ?> slots available</div>
                </div>
            </a>
            <a href="<?php echo BASE_URL; ?>/employer/acceptance_template.php" class="quick-action">
                <div>
                    <div class="action-title">Acceptance Letter Template</div>
                    <div class="action-desc">Upload or replace your company DOCX letter template</div>
                </div>
            </a>
        </div>
    </div>

    <!-- Pending Applications Section -->
    <?php if ($pendingApplicationsCount > 0): ?>
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card applications-highlight-card">
                <div class="card-header">
                    <h3 class="card-title">New Applications</h3>
                    <span class="card-subtitle">
                        <?php echo $pendingApplicationsCount; ?>
                        application<?php echo $pendingApplicationsCount === 1 ? '' : 's'; ?>
                        awaiting your review
                    </span>
                    <a href="<?php echo BASE_URL; ?>/employer/applications.php"
                       class="btn btn-sm btn-primary">
                        View All (<?php echo $pendingApplicationsCount; ?>)
                    </a>
                </div>

                <div class="application-list">
                    <?php foreach ($pendingApplications as $app): ?>
                        <div class="application-item">
                            <div class="application-info">
                                <span class="app-name"><?php echo htmlspecialchars($app['student_name']); ?></span>
                                <span class="app-detail"><?php echo htmlspecialchars($app['student_number']); ?></span>
                                <span class="app-detail">•</span>
                                <span class="app-detail"><?php echo htmlspecialchars($app['course']); ?></span>
                                <span class="app-detail">—</span>
                                <span class="app-opportunity"><?php echo htmlspecialchars($app['opportunity_title']); ?></span>
                            </div>
                            <div class="application-actions">
                                <span class="app-time">
                                    <?php echo formatDate($app['submitted_at'], 'd M Y H:i'); ?>
                                </span>
                                <a href="<?php echo BASE_URL; ?>/employer/view_application.php?id=<?php echo (int)$app['application_id']; ?>"
                                   class="btn btn-sm btn-primary">
                                    Review
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($pendingApplicationsCount > count($pendingApplications)): ?>
                    <div class="application-footer">
                        <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="btn btn-secondary">
                            See all <?php echo $pendingApplicationsCount; ?> applications &rarr;
                        </a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Approved Applications -->
    <?php if ($recentApprovedApplications): ?>
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card applications-highlight-card">
                <div class="card-header">
                    <h3 class="card-title">Approved Applications</h3>
                    <span class="card-subtitle">Email acceptance letters directly to students</span>
                    <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="btn btn-sm btn-secondary">
                        Manage applications
                    </a>
                </div>
                <div class="application-list">
                    <?php foreach ($recentApprovedApplications as $app): ?>
                        <div class="application-item">
                            <div class="application-info">
                                <span class="app-name"><?php echo htmlspecialchars($app['student_name']); ?></span>
                                <span class="app-detail"><?php echo htmlspecialchars($app['opportunity_title']); ?></span>
                                <span class="app-detail">·</span>
                                <span class="app-detail"><?php echo htmlspecialchars($app['student_email']); ?></span>
                            </div>
                            <div class="application-actions">
                                <a href="<?php echo BASE_URL; ?>/employer/view_application.php?id=<?php echo (int)$app['application_id']; ?>"
                                   class="btn btn-sm btn-secondary">
                                    View
                                </a>
                                <a href="<?php echo BASE_URL; ?>/employer/email_acceptance_letter.php?id=<?php echo (int)$app['application_id']; ?>"
                                   class="btn btn-sm btn-primary">
                                    Email Letter
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Opportunity Performance -->
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Opportunity Performance</h3>
                    <span class="card-subtitle">Applications, placements, available capacity, and deadlines</span>
                    <a href="<?php echo BASE_URL; ?>/employer/opportunities/list_opportunities.php" class="btn btn-sm btn-secondary">Manage opportunities</a>
                </div>
                <?php if ($opportunities): ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Opportunity</th>
                                    <th>Status</th>
                                    <th>Applications</th>
                                    <th>Placements</th>
                                    <th>Slots left</th>
                                    <th>Application deadline</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($opportunities as $opportunity): ?>
                                    <?php $slotsLeft = max(0, (int)$opportunity['slots_available'] - (int)$opportunity['assigned_count']); ?>
                                    <tr>
                                        <td>
                                            <a href="<?php echo BASE_URL; ?>/employer/opportunities/edit_opportunity.php?id=<?php echo (int)$opportunity['opportunity_id']; ?>">
                                                <?php echo htmlspecialchars($opportunity['title']); ?>
                                            </a>
                                        </td>
                                        <td><span class="status-badge <?php echo htmlspecialchars($opportunity['status']); ?>"><?php echo htmlspecialchars(ucfirst($opportunity['status'])); ?></span></td>
                                        <td><?php echo (int)$opportunity['application_count']; ?> total<?php if ((int)$opportunity['submitted_count'] > 0): ?> · <strong><?php echo (int)$opportunity['submitted_count']; ?> new</strong><?php endif; ?></td>
                                        <td><?php echo (int)$opportunity['assigned_count']; ?></td>
                                        <td><?php echo $opportunity['status'] === 'open' ? $slotsLeft : '—'; ?></td>
                                        <td><?php echo !empty($opportunity['application_deadline']) ? formatDate($opportunity['application_deadline'], 'd M Y') : 'No deadline'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-message">
                        <span>No opportunities posted yet.</span>
                        <p>Create an opportunity to start receiving student applications.</p>
                        <a class="btn btn-primary btn-sm" href="<?php echo BASE_URL; ?>/employer/opportunities/add_opportunity.php">Post opportunity</a>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- My Students -->
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">My Students</h3>
                    <span class="card-subtitle"><?php echo count($assignedStudents); ?> students assigned</span>
                    <?php if (count($assignedStudents) > 0): ?>
                        <a href="<?php echo BASE_URL; ?>/employer/my_students.php" class="btn btn-sm btn-secondary">
                            View All
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($assignedStudents)): ?>
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr>
                                    <th>Student</th>
                                    <th>Internship</th>
                                    <th>Period</th>
                                    <th>Status</th>
                                    <th>Reports</th>
                                    <th>Attendance (30 days)</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($assignedStudents as $student): ?>
                                    <tr>
                                        <td>
                                            <div class="student-info">
                                                <div class="student-name"><?php echo htmlspecialchars($student['student_name'] ?? ''); ?></div>
                                                <div class="student-number"><?php echo htmlspecialchars($student['student_number'] ?? ''); ?></div>
                                                <div class="student-course"><?php echo htmlspecialchars($student['course'] ?? ''); ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="internship-info">
                                                <div class="internship-title"><?php echo htmlspecialchars($student['internship_title'] ?? ''); ?></div>
                                                <div class="internship-location"><?php echo htmlspecialchars($student['location'] ?? ''); ?></div>
                                                <div class="internship-supervisor"><?php echo htmlspecialchars($student['supervisor_name'] ?? ''); ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="period-info">
                                                <div><?php echo formatDate($student['start_date'] ?? null, 'd M Y'); ?></div>
                                                <div class="period-end">to <?php echo formatDate($student['end_date'] ?? null, 'd M Y'); ?></div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="status-badge <?php echo htmlspecialchars($student['internship_status'] ?? ''); ?>">
                                                <?php
                                                $statusLabels = [
                                                    'pending'     => 'Pending',
                                                    'in_progress' => 'In Progress',
                                                    'completed'   => 'Completed',
                                                ];
                                                $sStatus = $student['internship_status'] ?? '';
                                                echo $statusLabels[$sStatus] ?? ucfirst($sStatus);
                                                ?>
                                            </span>
                                        </td>
                                        <td>
                                            <div class="report-info">
                                                <div class="report-count"><?php echo (int)($student['report_count'] ?? 0); ?> reports</div>
                                                <?php if (!empty($student['latest_report_at'])): ?>
                                                    <div class="report-last-submitted">Latest: <?php echo formatDate($student['latest_report_at'], 'd M Y'); ?></div>
                                                <?php endif; ?>
                                                <?php if ((int)($student['pending_report_count'] ?? 0) > 0): ?>
                                                    <div class="report-review-needed"><?php echo (int)$student['pending_report_count']; ?> awaiting review</div>
                                                <?php endif; ?>
                                                <?php if (!empty($student['evaluation_count'])): ?>
                                                    <div class="evaluation-count"><?php echo (int)$student['evaluation_count']; ?> evaluations</div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <?php $attendanceSummary = $attendanceByInternship[(int)$student['internship_id']] ?? []; ?>
                                            <?php if (!$attendanceSchemaAvailable): ?>
                                                <span class="text-muted">Not configured</span>
                                            <?php else: ?>
                                                <?php echo (int)($attendanceSummary['absences_last_30_days'] ?? 0); ?> absences
                                                <?php if ((int)($attendanceSummary['flagged_records'] ?? 0) > 0): ?>
                                                    <div class="report-review-needed"><?php echo (int)$attendanceSummary['flagged_records']; ?> flagged</div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <?php if (empty($student['evaluation_count']) && ($student['internship_status'] ?? '') === 'in_progress'): ?>
                                                    <a href="<?php echo BASE_URL; ?>/employer/evaluate_student.php?student_id=<?php echo (int)($student['student_id'] ?? 0); ?>"
                                                       class="btn btn-sm btn-primary" title="Evaluate">Evaluate</a>
                                                <?php endif; ?>
                                                <a href="<?php echo BASE_URL; ?>/employer/view_student.php?id=<?php echo (int)($student['student_id'] ?? 0); ?>"
                                                   class="btn btn-sm btn-secondary" title="View">
                                                    View
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-message">
                        <span>No students assigned to you yet.</span>
                        <p>When students are placed with your company, they will appear here.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Pending Evaluations & History -->
    <div class="dashboard-row">
        <!-- Pending Evaluations -->
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Pending Evaluations</h3>
                    <span class="card-subtitle">Awaiting admin approval · <?php echo number_format($pendingEvaluationCount); ?> pending</span>
                    <?php if ($pendingEvaluationCount > 0): ?>
                        <span class="badge badge-warning"><?php echo $pendingEvaluationCount; ?></span>
                    <?php endif; ?>
                </div>

                <?php if (!empty($pendingEvaluations)): ?>
                    <div class="pending-list">
                        <?php foreach ($pendingEvaluations as $eval): ?>
                            <div class="pending-item">
                                <div class="pending-info">
                                    <span class="pending-name"><?php echo htmlspecialchars($eval['student_name'] ?? ''); ?></span>
                                    <span class="pending-detail"><?php echo htmlspecialchars($eval['student_number'] ?? ''); ?></span>
                                    <span class="pending-detail">•</span>
                                    <span class="pending-detail"><?php echo htmlspecialchars($eval['internship_title'] ?? ''); ?></span>
                                </div>
                                <div class="pending-actions">
                                    <span class="pending-time"><?php echo formatDate($eval['submitted_at'] ?? null, 'd M Y'); ?></span>
                                    <span class="pending-status">Pending</span>
                                    <a class="btn btn-sm btn-secondary"
                                       href="<?php echo BASE_URL; ?>/employer/view_evaluation.php?id=<?php echo (int)$eval['evaluation_id']; ?>">
                                        View
                                    </a>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">
                        <span>No pending evaluations</span>
                    </div>
                <?php endif; ?>
                <div class="evaluation-pipeline-summary">
                    <span><?php echo number_format((int)($evaluationPipeline['approved'] ?? 0)); ?> approved</span>
                    <span><?php echo number_format((int)($evaluationPipeline['needs_revision'] ?? 0)); ?> need revision</span>
                </div>
            </div>
        </div>

        <!-- Recent Evaluations -->
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Recent Evaluations</h3>
                    <span class="card-subtitle">Last 5 evaluations</span>
                    <?php if (count($evaluationHistory) > 0): ?>
                        <a href="<?php echo BASE_URL; ?>/employer/evaluation_history.php" class="btn btn-sm btn-secondary">
                            View All
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($evaluationHistory)): ?>
                    <div class="history-list">
                        <?php foreach ($evaluationHistory as $eval): ?>
                            <div class="history-item">
                                <div class="history-info">
                                    <span class="history-name"><?php echo htmlspecialchars($eval['student_name'] ?? ''); ?></span>
                                    <span class="history-detail"><?php echo htmlspecialchars($eval['student_number'] ?? ''); ?></span>
                                    <span class="history-detail">•</span>
                                    <?php if ($eval['status'] === 'draft'): ?>
                                        <span class="history-detail">Saved draft · not submitted</span>
                                    <?php else: ?>
                                        <span class="history-detail">Score: <?php echo isset($eval['assessment_total_score']) && $eval['assessment_total_score'] !== null
                                            ? number_format((float)$eval['assessment_total_score'], 2) . ' / 40'
                                            : number_format((float)($eval['overall_score'] ?? 0), 1); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="history-status">
                                    <span class="status-badge <?php echo htmlspecialchars($eval['status'] ?? ''); ?>">
                                        <?php echo ucfirst(htmlspecialchars($eval['status'] ?? '')); ?>
                                    </span>
                                    <span class="history-time"><?php echo formatDate($eval['submitted_at'] ?? null, 'd M Y'); ?></span>
                                    <?php if ($eval['status'] === 'draft'): ?>
                                        <a class="btn btn-sm btn-secondary"
                                           href="<?php echo BASE_URL; ?>/employer/evaluate_student.php?evaluation_id=<?php echo (int)$eval['evaluation_id']; ?>">
                                            Continue editing
                                        </a>
                                    <?php else: ?>
                                        <a class="btn btn-sm btn-secondary"
                                           href="<?php echo BASE_URL; ?>/employer/view_evaluation.php?id=<?php echo (int)$eval['evaluation_id']; ?>">
                                            View
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">
                        <span>No evaluation history yet.</span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Recent Activity -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Recent Activity</h3>
            <span class="card-subtitle">Latest actions</span>
        </div>

        <?php if (!empty($recentActivity)): ?>
            <div class="activity-list">
                <?php foreach ($recentActivity as $log): ?>
                    <div class="activity-item">
                        <div class="activity-content">
                            <div class="activity-message">
                                <strong><?php echo htmlspecialchars($log['actor_email'] ?? ''); ?></strong>
                                <?php echo htmlspecialchars(str_replace('_', ' ', $log['action'] ?? '')); ?>
                                <span class="activity-detail"><?php echo htmlspecialchars($log['details'] ?? ''); ?></span>
                            </div>
                            <span class="activity-time"><?php echo formatDateTime($log['created_at'] ?? null); ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="empty-message">
                <span>No recent activity.</span>
            </div>
        <?php endif; ?>
    </div>
</div>

<style>
    .employer-dashboard { max-width: 1400px; margin: 0 auto; }

    /* Welcome banner */
    .welcome-banner {
        background: linear-gradient(135deg, var(--accent-light), var(--page-bg));
        border-radius: 12px;
        padding: 24px 28px;
        margin-bottom: 24px;
        border: 1px solid var(--border-color);
    }
    .welcome-content {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }
    .welcome-text h2 {
        font-size: 22px; font-weight: 700;
        color: var(--primary-text); margin: 0 0 4px 0;
    }
    .welcome-text p {
        font-size: 14px; color: var(--secondary-text); margin: 0;
    }
    .company-badge {
        display: flex; align-items: center; gap: 10px;
        background: var(--card-bg); padding: 10px 18px;
        border-radius: 50px; border: 1px solid var(--border-color);
        box-shadow: var(--shadow-sm);
    }
    .company-name { font-weight: 600; color: var(--primary-text); }
    .company-status {
        font-size: 11px; font-weight: 600;
        padding: 2px 10px; border-radius: 50px;
        text-transform: capitalize;
    }
    .company-status.active   { background: #EDF7F3; color: #2D6B56; }
    .company-status.disabled { background: #FDF0ED; color: #8A4A3A; }

    /* Stats */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 16px;
        margin-bottom: 24px;
    }
    .stat-card {
        background: var(--card-bg); border-radius: 12px;
        padding: 20px; display: flex; align-items: center;
        gap: 16px; border: 1px solid var(--border-color);
        transition: all 0.3s ease;
    }
    .stat-card-link { color: inherit; text-decoration: none; }
    .stat-card-link:focus-visible { outline: 2px solid var(--accent-color); outline-offset: 3px; }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 16px rgba(0,0,0,0.06); }
    .stat-content { flex: 1; min-width: 0; }
    .stat-number {
        font-size: 26px; font-weight: 700;
        color: var(--primary-text); line-height: 1.2;
    }
    .stat-label {
        font-size: 13px; color: var(--secondary-text); margin-top: 2px;
    }
    .stat-card-primary   .stat-number { color: #3E6291; }
    .stat-card-info      .stat-number { color: #4F9A94; }
    .stat-card-success   .stat-number { color: #7FB69E; }
    .stat-card-warning   .stat-number { color: #E4B75B; }
    .stat-card-attention .stat-number { color: #8A4A3A; }
    .stat-card-attention.has-attention { background: #FDF9F7; border-color: #E8C5BC; }

    /* Quick actions */
    .quick-actions-section { margin-bottom: 24px; }
    .quick-actions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 12px;
    }
    .quick-action {
        display: flex; align-items: center; gap: 14px;
        padding: 16px 20px; background: var(--card-bg);
        border-radius: 10px; text-decoration: none;
        color: var(--primary-text); border: 1px solid var(--border-color);
        transition: all 0.3s ease;
    }
    .quick-action:hover {
        border-color: var(--accent-color);
        background: var(--accent-light);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }
    .action-title { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .action-desc  { font-size: 12px; color: var(--secondary-text); margin-top: 1px; }
    .action-badge {
        display: inline-block; padding: 1px 8px;
        background: #FDF0ED; color: #8A4A3A;
        border-radius: 50px; font-size: 10px; font-weight: 700;
        margin-left: 4px;
    }

    /* Dashboard rows */
    .dashboard-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }
    .dashboard-col { min-width: 0; }
    .dashboard-col.full-width { grid-column: 1 / -1; }

    /* Cards */
    .card {
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        padding: 0; overflow: hidden; margin-bottom: 0;
    }
    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        padding: 14px 20px; border-bottom: 1px solid var(--border-color);
        background: var(--page-bg); flex-wrap: wrap; gap: 8px;
    }
    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 12px; color: var(--secondary-text); }

    .action-queue-list { display: grid; }
    .action-queue-item {
        display: flex; align-items: center; gap: 12px;
        padding: 14px 18px; border-bottom: 1px solid var(--border-color);
    }
    .action-queue-item:last-child { border-bottom: 0; }
    .action-queue-marker { width: 9px; height: 9px; border-radius: 50%; background: #d7a33c; flex: 0 0 auto; }
    .action-queue-marker.application, .action-queue-marker.evaluation { background: #c85c4c; }
    .action-queue-marker.milestone { background: #4f9a94; }
    .action-queue-copy { display: grid; gap: 3px; flex: 1; min-width: 0; }
    .action-queue-copy strong { color: var(--primary-text); font-size: 13px; }
    .action-queue-copy span { color: var(--secondary-text); font-size: 12px; }
    .pipeline-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 10px; padding: 18px 20px 8px; }
    .pipeline-grid div { display: grid; gap: 4px; }
    .pipeline-grid strong { font-size: 21px; color: var(--primary-text); }
    .pipeline-grid span, .pipeline-response-time { color: var(--secondary-text); font-size: 12px; }
    .pipeline-response-time { margin: 0; padding: 8px 20px 18px; }
    .pipeline-response-time strong { color: var(--primary-text); }
    .company-profile-status { display:flex; align-items:center; gap:10px; padding:16px 20px 0; color:var(--secondary-text); font-size:13px; }
    .company-profile-card > p { padding:0 20px 18px; margin:8px 0 0; color:var(--secondary-text); font-size:13px; line-height:1.5; }
    .report-last-submitted, .report-review-needed, .evaluation-count { font-size:11px; color:var(--secondary-text); }
    .report-review-needed { color:#8a4a3a; font-weight:600; }
    .evaluation-pipeline-summary { display:flex; gap:14px; padding:0 20px 16px; color:var(--secondary-text); font-size:12px; }

    /* Applications highlight card */
    .applications-highlight-card {
        border-left: 4px solid #0F8B85;
    }
    .applications-highlight-card .card-title { color: #0F8B85; }

    .application-list {
        display: flex; flex-direction: column;
        gap: 6px; padding: 12px 16px;
    }
    .application-item {
        display: flex; justify-content: space-between;
        align-items: center; gap: 12px;
        padding: 10px 14px;
        background: #F0FAF9;
        border: 1px solid #D0EDEA;
        border-radius: 8px;
        flex-wrap: wrap;
        transition: all 0.2s ease;
    }
    .application-item:hover {
        background: #E0F2F1;
        border-color: #0F8B85;
    }
    .application-info {
        display: flex; align-items: center; gap: 8px;
        flex-wrap: wrap; flex: 1; min-width: 0;
    }
    .app-name { font-weight: 600; color: var(--primary-text); }
    .app-detail { font-size: 12.5px; color: var(--secondary-text); }
    .app-opportunity {
        font-size: 12.5px; color: #0F8B85;
        font-weight: 500;
        background: rgba(15,139,133,0.08);
        padding: 2px 10px; border-radius: 50px;
    }
    .application-actions {
        display: flex; align-items: center; gap: 10px;
        flex-shrink: 0;
    }
    .app-time { font-size: 11.5px; color: var(--secondary-text); }

    .application-footer {
        padding: 12px 16px 16px;
        border-top: 1px solid var(--border-color);
        text-align: center;
    }

    /* Badges */
    .badge {
        display: inline-block; padding: 2px 10px;
        border-radius: 50px; font-size: 11px; font-weight: 600;
    }
    .badge-warning { background: #FDF7EB; color: #8A6D2A; }

    /* Table */
    .table-wrapper { overflow-x: auto; padding: 0; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    table thead th {
        text-align: left; padding: 10px 14px;
        background: var(--page-bg); color: var(--secondary-text);
        font-weight: 600; font-size: 11px; text-transform: uppercase;
        letter-spacing: 0.3px; border-bottom: 2px solid var(--border-color);
    }
    table tbody td {
        padding: 10px 14px; border-bottom: 1px solid var(--border-color);
        color: var(--primary-text); vertical-align: middle;
    }
    table tbody tr:hover td { background: var(--page-bg); }

    .student-info { display: flex; flex-direction: column; gap: 1px; }
    .student-name { font-weight: 600; color: var(--primary-text); }
    .student-number { font-size: 12px; color: var(--secondary-text); }
    .student-course { font-size: 12px; color: var(--secondary-text); }

    .internship-info { display: flex; flex-direction: column; gap: 1px; }
    .internship-title { font-weight: 500; color: var(--primary-text); }
    .internship-location { font-size: 12px; color: var(--secondary-text); }
    .internship-supervisor { font-size: 12px; color: var(--secondary-text); }

    .period-info { display: flex; flex-direction: column; gap: 1px; font-size: 13px; color: var(--primary-text); }
    .period-end { font-size: 12px; color: var(--secondary-text); }

    .status-badge {
        display: inline-block; padding: 3px 10px;
        border-radius: 50px; font-size: 11px;
        font-weight: 600; text-transform: capitalize;
    }
    .status-badge.pending     { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.in_progress { background: #EBF2FA; color: #2A4A6F; }
    .status-badge.completed   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.approved    { background: #EDF7F3; color: #2D6B56; }
    .status-badge.rejected    { background: #FDF0ED; color: #8A4A3A; }
    .status-badge.verified    { background: #EDF7F3; color: #2D6B56; }
    .status-badge.unverified  { background: #EEF1F5; color: #4C5968; }
    .status-badge.open        { background: #EDF7F3; color: #2D6B56; }
    .status-badge.closed      { background: #FDF0ED; color: #8A4A3A; }

    .report-info { display: flex; flex-direction: column; gap: 2px; font-size: 13px; }
    .report-count { color: var(--primary-text); }
    .evaluation-count { color: var(--secondary-text); font-size: 12px; }

    .action-buttons { display: flex; gap: 4px; flex-wrap: wrap; }

    .btn {
        display: inline-flex; align-items: center; justify-content: center;
        gap: 4px; padding: 4px 10px; border-radius: 6px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4; min-width: 28px;
    }
    .btn-primary {
        background: var(--accent-color); color: white;
        border-color: var(--accent-color);
    }
    .btn-primary:hover {
        background: var(--accent-dark); border-color: var(--accent-dark);
        color: white;
    }
    .btn-secondary {
        background: var(--page-bg); color: var(--primary-text);
        border-color: var(--border-color);
    }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 3px 8px; font-size: 12px; min-width: 26px; min-height: 26px; }

    /* Pending / history lists */
    .pending-list {
        display: flex; flex-direction: column;
        gap: 4px; padding: 10px 16px;
    }
    .pending-item {
        display: flex; justify-content: space-between; align-items: center;
        padding: 8px 12px; background: var(--page-bg);
        border-radius: 6px; flex-wrap: wrap; gap: 6px;
    }
    .pending-info { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .pending-name { font-weight: 500; color: var(--primary-text); }
    .pending-detail { font-size: 12px; color: var(--secondary-text); }
    .pending-actions { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .pending-time { font-size: 11px; color: var(--secondary-text); }
    .pending-status { font-size: 11px; font-weight: 600; color: #8A6D2A; }

    .history-list {
        display: flex; flex-direction: column;
        gap: 4px; padding: 10px 16px;
    }
    .history-item {
        display: flex; justify-content: space-between; align-items: center;
        padding: 8px 12px; border-radius: 6px;
        transition: all 0.2s ease; flex-wrap: wrap; gap: 6px;
    }
    .history-item:hover { background: var(--page-bg); }
    .history-info { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
    .history-name { font-weight: 500; color: var(--primary-text); }
    .history-detail { font-size: 12px; color: var(--secondary-text); }
    .history-status { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
    .history-time { font-size: 11px; color: var(--secondary-text); }

    /* Activity */
    .activity-list {
        display: flex; flex-direction: column;
        gap: 2px; padding: 10px 16px;
    }
    .activity-item {
        display: flex; align-items: flex-start; gap: 10px;
        padding: 8px 10px; border-radius: 6px;
        transition: all 0.2s ease;
    }
    .activity-item:hover { background: var(--page-bg); }
    .activity-content { flex: 1; min-width: 0; }
    .activity-message {
        font-size: 13px; color: var(--primary-text);
        word-break: break-word;
    }
    .activity-message strong { color: var(--accent-color); }
    .activity-detail { color: var(--secondary-text); font-size: 12px; }
    .activity-time {
        font-size: 11px; color: var(--secondary-text);
        display: block; margin-top: 1px;
    }

    /* Empty */
    .empty-message {
        padding: 30px 20px; text-align: center;
        color: var(--secondary-text); font-size: 14px;
    }
    .empty-message span {
        display: block; font-weight: 500;
        color: var(--primary-text); margin-bottom: 4px;
    }
    .empty-message p { margin: 0; font-size: 13px; }

    /* Responsive */
    @media (max-width: 1024px) {
        .dashboard-row { grid-template-columns: 1fr; }
    }
    @media (max-width: 768px) {
        .welcome-content { flex-direction: column; align-items: flex-start; }
        .company-badge { width: 100%; justify-content: center; }
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
        .quick-actions-grid { grid-template-columns: 1fr; }
        table { font-size: 13px; }
        table thead th, table tbody td { padding: 8px 10px; }
        .action-buttons { flex-direction: column; gap: 2px; }
        .action-buttons .btn { width: 100%; justify-content: center; }
        .pending-item, .history-item { flex-direction: column; align-items: flex-start; }
        .pending-actions, .history-status { width: 100%; justify-content: flex-start; }
        .application-item { flex-direction: column; align-items: flex-start; }
        .application-actions { width: 100%; justify-content: space-between; }
        .action-queue-item { flex-wrap: wrap; }
        .action-queue-copy { flex-basis: calc(100% - 24px); }
        .action-queue-item .btn { margin-left: 21px; }
        .pipeline-grid { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 480px) {
        .stats-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
        .stat-card { padding: 14px; gap: 10px; }
        .stat-number { font-size: 20px; }
        .stat-label { font-size: 11px; }
        .card-header { flex-direction: column; align-items: flex-start; }
        table { font-size: 12px; }
        table thead th, table tbody td { padding: 6px 8px; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>