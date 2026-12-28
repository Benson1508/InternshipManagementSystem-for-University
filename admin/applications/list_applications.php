<?php
$pageTitle = 'Student Applications';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

$pageSubtitle = 'Application activity' . (isFacultyAdmin() ? ' in your faculty' : ' across all faculties');
$facultyScope = getFacultyScope();
$status = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
if (!in_array($status, ['submitted', 'under_review', 'approved', 'rejected'], true)) {
    $status = '';
}
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$requestedYear = isset($_GET['academic_year']) && is_string($_GET['academic_year'])
    ? trim($_GET['academic_year'])
    : '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 25;

$yearSql = "SELECT DISTINCT o.academic_year
    FROM applications a
    JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
    JOIN students s ON s.student_id = a.student_id";
$yearParams = [];
if ($facultyScope !== null) {
    $yearSql .= ' WHERE s.faculty_id = ?';
    $yearParams[] = (int)$facultyScope;
}
$yearSql .= ' ORDER BY o.academic_year DESC';
$academicYearOptions = array_values(array_filter(
    array_column(dbFetchAll($yearSql, $yearParams), 'academic_year'),
    static function ($academicYearOption) {
        return is_string($academicYearOption)
            && preg_match('/^\d{4}\/\d{4}$/D', $academicYearOption) === 1;
    }
));
$academicYear = preg_match('/^\d{4}\/\d{4}$/D', $requestedYear) ? $requestedYear : '';
if ($academicYear !== '' && !in_array($academicYear, $academicYearOptions, true)) {
    $academicYearOptions[] = $academicYear;
    rsort($academicYearOptions, SORT_STRING);
}

$conditions = ['1 = 1'];
$params = [];
if ($facultyScope !== null) {
    $conditions[] = 's.faculty_id = ?';
    $params[] = (int)$facultyScope;
}
if ($status !== '') {
    $conditions[] = 'a.status = ?';
    $params[] = $status;
}
if ($academicYear !== '') {
    $conditions[] = 'o.academic_year = ?';
    $params[] = $academicYear;
}
if ($search !== '') {
    $conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR o.title LIKE ? OR e.company_name LIKE ?)';
    $searchLike = '%' . $search . '%';
    array_push($params, $searchLike, $searchLike, $searchLike, $searchLike);
}
$where = 'WHERE ' . implode(' AND ', $conditions);
$joins = "FROM applications a
    JOIN students s ON s.student_id = a.student_id
    JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
    JOIN employers e ON e.employer_id = o.employer_id
    LEFT JOIN faculties f ON f.faculty_id = s.faculty_id";

$totalApplications = (int)(dbFetchValue(
    "SELECT COUNT(*) $joins $where",
    $params
) ?: 0);
$totalPages = max(1, (int)ceil($totalApplications / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;
$applications = dbFetchAll(
    "SELECT a.application_id, a.status, a.submitted_at,
            s.student_id, s.full_name AS student_name, s.student_number, s.course,
            o.title AS opportunity_title, o.academic_year,
            e.company_name, f.faculty_name
     $joins
     $where
     ORDER BY a.submitted_at DESC
     LIMIT $perPage OFFSET $offset",
    $params
);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<section class="card">
    <div class="card-header">
        <div>
            <h2 class="card-title">Student applications</h2>
            <p class="card-subtitle">Read-only overview. Employers manage application decisions.</p>
        </div>
        <a class="btn btn-sm btn-secondary" href="<?php echo BASE_URL; ?>/admin/dashboard.php">Dashboard</a>
    </div>
    <form method="get" class="search-form">
        <label for="applicationSearch">Search students, opportunities, or employers</label>
        <input id="applicationSearch" name="search" type="search" class="form-control"
               value="<?php echo htmlspecialchars($search, ENT_QUOTES, 'UTF-8'); ?>">
        <select name="status" class="form-control" aria-label="Application status">
            <option value="">All statuses</option>
            <?php foreach (['submitted', 'under_review', 'approved', 'rejected'] as $statusOption): ?>
                <option value="<?php echo $statusOption; ?>" <?php echo $status === $statusOption ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $statusOption)), ENT_QUOTES, 'UTF-8'); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <select name="academic_year" class="form-control" aria-label="Academic year">
            <option value="">All academic years</option>
            <?php foreach ($academicYearOptions as $academicYearOption): ?>
                <option value="<?php echo htmlspecialchars($academicYearOption, ENT_QUOTES, 'UTF-8'); ?>"
                    <?php echo $academicYear === $academicYearOption ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars($academicYearOption, ENT_QUOTES, 'UTF-8'); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary" type="submit">Filter</button>
        <?php if ($status !== '' || $academicYear !== '' || $search !== ''): ?>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/applications/list_applications.php">Clear</a>
        <?php endif; ?>
    </form>

    <?php if ($applications): ?>
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Opportunity</th>
                        <th>Employer</th>
                        <?php if ($facultyScope === null): ?><th>Faculty</th><?php endif; ?>
                        <th>Academic year</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($applications as $application): ?>
                        <tr>
                            <td>
                                <?php echo htmlspecialchars($application['student_name'], ENT_QUOTES, 'UTF-8'); ?>
                                <small><?php echo htmlspecialchars($application['student_number'], ENT_QUOTES, 'UTF-8'); ?></small>
                            </td>
                            <td><?php echo htmlspecialchars($application['opportunity_title'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($application['company_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <?php if ($facultyScope === null): ?>
                                <td><?php echo htmlspecialchars($application['faculty_name'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                            <?php endif; ?>
                            <td><?php echo htmlspecialchars($application['academic_year'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $application['status'])), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars(formatDateTime($application['submitted_at']), ENT_QUOTES, 'UTF-8'); ?></td>
                            <td>
                                <a class="btn btn-sm btn-secondary"
                                   href="<?php echo BASE_URL; ?>/admin/students/view_student.php?id=<?php echo (int)$application['student_id']; ?>">
                                    View student
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <nav class="pagination" aria-label="Application pages">
            <?php if ($page > 1): ?>
                <a class="page-link"
                   href="?<?php echo htmlspecialchars(http_build_query(array_merge($_GET, ['page' => $page - 1])), ENT_QUOTES, 'UTF-8'); ?>">
                    Previous
                </a>
            <?php endif; ?>
            <?php for ($pageNumber = max(1, $page - 2); $pageNumber <= min($totalPages, $page + 2); $pageNumber++): ?>
                <a class="page-link <?php echo $pageNumber === $page ? 'active' : ''; ?>"
                   href="?<?php echo htmlspecialchars(http_build_query(array_merge($_GET, ['page' => $pageNumber])), ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo $pageNumber; ?>
                </a>
            <?php endfor; ?>
            <?php if ($page < $totalPages): ?>
                <a class="page-link"
                   href="?<?php echo htmlspecialchars(http_build_query(array_merge($_GET, ['page' => $page + 1])), ENT_QUOTES, 'UTF-8'); ?>">
                    Next
                </a>
            <?php endif; ?>
        </nav>
    <?php else: ?>
        <p class="empty-message">No applications match these filters.</p>
    <?php endif; ?>
</section>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
