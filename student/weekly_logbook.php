<?php
// student/weekly_logbook.php - Fill in the online weekly internship logbook.

$pageTitle = 'Weekly Logbook';
$pageSubtitle = 'Complete your weekly internship record for your supervisor';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/notify.php';
require_once dirname(__DIR__) . '/includes/weekly_logbook.php';
require_once dirname(__DIR__) . '/includes/internship_periods.php';

$logbookStudent = dbFetchOne(
    'SELECT student_id, full_name, student_number, registration_number, user_id, faculty_id
     FROM students WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);

if (!$logbookStudent) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

if (empty($logbookStudent['faculty_id'])) {
    setFlash('error', 'Your student profile is not assigned to a faculty. Contact your faculty administrator.');
    redirect(BASE_URL . '/student/dashboard.php');
    exit;
}

$logbookSections = getFacultyWeeklyLogbookSections((int)$logbookStudent['faculty_id']);
$currentPeriod = getCurrentInternshipPeriod();
$today = date('Y-m-d');
$sharedPeriodStarted = $currentPeriod
    && !empty($currentPeriod['started_at'])
    && isset($currentPeriod['start_date'], $currentPeriod['end_date'])
    && validateDate($currentPeriod['start_date'])
    && validateDate($currentPeriod['end_date'])
    && $currentPeriod['start_date'] <= $today
    && $currentPeriod['end_date'] >= $today;
$internshipAvailabilityCondition = $sharedPeriodStarted
    ? "(i.status IN ('in_progress', 'active', 'approved')
        OR (i.status = 'pending' AND i.start_date <= CURDATE() AND i.end_date >= CURDATE()))"
    : "i.status IN ('in_progress', 'active', 'approved')";

$internships = dbFetchAll(
    "SELECT i.internship_id, i.title, i.start_date, i.end_date,
            e.company_name, us.full_name AS supervisor_name, us.title AS supervisor_title
     FROM internships i
     JOIN employers e ON e.employer_id = i.employer_id
     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id AND sa.status = 'active'
     JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id AND us.status = 'active'
     JOIN users supervisor_user ON supervisor_user.user_id = us.user_id
       AND supervisor_user.status = 'active' AND supervisor_user.is_deleted = 0
     WHERE i.student_id = ? AND {$internshipAvailabilityCondition}
       AND i.is_deleted = 0
     ORDER BY (i.start_date <= CURDATE() AND i.end_date >= CURDATE()) DESC,
              i.start_date DESC, i.internship_id DESC",
    [(int)$logbookStudent['student_id']]
);
$activeInternship = $internships[0] ?? null;
$activeInternshipId = $activeInternship ? (int)$activeInternship['internship_id'] : 0;

$errors = [];
$submitted = false;
$answers = [];
$postedAnswers = isset($_POST['answers']) && is_array($_POST['answers']) ? $_POST['answers'] : [];
foreach ($logbookSections as $section) {
    foreach ($section['fields'] as $field) {
        $answer = $postedAnswers[$field['key']] ?? '';
        $answers[$field['key']] = is_scalar($answer) ? trim((string)$answer) : '';
    }
}
$weekNumber = isset($_POST['week_number']) ? (int)$_POST['week_number'] : 1;
$recordDate = trim($_POST['record_date'] ?? date('Y-m-d'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    if ($weekNumber < 1 || $weekNumber > 60) {
        $errors[] = 'Week number must be between 1 and 60.';
    }
    if ($recordDate === '' || !validateDate($recordDate)) {
        $errors[] = 'Enter a valid logbook date.';
    }
    if (!array_filter($answers, static function ($answer) {
        return $answer !== '';
    })) {
        $errors[] = 'Complete at least one response in your logbook.';
    }

    foreach ($answers as $field => $answer) {
        if (mb_strlen($answer, 'UTF-8') > 5000) {
            $errors[] = 'Each written response must be no longer than 5,000 characters.';
            break;
        }
    }

    if (empty($errors)) {
        $internship = dbFetchOne(
            "SELECT i.internship_id, i.title AS internship_title,
                    i.start_date, i.end_date, e.company_name,
                    sa.assignment_id, us.user_id AS supervisor_user_id,
                    us.full_name AS supervisor_name
             FROM internships i
             JOIN employers e ON e.employer_id = i.employer_id
             JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
               AND sa.status = 'active'
             JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
               AND us.status = 'active'
             JOIN users supervisor_user ON supervisor_user.user_id = us.user_id
               AND supervisor_user.status = 'active' AND supervisor_user.is_deleted = 0
             WHERE i.internship_id = ? AND i.student_id = ?
               AND {$internshipAvailabilityCondition} AND i.is_deleted = 0",
            [$activeInternshipId, (int)$logbookStudent['student_id']]
        );

        if (!$internship) {
            $errors[] = 'That internship does not have an active assigned supervisor.';
        } else {
            $reportTitle = 'Weekly Logbook - Week ' . $weekNumber;
            $logbookDirectory = REPORT_UPLOAD_PATH . '/weekly-logbooks';
            $fileName = '';
            $filePath = '';
            $fileCreated = false;
            $transactionStarted = false;

            try {
                if (!is_dir($logbookDirectory) && !mkdir($logbookDirectory, 0750, true) && !is_dir($logbookDirectory)) {
                    throw new RuntimeException('Could not create the weekly logbook storage directory.');
                }

                dbBeginTransaction();
                $transactionStarted = true;

                dbFetchOne(
                    'SELECT internship_id FROM internships WHERE internship_id = ? AND student_id = ? FOR UPDATE',
                    [$activeInternshipId, (int)$logbookStudent['student_id']]
                );

                $internship = dbFetchOne(
                    "SELECT i.internship_id, i.title AS internship_title,
                            i.start_date, i.end_date, e.company_name,
                            us.user_id AS supervisor_user_id, us.full_name AS supervisor_name
                     FROM internships i
                     JOIN employers e ON e.employer_id = i.employer_id
                     JOIN supervisor_assignments sa ON sa.internship_id = i.internship_id
                       AND sa.status = 'active'
                     JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
                       AND us.status = 'active'
                     JOIN users supervisor_user ON supervisor_user.user_id = us.user_id
                       AND supervisor_user.status = 'active' AND supervisor_user.is_deleted = 0
                     WHERE i.internship_id = ? AND i.student_id = ?
                       AND {$internshipAvailabilityCondition} AND i.is_deleted = 0
                     FOR UPDATE",
                    [$activeInternshipId, (int)$logbookStudent['student_id']]
                );
                if (!$internship) {
                    throw new DomainException('This internship no longer has an active assigned supervisor.');
                }

                $existing = dbFetchOne(
                    "SELECT report_id FROM internship_reports
                     WHERE internship_id = ? AND student_id = ?
                       AND report_type = 'other' AND title = ?
                       AND file_path LIKE 'weekly_logbook_%'",
                    [$activeInternshipId, (int)$logbookStudent['student_id'], $reportTitle]
                );
                if ($existing) {
                    throw new DomainException('You have already submitted a logbook for this week and internship.');
                }

                $fileName = 'weekly_logbook_' . bin2hex(random_bytes(16)) . '.json';
                $filePath = $logbookDirectory . '/' . $fileName;
                $payload = [
                    'week_number' => $weekNumber,
                    'record_date' => $recordDate,
                    'sections' => $logbookSections,
                    'answers' => $answers,
                ];
                $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
                if (file_put_contents($filePath, $encoded, LOCK_EX) === false) {
                    throw new RuntimeException('Could not save the weekly logbook contents.');
                }
                $fileCreated = true;

                $reportId = dbInsert('internship_reports', [
                    'internship_id' => $activeInternshipId,
                    'student_id' => (int)$logbookStudent['student_id'],
                    'title' => $reportTitle,
                    'report_type' => 'other',
                    'file_path' => $fileName,
                    'submission_date' => date('Y-m-d H:i:s'),
                    'status' => 'submitted',
                ]);

                if (!$reportId) {
                    throw new RuntimeException('Could not save the weekly logbook submission.');
                }

                logAction(
                    (int)$_SESSION['user_id'],
                    'submitted_weekly_logbook',
                    'report',
                    (int)$reportId,
                    "Submitted week {$weekNumber} logbook for internship #{$activeInternshipId}"
                );

                dbCommit();
                $transactionStarted = false;
                $submitted = true;

                try {
                    createNotification(
                        (int)$internship['supervisor_user_id'],
                        $logbookStudent['full_name'] . ' submitted a weekly logbook for Week ' . $weekNumber . '.',
                        BASE_URL . '/supervisor/view_weekly_logbook.php?id=' . (int)$reportId
                    );
                    createNotification(
                        (int)$logbookStudent['user_id'],
                        'Your weekly logbook for Week ' . $weekNumber . ' was submitted to your supervisor.',
                        BASE_URL . '/student/my_reports.php'
                    );
                } catch (Throwable $e) {
                    error_log('Weekly logbook notification failed: ' . $e->getMessage());
                }

                setFlash('success', 'Your Week ' . $weekNumber . ' logbook was submitted to ' . $internship['supervisor_name'] . '.');
                $_POST = [];
                $answers = array_fill_keys(array_keys($answers), '');
                $weekNumber = 1;
                $recordDate = date('Y-m-d');
            } catch (DomainException $e) {
                if ($transactionStarted) {
                    dbRollback();
                }
                if ($fileCreated && is_file($filePath)) {
                    unlink($filePath);
                }
                $errors[] = $e->getMessage();
            } catch (Throwable $e) {
                if ($transactionStarted) {
                    dbRollback();
                }
                if ($fileCreated && is_file($filePath)) {
                    unlink($filePath);
                }
                error_log('Error submitting weekly logbook: ' . $e->getMessage());
                $errors[] = 'An error occurred while submitting your logbook. Please try again.';
            }
        }
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="weekly-logbook-page">
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/student/my_reports.php" class="btn btn-secondary">My Reports</a>
    </div>

    <?php if ($submitted): ?>
        <div class="alert alert-success">
            Your weekly logbook was submitted to your internship supervisor.
            <a href="<?php echo BASE_URL; ?>/student/my_reports.php">View your submissions</a>
            or <a href="<?php echo BASE_URL; ?>/student/weekly_logbook.php">submit another week</a>.
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <strong>Please correct the following:</strong>
            <ul><?php foreach ($errors as $error): ?><li><?php echo htmlspecialchars($error); ?></li><?php endforeach; ?></ul>
        </div>
    <?php endif; ?>

    <?php if (!$internships): ?>
        <section class="card empty-state">
            <h2>No supervised internship available</h2>
            <p>You can submit a weekly logbook once your internship has started and an active supervisor is assigned.</p>
        </section>
    <?php elseif (!$submitted): ?>
        <form method="POST" class="logbook-form">
            <?php echo csrfField(); ?>
            <section class="card">
                <div class="card-header"><h2 class="card-title">Logbook Details</h2></div>
                <div class="card-body form-grid">
                    <div class="form-group">
                        <div class="form-label">Current Internship</div>
                        <div class="form-control" role="status" style="height:auto;min-height:44px;">
                            <?php echo htmlspecialchars($activeInternship['title'] . ' at ' . $activeInternship['company_name'], ENT_QUOTES, 'UTF-8'); ?>
                            <br><small>Supervisor: <?php echo htmlspecialchars(trim(($activeInternship['supervisor_title'] ?? '') . ' ' . $activeInternship['supervisor_name']), ENT_QUOTES, 'UTF-8'); ?></small>
                        </div>
                        <div class="form-hint">Your logbook will be linked to this internship automatically.</div>
                    </div>
                    <div class="form-group">
                        <label for="week_number">Week number</label>
                        <input id="week_number" name="week_number" type="number" class="form-control" min="1" max="60" value="<?php echo (int)$weekNumber; ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="record_date">Date of this record</label>
                        <input id="record_date" name="record_date" type="date" class="form-control" value="<?php echo htmlspecialchars($recordDate); ?>" required>
                    </div>
                </div>
                <div class="card-body student-info">
                    <strong>Name:</strong> <?php echo htmlspecialchars((string)$logbookStudent['full_name']); ?>
                    &nbsp; <strong>Reg. No:</strong> <?php echo htmlspecialchars(trim((string)($logbookStudent['registration_number'] ?? '')) ?: 'Not provided'); ?>
                    <p>Company details will be included automatically from your current internship.</p>
                </div>
            </section>

            <?php foreach ($logbookSections as $section): ?>
                <section class="card">
                    <div class="card-header"><h2 class="card-title"><?php echo htmlspecialchars($section['title']); ?></h2></div>
                    <div class="card-body">
                        <?php foreach ($section['fields'] as $field): ?>
                            <div class="form-group">
                                <label for="<?php echo htmlspecialchars($field['key']); ?>"><?php echo htmlspecialchars($field['label']); ?></label>
                                <textarea id="<?php echo htmlspecialchars($field['key']); ?>" name="answers[<?php echo htmlspecialchars($field['key']); ?>]" class="form-control" rows="4" maxlength="5000"><?php echo htmlspecialchars($answers[$field['key']]); ?></textarea>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>
            <?php endforeach; ?>

            <div class="form-actions">
                <button type="submit" class="btn btn-primary">Submit Weekly Logbook</button>
                <a href="<?php echo BASE_URL; ?>/student/dashboard.php" class="btn btn-secondary">Cancel</a>
            </div>
        </form>
    <?php endif; ?>
</div>

<style>
    .weekly-logbook-page{max-width:1000px;margin:0 auto}.page-header-actions{display:flex;justify-content:flex-end;margin-bottom:16px}
    .card{background:var(--card-bg);border:1px solid var(--border-color);border-radius:12px;margin-bottom:18px;overflow:hidden}
    .card-header{padding:16px 20px;border-bottom:1px solid var(--border-color);background:var(--page-bg)}
    .card-title{margin:0;font-size:17px;color:var(--primary-text)}.card-body{padding:18px 20px}
    .form-grid{display:grid;grid-template-columns:2fr 1fr 1fr;gap:16px}.form-group{margin-bottom:18px}
    .form-group:last-child{margin-bottom:0}.form-group label{display:block;margin-bottom:7px;font-weight:600;color:var(--primary-text)}
    .form-control{width:100%;box-sizing:border-box;padding:10px 12px;border:1px solid var(--border-color);border-radius:7px;background:var(--card-bg);color:var(--primary-text);font:inherit}
    textarea.form-control{resize:vertical;min-height:80px;line-height:1.55}.student-info{border-top:1px solid var(--border-color);color:var(--primary-text)}
    .student-info p{color:var(--secondary-text);margin:8px 0 0}.form-actions{display:flex;gap:10px;flex-wrap:wrap;margin:18px 0}
    .btn{display:inline-flex;padding:10px 16px;border-radius:7px;font-weight:600;text-decoration:none;border:1px solid transparent;cursor:pointer}
    .btn-primary{background:var(--accent-color);color:#fff}.btn-secondary{background:var(--page-bg);color:var(--primary-text);border-color:var(--border-color)}
    .empty-state{padding:26px}.empty-state p{color:var(--secondary-text)}.alert{padding:14px 18px;border-radius:8px;margin-bottom:16px}
    .alert-danger{background:#FDF0ED;color:#8A4A3A}.alert-success{background:#EDF7F3;color:#2D6B56}
    @media(max-width:700px){.form-grid{grid-template-columns:1fr}.student-info{line-height:1.8}}
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
