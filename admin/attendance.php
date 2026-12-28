<?php
$pageTitle = 'Attendance Reports';
$pageSubtitle = 'Attendance summary, student records, and charts';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/attendance_reporting.php';

$facultyId = getFacultyScope();
$isMainAdmin = isMainAdmin();
$schemaReady = attendanceWorkflowSchemaReady()
    && attendanceScheduleSettingsColumnsExist()
    && attendancePublicHolidaysTableExists();
$schedule = $schemaReady ? dbFetchOne(
    "SELECT start_date, end_date
     FROM internship_period_schedules
     WHERE is_current = 1
     ORDER BY schedule_id DESC
     LIMIT 1"
) : null;
$today = attendanceKampalaNow()->format('Y-m-d');
$periodStarted = $schedule && $today >= $schedule['start_date'];
$errors = [];
$report = [
    'rows' => [],
    'daily' => [],
    'distribution' => ['full_day' => 0, 'half_day' => 0, 'absent' => 0, 'excused' => 0],
    'average_attendance' => 0.0,
];
$filterOptions = ['programmes' => [], 'companies' => [], 'supervisors' => []];
$fromDate = $schedule ? $schedule['start_date'] : $today;
$toDate = $schedule ? min($today, $schedule['end_date']) : $today;
$filters = ['course' => '', 'employer_id' => 0, 'supervisor_id' => 0];
$barBy = isset($_GET['bar_by']) && is_string($_GET['bar_by']) && $_GET['bar_by'] === 'company'
    ? 'company'
    : 'student';
$dashboardSummary = getAttendanceDashboardSummary($facultyId);

if ($schemaReady && $schedule && $periodStarted) {
    $fromCandidate = isset($_GET['from_date']) && is_string($_GET['from_date'])
        ? trim($_GET['from_date'])
        : '';
    $toCandidate = isset($_GET['to_date']) && is_string($_GET['to_date'])
        ? trim($_GET['to_date'])
        : '';
    if ($fromCandidate !== '') {
        if (validateDate($fromCandidate) && $fromCandidate >= $schedule['start_date'] && $fromCandidate <= $today) {
            $fromDate = $fromCandidate;
        } else {
            $errors[] = 'The start date must be within the internship period and not in the future.';
        }
    }
    if ($toCandidate !== '') {
        if (validateDate($toCandidate) && $toCandidate <= $schedule['end_date'] && $toCandidate <= $today) {
            $toDate = $toCandidate;
        } else {
            $errors[] = 'The end date must be within the internship period and not in the future.';
        }
    }
    if ($fromDate > $toDate) {
        $errors[] = 'The report start date must not be after its end date.';
        $fromDate = $schedule['start_date'];
        $toDate = min($today, $schedule['end_date']);
    }

    $filters['course'] = isset($_GET['course']) && is_string($_GET['course'])
        ? trim($_GET['course'])
        : '';
    $employerFilter = filter_var($_GET['employer_id'] ?? null, FILTER_VALIDATE_INT);
    $supervisorFilter = filter_var($_GET['supervisor_id'] ?? null, FILTER_VALIDATE_INT);
    $filters['employer_id'] = $employerFilter !== false && $employerFilter > 0 ? $employerFilter : 0;
    $filters['supervisor_id'] = $supervisorFilter !== false && $supervisorFilter > 0 ? $supervisorFilter : 0;

    $filterOptions = getAttendanceReportFilterOptions(
        $schedule['start_date'],
        min($today, $schedule['end_date']),
        $facultyId
    );
    if ($fromDate <= $toDate) {
        $report = getAttendanceReportData($fromDate, $toDate, $facultyId, $filters);
    }
}

if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    if (!$schemaReady || !$schedule || !$periodStarted || $fromDate > $toDate || $errors) {
        http_response_code(400);
        exit('Attendance report is not available for the selected period.');
    }
    $report = getAttendanceReportData($fromDate, $toDate, $facultyId, $filters);
    $csvValue = static function ($value) {
        $text = (string)$value;
        if (preg_match('/^\s*[=+\-@]/', $text)) {
            $text = "'" . $text;
        }
        return '"' . str_replace('"', '""', $text) . '"';
    };
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="attendance_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv"');
    echo "\xEF\xBB\xBF";
    echo implode(',', [
        'Student', 'Student number', 'Programme', 'Company', 'Supervisor',
        'Full days', 'Half days', 'Missed days', 'Excused days', 'Working days', 'Attendance %', 'Missed %',
    ]) . "\r\n";
    foreach ($report['rows'] as $row) {
        echo implode(',', array_map($csvValue, [
            $row['full_name'],
            $row['student_number'],
            $row['programme'],
            $row['company_name'],
            $row['supervisor_names'],
            $row['full_days'],
            $row['half_days'],
            $row['absences'],
            $row['excused_days'],
            $row['working_days'],
            $row['working_days'] > 0 ? number_format((float)$row['attendance_percentage'], 2, '.', '') : '',
            $row['working_days'] > 0 ? number_format(100 - (float)$row['attendance_percentage'], 2, '.', '') : '',
        ])) . "\r\n";
    }
    exit;
}

$minimumAttendance = 75.0;
if ($schemaReady && $schedule) {
    $minimumAttendance = (float)dbFetchValue(
        "SELECT minimum_attendance_percentage
         FROM internship_period_schedules
         WHERE is_current = 1
         ORDER BY schedule_id DESC
         LIMIT 1"
    );
}
$barChartRows = [];
if ($barBy === 'company') {
    $companyTotals = [];
    foreach ($report['rows'] as $row) {
        foreach ($row['daily'] as $day) {
            if (empty($day['employer_id']) || $day['status'] === 'excused') {
                continue;
            }
            $companyId = (int)$day['employer_id'];
            if (!isset($companyTotals[$companyId])) {
                $companyTotals[$companyId] = [
                    'label' => $day['company_name'],
                    'score' => 0.0,
                    'working_days' => 0,
                ];
            }
            $companyTotals[$companyId]['working_days']++;
            if ($day['status'] === 'full_day') {
                $companyTotals[$companyId]['score']++;
            } elseif ($day['status'] === 'half_day') {
                $companyTotals[$companyId]['score'] += 0.5;
            }
        }
    }
    foreach ($companyTotals as $totals) {
        if ($totals['working_days'] > 0) {
            $barChartRows[] = [
                'label' => $totals['label'],
                'attendance' => ($totals['score'] / $totals['working_days']) * 100,
            ];
        }
    }
} else {
    foreach ($report['rows'] as $row) {
        if ($row['working_days'] > 0) {
            $barChartRows[] = [
                'label' => $row['full_name'] . ' (' . $row['student_number'] . ')',
                'attendance' => (float)$row['attendance_percentage'],
            ];
        }
    }
}
usort($barChartRows, static function ($left, $right) {
    return $left['attendance'] <=> $right['attendance'];
});
$barChartHeight = max(300, count($barChartRows) * 28);
$hasAttendanceDistribution = array_sum($report['distribution']) > 0;
$printFilters = [];
if ($filters['course'] !== '') {
    $printFilters[] = 'Programme: ' . $filters['course'];
}
foreach ($filterOptions['companies'] as $option) {
    if ((int)$option['employer_id'] === $filters['employer_id']) {
        $printFilters[] = 'Company: ' . $option['company_name'];
        break;
    }
}
foreach ($filterOptions['supervisors'] as $option) {
    if ((int)$option['supervisor_id'] === $filters['supervisor_id']) {
        $printFilters[] = 'Supervisor: ' . trim(($option['title'] ?? '') . ' ' . $option['full_name']);
        break;
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<main class="attendance-admin-page">
    <?php displayFlash(); ?>
    <header class="attendance-admin-heading">
        <div>
            <h1>Attendance reports</h1>
            <p><?php echo $isMainAdmin ? 'System-wide attendance overview.' : 'Attendance for your faculty only.'; ?></p>
        </div>
        <?php if (isFacultyAdmin()): ?>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/supervisor/attendance_review.php">Review attendance</a>
        <?php endif; ?>
    </header>

    <?php if ($errors): ?>
        <div class="alert alert-warning" role="status">
            <?php foreach (array_unique($errors) as $error): ?><p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p><?php endforeach; ?>
        </div>
    <?php endif; ?>
    <?php if (!$schemaReady): ?>
        <div class="alert alert-warning">Run the attendance workflow database migrations to enable attendance reports.</div>
    <?php elseif (!$schedule): ?>
        <div class="alert alert-info">Schedule an internship period to see attendance reports.</div>
    <?php elseif (!$periodStarted): ?>
        <div class="alert alert-info">Attendance reports will be available when the scheduled internship period begins.</div>
    <?php else: ?>
        <section class="attendance-summary-grid" aria-label="Attendance summary for today">
            <article class="attendance-summary-card">
                <strong><?php echo (int)$dashboardSummary['present_today']; ?></strong>
                <span>Present today</span>
            </article>
            <article class="attendance-summary-card">
                <strong><?php echo (int)$dashboardSummary['absent_today']; ?></strong>
                <span>Absent today</span>
            </article>
            <article class="attendance-summary-card attendance-summary-attention">
                <strong><?php echo (int)$dashboardSummary['needs_review']; ?></strong>
                <span>Needs review</span>
            </article>
            <article class="attendance-summary-card">
                <strong><?php echo number_format((float)$dashboardSummary['average_attendance'], 1); ?>%</strong>
                <span>Average attendance</span>
            </article>
        </section>

        <section class="attendance-admin-card attendance-filter-card">
            <form method="GET" class="attendance-filters">
                <label>Programme
                    <select class="form-control" name="course">
                        <option value="">All programmes</option>
                        <?php foreach ($filterOptions['programmes'] as $option): ?>
                            <option value="<?php echo htmlspecialchars($option['programme'], ENT_QUOTES, 'UTF-8'); ?>" <?php echo $filters['course'] === $option['programme'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($option['programme'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Company
                    <select class="form-control" name="employer_id">
                        <option value="">All companies</option>
                        <?php foreach ($filterOptions['companies'] as $option): ?>
                            <option value="<?php echo (int)$option['employer_id']; ?>" <?php echo $filters['employer_id'] === (int)$option['employer_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($option['company_name'], ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>Supervisor
                    <select class="form-control" name="supervisor_id">
                        <option value="">All supervisors</option>
                        <?php foreach ($filterOptions['supervisors'] as $option): ?>
                            <option value="<?php echo (int)$option['supervisor_id']; ?>" <?php echo $filters['supervisor_id'] === (int)$option['supervisor_id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(trim(($option['title'] ?? '') . ' ' . $option['full_name']), ENT_QUOTES, 'UTF-8'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label>From
                    <input class="form-control" type="date" name="from_date" min="<?php echo htmlspecialchars($schedule['start_date']); ?>"
                           max="<?php echo htmlspecialchars(min($today, $schedule['end_date'])); ?>" value="<?php echo htmlspecialchars($fromDate); ?>">
                </label>
                <label>To
                    <input class="form-control" type="date" name="to_date" min="<?php echo htmlspecialchars($schedule['start_date']); ?>"
                           max="<?php echo htmlspecialchars(min($today, $schedule['end_date'])); ?>" value="<?php echo htmlspecialchars($toDate); ?>">
                </label>
                <label>Bar chart
                    <select class="form-control" name="bar_by">
                        <option value="student" <?php echo $barBy === 'student' ? 'selected' : ''; ?>>By student</option>
                        <option value="company" <?php echo $barBy === 'company' ? 'selected' : ''; ?>>By company</option>
                    </select>
                </label>
                <div class="attendance-filter-actions">
                    <button class="btn btn-primary" type="submit">Apply filters</button>
                    <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/attendance.php">Reset</a>
                    <?php
                    $exportQuery = http_build_query([
                        'course' => $filters['course'],
                        'employer_id' => $filters['employer_id'],
                        'supervisor_id' => $filters['supervisor_id'],
                        'bar_by' => $barBy,
                        'from_date' => $fromDate,
                        'to_date' => $toDate,
                        'export' => 'csv',
                    ]);
                    ?>
                    <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/attendance.php?<?php echo htmlspecialchars($exportQuery, ENT_QUOTES, 'UTF-8'); ?>">Download CSV</a>
                </div>
            </form>
        </section>

        <section class="attendance-admin-card">
            <div class="attendance-section-heading">
                <div>
                    <h2>Attendance by student</h2>
                    <p>Attendance percentage = (full days + half days × 0.5) ÷ eligible working days. Missed percentage is the remaining share. Weekends, public holidays, and excused days are excluded.</p>
                </div>
                <div class="attendance-report-actions">
                    <span>Minimum: <?php echo number_format($minimumAttendance, 2); ?>%</span>
                    <?php if ($report['rows']): ?>
                        <button class="btn btn-secondary attendance-print-button" type="button" onclick="window.print()">Print class report</button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="attendance-print-meta">
                <strong>Attendance class report</strong>
                <span><?php echo htmlspecialchars($isMainAdmin ? 'All faculties' : ($report['rows'][0]['faculty_name'] ?? 'Faculty ' . (int)$facultyId), ENT_QUOTES, 'UTF-8'); ?></span>
                <span>Period: <?php echo htmlspecialchars(formatDate($fromDate, 'd M Y')); ?> – <?php echo htmlspecialchars(formatDate($toDate, 'd M Y')); ?></span>
                <span>Filters: <?php echo htmlspecialchars($printFilters ? implode(' · ', $printFilters) : 'All programmes, companies, and supervisors', ENT_QUOTES, 'UTF-8'); ?></span>
            </div>
            <?php if (!$report['rows']): ?>
                <p class="attendance-empty">No internship records match the selected filters.</p>
            <?php else: ?>
                <div class="attendance-table-wrap">
                    <table class="attendance-report-table">
                        <thead>
                            <tr>
                                <th>Student</th>
                                <th>Programme</th>
                                <th>Company</th>
                                <th>Full days</th>
                                <th>Half days</th>
                                <th>Missed days</th>
                                <th>Excused</th>
                                <th>Attendance %</th>
                                <th>Missed %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($report['rows'] as $row): ?>
                                <?php
                                $studentQuery = http_build_query([
                                    'student_id' => (int)$row['student_id'],
                                    'from_date' => $fromDate,
                                    'to_date' => $toDate,
                                    'course' => $filters['course'],
                                    'employer_id' => $filters['employer_id'],
                                    'supervisor_id' => $filters['supervisor_id'],
                                    'bar_by' => $barBy,
                                ]);
                                $belowMinimum = $row['working_days'] > 0 && $row['attendance_percentage'] < $minimumAttendance;
                                ?>
                                <tr class="<?php echo $belowMinimum ? 'attendance-below-minimum' : ''; ?>">
                                    <td>
                                        <a href="<?php echo BASE_URL; ?>/admin/attendance_student.php?<?php echo htmlspecialchars($studentQuery, ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars($row['full_name'], ENT_QUOTES, 'UTF-8'); ?>
                                        </a>
                                        <small><?php echo htmlspecialchars($row['student_number']); ?></small>
                                    </td>
                                    <td><?php echo htmlspecialchars($row['programme'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($row['company_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo (int)$row['full_days']; ?></td>
                                    <td><?php echo (int)$row['half_days']; ?></td>
                                    <td><?php echo (int)$row['absences']; ?></td>
                                    <td><?php echo (int)$row['excused_days']; ?></td>
                                    <td><strong><?php echo $row['working_days'] > 0 ? number_format((float)$row['attendance_percentage'], 1) . '%' : '—'; ?></strong>
                                        <?php if ($belowMinimum): ?><span class="attendance-below-label">Below minimum</span><?php endif; ?>
                                    </td>
                                    <td><?php echo $row['working_days'] > 0 ? number_format(100 - (float)$row['attendance_percentage'], 1) . '%' : '—'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="attendance-chart-grid" aria-label="Attendance charts">
            <article class="attendance-admin-card attendance-chart-card">
                <h2>Daily attendance rate</h2>
                <?php if (!$report['rows'] || !$report['daily']): ?>
                    <p class="attendance-empty">No data is available for this chart.</p>
                <?php else: ?>
                    <div class="attendance-chart-wrap"><canvas id="attendance-daily-chart" aria-label="Daily attendance rate line chart"></canvas></div>
                <?php endif; ?>
            </article>
            <article class="attendance-admin-card attendance-chart-card">
                <h2>Attendance percentage by <?php echo $barBy === 'company' ? 'company' : 'student'; ?></h2>
                <?php if (!$barChartRows): ?>
                    <p class="attendance-empty">No data is available for this chart.</p>
                <?php else: ?>
                    <div class="attendance-chart-wrap" style="height: <?php echo $barChartHeight; ?>px"><canvas id="attendance-bar-chart" aria-label="Attendance percentage bar chart"></canvas></div>
                <?php endif; ?>
            </article>
            <article class="attendance-admin-card attendance-chart-card">
                <h2>Attendance day types</h2>
                <?php if (!$hasAttendanceDistribution): ?>
                    <p class="attendance-empty">No attendance data is available for this chart.</p>
                <?php else: ?>
                    <div class="attendance-chart-wrap attendance-doughnut-wrap"><canvas id="attendance-doughnut-chart" aria-label="Attendance day types doughnut chart"></canvas></div>
                <?php endif; ?>
            </article>
        </section>
    <?php endif; ?>
</main>

<style>
    .attendance-admin-page { max-width: 1280px; margin: 0 auto; padding: 8px 0 32px; }
    .attendance-admin-heading, .attendance-section-heading { align-items: flex-start; display: flex; flex-wrap: wrap; gap: 14px; justify-content: space-between; }
    .attendance-admin-heading { margin-bottom: 20px; }
    .attendance-admin-heading h1, .attendance-section-heading h2 { color: var(--primary-text); margin: 0 0 7px; }
    .attendance-admin-heading p, .attendance-section-heading p { color: var(--secondary-text); line-height: 1.5; margin: 0; }
    .attendance-summary-grid { display: grid; gap: 12px; grid-template-columns: repeat(4, minmax(0, 1fr)); margin-bottom: 18px; }
    .attendance-summary-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 10px; display: flex; flex-direction: column; gap: 5px; padding: 17px; }
    .attendance-summary-card strong { color: var(--primary-text); font-size: 26px; }
    .attendance-summary-card span { color: var(--secondary-text); font-size: 13px; }
    .attendance-summary-attention { border-color: var(--warning); }
    .attendance-admin-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; margin-bottom: 18px; padding: 22px; }
    .attendance-filters { align-items: end; display: grid; gap: 12px; grid-template-columns: repeat(6, minmax(120px, 1fr)); }
    .attendance-filters label { color: var(--primary-text); display: grid; font-size: 13px; font-weight: 600; gap: 6px; }
    .attendance-filter-actions { display: flex; flex-wrap: wrap; gap: 8px; grid-column: 1 / -1; }
    .attendance-section-heading { margin-bottom: 16px; }
    .attendance-section-heading h2 { font-size: 19px; }
    .attendance-section-heading p { font-size: 13px; max-width: 760px; }
    .attendance-section-heading > span { color: var(--primary-text); font-size: 13px; font-weight: 600; }
    .attendance-report-actions { align-items: center; display: flex; flex-wrap: wrap; gap: 10px; }
    .attendance-report-actions > span { color: var(--primary-text); font-size: 13px; font-weight: 600; }
    .attendance-print-meta { color: var(--secondary-text); display: grid; font-size: 12px; gap: 4px; margin: 0 0 14px; }
    .attendance-print-meta strong { color: var(--primary-text); font-size: 15px; }
    .attendance-table-wrap { overflow-x: auto; }
    .attendance-report-table { border-collapse: collapse; min-width: 900px; width: 100%; }
    .attendance-report-table th, .attendance-report-table td { border-bottom: 1px solid var(--border-color); padding: 11px 9px; text-align: left; vertical-align: top; }
    .attendance-report-table th { color: var(--secondary-text); font-size: 12px; white-space: nowrap; }
    .attendance-report-table td small { color: var(--secondary-text); display: block; margin-top: 4px; }
    .attendance-report-table a { color: var(--accent-color); font-weight: 600; }
    .attendance-below-minimum { background: #fff7f4; }
    .attendance-below-label { color: #9c4b35; display: block; font-size: 11px; margin-top: 4px; }
    .attendance-empty { color: var(--secondary-text); padding: 14px 0; }
    .attendance-chart-grid { display: grid; gap: 16px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .attendance-chart-card { min-width: 0; }
    .attendance-chart-card h2 { color: var(--primary-text); font-size: 17px; margin: 0 0 12px; }
    .attendance-chart-wrap { height: 300px; position: relative; }
    .attendance-doughnut-wrap { margin: 0 auto; max-width: 380px; }
    @media (max-width: 900px) { .attendance-summary-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } .attendance-filters { grid-template-columns: repeat(2, minmax(0, 1fr)); } .attendance-chart-grid { grid-template-columns: 1fr; } }
    @media (max-width: 600px) { .attendance-admin-page { padding: 0 12px 24px; } .attendance-admin-card { padding: 17px 13px; } .attendance-filters { grid-template-columns: 1fr; } .attendance-summary-card { padding: 13px; } .attendance-summary-card strong { font-size: 22px; } .attendance-filter-actions { grid-column: auto; } }
    @media print {
        @page { size: landscape; margin: 12mm; }
        .attendance-admin-page { max-width: none; padding: 0; }
        .attendance-filter-card, .attendance-summary-grid, .attendance-chart-grid, .attendance-print-button, .attendance-admin-heading a, .site-footer { display: none !important; }
        .attendance-admin-heading { margin-bottom: 10px; }
        .attendance-admin-card { border: 0; margin: 0; padding: 0; }
        .attendance-report-table { min-width: 0; width: 100%; }
        .attendance-report-table th, .attendance-report-table td { color: #111; font-size: 9pt; padding: 6px; }
        .attendance-report-table thead { display: table-header-group; }
        .attendance-report-table tr { break-inside: avoid; }
        .attendance-below-minimum { background: #fff !important; }
        .attendance-below-label { color: #111; }
    }
</style>

<?php if ($schemaReady && $schedule && $periodStarted): ?>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        var textColor = getComputedStyle(document.body).getPropertyValue('--secondary-text').trim() || '#6B7789';
        var borderColor = getComputedStyle(document.body).getPropertyValue('--border-color').trim() || '#E3E9F0';
        var daily = <?php echo json_encode($report['daily'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var bars = <?php echo json_encode($barChartRows, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var distribution = <?php echo json_encode(array_values($report['distribution']), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
        var dailyCanvas = document.getElementById('attendance-daily-chart');
        if (dailyCanvas) {
            new Chart(dailyCanvas, {
                type: 'line',
                data: {
                    labels: daily.map(function (item) { return item.date; }),
                    datasets: [{
                        label: 'Attendance rate',
                        data: daily.map(function (item) { return item.attendance_rate; }),
                        borderColor: '#3E6291',
                        backgroundColor: 'rgba(62, 98, 145, 0.12)',
                        fill: true,
                        tension: 0.25,
                        spanGaps: false
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        y: { min: 0, max: 100, ticks: { color: textColor, callback: function (value) { return value + '%'; } }, grid: { color: borderColor } },
                        x: { ticks: { color: textColor, maxRotation: 45, autoSkip: true }, grid: { display: false } }
                    },
                    plugins: { legend: { labels: { color: textColor } } }
                }
            });
        }
        var barCanvas = document.getElementById('attendance-bar-chart');
        if (barCanvas) {
            new Chart(barCanvas, {
                type: 'bar',
                data: {
                    labels: bars.map(function (item) { return item.label; }),
                    datasets: [{
                        label: 'Attendance %',
                        data: bars.map(function (item) { return item.attendance; }),
                        backgroundColor: '#6B7FA8',
                        borderRadius: 4
                    }]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: {
                        x: { min: 0, max: 100, ticks: { color: textColor, callback: function (value) { return value + '%'; } }, grid: { color: borderColor } },
                        y: { reverse: true, ticks: { color: textColor, autoSkip: false }, grid: { display: false } }
                    },
                    plugins: { legend: { display: false } }
                }
            });
        }
        var doughnutCanvas = document.getElementById('attendance-doughnut-chart');
        if (doughnutCanvas) {
            new Chart(doughnutCanvas, {
                type: 'doughnut',
                data: {
                    labels: ['Full day', 'Half day', 'Absent', 'Excused'],
                    datasets: [{
                        data: distribution,
                        backgroundColor: ['#7FB69E', '#6B7FA8', '#D08770', '#B8C2CE'],
                        borderColor: '#FFFFFF',
                        borderWidth: 2
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { color: textColor, padding: 16 } } }
                }
            });
        }
    });
    </script>
<?php endif; ?>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
