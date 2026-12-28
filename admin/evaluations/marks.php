<?php
$pageTitle = 'Internship Marks and Presentation';
$pageSubtitle = 'Manage presentation sessions, results publication, and score locks';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/internship_marks.php';
require_once dirname(__DIR__, 2) . '/includes/university_evaluations.php';

if (!internshipMarksSchemaReady()) {
    setFlash('error', 'Internship marks are not initialized. Import the internship marks SQL files in database/ and reload this page.');
    redirect(BASE_URL . '/admin/dashboard.php');
    exit;
}

$facultyScope = getFacultyScope();
$studentScopeSql = $facultyScope === null ? '' : ' AND faculty_id = ?';
$studentScopeParams = $facultyScope === null ? [] : [(int)$facultyScope];
$candidateScopeSql = $facultyScope === null ? '' : ' AND s.faculty_id = ?';
$candidateScopeParams = $facultyScope === null ? [] : [(int)$facultyScope];
$redirectUrl = BASE_URL . '/admin/evaluations/marks.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        redirect($redirectUrl);
        exit;
    }

    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    $studentId = filter_var($_POST['student_id'] ?? null, FILTER_VALIDATE_INT);

    if ($action === 'start_all_sessions') {
        $candidateCount = (int)dbFetchValue(
            "SELECT COUNT(*) FROM students s
             WHERE s.faculty_id IS NOT NULL
               AND EXISTS (SELECT 1 FROM internships i
                           WHERE i.student_id = s.student_id AND i.is_deleted = 0)
               {$candidateScopeSql}",
            $candidateScopeParams
        );
        if ($candidateCount === 0) {
            setFlash('warning', 'There are no students with internships in this scope.');
        } else {
            dbBeginTransaction();
            try {
                dbExecute(
                    "UPDATE presentation_sessions ps
                     JOIN students s ON s.student_id = ps.student_id
                     SET ps.status = 'closed'
                     WHERE ps.status = 'active'{$candidateScopeSql}",
                    $candidateScopeParams
                );
                dbExecute(
                    "INSERT INTO presentation_sessions (student_id, faculty_id, status)
                     SELECT s.student_id, s.faculty_id, 'active'
                     FROM students s
                     WHERE s.faculty_id IS NOT NULL
                       AND EXISTS (SELECT 1 FROM internships i
                                   WHERE i.student_id = s.student_id AND i.is_deleted = 0)
                       {$candidateScopeSql}",
                    $candidateScopeParams
                );
                dbCommit();
                setFlash('success', 'Presentation sessions started for ' . $candidateCount . ' students.');
            } catch (Throwable $exception) {
                if (db()->getConnection()->inTransaction()) {
                    dbRollback();
                }
                throw $exception;
            }
        }
    } elseif ($action === 'close_all_sessions') {
        $closeSql = $facultyScope === null ? '' : ' AND faculty_id = ?';
        $statement = dbExecute(
            "UPDATE presentation_sessions SET status = 'closed'
             WHERE status = 'active'{$closeSql}",
            $facultyScope === null ? [] : [(int)$facultyScope]
        );
        setFlash('success', $statement->rowCount() . ' presentation sessions closed.');
    } elseif ($action === 'close_session') {
        $sessionId = filter_var($_POST['session_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$sessionId || $sessionId <= 0) {
            setFlash('error', 'The active presentation session is invalid.');
        } else {
            $session = dbFetchOne(
                'SELECT id, faculty_id FROM presentation_sessions WHERE id = ? AND status = ?',
                [(int)$sessionId, 'active']
            );
            if (!$session || ($facultyScope !== null && (int)$session['faculty_id'] !== (int)$facultyScope)) {
                setFlash('error', 'That presentation session is outside your faculty scope or is no longer active.');
            } else {
                dbExecute(
                    "UPDATE presentation_sessions SET status = 'closed'
                     WHERE id = ? AND status = 'active'",
                    [(int)$sessionId]
                );
                setFlash('success', 'Presentation session closed.');
            }
        }
    } elseif ($action === 'publish' || $action === 'unpublish') {
        $student = $studentId && $studentId > 0
            ? dbFetchOne(
                'SELECT student_id FROM students WHERE student_id = ?' . $studentScopeSql,
                array_merge([(int)$studentId], $studentScopeParams)
            )
            : null;
        if (!$student) {
            setFlash('error', 'Choose a valid student.');
        } elseif ($action === 'publish') {
            $marks = internshipMarksGetResult((int)$studentId);
            if (!$marks || $marks['coursework_mark'] === null || $marks['presentation_mark'] === null) {
                setFlash('error', 'Results can only be published after all three scores are locked for both stages.');
            } else {
                dbExecute(
                    'UPDATE students SET results_published = 1 WHERE student_id = ?' . $studentScopeSql,
                    array_merge([(int)$studentId], $studentScopeParams)
                );
                setFlash('success', 'Results published for the student.');
            }
        } else {
            dbExecute(
                'UPDATE students SET results_published = 0 WHERE student_id = ?' . $studentScopeSql,
                array_merge([(int)$studentId], $studentScopeParams)
            );
            setFlash('success', 'Results unpublished for the student.');
        }
    } elseif ($action === 'publish_all_eligible') {
        $statement = dbExecute(
            'UPDATE students s
             JOIN internship_mark_results marks ON marks.student_id = s.student_id
             SET s.results_published = 1
             WHERE s.results_published = 0
               AND marks.coursework_mark IS NOT NULL
               AND marks.presentation_mark IS NOT NULL' .
                ($facultyScope === null ? '' : ' AND s.faculty_id = ?'),
            $facultyScope === null ? [] : [(int)$facultyScope]
        );
        $publishedCount = $statement->rowCount();
        setFlash(
            $publishedCount > 0 ? 'success' : 'warning',
            $publishedCount > 0
                ? $publishedCount . ' eligible student result(s) published.'
                : 'There are no unpublished results that meet the publication requirements in this scope.'
        );
    } elseif ($action === 'unlock_score') {
        $evaluationId = filter_var($_POST['evaluation_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$evaluationId || $evaluationId <= 0) {
            setFlash('error', 'The score to unlock is invalid.');
        } else {
            dbBeginTransaction();
            try {
                $evaluation = dbFetchOne(
                    'SELECT ev.student_id, s.faculty_id
                     FROM internship_mark_evaluations ev
                     JOIN students s ON s.student_id = ev.student_id
                     WHERE ev.id = ? AND ev.locked = 1' .
                         ($facultyScope === null ? '' : ' AND s.faculty_id = ?') . '
                     FOR UPDATE',
                    array_merge(
                        [(int)$evaluationId],
                        $facultyScope === null ? [] : [(int)$facultyScope]
                    )
                );
                if ($evaluation) {
                    dbExecute(
                        'UPDATE internship_mark_evaluations SET locked = 0
                         WHERE id = ? AND locked = 1',
                        [(int)$evaluationId]
                    );
                    dbExecute(
                        'UPDATE students SET results_published = 0 WHERE student_id = ?',
                        [(int)$evaluation['student_id']]
                    );
                }
                dbCommit();
            } catch (Throwable $exception) {
                if (db()->getConnection()->inTransaction()) {
                    dbRollback();
                }
                throw $exception;
            }
            setFlash(
                $evaluation ? 'success' : 'warning',
                $evaluation
                    ? 'Score unlocked. The evaluator can now submit a replacement.'
                    : 'That score is already unlocked or no longer exists.'
            );
        }
    } else {
        setFlash('error', 'Unknown marks-management action.');
    }

    redirect($redirectUrl);
    exit;
}

$studentFilterSql = $facultyScope === null ? '' : ' WHERE s.faculty_id = ?';
$presentationCandidateCount = (int)dbFetchValue(
    "SELECT COUNT(*) FROM students s
     WHERE s.faculty_id IS NOT NULL
       AND EXISTS (SELECT 1 FROM internships i
                   WHERE i.student_id = s.student_id AND i.is_deleted = 0)
       {$candidateScopeSql}",
    $candidateScopeParams
);
$students = dbFetchAll(
    "SELECT s.student_id, s.full_name, s.student_number, s.registration_number,
            EXISTS(SELECT 1 FROM internships candidate_i
                   WHERE candidate_i.student_id = s.student_id AND candidate_i.is_deleted = 0) AS has_internship,
            COALESCE(NULLIF(s.course, ''), (
                SELECT i.title FROM internships i
                WHERE i.student_id = s.student_id AND i.is_deleted = 0
                ORDER BY i.internship_id DESC LIMIT 1
            ), 'Internship') AS result_code,
            s.results_published,
            marks.coursework_mark, marks.presentation_mark, marks.final_mark,
            active_session.id AS active_session_id
     FROM students s
     LEFT JOIN internship_mark_results marks ON marks.student_id = s.student_id
     LEFT JOIN presentation_sessions active_session
       ON active_session.student_id = s.student_id
      AND active_session.status = 'active'
     $studentFilterSql
     ORDER BY s.full_name",
    $studentScopeParams
);
$eligibleUnpublishedCount = (int)dbFetchValue(
    'SELECT COUNT(*)
     FROM students s
     JOIN internship_mark_results marks ON marks.student_id = s.student_id
     WHERE s.results_published = 0
       AND marks.coursework_mark IS NOT NULL
       AND marks.presentation_mark IS NOT NULL' .
        ($facultyScope === null ? '' : ' AND s.faculty_id = ?'),
    $facultyScope === null ? [] : [(int)$facultyScope]
);
$sessionFilterSql = $facultyScope === null ? '' : ' AND ps.faculty_id = ?';
$activeSessions = dbFetchAll(
    "SELECT ps.id, ps.student_id, s.full_name, s.student_number
     FROM presentation_sessions ps
     JOIN students s ON s.student_id = ps.student_id
     WHERE ps.status = 'active'{$sessionFilterSql}
     ORDER BY ps.id DESC",
    $facultyScope === null ? [] : [(int)$facultyScope]
);
$scoreFilterSql = $facultyScope === null ? '' : ' WHERE s.faculty_id = ?';
$scores = dbFetchAll(
    "    SELECT ev.id, ev.student_id, ev.stage, ev.evaluator_role, ev.score,
           ev.max_score, ev.locked, ev.submitted_at, s.full_name,
           s.student_number, s.registration_number,
            COALESCE(u.email, CONCAT('User #', ev.evaluator_id)) AS evaluator
     FROM internship_mark_evaluations ev
     JOIN students s ON s.student_id = ev.student_id
     LEFT JOIN users u ON u.user_id = ev.evaluator_id
     $scoreFilterSql
     ORDER BY ev.submitted_at DESC, ev.id DESC",
    $facultyScope === null ? [] : [(int)$facultyScope]
);
$scoresByStudent = [];
foreach ($scores as $score) {
    $scoresByStudent[(int)$score['student_id']][] = $score;
}

$firstSupervisionScore = 'NULL';
$secondSupervisionScore = 'NULL';
$supervisionJoin = '';
if (universityEvaluationTableExists()) {
    $firstSupervisionScore = 'supervision.first_supervision_score_out_of_40';
    $secondSupervisionScore = 'supervision.second_supervision_score_out_of_40';
    $supervisionJoin = "
        LEFT JOIN (
            SELECT ue.internship_id,
                   ROUND(AVG(CASE WHEN ue.supervision_number = 1 THEN
                       COALESCE(ue.form_total_score, ue.score_technical_learning +
                           ue.score_planning_organising + ue.score_professionalism +
                           ue.score_communication + ue.score_motivation_commitment +
                           ue.score_responsiveness_flexibility + ue.score_analysis_judgement)
                   END), 2) AS first_supervision_score_out_of_40,
                   ROUND(AVG(CASE WHEN ue.supervision_number = 2 THEN
                       COALESCE(ue.form_total_score, ue.score_technical_learning +
                           ue.score_planning_organising + ue.score_professionalism +
                           ue.score_communication + ue.score_motivation_commitment +
                           ue.score_responsiveness_flexibility + ue.score_analysis_judgement)
                   END), 2) AS second_supervision_score_out_of_40
            FROM university_supervisor_evaluations ue
            WHERE ue.status IN ('draft', 'pending', 'approved')
            GROUP BY ue.internship_id
        ) supervision ON supervision.internship_id = i.internship_id";
}
$scoreRegisterRows = dbFetchAll(
    "SELECT i.internship_id, i.title AS internship_title,
            s.student_id, s.full_name, s.student_number,
            s.registration_number, s.course,
            COALESCE(employer_mark.score, employer_eval.employer_score_out_of_40)
                AS employer_evaluation_score,
            {$firstSupervisionScore} AS first_supervision_score_out_of_40,
            {$secondSupervisionScore} AS second_supervision_score_out_of_40,
            CASE
                WHEN COALESCE(employer_mark.score, employer_eval.employer_score_out_of_40) IS NOT NULL
                 AND {$firstSupervisionScore} IS NOT NULL
                 AND {$secondSupervisionScore} IS NOT NULL
                THEN ROUND((
                    COALESCE(employer_mark.score, employer_eval.employer_score_out_of_40) +
                    {$firstSupervisionScore} +
                    {$secondSupervisionScore}
                ) / 3, 2)
                ELSE NULL
            END AS combined_average_out_of_40
     FROM students s
     JOIN internships i ON i.student_id = s.student_id AND i.is_deleted = 0
     LEFT JOIN employers emp ON emp.employer_id = i.employer_id
     LEFT JOIN internship_mark_evaluations employer_mark
       ON employer_mark.student_id = s.student_id
      AND employer_mark.evaluator_id = emp.user_id
      AND employer_mark.stage = 'coursework'
      AND employer_mark.evaluator_role = 'employer'
     LEFT JOIN (
         SELECT e.internship_id,
                ROUND(AVG(CASE
                    WHEN e.assessment_total_score IS NOT NULL THEN e.assessment_total_score
                    WHEN e.status <> 'draft' THEN (
                        e.score_performance + e.score_communication +
                        e.score_initiative + e.score_teamwork +
                        e.score_professionalism
                    ) * 40 / 25
                    ELSE NULL
                END), 2) AS employer_score_out_of_40
         FROM evaluations e
         GROUP BY e.internship_id
     ) employer_eval ON employer_eval.internship_id = i.internship_id
     {$supervisionJoin}
     " . ($facultyScope === null ? '' : 'WHERE s.faculty_id = ?') . "
     ORDER BY s.full_name, i.internship_id DESC",
    $facultyScope === null ? [] : [(int)$facultyScope]
);
$scoreRegisterRows = array_values(array_filter($scoreRegisterRows, static function ($row) use ($scoresByStudent) {
    return !empty($scoresByStudent[(int)$row['student_id']])
        || $row['employer_evaluation_score'] !== null
        || $row['first_supervision_score_out_of_40'] !== null
        || $row['second_supervision_score_out_of_40'] !== null;
}));
$studentsWithScoreRows = array_fill_keys(
    array_map(static function ($row) {
        return (int)$row['student_id'];
    }, $scoreRegisterRows),
    true
);
foreach ($scoresByStudent as $studentId => $studentScores) {
    if (isset($studentsWithScoreRows[$studentId])) {
        continue;
    }
    $firstScore = reset($studentScores);
    $scoreRegisterRows[] = [
        'student_id' => $studentId,
        'full_name' => $firstScore['full_name'],
        'student_number' => $firstScore['student_number'],
        'registration_number' => $firstScore['registration_number'],
        'internship_title' => 'No active internship',
        'employer_evaluation_score' => null,
        'first_supervision_score_out_of_40' => null,
        'second_supervision_score_out_of_40' => null,
        'combined_average_out_of_40' => null,
    ];
}

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="container marks-admin-page">
    <div class="page-actions-top">
        <h1>Internship Marks</h1>
        <div class="page-actions-links">
            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/evaluations/presentation_scoresheet.php">Presentation scoresheets</a>
            <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/admin/evaluations/export_internship_marks.php">Export results CSV</a>
        </div>
    </div>

    <section class="card">
        <h2>Presentation sessions<?php echo $facultyScope === null ? '' : ' — your faculty'; ?></h2>
        <p>Start presentation sessions for all students with an internship in your scope at once. Lecturers can then select students from the roster.</p>
        <form method="post" class="bulk-session-actions"
              onsubmit="return confirm('Start presentation sessions for all <?php echo (int)$presentationCandidateCount; ?> eligible students?');">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="start_all_sessions">
            <button class="btn btn-primary" type="submit" <?php echo $presentationCandidateCount === 0 ? 'disabled' : ''; ?>>
                Start presentations for all (<?php echo (int)$presentationCandidateCount; ?>)
            </button>
        </form>

        <?php if ($activeSessions): ?>
            <div class="active-sessions-summary">
                <strong><?php echo count($activeSessions); ?> active student sessions</strong>
                <form method="post" onsubmit="return confirm('Close all active presentation sessions in this scope?');">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" value="close_all_sessions">
                    <button class="btn btn-secondary" type="submit">Close all sessions</button>
                </form>
            </div>
            <details class="active-sessions-list">
                <summary>View lecturer submission counters</summary>
                <?php foreach ($activeSessions as $activeSession): ?>
                    <div class="active-session-row">
                        <strong><?php echo htmlspecialchars($activeSession['full_name']); ?></strong>
                        <span class="live-count" data-student-id="<?php echo (int)$activeSession['student_id']; ?>">
                            Checking lecturer submissions...
                        </span>
                    </div>
                <?php endforeach; ?>
            </details>
        <?php else: ?>
            <p>No presentation sessions are active in this scope.</p>
        <?php endif; ?>
    </section>

    <section class="card">
        <h2>Results publication</h2>
        <p>The Cw. M and Ex. M columns show each stage average after all three evaluator scores are locked. Individual submissions are listed below under Submitted scores.</p>
        <form method="post" class="bulk-result-publish"
              onsubmit="return confirm('Publish results for all <?php echo (int)$eligibleUnpublishedCount; ?> eligible students in this scope?');">
            <?php echo csrfField(); ?>
            <input type="hidden" name="action" value="publish_all_eligible">
            <button class="btn btn-primary" type="submit" <?php echo $eligibleUnpublishedCount === 0 ? 'disabled' : ''; ?>>
                Publish all eligible results (<?php echo (int)$eligibleUnpublishedCount; ?>)
            </button>
        </form>
        <div class="table-responsive">
            <table class="marks-table">
                <thead><tr><th>Student</th><th>Code</th><th>Cw. M</th><th>Ex. M</th><th>FM</th><th>Publication</th><th>Action</th></tr></thead>
                <tbody>
                <?php foreach ($students as $student): ?>
                    <tr>
                        <td><?php echo htmlspecialchars($student['full_name']); ?></td>
                        <td><?php echo htmlspecialchars($student['result_code']); ?></td>
                        <td><?php echo $student['coursework_mark'] === null ? '—' : (int)$student['coursework_mark']; ?></td>
                        <td><?php echo $student['presentation_mark'] === null ? '—' : (int)$student['presentation_mark']; ?></td>
                        <td><?php echo $student['final_mark'] === null ? '—' : (int)$student['final_mark']; ?></td>
                        <td><?php echo (int)$student['results_published'] === 1 ? 'Published' : 'Hidden'; ?></td>
                        <td>
                            <form method="post">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="student_id" value="<?php echo (int)$student['student_id']; ?>">
                                <input type="hidden" name="action" value="<?php echo (int)$student['results_published'] === 1 ? 'unpublish' : 'publish'; ?>">
                                <button class="btn btn-secondary" type="submit">
                                    <?php echo (int)$student['results_published'] === 1 ? 'Unpublish' : 'Publish'; ?>
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$students): ?><tr><td colspan="7">No students found.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card">
        <h2>Submitted scores by student</h2>
        <p>Employer evaluation and supervision scores are aligned on one row. Expand individual submissions to review or unlock coursework and presentation entries.</p>
        <div class="table-responsive">
            <table class="marks-table">
                <thead>
                    <tr>
                        <th>Student / internship</th>
                        <th>Employer evaluation</th>
                        <th>1st supervision</th>
                        <th>2nd supervision</th>
                        <th>Combined average</th>
                        <th>Individual submissions</th>
                    </tr>
                </thead>
                <tbody>
                <?php $displayedStudentSubmissions = []; ?>
                <?php foreach ($scoreRegisterRows as $scoreRow):
                    $rowStudentId = (int)$scoreRow['student_id'];
                    $studentSubmissions = isset($displayedStudentSubmissions[$rowStudentId])
                        ? []
                        : ($scoresByStudent[$rowStudentId] ?? []);
                    if ($studentSubmissions) {
                        $displayedStudentSubmissions[$rowStudentId] = true;
                    }
                ?>
                    <tr>
                        <td>
                            <strong><?php echo htmlspecialchars($scoreRow['full_name']); ?></strong><br>
                            <span><?php echo htmlspecialchars($scoreRow['registration_number'] ?: $scoreRow['student_number']); ?></span><br>
                            <small><?php echo htmlspecialchars($scoreRow['internship_title']); ?></small>
                        </td>
                        <td><?php echo $scoreRow['employer_evaluation_score'] === null ? '—' : number_format((float)$scoreRow['employer_evaluation_score'], 2) . ' / 40'; ?></td>
                        <td><?php echo $scoreRow['first_supervision_score_out_of_40'] === null ? '—' : number_format((float)$scoreRow['first_supervision_score_out_of_40'], 2) . ' / 40'; ?></td>
                        <td><?php echo $scoreRow['second_supervision_score_out_of_40'] === null ? '—' : number_format((float)$scoreRow['second_supervision_score_out_of_40'], 2) . ' / 40'; ?></td>
                        <td><?php echo $scoreRow['combined_average_out_of_40'] === null ? '—' : number_format((float)$scoreRow['combined_average_out_of_40'], 2) . ' / 40'; ?></td>
                        <td>
                            <?php if ($studentSubmissions): ?>
                                <details class="score-details">
                                    <summary>View <?php echo count($studentSubmissions); ?> submission(s)</summary>
                                    <div class="table-responsive">
                                        <table class="score-details-table">
                                            <thead>
                                                <tr><th>Stage</th><th>Evaluator role</th><th>Evaluator</th><th>Score</th><th>Status</th><th>Action</th></tr>
                                            </thead>
                                            <tbody>
                                            <?php foreach ($studentSubmissions as $submission): ?>
                                                <tr>
                                                    <td><?php echo htmlspecialchars(ucfirst($submission['stage'])); ?></td>
                                                    <td><?php echo htmlspecialchars(str_replace('_', ' ', $submission['evaluator_role'])); ?></td>
                                                    <td><?php echo htmlspecialchars($submission['evaluator']); ?></td>
                                                    <td><?php echo number_format((float)$submission['score'], 2); ?> / <?php echo (int)$submission['max_score']; ?></td>
                                                    <td><?php echo (int)$submission['locked'] === 1 ? 'Locked' : 'Unlocked'; ?></td>
                                                    <td>
                                                        <?php if ($submission['stage'] === 'presentation'): ?>
                                                            <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/admin/evaluations/presentation_scoresheet.php?student_id=<?php echo (int)$submission['student_id']; ?>">
                                                                View scoresheet
                                                            </a>
                                                        <?php endif; ?>
                                                        <?php if ((int)$submission['locked'] === 1): ?>
                                                            <form method="post" onsubmit="return confirm('Unlock this score so the evaluator can replace it?');">
                                                                <?php echo csrfField(); ?>
                                                                <input type="hidden" name="action" value="unlock_score">
                                                                <input type="hidden" name="evaluation_id" value="<?php echo (int)$submission['id']; ?>">
                                                                <button class="btn btn-secondary" type="submit">Unlock</button>
                                                            </form>
                                                        <?php else: ?>
                                                            <span class="muted">Awaiting replacement</span>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                            </tbody>
                                        </table>
                                    </div>
                                </details>
                            <?php else: ?>
                                <span class="muted">No individual submissions</span>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$scoreRegisterRows): ?><tr><td colspan="6">No marks have been submitted.</td></tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<style>
    .marks-admin-page { max-width: 1450px; margin: 0 auto; }
    .marks-admin-page .card { padding: 20px; margin-bottom: 18px; }
    .page-actions-top { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; }
    .marks-table { width: 100%; }
    .marks-table th, .marks-table td { vertical-align: middle; }
    .page-actions-links { display: flex; gap: 10px; flex-wrap: wrap; }
    .bulk-session-actions { margin: 14px 0; }
    .bulk-session-actions button:disabled { opacity: .55; cursor: not-allowed; }
    .bulk-result-publish { margin: 14px 0; }
    .bulk-result-publish button:disabled { opacity: .55; cursor: not-allowed; }
    .active-sessions-summary { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin: 14px 0; }
    .active-sessions-list summary { cursor: pointer; color: var(--accent-color); font-weight: 600; padding: 8px 0; }
    .live-count { margin-left: 12px; color: var(--secondary-text); }
    .active-session-row { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; padding: 10px 0; border-bottom: 1px solid var(--border-color); }
    .active-session-row p { margin: 0; }
    .muted { color: var(--secondary-text); }
    .score-details summary { cursor: pointer; color: var(--accent-color); font-weight: 600; }
    .score-details-table { min-width: 760px; margin-top: 10px; }
    .score-details-table form { margin: 0; }
</style>

<script>
    (function () {
        var counters = document.querySelectorAll('.live-count[data-student-id]');
        if (!counters.length) return;

        function refreshAll() {
            fetch('<?php echo BASE_URL; ?>/admin/evaluations/status.php', {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' }
            })
                .then(function (response) {
                    if (!response.ok) throw new Error('Unable to load presentation status.');
                    return response.json();
                })
                .then(function (data) {
                    var sessionsByStudent = {};
                    (data.sessions || []).forEach(function (session) {
                        sessionsByStudent[String(session.student_id)] = session;
                    });
                    counters.forEach(function (counter) {
                        var session = sessionsByStudent[counter.getAttribute('data-student-id')];
                        counter.textContent = session
                            ? session.submitted + ' of 3 lecturers submitted'
                            : 'Session no longer active';
                    });
                })
                .catch(function () {
                    counters.forEach(function (counter) {
                        counter.textContent = 'Status unavailable';
                    });
                });
        }

        refreshAll();
        window.setInterval(refreshAll, 5000);
    }());
</script>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
