<?php
// admin/analytics.php - Admin Analytics Dashboard
// Scoped: a faculty admin only sees analytics for their own faculty.
// Main admins see everything, unfiltered.

$pageTitle = 'Analytics Dashboard';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// ============================================
// Faculty scope
// ============================================
$facultyId   = getFacultyScope();       // null for main admin, int for faculty admin
$isMainAdmin = ($facultyId === null);

$pageSubtitle = $isMainAdmin
    ? 'Comprehensive analytics and insights for the internship management system'
    : 'Analytics for your faculty only';

// ============================================
// Filters
//   - Faculty admins are forced to their own faculty
//   - Main admins can pick from a dropdown
// ============================================
$yearFilter = isset($_GET['year']) ? (int)$_GET['year'] : (int)date('Y');

$facultyFilter = null;
if ($isMainAdmin) {
    $facultyFilter = isset($_GET['faculty']) && $_GET['faculty'] !== ''
        ? (int)$_GET['faculty']
        : null;
} else {
    $facultyFilter = (int)$facultyId;
}

// Faculties for filter dropdown (main admin only)
$faculties = [];
if ($isMainAdmin) {
    $faculties = dbFetchAll("SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name");
}

// ============================================
// Faculty filter fragments
//   $facultyWhere  — appended to WHERE clauses that JOIN students s
//   $facultyParams — the corresponding params
// ============================================
$facultyWhere  = '';
$facultyParams = [];
if ($facultyFilter) {
    $facultyWhere = ' AND s.faculty_id = ?';
    $facultyParams[] = $facultyFilter;
}

// ============================================
// 1. Overall statistics
// ============================================

// Total employers — for a faculty admin, count only employers who have
// (or had) an internship with a student in their faculty. For a main
// admin, count all employers.
if ($facultyFilter) {
    $totalEmployers = dbFetchValue(
        "SELECT COUNT(DISTINCT e.employer_id)
         FROM employers e
         JOIN internships i ON e.employer_id = i.employer_id AND i.is_deleted = 0
         JOIN students s ON i.student_id = s.student_id
         WHERE s.faculty_id = ?",
        [$facultyFilter]
    );
} else {
    $totalEmployers = dbFetchValue("SELECT COUNT(*) FROM employers");
}

$overallStats = [
    'total_students' => dbFetchValue(
        "SELECT COUNT(*) FROM students s WHERE 1=1" . $facultyWhere,
        $facultyParams
    ),
    'total_employers' => $totalEmployers,
    'total_internships' => dbFetchValue(
        "SELECT COUNT(*) FROM internships i
         JOIN students s ON i.student_id = s.student_id
         WHERE i.is_deleted = 0" . $facultyWhere,
        $facultyParams
    ),
    'total_evaluations' => dbFetchValue(
        "SELECT COUNT(*) FROM evaluations e
         JOIN students s ON e.student_id = s.student_id
         WHERE 1=1" . $facultyWhere,
        $facultyParams
    ),
    'total_reports' => dbFetchValue(
        "SELECT COUNT(*) FROM internship_reports r
         JOIN students s ON r.student_id = s.student_id
         WHERE 1=1" . $facultyWhere,
        $facultyParams
    ),
];

// ============================================
// 2. Status breakdown
// ============================================
$statusStats = [
    'internships' => dbFetchAll(
        "SELECT i.status, COUNT(*) as count
         FROM internships i
         JOIN students s ON i.student_id = s.student_id
         WHERE i.is_deleted = 0" . $facultyWhere . "
         GROUP BY i.status",
        $facultyParams
    ),
    'evaluations' => dbFetchAll(
        "SELECT e.status, COUNT(*) as count
         FROM evaluations e
         JOIN students s ON e.student_id = s.student_id
         WHERE 1=1" . $facultyWhere . "
         GROUP BY e.status",
        $facultyParams
    ),
    'reports' => dbFetchAll(
        "SELECT r.status, COUNT(*) as count
         FROM internship_reports r
         JOIN students s ON r.student_id = s.student_id
         WHERE 1=1" . $facultyWhere . "
         GROUP BY r.status",
        $facultyParams
    ),
];

// ============================================
// 3. Yearly trends (monthly breakdown, scoped)
// ============================================
$yearlyData = [];
for ($month = 1; $month <= 12; $month++) {
    $monthName = date('M', mktime(0, 0, 0, $month, 1, $yearFilter));

    $internships = dbFetchValue(
        "SELECT COUNT(*) FROM internships i
         JOIN students s ON i.student_id = s.student_id
         WHERE YEAR(i.created_at) = ? AND MONTH(i.created_at) = ? AND i.is_deleted = 0" . $facultyWhere,
        array_merge([$yearFilter, $month], $facultyParams)
    );

    $students = dbFetchValue(
        "SELECT COUNT(*) FROM students s
         WHERE YEAR(s.created_at) = ? AND MONTH(s.created_at) = ?" . $facultyWhere,
        array_merge([$yearFilter, $month], $facultyParams)
    );

    $evaluations = dbFetchValue(
        "SELECT COUNT(*) FROM evaluations e
         JOIN students s ON e.student_id = s.student_id
         WHERE YEAR(e.submitted_at) = ? AND MONTH(e.submitted_at) = ?" . $facultyWhere,
        array_merge([$yearFilter, $month], $facultyParams)
    );

    $yearlyData[] = [
        'month'       => $monthName,
        'internships' => (int)$internships,
        'students'    => (int)$students,
        'evaluations' => (int)$evaluations,
    ];
}

// ============================================
// 4. Faculty breakdown (main admin only)
// ============================================
$facultyStats = [];
if ($isMainAdmin) {
    $facultyStats = dbFetchAll(
        "SELECT f.faculty_name,
                COUNT(DISTINCT s.student_id)    as student_count,
                COUNT(DISTINCT i.internship_id) as internship_count,
                COUNT(DISTINCT e.evaluation_id) as evaluation_count,
                AVG(e.overall_score)            as avg_score
         FROM faculties f
         LEFT JOIN students s    ON f.faculty_id  = s.faculty_id
         LEFT JOIN internships i ON s.student_id  = i.student_id AND i.is_deleted = 0
         LEFT JOIN evaluations e ON s.student_id  = e.student_id AND e.status = 'approved'
         GROUP BY f.faculty_id
         ORDER BY student_count DESC"
    );
}

// ============================================
// 5. Top employers
//   For a faculty admin, only counts internships done by students in
//   their faculty. For a main admin, counts globally.
// ============================================
if ($facultyFilter) {
    $topEmployers = dbFetchAll(
        "SELECT e.company_name,
                COUNT(DISTINCT i.internship_id) as internship_count,
                COUNT(DISTINCT i.student_id)    as student_count,
                AVG(ev.overall_score)           as avg_score
         FROM employers e
         JOIN internships i  ON e.employer_id  = i.employer_id AND i.is_deleted = 0
         JOIN students s     ON i.student_id   = s.student_id
         LEFT JOIN evaluations ev ON i.internship_id = ev.internship_id AND ev.status = 'approved'
         WHERE s.faculty_id = ?
         GROUP BY e.employer_id
         ORDER BY internship_count DESC
         LIMIT 10",
        [$facultyFilter]
    );
} else {
    $topEmployers = dbFetchAll(
        "SELECT e.company_name,
                COUNT(DISTINCT i.internship_id) as internship_count,
                COUNT(DISTINCT i.student_id)    as student_count,
                AVG(ev.overall_score)           as avg_score
         FROM employers e
         JOIN internships i  ON e.employer_id  = i.employer_id AND i.is_deleted = 0
         LEFT JOIN evaluations ev ON i.internship_id = ev.internship_id AND ev.status = 'approved'
         GROUP BY e.employer_id
         ORDER BY internship_count DESC
         LIMIT 10"
    );
}

// ============================================
// 6. Top students (by evaluation score) — scoped
// ============================================
$topStudents = dbFetchAll(
    "SELECT s.full_name, s.student_number, s.course,
            AVG(e.overall_score) as avg_score,
            COUNT(e.evaluation_id) as evaluation_count
     FROM students s
     JOIN evaluations e ON s.student_id = e.student_id
     WHERE e.status = 'approved'" . $facultyWhere . "
     GROUP BY s.student_id
     ORDER BY avg_score DESC
     LIMIT 10",
    $facultyParams
);

// ============================================
// 7. Industry distribution
//   For a faculty admin, only counts employers who have internships
//   with students in this faculty AND consented to be listed.
// ============================================
if ($facultyFilter) {
    $industryStats = dbFetchAll(
        "SELECT e.industry, COUNT(DISTINCT e.employer_id) as count
         FROM employers e
         JOIN internships i ON e.employer_id = i.employer_id AND i.is_deleted = 0
         JOIN students s ON i.student_id = s.student_id
         WHERE e.consent_listed = 1 AND s.faculty_id = ?
         GROUP BY e.industry
         ORDER BY count DESC
         LIMIT 10",
        [$facultyFilter]
    );
} else {
    $industryStats = dbFetchAll(
        "SELECT industry, COUNT(*) as count
         FROM employers
         WHERE consent_listed = 1
         GROUP BY industry
         ORDER BY count DESC
         LIMIT 10"
    );
}

// ============================================
// 8. Academic year distribution — scoped
// ============================================
$academicYears = dbFetchAll(
    "SELECT i.academic_year, COUNT(*) as count
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     WHERE i.is_deleted = 0" . $facultyWhere . "
     GROUP BY i.academic_year
     ORDER BY i.academic_year DESC",
    $facultyParams
);

// ============================================
// 9. Available years for the year dropdown — scoped
// ============================================
if ($facultyFilter) {
    $availableYears = dbFetchAll(
        "SELECT DISTINCT year FROM (
            SELECT YEAR(i.created_at) as year
              FROM internships i
              JOIN students s ON i.student_id = s.student_id
             WHERE s.faculty_id = ?
            UNION
            SELECT YEAR(s.created_at) as year
              FROM students s
             WHERE s.faculty_id = ?
         ) AS combined
         ORDER BY year DESC",
        [$facultyFilter, $facultyFilter]
    );
} else {
    $availableYears = dbFetchAll(
        "SELECT DISTINCT year FROM (
            SELECT YEAR(created_at) as year FROM internships
            UNION
            SELECT YEAR(created_at) as year FROM students
         ) AS combined
         ORDER BY year DESC"
    );
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="analytics-page">

    <!-- Filter Bar -->
    <div class="filter-bar">
        <form method="GET" action="" class="filter-form">
            <div class="filter-row">
                <?php if ($isMainAdmin && !empty($faculties)): ?>
                <div class="filter-group">
                    <label class="filter-label">Faculty</label>
                    <select name="faculty" class="form-control" onchange="this.form.submit()">
                        <option value="">All Faculties</option>
                        <?php foreach ($faculties as $fac): ?>
                            <option value="<?php echo (int)$fac['faculty_id']; ?>"
                                    <?php echo ($facultyFilter == $fac['faculty_id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($fac['faculty_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="filter-group">
                    <label class="filter-label">Year</label>
                    <select name="year" class="form-control" onchange="this.form.submit()">
                        <?php foreach ($availableYears as $year): ?>
                            <option value="<?php echo (int)$year['year']; ?>"
                                    <?php echo ($yearFilter == $year['year']) ? 'selected' : ''; ?>>
                                <?php echo (int)$year['year']; ?>
                            </option>
                        <?php endforeach; ?>
                        <?php if (empty($availableYears)): ?>
                            <option value="<?php echo date('Y'); ?>" selected><?php echo date('Y'); ?></option>
                        <?php endif; ?>
                    </select>
                </div>

                <?php if ($isMainAdmin && ($facultyFilter || $yearFilter != date('Y'))): ?>
                <div class="filter-group filter-actions">
                    <a href="<?php echo BASE_URL; ?>/admin/analytics.php" class="btn btn-secondary">
                        Clear Filters
                    </a>
                </div>
                <?php endif; ?>

                <?php if (!$isMainAdmin): ?>
                <div class="filter-group filter-actions">
                    <span class="scope-note">
                         Showing your faculty only
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Stats Cards -->
    <div class="stats-grid">
        <div class="stat-card stat-card-primary">
            <div class="stat-icon">‍</div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($overallStats['total_students']); ?></div>
                <div class="stat-label">
                    <?php echo $isMainAdmin ? 'Total Students' : 'Students in your faculty'; ?>
                </div>
            </div>
        </div>

        <div class="stat-card stat-card-success">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($overallStats['total_employers']); ?></div>
                <div class="stat-label">
                    <?php echo $isMainAdmin ? 'Total Employers' : 'Employers you\'ve worked with'; ?>
                </div>
            </div>
        </div>

        <div class="stat-card stat-card-info">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($overallStats['total_internships']); ?></div>
                <div class="stat-label">Total Internships</div>
            </div>
        </div>

        <div class="stat-card stat-card-warning">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($overallStats['total_evaluations']); ?></div>
                <div class="stat-label">Total Evaluations</div>
            </div>
        </div>

        <div class="stat-card stat-card-danger">
            <div class="stat-icon"></div>
            <div class="stat-content">
                <div class="stat-number"><?php echo number_format($overallStats['total_reports']); ?></div>
                <div class="stat-label">Total Reports</div>
            </div>
        </div>
    </div>

    <!-- Charts Row -->
    <div class="dashboard-row">
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Monthly Trends</h3>
                    <span class="card-subtitle"><?php echo $yearFilter; ?></span>
                </div>
                <div class="chart-container">
                    <canvas id="trendsChart" height="280"></canvas>
                </div>
            </div>
        </div>

        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Status Breakdown</h3>
                </div>
                <div class="status-breakdown">
                    <div class="status-section">
                        <h4>Internships</h4>
                        <div class="status-bars">
                            <?php
                            $total = array_sum(array_column($statusStats['internships'], 'count'));
                            foreach ($statusStats['internships'] as $item):
                                $percentage = $total > 0 ? round($item['count'] / $total * 100) : 0;
                                $label = ucfirst(str_replace('_', ' ', $item['status']));
                                $colors = [
                                    'pending'     => '#E4B75B',
                                    'in_progress' => '#3E6291',
                                    'completed'   => '#7FB69E',
                                ];
                                $color = $colors[$item['status']] ?? '#6B7789';
                            ?>
                                <div class="status-bar-item">
                                    <div class="status-bar-label">
                                        <span><?php echo $label; ?></span>
                                        <span><?php echo $item['count']; ?> (<?php echo $percentage; ?>%)</span>
                                    </div>
                                    <div class="status-bar-track">
                                        <div class="status-bar-fill" style="width: <?php echo $percentage; ?>%; background: <?php echo $color; ?>;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="status-section">
                        <h4>Evaluations</h4>
                        <div class="status-bars">
                            <?php
                            $total = array_sum(array_column($statusStats['evaluations'], 'count'));
                            foreach ($statusStats['evaluations'] as $item):
                                $percentage = $total > 0 ? round($item['count'] / $total * 100) : 0;
                                $label = ucfirst($item['status']);
                                $colors = [
                                    'pending'  => '#E4B75B',
                                    'approved' => '#7FB69E',
                                    'rejected' => '#D08770',
                                ];
                                $color = $colors[$item['status']] ?? '#6B7789';
                            ?>
                                <div class="status-bar-item">
                                    <div class="status-bar-label">
                                        <span><?php echo $label; ?></span>
                                        <span><?php echo $item['count']; ?> (<?php echo $percentage; ?>%)</span>
                                    </div>
                                    <div class="status-bar-track">
                                        <div class="status-bar-fill" style="width: <?php echo $percentage; ?>%; background: <?php echo $color; ?>;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <div class="status-section">
                        <h4>Reports</h4>
                        <div class="status-bars">
                            <?php
                            $total = array_sum(array_column($statusStats['reports'], 'count'));
                            foreach ($statusStats['reports'] as $item):
                                $percentage = $total > 0 ? round($item['count'] / $total * 100) : 0;
                                $label = ucfirst($item['status']);
                                $colors = [
                                    'submitted' => '#E4B75B',
                                    'reviewed'  => '#7FB69E',
                                ];
                                $color = $colors[$item['status']] ?? '#6B7789';
                            ?>
                                <div class="status-bar-item">
                                    <div class="status-bar-label">
                                        <span><?php echo $label; ?></span>
                                        <span><?php echo $item['count']; ?> (<?php echo $percentage; ?>%)</span>
                                    </div>
                                    <div class="status-bar-track">
                                        <div class="status-bar-fill" style="width: <?php echo $percentage; ?>%; background: <?php echo $color; ?>;"></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Faculty Breakdown (Main Admin only) -->
    <?php if ($isMainAdmin && !empty($facultyStats)): ?>
    <div class="dashboard-row">
        <div class="dashboard-col full-width">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Faculty Breakdown</h3>
                </div>
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Faculty</th>
                                <th>Students</th>
                                <th>Internships</th>
                                <th>Evaluations</th>
                                <th>Avg Score</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($facultyStats as $fac): ?>
                                <tr>
                                    <td><strong><?php echo htmlspecialchars($fac['faculty_name']); ?></strong></td>
                                    <td><?php echo number_format($fac['student_count']); ?></td>
                                    <td><?php echo number_format($fac['internship_count']); ?></td>
                                    <td><?php echo number_format($fac['evaluation_count']); ?></td>
                                    <td>
                                        <?php if ($fac['avg_score']): ?>
                                            <span class="score-badge"><?php echo number_format($fac['avg_score'], 1); ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">N/A</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Top Employers & Top Students -->
    <div class="dashboard-row">
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Top Employers</h3>
                    <span class="card-subtitle">
                        By number of internships<?php echo $isMainAdmin ? '' : ' in your faculty'; ?>
                    </span>
                </div>
                <?php if (!empty($topEmployers)): ?>
                    <div class="top-list">
                        <?php foreach ($topEmployers as $index => $employer): ?>
                            <div class="top-item">
                                <div class="top-rank">#<?php echo $index + 1; ?></div>
                                <div class="top-info">
                                    <div class="top-name"><?php echo htmlspecialchars($employer['company_name']); ?></div>
                                    <div class="top-meta">
                                        <span> <?php echo $employer['internship_count']; ?> internships</span>
                                        <span>‍ <?php echo $employer['student_count']; ?> students</span>
                                        <?php if ($employer['avg_score']): ?>
                                            <span>⭐ <?php echo number_format($employer['avg_score'], 1); ?></span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">No employer data available</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">⭐ Top Students</h3>
                    <span class="card-subtitle">
                        By evaluation score<?php echo $isMainAdmin ? '' : ' in your faculty'; ?>
                    </span>
                </div>
                <?php if (!empty($topStudents)): ?>
                    <div class="top-list">
                        <?php foreach ($topStudents as $index => $student): ?>
                            <div class="top-item">
                                <div class="top-rank">#<?php echo $index + 1; ?></div>
                                <div class="top-info">
                                    <div class="top-name"><?php echo htmlspecialchars($student['full_name']); ?></div>
                                    <div class="top-meta">
                                        <span> <?php echo htmlspecialchars($student['course']); ?></span>
                                        <span>⭐ <?php echo number_format($student['avg_score'], 1); ?></span>
                                        <span> <?php echo $student['evaluation_count']; ?> evaluations</span>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">
                        No student data available<?php echo $isMainAdmin ? '' : ' in your faculty'; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Industry Distribution & Academic Years -->
    <div class="dashboard-row">
        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Industry Distribution</h3>
                    <span class="card-subtitle">
                        <?php echo $isMainAdmin ? 'All industries' : 'Industries you work with'; ?>
                    </span>
                </div>
                <?php if (!empty($industryStats)): ?>
                    <div class="industry-list">
                        <?php foreach ($industryStats as $industry): ?>
                            <div class="industry-item">
                                <span class="industry-name"><?php echo htmlspecialchars($industry['industry']); ?></span>
                                <div class="industry-bar">
                                    <div class="industry-fill" style="width: <?php echo round($industry['count'] / $industryStats[0]['count'] * 100); ?>%;"></div>
                                </div>
                                <span class="industry-count"><?php echo $industry['count']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">No industry data available</div>
                <?php endif; ?>
            </div>
        </div>

        <div class="dashboard-col">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title"> Academic Year Distribution</h3>
                </div>
                <?php if (!empty($academicYears)): ?>
                    <div class="academic-list">
                        <?php foreach ($academicYears as $year): ?>
                            <div class="academic-item">
                                <span class="academic-name"><?php echo htmlspecialchars($year['academic_year']); ?></span>
                                <div class="academic-bar">
                                    <div class="academic-fill" style="width: <?php echo round($year['count'] / $academicYears[0]['count'] * 100); ?>%;"></div>
                                </div>
                                <span class="academic-count"><?php echo $year['count']; ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="empty-message">No academic year data available</div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
    .analytics-page { max-width: 1400px; margin: 0 auto; }

    /* Filter bar */
    .filter-bar {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        padding: 16px 20px;
        margin-bottom: 24px;
    }
    .filter-form { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 16px; }
    .filter-row {
        display: flex; flex-wrap: wrap; gap: 16px;
        width: 100%; align-items: flex-end;
    }
    .filter-group {
        display: flex; flex-direction: column; gap: 4px;
        min-width: 150px;
    }
    .filter-label {
        font-size: 12px; font-weight: 600;
        color: var(--secondary-text);
        text-transform: uppercase; letter-spacing: 0.5px;
    }
    .filter-group .form-control { height: 40px; border-radius: 8px; min-width: 140px; }
    .filter-actions { display: flex; align-items: center; padding-bottom: 2px; }
    .scope-note {
        font-size: 13px; color: var(--accent-color);
        font-weight: 500; padding: 8px 14px;
        background: #EBF2FA; border-radius: 50px;
        display: inline-block;
    }

    /* Stats grid */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
        gap: 16px; margin-bottom: 24px;
    }
    .stat-card {
        background: var(--card-bg); border-radius: 12px;
        padding: 20px; display: flex; align-items: center;
        gap: 16px; border: 1px solid var(--border-color);
        transition: all 0.3s ease;
    }
    .stat-card:hover { transform: translateY(-2px); box-shadow: 0 4px 16px rgba(0,0,0,0.06); }
    .stat-icon {
        font-size: 28px; width: 50px; height: 50px;
        display: flex; align-items: center; justify-content: center;
        border-radius: 10px; flex-shrink: 0;
    }
    .stat-card-primary .stat-icon { background: #EBF2FA; }
    .stat-card-success .stat-icon { background: #EDF7F3; }
    .stat-card-info    .stat-icon { background: #E3F0F7; }
    .stat-card-warning .stat-icon { background: #FDF7EB; }
    .stat-card-danger  .stat-icon { background: #FDF0ED; }
    .stat-content { flex: 1; min-width: 0; }
    .stat-number {
        font-size: 26px; font-weight: 700;
        color: var(--primary-text); line-height: 1.2;
    }
    .stat-label { font-size: 13px; color: var(--secondary-text); margin-top: 2px; }
    .stat-card-primary .stat-number { color: #3E6291; }
    .stat-card-success .stat-number { color: #7FB69E; }
    .stat-card-info    .stat-number { color: #4F9A94; }
    .stat-card-warning .stat-number { color: #E4B75B; }
    .stat-card-danger  .stat-number { color: #D08770; }

    /* Dashboard rows */
    .dashboard-row {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 20px; margin-bottom: 20px;
    }
    .dashboard-col { min-width: 0; }
    .dashboard-col.full-width { grid-column: 1 / -1; }

    .chart-container { padding: 8px 0; }

    /* Status breakdown */
    .status-breakdown {
        display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 16px;
    }
    .status-section h4 {
        font-size: 13px; font-weight: 600; color: var(--secondary-text);
        margin: 0 0 10px 0; text-transform: uppercase; letter-spacing: 0.3px;
    }
    .status-bars { display: flex; flex-direction: column; gap: 8px; }
    .status-bar-item { display: flex; flex-direction: column; gap: 3px; }
    .status-bar-label {
        display: flex; justify-content: space-between;
        font-size: 13px; color: var(--primary-text);
    }
    .status-bar-label span:last-child { color: var(--secondary-text); font-size: 12px; }
    .status-bar-track {
        height: 8px; background: var(--page-bg);
        border-radius: 4px; overflow: hidden;
    }
    .status-bar-fill { height: 100%; border-radius: 4px; transition: width 0.6s ease; }

    /* Top lists */
    .top-list { display: flex; flex-direction: column; gap: 6px; }
    .top-item {
        display: flex; align-items: center; gap: 12px;
        padding: 10px 12px; border-radius: 8px;
        transition: all 0.2s ease; border: 1px solid transparent;
    }
    .top-item:hover { background: var(--page-bg); border-color: var(--border-color); }
    .top-rank { font-size: 16px; font-weight: 700; color: var(--secondary-text); min-width: 32px; }
    .top-item:nth-child(1) .top-rank { color: #FFD700; }
    .top-item:nth-child(2) .top-rank { color: #C0C0C0; }
    .top-item:nth-child(3) .top-rank { color: #CD7F32; }
    .top-info { flex: 1; min-width: 0; }
    .top-name { font-weight: 600; color: var(--primary-text); }
    .top-meta {
        display: flex; gap: 12px; flex-wrap: wrap;
        font-size: 12px; color: var(--secondary-text); margin-top: 2px;
    }

    /* Industry / academic lists */
    .industry-list, .academic-list {
        display: flex; flex-direction: column; gap: 8px;
    }
    .industry-item, .academic-item {
        display: flex; align-items: center; gap: 12px;
    }
    .industry-name, .academic-name {
        font-size: 13px; color: var(--primary-text);
        min-width: 100px; flex-shrink: 0;
    }
    .industry-bar, .academic-bar {
        flex: 1; height: 8px;
        background: var(--page-bg); border-radius: 4px; overflow: hidden;
    }
    .industry-fill, .academic-fill {
        height: 100%; border-radius: 4px;
        background: var(--accent-color); transition: width 0.6s ease;
    }
    .industry-count, .academic-count {
        font-size: 13px; color: var(--secondary-text);
        min-width: 30px; text-align: right;
    }

    /* Tables */
    .table-wrapper { overflow-x: auto; }
    table { width: 100%; border-collapse: collapse; font-size: 14px; }
    table th {
        text-align: left; padding: 10px 14px;
        background: var(--page-bg); color: var(--secondary-text);
        font-weight: 600; font-size: 12px; text-transform: uppercase;
        letter-spacing: 0.3px; border-bottom: 2px solid var(--border-color);
    }
    table td {
        padding: 10px 14px; border-bottom: 1px solid var(--border-color);
        color: var(--primary-text);
    }
    table tr:hover td { background: var(--page-bg); }

    .score-badge {
        display: inline-block; padding: 2px 10px; border-radius: 50px;
        background: #EDF7F3; color: #2D6B56; font-weight: 600; font-size: 13px;
    }
    .text-muted { color: var(--secondary-text); }

    /* Empty message */
    .empty-message {
        padding: 20px; text-align: center;
        color: var(--secondary-text); font-size: 14px;
    }

    /* Buttons */
    .btn {
        display: inline-flex; align-items: center;
        padding: 8px 18px; border-radius: 8px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }

    /* Responsive */
    @media (max-width: 1024px) {
        .dashboard-row { grid-template-columns: 1fr; }
        .status-breakdown { grid-template-columns: 1fr; gap: 20px; }
    }
    @media (max-width: 768px) {
        .stats-grid { grid-template-columns: repeat(2, 1fr); }
        .filter-row { flex-direction: column; align-items: stretch; }
        .filter-group { min-width: auto; }
        .filter-group .form-control { width: 100%; }
        .stat-number { font-size: 20px; }
        .top-item { flex-wrap: wrap; }
        .top-meta { flex-wrap: wrap; }
        .industry-name, .academic-name { min-width: 70px; font-size: 12px; }
        .full-width { overflow-x: auto; }
    }
    @media (max-width: 480px) {
        .stats-grid { grid-template-columns: 1fr 1fr; gap: 10px; }
        .stat-card { padding: 14px; gap: 10px; }
        .stat-icon { font-size: 22px; width: 40px; height: 40px; }
        .stat-number { font-size: 17px; }
        .stat-label { font-size: 11px; }
        table { font-size: 12px; }
        table th, table td { padding: 8px 10px; }
    }
</style>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var ctx = document.getElementById('trendsChart').getContext('2d');

    var yearlyData  = <?php echo json_encode($yearlyData); ?>;
    var months      = yearlyData.map(function(item) { return item.month; });
    var internships = yearlyData.map(function(item) { return item.internships; });
    var students    = yearlyData.map(function(item) { return item.students; });
    var evaluations = yearlyData.map(function(item) { return item.evaluations; });

    new Chart(ctx, {
        type: 'line',
        data: {
            labels: months,
            datasets: [
                {
                    label: 'Internships',
                    data: internships,
                    borderColor: '#3E6291',
                    backgroundColor: 'rgba(62, 98, 145, 0.1)',
                    fill: true, tension: 0.3,
                    pointBackgroundColor: '#3E6291', pointRadius: 4
                },
                {
                    label: 'Students',
                    data: students,
                    borderColor: '#7FB69E',
                    backgroundColor: 'rgba(127, 182, 158, 0.1)',
                    fill: true, tension: 0.3,
                    pointBackgroundColor: '#7FB69E', pointRadius: 4
                },
                {
                    label: 'Evaluations',
                    data: evaluations,
                    borderColor: '#D08770',
                    backgroundColor: 'rgba(208, 135, 112, 0.1)',
                    fill: true, tension: 0.3,
                    pointBackgroundColor: '#D08770', pointRadius: 4
                }
            ]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: true, position: 'top',
                    labels: { usePointStyle: true, padding: 20 }
                }
            },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>