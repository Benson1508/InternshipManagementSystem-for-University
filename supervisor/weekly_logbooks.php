<?php
// supervisor/weekly_logbooks.php - Weekly logbooks submitted by assigned students.

$pageTitle = 'Weekly Logbooks';
$pageSubtitle = 'Online weekly records submitted by your assigned students';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'supervisor');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';

$supervisor = dbFetchOne('SELECT supervisor_id FROM university_supervisors WHERE user_id = ?', [(int)$_SESSION['user_id']]);
if (!$supervisor) {
    setFlash('error', 'Supervisor profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$reports = dbFetchAll(
    "SELECT r.report_id, r.title, r.submission_date, r.status,
            s.full_name AS student_name, s.student_number,
            i.title AS internship_title, e.company_name
     FROM internship_reports r
     JOIN students s ON s.student_id = r.student_id
     JOIN internships i ON i.internship_id = r.internship_id
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
       AND sa.supervisor_id = ? AND sa.status = 'active'
     WHERE r.report_type = 'other'
       AND r.title LIKE 'Weekly Logbook - Week %'
       AND r.file_path LIKE 'weekly_logbook_%'
       AND i.is_deleted = 0
     ORDER BY r.submission_date DESC",
    [(int)$supervisor['supervisor_id']]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="weekly-logbooks-page">
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/supervisor/dashboard.php" class="btn btn-secondary">Back to Dashboard</a>
    </div>
    <?php if ($reports): ?>
        <div class="card table-wrapper">
            <table>
                <thead><tr><th>Student</th><th>Internship</th><th>Company</th><th>Week</th><th>Submitted</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($reports as $report): ?>
                    <tr>
                        <td><strong><?php echo htmlspecialchars($report['student_name']); ?></strong><small><?php echo htmlspecialchars($report['student_number']); ?></small></td>
                        <td><?php echo htmlspecialchars($report['internship_title']); ?></td>
                        <td><?php echo htmlspecialchars($report['company_name']); ?></td>
                        <td><?php echo htmlspecialchars(str_replace('Weekly Logbook - ', '', $report['title'])); ?></td>
                        <td><?php echo htmlspecialchars(formatDateTime($report['submission_date'])); ?></td>
                        <td class="actions">
                            <a class="btn btn-primary btn-sm" href="<?php echo BASE_URL; ?>/supervisor/view_weekly_logbook.php?id=<?php echo (int)$report['report_id']; ?>">Read Online</a>
                            <a class="btn btn-secondary btn-sm" href="<?php echo BASE_URL; ?>/supervisor/download_weekly_logbook.php?id=<?php echo (int)$report['report_id']; ?>">Download</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php else: ?>
        <div class="card empty-state"><h2>No weekly logbooks yet</h2><p>Logbooks submitted by students currently assigned to you will appear here.</p></div>
    <?php endif; ?>
</div>

<style>
.weekly-logbooks-page{max-width:1200px;margin:0 auto}.page-header-actions{display:flex;justify-content:flex-end;margin-bottom:16px}
.card{background:var(--card-bg);border:1px solid var(--border-color);border-radius:12px;overflow:hidden}.table-wrapper{overflow-x:auto}
table{width:100%;border-collapse:collapse}th,td{text-align:left;padding:13px 15px;border-bottom:1px solid var(--border-color);vertical-align:middle}
th{background:var(--page-bg);font-size:12px;color:var(--secondary-text);text-transform:uppercase}td small{display:block;color:var(--secondary-text);margin-top:3px}
.actions{display:flex;gap:7px;flex-wrap:wrap}.btn{display:inline-flex;padding:8px 11px;border-radius:6px;text-decoration:none;font-weight:600}
.btn-sm{font-size:12px}.btn-primary{background:var(--accent-color);color:#fff}.btn-secondary{background:var(--page-bg);color:var(--primary-text);border:1px solid var(--border-color)}
.empty-state{padding:30px;text-align:center}.empty-state p{color:var(--secondary-text)}
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
