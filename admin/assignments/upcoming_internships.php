<?php
// admin/assignments/upcoming_internships.php - Create and view annual internship cycles

$pageTitle = 'Upcoming Internships';
$pageSubtitle = 'Plan annual internship cycles and notify registered students';

define('REQUIRE_LOGIN', true);
define('REQUIRE_MAIN_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/mailer.php';
require_once dirname(__DIR__, 2) . '/includes/notify.php';
require_once dirname(__DIR__, 2) . '/includes/internship_cycles.php';

$cycleSchemaReady = isInternshipCycleSchemaReady();
$errors = [];
$cycleSaved = false;
$values = [
    'title' => '',
    'academic_year' => '',
    'target_year_of_study' => '',
    'start_date' => '',
    'end_date' => '',
    'requirements' => '',
    'additional_information' => '',
];
$createdCycleId = 0;
$recipientCount = (int)(dbFetchValue(
    "SELECT COUNT(*)
     FROM users u
     JOIN students s ON s.user_id = u.user_id
     WHERE u.role = 'student'
       AND u.is_deleted = 0
       AND u.email IS NOT NULL
       AND u.email <> ''"
) ?: 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$cycleSchemaReady) {
    $errors[] = 'Upcoming internship cycles are not enabled yet. Ask your database administrator to apply database/20261028_add_upcoming_internship_cycles.sql, then reload this page.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $cycleSchemaReady) {
    foreach ($values as $field => $unused) {
        $postedValue = $_POST[$field] ?? '';
        $values[$field] = is_string($postedValue) ? trim($postedValue) : '';
    }

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    }

    if ($values['title'] === '' || strlen($values['title']) > 255) {
        $errors[] = 'Enter a title of no more than 255 characters.';
    }

    if (!preg_match('/^\d{4}\/\d{4}$/', $values['academic_year'])) {
        $errors[] = 'Enter the academic year in the format YYYY/YYYY (for example, 2026/2027).';
    } else {
        $academicYearParts = explode('/', $values['academic_year']);
        if ((int)$academicYearParts[1] !== (int)$academicYearParts[0] + 1) {
            $errors[] = 'The second year in the academic year must be one greater than the first.';
        }
    }

    $targetYear = filter_var($values['target_year_of_study'], FILTER_VALIDATE_INT);
    if ($targetYear === false || $targetYear < 1 || $targetYear > 10) {
        $errors[] = 'Choose a valid target year of study (1–10).';
    }

    foreach (['start_date' => 'Start date', 'end_date' => 'End date'] as $field => $label) {
        if (!validateDate($values[$field])) {
            $errors[] = $label . ' must be a valid date.';
        } elseif (!validateDateNotInPast($values[$field])) {
            $errors[] = $label . ' cannot be in the past.';
        }
    }

    if (
        validateDate($values['start_date']) &&
        validateDate($values['end_date']) &&
        strtotime($values['end_date']) <= strtotime($values['start_date'])
    ) {
        $errors[] = 'End date must be after the start date.';
    }

    if (strlen($values['requirements']) > 10000) {
        $errors[] = 'Requirements cannot exceed 10,000 characters.';
    }
    if (strlen($values['additional_information']) > 10000) {
        $errors[] = 'Additional information cannot exceed 10,000 characters.';
    }

    if (!$errors) {
        try {
            dbBeginTransaction();
            $existingCycle = dbFetchOne(
                "SELECT cycle_id
                 FROM upcoming_internship_cycles
                 WHERE academic_year = ? AND target_year_of_study = ?
                 LIMIT 1
                 FOR UPDATE",
                [$values['academic_year'], $targetYear]
            );
            if ($existingCycle) {
                throw new InvalidArgumentException(
                    'An internship cycle already exists for this academic year and year of study.'
                );
            }

            $createdCycleId = (int)dbInsert('upcoming_internship_cycles', [
                'title' => $values['title'],
                'academic_year' => $values['academic_year'],
                'target_year_of_study' => $targetYear,
                'start_date' => $values['start_date'],
                'end_date' => $values['end_date'],
                'requirements' => $values['requirements'] !== '' ? $values['requirements'] : null,
                'additional_information' => $values['additional_information'] !== '' ? $values['additional_information'] : null,
                'created_by' => (int)$_SESSION['user_id'],
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if ($createdCycleId <= 0) {
                throw new RuntimeException('The internship cycle could not be saved.');
            }

            logAction(
                (int)$_SESSION['user_id'],
                'created_upcoming_internship_cycle',
                'upcoming_internship_cycle',
                $createdCycleId,
                "Created {$values['academic_year']} internship cycle for year {$targetYear} students."
            );

            if (!dbCommit()) {
                throw new RuntimeException('The internship cycle could not be committed.');
            }
            $cycleSaved = true;

            $students = dbFetchAll(
                "SELECT u.user_id, u.email, s.full_name
                 FROM users u
                 JOIN students s ON s.user_id = u.user_id
                 WHERE u.role = 'student'
                   AND u.is_deleted = 0
                   AND u.email IS NOT NULL
                   AND u.email <> ''
                 ORDER BY u.user_id"
            );

            $sentCount = 0;
            $failedCount = 0;
            $notificationSentCount = 0;
            $notificationFailedCount = 0;
            $subject = 'Upcoming internship: ' . preg_replace('/[\r\n]+/', ' ', $values['title']);
            $notificationMessage = sprintf(
                'Upcoming internship: %s (%s), for Year %d students. Dates: %s to %s. Requirements and full instructions were sent to your registered email.',
                $values['title'],
                $values['academic_year'],
                (int)$targetYear,
                formatDate($values['start_date'], 'd M Y'),
                formatDate($values['end_date'], 'd M Y')
            );
            $safeTitle = htmlspecialchars($values['title'], ENT_QUOTES, 'UTF-8');
            $safeAcademicYear = htmlspecialchars($values['academic_year'], ENT_QUOTES, 'UTF-8');
            $safeStartDate = htmlspecialchars(formatDate($values['start_date'], 'd M Y'), ENT_QUOTES, 'UTF-8');
            $safeEndDate = htmlspecialchars(formatDate($values['end_date'], 'd M Y'), ENT_QUOTES, 'UTF-8');
            $safeRequirements = nl2br(htmlspecialchars($values['requirements'] ?: 'No specific requirements were provided.', ENT_QUOTES, 'UTF-8'));
            $safeInformation = nl2br(htmlspecialchars($values['additional_information'] ?: 'No additional information was provided.', ENT_QUOTES, 'UTF-8'));
            $emailBody = '<h2>' . $safeTitle . '</h2>'
                . '<p><strong>Academic year:</strong> ' . $safeAcademicYear . '</p>'
                . '<p><strong>For:</strong> Year ' . (int)$targetYear . ' students</p>'
                . '<p><strong>Internship dates:</strong> ' . $safeStartDate . ' – ' . $safeEndDate . '</p>'
                . '<h3>Requirements</h3><p>' . $safeRequirements . '</p>'
                . '<h3>Additional information</h3><p>' . $safeInformation . '</p>'
                . '<p>Please keep this email and follow the instructions above.</p>';
            $plainBody = $values['title'] . "\n"
                . 'Academic year: ' . $values['academic_year'] . "\n"
                . 'For: Year ' . (int)$targetYear . " students\n"
                . 'Internship dates: ' . formatDate($values['start_date'], 'd M Y') . ' - ' . formatDate($values['end_date'], 'd M Y') . "\n\n"
                . "Requirements:\n" . ($values['requirements'] ?: 'No specific requirements were provided.') . "\n\n"
                . "Additional information:\n" . ($values['additional_information'] ?: 'No additional information was provided.') . "\n\n"
                . 'Please keep this email and follow the instructions above.';

            foreach ($students as $student) {
                try {
                    if (createNotification(
                        (int)$student['user_id'],
                        $notificationMessage,
                        BASE_URL . '/student/dashboard.php'
                    )) {
                        $notificationSentCount++;
                    } else {
                        $notificationFailedCount++;
                        error_log('Upcoming internship in-app notification failed for student user ' . (int)$student['user_id']);
                    }
                } catch (Throwable $notificationError) {
                    $notificationFailedCount++;
                    error_log('Upcoming internship in-app notification failed: ' . $notificationError->getMessage());
                }

                try {
                    if (sendEmail($student['email'], $subject, $emailBody, $plainBody)) {
                        $sentCount++;
                    } else {
                        $failedCount++;
                        error_log('Upcoming internship announcement email failed for student user ' . (int)$student['user_id']);
                    }
                } catch (Throwable $mailError) {
                    $failedCount++;
                    error_log('Upcoming internship announcement email failed: ' . $mailError->getMessage());
                }
            }

            try {
                dbUpdate(
                    'upcoming_internship_cycles',
                    [
                        'email_sent_count' => $sentCount,
                        'email_failed_count' => $failedCount,
                    ],
                    'cycle_id = ?',
                    [$createdCycleId]
                );
            } catch (Throwable $countError) {
                error_log('Could not save internship cycle email counts: ' . $countError->getMessage());
                setFlash(
                    'warning',
                    "The internship cycle was saved and {$sentCount} emails were sent, but email delivery totals could not be saved."
                );
                redirect(BASE_URL . '/admin/assignments/upcoming_internships.php');
                exit;
            }

            $message = "Internship cycle saved. In-app notifications created: {$notificationSentCount} of "
                . count($students) . '; emails sent: ' . $sentCount . ' of ' . count($students) . '.';
            if ($failedCount > 0) {
                $message .= " {$failedCount} emails failed.";
            }
            if ($notificationFailedCount > 0) {
                $message .= " {$notificationFailedCount} in-app notifications failed.";
            }
            if ($failedCount > 0 || $notificationFailedCount > 0) {
                $message .= ' Check the application log and mail configuration.';
            }
            setFlash($failedCount > 0 || $notificationFailedCount > 0 ? 'warning' : 'success', $message);
            redirect(BASE_URL . '/admin/assignments/upcoming_internships.php');
            exit;
        } catch (Throwable $error) {
            if (db()->inTransaction()) {
                dbRollback();
            }
            error_log('Upcoming internship cycle creation failed: ' . $error->getMessage());
            if ($cycleSaved) {
                setFlash(
                    'warning',
                    'The internship cycle was saved, but the student email dispatch could not be completed. Review the application log before sending another announcement.'
                );
                redirect(BASE_URL . '/admin/assignments/upcoming_internships.php');
                exit;
            }
            $errors[] = $error instanceof InvalidArgumentException
                ? $error->getMessage()
                : 'The internship cycle could not be saved. Please try again.';
        }
    }
}

$cycles = $cycleSchemaReady ? dbFetchAll(
    "SELECT c.*,
            (SELECT COUNT(*)
             FROM internships i
             WHERE i.upcoming_cycle_id = c.cycle_id
               AND i.is_deleted = 0) AS linked_internship_count
     FROM upcoming_internship_cycles c
     ORDER BY c.academic_year DESC, c.created_at DESC"
) : [];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>
<section class="upcoming-internship-page">
    <div class="page-header">
        <div>
            <h1>Upcoming Internship</h1>
            <p class="subtitle">Create an annual internship cycle, share requirements, and notify registered students by email.</p>
        </div>
    </div>

    <?php if (!$cycleSchemaReady): ?>
        <div class="alert alert-warning">
            Upcoming internship cycles are not enabled in the database yet. Run
            <code>database/20261028_add_upcoming_internship_cycles.sql</code>
            against the configured <code>internship_management</code> database, then reload this page.
            No cycle or student emails have been created.
        </div>
    <?php else: ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger">
            <strong>Please fix the following:</strong>
            <ul>
                <?php foreach (array_unique($errors) as $error): ?>
                    <li><?php echo htmlspecialchars($error); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="card">
        <div class="card-header">
            <h2 class="card-title">Set an Upcoming Internship</h2>
        </div>
        <div class="card-body">
            <p class="form-hint"><?php echo number_format($recipientCount); ?> registered student account<?php echo $recipientCount === 1 ? '' : 's'; ?> with an email address will receive this announcement.</p>
            <form method="POST" action="<?php echo BASE_URL; ?>/admin/assignments/upcoming_internships.php"
                  onsubmit="return confirm('Save this internship cycle and email all <?php echo $recipientCount; ?> registered student accounts with email addresses?');">
                <?php echo csrfField(); ?>
                <div class="form-group">
                    <label class="form-label" for="title">Internship cycle title <span class="required">*</span></label>
                    <input class="form-control" type="text" id="title" name="title" maxlength="255" value="<?php echo htmlspecialchars($values['title']); ?>" placeholder="e.g. Year 2 Internship Programme" required>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="academic_year">Academic year <span class="required">*</span></label>
                        <input class="form-control" type="text" id="academic_year" name="academic_year" pattern="[0-9]{4}/[0-9]{4}" maxlength="9" value="<?php echo htmlspecialchars($values['academic_year']); ?>" placeholder="2026/2027" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="target_year_of_study">Year of study <span class="required">*</span></label>
                        <select class="form-control" id="target_year_of_study" name="target_year_of_study" required>
                            <option value="">Select year</option>
                            <?php for ($year = 1; $year <= 10; $year++): ?>
                                <option value="<?php echo $year; ?>" <?php echo $values['target_year_of_study'] === (string)$year ? 'selected' : ''; ?>>Year <?php echo $year; ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="start_date">Internship start date <span class="required">*</span></label>
                        <input class="form-control" type="date" id="start_date" name="start_date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo htmlspecialchars($values['start_date']); ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="end_date">Internship end date <span class="required">*</span></label>
                        <input class="form-control" type="date" id="end_date" name="end_date" min="<?php echo date('Y-m-d'); ?>" value="<?php echo htmlspecialchars($values['end_date']); ?>" required>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="requirements">Requirements</label>
                    <textarea class="form-control" id="requirements" name="requirements" rows="5" maxlength="10000" placeholder="For example: acceptance letter, CV, insurance, or required documents."><?php echo htmlspecialchars($values['requirements']); ?></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label" for="additional_information">Additional information for students</label>
                    <textarea class="form-control" id="additional_information" name="additional_information" rows="5" maxlength="10000" placeholder="Include deadlines, instructions, or other important information."><?php echo htmlspecialchars($values['additional_information']); ?></textarea>
                </div>
                <button class="btn btn-primary" type="submit">Save Cycle and Email All Students</button>
            </form>
        </div>
    </div>

    <div class="card cycle-archive">
        <div class="card-header">
            <h2 class="card-title">Internship Cycle Records</h2>
            <span class="card-subtitle">Annual cohorts remain available here for reference.</span>
        </div>
        <div class="card-body">
            <?php if ($cycles): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Academic year</th>
                                <th>Cycle</th>
                                <th>Year of study</th>
                                <th>Internship dates</th>
                                <th>Student records</th>
                                <th>Email delivery</th>
                                <th>Requirements and information</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cycles as $cycle): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($cycle['academic_year']); ?></td>
                                    <td><?php echo htmlspecialchars($cycle['title']); ?></td>
                                    <td>Year <?php echo (int)$cycle['target_year_of_study']; ?></td>
                                    <td><?php echo htmlspecialchars(formatDate($cycle['start_date'], 'd M Y')); ?> – <?php echo htmlspecialchars(formatDate($cycle['end_date'], 'd M Y')); ?></td>
                                    <td>
                                        <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php?<?php echo http_build_query(['cycle_id' => (int)$cycle['cycle_id']]); ?>">
                                            <?php echo (int)$cycle['linked_internship_count']; ?> records
                                        </a>
                                    </td>
                                    <td><?php echo (int)$cycle['email_sent_count']; ?> sent / <?php echo (int)$cycle['email_failed_count']; ?> failed</td>
                                    <td>
                                        <?php if (!empty($cycle['requirements'])): ?>
                                            <strong>Requirements:</strong><br><?php echo nl2br(htmlspecialchars($cycle['requirements'])); ?><br>
                                        <?php endif; ?>
                                        <?php if (!empty($cycle['additional_information'])): ?>
                                            <strong>Information:</strong><br><?php echo nl2br(htmlspecialchars($cycle['additional_information'])); ?>
                                        <?php endif; ?>
                                        <?php if (empty($cycle['requirements']) && empty($cycle['additional_information'])): ?>
                                            —
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p>No internship cycles have been created yet.</p>
            <?php endif; ?>
            <p class="form-hint">Individual student internship records are archived by academic year in <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php">All Internships</a>.</p>
        </div>
    </div>
    <?php endif; ?>
</section>

<style>
    .upcoming-internship-page { max-width: 1100px; margin: 0 auto; }
    .upcoming-internship-page .form-row { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; }
    .cycle-archive { margin-top: 24px; }
    .cycle-archive td { vertical-align: top; }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
