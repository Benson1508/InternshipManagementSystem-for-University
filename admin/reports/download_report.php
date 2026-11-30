<?php
// admin/reports/download_report.php - Download internship report with cover page
// Scoped: a faculty admin can only download reports from students in
// their own faculty.

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/audit_log.php';
require_once dirname(__DIR__, 2) . '/includes/weekly_logbook.php';

$facultyScope = getFacultyScope();

$reportId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($reportId <= 0) {
    setFlash('error', 'Invalid report ID.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

// Fetch report — include s.faculty_id for the scope guard.
// LEFT JOINs so the page still works if related rows are missing.
$report = dbFetchOne(
    "SELECT r.*,
            s.full_name as student_name,
            s.student_number,
            s.registration_number,
            s.course,
            s.faculty_id,
            s.email as student_email,
            f.faculty_name,
            i.internship_id,
            i.title as internship_title,
            i.start_date,
            i.end_date,
            i.supervisor_name,
            i.supervisor_email,
            e.company_name,
            e.contact_name as employer_contact
     FROM internship_reports r
     LEFT JOIN students   s ON r.student_id    = s.student_id
     LEFT JOIN faculties  f ON s.faculty_id    = f.faculty_id
     LEFT JOIN internships i ON r.internship_id = i.internship_id
     LEFT JOIN employers  e ON i.employer_id   = e.employer_id
     WHERE r.report_id = ?",
    [$reportId]
);

if (!$report) {
    setFlash('error', 'Report not found.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

if ($facultyScope !== null
    && (empty($report['faculty_id']) || (int)$report['faculty_id'] !== (int)$facultyScope)) {
    setFlash('error', 'You do not have permission to download that report.');
    redirect(BASE_URL . '/admin/reports/list_reports.php');
    exit;
}

if (isWeeklyLogbookReport($report)) {
    $logbook = readWeeklyLogbookData($report);
    if (!$logbook) {
        setFlash('error', 'Weekly logbook file not found or could not be read.');
        redirect(BASE_URL . '/admin/reports/view_report.php?id=' . $reportId);
        exit;
    }

    logAction(
        $_SESSION['user_id'],
        'downloaded_weekly_logbook',
        'report',
        $reportId,
        "Downloaded weekly logbook for student: {$report['student_name']}"
    );
    $week = max(1, (int)($logbook['week_number'] ?? 1));
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="weekly-logbook-week-' . $week . '.html"');
    echo weeklyLogbookDocumentHtml($report, $logbook);
    exit;
}

if (empty($report['file_path'])) {
    setFlash('error', 'No file attached to this report.');
    redirect(BASE_URL . '/admin/reports/view_report.php?id=' . $reportId);
    exit;
}

$filePath = REPORT_UPLOAD_PATH . '/' . $report['file_path'];
if (!file_exists($filePath)) {
    setFlash('error', 'Report file not found on the server.');
    redirect(BASE_URL . '/admin/reports/view_report.php?id=' . $reportId);
    exit;
}

logAction(
    $_SESSION['user_id'],
    'downloaded_report',
    'report',
    $reportId,
    "Downloaded report for student: {$report['student_name']} - {$report['internship_title']}"
);

// ============================================
// GENERATE COVER PAGE AND MERGE PDF
// ============================================
$autoload = BASE_PATH . '/vendor/autoload.php';
if (!file_exists($autoload)) {
    setFlash('error', 'PDF library not installed. Run: composer require dompdf/dompdf setasign/fpdi');
    redirect(BASE_URL . '/admin/reports/view_report.php?id=' . $reportId);
    exit;
}
require_once $autoload;

use Dompdf\Dompdf;
use Dompdf\Options;
use setasign\Fpdi\Fpdi;

$fileExtension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
$isPdf = ($fileExtension === 'pdf');

$siteSettings = getSiteSettings();
$siteName  = $siteSettings['site_name']  ?? DEFAULT_SITE_NAME;
$siteMotto = $siteSettings['site_motto'] ?? DEFAULT_MOTTO;

// Safe-accessor for the cover template
$safe = function ($v, $default = '—') {
    $v = is_string($v) ? trim($v) : $v;
    return ($v === null || $v === '') ? $default : $v;
};

$coverHtml = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Internship Report</title>
    <style>
        body { font-family: "DejaVu Sans", "Helvetica", Arial, sans-serif; margin: 0; padding: 0; background: white; }
        .cover-page { height: 100vh; display: flex; flex-direction: column; justify-content: center; align-items: center; text-align: center; padding: 40px; }
        .header { border-bottom: 3px solid #3E6291; padding-bottom: 20px; margin-bottom: 30px; }
        .header h1 { font-size: 28px; color: #3E6291; margin: 0; text-transform: uppercase; letter-spacing: 2px; }
        .header .subtitle { font-size: 16px; color: #6B7789; margin-top: 4px; }
        .header .motto { font-size: 12px; color: #6B7789; font-style: italic; }
        .title-section { margin: 30px 0; }
        .title-section h2 { font-size: 24px; color: #2F3B52; margin: 0 0 10px 0; }
        .title-section .report-title { font-size: 20px; color: #3E6291; font-weight: 600; }
        .info-section { margin: 30px 0; width: 100%; max-width: 500px; }
        .info-section .row { display: flex; padding: 8px 0; border-bottom: 1px solid #E3E9F0; }
        .info-section .label { font-weight: 600; color: #6B7789; width: 120px; text-align: left; }
        .info-section .value { color: #2F3B52; text-align: left; flex: 1; }
        .footer { position: fixed; bottom: 30px; left: 40px; right: 40px; text-align: center; font-size: 10px; color: #6B7789; border-top: 1px solid #E3E9F0; padding-top: 12px; }
        .watermark { position: fixed; bottom: 100px; left: 50%; transform: translateX(-50%); font-size: 60px; color: rgba(62, 98, 145, 0.05); font-weight: 700; text-transform: uppercase; letter-spacing: 10px; pointer-events: none; z-index: 0; }
        .stamp { color: #3E6291; font-weight: 700; font-size: 14px; text-transform: uppercase; letter-spacing: 1px; border: 2px solid #3E6291; padding: 4px 16px; border-radius: 4px; display: inline-block; transform: rotate(-5deg); opacity: 0.8; margin-top: 20px; }
    </style>
</head>
<body>
    <div class="watermark">OFFICIAL</div>
    <div class="cover-page">
        <div class="header">
            <h1>' . htmlspecialchars($siteName) . '</h1>
            <div class="subtitle">Internship Report</div>
            ' . ($siteMotto ? '<div class="motto">' . htmlspecialchars($siteMotto) . '</div>' : '') . '
        </div>
        <div class="title-section">
            <h2>Internship Report</h2>
            <div class="report-title">' . htmlspecialchars($safe($report['internship_title'] ?? null, 'Internship')) . '</div>
        </div>
        <div class="info-section">
            <div class="row"><span class="label">Student Name</span><span class="value">' . htmlspecialchars($safe($report['student_name'] ?? null)) . '</span></div>
            <div class="row"><span class="label">Student Number</span><span class="value">' . htmlspecialchars($safe($report['student_number'] ?? null)) . '</span></div>
            <div class="row"><span class="label">Course</span><span class="value">' . htmlspecialchars($safe($report['course'] ?? null)) . '</span></div>
            <div class="row"><span class="label">Faculty</span><span class="value">' . htmlspecialchars($safe($report['faculty_name'] ?? null)) . '</span></div>
            <div class="row"><span class="label">Company</span><span class="value">' . htmlspecialchars($safe($report['company_name'] ?? null)) . '</span></div>
            <div class="row"><span class="label">Supervisor</span><span class="value">' . htmlspecialchars($safe($report['supervisor_name'] ?? null)) . '</span></div>
            <div class="row"><span class="label">Report Title</span><span class="value">' . htmlspecialchars($safe($report['title'] ?? null, 'Untitled report')) . '</span></div>
            <div class="row"><span class="label">Submission Date</span><span class="value">' . htmlspecialchars(!empty($report['submission_date']) ? formatDate($report['submission_date'], 'd F Y') : '—') . '</span></div>
        </div>
        <div class="stamp">OFFICIAL COPY</div>
        <div class="footer">This document is the property of ' . htmlspecialchars($siteName) . ' and is confidential.</div>
    </div>
</body>
</html>';

$coverOptions = new Options();
$coverOptions->set('defaultFont', 'DejaVu Sans');
$coverOptions->set('isHtml5ParserEnabled', true);
$coverOptions->set('isRemoteEnabled', true);

$coverDompdf = new Dompdf($coverOptions);
$coverDompdf->loadHtml($coverHtml);
$coverDompdf->setPaper('A4', 'portrait');
$coverDompdf->render();
$coverPdf = $coverDompdf->output();

$tempDir = BASE_PATH . '/temp/' . uniqid();
if (!file_exists($tempDir)) {
    mkdir($tempDir, 0755, true);
}

$coverPath = $tempDir . '/cover.pdf';
file_put_contents($coverPath, $coverPdf);

$finalFilename = 'Report_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$report['student_number']) . '_' . date('Ymd') . '.pdf';
$finalPath     = $tempDir . '/' . $finalFilename;

if ($isPdf) {
    try {
        $pdf = new Fpdi();

        $pageCount = $pdf->setSourceFile($coverPath);
        for ($i = 1; $i <= $pageCount; $i++) {
            $pdf->AddPage();
            $tplIdx = $pdf->importPage($i);
            $pdf->useTemplate($tplIdx);
        }

        $pageCount = $pdf->setSourceFile($filePath);
        for ($i = 1; $i <= $pageCount; $i++) {
            $pdf->AddPage();
            $tplIdx = $pdf->importPage($i);
            $pdf->useTemplate($tplIdx);
        }

        $pdf->Output($finalPath, 'F');
        $outputPath = $finalPath;

    } catch (Throwable $e) {
        error_log('PDF Merge Error: ' . $e->getMessage());
        @unlink($coverPath);
        @unlink($finalPath);

        // Fall back: serve the cover page alone (with a notice on screen we can't show).
        $fallbackName = 'Report_Cover_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$report['student_number']) . '_' . date('Ymd') . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fallbackName . '"');
        header('Content-Length: ' . strlen($coverPdf));
        header('Cache-Control: no-cache, must-revalidate');
        echo $coverPdf;
        @rmdir($tempDir);
        exit;
    }
} else {
    // Non-PDF: serve the original file as-is
    $outputPath    = $filePath;
    $finalFilename = 'Report_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string)$report['student_number']) . '_' . date('Ymd') . '.' . $fileExtension;

    @unlink($coverPath);
    @rmdir($tempDir);

    $mime = function_exists('mime_content_type') ? @mime_content_type($outputPath) : false;
    if (!$mime) $mime = 'application/octet-stream';

    // Clear any earlier output buffers to avoid corrupting the download
    if (ob_get_level()) {
        while (ob_get_level() > 0) { ob_end_clean(); }
    }

    header('Content-Type: ' . $mime);
    header('Content-Disposition: attachment; filename="' . $finalFilename . '"');
    header('Content-Length: ' . filesize($outputPath));
    header('Cache-Control: no-cache, must-revalidate');
    readfile($outputPath);
    exit;
}

// Serve merged PDF
if (ob_get_level()) {
    while (ob_get_level() > 0) { ob_end_clean(); }
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $finalFilename . '"');
header('Content-Length: ' . filesize($outputPath));
header('Cache-Control: no-cache, must-revalidate');
readfile($outputPath);

@unlink($coverPath);
@unlink($outputPath);
@rmdir($tempDir);
exit;