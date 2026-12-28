<?php
// CSV employer import helpers.
require_once __DIR__ . '/attendance.php';

class EmployerImportException extends RuntimeException {}

function parseEmployerCsv($filePath, $passwordDelivery) {
    if (!in_array($passwordDelivery, ['company', 'supervisor'], true)) {
        throw new EmployerImportException('Choose a valid one-time password delivery address.');
    }
    if (!is_readable($filePath)) {
        throw new EmployerImportException('The uploaded CSV cannot be read.');
    }

    $handle = fopen($filePath, 'r');
    if ($handle === false) {
        throw new EmployerImportException('Could not open the uploaded CSV.');
    }

    $headers = fgetcsv($handle);
    if ($headers === false) {
        fclose($handle);
        throw new EmployerImportException('The CSV file is empty.');
    }
    if (isset($headers[0])) {
        $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$headers[0]);
    }

    $aliases = [
        'company_name' => ['company name', 'company', 'employer', 'employer name'],
        'industry' => ['industry', 'sector'],
        'contact_name' => ['contact name', 'contact', 'supervisor name', 'industrial supervisor name'],
        'contact_email' => ['company email', 'contact email', 'email', 'email address', 'e-mail'],
        'industrial_supervisor_email' => ['industrial supervisor email', 'supervisor email', 'industry supervisor email'],
        'contact_phone' => ['contact phone', 'phone', 'phone number', 'mobile', 'telephone'],
        'website' => ['website', 'web site', 'url'],
        'address' => ['address', 'company address'],
        'consent_listed' => ['consent listed', 'listed', 'public listing consent'],
        'latitude' => ['latitude', 'lat'],
        'longitude' => ['longitude', 'lon', 'lng'],
        'allowed_radius_m' => ['allowed radius (m)', 'allowed radius m', 'radius metres', 'radius meters', 'radius m'],
    ];
    $headerMap = [];
    foreach ($headers as $index => $header) {
        $normalized = strtolower(trim((string)$header));
        foreach ($aliases as $field => $fieldAliases) {
            if (in_array($normalized, $fieldAliases, true) && !isset($headerMap[$field])) {
                $headerMap[$field] = $index;
                break;
            }
        }
    }

    $required = ['company_name', 'industry', 'contact_name', 'contact_email', 'contact_phone'];
    $missing = array_values(array_diff($required, array_keys($headerMap)));
    if ($missing) {
        fclose($handle);
        throw new EmployerImportException('CSV is missing required columns: ' . implode(', ', $missing) . '.');
    }

    $existingEmails = [];
    foreach (dbFetchAll('SELECT email FROM users') as $user) {
        $existingEmails[strtolower(trim((string)$user['email']))] = true;
    }

    $rows = [];
    $seenLoginEmails = [];
    $lineNumber = 1;
    while (($record = fgetcsv($handle)) !== false) {
        $lineNumber++;
        if (!array_filter($record, static function ($value) { return trim((string)$value) !== ''; })) {
            continue;
        }
        if (count($rows) >= 500) {
            fclose($handle);
            throw new EmployerImportException('A single upload can contain no more than 500 employer rows.');
        }

        $get = static function ($field) use ($record, $headerMap) {
            return isset($headerMap[$field]) ? trim((string)($record[$headerMap[$field]] ?? '')) : '';
        };
        $companyEmail = strtolower($get('contact_email'));
        $supervisorEmail = strtolower($get('industrial_supervisor_email'));
        $loginEmail = $passwordDelivery === 'supervisor' ? $supervisorEmail : $companyEmail;
        $consentValue = strtolower($get('consent_listed'));
        $row = [
            'line_number' => $lineNumber,
            'company_name' => $get('company_name'),
            'industry' => $get('industry'),
            'contact_name' => $get('contact_name'),
            'contact_email' => $companyEmail,
            'industrial_supervisor_email' => $supervisorEmail,
            'contact_phone' => $get('contact_phone'),
            'website' => $get('website'),
            'address' => $get('address'),
            'latitude' => $get('latitude') !== '' ? $get('latitude') : null,
            'longitude' => $get('longitude') !== '' ? $get('longitude') : null,
            'allowed_radius_m' => $get('allowed_radius_m') !== '' ? $get('allowed_radius_m') : 200,
            'consent_listed' => in_array($consentValue, ['1', 'yes', 'true', 'on'], true) ? 1 : 0,
            'login_email' => $loginEmail,
            'status' => 'ready',
            'message' => '',
        ];

        $issues = [];
        try {
            $location = normalizeEmployerAttendanceLocation(
                $get('latitude'),
                $get('longitude'),
                $get('allowed_radius_m')
            );
            if (!attendanceEmployerLocationColumnsExist()
                && ($location['latitude'] !== null
                    || $location['longitude'] !== null
                    || $get('allowed_radius_m') !== '')) {
                throw new InvalidArgumentException('Apply the location attendance migration before importing geofence values.');
            }
            $row = array_merge($row, $location);
        } catch (InvalidArgumentException $exception) {
            $issues[] = $exception->getMessage();
        }
        if ($row['company_name'] === '') $issues[] = 'Missing company name.';
        if ($row['industry'] === '') $issues[] = 'Missing industry.';
        if ($row['contact_name'] === '') $issues[] = 'Missing contact name.';
        if (!validateEmail($companyEmail)) $issues[] = 'Invalid company email address.';
        if ($supervisorEmail !== '' && !validateEmail($supervisorEmail)) $issues[] = 'Invalid industrial supervisor email address.';
        if ($passwordDelivery === 'supervisor' && $supervisorEmail === '') $issues[] = 'Industrial supervisor email is required for the selected delivery option.';
        if (!validatePhone($row['contact_phone'])) $issues[] = 'Invalid contact phone number.';
        if ($row['website'] !== '' && filter_var($row['website'], FILTER_VALIDATE_URL) === false) $issues[] = 'Invalid website URL.';
        if ($passwordDelivery === 'company' && isset($existingEmails[$companyEmail])) $issues[] = 'Company email already belongs to a user.';
        if ($passwordDelivery === 'supervisor' && isset($existingEmails[$supervisorEmail])) $issues[] = 'Industrial supervisor email already belongs to a user.';
        if ($loginEmail !== '' && isset($seenLoginEmails[$loginEmail])) $issues[] = 'Selected login email is repeated in this file.';

        if ($loginEmail !== '') $seenLoginEmails[$loginEmail] = true;
        if ($issues) {
            $row['status'] = 'error';
            $row['message'] = implode(' ', $issues);
        }
        $rows[] = $row;
    }
    fclose($handle);

    if (!$rows) {
        throw new EmployerImportException('No employer rows were found in the CSV.');
    }

    return [
        'rows' => $rows,
        'row_count' => count($rows),
        'ready_count' => count(array_filter($rows, static function ($row) { return $row['status'] === 'ready'; })),
        'error_count' => count(array_filter($rows, static function ($row) { return $row['status'] !== 'ready'; })),
        'password_delivery' => $passwordDelivery,
    ];
}

function importEmployerRows($rows, $passwordDelivery, $createdBy) {
    if (!in_array($passwordDelivery, ['company', 'supervisor'], true)) {
        throw new EmployerImportException('Choose a valid one-time password delivery address.');
    }
    $createdEmployers = [];
    $seenLoginEmails = [];

    try {
        dbBeginTransaction();
        foreach ($rows as $row) {
            if (($row['status'] ?? '') !== 'ready') continue;
            $companyEmail = strtolower(trim((string)($row['contact_email'] ?? '')));
            $supervisorEmail = strtolower(trim((string)($row['industrial_supervisor_email'] ?? '')));
            $loginEmail = $passwordDelivery === 'supervisor' ? $supervisorEmail : $companyEmail;

            if (!validateEmail($companyEmail)
                || ($supervisorEmail !== '' && !validateEmail($supervisorEmail))
                || ($passwordDelivery === 'supervisor' && !validateEmail($supervisorEmail))
                || !validatePhone(trim((string)($row['contact_phone'] ?? '')))
                || trim((string)($row['company_name'] ?? '')) === ''
                || trim((string)($row['industry'] ?? '')) === ''
                || trim((string)($row['contact_name'] ?? '')) === '') {
                throw new EmployerImportException('An employer row is no longer valid. Upload and preview the CSV again.');
            }
            if (isset($seenLoginEmails[$loginEmail])
                || dbFetchOne('SELECT user_id FROM users WHERE email = ? LIMIT 1', [$loginEmail])) {
                throw new EmployerImportException('A selected login email is repeated or already in use. No accounts were created.');
            }
            $seenLoginEmails[$loginEmail] = true;

            $userResult = createUserWithTempPassword($loginEmail, 'employer', ['created_by' => (int)$createdBy]);
            if (!$userResult || empty($userResult['user_id'])) {
                throw new RuntimeException('Could not create an employer account for ' . $loginEmail . '.');
            }

            $employerData = [
                'user_id' => (int)$userResult['user_id'],
                'company_name' => trim((string)$row['company_name']),
                'industry' => trim((string)$row['industry']),
                'contact_name' => trim((string)$row['contact_name']),
                'contact_email' => $companyEmail,
                'industrial_supervisor_email' => $supervisorEmail ?: null,
                'contact_phone' => trim((string)$row['contact_phone']),
                'website' => trim((string)($row['website'] ?? '')) ?: null,
                'address' => trim((string)($row['address'] ?? '')) ?: null,
                'consent_listed' => !empty($row['consent_listed']) ? 1 : 0,
                'added_by_admin_id' => (int)$createdBy,
                'created_at' => date('Y-m-d H:i:s'),
            ];
            if (attendanceEmployerLocationColumnsExist()) {
                $location = normalizeEmployerAttendanceLocation(
                    $row['latitude'] ?? '',
                    $row['longitude'] ?? '',
                    $row['allowed_radius_m'] ?? ''
                );
                $employerData = array_merge($employerData, $location);
            } elseif (!empty($row['latitude']) || !empty($row['longitude'])) {
                throw new EmployerImportException('Apply the location attendance migration before importing geofence values.');
            }
            $employerId = dbInsert('employers', $employerData);
            if (!$employerId) {
                throw new RuntimeException('Could not create an employer record for ' . $companyEmail . '.');
            }

            logAction(
                (int)$createdBy,
                'created_employer',
                'employer',
                (int)$employerId,
                'Bulk imported employer: ' . trim((string)$row['company_name']) . ' (Login: ' . $loginEmail . ')'
            );

            $createdEmployers[] = [
                'company_name' => trim((string)$row['company_name']),
                'company_email' => $companyEmail,
                'login_email' => $loginEmail,
                'temp_password' => $userResult['temp_password'],
                'email_sent' => false,
            ];
        }

        if (!$createdEmployers) {
            throw new EmployerImportException('There are no valid employer rows to import.');
        }
        if (!dbCommit()) {
            throw new RuntimeException('Could not commit the employer import transaction.');
        }
    } catch (Throwable $e) {
        if (db()->inTransaction()) dbRollback();
        throw $e;
    }

    require_once BASE_PATH . '/includes/mailer.php';
    foreach ($createdEmployers as &$employer) {
        $employer['email_sent'] = sendWelcomeEmail($employer['login_email'], $employer['company_name'], 'employer', $employer['temp_password']);
        if (!$employer['email_sent']) {
            error_log('Employer one-time password email could not be sent to ' . $employer['login_email']);
        }
    }
    unset($employer);

    return $createdEmployers;
}
