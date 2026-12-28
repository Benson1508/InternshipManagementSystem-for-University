<?php
$pageTitle = 'University Supervisor Scores';
$pageSubtitle = 'Review faculty submissions and export student score sheets';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';

if (!universityEvaluationTableExists()) {
    setFlash('warning', 'University supervisor evaluations are not enabled yet. Import database/20261029_university_supervisor_evaluations.sql, then reload this page.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$facultyScope = getFacultyScope();
$isMainAdmin = isMainAdmin();
$status = isset($_GET['status']) && is_string($_GET['status']) ? trim($_GET['status']) : '';
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$academicYear = isset($_GET['academic_year']) && is_string($_GET['academic_year'])
    && preg_match('/^\d{4}\/\d{4}$/D', trim($_GET['academic_year']))
    ? trim($_GET['academic_year'])
    : '';
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 50;

$conditions = [];
$params = [];
if ($isMainAdmin) {
    $conditions[] = "ue.status = 'approved'";
} elseif ($facultyScope !== null) {
    $conditions[] = 'ue.faculty_id = ?';
    $params[] = (int)$facultyScope;
    $conditions[] = "ue.status <> 'draft'";
    if (in_array($status, ['pending', 'approved', 'rejected'], true)) {
        $conditions[] = 'ue.status = ?';
        $params[] = $status;
    }
}
if ($academicYear !== '') {
    $conditions[] = 'i.academic_year = ?';
    $params[] = $academicYear;
}
if ($search !== '') {
    $conditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ? OR us.full_name LIKE ? OR i.title LIKE ?)';
    $like = '%' . $search . '%';
    array_push($params, $like, $like, $like, $like, $like);
}
$where = 'WHERE ' . implode(' AND ', $conditions);

$totalRows = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM university_supervisor_evaluations ue
     JOIN students s ON s.student_id = ue.student_id
     JOIN university_supervisors us ON us.supervisor_id = ue.supervisor_id
     JOIN internships i ON i.internship_id = ue.internship_id
     $where",
    $params
) ?: 0);
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$evaluations = dbFetchAll(
    "SELECT ue.*, s.full_name AS student_name, s.student_number,
            s.registration_number, s.course, i.title AS internship_title,
            us.full_name AS supervisor_name, f.faculty_name
     FROM university_supervisor_evaluations ue
     JOIN students s ON s.student_id = ue.student_id
     JOIN university_supervisors us ON us.supervisor_id = ue.supervisor_id
     JOIN internships i ON i.internship_id = ue.internship_id
     JOIN faculties f ON f.faculty_id = ue.faculty_id
     $where
     ORDER BY ue.submitted_at DESC
     LIMIT ? OFFSET ?",
    array_merge($params, [$perPage, $offset])
);

$statusCounts = ['pending' => 0, 'approved' => 0, 'rejected' => 0];
$countParams = $facultyScope !== null ? [(int)$facultyScope] : [];
$countScope = $facultyScope !== null ? 'WHERE ue.faculty_id = ?' : '';
$countRows = dbFetchAll(
    "SELECT ue.status, COUNT(*) AS total
     FROM university_supervisor_evaluations ue
     JOIN students s ON s.student_id = ue.student_id
     $countScope
     GROUP BY ue.status",
    $countParams
);
foreach ($countRows as $countRow) {
    if (isset($statusCounts[$countRow['status']])) {
        $statusCounts[$countRow['status']] = (int)$countRow['total'];
    }
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="university-evaluations-page">
    <div class="page-actions-top">
        <a href="<?php echo BASE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">Dashboard</a>
        <a href="<?php echo BASE_URL; ?>/admin/evaluations/export_university_supervisor_evaluations.php"
           class="btn btn-primary">Download all visible results (CSV/Excel)</a>
    </div>

    <div class="status-tabs">
        <?php if (!$isMainAdmin): ?>
            <?php foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $value => $label): ?>
                <a class="tab <?php echo $status === $value ? 'active' : ''; ?>"
                   href="?<?php echo htmlspecialchars(http_build_query(array_merge($_GET, ['status' => $value, 'page' => 1]))); ?>">
                    <?php echo htmlspecialchars($label); ?>
                    <span class="tab-count"><?php echo $value === '' ? array_sum($statusCounts) : (int)$statusCounts[$value]; ?></span>
                </a>
            <?php endforeach; ?>
        <?php else: ?>
            <span class="tab active">Faculty-approved scores <span class="tab-count"><?php echo (int)$statusCounts['approved']; ?></span></span>
        <?php endif; ?>
    </div>

    <form method="GET" class="search-form">
        <?php if (!$isMainAdmin && $status !== ''): ?>
            <input type="hidden" name="status" value="<?php echo htmlspecialchars($status); ?>">
        <?php endif; ?>
        <?php if ($academicYear !== ''): ?>
            <input type="hidden" name="academic_year" value="<?php echo htmlspecialchars($academicYear, ENT_QUOTES, 'UTF-8'); ?>">
        <?php endif; ?>
        <label for="search">Search students, supervisor or internship</label>
        <input id="search" name="search" value="<?php echo htmlspecialchars($search); ?>" type="search">
        <button class="btn btn-secondary" type="submit">Search</button>
    </form>

    <div class="card">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th>Student</th>
                        <th>Registration number</th>
                        <th>Internship</th>
                        <th>Supervision round</th>
                        <th>University supervisor</th>
                        <?php if ($isMainAdmin): ?><th>Faculty</th><?php endif; ?>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Submitted</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($evaluations as $evaluation): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($evaluation['student_name']); ?></td>
                            <td><?php echo htmlspecialchars($evaluation['registration_number'] ?: $evaluation['student_number']); ?></td>
                            <td><?php echo htmlspecialchars($evaluation['internship_title']); ?></td>
                            <td><?php echo (int)$evaluation['supervision_number'] === 1 ? 'First' : 'Second'; ?></td>
                            <td><?php echo htmlspecialchars($evaluation['supervisor_name']); ?></td>
                            <?php if ($isMainAdmin): ?><td><?php echo htmlspecialchars($evaluation['faculty_name']); ?></td><?php endif; ?>
                            <td><?php echo universityEvaluationTotal($evaluation); ?> / 40</td>
                            <td><span class="badge"><?php echo htmlspecialchars(ucfirst($evaluation['status'])); ?></span></td>
                            <td><?php echo htmlspecialchars(formatDate($evaluation['submitted_at'], 'd M Y H:i')); ?></td>
                            <td>
                                <a class="btn btn-sm btn-primary"
                                   href="<?php echo BASE_URL; ?>/admin/evaluations/view_university_supervisor_evaluation.php?id=<?php echo (int)$evaluation['evaluation_id']; ?>">
                                    <?php echo !$isMainAdmin && $evaluation['status'] === 'pending' ? 'Review' : 'View'; ?>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$evaluations): ?>
                        <tr><td colspan="<?php echo $isMainAdmin ? 10 : 9; ?>">No university supervisor evaluations found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="Evaluation pages">
            <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++): ?>
                <?php $pageQuery = http_build_query(array_merge($_GET, ['page' => $pageNumber])); ?>
                <a class="<?php echo $pageNumber === $page ? 'active' : ''; ?>"
                   href="?<?php echo htmlspecialchars($pageQuery); ?>"><?php echo $pageNumber; ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</div>

<style>
    .university-evaluations-page { max-width: 1200px; margin: 0 auto; }
    .university-evaluations-page .page-actions-top { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 18px; flex-wrap: wrap; }
    .university-evaluations-page .status-tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 16px; }
    .university-evaluations-page .tab { padding: 9px 13px; border: 1px solid var(--border-color); border-radius: 7px; color: var(--primary-text); text-decoration: none; }
    .university-evaluations-page .tab.active { background: var(--accent-color); color: #fff; }
    .university-evaluations-page .tab-count { margin-left: 6px; font-weight: 700; }
    .university-evaluations-page .search-form { display: flex; align-items: end; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; }
    .university-evaluations-page .search-form label { display: grid; gap: 5px; }
    .university-evaluations-page input[type="search"] { padding: 9px; border: 1px solid var(--border-color); border-radius: 6px; min-width: 260px; }
    .university-evaluations-page table { width: 100%; border-collapse: collapse; }
    .university-evaluations-page th, .university-evaluations-page td { padding: 11px; border-bottom: 1px solid var(--border-color); text-align: left; }
    .university-evaluations-page .pagination { display: flex; gap: 6px; margin-top: 16px; }
    .university-evaluations-page .pagination a { padding: 7px 10px; border: 1px solid var(--border-color); border-radius: 5px; }
    .university-evaluations-page .pagination a.active { background: var(--accent-color); color: #fff; }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
