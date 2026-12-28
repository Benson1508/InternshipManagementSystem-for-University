<?php
$pageTitle = 'My Results';
$pageSubtitle = 'Published internship coursework and presentation results';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';

if (!internshipMarksSchemaReady()) {
    setFlash('error', 'Internship marks are not initialized. Import the internship marks SQL files in database/ and reload this page.');
    redirect(BASE_URL . '/student/dashboard.php');
    exit;
}

$student = dbFetchOne(
    "SELECT s.student_id, s.full_name, s.student_number,
            s.registration_number, s.results_published,
            COALESCE(
                NULLIF(s.course, ''),
                (SELECT i.title FROM internships i
                 WHERE i.student_id = s.student_id AND i.is_deleted = 0
                 ORDER BY i.internship_id DESC LIMIT 1),
                'Internship'
            ) AS result_code,
            marks.coursework_mark, marks.presentation_mark, marks.final_mark
     FROM students s
     LEFT JOIN internship_mark_results marks ON marks.student_id = s.student_id
     WHERE s.user_id = ?",
    [(int)$_SESSION['user_id']]
);
$studentNumber = '';
$resultsPublished = false;
if ($student) {
    $studentNumber = trim((string)($student['registration_number'] ?? ''));
    if ($studentNumber === '') {
        $studentNumber = trim((string)($student['student_number'] ?? ''));
    }
    $resultsPublished = (int)($student['results_published'] ?? 0) === 1;
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="container student-results">
    <div class="results-heading">
        <h1>YEAR 2 | 2025/2026 | SEMESTER I</h1>
        <?php if ($student): ?>
            <p><?php echo htmlspecialchars($student['full_name'] ?? 'Student'); ?>
                <?php if ($studentNumber !== ''): ?>
                    &middot; <?php echo htmlspecialchars($studentNumber); ?>
                <?php endif; ?>
            </p>
        <?php endif; ?>
    </div>

    <?php if (!$student): ?>
        <div class="alert alert-warning">A student profile could not be found for this account.</div>
    <?php elseif (!$resultsPublished): ?>
        <div class="alert alert-info">Your results are not available yet. They will appear here after the administrator publishes them.</div>
    <?php else: ?>
        <div class="card results-sheet">
            <div class="table-responsive">
                <table>
                    <thead>
                        <tr><th>CODE</th><th>Cw. M</th><th>Ex. M</th><th>FM</th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><?php echo htmlspecialchars($student['result_code']); ?></td>
                            <td><?php echo $student['coursework_mark'] === null ? '—' : (int)$student['coursework_mark']; ?></td>
                            <td><?php echo $student['presentation_mark'] === null ? '—' : (int)$student['presentation_mark']; ?></td>
                            <td><?php echo $student['final_mark'] === null ? '—' : (int)$student['final_mark']; ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="results-note">Cw. M is out of 40; Ex. M is out of 60; FM is out of 100.</p>
        </div>
    <?php endif; ?>
</div>

<style>
    .student-results { max-width: 900px; margin: 0 auto; }
    .results-heading { text-align: center; padding: 18px 0; }
    .results-heading h1 { font-size: 1.35rem; letter-spacing: .04em; }
    .results-heading p, .results-note { color: var(--secondary-text); }
    .results-sheet { padding: 22px; }
    .results-sheet table { width: 100%; text-align: center; }
    .results-sheet th { background: #eef2f6; color: var(--primary-text); }
    .results-sheet th, .results-sheet td { padding: 13px 10px; border: 1px solid var(--border-color); }
    .results-note { margin: 14px 0 0; font-size: .9rem; }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
