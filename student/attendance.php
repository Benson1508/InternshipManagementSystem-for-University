<?php
$pageTitle = 'Attendance';
$pageSubtitle = 'Check in, check out, and review your attendance history';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/audit_log.php';
require_once dirname(__DIR__) . '/includes/attendance.php';
require_once dirname(__DIR__) . '/includes/internship_periods.php';

$student = dbFetchOne(
    'SELECT student_id, full_name FROM students WHERE user_id = ?',
    [(int)$_SESSION['user_id']]
);
if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$studentId = (int)$student['student_id'];
$now = attendanceKampalaNow();
$today = $now->format('Y-m-d');
$currentPeriod = getCurrentInternshipPeriod();
$sharedPeriodStarted = attendanceSharedPeriodStarted($currentPeriod, $today);
$attendanceSchemaReady = attendanceWorkflowSchemaReady()
    && attendanceEmployerLocationColumnsExist()
    && attendanceScheduleSettingsColumnsExist()
    && attendancePublicHolidaysTableExists();
$schedule = $attendanceSchemaReady ? dbFetchOne(
    "SELECT schedule_id, start_date, end_date, check_in_start, check_in_end,
            check_out_start, check_out_end
     FROM internship_period_schedules
     WHERE is_current = 1
     ORDER BY schedule_id DESC
     LIMIT 1"
) : null;
$activeInternship = $attendanceSchemaReady
     ? attendanceFindCurrentInternship($studentId, $today, $sharedPeriodStarted)
     : null;

$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = isset($_POST['action']) && is_string($_POST['action']) ? $_POST['action'] : '';
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh and try again.';
    }
    if (!$attendanceSchemaReady) {
        $errors[] = 'Attendance setup is incomplete. Contact an administrator.';
    }
    if (($action === 'check_in' || $action === 'check_out') && (!$schedule || !$activeInternship)) {
        $errors[] = 'There is no active internship scheduled for today.';
    }

    if ($action === 'check_in' || $action === 'check_out') {
        if (empty($_POST['location_consent'])) {
            $errors[] = 'Confirm the location notice before checking in or out.';
        }
        if ($schedule && ($today < $schedule['start_date'] || $today > $schedule['end_date'])) {
            $errors[] = 'Today is outside the current scheduled internship period.';
        }

        $windowPrefix = $action === 'check_in' ? 'check_in' : 'check_out';
        $localTime = $now->format('H:i:s');
        if (
            $schedule &&
            ($localTime < $schedule[$windowPrefix . '_start'] || $localTime > $schedule[$windowPrefix . '_end'])
        ) {
            $errors[] = $action === 'check_in'
                ? 'Check-in is only available during the configured check-in window.'
                : 'Check-out is only available during the configured check-out window.';
        }
        if (
            $activeInternship &&
            ($activeInternship['latitude'] === null || $activeInternship['longitude'] === null)
        ) {
            $errors[] = 'Your employer has not configured an attendance location. Contact your administrator.';
        }

        $coordinateValues = [
            $_POST['latitude'] ?? null,
            $_POST['longitude'] ?? null,
            $_POST['accuracy'] ?? null,
        ];
        $location = null;
        if (
            !is_scalar($coordinateValues[0]) || !is_scalar($coordinateValues[1]) || !is_scalar($coordinateValues[2]) ||
            !is_numeric($coordinateValues[0]) || !is_numeric($coordinateValues[1]) || !is_numeric($coordinateValues[2])
        ) {
            $errors[] = 'Could not read a valid device location. Allow location access and retry.';
        } else {
            $latitude = (float)$coordinateValues[0];
            $longitude = (float)$coordinateValues[1];
            $accuracy = (float)$coordinateValues[2];
            if (
                !is_finite($latitude) || !is_finite($longitude) || !is_finite($accuracy) ||
                $latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180 ||
                $accuracy < 0
            ) {
                $errors[] = 'Could not read a valid device location. Allow location access and retry.';
            } elseif ($accuracy > 100) {
                $errors[] = 'Location accuracy is worse than 100 metres. Move to an open area and retry.';
            } else {
                $location = [
                    'latitude' => $latitude,
                    'longitude' => $longitude,
                    'accuracy' => $accuracy,
                ];
            }
        }

        if (!$errors && $location && $activeInternship) {
            $transactionStarted = false;
            try {
                $distance = round(attendanceDistanceMeters(
                    (float)$activeInternship['latitude'],
                    (float)$activeInternship['longitude'],
                    $location['latitude'],
                    $location['longitude']
                ), 2);
                dbBeginTransaction();
                $transactionStarted = true;
                $existing = dbFetchOne(
                    'SELECT attendance_id, internship_id, check_in_at, check_out_at,
                            check_in_distance_m, check_out_distance_m, allowed_radius_m,
                            status, review_decision, review_note, reviewed_by, reviewed_at
                     FROM internship_attendance
                     WHERE student_id = ? AND attendance_date = ?
                     FOR UPDATE',
                    [$studentId, $today]
                );
                if ($existing && (int)$existing['internship_id'] !== (int)$activeInternship['internship_id']) {
                    throw new RuntimeException('An attendance record already exists for a different internship today.');
                }
                if ($existing && $existing['status'] === 'excused') {
                    throw new RuntimeException('This day has already been marked excused.');
                }
                if ($existing && $existing['review_decision'] === 'rejected') {
                    throw new RuntimeException('This day has already been reviewed. Contact your supervisor if it needs correction.');
                }
                $column = $action === 'check_in' ? 'check_in' : 'check_out';
                if ($existing && $existing[$column . '_at'] !== null) {
                    throw new RuntimeException($action === 'check_in'
                        ? 'You have already checked in today.'
                        : 'You have already checked out today.');
                }

                $radius = $existing && $existing['allowed_radius_m'] !== null
                    ? (int)$existing['allowed_radius_m']
                    : (int)$activeInternship['allowed_radius_m'];
                $outsideRadius = $distance > $radius;
                $decision = $outsideRadius
                    ? 'pending'
                    : ($existing['review_decision'] ?? 'not_required');
                $status = $decision === 'pending' || $outsideRadius
                    ? 'needs_review'
                    : (($existing && $existing['check_in_at'] !== null && $action === 'check_out')
                        || ($existing && $existing['check_out_at'] !== null && $action === 'check_in')
                        ? 'full_day'
                        : 'half_day');
                $note = $outsideRadius
                    ? ucfirst(str_replace('_', ' ', $action)) . ' was ' . $distance . ' m from the employer location; allowed radius is ' . $radius . ' m.'
                    : ($existing['review_note'] ?? null);

                $attendanceValues = [
                    $column . '_at' => $now->format('Y-m-d H:i:s'),
                    $column . '_latitude' => $location['latitude'],
                    $column . '_longitude' => $location['longitude'],
                    $column . '_accuracy_m' => $location['accuracy'],
                    $column . '_distance_m' => $distance,
                ];
                if (!$existing) {
                    $attendanceId = dbInsert('internship_attendance', array_merge([
                        'student_id' => $studentId,
                        'internship_id' => (int)$activeInternship['internship_id'],
                        'employer_id' => (int)$activeInternship['employer_id'],
                        'attendance_date' => $today,
                        'allowed_radius_m' => $radius,
                        'status' => $status,
                        'review_decision' => $decision,
                        'review_note' => $note,
                        'created_at' => $now->format('Y-m-d H:i:s'),
                    ], $attendanceValues));
                    if (!$attendanceId) {
                        throw new RuntimeException('Attendance could not be saved.');
                    }
                } else {
                    dbUpdate(
                        'internship_attendance',
                        array_merge($attendanceValues, [
                            'status' => $status,
                            'review_decision' => $decision,
                            'review_note' => $note,
                            'reviewed_by' => $outsideRadius ? null : $existing['reviewed_by'] ?? null,
                            'reviewed_at' => $outsideRadius ? null : $existing['reviewed_at'] ?? null,
                        ]),
                        'attendance_id = ?',
                        [(int)$existing['attendance_id']]
                    );
                }
                if (!dbCommit()) {
                    throw new RuntimeException('Attendance could not be saved.');
                }
                $transactionStarted = false;
                setFlash(
                    $outsideRadius ? 'warning' : 'success',
                    $outsideRadius
                        ? 'Your attendance was recorded and sent to your supervisor for review.'
                        : ($action === 'check_in' ? 'Check-in recorded.' : 'Check-out recorded.')
                );
                if ($action === 'check_in' && isset($_SESSION['attendance_gate_return_to'])) {
                    $returnTo = $_SESSION['attendance_gate_return_to'];
                    unset($_SESSION['attendance_gate_return_to']);
                    if ($returnTo === BASE_URL . '/student/dashboard.php') {
                        redirect($returnTo);
                        exit;
                    }
                }
                redirect(BASE_URL . '/student/attendance.php');
                exit;
            } catch (Throwable $error) {
                if ($transactionStarted) {
                    dbRollback();
                }
                error_log('Student attendance action failed: ' . $error->getMessage());
                $errors[] = $error instanceof RuntimeException
                    ? $error->getMessage()
                    : 'Attendance could not be saved. Please try again.';
            }
        }
    } elseif ($action === 'request_correction') {
        $dateValue = isset($_POST['attendance_date']) && is_string($_POST['attendance_date'])
            ? trim($_POST['attendance_date'])
            : '';
        $requestType = isset($_POST['request_type']) && is_string($_POST['request_type'])
            ? $_POST['request_type']
            : '';
        $checkInTime = isset($_POST['requested_check_in_time']) && is_string($_POST['requested_check_in_time'])
            ? trim($_POST['requested_check_in_time'])
            : '';
        $checkOutTime = isset($_POST['requested_check_out_time']) && is_string($_POST['requested_check_out_time'])
            ? trim($_POST['requested_check_out_time'])
            : '';
        $requestNote = isset($_POST['request_note']) && is_string($_POST['request_note'])
            ? trim($_POST['request_note'])
            : '';

        if (!validateDate($dateValue) || $dateValue > $today) {
            $errors[] = 'Choose a valid attendance date that is not in the future.';
        }
        if (!in_array($requestType, ['time_correction', 'excused'], true)) {
            $errors[] = 'Choose a valid correction type.';
        }
        if ($requestType === 'time_correction') {
            foreach ([$checkInTime, $checkOutTime] as $requestedTime) {
                if ($requestedTime !== '' && !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D', $requestedTime)) {
                    $errors[] = 'Enter correction times in 24-hour HH:MM format.';
                    break;
                }
            }
            if ($checkInTime === '' && $checkOutTime === '') {
                $errors[] = 'Enter at least one requested check-in or check-out time.';
            }
            if ($checkInTime !== '' && $checkOutTime !== '' && $checkInTime >= $checkOutTime) {
                $errors[] = 'The requested check-out time must be later than check-in.';
            }
        } else {
            $checkInTime = '';
            $checkOutTime = '';
        }
        if ($requestNote === '' || mb_strlen($requestNote) > 2000) {
            $errors[] = 'Enter a correction reason of 1 to 2,000 characters.';
        }

        if (!$errors && $schedule && $dateValue >= $schedule['start_date'] && $dateValue <= $schedule['end_date']) {
            $holiday = dbFetchOne(
                'SELECT holiday_date FROM attendance_public_holidays WHERE holiday_date = ?',
                [$dateValue]
            );
            $correctionStatuses = $sharedPeriodStarted
                ? "i.status IN ('in_progress', 'completed', 'pending')"
                : "i.status IN ('in_progress', 'completed')";
            $internship = dbFetchOne(
                "SELECT i.internship_id, i.employer_id
                 FROM internships i
                 WHERE i.student_id = ? AND i.is_deleted = 0
                   AND {$correctionStatuses}
                   AND i.start_date <= ? AND i.end_date >= ?
                 ORDER BY i.start_date DESC, i.internship_id DESC
                 LIMIT 1",
                [$studentId, $dateValue, $dateValue]
            );
            if (!$internship || (int)date('N', strtotime($dateValue)) > 5 || $holiday) {
                $errors[] = 'Correction requests are only available for your scheduled working days.';
            } else {
                $transactionStarted = false;
                try {
                    dbBeginTransaction();
                    $transactionStarted = true;
                    $existing = dbFetchOne(
                        'SELECT attendance_id, internship_id, check_in_at, check_out_at, status, review_decision
                         FROM internship_attendance
                         WHERE student_id = ? AND attendance_date = ?
                         FOR UPDATE',
                        [$studentId, $dateValue]
                    );
                    if ($existing && (int)$existing['internship_id'] !== (int)$internship['internship_id']) {
                        throw new RuntimeException('This attendance date belongs to a different internship.');
                    }
                    if ($existing && $existing['review_decision'] === 'pending') {
                        throw new RuntimeException('This attendance record is already waiting for supervisor review.');
                    }
                    if ($existing && $existing['status'] === 'excused') {
                        throw new RuntimeException('This date is already marked excused.');
                    }
                    $pendingRequest = dbFetchOne(
                        "SELECT request_id
                         FROM attendance_correction_requests
                         WHERE student_id = ? AND attendance_date = ? AND status = 'pending'
                         LIMIT 1
                         FOR UPDATE",
                        [$studentId, $dateValue]
                    );
                    if ($pendingRequest) {
                        throw new RuntimeException('A correction request for this date is already pending.');
                    }
                    if ($requestType === 'time_correction') {
                        $effectiveCheckIn = $checkInTime !== ''
                            ? $checkInTime
                            : ($existing && $existing['check_in_at'] ? substr($existing['check_in_at'], 11, 5) : '');
                        $effectiveCheckOut = $checkOutTime !== ''
                            ? $checkOutTime
                            : ($existing && $existing['check_out_at'] ? substr($existing['check_out_at'], 11, 5) : '');
                        if ($effectiveCheckIn !== '' && $effectiveCheckOut !== '' && $effectiveCheckIn >= $effectiveCheckOut) {
                            throw new RuntimeException('The resulting check-out time must be later than check-in.');
                        }
                    }

                    $requestId = dbInsert('attendance_correction_requests', [
                        'attendance_id' => $existing ? (int)$existing['attendance_id'] : null,
                        'student_id' => $studentId,
                        'internship_id' => (int)$internship['internship_id'],
                        'employer_id' => (int)$internship['employer_id'],
                        'attendance_date' => $dateValue,
                        'request_type' => $requestType,
                        'requested_check_in_time' => $checkInTime !== '' ? $checkInTime . ':00' : null,
                        'requested_check_out_time' => $checkOutTime !== '' ? $checkOutTime . ':00' : null,
                        'request_note' => $requestNote,
                        'status' => 'pending',
                        'created_at' => $now->format('Y-m-d H:i:s'),
                    ]);
                    if (!$requestId) {
                        throw new RuntimeException('The correction request could not be saved.');
                    }
                    if (!logAction(
                        (int)$_SESSION['user_id'],
                        'requested_attendance_correction',
                        'attendance_correction_request',
                        (int)$requestId,
                        [
                            'student_id' => $studentId,
                            'attendance_date' => $dateValue,
                            'request_type' => $requestType,
                            'requested_check_in_time' => $checkInTime,
                            'requested_check_out_time' => $checkOutTime,
                            'request_note' => $requestNote,
                        ]
                    )) {
                        throw new RuntimeException('The correction request could not be audited and was not saved.');
                    }
                    if (!dbCommit()) {
                        throw new RuntimeException('The correction request could not be saved.');
                    }
                    $transactionStarted = false;
                    setFlash('success', 'Your attendance correction request was sent to your supervisor.');
                    if (
                        $requestType === 'excused'
                        && isset($_SESSION['attendance_gate_return_to'])
                    ) {
                        $returnTo = $_SESSION['attendance_gate_return_to'];
                        unset($_SESSION['attendance_gate_return_to']);
                        if ($returnTo === BASE_URL . '/student/dashboard.php') {
                            redirect($returnTo);
                            exit;
                        }
                    }
                    redirect(BASE_URL . '/student/attendance.php');
                    exit;
                } catch (Throwable $error) {
                    if ($transactionStarted) {
                        dbRollback();
                    }
                    error_log('Student attendance correction request failed: ' . $error->getMessage());
                    $errors[] = $error instanceof RuntimeException
                        ? $error->getMessage()
                        : 'The correction request could not be saved. Please try again.';
                }
            }
        } elseif (!$errors) {
            $errors[] = 'The correction date is outside the current scheduled internship period.';
        }
    } else {
        $errors[] = 'Choose a valid attendance action.';
    }
}

$attendanceHistory = [];
$pendingCorrections = [];
$workingDates = [];
if ($attendanceSchemaReady) {
    $attendanceHistory = dbFetchAll(
        'SELECT a.attendance_id, a.internship_id, a.attendance_date, a.status,
                a.review_decision, a.review_note, a.check_in_at, a.check_out_at,
                e.company_name
         FROM internship_attendance a
         JOIN internships i ON i.internship_id = a.internship_id
                            AND i.student_id = a.student_id
                            AND i.employer_id = a.employer_id
         JOIN employers e ON e.employer_id = i.employer_id
         WHERE a.student_id = ?
         ORDER BY a.attendance_date DESC
         LIMIT 60',
        [$studentId]
    );
    $pendingCorrections = dbFetchAll(
        "SELECT attendance_date, request_type, status
         FROM attendance_correction_requests
         WHERE student_id = ? AND status = 'pending'",
        [$studentId]
    );
    $pendingDates = array_fill_keys(array_column($pendingCorrections, 'attendance_date'), true);

    if ($schedule && $activeInternship) {
        $rangeStart = max($schedule['start_date'], $activeInternship['start_date']);
        $rangeEnd = min($today, $schedule['end_date'], $activeInternship['end_date']);
        if ($rangeStart <= $rangeEnd) {
            $holidays = dbFetchAll(
                'SELECT holiday_date FROM attendance_public_holidays WHERE holiday_date BETWEEN ? AND ?',
                [$rangeStart, $rangeEnd]
            );
            $workingDates = array_slice(
                attendanceWorkingDates($rangeStart, $rangeEnd, array_column($holidays, 'holiday_date')),
                -60
            );
            $historyByDate = [];
            foreach ($attendanceHistory as $history) {
                $historyByDate[$history['attendance_date']] = $history;
            }
            foreach ($workingDates as $workDate) {
                if (!isset($historyByDate[$workDate])) {
                    $attendanceHistory[] = [
                        'attendance_id' => null,
                        'internship_id' => (int)$activeInternship['internship_id'],
                        'attendance_date' => $workDate,
                        'status' => 'absent',
                        'review_decision' => 'not_required',
                        'review_note' => null,
                        'check_in_at' => null,
                        'check_out_at' => null,
                        'company_name' => $activeInternship['company_name'],
                    ];
                }
            }
        }
    }
    usort($attendanceHistory, static function ($left, $right) {
        return strcmp($right['attendance_date'], $left['attendance_date']);
    });
    $attendanceHistory = array_slice($attendanceHistory, 0, 60);
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<main class="attendance-page">
    <?php displayFlash(); ?>
    <?php if ($errors): ?>
        <div class="alert alert-danger" role="alert">
            <?php foreach (array_unique($errors) as $error): ?>
                <p><?php echo htmlspecialchars($error, ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (!$attendanceSchemaReady): ?>
        <div class="alert alert-warning">Attendance setup is not ready. Contact an administrator to finish the database setup.</div>
    <?php endif; ?>

    <section class="attendance-card">
        <h1>Daily attendance</h1>
        <?php if ($activeInternship && $schedule): ?>
            <p class="attendance-muted">
                <?php echo htmlspecialchars($activeInternship['company_name'], ENT_QUOTES, 'UTF-8'); ?> ·
                Kampala time <?php echo htmlspecialchars(substr($schedule['check_in_start'], 0, 5)); ?>–<?php echo htmlspecialchars(substr($schedule['check_in_end'], 0, 5)); ?> check-in,
                <?php echo htmlspecialchars(substr($schedule['check_out_start'], 0, 5)); ?>–<?php echo htmlspecialchars(substr($schedule['check_out_end'], 0, 5)); ?> check-out.
            </p>
            <?php if ($activeInternship['latitude'] === null || $activeInternship['longitude'] === null): ?>
                <div class="attendance-alert">Your employer's attendance location is not set. Contact an administrator.</div>
            <?php else: ?>
                <p class="attendance-consent">
                    Your device location is read only after you choose Check in or Check out. Location is used to calculate the distance from your employer's attendance point and is saved with the attendance event.
                </p>
                <p class="attendance-muted">
                    If your device cannot provide a location, submit an excused-day request for today in Attendance history. You can continue while your supervisor reviews it.
                </p>
                <form id="attendance-location-form" method="POST" action="<?php echo BASE_URL; ?>/student/attendance.php">
                    <?php echo csrfField(); ?>
                    <input type="hidden" name="action" id="attendance-action" value="">
                    <input type="hidden" name="latitude" id="attendance-latitude" value="">
                    <input type="hidden" name="longitude" id="attendance-longitude" value="">
                    <input type="hidden" name="accuracy" id="attendance-accuracy" value="">
                    <label class="attendance-consent-check">
                        <input type="checkbox" name="location_consent" value="1" id="location-consent">
                        <span>I understand and consent to location being recorded when I check in or out.</span>
                    </label>
                    <div class="attendance-actions">
                        <button class="btn btn-primary" type="button" data-attendance-action="check_in">Check in</button>
                        <button class="btn btn-secondary" type="button" data-attendance-action="check_out">Check out</button>
                    </div>
                    <p class="attendance-status" id="attendance-location-status" role="status" aria-live="polite">
                        Location access requires HTTPS, except when testing on localhost.
                    </p>
                </form>
            <?php endif; ?>
        <?php else: ?>
            <p class="attendance-muted">You do not have an active internship scheduled for today.</p>
        <?php endif; ?>
    </section>

    <section class="attendance-card">
        <h2>Attendance history</h2>
        <?php if (!$attendanceHistory): ?>
            <p class="attendance-muted">There is no attendance history yet.</p>
        <?php else: ?>
            <div class="attendance-table-wrap">
                <table class="attendance-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Company</th>
                            <th>Check in</th>
                            <th>Check out</th>
                            <th>Status</th>
                            <th>Correction</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($attendanceHistory as $entry): ?>
                            <?php
                            $dateKey = $entry['attendance_date'];
                            $hasPendingCorrection = isset($pendingDates[$dateKey]);
                            $isPendingReview = $entry['review_decision'] === 'pending';
                            $canRequestCorrection = $schedule
                                && $dateKey >= $schedule['start_date']
                                && $dateKey <= $schedule['end_date']
                                && $dateKey <= $today;
                            ?>
                            <tr>
                                <td><?php echo htmlspecialchars(formatDate($dateKey, 'd M Y')); ?></td>
                                <td><?php echo htmlspecialchars($entry['company_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo $entry['check_in_at'] ? htmlspecialchars(substr($entry['check_in_at'], 11, 5)) : '—'; ?></td>
                                <td><?php echo $entry['check_out_at'] ? htmlspecialchars(substr($entry['check_out_at'], 11, 5)) : '—'; ?></td>
                                <td>
                                    <span class="attendance-badge attendance-<?php echo htmlspecialchars($entry['status']); ?>">
                                        <?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $entry['status']))); ?>
                                    </span>
                                    <?php if ($isPendingReview): ?><small class="attendance-review-hint">Supervisor review pending</small><?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($hasPendingCorrection): ?>
                                        <span class="attendance-muted">Request pending</span>
                                    <?php elseif ($isPendingReview): ?>
                                        <span class="attendance-muted">Awaiting attendance review</span>
                                    <?php elseif (!$canRequestCorrection): ?>
                                        <span class="attendance-muted">—</span>
                                    <?php else: ?>
                                        <details class="correction-details">
                                            <summary>Request correction</summary>
                                            <form method="POST" action="<?php echo BASE_URL; ?>/student/attendance.php">
                                                <?php echo csrfField(); ?>
                                                <input type="hidden" name="action" value="request_correction">
                                                <input type="hidden" name="attendance_date" value="<?php echo htmlspecialchars($dateKey); ?>">
                                                <label>
                                                    Request type
                                                    <select name="request_type" class="form-control">
                                                        <option value="time_correction">Correct attendance times</option>
                                                        <option value="excused">Request an excused day</option>
                                                    </select>
                                                </label>
                                                <label>Requested check-in time
                                                    <input class="form-control" type="time" name="requested_check_in_time">
                                                </label>
                                                <label>Requested check-out time
                                                    <input class="form-control" type="time" name="requested_check_out_time">
                                                </label>
                                                <label>Reason
                                                    <textarea class="form-control" name="request_note" rows="3" maxlength="2000" required></textarea>
                                                </label>
                                                <button class="btn btn-primary" type="submit">Send request</button>
                                            </form>
                                        </details>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<style>
    .attendance-page { max-width: 1100px; margin: 0 auto; padding: 8px 0 32px; }
    .attendance-card { background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px; margin-bottom: 20px; padding: 24px; }
    .attendance-card h1, .attendance-card h2 { color: var(--primary-text); margin: 0 0 12px; }
    .attendance-card h1 { font-size: 24px; }
    .attendance-card h2 { font-size: 19px; }
    .attendance-muted, .attendance-consent { color: var(--secondary-text); line-height: 1.6; }
    .attendance-consent { background: var(--page-bg); border-radius: 8px; padding: 12px 14px; }
    .attendance-consent-check { align-items: flex-start; color: var(--primary-text); display: flex; gap: 9px; line-height: 1.5; margin: 16px 0; }
    .attendance-consent-check input { margin-top: 4px; }
    .attendance-actions { display: flex; flex-wrap: wrap; gap: 10px; }
    .attendance-status { color: var(--secondary-text); font-size: 13px; min-height: 20px; }
    .attendance-alert { background: #fff7e6; border-radius: 8px; color: #7a5713; padding: 12px; }
    .attendance-table-wrap { overflow-x: auto; }
    .attendance-table { border-collapse: collapse; min-width: 760px; width: 100%; }
    .attendance-table th, .attendance-table td { border-bottom: 1px solid var(--border-color); padding: 12px 10px; text-align: left; vertical-align: top; }
    .attendance-table th { color: var(--secondary-text); font-size: 12px; }
    .attendance-badge { border-radius: 999px; display: inline-block; font-size: 12px; padding: 4px 9px; white-space: nowrap; }
    .attendance-needs_review { background: #fff1d6; color: #75530d; }
    .attendance-full_day { background: #e7f4ed; color: #256344; }
    .attendance-half_day { background: #eef3fb; color: #385b8a; }
    .attendance-absent { background: #f9e9e5; color: #8d4937; }
    .attendance-excused { background: #edf0f4; color: #596778; }
    .attendance-review-hint { color: var(--secondary-text); display: block; margin-top: 5px; }
    .correction-details summary { color: var(--accent-color); cursor: pointer; font-weight: 600; }
    .correction-details form { display: grid; gap: 10px; margin-top: 12px; min-width: 230px; }
    .correction-details label { color: var(--primary-text); display: grid; font-size: 13px; font-weight: 600; gap: 5px; }
    .correction-details .form-control { min-width: 0; }
    @media (max-width: 600px) {
        .attendance-page { padding: 0 12px 24px; }
        .attendance-card { padding: 18px 14px; }
    }
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('attendance-location-form');
    if (!form) return;
    var consent = document.getElementById('location-consent');
    var status = document.getElementById('attendance-location-status');
    var actionInput = document.getElementById('attendance-action');
    var buttons = form.querySelectorAll('[data-attendance-action]');
    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            if (!consent.checked) {
                status.textContent = 'Confirm the location notice before continuing.';
                return;
            }
            if (!navigator.geolocation) {
                status.textContent = 'This browser does not support location access.';
                return;
            }
            buttons.forEach(function (item) { item.disabled = true; });
            status.textContent = 'Requesting your location. Keep this page open.';
            navigator.geolocation.getCurrentPosition(function (position) {
                if (position.coords.accuracy > 100) {
                    status.textContent = 'Location accuracy is worse than 100 metres. Move to an open area and retry.';
                    buttons.forEach(function (item) { item.disabled = false; });
                    return;
                }
                document.getElementById('attendance-latitude').value = String(position.coords.latitude);
                document.getElementById('attendance-longitude').value = String(position.coords.longitude);
                document.getElementById('attendance-accuracy').value = String(position.coords.accuracy);
                actionInput.value = button.getAttribute('data-attendance-action');
                form.submit();
            }, function (error) {
                status.textContent = error.code === error.PERMISSION_DENIED
                    ? 'Location permission was denied. Enable it in your browser settings and retry.'
                    : 'Your location could not be read. Move to an open area and retry.';
                buttons.forEach(function (item) { item.disabled = false; });
            }, { enableHighAccuracy: true, maximumAge: 0, timeout: 20000 });
        });
    });
});
</script>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
