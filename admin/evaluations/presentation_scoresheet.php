<?php
$pageTitle = 'Presentation Scoresheet';
$pageSubtitle = 'Review presentation rubric scores submitted by lecturers';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/internship_marks.php';

if (!internshipMarksSchemaReady()) {
    setFlash('error', 'Internship marks are not initialized. Import the internship marks SQL files in database/ and reload this page.');
    redirect(BASE_URL . '/admin/evaluations/marks.php');
    exit;
}

$facultyScope = getFacultyScope();
$searchTerm = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$errors = [];
$requestedStudentId = $_GET['student_id'] ?? null;
$selectedStudentId = 0;
if ($requestedStudentId !== null && $requestedStudentId !== '') {
    $selectedStudentId = filter_var($requestedStudentId, FILTER_VALIDATE_INT);
    if (!$selectedStudentId || $selectedStudentId <= 0) {
        $selectedStudentId = 0;
        $errors[] = 'Select a valid student.';
    }
}
$exportFilters = [];
if ($searchTerm !== '') {
    $exportFilters['search'] = $searchTerm;
}
if ($selectedStudentId > 0) {
    $exportFilters['student_id'] = $selectedStudentId;
}
$exportQuery = $exportFilters ? '?' . http_build_query($exportFilters) : '';

$studentConditions = [
    "EXISTS (SELECT 1 FROM internship_mark_evaluations ev
             WHERE ev.student_id = s.student_id AND ev.stage = 'presentation'
               AND ev.evaluator_role = 'panel_lecturer')",
];
$studentsParams = [];
if ($facultyScope !== null) {
    $studentConditions[] = 's.faculty_id = ?';
    $studentsParams[] = (int)$facultyScope;
}
if ($searchTerm !== '') {
    $studentConditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ?)';
    $searchPattern = '%' . $searchTerm . '%';
    array_push($studentsParams, $searchPattern, $searchPattern, $searchPattern);
}
$students = dbFetchAll(
    'SELECT s.student_id, s.full_name, s.student_number, s.registration_number
     FROM students s
     WHERE ' . implode(' AND ', $studentConditions) . '
     ORDER BY s.full_name',
    $studentsParams
);

$selectedStudentExists = $selectedStudentId > 0
    ? (bool)dbFetchValue(
        'SELECT COUNT(*) FROM students s WHERE s.student_id = ?' .
            ($facultyScope === null ? '' : ' AND s.faculty_id = ?'),
        $facultyScope === null
            ? [(int)$selectedStudentId]
            : [(int)$selectedStudentId, (int)$facultyScope]
    )
    : true;
if ($selectedStudentId > 0 && !$selectedStudentExists) {
    $errors[] = 'That student is outside your access scope or does not exist.';
}

$reportConditions = [
    "ev.stage = 'presentation'",
    "ev.evaluator_role = 'panel_lecturer'",
];
$reportParams = [];
if ($facultyScope !== null) {
    $reportConditions[] = 's.faculty_id = ?';
    $reportParams[] = (int)$facultyScope;
}
if ($searchTerm !== '') {
    $reportConditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ?)';
    $searchPattern = '%' . $searchTerm . '%';
    array_push($reportParams, $searchPattern, $searchPattern, $searchPattern);
}
if ($selectedStudentId > 0) {
    $reportConditions[] = 's.student_id = ?';
    $reportParams[] = (int)$selectedStudentId;
}
$reportRows = dbFetchAll(
    "SELECT s.student_id, s.full_name, s.student_number, s.registration_number,
            s.course, f.faculty_name, i.academic_year,
            i.title AS internship_title, e.company_name,
            ev.score, ev.locked, stage_average.average_mark
     FROM internship_mark_evaluations ev
     JOIN students s ON s.student_id = ev.student_id
     LEFT JOIN faculties f ON f.faculty_id = s.faculty_id
     LEFT JOIN internships i ON i.internship_id = (
         SELECT i2.internship_id
         FROM internships i2
         WHERE i2.student_id = s.student_id AND i2.is_deleted = 0
         ORDER BY i2.internship_id DESC LIMIT 1
     )
     LEFT JOIN employers e ON e.employer_id = i.employer_id
     LEFT JOIN (
         SELECT student_id, ROUND(AVG(score), 0) AS average_mark
         FROM internship_mark_evaluations
         WHERE stage = 'presentation'
           AND evaluator_role = 'panel_lecturer'
           AND locked = 1
         GROUP BY student_id
         HAVING COUNT(*) = 3
     ) stage_average ON stage_average.student_id = s.student_id
     WHERE " . implode(' AND ', $reportConditions) . "
     ORDER BY s.full_name, ev.submitted_at, ev.id",
    $reportParams
);
$scoreSheets = [];
foreach ($reportRows as $row) {
    $studentId = (int)$row['student_id'];
    if (!isset($scoreSheets[$studentId])) {
        $scoreSheets[$studentId] = [
            'student' => $row,
            'scores' => [],
            'locked_count' => 0,
            'average_mark' => $row['average_mark'],
        ];
    }
    $scoreSheets[$studentId]['scores'][] = $row;
    if ((int)$row['locked'] === 1) {
        $scoreSheets[$studentId]['locked_count']++;
    }
}
$facultyNames = [];
$academicYears = [];
foreach ($scoreSheets as $sheet) {
    $facultyName = trim((string)$sheet['student']['faculty_name']);
    $academicYear = trim((string)$sheet['student']['academic_year']);
    if ($facultyName !== '') {
        $facultyNames[$facultyName] = true;
    }
    if ($academicYear !== '') {
        $academicYears[$academicYear] = true;
    }
}
$printFaculty = count($facultyNames) === 1
    ? array_key_first($facultyNames)
    : (count($facultyNames) > 1 ? 'Multiple faculties' : '—');
$printAcademicYear = count($academicYears) === 1
    ? array_key_first($academicYears)
    : (count($academicYears) > 1 ? 'Multiple academic years' : '—');
$showFacultyColumns = count($facultyNames) > 1;
$showAcademicYearColumns = count($academicYears) > 1;

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="container presentation-report-page">
    <h1 class="print-title">PRESENTATION SCORESHEET</h1>
    <p class="print-date">Date printed: <time id="print-date"></time></p>
    <p class="print-metadata">
        <span><strong>Faculty:</strong> <?php echo htmlspecialchars($printFaculty); ?></span>
        <span><strong>Academic year:</strong> <?php echo htmlspecialchars($printAcademicYear); ?></span>
    </p>
    <div class="report-heading">
        <div>
            <h1>Presentation Scoresheets</h1>
            <p>All submitted lecturer scoresheets are shown below. Search or choose a student only when you want to narrow the results.</p>
        </div>
        <div class="report-actions no-print">
            <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/admin/evaluations/export_presentation_scoresheet.php<?php echo htmlspecialchars($exportQuery, ENT_QUOTES, 'UTF-8'); ?>">
                Download CSV / Excel
            </a>
            <button class="btn btn-secondary" type="button" onclick="window.print()">Print / Save as PDF</button>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/evaluations/marks.php">Back to internship marks</a>
        </div>
    </div>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?php echo htmlspecialchars($error); ?></div>
    <?php endforeach; ?>

    <form method="get" class="student-search">
        <label for="student-search">Find a student</label>
        <input id="student-search" type="search" name="search"
               value="<?php echo htmlspecialchars($searchTerm); ?>"
               placeholder="Name, student number or registration number">
        <button class="btn btn-secondary" type="submit">Search</button>
        <?php if ($searchTerm !== ''): ?>
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/evaluations/presentation_scoresheet.php">Clear search</a>
        <?php endif; ?>
    </form>

    <form method="get" class="student-selector">
        <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>">
        <label for="student_id">Filter by student (optional)</label>
        <select id="student_id" name="student_id" onchange="this.form.submit()">
            <option value="" <?php echo $selectedStudentId === 0 ? 'selected' : ''; ?>>All students</option>
            <?php foreach ($students as $student): ?>
                <option value="<?php echo (int)$student['student_id']; ?>"
                    <?php echo $selectedStudentId === (int)$student['student_id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars(
                        $student['full_name'] . ' — ' .
                        ($student['registration_number'] ?: $student['student_number'])
                    ); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-secondary" type="submit">Apply filter</button></noscript>
    </form>

    <?php if (!$students): ?>
        <section class="card">
            <p><?php echo $searchTerm !== ''
                ? 'No students with presentation scores matched that search.'
                : 'No presentation scores have been submitted yet.'; ?></p>
        </section>
    <?php elseif (!$scoreSheets): ?>
        <section class="card"><p>No presentation scoresheets match the selected filters.</p></section>
    <?php else: ?>
        <p class="results-count">Showing presentation marks for <?php echo count($scoreSheets); ?> student<?php echo count($scoreSheets) === 1 ? '' : 's'; ?>.</p>
        <section class="card">
            <div class="table-responsive">
                <table class="scoresheet-table <?php echo $showFacultyColumns ? 'multiple-faculties' : 'single-faculty'; ?> <?php echo $showAcademicYearColumns ? 'multiple-academic-years' : 'single-academic-year'; ?>">
                    <thead>
                        <tr>
                            <th class="faculty-column">Faculty</th>
                            <th class="academic-year-column">Academic year</th>
                            <th>Student</th>
                            <th>Lecturer 1 / 60</th>
                            <th>Lecturer 2 / 60</th>
                            <th>Lecturer 3 / 60</th>
                            <th>Average / 60</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($scoreSheets as $sheet): ?>
                            <?php $student = $sheet['student']; ?>
                            <tr>
                                <td class="faculty-column"><?php echo htmlspecialchars($student['faculty_name'] ?: '—'); ?></td>
                                <td class="academic-year-column"><?php echo htmlspecialchars($student['academic_year'] ?: '—'); ?></td>
                                <td class="student-cell">
                                    <strong><?php echo htmlspecialchars($student['full_name']); ?></strong>
                                    <small><?php echo htmlspecialchars($student['registration_number'] ?: $student['student_number']); ?></small>
                                </td>
                                <?php for ($index = 0; $index < 3; $index++): ?>
                                    <?php $score = $sheet['scores'][$index] ?? null; ?>
                                    <td>
                                        <?php if ($score): ?>
                                            <strong><?php echo number_format((float)$score['score'], 2); ?></strong>
                                        <?php else: ?>
                                            <span class="score-pending">Awaiting score</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endfor; ?>
                                <td class="average-cell">
                                    <?php if ($sheet['average_mark'] !== null): ?>
                                        <strong><?php echo number_format((float)$sheet['average_mark'], 0); ?></strong>
                                    <?php else: ?>
                                        <span class="score-pending">
                                            Average pending (<?php echo (int)$sheet['locked_count']; ?>/3 finalized)
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>
</div>

<style>
    .presentation-report-page { max-width: 1500px; margin: 0 auto; }
    .report-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
    .report-heading p { color: var(--secondary-text); margin: 4px 0 0; }
    .report-actions { display: flex; gap: 8px; flex-wrap: wrap; }
    .student-search, .student-selector { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
    .student-search label, .student-selector label { font-weight: 600; }
    .student-search input, .student-selector select { min-width: min(100%, 430px); padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--card-bg); color: var(--primary-text); }
    .presentation-report-page .card { padding: 20px; margin-bottom: 16px; }
    .results-count { color: var(--secondary-text); }
    .scoresheet-table { width: 100%; border-collapse: collapse; }
    .scoresheet-table { min-width: 900px; }
    .scoresheet-table th, .scoresheet-table td { border: 1px solid var(--border-color); padding: 10px; text-align: center; vertical-align: middle; }
    .scoresheet-table th { background: #eef2f6; text-align: center; }
    .scoresheet-table td.student-cell { text-align: left; min-width: 190px; }
    .scoresheet-table td small, .scoresheet-table td span { display: block; }
    .scoresheet-table td small { color: var(--secondary-text); }
    .student-cell small { margin-top: 3px; }
    .average-cell { font-size: 1.1rem; }
    .score-pending { color: var(--secondary-text); }
    .print-title { display: none; }
    .print-date { display: none; }
    .print-metadata { display: none; }
    @media (max-width: 640px) {
        .presentation-report-page .card { padding: 14px; }
    }
    @media print {
        @page { size: landscape; margin: 0; }
        html, body { margin: 0 !important; background: #fff !important; color: #000 !important; }
        nav, footer, .no-print, .page-header, .report-heading, .student-search, .student-selector, .results-count, .alert {
            display: none !important;
        }
        .print-title { display: block; text-align: center; font-size: 18pt; margin: 0 0 2mm; }
        .print-date, .print-metadata { display: flex; justify-content: center; gap: 18mm; text-align: center; font-size: 10pt; margin: 0 0 3mm; }
        .print-date { display: block; }
        .print-metadata { margin-bottom: 8mm; }
        .presentation-report-page { max-width: none; width: 100%; margin: 0; padding: 12mm; }
        .presentation-report-page .card { padding: 0; border: 0; box-shadow: none; background: #fff !important; }
        .scoresheet-table { width: 100%; min-width: 0; font-size: 9pt; }
        .scoresheet-table th { background: #eee !important; color: #000 !important; }
        .scoresheet-table.single-faculty .faculty-column,
        .scoresheet-table.single-academic-year .academic-year-column { display: none !important; }
        .table-responsive { overflow: visible; }
        .scoresheet-table tr { break-inside: avoid; }
    }
</style>

<script>
    (function () {
        var printedDate = document.getElementById('print-date');
        if (!printedDate) return;

        window.addEventListener('beforeprint', function () {
            var now = new Date();
            printedDate.textContent = now.toLocaleDateString(undefined, {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
            printedDate.setAttribute('datetime', now.toISOString());
        });
    }());
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
