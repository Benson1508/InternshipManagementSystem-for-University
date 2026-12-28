<?php
$pageTitle = 'Student Attendance';
$pageSubtitle = 'Daily attendance history for a selected student';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/attendance_reporting.php';

$facultyId = getFacultyScope();
$studentId = filter_var($_GET['student_id'] ?? null, FILTER_VALIDATE_INT);
$schemaReady = attendanceWorkflowSchemaReady() && attendanceScheduleSettingsColumnsExist();
$today = attendanceKampalaNow()->format('Y-m-d');
$schedule = $schemaReady ? dbFetchOne(
    "SELECT start_date, end_date
     FROM internship_period_schedules
     WHERE is_current = 1
     ORDER BY schedule_id DESC
     LIMIT 1"
) : null;
$startDate = $schedule ? $schedule['start_date'] : $today;
$endDate = $schedule ? min($today, $schedule['end_date']) : $today;
if (isset($_GET['from_date']) && is_string($_GET['from_date'])
    && validateDate($_GET['from_date'])
    && $_GET['from_date'] >= $startDate
    && $_GET['from_date'] <= $today) {
    $startDate = $_GET['from_date'];
}
if (isset($_GET['to_date']) && is_string($_GET['to_date'])
    && validateDate($_GET['to_date'])
    && $_GET['to_date'] <= $endDate) {
    $endDate = $_GET['to_date'];
}
$filters = ['student_id' => $studentId !== false && $studentId > 0 ? $studentId : 0];
$filterNames = ['course' => 'course', 'employer_id' => 'employer_id', 'supervisor_id' => 'supervisor_id'];
foreach ($filterNames as $queryKey => $filterKey) {
    if ($queryKey === 'course') {
        $filters[$filterKey] = isset($_GET[$queryKey]) && is_string($_GET[$queryKey]) ? trim($_GET[$queryKey]) : '';
    } else {
        $value = filter_var($_GET[$queryKey] ?? null, FILTER_VALIDATE_INT);
        $filters[$filterKey] = $value !== false && $value > 0 ? $value : 0;
    }
}
$report = $schemaReady && $schedule && $startDate <= $endDate && $filters['student_id'] > 0
    ? getAttendanceReportData($startDate, $endDate, $facultyId, $filters)
    : ['rows' => []];
$student = $report['rows'][0] ?? null;
$backQuery = http_build_query([
    'from_date' => $startDate,
    'to_date' => $endDate,
    'course' => $filters['course'],
    'employer_id' => $filters['employer_id'],
    'supervisor_id' => $filters['supervisor_id'],
    'bar_by' => isset($_GET['bar_by']) && $_GET['bar_by'] === 'company' ? 'company' : 'student',
]);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<main class="attendance-student-page">
    <div class="attendance-student-actions attendance-screen-only">
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/attendance.php?<?php echo htmlspecialchars($backQuery, ENT_QUOTES, 'UTF-8'); ?>">Back to attendance reports</a>
        <?php if ($student): ?>
            <button class="btn btn-primary" type="button" onclick="window.print()">Print individual report</button>
        <?php endif; ?>
    </div>
    <?php if (!$schemaReady): ?>
        <div class="alert alert-warning">Attendance reports are not enabled. Contact an administrator.</div>
    <?php elseif (!$student): ?>
        <div class="alert alert-warning">The student was not found in your administrator scope or has no matching internship for these dates.</div>
    <?php else: ?>
        <section class="attendance-student-card">
            <h1><?php echo htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8'); ?></h1>
            <p><?php echo htmlspecialchars($student['student_number']); ?> ·
                <?php echo htmlspecialchars($student['programme'], ENT_QUOTES, 'UTF-8'); ?> ·
                <?php echo htmlspecialchars($student['company_name'], ENT_QUOTES, 'UTF-8'); ?>
            </p>
            <div class="attendance-print-meta">
                <strong>Individual student attendance report</strong>
                <span>Period: <?php echo htmlspecialchars(formatDate($startDate, 'd M Y')); ?> – <?php echo htmlspecialchars(formatDate($endDate, 'd M Y')); ?></span>
                <span>Faculty: <?php echo htmlspecialchars($student['faculty_name'], ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
        </section>
        <section class="attendance-student-summary" aria-label="Attendance totals">
            <article><span>Attendance</span><strong><?php echo $student['working_days'] > 0 ? number_format((float)$student['attendance_percentage'], 1) . '%' : '—'; ?></strong></article>
            <article><span>Missed days</span><strong><?php echo (int)$student['absences']; ?></strong></article>
            <article><span>Missed percentage</span><strong><?php echo $student['working_days'] > 0 ? number_format(100 - (float)$student['attendance_percentage'], 1) . '%' : '—'; ?></strong></article>
            <article><span>Full days</span><strong><?php echo (int)$student['full_days']; ?></strong></article>
            <article><span>Half days</span><strong><?php echo (int)$student['half_days']; ?></strong></article>
            <article><span>Excused days</span><strong><?php echo (int)$student['excused_days']; ?></strong></article>
            <article><span>Working days counted</span><strong><?php echo (int)$student['working_days']; ?></strong></article>
        </section>
        <section class="attendance-student-card">
            <h2>Daily attendance</h2>
            <div class="attendance-table-wrap">
                <table class="attendance-history-table">
                    <thead>
                        <tr><th>Date</th><th>Status</th><th>Check in</th><th>Check-in distance</th><th>Check out</th><th>Check-out distance</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_reverse($student['daily'], true) as $date => $entry): ?>
                            <tr>
                                <td><?php echo htmlspecialchars(formatDate($date, 'd M Y')); ?></td>
                                <td>
                                    <span class="attendance-status-pill status-<?php echo htmlspecialchars($entry['status']); ?>">
                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $entry['status']))); ?>
                                    </span>
                                    <?php if ($entry['review_decision'] === 'pending'): ?><small>Supervisor review pending</small><?php endif; ?>
                                </td>
                                <td><?php echo $entry['check_in_at'] ? htmlspecialchars(formatDateTime($entry['check_in_at'], 'H:i')) : '—'; ?></td>
                                <td><?php echo $entry['check_in_distance_m'] !== null ? number_format((float)$entry['check_in_distance_m'], 0) . ' m' : '—'; ?></td>
                                <td><?php echo $entry['check_out_at'] ? htmlspecialchars(formatDateTime($entry['check_out_at'], 'H:i')) : '—'; ?></td>
                                <td><?php echo $entry['check_out_distance_m'] !== null ? number_format((float)$entry['check_out_distance_m'], 0) . ' m' : '—'; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</main>

<style>
    .attendance-student-page { max-width: 1150px; margin: 0 auto; padding: 8px 0 32px; }
    .attendance-student-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; margin-top: 18px; padding: 22px; }
    .attendance-student-card h1, .attendance-student-card h2 { color: var(--primary-text); margin: 0 0 10px; }
    .attendance-student-card h2 { font-size: 19px; }
    .attendance-student-card p { color: var(--secondary-text); margin: 0; }
    .attendance-student-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .attendance-print-meta { color: var(--secondary-text); display: grid; font-size: 12px; gap: 4px; margin-top: 16px; }
    .attendance-print-meta strong { color: var(--primary-text); font-size: 15px; }
    .attendance-student-summary { display: grid; gap: 10px; grid-template-columns: repeat(3, minmax(0, 1fr)); margin-top: 18px; }
    .attendance-student-summary article { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px; display: flex; flex-direction: column; gap: 5px; padding: 14px; }
    .attendance-student-summary span { color: var(--secondary-text); font-size: 12px; }
    .attendance-student-summary strong { color: var(--primary-text); font-size: 20px; }
    .attendance-table-wrap { overflow-x: auto; }
    .attendance-history-table { border-collapse: collapse; min-width: 720px; width: 100%; }
    .attendance-history-table th, .attendance-history-table td { border-bottom: 1px solid var(--border-color); padding: 11px 9px; text-align: left; }
    .attendance-history-table th { color: var(--secondary-text); font-size: 12px; }
    .attendance-history-table small { color: var(--secondary-text); display: block; margin-top: 4px; }
    .attendance-status-pill { border-radius: 999px; display: inline-block; font-size: 12px; padding: 4px 9px; }
    .status-full_day { background: #e7f4ed; color: #256344; }
    .status-half_day { background: #eef3fb; color: #385b8a; }
    .status-absent { background: #f9e9e5; color: #8d4937; }
    .status-excused { background: #edf0f4; color: #596778; }
    .status-needs_review { background: #fff1d6; color: #75530d; }
    @media (max-width: 600px) { .attendance-student-page { padding: 0 12px 24px; } .attendance-student-card { padding: 17px 13px; } .attendance-student-summary { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    @media print {
        @page { size: portrait; margin: 12mm; }
        .attendance-student-page { max-width: none; padding: 0; }
        .attendance-screen-only, .site-footer { display: none !important; }
        .attendance-student-card, .attendance-student-summary article { background: #fff; border: 0; margin: 0; padding: 8px 0; }
        .attendance-student-summary { grid-template-columns: repeat(3, minmax(0, 1fr)); margin: 10px 0; }
        .attendance-student-card h1, .attendance-student-card h2, .attendance-student-card p, .attendance-print-meta, .attendance-student-summary span, .attendance-student-summary strong, .attendance-history-table th, .attendance-history-table td { color: #111 !important; }
        .attendance-table-wrap { overflow: visible; }
        .attendance-history-table { min-width: 0; width: 100%; }
        .attendance-history-table th, .attendance-history-table td { font-size: 9pt; padding: 6px; }
        .attendance-history-table thead { display: table-header-group; }
        .attendance-history-table tr { break-inside: avoid; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
