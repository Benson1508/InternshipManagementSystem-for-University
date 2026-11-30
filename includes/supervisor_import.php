<?php
// includes/supervisor_import.php
// Parses CSV / XLSX / DOCX files into a normalized array of supervisor rows.

if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// ============================================
// Header aliases — maps columns in the uploaded file to our target fields
// All matching is done on the lowercased, trimmed header
// ============================================
if (!function_exists('supervisorImportHeaderMap')) {
    function supervisorImportHeaderMap() {
        return [
            'full_name' => [
                'full name', 'fullname', 'name', 'lecturer', 'lecturer name',
                'supervisor', 'supervisor name', 'university supervisor',
            ],
            'email' => [
                'email', 'email address', 'e-mail', 'mail', 'emailadd',
            ],
            'phone' => [
                'phone', 'phone number', 'mobile', 'mobile number',
                'contact', 'contact number', 'telephone', 'tel', 'phone no',
            ],
            'staff_id' => [
                'staff id', 'staff number', 'staff no', 'staffid',
                'employee id', 'emp id', 'id number', 'id no',
            ],
            'department' => [
                'department', 'dept', 'school', 'unit',
            ],
            'title' => [
                'title', 'salutation', 'prefix', 'honorific',
            ],
        ];
    }
}

// ============================================
// Extract title prefix from a name ("Dr. Jane Doe" -> ["Dr.", "Jane Doe"])
// ============================================
if (!function_exists('supervisorExtractTitle')) {
    function supervisorExtractTitle($name) {
        $name = trim((string)$name);
        if ($name === '') return ['', ''];

        $knownTitles = ['prof.', 'prof', 'professor', 'dr.', 'dr', 'mr.', 'mr', 'mrs.', 'mrs', 'ms.', 'ms', 'miss'];

        $parts = preg_split('/\s+/', $name);
        if (count($parts) >= 2) {
            $firstLower = strtolower($parts[0]);
            if (in_array($firstLower, $knownTitles, true)) {
                $title = array_shift($parts);
                return [$title, implode(' ', $parts)];
            }
        }

        return ['', $name];
    }
}

// ============================================
// Match an incoming header row to our target fields
// Returns: [ 'target_field' => column_index, ... ]
// ============================================
if (!function_exists('supervisorImportMatchHeaders')) {
    function supervisorImportMatchHeaders($headerRow) {
        $aliases = supervisorImportHeaderMap();
        $map = [];

        foreach ($headerRow as $idx => $raw) {
            $key = strtolower(trim((string)$raw));
            if ($key === '') continue;

            foreach ($aliases as $target => $names) {
                if (in_array($key, $names, true) && !isset($map[$target])) {
                    $map[$target] = $idx;
                    break;
                }
            }
        }

        return $map;
    }
}

// ============================================
// CSV parser
// Returns: [ 'headers' => [...], 'rows' => [ [col0, col1, ...], ... ] ]
// ============================================
if (!function_exists('supervisorImportParseCSV')) {
    function supervisorImportParseCSV($absolutePath) {
        if (!is_readable($absolutePath)) {
            throw new Exception('CSV file is not readable.');
        }

        $handle = fopen($absolutePath, 'r');
        if (!$handle) {
            throw new Exception('Could not open CSV file.');
        }

        // Strip UTF-8 BOM if present
        $firstBytes = fread($handle, 3);
        if ($firstBytes !== "\xEF\xBB\xBF") {
            rewind($handle);
        }

        $headers = [];
        $rows = [];
        $rowIndex = 0;

        while (($line = fgetcsv($handle, 0, ',')) !== false) {
            if ($rowIndex === 0) {
                $headers = $line;
            } else {
                // Skip fully blank rows
                $anyValue = false;
                foreach ($line as $cell) {
                    if (trim((string)$cell) !== '') { $anyValue = true; break; }
                }
                if ($anyValue) {
                    $rows[] = $line;
                }
            }
            $rowIndex++;
        }

        fclose($handle);

        return ['headers' => $headers, 'rows' => $rows];
    }
}

// ============================================
// XLSX parser — requires phpoffice/phpspreadsheet
// Returns the same shape as CSV
// ============================================
if (!function_exists('supervisorImportParseXLSX')) {
    function supervisorImportParseXLSX($absolutePath) {
        $autoload = BASE_PATH . '/vendor/autoload.php';
        if (!file_exists($autoload)) {
            throw new Exception('PhpSpreadsheet not installed (vendor/autoload.php missing). Run: composer require phpoffice/phpspreadsheet');
        }
        require_once $autoload;

        if (!class_exists('\\PhpOffice\\PhpSpreadsheet\\IOFactory')) {
            throw new Exception('PhpSpreadsheet library not found.');
        }

        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($absolutePath);
        $reader->setReadDataOnly(true);
        $spreadsheet = $reader->load($absolutePath);

        $sheet = $spreadsheet->getActiveSheet();
        $data = $sheet->toArray(null, true, true, false);

        $headers = [];
        $rows = [];

        foreach ($data as $i => $row) {
            if ($i === 0) {
                $headers = array_map(function ($v) { return (string)$v; }, $row);
                continue;
            }

            $anyValue = false;
            foreach ($row as $cell) {
                if (trim((string)$cell) !== '') { $anyValue = true; break; }
            }
            if ($anyValue) {
                $rows[] = $row;
            }
        }

        return ['headers' => $headers, 'rows' => $rows];
    }
}

// ============================================
// DOCX parser — reads tables inside a Word document
// Uses built-in ZipArchive + SimpleXML, no external library required
// ============================================
if (!function_exists('supervisorImportParseDOCX')) {
    function supervisorImportParseDOCX($absolutePath) {
        if (!class_exists('ZipArchive')) {
            throw new Exception('PHP zip extension is not enabled. Enable extension=zip in php.ini.');
        }

        $zip = new ZipArchive();
        if ($zip->open($absolutePath) !== true) {
            throw new Exception('Could not open DOCX file.');
        }

        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        if ($xml === false || $xml === '') {
            throw new Exception('DOCX does not contain a readable document body.');
        }

        // Parse XML
        libxml_use_internal_errors(true);
        $doc = simplexml_load_string($xml);
        libxml_clear_errors();

        if (!$doc) {
            throw new Exception('Could not parse DOCX XML.');
        }

        $namespaces = $doc->getNamespaces(true);
        $wNs = $namespaces['w'] ?? 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

        $doc->registerXPathNamespace('w', $wNs);

        // Find every table row (w:tr) inside every table (w:tbl)
        $tableRows = $doc->xpath('//w:tbl/w:tr');
        if (!$tableRows) {
            throw new Exception(
                'No tables found in the DOCX. Please make sure your document contains a table with columns like '
                . '"Full Name", "Email", "Phone", "Staff ID", "Department", "Title".'
            );
        }

        // Convert each row into an array of cell values
        $rowsAsArrays = [];
        foreach ($tableRows as $tr) {
            $cells = $tr->xpath('.//w:tc');
            if (!$cells) continue;

            $rowValues = [];
            foreach ($cells as $tc) {
                // Collect every text node under this cell
                $texts = $tc->xpath('.//w:t');
                $value = '';
                if ($texts) {
                    foreach ($texts as $t) {
                        $value .= (string)$t;
                    }
                }
                $rowValues[] = trim($value);
            }
            $rowsAsArrays[] = $rowValues;
        }

        if (count($rowsAsArrays) < 2) {
            throw new Exception('The DOCX table has fewer than two rows (need a header row and at least one data row).');
        }

        // First row is treated as headers
        $headers = array_shift($rowsAsArrays);

        return ['headers' => $headers, 'rows' => $rowsAsArrays];
    }
}

// ============================================
// MAIN ENTRY POINT
// Reads any of the supported file types and returns normalized rows
//
// @param string $absolutePath  Path to the uploaded file (tmp or stored)
// @param string $extension     Lowercase extension: csv, xlsx, xls, docx
//
// @return array [
//    'headers'   => [...],
//    'row_map'   => [ 'full_name' => 0, 'email' => 1, ... ],
//    'rows'      => [ normalized, ... ],
//    'row_count' => int,
//    'ready_count' => int,
//    'error_count' => int
// ]
// ============================================
if (!function_exists('parseSupervisorFile')) {
    function parseSupervisorFile($absolutePath, $extension) {
        $extension = strtolower($extension);

        // 1. Dispatch to the correct parser
        if ($extension === 'csv' || $extension === 'txt') {
            $parsed = supervisorImportParseCSV($absolutePath);
        } elseif ($extension === 'xlsx') {
            $parsed = supervisorImportParseXLSX($absolutePath);
        } elseif ($extension === 'xls') {
            // Legacy .xls — PhpSpreadsheet still supports it
            $parsed = supervisorImportParseXLSX($absolutePath);
        } elseif ($extension === 'docx') {
            $parsed = supervisorImportParseDOCX($absolutePath);
        } else {
            throw new Exception('Unsupported file type: ' . $extension);
        }

        $headers = $parsed['headers'];
        $rawRows = $parsed['rows'];

        if (empty($headers)) {
            throw new Exception('The file has no header row.');
        }
        if (empty($rawRows)) {
            throw new Exception('The file contains no data rows.');
        }

        // 2. Match headers to our target fields
        $map = supervisorImportMatchHeaders($headers);

        if (!isset($map['full_name'])) {
            throw new Exception(
                'Could not find a "Full Name" (or equivalent) column in the file. '
                . 'Detected headers: ' . implode(', ', array_map('trim', $headers))
            );
        }
        if (!isset($map['email'])) {
            throw new Exception(
                'Could not find an "Email" column in the file. '
                . 'Detected headers: ' . implode(', ', array_map('trim', $headers))
            );
        }

        // 3. Normalize each row
        $rows = [];
        $readyCount = 0;
        $errorCount = 0;

        // Row number in the original file starts at 2 (header row is row 1)
        $fileRowNumber = 2;

        foreach ($rawRows as $raw) {
            $get = function ($field) use ($map, $raw) {
                if (!isset($map[$field])) return '';
                $idx = $map[$field];
                return isset($raw[$idx]) ? trim((string)$raw[$idx]) : '';
            };

            $fullName = $get('full_name');
            $email    = $get('email');
            $phone    = $get('phone');
            $staffId  = $get('staff_id');
            $dept     = $get('department');
            $title    = $get('title');

            // If the title isn't in its own column, try to extract it from the name
            if ($title === '' && $fullName !== '') {
                list($extractedTitle, $strippedName) = supervisorExtractTitle($fullName);
                if ($extractedTitle !== '') {
                    $title    = $extractedTitle;
                    $fullName = $strippedName;
                }
            }

            $row = [
                'row_number' => $fileRowNumber,
                'title'      => $title,
                'full_name'  => $fullName,
                'email'      => strtolower($email),
                'phone'      => $phone,
                'staff_id'   => $staffId,
                'department' => $dept,
                'status'     => 'ready',
                'message'    => '',
            ];

            // ---- Validation ----
            if ($fullName === '') {
                $row['status'] = 'error';
                $row['message'] = 'Missing name.';
                $errorCount++;
            } elseif ($email === '') {
                $row['status'] = 'error';
                $row['message'] = 'Missing email.';
                $errorCount++;
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $row['status'] = 'error';
                $row['message'] = 'Invalid email format.';
                $errorCount++;
            } else {
                // Check for duplicates in DB
                $existing = dbFetchOne(
                    'SELECT user_id FROM users WHERE email = ? LIMIT 1',
                    [$email]
                );
                $existingSupervisor = dbFetchOne(
                    'SELECT supervisor_id FROM university_supervisors WHERE email = ? LIMIT 1',
                    [$email]
                );
                if ($existing || $existingSupervisor) {
                    $row['status'] = 'duplicate';
                    $row['message'] = 'An account or supervisor with this email already exists.';
                    $errorCount++;
                } else {
                    $readyCount++;
                }
            }

            $rows[] = $row;
            $fileRowNumber++;
        }

        return [
            'headers'     => $headers,
            'row_map'     => $map,
            'rows'        => $rows,
            'row_count'   => count($rows),
            'ready_count' => $readyCount,
            'error_count' => $errorCount,
        ];
    }
}

if (!function_exists('importSupervisorRows')) {
    function importSupervisorRows($rows, $defaultFacultyId, $createdBy) {
        $importedRows = [];
        $seenEmails = [];

        dbBeginTransaction();
        try {
            foreach ($rows as $row) {
                if (($row['status'] ?? '') !== 'ready') continue;

                $email = strtolower(trim((string)($row['email'] ?? '')));
                $fullName = trim((string)($row['full_name'] ?? ''));
                if ($email === '' || $fullName === '' || !validateEmail($email) || isset($seenEmails[$email])) continue;
                $seenEmails[$email] = true;

                if (dbFetchOne('SELECT user_id FROM users WHERE email = ? LIMIT 1', [$email])
                    || dbFetchOne('SELECT supervisor_id FROM university_supervisors WHERE email = ? LIMIT 1', [$email])) continue;

                $title = trim((string)($row['title'] ?? ''));
                $displayName = trim($title . ' ' . $fullName);
                $userResult = createUserWithTempPassword($email, 'supervisor', [
                    'full_name' => $displayName,
                    'created_by' => (int)$createdBy,
                ]);
                if (!$userResult || empty($userResult['user_id'])) {
                    throw new RuntimeException('Could not create an account for ' . $email . '.');
                }

                $staffId = trim((string)($row['staff_id'] ?? '')) ?: generateStaffId();
                $supervisorId = dbInsert('university_supervisors', [
                    'user_id' => (int)$userResult['user_id'],
                    'full_name' => $fullName,
                    'staff_id' => $staffId,
                    'email' => $email,
                    'phone' => trim((string)($row['phone'] ?? '')) ?: null,
                    'department' => trim((string)($row['department'] ?? '')) ?: null,
                    'faculty_id' => (int)$defaultFacultyId ?: null,
                    'title' => $title ?: null,
                    'status' => 'active',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                if (!$supervisorId) {
                    throw new RuntimeException('Could not create the supervisor record for ' . $email . '.');
                }

                logAction(
                    (int)$createdBy,
                    'created_supervisor',
                    'supervisor',
                    (int)$supervisorId,
                    "Bulk imported university supervisor: {$fullName} ({$email})"
                );

                $importedRows[] = [
                    'supervisor_id' => (int)$supervisorId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'title' => $title,
                    'staff_id' => $staffId,
                    'temp_password' => $userResult['temp_password'],
                    'email_sent' => false,
                ];
            }
            dbCommit();
        } catch (Throwable $e) {
            dbRollback();
            throw $e;
        }

        if (!$importedRows) return [];

        require_once BASE_PATH . '/includes/mailer.php';
        foreach ($importedRows as &$row) {
            $displayName = trim(($row['title'] ? $row['title'] . ' ' : '') . $row['full_name']);
            $row['email_sent'] = sendWelcomeEmail(
                $row['email'],
                $displayName,
                'supervisor',
                $row['temp_password'],
                null,
                $row['staff_id']
            );
            if (!$row['email_sent']) {
                error_log('Supervisor welcome email could not be sent to ' . $row['email']);
            }
        }
        unset($row);

        return $importedRows;
    }
}