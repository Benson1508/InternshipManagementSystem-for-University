<?php
$pageTitle = 'Presentation Marks';
$pageSubtitle = 'Complete the internship report presentation scoresheet';

define('REQUIRE_LOGIN', true);

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/internship_marks.php';
require_once dirname(__DIR__) . '/includes/evaluation_form_templates.php';

$currentRole = $_SESSION['role'] ?? '';
if ($currentRole === 'admin') {
    requireMainAdmin();
} elseif ($currentRole !== 'supervisor') {
    setFlash('error', 'Presentation scoring is available to lecturers and main administrators who have an active lecturer profile.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}
$isMainAdminScorer = $currentRole === 'admin';
$lecturerDashboardUrl = $currentRole === 'admin'
    ? BASE_URL . '/admin/dashboard.php'
    : BASE_URL . '/supervisor/dashboard.php';

if (!internshipMarksSchemaReady()) {
    setFlash('error', 'Internship marks are not initialized. Import the internship marks SQL files in database/ and reload this page.');
    redirect($lecturerDashboardUrl);
    exit;
}
if (!evaluationFormTemplatesSchemaReady()) {
    setFlash('error', 'Evaluation form templates are not initialized. Import database/20261211_add_evaluation_form_templates.sql and database/20261212_expand_evaluation_form_templates.sql first.');
    redirect($lecturerDashboardUrl);
    exit;
}

$lecturer = dbFetchOne(
    "SELECT supervisor_id, title, full_name, faculty_id FROM university_supervisors
     WHERE user_id = ? AND status = 'active'",
    [(int)$_SESSION['user_id']]
);
if (!$lecturer && !$isMainAdminScorer) {
    setFlash('error', 'An active lecturer profile is required to score presentations.');
    redirect($lecturerDashboardUrl);
    exit;
}

$facultyScope = ($_SESSION['admin_scope'] ?? null) === 'faculty'
    ? (int)$lecturer['faculty_id']
    : null;
$searchTerm = isset($_GET['search']) && is_string($_GET['search'])
    ? trim($_GET['search'])
    : '';
$studentConditions = [];
$studentsParams = [];
if ($facultyScope !== null) {
    $studentConditions[] = 's.faculty_id = ?';
    $studentsParams[] = $facultyScope;
}
if ($searchTerm !== '') {
    $studentConditions[] = '(s.full_name LIKE ? OR s.student_number LIKE ? OR s.registration_number LIKE ?)';
    $searchPattern = '%' . $searchTerm . '%';
    array_push($studentsParams, $searchPattern, $searchPattern, $searchPattern);
}
$studentsWhere = $studentConditions ? 'WHERE ' . implode(' AND ', $studentConditions) : '';
$students = dbFetchAll(
    "SELECT s.student_id, s.full_name, s.student_number,
            s.registration_number, s.course, s.faculty_id,
            i.title AS internship_title, e.company_name,
            ps.status AS presentation_status, ps.created_at AS session_created_at
     FROM students s
     JOIN internships i ON i.internship_id = (
         SELECT i2.internship_id
         FROM internships i2
         WHERE i2.student_id = s.student_id AND i2.is_deleted = 0
         ORDER BY i2.internship_id DESC LIMIT 1
     )
     LEFT JOIN employers e ON e.employer_id = i.employer_id
     LEFT JOIN presentation_sessions ps ON ps.id = (
         SELECT ps2.id FROM presentation_sessions ps2
         WHERE ps2.student_id = s.student_id
         ORDER BY ps2.id DESC LIMIT 1
     )
     $studentsWhere
     ORDER BY s.full_name",
    $studentsParams
);
$studentsById = [];
foreach ($students as $student) {
    $studentsById[(int)$student['student_id']] = $student;
}

$requestedStudentId = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? ($_POST['student_id'] ?? null)
    : ($_GET['student_id'] ?? null);
$errors = [];
$submittedCriteria = is_array($_POST['criteria'] ?? null) ? $_POST['criteria'] : [];

if ($requestedStudentId === null || $requestedStudentId === '') {
    $selectedStudentId = 0;
} else {
    $selectedStudentId = filter_var($requestedStudentId, FILTER_VALIDATE_INT);
    if (!$selectedStudentId || $selectedStudentId <= 0) {
        $selectedStudentId = 0;
        $errors[] = 'Select a valid student.';
    }
}

$selectedStudent = $studentsById[$selectedStudentId] ?? null;
if ($selectedStudentId > 0 && !$selectedStudent) {
    $errors[] = 'That student does not have an active internship record.';
}

$existingScore = $selectedStudent
    ? dbFetchOne(
        'SELECT id, score, locked, form_template_id, criteria_scores_json,
                score_organization_format, score_chapter_one, score_chapter_two,
                score_chapter_three, score_chapter_four, score_references,
                score_appendices, score_presentation_skills
         FROM internship_mark_evaluations
         WHERE student_id = ? AND evaluator_id = ? AND stage = ?',
        [(int)$selectedStudent['student_id'], (int)$_SESSION['user_id'], 'presentation']
    )
    : null;
$formRevision = $existingScore
    ? evaluationFormGetById('presentation', $existingScore['form_template_id'])
    : evaluationFormGetPublished('presentation', $selectedStudent ? (int)$selectedStudent['faculty_id'] : null);
$criteria = internshipMarksPresentationCriteria($formRevision['template']);
$existingCriteriaScores = $existingScore && !empty($existingScore['criteria_scores_json'])
    ? evaluationFormDecodeScores($existingScore['criteria_scores_json'], $formRevision['template'])
    : [];
$legacyCriteriaById = [];
foreach (internshipMarksPresentationCriteria() as $legacyKey => $legacyCriterion) {
    $legacyCriteriaById[$legacyKey] = $legacyCriterion;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } elseif (!$selectedStudent) {
        $errors[] = 'Select a valid student before scoring.';
    } elseif (!is_string($_POST['form_template_id'] ?? null)
        || $_POST['form_template_id'] !== ($formRevision['id'] === null ? '' : (string)$formRevision['id'])) {
        $errors[] = 'The scoresheet changed. Reload the page before submitting.';
    } else {
        try {
            internshipMarksSubmitScore(
                (int)$selectedStudent['student_id'],
                (int)$_SESSION['user_id'],
                $currentRole,
                'presentation',
                $_POST['criteria'] ?? null,
                $formRevision['id'],
                $formRevision['template']
            );
            setFlash('success', 'Presentation scoresheet submitted. Your total score is locked.');
            redirect(BASE_URL . '/supervisor/presentation_marks.php?student_id=' . (int)$selectedStudent['student_id']);
            exit;
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        } catch (InternshipMarksException $exception) {
            $errors[] = $exception->getMessage();
        }
    }
}

$isActivePresentation = $selectedStudent && $selectedStudent['presentation_status'] === 'active';
$canEdit = $isActivePresentation
    && (!$existingScore || (int)$existingScore['locked'] === 0);
$panelCounts = $selectedStudent
    ? internshipMarksGetStageCounts((int)$selectedStudent['student_id'], 'presentation')
    : null;
$presentationDate = $isActivePresentation && !empty($selectedStudent['session_created_at'])
    ? date('d/m/Y', strtotime($selectedStudent['session_created_at']))
    : date('d/m/Y');
$lecturerName = $lecturer
    ? trim(($lecturer['title'] ? $lecturer['title'] . ' ' : '') . $lecturer['full_name'])
    : (string)dbFetchValue(
        'SELECT email FROM users WHERE user_id = ?',
        [(int)$_SESSION['user_id']]
    );

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="container marks-page">
    <div class="marks-page-heading">
        <div>
            <h1>Internship Report Presentation Scoresheet</h1>
            <p>Select a student to load their details. Only students in an active presentation session can be scored.</p>
        </div>
        <a class="btn btn-secondary" href="<?php echo htmlspecialchars($lecturerDashboardUrl); ?>">
            <?php echo $currentRole === 'admin' ? 'Admin dashboard' : 'Lecturer dashboard'; ?>
        </a>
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
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/supervisor/presentation_marks.php">Clear search</a>
        <?php endif; ?>
    </form>

    <form method="get" class="student-selector">
        <input type="hidden" name="search" value="<?php echo htmlspecialchars($searchTerm); ?>">
        <label for="student_id">Select student</label>
        <select id="student_id" name="student_id" required onchange="this.form.submit()">
            <option value="">Choose a student</option>
            <?php foreach ($students as $student): ?>
                <option value="<?php echo (int)$student['student_id']; ?>"
                    <?php echo $selectedStudentId === (int)$student['student_id'] ? 'selected' : ''; ?>>
                    <?php echo htmlspecialchars(
                        $student['full_name'] . ' — ' .
                        ($student['registration_number'] ?: $student['student_number'])
                    ); ?>
                    <?php echo $student['presentation_status'] === 'active' ? ' (session active)' : ''; ?>
                </option>
            <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-secondary" type="submit">Load scoresheet</button></noscript>
    </form>

    <?php if (!$students): ?>
        <div class="card">
            <p><?php echo $searchTerm !== ''
                ? 'No students matched that search.'
                : 'No students with an active internship are available.'; ?></p>
        </div>
    <?php elseif (!$selectedStudent): ?>
        <div class="card"><p>Select a student above to load the presentation scoresheet.</p></div>
    <?php else: ?>
        <?php if ($isActivePresentation): ?>
            <div class="session-status session-active">
                Presentation session active
                <span><?php echo (int)($panelCounts['panel_submitted'] ?? 0); ?> of 3 lecturers submitted</span>
            </div>
        <?php else: ?>
            <div class="session-status session-waiting">
                This student is not currently presenting. Their details are loaded, but scoring will be enabled when the coordinator starts their presentation session.
            </div>
        <?php endif; ?>

        <?php if ($existingScore && (int)$existingScore['locked'] === 1): ?>
            <div class="alert alert-info">Your scoresheet has already been submitted and is locked.</div>
        <?php elseif ($existingScore && (int)$existingScore['locked'] === 0): ?>
            <div class="alert alert-warning">An administrator unlocked your scoresheet. Submit the corrected section scores to lock it again.</div>
        <?php endif; ?>

        <section class="scoresheet card" aria-labelledby="scoresheet-title">
            <header class="scoresheet-header">
                <h2>GULU UNIVERSITY</h2>
                <p>P.O. Box 166, Gulu &middot; Tel: +256-4714-32106 &middot; Fax: +256-4714-32094</p>
                <p>Email: headcs@gu.ac.ug &middot; www.gu.ac.ug</p>
                <h3>DEPARTMENT OF COMPUTER SCIENCE</h3>
                <h1 id="scoresheet-title"><?php echo htmlspecialchars($formRevision['template']['title']); ?></h1>
            </header>
            <p><?php echo htmlspecialchars($formRevision['template']['instructions']); ?></p>

            <div class="student-details">
                <div><strong>DATE:</strong> <?php echo htmlspecialchars($presentationDate); ?></div>
                <div><strong>Name of Student:</strong> <?php echo htmlspecialchars($selectedStudent['full_name']); ?></div>
                <div><strong>Reg. No:</strong> <?php echo htmlspecialchars($selectedStudent['registration_number'] ?: $selectedStudent['student_number']); ?></div>
                <div><strong>Course:</strong> <?php echo htmlspecialchars($selectedStudent['course'] ?: '—'); ?></div>
                <div><strong>Organization:</strong> <?php echo htmlspecialchars($selectedStudent['company_name'] ?: '—'); ?></div>
                <div><strong>Internship:</strong> <?php echo htmlspecialchars($selectedStudent['internship_title']); ?></div>
            </div>

            <form method="post" class="scoresheet-form"
                  onsubmit="return confirm('Submit this completed scoresheet? The total will be locked after submission.');">
                <?php echo csrfField(); ?>
                <input type="hidden" name="student_id" value="<?php echo (int)$selectedStudent['student_id']; ?>">
                <input type="hidden" name="form_template_id" value="<?php echo $formRevision['id'] === null ? '' : (int)$formRevision['id']; ?>">
                <div class="table-responsive">
                    <table class="scoresheet-table">
                        <thead>
                            <tr><th>Section</th><th>Marks</th><th>Score</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($criteria as $criterion):
                            $criterionId = $criterion['id'];
                            $maximum = $criterion['max_marks'];
                            $legacyColumn = $legacyCriteriaById[$criterionId]['column'] ?? null;
                            $legacyStoredValue = $legacyColumn !== null
                                ? ($existingScore[$legacyColumn] ?? '')
                                : '';
                            $storedValue = $existingCriteriaScores[$criterionId] ?? $legacyStoredValue;
                            $scoreValue = array_key_exists($criterionId, $submittedCriteria)
                                ? $submittedCriteria[$criterionId]
                                : $storedValue;
                        ?>
                            <tr>
                                <td>
                                    <strong><?php echo htmlspecialchars($criterion['label']); ?></strong>
                                    <small><?php echo htmlspecialchars($criterion['description']); ?></small>
                                </td>
                                <td class="maximum-score"><?php echo htmlspecialchars(rtrim(rtrim(number_format((float)$maximum, 2, '.', ''), '0'), '.')); ?></td>
                                <td>
                                    <?php if ($canEdit): ?>
                                        <input class="criterion-score" type="number"
                                               name="criteria[<?php echo htmlspecialchars($criterionId); ?>]"
                                               min="0" max="<?php echo htmlspecialchars((string)$maximum); ?>"
                                               step="0.01" value="<?php echo htmlspecialchars((string)$scoreValue); ?>"
                                               aria-label="<?php echo htmlspecialchars($criterion['label']); ?> score"
                                               required>
                                        <small class="criterion-validation" aria-live="polite"></small>
                                    <?php elseif ($storedValue !== ''): ?>
                                        <?php echo number_format((float)$storedValue, 2); ?>
                                    <?php else: ?>
                                        —
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                            <tr class="scoresheet-total">
                                <th>TOTAL</th>
                                <th>60</th>
                                <th><output id="presentation-total"><?php echo $existingScore ? number_format((float)$existingScore['score'], 2) : '0.00'; ?></output></th>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="examiner-details">
                    <strong>Name of Examiner:</strong> <?php echo htmlspecialchars($lecturerName); ?>
                    <span><strong>Sign:</strong> ____________________</span>
                </div>

                <?php if ($canEdit): ?>
                    <div class="scoresheet-submit">
                        <p>The total is calculated from the section scores. Maximum score: 60.</p>
                        <button class="btn btn-primary" id="submit-scoresheet" type="submit">Submit scoresheet</button>
                    </div>
                <?php elseif ($isActivePresentation && $existingScore): ?>
                    <p class="muted">Your score is locked. Ask an administrator to unlock it if it needs correction.</p>
                <?php endif; ?>
            </form>
        </section>
    <?php endif; ?>
</div>

<style>
    .marks-page { max-width: 1050px; margin: 0 auto; }
    .marks-page-heading { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
    .marks-page-heading p { color: var(--secondary-text); margin: 4px 0 0; }
    .student-search { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 12px; }
    .student-selector { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 16px; }
    .student-search label, .student-selector label { font-weight: 600; }
    .student-search input, .student-selector select { min-width: min(100%, 430px); padding: 10px; border: 1px solid var(--border-color); border-radius: 6px; background: var(--card-bg); color: var(--primary-text); }
    .session-status { padding: 12px 15px; border-radius: 7px; margin-bottom: 14px; }
    .session-status span { float: right; font-weight: 700; }
    .session-active { background: #edf7f3; color: #355f4f; }
    .session-waiting { background: #fdf7eb; color: #775c27; }
    .scoresheet { padding: 24px; border: 1px solid var(--border-color); }
    .scoresheet-header { text-align: center; border-bottom: 2px solid var(--primary-text); padding-bottom: 15px; }
    .scoresheet-header h2, .scoresheet-header h3, .scoresheet-header h1 { margin: 5px 0; }
    .scoresheet-header h2 { letter-spacing: .04em; }
    .scoresheet-header h1 { font-size: 1.15rem; }
    .scoresheet-header p { color: var(--secondary-text); font-size: .88rem; margin: 2px 0; }
    .student-details { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 24px; padding: 18px 0; }
    .scoresheet-table { width: 100%; border-collapse: collapse; }
    .scoresheet-table th, .scoresheet-table td { border: 1px solid var(--border-color); padding: 10px; text-align: left; vertical-align: middle; }
    .scoresheet-table thead th { background: #eef2f6; }
    .scoresheet-table td small { display: block; color: var(--secondary-text); margin-top: 3px; }
    .scoresheet-table .maximum-score, .scoresheet-table td:last-child, .scoresheet-total th:not(:first-child) { text-align: center; }
    .criterion-score { width: 100px; max-width: 100%; padding: 8px; border: 1px solid var(--border-color); border-radius: 5px; }
    .criterion-validation { display: block; color: #a33b37; font-size: .82rem; min-height: 1em; }
    .scoresheet-total { font-weight: 700; background: #f7f9fc; }
    .examiner-details { display: flex; justify-content: space-between; gap: 20px; flex-wrap: wrap; padding: 18px 0 8px; }
    .scoresheet-submit { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding-top: 10px; }
    .scoresheet-submit p, .muted { color: var(--secondary-text); }
    @media (max-width: 640px) {
        .student-details { grid-template-columns: 1fr; }
        .scoresheet { padding: 14px; }
        .scoresheet-table th, .scoresheet-table td { padding: 7px; }
        .session-status span { float: none; display: block; margin-top: 4px; }
    }
</style>

<script>
    (function () {
        var inputs = document.querySelectorAll('.criterion-score');
        var total = document.getElementById('presentation-total');
        var submit = document.getElementById('submit-scoresheet');
        if (!inputs.length || !total || !submit) return;

        function updateTotal() {
            var sum = 0;
            var valid = true;
            inputs.forEach(function (input) {
                var value = input.value === '' ? NaN : Number(input.value);
                var maximum = Number(input.max);
                var message = '';
                if (!Number.isFinite(value) || value < 0 || value > maximum) {
                    valid = false;
                    if (input.value !== '') {
                        message = 'Score must be between 0 and ' + maximum + '.';
                    }
                } else if (input.validity.stepMismatch) {
                    valid = false;
                    message = 'Use no more than two decimal places.';
                } else {
                    sum += value;
                }
                input.setCustomValidity(message);
                var validation = input.parentNode.querySelector('.criterion-validation');
                if (validation) validation.textContent = message;
            });
            total.textContent = sum.toFixed(2);
            submit.disabled = !valid;
        }

        inputs.forEach(function (input) {
            input.addEventListener('input', updateTotal);
        });
        updateTotal();
    }());
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
