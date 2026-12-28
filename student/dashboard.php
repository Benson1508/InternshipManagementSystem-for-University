<?php
// student/dashboard.php - Student Dashboard

// Define page title
$pageTitle = 'Student Dashboard';
$pageSubtitle = 'Overview of your internship journey';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';
require_once dirname(__DIR__) . '/includes/internship_periods.php';

$sharedInternshipPeriod = getCurrentInternshipPeriod();

// Get student details
$student = dbFetchOne(
    "SELECT s.*, 
            u.email, 
            u.status as user_status, 
            u.force_password_change,
            f.faculty_name
     FROM students s
     JOIN users u ON s.user_id = u.user_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE s.user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

$studentId = $student['student_id'];

// Get statistics
$stats = getStudentStats($studentId);

// ============================================
// MY APPLICATIONS — stats + newest few
// ============================================
$applicationStats = [
    'total'     => 0,
    'submitted' => 0,
    'in_review' => 0,
    'approved'  => 0,
    'rejected'  => 0,
];

$appRows = dbFetchAll(
    "SELECT status, COUNT(*) AS c
     FROM applications
     WHERE student_id = ?
     GROUP BY status",
    [$studentId]
);
foreach ($appRows as $r) {
    $applicationStats['total'] += (int)$r['c'];
    $s = $r['status'];
    if ($s === 'submitted')    $applicationStats['submitted'] = (int)$r['c'];
    if ($s === 'under_review') $applicationStats['in_review'] = (int)$r['c'];
    if ($s === 'approved')     $applicationStats['approved']  = (int)$r['c'];
    if ($s === 'rejected')     $applicationStats['rejected']  = (int)$r['c'];
}

// Newest 5 applications for the widget
$recentApplications = dbFetchAll(
    "SELECT a.application_id, a.status, a.submitted_at, a.reviewed_at,
            a.acceptance_letter_path, a.rejection_reason,
            o.title AS opportunity_title, o.academic_year,
            e.company_name
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN employers e                ON o.employer_id    = e.employer_id
     WHERE a.student_id = ?
     ORDER BY a.submitted_at DESC
     LIMIT 5",
    [$studentId]
);

// ============================================
// GET PLACEMENT STATUS
// ============================================
$latestPlacement = dbFetchOne(
    "SELECT * FROM internship_placements
     WHERE student_id = ?
     ORDER BY submitted_at DESC
     LIMIT 1",
    [$studentId]
);

$placementCounts = [
    'pending'  => dbCount('internship_placements', 'student_id = ? AND status = "pending"',  [$studentId]),
    'approved' => dbCount('internship_placements', 'student_id = ? AND status = "approved"', [$studentId]),
    'rejected' => dbCount('internship_placements', 'student_id = ? AND status = "rejected"', [$studentId]),
];
$hasApprovedPlacement = $placementCounts['approved'] > 0;
$hasPendingPlacement  = $placementCounts['pending']  > 0;

// ============================================
// GET ACTIVE INTERNSHIP
// ============================================
$activeInternship = dbFetchOne(
    "SELECT i.*, e.company_name, e.contact_name as employer_contact,
            e.contact_email as employer_email, e.contact_phone as employer_phone
     FROM internships i
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND i.status = 'in_progress' AND i.is_deleted = 0",
    [$studentId]
);

$pendingInternship = dbFetchOne(
    "SELECT i.*, e.company_name, e.contact_name as employer_contact,
            e.contact_email as employer_email, e.contact_phone as employer_phone
     FROM internships i
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND i.status = 'pending' AND i.is_deleted = 0",
    [$studentId]
);

$completedInternships = dbFetchAll(
    "SELECT i.*, e.company_name
     FROM internships i
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND i.status = 'completed' AND i.is_deleted = 0
     ORDER BY i.end_date DESC
     LIMIT 5",
    [$studentId]
);

$evaluation = dbFetchOne(
    "SELECT e.evaluation_id, e.status, e.approved_at, e.submitted_at,
            i.title as internship_title, emp.company_name
     FROM evaluations e
     JOIN internships i ON e.internship_id = i.internship_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     WHERE e.student_id = ? 
     ORDER BY e.submitted_at DESC 
     LIMIT 1",
    [$studentId]
);

$recentReports = dbFetchAll(
    "SELECT r.*, i.title as internship_title
     FROM internship_reports r
     JOIN internships i ON r.internship_id = i.internship_id
     WHERE r.student_id = ?
     ORDER BY r.submission_date DESC
     LIMIT 5",
    [$studentId]
);

$openOpportunities = dbCount(
    'internship_opportunities',
    'status = "open" AND (application_deadline IS NULL OR application_deadline >= CURDATE())'
);

$unreadNotifications = getUnreadNotificationCount($_SESSION['user_id']);

$statusTimeline = [];
if ($activeInternship && function_exists('getInternshipStatusTimeline')) {
    $statusTimeline = getInternshipStatusTimeline($activeInternship['internship_id']);
}

$welcomeMetaParts = array_filter([
    $student['student_number'] ?? '',
    $student['course'] ?? '',
    $student['faculty_name'] ?? '',
]);
$welcomeMeta = implode(' &nbsp;•&nbsp; ', array_map('htmlspecialchars', $welcomeMetaParts));

$initials = '';
if (!empty($student['full_name'])) {
    $parts = preg_split('/\s+/', trim($student['full_name']));
    $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="dash">

    <!-- Welcome Banner -->
    <div class="welcome-banner">
        <div class="welcome-identity">
            <div class="welcome-avatar"><?php echo $initials !== '' ? htmlspecialchars($initials) : ''; ?></div>
            <div class="welcome-text">
                <h2>Welcome back, <?php echo htmlspecialchars($student['full_name'] ?? 'Student'); ?></h2>
                <?php if ($welcomeMeta !== ''): ?>
                    <p><?php echo $welcomeMeta; ?></p>
                <?php endif; ?>
            </div>
        </div>
        <div class="welcome-side">
            <?php if ($unreadNotifications > 0): ?>
                <a href="<?php echo BASE_URL; ?>/student/notifications.php" class="notification-pill">
                    <span class="dot"></span>
                    <?php echo $unreadNotifications; ?> new notification<?php echo $unreadNotifications > 1 ? 's' : ''; ?>
                </a>
            <?php endif; ?>
            <span class="status-pill status-pill-<?php echo htmlspecialchars($student['user_status'] ?? 'active'); ?>">
                <span class="status-pill-dot"></span>
                <?php echo ucfirst($student['user_status'] ?? 'active'); ?>
            </span>
        </div>
    </div>

    <?php if ($sharedInternshipPeriod): ?>
        <div class="shared-internship-period" role="status">
            <div class="shared-internship-period-dates">
                <strong>Scheduled internship period</strong>
                <span><?php echo htmlspecialchars(formatDate($sharedInternshipPeriod['start_date'], 'd M Y')); ?> – <?php echo htmlspecialchars(formatDate($sharedInternshipPeriod['end_date'], 'd M Y')); ?></span>
            </div>
            <?php if (!empty($sharedInternshipPeriod['started_at'])): ?>
                <span class="shared-internship-countdown"
                      data-period-start="<?php echo htmlspecialchars($sharedInternshipPeriod['start_date'], ENT_QUOTES, 'UTF-8'); ?>"
                      data-period-end="<?php echo htmlspecialchars($sharedInternshipPeriod['end_date'], ENT_QUOTES, 'UTF-8'); ?>">
                    Countdown loading…
                </span>
            <?php else: ?>
                <span class="shared-internship-countdown-waiting">Countdown starts when the administrator starts the internship period.</span>
            <?php endif; ?>
        </div>
        <?php if (!empty($sharedInternshipPeriod['started_at'])): ?>
            <script>
                (function () {
                    var countdown = document.querySelector('.shared-internship-countdown');
                    if (!countdown) return;
                    var start = new Date(countdown.dataset.periodStart + 'T00:00:00');
                    var end = new Date(countdown.dataset.periodEnd + 'T23:59:59');
                    function updateCountdown() {
                        var now = new Date();
                        if (now > end) {
                            countdown.textContent = 'The scheduled internship period has ended.';
                            return;
                        }
                        var beforeStart = now < start;
                        var seconds = Math.max(0, Math.floor(((beforeStart ? start : end) - now) / 1000));
                        var days = Math.floor(seconds / 86400);
                        var hours = Math.floor((seconds % 86400) / 3600);
                        var minutes = Math.floor((seconds % 3600) / 60);
                        var remainingSeconds = seconds % 60;
                        countdown.textContent = (beforeStart ? 'Starts in ' : 'Ends in ') +
                            days + 'd ' + hours + 'h ' + minutes + 'm ' + remainingSeconds + 's';
                    }
                    updateCountdown();
                    window.setInterval(updateCountdown, 1000);
                })();
            </script>
        <?php endif; ?>
    <?php endif; ?>

    <!-- ============================================ -->
    <!-- MY APPLICATIONS WIDGET (NEW)                 -->
    <!-- Shown only if the student has at least one.  -->
    <!-- ============================================ -->
    <?php if (!empty($recentApplications)): ?>
    <div class="applications-widget">
        <div class="applications-widget-header">
            <div class="awh-left">
                <h3>
                    <span class="awh-icon"></span>
                    My Applications
                </h3>
                <p>
                    You have
                    <strong><?php echo $applicationStats['total']; ?></strong>
                    application<?php echo $applicationStats['total'] === 1 ? '' : 's'; ?>
                    <?php if ($applicationStats['approved'] > 0): ?>
                        · <span class="awh-badge awh-badge-approved"><?php echo $applicationStats['approved']; ?> approved</span>
                    <?php endif; ?>
                    <?php if ($applicationStats['submitted'] + $applicationStats['in_review'] > 0): ?>
                        · <span class="awh-badge awh-badge-pending"><?php echo $applicationStats['submitted'] + $applicationStats['in_review']; ?> pending</span>
                    <?php endif; ?>
                </p>
            </div>
            <a href="<?php echo BASE_URL; ?>/student/my_applications.php" class="btn btn-secondary btn-sm">
                View all
            </a>
        </div>

        <div class="applications-widget-list">
            <?php foreach ($recentApplications as $app): ?>
                <?php
                $appStatus = $app['status'];
                $isApproved = ($appStatus === 'approved');

                $letterUrl = null;
                if ($isApproved && !empty($app['acceptance_letter_path'])) {
                    $letterUrl = acceptanceLetterUrl($app['acceptance_letter_path']);
                }

                $statusLabel = [
                    'submitted'    => 'Submitted',
                    'under_review' => 'In Review',
                    'approved'     => 'Approved',
                    'rejected'     => 'Not Successful',
                ][$appStatus] ?? ucfirst($appStatus);

                $statusIcon = [
                    'submitted'    => '',
                    'under_review' => '',
                    'approved'     => '',
                    'rejected'     => '',
                ][$appStatus] ?? '';
                ?>
                <div class="application-row app-row-<?php echo htmlspecialchars($appStatus); ?>">
                    <div class="app-row-left">
                        <div class="app-row-icon"><?php echo $statusIcon; ?></div>
                        <div class="app-row-info">
                            <div class="app-row-title">
                                <?php echo htmlspecialchars($app['opportunity_title']); ?>
                            </div>
                            <div class="app-row-meta">
                                 <?php echo htmlspecialchars($app['company_name']); ?>
                                <span class="app-row-sep">•</span>
                                <?php echo htmlspecialchars($app['academic_year']); ?>
                                <span class="app-row-sep">•</span>
                                Applied <?php echo formatDate($app['submitted_at'], 'd M Y'); ?>
                            </div>
                        </div>
                    </div>

                    <div class="app-row-right">
                        <span class="status-badge <?php echo htmlspecialchars($appStatus); ?>">
                            <?php echo $statusLabel; ?>
                        </span>

                        <?php if ($isApproved && $letterUrl): ?>
                            <a href="<?php echo htmlspecialchars($letterUrl); ?>"
                               target="_blank"
                               class="btn btn-sm btn-primary">
                                 Letter
                            </a>
                            <a href="<?php echo BASE_URL; ?>/student/submit_placement.php?application_id=<?php echo (int)$app['application_id']; ?>"
                               class="btn btn-sm btn-secondary">
                                Submit to University
                            </a>
                        <?php elseif ($isApproved): ?>
                            <span class="app-row-hint">Letter pending</span>
                        <?php endif; ?>

                        <a href="<?php echo BASE_URL; ?>/student/my_applications.php"
                           class="btn btn-sm btn-secondary">
                            View
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($applicationStats['total'] > count($recentApplications)): ?>
            <div class="applications-widget-footer">
                <a href="<?php echo BASE_URL; ?>/student/my_applications.php">
                    See all <?php echo $applicationStats['total']; ?> applications →
                </a>
            </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- ============================================ -->
    <!-- PLACEMENT STATUS PANEL                       -->
    <!-- ============================================ -->

    <?php if (!$latestPlacement): ?>
        <div class="placement-cta">
            <div class="placement-cta-icon"></div>
            <div class="placement-cta-content">
                <h3>Submit your internship placement</h3>
                <p>
                    Before you can start your internship, upload the acceptance letter from your host
                    organization and provide the placement details. Your submission will be reviewed by
                    the internship office and your faculty administrator.
                </p>
            </div>
            <div class="placement-cta-actions">
                <a href="<?php echo BASE_URL; ?>/student/submit_placement.php" class="btn btn-primary">
                    Submit placement
                </a>
                <a href="<?php echo BASE_URL; ?>/student/guidelines.php" class="btn btn-secondary">
                    Read guidelines
                </a>
            </div>
        </div>
    <?php else: ?>
        <div class="placement-status-card placement-status-<?php echo htmlspecialchars($latestPlacement['status']); ?>">
            <div class="placement-status-left">
                <div class="placement-status-icon">
                    <?php
                    $icons = [
                        'pending'  => '',
                        'approved' => '',
                        'rejected' => '',
                    ];
                    echo $icons[$latestPlacement['status']] ?? '';
                    ?>
                </div>
                <div class="placement-status-info">
                    <div class="placement-status-title">
                        Placement <?php echo ucfirst($latestPlacement['status']); ?>
                    </div>
                    <div class="placement-status-detail">
                        <strong><?php echo htmlspecialchars($latestPlacement['company_name']); ?></strong>
                        <span class="detail-sep">•</span>
                        <span><?php echo htmlspecialchars($latestPlacement['academic_year']); ?></span>
                        <span class="detail-sep">•</span>
                        <span>Submitted <?php echo formatDate($latestPlacement['submitted_at'], 'd M Y'); ?></span>
                    </div>
                    <?php if ($latestPlacement['status'] === 'pending'): ?>
                        <div class="placement-status-message">
                            Your placement is awaiting review. You'll be notified once a decision is made.
                        </div>
                    <?php elseif ($latestPlacement['status'] === 'approved'): ?>
                        <div class="placement-status-message">
                            Your placement has been approved by the internship office. You're all set to begin!
                        </div>
                    <?php elseif ($latestPlacement['status'] === 'rejected' && !empty($latestPlacement['admin_remarks'])): ?>
                        <div class="placement-status-message">
                            <strong>Reason:</strong> <?php echo htmlspecialchars($latestPlacement['admin_remarks']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="placement-status-actions">
                <a href="<?php echo BASE_URL; ?>/student/my_placements.php" class="btn btn-secondary btn-sm">
                    View all placements
                </a>
                <?php if ($latestPlacement['status'] === 'rejected'): ?>
                    <a href="<?php echo BASE_URL; ?>/student/submit_placement.php" class="btn btn-primary btn-sm">
                        Resubmit
                    </a>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- Stats Cards -->
    <div class="stats-grid">
        <a href="<?php echo BASE_URL; ?>/student/internships.php" class="stat-card stat-card-primary stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['total_internships']); ?></div>
                <div class="stat-label">Total internships</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/student/internships.php" class="stat-card stat-card-info stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['active_internships']); ?></div>
                <div class="stat-label">Active internships</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/student/internships.php" class="stat-card stat-card-success stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['completed_internships']); ?></div>
                <div class="stat-label">Completed</div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/student/my_applications.php" class="stat-card stat-card-applications stat-card-link<?php echo ($applicationStats['approved'] > 0) ? ' has-approved' : ''; ?>">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($applicationStats['total']); ?></div>
                <div class="stat-label">
                    Application<?php echo $applicationStats['total'] === 1 ? '' : 's'; ?>
                    <?php if ($applicationStats['approved'] > 0): ?>
                        · <?php echo $applicationStats['approved']; ?>
                    <?php endif; ?>
                </div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/student/my_placements.php<?php
            echo $placementCounts['approved'] > 0
                ? '?status=approved'
                : ($placementCounts['pending'] > 0 ? '?status=pending' : '');
        ?>" class="stat-card stat-card-placement stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number">
                    <?php
                    if ($placementCounts['approved'] > 0) {
                        echo $placementCounts['approved'];
                    } elseif ($placementCounts['pending'] > 0) {
                        echo $placementCounts['pending'];
                    } else {
                        echo '0';
                    }
                    ?>
                </div>
                <div class="stat-label">
                    <?php
                    if ($placementCounts['approved'] > 0) {
                        echo 'Approved placement' . ($placementCounts['approved'] > 1 ? 's' : '');
                    } elseif ($placementCounts['pending'] > 0) {
                        echo 'Pending placement' . ($placementCounts['pending'] > 1 ? 's' : '');
                    } else {
                        echo 'Placements';
                    }
                    ?>
                </div>
            </div>
        </a>
        <a href="<?php echo BASE_URL; ?>/student/my_evaluation.php" class="stat-card stat-card-warning stat-card-link">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['pending_evaluations']); ?></div>
                <div class="stat-label">Pending evaluations</div>
            </div>
        </a>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions-section">
        <h3 class="section-label">Quick actions</h3>
        <div class="quick-actions-grid">
            <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" class="quick-action">
                <span class="action-icon"></span>
                <div>
                    <div class="action-title">Browse opportunities</div>
                    <div class="action-desc"><?php echo $openOpportunities; ?> open position<?php echo $openOpportunities == 1 ? '' : 's'; ?> available</div>
                </div>
            </a>

            <!-- NEW: My Applications quick action -->
            <a href="<?php echo BASE_URL; ?>/student/my_applications.php" class="quick-action">
                <span class="action-icon"></span>
                <div>
                    <div class="action-title">My applications</div>
                    <div class="action-desc">
                        <?php if ($applicationStats['total'] > 0): ?>
                            <?php echo $applicationStats['total']; ?> submitted · track status
                        <?php else: ?>
                            View and track your applications
                        <?php endif; ?>
                    </div>
                </div>
            </a>

            <a href="<?php echo BASE_URL; ?>/student/submit_report.php" class="quick-action">
                <span class="action-icon"></span>
                <div>
                    <div class="action-title">Submit report</div>
                    <div class="action-desc">Upload your internship report</div>
                </div>
            </a>

            <a href="<?php echo BASE_URL; ?>/student/weekly_logbook.php" class="quick-action">
                <span class="action-icon"></span>
                <div>
                    <div class="action-title">Weekly logbook</div>
                    <div class="action-desc">Record this week's work for your supervisor</div>
                </div>
            </a>

            <a href="<?php echo BASE_URL; ?>/student/my_logbooks.php" class="quick-action">
                <span class="action-icon"></span>
                <div>
                    <div class="action-title">My submitted logbooks</div>
                    <div class="action-desc">Review saved weeks and download them together as a PDF</div>
                </div>
            </a>

            <a href="<?php echo BASE_URL; ?>/student/profile.php" class="quick-action">
                <span class="action-icon"></span>
                <div>
                    <div class="action-title">My profile</div>
                    <div class="action-desc">Update your personal information</div>
                </div>
            </a>

            <a href="<?php echo BASE_URL; ?>/student/guidelines.php" class="quick-action">
                <span class="action-icon"></span>
                <div>
                    <div class="action-title">Guidelines</div>
                    <div class="action-desc">View internship guidelines and requirements</div>
                </div>
            </a>
        </div>
    </div>

    <!-- Dashboard Row -->
    <div class="dashboard-row">

        <!-- Active Internship -->
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><span class="card-title-icon"></span> Active internship</h3>
                    <?php if ($activeInternship): ?>
                        <span class="status-badge in_progress">In progress</span>
                    <?php endif; ?>
                </div>

                <?php if ($activeInternship): ?>
                    <div class="card-body">
                        <div class="internship-detail">
                            <div class="detail-item">
                                <span class="detail-label">Title</span>
                                <span class="detail-value"><?php echo htmlspecialchars($activeInternship['title']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Company</span>
                                <span class="detail-value"><?php echo htmlspecialchars($activeInternship['company_name']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Location</span>
                                <span class="detail-value"><?php echo htmlspecialchars($activeInternship['location']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Period</span>
                                <span class="detail-value">
                                    <?php echo formatDate($activeInternship['start_date'], 'd M Y'); ?>
                                    &ndash; <?php echo formatDate($activeInternship['end_date'], 'd M Y'); ?>
                                </span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Supervisor</span>
                                <span class="detail-value"><?php echo htmlspecialchars($activeInternship['supervisor_name']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Contact</span>
                                <span class="detail-value">
                                    <?php echo htmlspecialchars($activeInternship['employer_contact']); ?>
                                    <a href="mailto:<?php echo htmlspecialchars($activeInternship['employer_email']); ?>" class="contact-link" title="Email employer">
                                        
                                    </a>
                                </span>
                            </div>
                        </div>

                        <?php if (!empty($statusTimeline)): ?>
                            <div class="status-timeline">
                                <h4>Timeline</h4>
                                <?php foreach ($statusTimeline as $event): ?>
                                    <div class="timeline-item">
                                        <span class="timeline-dot"></span>
                                        <div class="timeline-content">
                                            <div class="timeline-status">
                                                <?php
                                                $statusLabels = [
                                                    'pending'     => 'Pending',
                                                    'in_progress' => 'In progress',
                                                    'completed'   => 'Completed'
                                                ];
                                                echo $statusLabels[$event['status']] ?? ucfirst($event['status']);
                                                ?>
                                            </div>
                                            <div class="timeline-date"><?php echo formatDateTime($event['changed_at']); ?></div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                        <a href="<?php echo BASE_URL; ?>/student/attendance.php" class="btn btn-primary btn-sm attendance-dashboard-link">
                            Check attendance
                        </a>
                    </div>
                <?php elseif ($pendingInternship): ?>
                    <div class="card-body">
                        <div class="pending-internship">
                            <div class="pending-text">
                                <h4>Pending approval</h4>
                                <p>Your internship at <strong><?php echo htmlspecialchars($pendingInternship['company_name']); ?></strong>
                                   is awaiting confirmation.</p>
                                <p class="pending-meta">
                                    <?php echo htmlspecialchars($pendingInternship['title']); ?> &nbsp;•&nbsp;
                                    <?php echo formatDate($pendingInternship['start_date'], 'd M Y'); ?>
                                </p>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card-body">
                        <div class="empty-state-small">
                            <div class="empty-icon"></div>
                            <p>You don't have an active internship.</p>
                            <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" class="btn btn-primary btn-sm">
                                Browse opportunities
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Evaluation Status -->
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><span class="card-title-icon"></span> Evaluation status</h3>
                </div>

                <?php if ($evaluation): ?>
                    <div class="card-body">
                        <div class="evaluation-detail">
                            <div class="evaluation-status-badge <?php echo $evaluation['status']; ?>">
                                <?php
                                $statusIcons = [
                                    'pending'  => '',
                                    'approved' => '',
                                    'rejected' => ''
                                ];
                                echo $statusIcons[$evaluation['status']] ?? '';
                                ?>
                                <?php echo ucfirst($evaluation['status']); ?>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Internship</span>
                                <span class="detail-value"><?php echo htmlspecialchars($evaluation['internship_title']); ?></span>
                            </div>
                            <div class="detail-item">
                                <span class="detail-label">Company</span>
                                <span class="detail-value"><?php echo htmlspecialchars($evaluation['company_name']); ?></span>
                            </div>
                            <?php if ($evaluation['status'] === 'approved'): ?>
                                <div class="detail-item">
                                    <span class="detail-value">Evaluation results are confidential and are not available to students.</span>
                                </div>
                                <div class="detail-item">
                                    <span class="detail-label">Approved</span>
                                    <span class="detail-value"><?php echo formatDate($evaluation['approved_at'], 'd M Y'); ?></span>
                                </div>
                            <?php elseif ($evaluation['status'] === 'pending'): ?>
                                <div class="evaluation-pending-message">
                                    Your evaluation is pending review by the administrator.
                                </div>
                            <?php elseif ($evaluation['status'] === 'rejected'): ?>
                                <div class="evaluation-rejected-message">
                                    Your evaluation has been rejected. Please contact the administrator.
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card-body">
                        <div class="empty-state-small">
                            <div class="empty-icon"></div>
                            <p>No evaluation yet.</p>
                            <p class="text-muted">Your evaluation will appear here once submitted by your employer.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Dashboard Row: Reports & Completed Internships -->
    <div class="dashboard-row">

        <!-- Recent Reports -->
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><span class="card-title-icon"></span> Recent reports</h3>
                    <?php if (count($recentReports) > 0): ?>
                        <a href="<?php echo BASE_URL; ?>/student/my_reports.php" class="btn btn-sm btn-secondary">
                            View all
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($recentReports)): ?>
                    <div class="card-body">
                        <div class="report-list">
                            <?php foreach ($recentReports as $report): ?>
                                <div class="report-item">
                                    <div class="report-info">
                                        <div class="report-title"><?php echo htmlspecialchars($report['title']); ?></div>
                                        <div class="report-meta">
                                            <span><?php echo htmlspecialchars($report['internship_title']); ?></span>
                                            <span>•</span>
                                            <span><?php echo formatDate($report['submission_date'], 'd M Y'); ?></span>
                                        </div>
                                    </div>
                                    <div class="report-status">
                                        <span class="status-badge <?php echo $report['status']; ?>">
                                            <?php echo ucfirst($report['status']); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card-body">
                        <div class="empty-state-small">
                            <div class="empty-icon"></div>
                            <p>No reports submitted yet.</p>
                            <a href="<?php echo BASE_URL; ?>/student/submit_report.php" class="btn btn-primary btn-sm">
                                Submit report
                            </a>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Completed Internships -->
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"><span class="card-title-icon"></span> Completed internships</h3>
                    <?php if (count($completedInternships) > 0): ?>
                        <a href="<?php echo BASE_URL; ?>/student/my_internships.php" class="btn btn-sm btn-secondary">
                            View all
                        </a>
                    <?php endif; ?>
                </div>

                <?php if (!empty($completedInternships)): ?>
                    <div class="card-body">
                        <div class="completed-list">
                            <?php foreach ($completedInternships as $internship): ?>
                                <div class="completed-item">
                                    <div class="completed-info">
                                        <div class="completed-title"><?php echo htmlspecialchars($internship['title']); ?></div>
                                        <div class="completed-meta">
                                            <span><?php echo htmlspecialchars($internship['company_name']); ?></span>
                                            <span>•</span>
                                            <span><?php echo formatDate($internship['end_date'], 'd M Y'); ?></span>
                                        </div>
                                    </div>
                                    <div class="completed-status">
                                        <span class="status-badge completed">Completed</span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php else: ?>
                    <div class="card-body">
                        <div class="empty-state-small">
                            <div class="empty-icon"></div>
                            <p>No completed internships yet.</p>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="student-next-steps">
        <div class="card">
            <div class="card-header" style="display:flex;justify-content:space-between;align-items:center;">
                <h3 class="card-title">Your next steps</h3>
                <span class="status-pill">Internship journey</span>
            </div>
            <div class="card-body" style="display:grid;gap:10px;">
                <div class="next-step-row">
                    <strong>1. Complete profile</strong>
                    <a href="<?php echo BASE_URL; ?>/student/profile.php" class="btn btn-secondary btn-sm">Open profile</a>
                </div>
                <div class="next-step-row">
                    <strong>2. Submit placement</strong>
                    <a href="<?php echo BASE_URL; ?>/student/submit_placement.php" class="btn btn-secondary btn-sm"><?php echo $hasApprovedPlacement ? 'View placement' : 'Submit placement'; ?></a>
                </div>
                <div class="next-step-row">
                    <strong>3. Apply and track opportunities</strong>
                    <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" class="btn btn-secondary btn-sm">Browse opportunities</a>
                </div>
                <div class="next-step-row">
                    <strong>4. Complete attendance and weekly logbooks</strong>
                    <a href="<?php echo BASE_URL; ?>/student/weekly_logbook.php" class="btn btn-secondary btn-sm">Open logbook</a>
                </div>
                <div class="next-step-row">
                    <strong>5. Submit reports and build portfolio</strong>
                    <a href="<?php echo BASE_URL; ?>/student/portfolio.php" class="btn btn-secondary btn-sm">Open portfolio</a>
                </div>
            </div>
        </div>
    </div>

</div><!-- /.dash -->

<style>
    .dash {
        display: flex;
        flex-direction: column;
        gap: 24px;
    }
    .section-label {
        font-size: 12px;
        font-weight: 700;
        letter-spacing: 0.5px;
        text-transform: uppercase;
        color: var(--secondary-text);
        margin: 0 0 12px 2px;
    }

    /* Welcome banner */
    .welcome-banner {
        background: linear-gradient(135deg, var(--accent-light), var(--page-bg));
        border-radius: 14px;
        padding: 22px 26px;
        border: 1px solid var(--border-color);
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }
    .welcome-identity { display: flex; align-items: center; gap: 16px; min-width: 0; }
    .welcome-avatar {
        width: 52px; height: 52px; border-radius: 50%;
        background: var(--accent-color); color: #fff;
        display: flex; align-items: center; justify-content: center;
        font-size: 18px; font-weight: 700; flex-shrink: 0;
        box-shadow: var(--shadow-sm);
    }
    .welcome-text h2 { font-size: 20px; font-weight: 700; color: var(--primary-text); margin: 0 0 3px 0; line-height: 1.3; }
    .welcome-text p { font-size: 13.5px; color: var(--secondary-text); margin: 0; }
    .welcome-side { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .status-pill {
        display: inline-flex; align-items: center; gap: 7px;
        background: var(--card-bg); padding: 8px 16px;
        border-radius: 50px; border: 1px solid var(--border-color);
        box-shadow: var(--shadow-sm); font-size: 12.5px;
        font-weight: 600; color: var(--primary-text); text-transform: capitalize;
    }
    .status-pill-dot {
        width: 7px; height: 7px; border-radius: 50%;
        background: var(--success, #4F9A94); flex-shrink: 0;
    }
    .status-pill-disabled .status-pill-dot { background: var(--danger, #C0554A); }
    .notification-pill {
        display: inline-flex; align-items: center; gap: 7px;
        background: #FDF0ED; color: #8A4A3A;
        padding: 8px 16px; border-radius: 50px;
        font-size: 12.5px; font-weight: 600; text-decoration: none;
    }
    .notification-pill .dot { width: 7px; height: 7px; border-radius: 50%; background: #C0554A; }
    .shared-internship-period {
        align-items: center;
        background: #F3F5F7;
        border: 1px solid #DDE2E8;
        border-left: 4px solid #526273;
        border-radius: 7px;
        color: #344150;
        display: flex;
        flex-wrap: wrap;
        gap: 8px 14px;
        margin: 0 0 20px;
        padding: 14px 18px;
    }
    .shared-internship-period strong { font-size: 13px; }
    .shared-internship-period span { font-size: 14px; }
    .shared-internship-period-dates { display: flex; flex-direction: column; gap: 4px; }
    .shared-internship-countdown { font-weight: 600; }
    .shared-internship-countdown-waiting { color: var(--secondary-text); font-size: 13px !important; }

    /* ==========================================
       MY APPLICATIONS WIDGET
       ========================================== */
    .applications-widget {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-left: 4px solid #0F8B85;
        border-radius: 12px;
        overflow: hidden;
    }

    .applications-widget-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 16px;
        padding: 16px 22px;
        border-bottom: 1px solid var(--border-color);
        background: #F0FAF9;
        flex-wrap: wrap;
    }

    .awh-left h3 {
        display: flex;
        align-items: center;
        gap: 9px;
        font-size: 15px;
        font-weight: 700;
        color: #0F8B85;
        margin: 0 0 4px 0;
    }

    .awh-icon {
        width: 26px; height: 26px;
        display: inline-flex; align-items: center; justify-content: center;
        background: #D0EDEA; border-radius: 7px;
        font-size: 14px;
    }

    .awh-left p {
        font-size: 13px;
        color: var(--secondary-text);
        margin: 0;
    }

    .awh-badge {
        display: inline-block;
        padding: 1px 10px;
        border-radius: 50px;
        font-size: 11px;
        font-weight: 700;
    }

    .awh-badge-approved { background: #EDF7F3; color: #2D6B56; }
    .awh-badge-pending  { background: #FDF7EB; color: #8A6D2A; }

    .applications-widget-list {
        display: flex;
        flex-direction: column;
        gap: 8px;
        padding: 14px 18px;
    }

    .application-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 14px;
        padding: 12px 14px;
        background: var(--page-bg);
        border-radius: 8px;
        border-left: 3px solid transparent;
        flex-wrap: wrap;
    }

    .app-row-submitted    { border-left-color: #4A6FA5; }
    .app-row-under_review { border-left-color: #E4B75B; }
    .app-row-approved     { border-left-color: #7FB69E; }
    .app-row-rejected     { border-left-color: #D08770; }

    .app-row-left {
        display: flex; align-items: center; gap: 12px;
        flex: 1; min-width: 0;
    }

    .app-row-icon {
        font-size: 22px; flex-shrink: 0;
        width: 38px; height: 38px;
        display: flex; align-items: center; justify-content: center;
        background: var(--card-bg);
        border-radius: 9px;
    }

    .app-row-info { flex: 1; min-width: 0; }

    .app-row-title {
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
        margin-bottom: 2px;
    }

    .app-row-meta {
        font-size: 12.5px;
        color: var(--secondary-text);
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }

    .app-row-sep { color: var(--border-color); }

    .app-row-right {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        flex-shrink: 0;
    }

    .app-row-hint {
        font-size: 11.5px;
        color: var(--secondary-text);
        font-style: italic;
    }

    .applications-widget-footer {
        padding: 12px 18px;
        border-top: 1px solid var(--border-color);
        text-align: center;
        background: var(--page-bg);
    }

    .applications-widget-footer a {
        font-size: 13px;
        font-weight: 600;
        color: #0F8B85;
        text-decoration: none;
    }

    .applications-widget-footer a:hover { text-decoration: underline; }

    /* Placement CTA */
    .placement-cta {
        display: flex; gap: 20px; align-items: center;
        padding: 22px 26px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-left: 4px solid #0F8B85;
        border-radius: 12px;
        flex-wrap: wrap;
    }
    .placement-cta-icon {
        font-size: 40px; flex-shrink: 0; line-height: 1;
        width: 64px; height: 64px;
        display: flex; align-items: center; justify-content: center;
        background: #E0F2F1; border-radius: 12px;
    }
    .placement-cta-content { flex: 2 1 320px; min-width: 240px; }
    .placement-cta-content h3 { font-size: 17px; font-weight: 700; color: var(--primary-text); margin: 0 0 5px 0; }
    .placement-cta-content p { font-size: 13.5px; color: var(--secondary-text); margin: 0; line-height: 1.6; max-width: 620px; }
    .placement-cta-actions { display: flex; gap: 10px; flex-wrap: wrap; margin-left: auto; }

    /* Placement status card */
    .placement-status-card {
        display: flex; justify-content: space-between; align-items: center;
        gap: 20px; padding: 18px 24px;
        border-radius: 12px; border: 1px solid var(--border-color);
        background: var(--card-bg); flex-wrap: wrap;
    }
    .placement-status-pending  { border-left: 4px solid var(--warning); }
    .placement-status-approved { border-left: 4px solid var(--success); }
    .placement-status-rejected { border-left: 4px solid var(--danger); }
    .placement-status-left { display: flex; gap: 16px; align-items: center; flex: 1; min-width: 240px; }
    .placement-status-icon {
        font-size: 30px; flex-shrink: 0; line-height: 1;
        width: 48px; height: 48px;
        display: flex; align-items: center; justify-content: center;
        background: var(--page-bg); border-radius: 10px;
    }
    .placement-status-info { flex: 1; min-width: 0; }
    .placement-status-title { font-size: 15.5px; font-weight: 700; color: var(--primary-text); margin-bottom: 4px; }
    .placement-status-detail {
        font-size: 13px; color: var(--secondary-text);
        display: flex; align-items: center; gap: 6px; flex-wrap: wrap; margin-bottom: 4px;
    }
    .placement-status-detail strong { color: var(--primary-text); font-weight: 600; }
    .detail-sep { color: var(--border-color); }
    .placement-status-message { font-size: 13px; color: var(--secondary-text); line-height: 1.5; margin-top: 4px; }
    .placement-status-actions { display: flex; gap: 8px; flex-wrap: wrap; }

    /* Stats */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 14px;
    }
    .stat-card {
        background: var(--card-bg);
        border-radius: 12px; padding: 18px;
        display: flex; align-items: center; gap: 14px;
        border: 1px solid var(--border-color);
        transition: box-shadow 0.2s ease, transform 0.2s ease;
    }
    .stat-card-link { color: inherit; text-decoration: none; }
    .stat-card-link:focus-visible { outline: 2px solid var(--accent-color); outline-offset: 3px; }
    .stat-card:hover { transform: translateY(-1px); box-shadow: 0 4px 14px rgba(0,0,0,0.06); }
    .stat-icon {
        font-size: 22px; width: 44px; height: 44px;
        display: flex; align-items: center; justify-content: center;
        border-radius: 10px; flex-shrink: 0;
    }
    .stat-card-primary      .stat-icon { background: #EBF2FA; }
    .stat-card-info         .stat-icon { background: #E3F0F7; }
    .stat-card-success      .stat-icon { background: #EDF7F3; }
    .stat-card-warning      .stat-icon { background: #FDF7EB; }
    .stat-card-placement    .stat-icon { background: #E0F2F1; }
    .stat-card-applications .stat-icon { background: #FDF7EB; }

    .stat-content { flex: 1; min-width: 0; }
    .stat-number { font-size: 24px; font-weight: 700; color: var(--primary-text); line-height: 1.2; }
    .stat-label { font-size: 12.5px; color: var(--secondary-text); margin-top: 2px; }
    .stat-card-primary      .stat-number { color: #3E6291; }
    .stat-card-info         .stat-number { color: #4F9A94; }
    .stat-card-success      .stat-number { color: #7FB69E; }
    .stat-card-warning      .stat-number { color: #E4B75B; }
    .stat-card-placement    .stat-number { color: #0F8B85; }
    .stat-card-applications .stat-number { color: #8A6D2A; }
    .stat-card-applications.has-approved .stat-number { color: #2D6B56; }

    /* Quick actions */
    .quick-actions-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 12px;
    }
    .quick-action {
        display: flex; align-items: center; gap: 14px;
        padding: 14px 18px; background: var(--card-bg);
        border-radius: 10px; text-decoration: none;
        color: var(--primary-text);
        border: 1px solid var(--border-color);
        transition: all 0.2s ease;
    }
    .quick-action:hover {
        border-color: var(--accent-color);
        background: var(--accent-light);
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }
    .action-icon {
        font-size: 20px; flex-shrink: 0;
        width: 38px; height: 38px;
        display: flex; align-items: center; justify-content: center;
        background: var(--page-bg); border-radius: 9px;
    }
    .action-title { font-size: 14px; font-weight: 600; color: var(--primary-text); }
    .action-desc { font-size: 12px; color: var(--secondary-text); margin-top: 1px; }

    /* Dashboard row */
    .dashboard-row {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }
    .dashboard-col { min-width: 0; }

    /* Card */
    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        overflow: hidden;
        height: 100%;
        display: flex;
        flex-direction: column;
    }
    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        padding: 14px 20px;
        border-bottom: 1px solid var(--border-color);
        flex-wrap: wrap; gap: 8px;
    }
    .card-title {
        display: flex; align-items: center; gap: 9px;
        font-size: 14.5px; font-weight: 600;
        color: var(--primary-text); margin: 0;
    }
    .card-title-icon {
        width: 26px; height: 26px;
        display: inline-flex; align-items: center; justify-content: center;
        background: var(--page-bg); border-radius: 7px;
        font-size: 14px; flex-shrink: 0;
    }
    .card-body { padding: 18px 20px; flex: 1; }
    .attendance-dashboard-link { margin-top: 16px; }

    /* Internship detail */
    .internship-detail { display: flex; flex-direction: column; }
    .detail-item {
        display: flex; justify-content: space-between; gap: 12px;
        padding: 9px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 13.5px;
    }
    .detail-item:last-child { border-bottom: none; }
    .detail-label { color: var(--secondary-text); font-weight: 500; flex-shrink: 0; }
    .detail-value { color: var(--primary-text); font-weight: 500; text-align: right; }
    .contact-link { text-decoration: none; margin-left: 4px; }

    /* Timeline */
    .status-timeline {
        margin-top: 16px; padding-top: 16px;
        border-top: 1px solid var(--border-color);
    }
    .status-timeline h4 {
        font-size: 12px; font-weight: 700;
        color: var(--secondary-text); text-transform: uppercase;
        letter-spacing: 0.4px; margin: 0 0 12px 0;
    }
    .timeline-item {
        display: flex; gap: 12px; padding: 0 0 14px 0;
        position: relative;
    }
    .timeline-item::before {
        content: ''; position: absolute;
        left: 4px; top: 14px; bottom: -2px;
        width: 2px; background: var(--border-color);
    }
    .timeline-item:last-child { padding-bottom: 0; }
    .timeline-item:last-child::before { display: none; }
    .timeline-dot {
        width: 10px; height: 10px; border-radius: 50%;
        background: var(--accent-color); flex-shrink: 0; margin-top: 3px;
    }
    .timeline-content { flex: 1; }
    .timeline-status { font-weight: 600; color: var(--primary-text); font-size: 13.5px; }
    .timeline-date { font-size: 12px; color: var(--secondary-text); margin-top: 1px; }

    /* Pending internship */
    .pending-internship { display: flex; gap: 16px; align-items: flex-start; }
    .pending-icon {
        font-size: 28px; flex-shrink: 0;
        width: 48px; height: 48px;
        display: flex; align-items: center; justify-content: center;
        background: var(--page-bg); border-radius: 10px;
    }
    .pending-text h4 { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0 0 4px 0; }
    .pending-text p { font-size: 13.5px; color: var(--secondary-text); margin: 0 0 4px 0; line-height: 1.5; }
    .pending-meta { font-size: 12.5px; color: var(--secondary-text); }

    /* Evaluation detail */
    .evaluation-detail { display: flex; flex-direction: column; gap: 4px; }
    .evaluation-status-badge {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 6px 16px; border-radius: 50px;
        font-size: 13px; font-weight: 600;
        align-self: flex-start; margin-bottom: 8px;
    }
    .evaluation-status-badge.pending  { background: #FDF7EB; color: #8A6D2A; }
    .evaluation-status-badge.approved { background: #EDF7F3; color: #2D6B56; }
    .evaluation-status-badge.rejected { background: #FDF0ED; color: #8A4A3A; }
    .score-display { display: flex; align-items: center; gap: 8px; }
    .score-number { font-size: 17px; font-weight: 700; color: var(--primary-text); }
    .score-stars { font-size: 13px; letter-spacing: 1px; }
    .evaluation-pending-message,
    .evaluation-rejected-message {
        margin-top: 12px; padding: 12px 14px;
        border-radius: 8px; font-size: 13.5px; line-height: 1.5;
    }
    .evaluation-pending-message  { background: #FDF7EB; color: #8A6D2A; }
    .evaluation-rejected-message { background: #FDF0ED; color: #8A4A3A; }

    /* Lists */
    .report-list,
    .completed-list { display: flex; flex-direction: column; gap: 8px; }
    .report-item,
    .completed-item {
        display: flex; justify-content: space-between; align-items: center;
        padding: 12px 14px; background: var(--page-bg);
        border-radius: 8px; flex-wrap: wrap; gap: 8px;
    }
    .report-info,
    .completed-info { flex: 1; min-width: 160px; }
    .report-title,
    .completed-title { font-weight: 600; color: var(--primary-text); font-size: 13.5px; }
    .report-meta,
    .completed-meta {
        font-size: 12px; color: var(--secondary-text);
        display: flex; gap: 5px; flex-wrap: wrap; margin-top: 2px;
    }

    /* Status badge */
    .status-badge {
        display: inline-block; padding: 3px 11px; border-radius: 50px;
        font-size: 11px; font-weight: 600;
        text-transform: capitalize; white-space: nowrap;
    }
    .status-badge.pending     { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.in_progress { background: #EBF2FA; color: #2A4A6F; }
    .status-badge.completed   { background: #EDF7F3; color: #2D6B56; }
    .status-badge.submitted   { background: #FDF7EB; color: #8A6D2A; }
    .status-badge.reviewed    { background: #EDF7F3; color: #2D6B56; }
    .status-badge.approved    { background: #EDF7F3; color: #2D6B56; }
    .status-badge.under_review{ background: #FDF7EB; color: #8A6D2A; }
    .status-badge.rejected    { background: #FDF0ED; color: #8A4A3A; }

    /* Empty state */
    .empty-state-small { text-align: center; padding: 30px 12px; }
    .empty-state-small .empty-icon { font-size: 32px; margin-bottom: 10px; opacity: 0.4; }
    .empty-state-small p { color: var(--secondary-text); font-size: 13.5px; margin: 4px 0 12px 0; }
    .empty-state-small .text-muted { font-size: 12.5px; margin-bottom: 0; }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 9px 18px; border-radius: 8px;
        font-size: 13.5px; font-weight: 600;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.15s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary { background: var(--accent-color); color: #fff; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); }
    .btn-secondary { background: var(--card-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--page-bg); }
    .btn-success { background: var(--success); color: #fff; border-color: var(--success); }
    .btn-success:hover { background: #6BA68C; border-color: #6BA68C; }
    .btn-sm { padding: 6px 13px; font-size: 12px; }

    /* Responsive */
    @media (max-width: 1024px) {
        .dashboard-row { grid-template-columns: 1fr; }
    }
    @media (max-width: 768px) {
        .welcome-banner { flex-direction: column; align-items: flex-start; }
        .welcome-side { width: 100%; justify-content: flex-start; }

        .stats-grid { grid-template-columns: repeat(2, 1fr); }
        .quick-actions-grid { grid-template-columns: 1fr; }

        .placement-cta { flex-direction: column; text-align: center; }
        .placement-cta-icon { margin: 0 auto; }
        .placement-cta-actions { justify-content: center; margin-left: 0; }

        .placement-status-card { flex-direction: column; align-items: stretch; }
        .placement-status-left { flex-direction: column; text-align: center; }
        .placement-status-actions { justify-content: center; }

        .detail-item { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }

        .pending-internship { flex-direction: column; align-items: center; text-align: center; }

        .application-row { flex-direction: column; align-items: flex-start; }
        .app-row-right { width: 100%; justify-content: flex-start; }
    }
    @media (max-width: 480px) {
        .stats-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
        .stat-card { padding: 14px; gap: 10px; }
        .stat-icon { font-size: 20px; width: 38px; height: 38px; }
        .stat-number { font-size: 19px; }
        .stat-label { font-size: 11px; }
        .card-body { padding: 14px 16px; }
        .card-header { padding: 12px 16px; }
    }
</style>

<?php
require_once dirname(__DIR__) . '/includes/footer.php'; ?>