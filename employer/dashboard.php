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

// Pending applications count
$pendingApplicationsCount = dbFetchValue(
    "SELECT COUNT(*) FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     WHERE o.employer_id = ? AND a.status = 'submitted'",
    [$employerId]
) ?: 0;

// Newest few pending applications for the section below
$pendingApplications = dbFetchAll(
    "SELECT a.application_id, a.submitted_at,
            s.full_name AS student_name, s.student_number, s.course,
            o.opportunity_id, o.title AS opportunity_title
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN students s                 ON a.student_id     = s.student_id
     WHERE o.employer_id = ? AND a.status = 'submitted'
     ORDER BY a.submitted_at DESC
     LIMIT 5",
    [$employerId]
);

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
            (SELECT COUNT(*) FROM internship_reports r WHERE r.internship_id = i.internship_id) as report_count
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     WHERE i.employer_id = ? AND i.is_deleted = 0
     ORDER BY i.status = 'in_progress' DESC, i.start_date ASC",
    [$employerId]
);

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
     ORDER BY e.submitted_at DESC",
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
     WHERE e.employer_id = ? AND e.status != 'pending'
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
        <div class="stat-card stat-card-primary">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['total_students'] ?? 0); ?></div>
                <div class="stat-label">Total Students</div>
            </div>
        </div>

        <div class="stat-card stat-card-info">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['active_students'] ?? 0); ?></div>
                <div class="stat-label">Active Internships</div>
            </div>
        </div>

        <div class="stat-card stat-card-success">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['completed_internships'] ?? 0); ?></div>
                <div class="stat-label">Completed</div>
            </div>
        </div>

        <div class="stat-card stat-card-attention<?php echo $pendingApplicationsCount > 0 ? ' has-attention' : ''; ?>">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($pendingApplicationsCount); ?></div>
                <div class="stat-label">Pending Applications</div>
            </div>
        </div>

        <div class="stat-card stat-card-warning">
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($stats['evaluations_submitted'] ?? 0); ?></div>
                <div class="stat-label">Evaluations Submitted</div>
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
                                                <?php if (!empty($student['evaluation_count'])): ?>
                                                    <div class="evaluation-count"><?php echo (int)$student['evaluation_count']; ?> evaluations</div>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="action-buttons">
                                                <a href="<?php echo BASE_URL; ?>/employer/evaluate_student.php?student_id=<?php echo (int)($student['student_id'] ?? 0); ?>"
                                                   class="btn btn-sm btn-primary" title="Evaluate">
                                                    Evaluate
                                                </a>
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
                    <span class="card-subtitle">Awaiting admin approval</span>
                    <?php if (count($pendingEvaluations) > 0): ?>
                        <span class="badge badge-warning"><?php echo count($pendingEvaluations); ?></span>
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
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">
                        <span>No pending evaluations</span>
                    </div>
                <?php endif; ?>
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
                                    <span class="history-detail">Score: <?php echo number_format((float)($eval['overall_score'] ?? 0), 1); ?></span>
                                </div>
                                <div class="history-status">
                                    <span class="status-badge <?php echo htmlspecialchars($eval['status'] ?? ''); ?>">
                                        <?php echo ucfirst(htmlspecialchars($eval['status'] ?? '')); ?>
                                    </span>
                                    <span class="history-time"><?php echo formatDate($eval['submitted_at'] ?? null, 'd M Y'); ?></span>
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