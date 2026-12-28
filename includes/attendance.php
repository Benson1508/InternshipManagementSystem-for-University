<?php

if (!function_exists('attendanceEmployerLocationColumnsExist')) {
    function attendanceEmployerLocationColumnsExist() {
        static $exists = null;
        if ($exists === null) {
            $exists = (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = 'employers'
                   AND column_name IN ('latitude', 'longitude', 'allowed_radius_m')"
            ) === 3;
        }
        return $exists;
    }
}

if (!function_exists('attendanceScheduleSettingsColumnsExist')) {
    function attendanceScheduleSettingsColumnsExist() {
        static $exists = null;
        if ($exists === null) {
            $exists = (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = 'internship_period_schedules'
                   AND column_name IN (
                       'check_in_start', 'check_in_end',
                       'check_out_start', 'check_out_end',
                       'minimum_attendance_percentage'
                   )"
            ) === 5;
        }
        return $exists;
    }
}

if (!function_exists('attendancePublicHolidaysTableExists')) {
    function attendancePublicHolidaysTableExists() {
        static $exists = null;
        if ($exists === null) {
            $exists = (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = 'attendance_public_holidays'"
            ) === 1;
        }
        return $exists;
    }
}

if (!function_exists('attendanceTableExists')) {
    function attendanceTableExists() {
        static $exists = null;
        if ($exists === null) {
            $exists = (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = 'internship_attendance'"
            ) === 1;
        }
        return $exists;
    }
}

if (!function_exists('attendanceWorkflowSchemaReady')) {
    function attendanceWorkflowSchemaReady() {
        static $ready = null;
        if ($ready === null) {
            $hasReviewDecision = (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.columns
                 WHERE table_schema = DATABASE()
                   AND table_name = 'internship_attendance'
                   AND column_name = 'review_decision'"
            ) === 1;
            $hasCorrectionRequests = (int)dbFetchValue(
                "SELECT COUNT(*)
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                   AND table_name = 'attendance_correction_requests'"
            ) === 1;
            $ready = attendanceTableExists() && $hasReviewDecision && $hasCorrectionRequests;
        }
        return $ready;
    }
}

if (!function_exists('attendanceKampalaNow')) {
    function attendanceKampalaNow() {
        return new DateTimeImmutable('now', new DateTimeZone('Africa/Kampala'));
    }
}

if (!function_exists('attendanceSharedPeriodStarted')) {
    function attendanceSharedPeriodStarted($period, $today) {
        return $period
            && !empty($period['started_at'])
            && $period['start_date'] <= $today
            && $period['end_date'] >= $today;
    }
}

if (!function_exists('attendanceFindCurrentInternship')) {
    function attendanceFindCurrentInternship($studentId, $today, $sharedPeriodStarted) {
        $statusCondition = $sharedPeriodStarted
            ? "(i.status = 'in_progress' OR i.status = 'pending')"
            : "i.status = 'in_progress'";
        return dbFetchOne(
            "SELECT i.internship_id, i.start_date, i.end_date, i.status,
                    e.employer_id, e.company_name, e.latitude, e.longitude, e.allowed_radius_m
             FROM internships i
             JOIN employers e ON e.employer_id = i.employer_id
             WHERE i.student_id = ? AND {$statusCondition} AND i.is_deleted = 0
               AND i.start_date <= ? AND i.end_date >= ?
             ORDER BY i.start_date DESC, i.internship_id DESC
             LIMIT 1",
            [(int)$studentId, $today, $today]
        );
    }
}

if (!function_exists('attendanceCheckInIsRequired')) {
    function attendanceCheckInIsRequired($studentId) {
        if (
            !attendanceWorkflowSchemaReady()
            || !attendanceEmployerLocationColumnsExist()
            || !attendanceScheduleSettingsColumnsExist()
            || !attendancePublicHolidaysTableExists()
        ) {
            return false;
        }

        $now = attendanceKampalaNow();
        $today = $now->format('Y-m-d');
        if ((int)$now->format('N') > 5) {
            return false;
        }

        $schedule = dbFetchOne(
            "SELECT start_date, end_date, check_in_start, check_in_end
             FROM internship_period_schedules
             WHERE is_current = 1
             ORDER BY schedule_id DESC
             LIMIT 1"
        );
        if (
            !$schedule
            || $today < $schedule['start_date']
            || $today > $schedule['end_date']
        ) {
            return false;
        }

        $holiday = dbFetchValue(
            'SELECT holiday_date FROM attendance_public_holidays WHERE holiday_date = ?',
            [$today]
        );
        if ($holiday) {
            return false;
        }

        $localTime = $now->format('H:i:s');
        if ($localTime < $schedule['check_in_start'] || $localTime > $schedule['check_in_end']) {
            return false;
        }

        $host = strtolower((string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''));
        $host = preg_replace('/:\d+$/', '', $host);
        $secureConnection = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $localhost = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if (!$secureConnection && !$localhost) {
            return false;
        }

        require_once __DIR__ . '/internship_periods.php';
        $period = getCurrentInternshipPeriod();
        $internship = attendanceFindCurrentInternship(
            (int)$studentId,
            $today,
            attendanceSharedPeriodStarted($period, $today)
        );
        if (
            !$internship
            || $internship['latitude'] === null
            || $internship['longitude'] === null
        ) {
            return false;
        }

        $attendance = dbFetchOne(
            'SELECT check_in_at, status
             FROM internship_attendance
             WHERE student_id = ? AND attendance_date = ?
             LIMIT 1',
            [(int)$studentId, $today]
        );
        if (
            ($attendance && ($attendance['check_in_at'] !== null || $attendance['status'] === 'excused'))
            || dbFetchValue(
                "SELECT COUNT(*)
                 FROM attendance_correction_requests
                 WHERE student_id = ? AND attendance_date = ?
                   AND request_type = 'excused' AND status = 'pending'",
                [(int)$studentId, $today]
            )
        ) {
            return false;
        }

        return true;
    }
}

if (!function_exists('attendanceDistanceMeters')) {
    function attendanceDistanceMeters($latitudeA, $longitudeA, $latitudeB, $longitudeB) {
        $earthRadiusMeters = 6371000;
        $latitudeDelta = deg2rad((float)$latitudeB - (float)$latitudeA);
        $longitudeDelta = deg2rad((float)$longitudeB - (float)$longitudeA);
        $a = sin($latitudeDelta / 2) * sin($latitudeDelta / 2)
            + cos(deg2rad((float)$latitudeA)) * cos(deg2rad((float)$latitudeB))
            * sin($longitudeDelta / 2) * sin($longitudeDelta / 2);
        return 2 * $earthRadiusMeters * atan2(sqrt($a), sqrt(max(0, 1 - $a)));
    }
}

if (!function_exists('attendanceWorkingDates')) {
    function attendanceWorkingDates($startDate, $endDate, array $holidayDates = []) {
        if (!validateDate($startDate) || !validateDate($endDate) || $startDate > $endDate) {
            return [];
        }
        $holidays = array_fill_keys($holidayDates, true);
        $timezone = new DateTimeZone('Africa/Kampala');
        $date = new DateTimeImmutable($startDate, $timezone);
        $lastDate = new DateTimeImmutable($endDate, $timezone);
        $workingDates = [];
        while ($date <= $lastDate) {
            $dateString = $date->format('Y-m-d');
            if ((int)$date->format('N') < 6 && !isset($holidays[$dateString])) {
                $workingDates[] = $dateString;
            }
            $date = $date->modify('+1 day');
        }
        return $workingDates;
    }
}

if (!function_exists('normalizeEmployerAttendanceLocation')) {
    function normalizeEmployerAttendanceLocation($latitudeValue, $longitudeValue, $radiusValue) {
        if ((!is_scalar($latitudeValue) && $latitudeValue !== null)
            || (!is_scalar($longitudeValue) && $longitudeValue !== null)
            || (!is_scalar($radiusValue) && $radiusValue !== null)) {
            throw new InvalidArgumentException('Enter valid coordinates and an allowed radius.');
        }

        $latitudeText = trim((string)$latitudeValue);
        $longitudeText = trim((string)$longitudeValue);
        $radiusText = trim((string)$radiusValue);
        $latitude = null;
        $longitude = null;

        if (($latitudeText === '') !== ($longitudeText === '')) {
            throw new InvalidArgumentException('Enter both latitude and longitude, or leave both blank.');
        }
        if ($latitudeText !== '') {
            if (!preg_match('/^-?\d{1,3}(?:\.\d{1,7})?$/D', $latitudeText)
                || !preg_match('/^-?\d{1,3}(?:\.\d{1,7})?$/D', $longitudeText)) {
                throw new InvalidArgumentException('Enter latitude and longitude with no more than 7 decimal places.');
            }
            $latitude = (float)$latitudeText;
            $longitude = (float)$longitudeText;
            if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
                throw new InvalidArgumentException('Latitude must be between -90 and 90 and longitude between -180 and 180.');
            }
        }

        $radius = $radiusText === '' ? 200 : filter_var($radiusText, FILTER_VALIDATE_INT);
        if ($radius === false || $radius < 1 || $radius > 5000) {
            throw new InvalidArgumentException('Allowed radius must be a whole number between 1 and 5,000 metres.');
        }

        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'allowed_radius_m' => (int)$radius,
        ];
    }
}

if (!function_exists('parseAttendancePublicHolidays')) {
    function parseAttendancePublicHolidays($text, $periodStart, $periodEnd) {
        if (!is_string($text)) {
            throw new InvalidArgumentException('Enter public holidays as one YYYY-MM-DD | name entry per line.');
        }
        $holidays = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $index => $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $parts = explode('|', $line, 2);
            $date = trim($parts[0]);
            $name = isset($parts[1]) ? trim($parts[1]) : '';
            if (!validateDate($date) || $date < $periodStart || $date > $periodEnd) {
                throw new InvalidArgumentException(
                    'Holiday line ' . ($index + 1) . ' needs a valid date inside the current internship period.'
                );
            }
            if ($name === '' || strlen($name) > 120) {
                throw new InvalidArgumentException(
                    'Holiday line ' . ($index + 1) . ' needs a name of 1 to 120 characters.'
                );
            }
            if (isset($holidays[$date])) {
                throw new InvalidArgumentException('A holiday date can only be listed once.');
            }
            $holidays[$date] = $name;
        }
        return $holidays;
    }
}
