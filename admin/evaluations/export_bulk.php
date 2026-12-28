<?php
// admin/evaluations/export_bulk.php - Bulk export evaluations as ZIP

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

// Include configuration and functions
require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/industry_assessment.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

// Get filter parameters
$facultyId = isset($_GET['faculty']) ? (int)$_GET['faculty'] : null;
$academicYear = isset($_GET['academic_year']) ? trim($_GET['academic_year']) : '';
$fromDate = isset($_GET['from_date']) ? trim($_GET['from_date']) : '';
$toDate = isset($_GET['to_date']) ? trim($_GET['to_date']) : '';
$format = isset($_GET['format']) ? trim($_GET['format']) : 'pdf'; // pdf or csv

// Build query conditions
$whereConditions = ["e.status = 'approved'"];
$params = [];

// Faculty filter (for faculty admins)
$facultyFilter = getFacultyScope();
if ($facultyFilter !== null) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyFilter;
} elseif ($facultyId) {
    $whereConditions[] = "s.faculty_id = ?";
    $params[] = $facultyId;
}

if (!empty($academicYear)) {
    $whereConditions[] = "i.academic_year = ?";
    $params[] = $academicYear;
}

if (!empty($fromDate)) {
    $whereConditions[] = "e.approved_at >= ?";
    $params[] = $fromDate . ' 00:00:00';
}

if (!empty($toDate)) {
    $whereConditions[] = "e.approved_at <= ?";
    $params[] = $toDate . ' 23:59:59';
}

$whereClause = "WHERE " . implode(" AND ", $whereConditions);

// Get evaluations
$evaluations = dbFetchAll(
    "SELECT e.*, 
            s.full_name as student_name, 
            s.student_number,
            s.course,
            emp.company_name,
            i.title as internship_title,
            i.academic_year
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     JOIN internships i ON e.internship_id = i.internship_id
     $whereClause
     ORDER BY e.approved_at DESC",
    $params
);

// If no evaluations found
if (empty($evaluations)) {
    setFlash('warning', 'No approved evaluations found matching the criteria.');
    redirect(BASE_URL . '/public/admin/evaluations/list_evaluations.php');
}

// Log the export action
logAction(
    $_SESSION['user_id'],
    'bulk_export',
    'evaluations',
    count($evaluations),
    "Exported " . count($evaluations) . " evaluations in {$format} format"
);

// ============================================
// EXPORT AS CSV
// ============================================
if ($format === 'csv') {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="evaluations_export_' . date('Ymd_His') . '.csv"');
    
    $output = fopen('php://output', 'w');
    
    // Add UTF-8 BOM for Excel compatibility
    fwrite($output, "\xEF\xBB\xBF");
    
    // Headers
    fputcsv($output, [
        'Student Name',
        'Student Number',
        'Course',
        'Company',
        'Internship Title',
        'Academic Year',
        'Performance Score',
        'Communication Score',
        'Initiative Score',
        'Teamwork Score',
        'Professionalism Score',
        'Overall Score',
        'Supervisor Comments',
        'Evaluation Date',
        'Approved Date',
        'Supervisor Name',
        'Supervisor Email'
    ]);
    
    // Data rows
    foreach ($evaluations as $eval) {
        fputcsv($output, [
            $eval['student_name'],
            $eval['student_number'],
            $eval['course'],
            $eval['company_name'],
            $eval['internship_title'],
            $eval['academic_year'],
            $eval['score_performance'],
            $eval['score_communication'],
            $eval['score_initiative'],
            $eval['score_teamwork'],
            $eval['score_professionalism'],
            number_format($eval['overall_score'], 2),
            $eval['comments'],
            $eval['evaluation_date'],
            $eval['approved_at'],
            $eval['supervisor_name'],
            $eval['supervisor_email']
        ]);
    }
    
    fclose($output);
    exit;
}

// ============================================
// EXPORT AS PDF (ZIP)
// ============================================
require_once BASE_PATH . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Create temp directory
$tempDir = BASE_PATH . '/temp/' . uniqid();
if (!file_exists($tempDir)) {
    mkdir($tempDir, 0755, true);
}

// Get site settings
$siteSettings = getSiteSettings();
$siteName = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;
$siteMotto = $siteSettings['site_motto'] ?? DEFAULT_MOTTO;

// Generate PDF for each evaluation
$pdfFiles = [];
$failedCount = 0;

foreach ($evaluations as $index => $evaluation) {
    try {
        // Calculate total score
        $totalScore = $evaluation['score_performance'] + 
                      $evaluation['score_communication'] + 
                      $evaluation['score_initiative'] + 
                      $evaluation['score_teamwork'] + 
                      $evaluation['score_professionalism'];
        
        $overallScore = round($evaluation['overall_score'], 2);
        
        // Get score descriptions
        function getScoreDescription($score) {
            $descriptions = [
                1 => 'Needs Improvement',
                2 => 'Below Average',
                3 => 'Average',
                4 => 'Above Average',
                5 => 'Excellent'
            ];
            return $descriptions[$score] ?? 'N/A';
        }
        
        function getOverallRating($score) {
            if ($score >= 4.5) return 'Outstanding';
            if ($score >= 4.0) return 'Excellent';
            if ($score >= 3.5) return 'Very Good';
            if ($score >= 3.0) return 'Good';
            if ($score >= 2.5) return 'Satisfactory';
            if ($score >= 2.0) return 'Below Average';
            return 'Needs Improvement';
        }
        
        function getGrade($score) {
            if ($score >= 4.5) return 'A';
            if ($score >= 4.0) return 'B+';
            if ($score >= 3.5) return 'B';
            if ($score >= 3.0) return 'C+';
            if ($score >= 2.5) return 'C';
            if ($score >= 2.0) return 'D';
            return 'F';
        }
        
        $rating = getOverallRating($overallScore);
        $grade = getGrade($overallScore);
        $totalScoreMax = 25;
        
        // Get approved by admin
        $admin = dbFetchOne(
            "SELECT email FROM users WHERE user_id = ?",
            [$evaluation['approved_by']]
        );
        $approvedBy = $admin['email'] ?? 'Administrator';
        
        // Build HTML content
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Internship Evaluation Report</title>
            <style>
                body {
                    font-family: "DejaVu Sans", "Helvetica", Arial, sans-serif;
                    font-size: 11px;
                    color: #2F3B52;
                    line-height: 1.6;
                    margin: 0;
                    padding: 30px;
                }
                .watermark {
                    position: fixed;
                    top: 50%;
                    left: 50%;
                    transform: translate(-50%, -50%) rotate(-45deg);
                    font-size: 60px;
                    color: rgba(62, 98, 145, 0.08);
                    font-weight: 700;
                    text-transform: uppercase;
                    letter-spacing: 10px;
                    pointer-events: none;
                    z-index: 0;
                }
                .content { position: relative; z-index: 1; }
                .header {
                    text-align: center;
                    border-bottom: 3px solid #3E6291;
                    padding-bottom: 15px;
                    margin-bottom: 20px;
                }
                .header h1 {
                    font-size: 20px;
                    color: #3E6291;
                    margin: 0;
                    text-transform: uppercase;
                }
                .header .subtitle {
                    font-size: 12px;
                    color: #6B7789;
                }
                .header .document-id {
                    font-size: 10px;
                    color: #6B7789;
                    margin-top: 4px;
                }
                .footer {
                    position: fixed;
                    bottom: 20px;
                    left: 30px;
                    right: 30px;
                    text-align: center;
                    font-size: 9px;
                    color: #6B7789;
                    border-top: 1px solid #E3E9F0;
                    padding-top: 8px;
                }
                .footer .page-number {
                    position: absolute;
                    right: 0;
                    top: 8px;
                }
                .info-grid {
                    width: 100%;
                    border-collapse: collapse;
                    margin-bottom: 16px;
                    font-size: 11px;
                }
                .info-grid td {
                    padding: 4px 8px;
                    border-bottom: 1px solid #E3E9F0;
                }
                .info-grid .label {
                    font-weight: 600;
                    color: #6B7789;
                    width: 130px;
                    background: #F7F9FC;
                }
                .scores-table {
                    width: 100%;
                    border-collapse: collapse;
                    margin: 12px 0 16px 0;
                    font-size: 11px;
                }
                .scores-table th {
                    background: #3E6291;
                    color: white;
                    padding: 6px 10px;
                    text-align: left;
                    font-size: 10px;
                    text-transform: uppercase;
                }
                .scores-table td {
                    padding: 6px 10px;
                    border-bottom: 1px solid #E3E9F0;
                }
                .scores-table tr:nth-child(even) td {
                    background: #F7F9FC;
                }
                .score-bar-container {
                    width: 80px;
                    height: 6px;
                    background: #E3E9F0;
                    border-radius: 3px;
                    overflow: hidden;
                    display: inline-block;
                    vertical-align: middle;
                }
                .score-bar {
                    height: 100%;
                    border-radius: 3px;
                }
                .overall-box {
                    background: #EBF2FA;
                    border: 2px solid #3E6291;
                    border-radius: 6px;
                    padding: 10px 16px;
                    margin: 12px 0 16px 0;
                }
                .overall-box .label {
                    font-weight: 600;
                    color: #6B7789;
                }
                .overall-box .value {
                    font-weight: 700;
                    color: #3E6291;
                }
                .overall-box .score {
                    font-size: 22px;
                }
                .grade-box {
                    background: #3E6291;
                    color: white;
                    padding: 2px 12px;
                    border-radius: 4px;
                    font-size: 16px;
                    font-weight: 700;
                    display: inline-block;
                }
                .comments-box {
                    background: #F7F9FC;
                    border: 1px solid #E3E9F0;
                    border-radius: 6px;
                    padding: 12px 16px;
                    margin: 8px 0 12px 0;
                    min-height: 40px;
                    font-size: 11px;
                    line-height: 1.7;
                }
                .signature-section {
                    margin-top: 20px;
                    border-top: 1px solid #E3E9F0;
                    padding-top: 14px;
                }
                .signature-section .sig-block {
                    display: inline-block;
                    width: 30%;
                    vertical-align: top;
                }
                .signature-line {
                    border-top: 1px solid #2F3B52;
                    width: 160px;
                    margin-top: 4px;
                }
                .stamp {
                    color: #3E6291;
                    font-weight: 700;
                    font-size: 12px;
                    text-transform: uppercase;
                    border: 2px solid #3E6291;
                    padding: 2px 12px;
                    border-radius: 4px;
                    display: inline-block;
                    transform: rotate(-5deg);
                }
                .text-center { text-align: center; }
                .text-right { text-align: right; }
                .text-muted { color: #6B7789; }
                .font-bold { font-weight: 700; }
                .mt-8 { margin-top: 8px; }
                .mb-8 { margin-bottom: 8px; }
            </style>
        </head>
        <body>
            <div class="watermark">OFFICIAL</div>
            <div class="content">
                <div class="header">
                    <h1>' . htmlspecialchars($siteName) . '</h1>
                    <div class="subtitle">Internship Evaluation Report</div>
                    <div class="document-id">Document ID: EVAL-' . str_pad($evaluation['evaluation_id'], 6, '0', STR_PAD_LEFT) . '</div>
                </div>
                
                <table class="info-grid">
                    <tr>
                        <td class="label">Student Name</td>
                        <td>' . htmlspecialchars($evaluation['student_name']) . '</td>
                        <td class="label">Student Number</td>
                        <td>' . htmlspecialchars($evaluation['student_number']) . '</td>
                    </tr>
                    <tr>
                        <td class="label">Course</td>
                        <td>' . htmlspecialchars($evaluation['course']) . '</td>
                        <td class="label">Company</td>
                        <td>' . htmlspecialchars($evaluation['company_name']) . '</td>
                    </tr>
                    <tr>
                        <td class="label">Internship Title</td>
                        <td colspan="3">' . htmlspecialchars($evaluation['internship_title']) . '</td>
                    </tr>
                    <tr>
                        <td class="label">Academic Year</td>
                        <td>' . htmlspecialchars($evaluation['academic_year']) . '</td>
                        <td class="label">Evaluation Date</td>
                        <td>' . formatDate($evaluation['evaluation_date']) . '</td>
                    </tr>
                </table>
                
                <table class="scores-table">
                    <thead>
                        <tr>
                            <th>Criteria</th>
                            <th>Score</th>
                            <th>Rating</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Performance</td>
                            <td>' . $evaluation['score_performance'] . ' / 5</td>
                            <td>
                                <div class="score-bar-container">
                                    <div class="score-bar" style="width: ' . ($evaluation['score_performance'] / 5 * 100) . '%; background: ' . ($evaluation['score_performance'] >= 4 ? '#7FB69E' : ($evaluation['score_performance'] >= 3 ? '#E4B75B' : '#D08770')) . ';"></div>
                                </div>
                                ' . getScoreDescription($evaluation['score_performance']) . '
                            </td>
                        </tr>
                        <tr>
                            <td>Communication</td>
                            <td>' . $evaluation['score_communication'] . ' / 5</td>
                            <td>
                                <div class="score-bar-container">
                                    <div class="score-bar" style="width: ' . ($evaluation['score_communication'] / 5 * 100) . '%; background: ' . ($evaluation['score_communication'] >= 4 ? '#7FB69E' : ($evaluation['score_communication'] >= 3 ? '#E4B75B' : '#D08770')) . ';"></div>
                                </div>
                                ' . getScoreDescription($evaluation['score_communication']) . '
                            </td>
                        </tr>
                        <tr>
                            <td>Initiative</td>
                            <td>' . $evaluation['score_initiative'] . ' / 5</td>
                            <td>
                                <div class="score-bar-container">
                                    <div class="score-bar" style="width: ' . ($evaluation['score_initiative'] / 5 * 100) . '%; background: ' . ($evaluation['score_initiative'] >= 4 ? '#7FB69E' : ($evaluation['score_initiative'] >= 3 ? '#E4B75B' : '#D08770')) . ';"></div>
                                </div>
                                ' . getScoreDescription($evaluation['score_initiative']) . '
                            </td>
                        </tr>
                        <tr>
                            <td>Teamwork</td>
                            <td>' . $evaluation['score_teamwork'] . ' / 5</td>
                            <td>
                                <div class="score-bar-container">
                                    <div class="score-bar" style="width: ' . ($evaluation['score_teamwork'] / 5 * 100) . '%; background: ' . ($evaluation['score_teamwork'] >= 4 ? '#7FB69E' : ($evaluation['score_teamwork'] >= 3 ? '#E4B75B' : '#D08770')) . ';"></div>
                                </div>
                                ' . getScoreDescription($evaluation['score_teamwork']) . '
                            </td>
                        </tr>
                        <tr>
                            <td>Professionalism</td>
                            <td>' . $evaluation['score_professionalism'] . ' / 5</td>
                            <td>
                                <div class="score-bar-container">
                                    <div class="score-bar" style="width: ' . ($evaluation['score_professionalism'] / 5 * 100) . '%; background: ' . ($evaluation['score_professionalism'] >= 4 ? '#7FB69E' : ($evaluation['score_professionalism'] >= 3 ? '#E4B75B' : '#D08770')) . ';"></div>
                                </div>
                                ' . getScoreDescription($evaluation['score_professionalism']) . '
                            </td>
                        </tr>
                    </tbody>
                </table>
                
                <div class="overall-box">
                    <div>
                        <span class="label">Total Score:</span>
                        <span class="value">' . $totalScore . ' / ' . $totalScoreMax . '</span>
                        <span style="margin-left: 20px;" class="label">Overall:</span>
                        <span class="value score">' . number_format($overallScore, 2) . ' / 5.00</span>
                        <span style="margin-left: 20px;" class="label">Grade:</span>
                        <span class="grade-box">' . $grade . '</span>
                    </div>
                    <div class="mt-8">
                        <span class="label">Rating:</span>
                        <span class="value" style="font-size: 16px;">' . $rating . '</span>
                    </div>
                </div>
                
                <div class="font-bold">Supervisor Comments</div>
                <div class="comments-box">
                    ' . nl2br(htmlspecialchars($evaluation['comments'])) . '
                </div>
                
                <div class="signature-section">
                    <div class="sig-block">
                        <div class="font-bold">Approved By</div>
                        <div class="signature-line"></div>
                        <div class="text-muted">' . htmlspecialchars($approvedBy) . '</div>
                        <div class="text-muted" style="font-size: 9px;">' . formatDate($evaluation['approved_at'], 'd F Y') . '</div>
                    </div>
                    <div class="sig-block">
                        <div class="font-bold">Supervisor</div>
                        <div class="signature-line"></div>
                        <div class="text-muted">' . htmlspecialchars($evaluation['supervisor_name']) . '</div>
                        <div class="text-muted" style="font-size: 9px;">' . htmlspecialchars($evaluation['company_name']) . '</div>
                    </div>
                    <div class="sig-block" style="text-align: right;">
                        <div class="stamp">OFFICIAL COPY</div>
                    </div>
                </div>
                
                <div class="footer">
                    <span>This document is confidential and property of ' . htmlspecialchars($siteName) . '</span>
                    <span class="page-number">Page 1 of 1</span>
                </div>
            </div>
        </body>
        </html>';

        $formRevision = evaluationFormGetById('employer', $evaluation['form_template_id'] ?? null);
        $hasDynamicIndustryScores = !empty($evaluation['assessment_responses_json']);
        $industryScores = $hasDynamicIndustryScores
            ? evaluationFormDecodeScores($evaluation['assessment_responses_json'], $formRevision['template'])
            : decodeIndustryAssessment($evaluation['assessment_scores'] ?? null);
        if ($industryScores !== null) {
            $industryTotal = isset($evaluation['assessment_total_score']) && $evaluation['assessment_total_score'] !== null
                ? (float)$evaluation['assessment_total_score']
                : industryAssessmentTotal($industryScores);
            $assessmentRows = '';
            foreach ($formRevision['template']['criteria'] as $criterion) {
                $score = $industryScores[$criterion['id']] ?? null;
                $maximum = $hasDynamicIndustryScores ? (float)$criterion['max_marks'] : 4;
                $description = $criterion['description'] !== ''
                    ? '<br><small>' . htmlspecialchars($criterion['description']) . '</small>'
                    : '';
                $assessmentRows .= '<tr><th>' . htmlspecialchars($criterion['label']) . $description . '</th><td>'
                    . htmlspecialchars((string)$maximum) . '</td><td>'
                    . ($score === null ? 'Not tested' : htmlspecialchars((string)$score)) . '</td></tr>';
            }
            $assessmentSection = '<table class="scores-table"><thead><tr><th>Section</th><th>Maximum marks</th><th>Score</th></tr></thead>'
                . '<tbody>' . $assessmentRows . '</tbody><tfoot><tr><th colspan="2">Total Score</th><th>'
                . number_format((float)$industryTotal, 2) . ' / 40</th></tr></tfoot></table>'
                . '<div class="font-bold">Supervisor Sign &amp; Stamp</div><div class="comments-box">'
                . htmlspecialchars($evaluation['supervisor_signature'] ?? '') . '</div>';
            $sectionStart = strpos($html, '<table class="scores-table">');
            $sectionEnd = $sectionStart === false ? false : strpos($html, '<div class="signature-section">', $sectionStart);
            if ($sectionStart === false || $sectionEnd === false) {
                throw new RuntimeException('Could not prepare the industry assessment PDF section.');
            }
            $html = substr($html, 0, $sectionStart) . $assessmentSection . substr($html, $sectionEnd);
        }
        
        // Generate PDF
        $options = new Options();
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        
        // Save PDF
        $filename = 'Evaluation_' . $evaluation['student_number'] . '_' . date('Ymd') . '.pdf';
        $filePath = $tempDir . '/' . $filename;
        file_put_contents($filePath, $dompdf->output());
        
        $pdfFiles[] = $filePath;
        
    } catch (Exception $e) {
        error_log('PDF Generation Error: ' . $e->getMessage());
        $failedCount++;
    }
}

// ============================================
// CREATE ZIP FILE
// ============================================
$zipFilename = 'evaluations_export_' . date('Ymd_His') . '.zip';
$zipPath = $tempDir . '/' . $zipFilename;

$zip = new ZipArchive();
if ($zip->open($zipPath, ZipArchive::CREATE) === true) {
    // Add all PDF files
    foreach ($pdfFiles as $file) {
        $zip->addFile($file, basename($file));
    }
    
    // Add summary CSV file
    $csvPath = $tempDir . '/summary.csv';
    $csvHandle = fopen($csvPath, 'w');
    fwrite($csvHandle, "\xEF\xBB\xBF");
    fputcsv($csvHandle, [
        'Student Name',
        'Student Number',
        'Course',
        'Company',
        'Internship Title',
        'Academic Year',
        'Overall Score',
        'Grade',
        'Evaluation Date',
        'Approved Date'
    ]);
    foreach ($evaluations as $eval) {
        fputcsv($csvHandle, [
            $eval['student_name'],
            $eval['student_number'],
            $eval['course'],
            $eval['company_name'],
            $eval['internship_title'],
            $eval['academic_year'],
            number_format($eval['overall_score'], 2),
            getGrade(round($eval['overall_score'], 2)),
            $eval['evaluation_date'],
            $eval['approved_at']
        ]);
    }
    fclose($csvHandle);
    $zip->addFile($csvPath, 'summary.csv');
    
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
    foreach ($pdfFiles as $file) {
        if (file_exists($file)) {
            unlink($file);
        }
    }
    if (file_exists($csvPath)) {
        unlink($csvPath);
    }
    unlink($zipPath);
    rmdir($tempDir);
    
    exit;
} else {
    setFlash('error', 'Failed to create ZIP file.');
    redirect(BASE_URL . '/public/admin/evaluations/list_evaluations.php');
}
?>