<?php
// Student roster import helpers.

class StudentImportException extends RuntimeException {}

function studentImportLength($value) {
    $value = (string)$value;
    if (function_exists('mb_strlen')) {
        return mb_strlen($value, 'UTF-8');
    }
    $length = preg_match_all('/./us', $value, $matches);
    return $length === false ? strlen($value) : $length;
}

function parseStudentCsv($filePath, $defaultFacultyId, $facultyScope = null) {
    if (!is_readable($filePath)) {
        throw new StudentImportException('The uploaded CSV cannot be read.');
    }

    $handle = fopen($filePath, 'r');
    if ($handle === false) {
        throw new StudentImportException('Could not open the uploaded CSV.');
    }

    $headers = fgetcsv($handle);
    if ($headers === false) {
        fclose($handle);
        throw new StudentImportException('The CSV file is empty.');
    }

    $records = [];
    $lineNumber = 1;
    while (($record = fgetcsv($handle)) !== false) {
        $lineNumber++;
        if (count(array_filter($record, static function ($value) {
            return trim((string)$value) !== '';
        })) === 0) {
            continue;
        }
        if (count($records) >= 500) {
            fclose($handle);
            throw new StudentImportException('A single upload can contain no more than 500 student rows.');
        }
        $records[] = [$lineNumber, $record];
    }
    fclose($handle);

    return parseStudentImportRows($headers, $records, $defaultFacultyId, $facultyScope);
}

function parseStudentImportFile($filePath, $extension, $defaultFacultyId, $facultyScope = null) {
    $extension = strtolower((string)$extension);
    if (!in_array($extension, ['csv', 'xlsx', 'xls'], true)) {
        throw new StudentImportException('Upload a CSV or Excel workbook (.xlsx or .xls).');
    }
    if (!is_file($filePath) || !is_readable($filePath)) {
        throw new StudentImportException('The uploaded student file cannot be read.');
    }
    if ((int)filesize($filePath) <= 0) {
        throw new StudentImportException('The uploaded student file is empty.');
    }
    if ((int)filesize($filePath) > 5 * 1024 * 1024) {
        throw new StudentImportException('The student file must be no larger than 5 MB.');
    }

    if ($extension === 'csv') {
        return parseStudentCsv($filePath, $defaultFacultyId, $facultyScope);
    }

    return parseStudentExcel($filePath, $extension, $defaultFacultyId, $facultyScope);
}

function studentImportExcelCellValue($cell) {
    if ($cell->getDataType() === \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA) {
        throw new StudentImportException('Excel files must contain cell values, not formulas. Replace formulas with their values and upload again.');
    }

    $value = $cell->getFormattedValue();
    if (is_object($value) && method_exists($value, 'getPlainText')) {
        $value = $value->getPlainText();
    }

    if ($value === null) {
        return '';
    }
    if (!is_scalar($value)) {
        return '';
    }

    return (string)$value;
}

function parseStudentExcel($filePath, $extension, $defaultFacultyId, $facultyScope = null) {
    $autoload = BASE_PATH . '/vendor/autoload.php';
    if (!is_file($autoload)) {
        throw new StudentImportException('Excel uploads require the PhpSpreadsheet dependency.');
    }
    require_once $autoload;
    if (!class_exists('\\PhpOffice\\PhpSpreadsheet\\Reader\\Xlsx')
        || !class_exists('\\PhpOffice\\PhpSpreadsheet\\Reader\\Xls')) {
        throw new StudentImportException('The Excel reader is unavailable. Please contact the administrator.');
    }

    $spreadsheet = null;
    try {
        $reader = $extension === 'xlsx'
            ? new \PhpOffice\PhpSpreadsheet\Reader\Xlsx()
            : new \PhpOffice\PhpSpreadsheet\Reader\Xls();
        $worksheets = $reader->listWorksheetInfo($filePath);
        if (!$worksheets || empty($worksheets[0]['worksheetName'])) {
            throw new StudentImportException('The Excel workbook does not contain a readable worksheet.');
        }

        $worksheetName = $worksheets[0]['worksheetName'];
        if ((int)($worksheets[0]['totalRows'] ?? 0) > 501
            || (int)($worksheets[0]['totalColumns'] ?? 0) > 50) {
            throw new StudentImportException('The first worksheet can contain at most 500 student rows and 50 columns.');
        }

        $reader->setLoadSheetsOnly([$worksheetName]);
        $reader->setReadDataOnly(false);
        $spreadsheet = $reader->load($filePath);
        $worksheet = $spreadsheet->getSheetByName($worksheetName);
        if (!$worksheet) {
            throw new StudentImportException('The first worksheet could not be read.');
        }

        $highestRow = (int)$worksheet->getHighestDataRow();
        $highestColumn = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString(
            $worksheet->getHighestDataColumn()
        );
        if ($highestRow > 501 || $highestColumn > 50) {
            throw new StudentImportException('The first worksheet can contain at most 500 student rows and 50 columns.');
        }

        $headers = [];
        for ($column = 1; $column <= $highestColumn; $column++) {
            $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column) . '1';
            $headers[] = studentImportExcelCellValue($worksheet->getCell($coordinate));
        }

        $records = [];
        for ($rowNumber = 2; $rowNumber <= $highestRow; $rowNumber++) {
            $record = [];
            $hasValue = false;
            for ($column = 1; $column <= $highestColumn; $column++) {
                $coordinate = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($column) . $rowNumber;
                $value = studentImportExcelCellValue($worksheet->getCell($coordinate));
                $record[] = $value;
                if (trim($value) !== '') {
                    $hasValue = true;
                }
            }
            if ($hasValue) {
                $records[] = [$rowNumber, $record];
            }
        }
    } catch (StudentImportException $exception) {
        throw $exception;
    } catch (Throwable $exception) {
        error_log('Student Excel workbook parsing failed: ' . $exception->getMessage());
        throw new StudentImportException('The Excel workbook could not be read. Save it as a valid .xlsx or .xls file and try again.');
    } finally {
        if ($spreadsheet instanceof \PhpOffice\PhpSpreadsheet\Spreadsheet) {
            $spreadsheet->disconnectWorksheets();
        }
    }

    if (count($records) > 500) {
        throw new StudentImportException('A single upload can contain no more than 500 student rows.');
    }

    return parseStudentImportRows($headers, $records, $defaultFacultyId, $facultyScope);
}

function parseStudentImportRows(array $headers, array $records, $defaultFacultyId, $facultyScope = null) {
    if (isset($headers[0])) {
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
    }
    $headerMap = [];
    $aliases = [
        'full_name' => ['full name', 'name', 'student name'],
        'email' => ['email', 'email address', 'e-mail'],
        'student_number' => ['student number', 'student no', 'student id'],
        'registration_number' => ['registration number', 'registration no', 'reg no', 'reg. no'],
        'course' => ['course', 'program', 'programme'],
        'faculty' => ['faculty', 'faculty name', 'faculty id'],
        'phone' => ['phone', 'phone number', 'mobile', 'contact'],
    ];
    foreach ($headers as $index => $header) {
        $normalized = strtolower(trim((string)$header));
        foreach ($aliases as $field => $fieldAliases) {
            if (in_array($normalized, $fieldAliases, true) && !isset($headerMap[$field])) {
                $headerMap[$field] = $index;
                break;
            }
        }
    }

    $requiredFields = ['full_name', 'email', 'student_number', 'registration_number', 'course', 'phone'];
    $missingFields = array_values(array_diff($requiredFields, array_keys($headerMap)));
    if ($missingFields) {
        throw new StudentImportException('The import file is missing required columns: ' . implode(', ', $missingFields) . '.');
    }
    if (!isset($headerMap['faculty']) && (int)$defaultFacultyId <= 0 && $facultyScope === null) {
        throw new StudentImportException('Include a Faculty column or choose a default faculty.');
    }

    $faculties = dbFetchAll('SELECT faculty_id, faculty_name FROM faculties ORDER BY faculty_name');
    $facultyMap = [];
    foreach ($faculties as $faculty) {
        $facultyMap[strtolower(trim($faculty['faculty_name']))] = (int)$faculty['faculty_id'];
        $facultyMap[(string)(int)$faculty['faculty_id']] = (int)$faculty['faculty_id'];
    }

    $existingEmails = [];
    foreach (dbFetchAll('SELECT email FROM users') as $user) {
        $existingEmails[strtolower(trim($user['email']))] = true;
    }
    $existingStudentNumbers = [];
    $existingRegistrationNumbers = [];
    foreach (dbFetchAll('SELECT student_number, registration_number FROM students') as $student) {
        $existingStudentNumbers[trim($student['student_number'])] = true;
        $existingRegistrationNumbers[strtoupper(trim($student['registration_number']))] = true;
    }

    $seenEmails = [];
    $seenStudentNumbers = [];
    $seenRegistrationNumbers = [];
    $rows = [];
    foreach ($records as $recordData) {
        $lineNumber = (int)$recordData[0];
        $record = $recordData[1];

        $get = static function ($field) use ($record, $headerMap) {
            return isset($headerMap[$field]) ? trim((string)($record[$headerMap[$field]] ?? '')) : '';
        };

        $email = strtolower($get('email'));
        $studentNumber = $get('student_number');
        $registrationNumber = strtoupper($get('registration_number'));
        $facultyValue = $get('faculty');
        $submittedFacultyId = $facultyValue !== ''
            ? ($facultyMap[strtolower($facultyValue)] ?? $facultyMap[$facultyValue] ?? 0)
            : (int)$defaultFacultyId;
        $facultyId = $facultyScope !== null && $facultyValue === ''
            ? (int)$facultyScope
            : (int)$submittedFacultyId;

        $row = [
            'line_number' => $lineNumber,
            'full_name' => $get('full_name'),
            'email' => $email,
            'student_number' => $studentNumber,
            'registration_number' => $registrationNumber,
            'course' => $get('course'),
            'faculty_id' => (int)$facultyId,
            'faculty_name' => '',
            'phone' => $get('phone'),
            'status' => 'ready',
            'message' => '',
        ];

        foreach ($faculties as $faculty) {
            if ((int)$faculty['faculty_id'] === (int)$facultyId) {
                $row['faculty_name'] = $faculty['faculty_name'];
                break;
            }
        }

        $issues = [];
        if ($row['full_name'] === '') $issues[] = 'Missing full name.';
        if (studentImportLength($row['full_name']) > 150 || preg_match('//u', $row['full_name']) !== 1) $issues[] = 'Full name exceeds 150 characters or is not valid UTF-8.';
        if (!validateEmail($email)) $issues[] = 'Invalid email address.';
        if (studentImportLength($email) > 150) $issues[] = 'Email address exceeds 150 characters.';
        if (!validateStudentNumber($studentNumber)) $issues[] = 'Student number must be exactly 10 digits.';
        if (!validateRegistrationNumber($registrationNumber)) $issues[] = 'Invalid registration number format.';
        if ($row['course'] === '') $issues[] = 'Missing course.';
        if (studentImportLength($row['course']) > 150 || preg_match('//u', $row['course']) !== 1) $issues[] = 'Course exceeds 150 characters or is not valid UTF-8.';
        if (!validatePhone($row['phone'])) $issues[] = 'Phone number must be exactly 10 digits.';
        if ($facultyId <= 0 || $row['faculty_name'] === '') $issues[] = 'Faculty was not found.';
        if ($facultyScope !== null && $facultyValue !== '' && $submittedFacultyId !== (int)$facultyScope) {
            $issues[] = 'Faculty does not match your administrative scope.';
        }

        if (isset($existingEmails[$email]) || isset($seenEmails[$email])) $issues[] = 'Email already exists or is repeated in this file.';
        if (isset($existingStudentNumbers[$studentNumber]) || isset($seenStudentNumbers[$studentNumber])) $issues[] = 'Student number already exists or is repeated in this file.';
        if (isset($existingRegistrationNumbers[$registrationNumber]) || isset($seenRegistrationNumbers[$registrationNumber])) $issues[] = 'Registration number already exists or is repeated in this file.';

        $seenEmails[$email] = true;
        $seenStudentNumbers[$studentNumber] = true;
        $seenRegistrationNumbers[$registrationNumber] = true;

        if ($issues) {
            $row['status'] = 'error';
            $row['message'] = implode(' ', $issues);
        }
        $rows[] = $row;
    }

    if (!$rows) {
        throw new StudentImportException('No student rows were found in the uploaded file.');
    }

    return [
        'headers' => array_map('trim', $headers),
        'rows' => $rows,
        'row_count' => count($rows),
        'ready_count' => count(array_filter($rows, static function ($row) {
            return $row['status'] === 'ready';
        })),
        'error_count' => count(array_filter($rows, static function ($row) {
            return $row['status'] !== 'ready';
        })),
    ];
}

function importStudentRows($rows, $createdBy) {
    $createdStudents = [];
    $seenEmails = [];
    $seenStudentNumbers = [];
    $seenRegistrationNumbers = [];

    dbBeginTransaction();
    try {
        foreach ($rows as $row) {
            if (($row['status'] ?? '') !== 'ready') {
                continue;
            }
            $email = strtolower(trim((string)$row['email']));
            $studentNumber = trim((string)$row['student_number']);
            $registrationNumber = strtoupper(trim((string)$row['registration_number']));
            $facultyId = (int)$row['faculty_id'];

            if (isset($seenEmails[$email]) || isset($seenStudentNumbers[$studentNumber]) || isset($seenRegistrationNumbers[$registrationNumber])) {
                throw new StudentImportException('Duplicate data was found in the upload. Please upload and preview the file again.');
            }
            $seenEmails[$email] = true;
            $seenStudentNumbers[$studentNumber] = true;
            $seenRegistrationNumbers[$registrationNumber] = true;

            if (dbFetchOne('SELECT user_id FROM users WHERE email = ? LIMIT 1', [$email])
                || dbFetchOne('SELECT student_id FROM students WHERE student_number = ? OR registration_number = ? LIMIT 1', [$studentNumber, $registrationNumber])) {
                throw new StudentImportException('Student data changed after preview. No accounts were created; please upload and preview the file again.');
            }

            $faculty = dbFetchOne('SELECT faculty_id FROM faculties WHERE faculty_id = ?', [$facultyId]);
            if (!$faculty) {
                throw new StudentImportException('A selected faculty no longer exists. No accounts were created.');
            }

            $userResult = createUserWithTempPassword($email, 'student', ['created_by' => (int)$createdBy]);
            if (!$userResult || empty($userResult['user_id'])) {
                throw new RuntimeException('Could not create a student account for ' . $email . '.');
            }

            $studentId = dbInsert('students', [
                'user_id' => (int)$userResult['user_id'],
                'student_number' => $studentNumber,
                'registration_number' => $registrationNumber,
                'full_name' => trim((string)$row['full_name']),
                'course' => trim((string)$row['course']),
                'faculty_id' => $facultyId,
                'phone' => trim((string)$row['phone']),
                'email' => $email,
                'created_at' => date('Y-m-d H:i:s'),
            ]);

            if (!$studentId) {
                throw new RuntimeException('Could not create a student profile for ' . $email . '.');
            }

            logAction(
                (int)$createdBy,
                'created_student',
                'student',
                (int)$studentId,
                "Bulk imported student: {$row['full_name']} ({$studentNumber})"
            );

            $createdStudents[] = [
                'student_id' => (int)$studentId,
                'full_name' => trim((string)$row['full_name']),
                'email' => $email,
                'student_number' => $studentNumber,
                'temp_password' => $userResult['temp_password'],
                'email_sent' => false,
            ];
        }
        if (!dbCommit()) {
            throw new RuntimeException('Could not commit the student import transaction.');
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) {
            dbRollback();
        }
        throw $e;
    }

    if (!$createdStudents) {
        return [];
    }

    require_once BASE_PATH . '/includes/mailer.php';
    foreach ($createdStudents as &$student) {
        $student['email_sent'] = sendWelcomeEmail(
            $student['email'],
            $student['full_name'],
            'student',
            $student['temp_password'],
            $student['student_number'],
            null,
            $student['registration_number']
        );
        if (!$student['email_sent']) {
            error_log('Student welcome email could not be sent to ' . $student['email']);
        }
    }
    unset($student);

    return $createdStudents;
}
