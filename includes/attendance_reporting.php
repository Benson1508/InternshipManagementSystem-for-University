<?php

require_once __DIR__ . '/attendance.php';

if (!function_exists('getAttendanceReportData')) {
    function getAttendanceReportData($startDate, $endDate, $facultyId = null, array $filters = []) {
        $empty = [
            'rows' => [],
            'daily' => [],
            'distribution' => [
                'full_day' => 0,
                'half_day' => 0,
                'absent' => 0,
                'excused' => 0,
            ],
            'average_attendance' => 0.0,
        ];
        if (!validateDate($startDate) || !validateDate($endDate) || $startDate > $endDate) {
            return $empty;
        }

        $where = [
            'i.is_deleted = 0',
            'i.status IN (\'in_progress\', \'completed\')',
            'i.start_date <= ?',
            'i.end_date >= ?',
        ];
        $params = [$endDate, $startDate];
        if ($facultyId !== null) {
            $where[] = 's.faculty_id = ?';
            $params[] = (int)$facultyId;
        }
        if (!empty($filters['active_only'])) {
            $where[1] = "i.status = 'in_progress'";
        }
        if (!empty($filters['course'])) {
            $where[] = 's.course = ?';
            $params[] = (string)$filters['course'];
        }
        if (!empty($filters['employer_id'])) {
            $where[] = 'e.employer_id = ?';
            $params[] = (int)$filters['employer_id'];
        }
        if (!empty($filters['supervisor_id'])) {
            $where[] = "EXISTS (
                SELECT 1
                FROM supervisor_assignments sa_filter
                WHERE sa_filter.internship_id = i.internship_id
                  AND sa_filter.supervisor_id = ?
                  AND sa_filter.status IN ('active', 'completed')
            )";
            $params[] = (int)$filters['supervisor_id'];
        }
        if (!empty($filters['student_id'])) {
            $where[] = 's.student_id = ?';
            $params[] = (int)$filters['student_id'];
        }
        $whereSql = implode(' AND ', $where);

        $internships = dbFetchAll(
            "SELECT i.internship_id, i.student_id, i.start_date, i.end_date,
                    s.full_name, s.student_number, s.course, s.faculty_id,
                    f.faculty_name, e.employer_id, e.company_name,
                    COALESCE((
                        SELECT GROUP_CONCAT(DISTINCT TRIM(CONCAT(COALESCE(us.title, ''), ' ', us.full_name))
                                            ORDER BY us.full_name SEPARATOR ', ')
                        FROM supervisor_assignments sa
                        JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
                        WHERE sa.internship_id = i.internship_id
                          AND sa.status IN ('active', 'completed')
                    ), '') AS supervisor_names
             FROM internships i
             JOIN students s ON s.student_id = i.student_id
             JOIN faculties f ON f.faculty_id = s.faculty_id
             JOIN employers e ON e.employer_id = i.employer_id
             WHERE {$whereSql}
             ORDER BY s.full_name, i.start_date, i.internship_id",
            $params
        );

        $people = [];
        foreach ($internships as $internship) {
            $studentId = (int)$internship['student_id'];
            if (!isset($people[$studentId])) {
                $people[$studentId] = [
                    'student_id' => $studentId,
                    'full_name' => $internship['full_name'],
                    'student_number' => $internship['student_number'],
                    'programme' => $internship['course'],
                    'faculty_name' => $internship['faculty_name'],
                    'companies' => [],
                    'supervisors' => [],
                    'internships' => [],
                ];
            }
            $internshipId = (int)$internship['internship_id'];
            $people[$studentId]['companies'][$internship['employer_id']] = $internship['company_name'];
            if ($internship['supervisor_names'] !== '') {
                $people[$studentId]['supervisors'][$internship['supervisor_names']] = true;
            }
            $people[$studentId]['internships'][] = [
                'internship_id' => $internshipId,
                'employer_id' => (int)$internship['employer_id'],
                'company_name' => $internship['company_name'],
                'start_date' => $internship['start_date'],
                'end_date' => $internship['end_date'],
            ];
        }
        if (!$people) {
            return $empty;
        }

        $attendanceWhere = [
            'a.attendance_date BETWEEN ? AND ?',
            'i.is_deleted = 0',
            'i.status IN (\'in_progress\', \'completed\')',
            'i.start_date <= ?',
            'i.end_date >= ?',
        ];
        $attendanceParams = [$startDate, $endDate, $endDate, $startDate];
        if ($facultyId !== null) {
            $attendanceWhere[] = 's.faculty_id = ?';
            $attendanceParams[] = (int)$facultyId;
        }
        if (!empty($filters['active_only'])) {
            $attendanceWhere[2] = "i.status = 'in_progress'";
        }
        if (!empty($filters['course'])) {
            $attendanceWhere[] = 's.course = ?';
            $attendanceParams[] = (string)$filters['course'];
        }
        if (!empty($filters['employer_id'])) {
            $attendanceWhere[] = 'e.employer_id = ?';
            $attendanceParams[] = (int)$filters['employer_id'];
        }
        if (!empty($filters['supervisor_id'])) {
            $attendanceWhere[] = "EXISTS (
                SELECT 1
                FROM supervisor_assignments sa_filter
                WHERE sa_filter.internship_id = i.internship_id
                  AND sa_filter.supervisor_id = ?
                  AND sa_filter.status IN ('active', 'completed')
            )";
            $attendanceParams[] = (int)$filters['supervisor_id'];
        }
        if (!empty($filters['student_id'])) {
            $attendanceWhere[] = 's.student_id = ?';
            $attendanceParams[] = (int)$filters['student_id'];
        }
        $attendanceRows = dbFetchAll(
            "SELECT a.student_id, a.internship_id, a.attendance_date, a.status,
                    a.check_in_at, a.check_out_at, a.check_in_distance_m,
                    a.check_out_distance_m, a.review_decision
             FROM internship_attendance a
             JOIN internships i ON i.internship_id = a.internship_id
                                AND i.student_id = a.student_id
                                AND i.employer_id = a.employer_id
             JOIN students s ON s.student_id = a.student_id
             JOIN employers e ON e.employer_id = i.employer_id
             WHERE " . implode(' AND ', $attendanceWhere),
            $attendanceParams
        );
        $attendanceByStudentDate = [];
        foreach ($attendanceRows as $attendance) {
            $attendanceByStudentDate[(int)$attendance['student_id']][$attendance['attendance_date']] = $attendance;
        }

        $holidayRows = dbFetchAll(
            'SELECT holiday_date FROM attendance_public_holidays WHERE holiday_date BETWEEN ? AND ?',
            [$startDate, $endDate]
        );
        $holidayDates = array_column($holidayRows, 'holiday_date');
        $workingDates = attendanceWorkingDates($startDate, $endDate, $holidayDates);
        $daily = [];
        $distribution = $empty['distribution'];
        $percentageSum = 0.0;
        $percentageCount = 0;
        $rows = [];

        foreach ($people as $studentId => $person) {
            $person['companies'] = array_values($person['companies']);
            $person['company_name'] = implode(', ', $person['companies']);
            $person['supervisor_names'] = implode(', ', array_keys($person['supervisors']));
            $person['full_days'] = 0;
            $person['half_days'] = 0;
            $person['absences'] = 0;
            $person['excused_days'] = 0;
            $person['working_days'] = 0;
            $person['attendance_score'] = 0.0;
            $person['daily'] = [];

            foreach ($workingDates as $workDate) {
                $attendance = $attendanceByStudentDate[$studentId][$workDate] ?? null;
                $activeInternship = null;
                foreach ($person['internships'] as $internship) {
                    if ($workDate >= $internship['start_date'] && $workDate <= $internship['end_date']) {
                        if ($activeInternship === null) {
                            $activeInternship = $internship;
                        }
                        if ($attendance && (int)$attendance['internship_id'] === $internship['internship_id']) {
                            $activeInternship = $internship;
                            break;
                        }
                    }
                }
                if ($activeInternship === null) {
                    continue;
                }

                $status = $attendance['status'] ?? 'absent';
                $person['daily'][$workDate] = [
                    'status' => $status,
                    'employer_id' => (int)$activeInternship['employer_id'],
                    'company_name' => $activeInternship['company_name'],
                    'check_in_at' => $attendance['check_in_at'] ?? null,
                    'check_out_at' => $attendance['check_out_at'] ?? null,
                    'check_in_distance_m' => $attendance['check_in_distance_m'] ?? null,
                    'check_out_distance_m' => $attendance['check_out_distance_m'] ?? null,
                    'review_decision' => $attendance['review_decision'] ?? 'not_required',
                ];

                if (!isset($daily[$workDate])) {
                    $daily[$workDate] = ['score' => 0.0, 'denominator' => 0];
                }
                if ($status === 'excused') {
                    $person['excused_days']++;
                    $distribution['excused']++;
                    continue;
                }

                $person['working_days']++;
                $daily[$workDate]['denominator']++;
                if ($status === 'full_day') {
                    $person['full_days']++;
                    $person['attendance_score'] += 1;
                    $daily[$workDate]['score'] += 1;
                    $distribution['full_day']++;
                } elseif ($status === 'half_day') {
                    $person['half_days']++;
                    $person['attendance_score'] += 0.5;
                    $daily[$workDate]['score'] += 0.5;
                    $distribution['half_day']++;
                } else {
                    $person['absences']++;
                    $distribution['absent']++;
                }
            }

            $person['attendance_percentage'] = $person['working_days'] > 0
                ? ($person['attendance_score'] / $person['working_days']) * 100
                : 0.0;
            if ($person['working_days'] > 0) {
                $percentageSum += $person['attendance_percentage'];
                $percentageCount++;
            }
            unset($person['internships'], $person['companies'], $person['supervisors']);
            $rows[] = $person;
        }

        foreach ($workingDates as $workDate) {
            $denominator = (int)($daily[$workDate]['denominator'] ?? 0);
            $daily[$workDate] = [
                'date' => $workDate,
                'attendance_rate' => $denominator > 0
                    ? ((float)$daily[$workDate]['score'] / $denominator) * 100
                    : null,
            ];
        }

        return [
            'rows' => $rows,
            'daily' => array_values($daily),
            'distribution' => $distribution,
            'average_attendance' => $percentageCount > 0 ? $percentageSum / $percentageCount : 0.0,
        ];
    }
}

if (!function_exists('getAttendanceReportFilterOptions')) {
    function getAttendanceReportFilterOptions($startDate, $endDate, $facultyId = null) {
        if (!validateDate($startDate) || !validateDate($endDate) || $startDate > $endDate) {
            return ['programmes' => [], 'companies' => [], 'supervisors' => []];
        }
        $where = [
            'i.is_deleted = 0',
            "i.status IN ('in_progress', 'completed')",
            'i.start_date <= ?',
            'i.end_date >= ?',
        ];
        $params = [$endDate, $startDate];
        if ($facultyId !== null) {
            $where[] = 's.faculty_id = ?';
            $params[] = (int)$facultyId;
        }
        $scopeSql = implode(' AND ', $where);
        $joins = "FROM internships i
                  JOIN students s ON s.student_id = i.student_id
                  JOIN employers e ON e.employer_id = i.employer_id";
        $programmes = dbFetchAll(
            "SELECT DISTINCT s.course AS programme {$joins} WHERE {$scopeSql} ORDER BY s.course",
            $params
        );
        $companies = dbFetchAll(
            "SELECT DISTINCT e.employer_id, e.company_name {$joins} WHERE {$scopeSql} ORDER BY e.company_name",
            $params
        );
        $supervisors = dbFetchAll(
            "SELECT DISTINCT us.supervisor_id, us.full_name, us.title
             FROM supervisor_assignments sa
             JOIN internships i ON i.internship_id = sa.internship_id
             JOIN students s ON s.student_id = i.student_id
             JOIN university_supervisors us ON us.supervisor_id = sa.supervisor_id
             WHERE {$scopeSql}
               AND sa.status IN ('active', 'completed')
             ORDER BY us.full_name",
            $params
        );
        return ['programmes' => $programmes, 'companies' => $companies, 'supervisors' => $supervisors];
    }
}

if (!function_exists('getAttendanceDashboardSummary')) {
    function getAttendanceDashboardSummary($facultyId = null) {
        if (!attendanceWorkflowSchemaReady() || !attendanceScheduleSettingsColumnsExist()) {
            return ['available' => false, 'present_today' => 0, 'absent_today' => 0, 'needs_review' => 0, 'average_attendance' => 0.0];
        }
        $today = attendanceKampalaNow()->format('Y-m-d');
        $schedule = dbFetchOne(
            "SELECT start_date, end_date
             FROM internship_period_schedules
             WHERE is_current = 1
             ORDER BY schedule_id DESC
             LIMIT 1"
        );
        if (!$schedule || $today < $schedule['start_date']) {
            return ['available' => true, 'present_today' => 0, 'absent_today' => 0, 'needs_review' => 0, 'average_attendance' => 0.0];
        }
        $reportEnd = min($today, $schedule['end_date']);
        $report = getAttendanceReportData($schedule['start_date'], $reportEnd, $facultyId);
        $summary = [
            'available' => true,
            'present_today' => 0,
            'absent_today' => 0,
            'needs_review' => 0,
            'average_attendance' => $report['average_attendance'],
        ];
        if ($today > $schedule['end_date']) {
            return $summary;
        }
        foreach ($report['rows'] as $row) {
            $status = $row['daily'][$today]['status'] ?? null;
            if ($status === 'full_day' || $status === 'half_day') {
                $summary['present_today']++;
            } elseif ($status === 'needs_review') {
                $summary['needs_review']++;
            } elseif ($status !== 'excused' && isset($row['daily'][$today])) {
                $summary['absent_today']++;
            }
        }
        return $summary;
    }
}
