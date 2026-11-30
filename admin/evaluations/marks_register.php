<?php
$pageTitle = 'Combined Marks Register';
$pageSubtitle = 'Approved lecturer and employer marks for students and internships';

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
$search = isset($_GET['search']) && is_string($_GET['search']) ? trim($_GET['search']) : '';
$facultyFilter = null;
if ($isMainAdmin && isset($_GET['faculty']) && is_scalar($_GET['faculty'])) {
    $requestedFaculty = filter_var((string)$_GET['faculty'], FILTER_VALIDATE_INT);
    $facultyFilter = $requestedFaculty && $requestedFaculty > 0 ? (int)$requestedFaculty : null;
}
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 50;

$totalRows = getUniversityEvaluationMarksRegisterCount($facultyScope, $facultyFilter, $search);
$totalPages = max(1, (int)ceil($totalRows / $perPage));
$page = min($page, $totalPages);
$rows = getUniversityEvaluationMarksRegisterRows(
    $facultyScope,
    $facultyFilter,
    $search,
    $perPage,
    ($page - 1) * $perPage
);
$faculties = $isMainAdmin
    ? dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name')
    : [];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="marks-register-page">
    <div class="page-actions-top">
        <a href="<?php echo BASE_URL; ?>/admin/dashboard.php" class="btn btn-secondary">Dashboard</a>
        <a href="<?php echo BASE_URL; ?>/admin/evaluations/export_marks_register.php?<?php
            echo htmlspecialchars(http_build_query(array_filter([
                'faculty' => $facultyFilter,
                'search' => $search !== '' ? $search : null
            ], function ($value) {
                return $value !== null;
            })));
        ?>" class="btn btn-primary">Download live CSV / Excel register</a>
    </div>

    <form method="GET" class="register-filters">
        <label>
            Search students or internship
            <input type="search" name="search" value="<?php echo htmlspecialchars($search); ?>">
        </label>
        <?php if ($isMainAdmin): ?>
            <label>
                Faculty
                <select name="faculty">
                    <option value="">All faculties</option>
                    <?php foreach ($faculties as $faculty): ?>
                        <option value="<?php echo (int)$faculty['faculty_id']; ?>"
                            <?php echo $facultyFilter === (int)$faculty['faculty_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($faculty['faculty_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>
        <?php endif; ?>
        <button type="submit" class="btn btn-secondary">Apply filters</button>
    </form>

    <p class="register-count"><?php echo number_format($totalRows); ?> student/internship records</p>

    <div class="card">
        <div class="table-responsive">
            <table class="marks-table">
                <thead>
                    <tr>
                        <th>Student / registration</th>
                        <?php if ($isMainAdmin): ?><th>Faculty</th><?php endif; ?>
                        <th>Internship</th>
                        <th>1st Lecturer supervision</th>
                        <th>2nd Lecturer supervision</th>
                        <th>Employer marks</th>
                        <th>Combined average</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <td>
                                <strong><?php echo htmlspecialchars($row['student_name']); ?></strong><br>
                                <span><?php echo htmlspecialchars($row['registration_number'] ?: $row['student_number']); ?></span>
                            </td>
                            <?php if ($isMainAdmin): ?><td><?php echo htmlspecialchars($row['faculty_name'] ?? ''); ?></td><?php endif; ?>
                            <td>
                                <?php if (!empty($row['internship_id'])): ?><small>Internship #<?php echo (int)$row['internship_id']; ?></small><br><?php endif; ?>
                                <?php echo htmlspecialchars($row['internship_title'] ?? 'No internship'); ?>
                                <?php if (!empty($row['company_name'])): ?><br><span><?php echo htmlspecialchars($row['company_name']); ?></span><?php endif; ?>
                            </td>
                            <td><?php echo $row['first_supervision_score_out_of_40'] !== null ? number_format((float)$row['first_supervision_score_out_of_40'], 2) : '—'; ?></td>
                            <td><?php echo $row['second_supervision_score_out_of_40'] !== null ? number_format((float)$row['second_supervision_score_out_of_40'], 2) : '—'; ?></td>
                            <td><?php echo $row['employer_score_out_of_40'] !== null ? number_format((float)$row['employer_score_out_of_40'], 2) : '—'; ?></td>
                            <td class="combined-mark">
                                <?php echo $row['combined_average_out_of_40'] !== null
                                    ? number_format((float)$row['combined_average_out_of_40'], 2)
                                    : '—'; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    <?php if (!$rows): ?>
                        <tr><td colspan="<?php echo $isMainAdmin ? 7 : 6; ?>">No students match these filters.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($totalPages > 1): ?>
        <nav class="register-pagination" aria-label="Marks register pages">
            <?php for ($pageNumber = 1; $pageNumber <= $totalPages; $pageNumber++):
                $query = $_GET;
                $query['page'] = $pageNumber;
            ?>
                <a class="<?php echo $pageNumber === $page ? 'active' : ''; ?>"
                   href="?<?php echo htmlspecialchars(http_build_query($query)); ?>"><?php echo $pageNumber; ?></a>
            <?php endfor; ?>
        </nav>
    <?php endif; ?>
</div>

<style>
    .marks-register-page { max-width: 1500px; margin: 0 auto; }
    .marks-register-page .page-actions-top { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 16px; flex-wrap: wrap; }
    .register-filters { display: flex; align-items: end; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
    .register-filters label { display: grid; gap: 5px; font-weight: 600; }
    .register-filters input, .register-filters select { min-width: 220px; padding: 9px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--card-bg); color: var(--primary-text); }
    .register-count { margin: 10px 0; color: var(--secondary-text); }
    .marks-table { min-width: 900px; width: 100%; }
    .marks-table th, .marks-table td { vertical-align: top; }
    .marks-table td span, .marks-table td small { color: var(--secondary-text); }
    .marks-table .combined-mark { font-weight: 700; }
    .register-pagination { display: flex; gap: 6px; flex-wrap: wrap; margin-top: 16px; }
    .register-pagination a { padding: 7px 10px; border: 1px solid var(--border-color); border-radius: 5px; text-decoration: none; }
    .register-pagination a.active { background: var(--accent-color); color: #fff; }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
