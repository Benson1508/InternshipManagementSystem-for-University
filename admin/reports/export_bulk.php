<?php
// admin/reports/export_bulk.php - Bulk export internship reports

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/weekly_logbook.php';

// Get filter parameters
$facultyId    = isset($_GET['faculty'])       ? (int)$_GET['faculty']        : null;
$academicYear = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : '';
$status       = isset($_GET['status'])        ? trim($_GET['status'])        : '';
$fromDate     = isset($_GET['from_date'])     ? trim($_GET['from_date'])     : '';
$toDate       = isset($_GET['to_date'])       ? trim($_GET['to_date'])       : '';
$format       = isset($_GET['format'])        ? trim($_GET['format'])        : 'zip';

// Build query conditions
$whereConditions = ["1=1"];
$params = [];

// Faculty scope for faculty admin
$facultyScope = getFacultyScope();
if ($facultyScope !== null) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyScope;
} elseif ($facultyId) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyId;
}

if (!empty($academicYear)) {
    $whereConditions[] = "i.academic_year = ?";
    $params[] = $academicYear;
}

if (!empty($status)) {
    $whereConditions[] = "r.status = ?";
    $params[] = $status;
}

if (!empty($fromDate)) {
    $whereConditions[] = "r.submission_date >= ?";
    $params[] = $fromDate . ' 00:00:00';
}

if (!empty($toDate)) {
    $whereConditions[] = "r.submission_date <= ?";
    $params[] = $toDate . ' 23:59:59';
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get reports
$reports = dbFetchAll(
    "SELECT r.*,
            s.full_name as student_name,
            s.student_number,
            s.registration_number,
            s.course,
            s.email as student_email,
            f.faculty_name,
            i.title as internship_title,
            i.academic_year,
            i.start_date,
            i.end_date,
            i.supervisor_name,
            i.supervisor_email,
            e.company_name,
            e.contact_name as employer_contact
     FROM internship_reports r
     JOIN students s ON r.student_id = s.student_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     JOIN internships i ON r.internship_id = i.internship_id
     JOIN employers e ON i.employer_id = e.employer_id
     $whereClause
     ORDER BY r.submission_date DESC",
    $params
);

// If no reports found
if (empty($reports)) {
    setFlash('warning', 'No reports found matching the criteria.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
}

// Log the export action
logAction(
    $_SESSION['user_id'],
    'bulk_export_reports',
    'reports',
    count($reports),
    "Exported " . count($reports) . " reports in {$format} format"
);

// ============================================
// EXPORT AS CSV
// ============================================
if ($format === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="reports_export_' . date('Ymd_His') . '.csv"');

    $output = fopen('php://output', 'w');

    // Add UTF-8 BOM for Excel compatibility
    fwrite($output, "\xEF\xBB\xBF");

    fputcsv($output, [
        'Student Name', 'Student Number', 'Course', 'Faculty', 'Company',
        'Internship Title', 'Academic Year', 'Report Title', 'Status',
        'Submission Date', 'Supervisor Name', 'Supervisor Email', 'Admin Remarks'
    ]);

    foreach ($reports as $report) {
        fputcsv($output, [
            $report['student_name'],
            $report['student_number'],
            $report['course'],
            $report['faculty_name'],
            $report['company_name'],
            $report['internship_title'],
            $report['academic_year'],
            $report['title'],
            $report['status'],
            $report['submission_date'],
            $report['supervisor_name'],
            $report['supervisor_email'],
            $report['admin_remarks']
        ]);
    }

    fclose($output);
    exit;
}

// ============================================
// EXPORT AS ZIP WITH ALL REPORT FILES
// ============================================
require_once BASE_PATH . '/vendor/autoload.php';

// Create temp directory
$tempDir = BASE_PATH . '/temp/' . uniqid();
if (!file_exists($tempDir)) {
    mkdir($tempDir, 0755, true);
}

// Create summary CSV
$csvPath = $tempDir . '/summary.csv';
$csvHandle = fopen($csvPath, 'w');
fwrite($csvHandle, "\xEF\xBB\xBF");
fputcsv($csvHandle, [
    'Student Name', 'Student Number', 'Course', 'Faculty', 'Company',
    'Internship Title', 'Academic Year', 'Report Title', 'Status',
    'Submission Date', 'Supervisor Name', 'Admin Remarks'
]);

$copiedFiles = [];
$failedFiles = [];

foreach ($reports as $report) {
    fputcsv($csvHandle, [
        $report['student_name'],
        $report['student_number'],
        $report['course'],
        $report['faculty_name'],
        $report['company_name'],
        $report['internship_title'],
        $report['academic_year'],
        $report['title'],
        $report['status'],
        $report['submission_date'],
        $report['supervisor_name'],
        $report['admin_remarks']
    ]);

    if (!empty($report['file_path'])) {
        if (isWeeklyLogbookReport($report)) {
            $logbook = readWeeklyLogbookData($report);
            $ext = 'html';
            $cleanFilename = $report['student_number'] . '_' . $report['report_id'] . '.' . $ext;
            $destPath = $tempDir . '/' . $cleanFilename;

            if ($logbook && file_put_contents($destPath, weeklyLogbookDocumentHtml($report, $logbook)) !== false) {
                $copiedFiles[] = $cleanFilename;
            } else {
                $failedFiles[] = $report['file_path'];
            }
        } else {
            $sourcePath = REPORT_UPLOAD_PATH . '/' . basename($report['file_path']);
            if (file_exists($sourcePath)) {
                $ext = pathinfo($report['file_path'], PATHINFO_EXTENSION);
                $cleanFilename = $report['student_number'] . '_' . $report['report_id'] . '.' . $ext;
                $destPath = $tempDir . '/' . $cleanFilename;

                if (copy($sourcePath, $destPath)) {
                    $copiedFiles[] = $cleanFilename;
                } else {
                    $failedFiles[] = $report['file_path'];
                }
            } else {
                $failedFiles[] = $report['file_path'];
            }
        }
    }
}

fclose($csvHandle);

// Create ZIP file
$zipFilename = 'reports_export_' . date('Ymd_His') . '.zip';
$zipPath = $tempDir . '/' . $zipFilename;

$zip = new \ZipArchive();
if ($zip->open($zipPath, \ZipArchive::CREATE) === true) {
    $zip->addFile($csvPath, 'summary.csv');

    foreach ($copiedFiles as $file) {
        $zip->addFile($tempDir . '/' . $file, 'reports/' . $file);
    }

    $readmeContent  = "Internship Reports Export\n";
    $readmeContent .= "=======================\n\n";
    $readmeContent .= "Export Date: " . date('Y-m-d H:i:s') . "\n";
    $readmeContent .= "Total Reports: " . count($reports) . "\n";
    $readmeContent .= "Files Exported: " . count($copiedFiles) . "\n";
    $readmeContent .= "Files Failed: " . count($failedFiles) . "\n\n";
    $readmeContent .= "The 'summary.csv' file contains all report metadata.\n";
    $readmeContent .= "The 'reports/' folder contains the actual report files.\n\n";
    $readmeContent .= "Generated by " . getSiteName() . "\n";

    $zip->addFromString('README.txt', $readmeContent);
    $zip->close();
}

// ============================================
// DOWNLOAD ZIP FILE
// ============================================
if (file_exists($zipPath)) {
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
    header('Content-Length: ' . filesize($zipPath));
    header('Cache-Control: no-cache, must-revalidate');

    readfile($zipPath);

    // Clean up temp files
    foreach ($copiedFiles as $file) {
        if (file_exists($tempDir . '/' . $file)) {
            unlink($tempDir . '/' . $file);
        }
    }
    if (file_exists($csvPath)) {
        unlink($csvPath);
    }
    if (file_exists($zipPath)) {
        unlink($zipPath);
    }
    rmdir($tempDir);

    exit;
} else {
    setFlash('error', 'Failed to create ZIP file.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
}
?>