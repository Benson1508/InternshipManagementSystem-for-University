<?php
// admin/evaluations/download_evaluation_pdf.php - Download evaluation as PDF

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

$facultyScope = getFacultyScope();

// Get evaluation ID from URL
$evaluationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($evaluationId <= 0) {
    setFlash('error', 'Invalid evaluation ID.');
    redirect(BASE_URL . '/public/admin/evaluations/list_evaluations.php');
}

// Get evaluation details with related data
$evaluation = dbFetchOne(
    "SELECT e.*, 
            s.full_name as student_name, 
            s.student_number,
            s.course,
            s.faculty_id,
            s.email as student_email,
            s.phone as student_phone,
            emp.company_name,
            emp.contact_name as employer_contact,
            emp.contact_email as employer_email,
            emp.contact_phone as employer_phone,
            i.title as internship_title,
            i.start_date,
            i.end_date,
            i.location,
            i.supervisor_name,
            i.supervisor_email
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     JOIN internships i ON e.internship_id = i.internship_id
     WHERE e.evaluation_id = ?",
    [$evaluationId]
);

if (!$evaluation) {
    setFlash('error', 'Evaluation not found.');
    redirect(BASE_URL . '/public/admin/evaluations/list_evaluations.php');
}

if ($facultyScope !== null && (int)$evaluation['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to download that evaluation.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

// Check if evaluation is approved
if ($evaluation['status'] !== 'approved') {
    setFlash('warning', 'Only approved evaluations can be downloaded.');
    redirect(BASE_URL . '/public/admin/evaluations/view_evaluation.php?id=' . $evaluationId);
}

// Get site settings
$siteSettings = getSiteSettings();
$siteName = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;
$siteMotto = $siteSettings['site_motto'] ?? DEFAULT_MOTTO;

// ============================================
// GENERATE PDF
// ============================================

// Load Dompdf via Composer
require_once BASE_PATH . '/vendor/autoload.php';

use Dompdf\Dompdf;
use Dompdf\Options;

// Calculate total score
$totalScore = $evaluation['score_performance'] + 
              $evaluation['score_communication'] + 
              $evaluation['score_initiative'] + 
              $evaluation['score_teamwork'] + 
              $evaluation['score_professionalism'];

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

// Get overall rating
function getOverallRating($score) {
    if ($score >= 4.5) return 'Outstanding';
    if ($score >= 4.0) return 'Excellent';
    if ($score >= 3.5) return 'Very Good';
    if ($score >= 3.0) return 'Good';
    if ($score >= 2.5) return 'Satisfactory';
    if ($score >= 2.0) return 'Below Average';
    return 'Needs Improvement';
}

// Get grade
function getGrade($score) {
    if ($score >= 4.5) return 'A';
    if ($score >= 4.0) return 'B+';
    if ($score >= 3.5) return 'B';
    if ($score >= 3.0) return 'C+';
    if ($score >= 2.5) return 'C';
    if ($score >= 2.0) return 'D';
    return 'F';
}

$overallScore = round($evaluation['overall_score'], 2);
$rating = getOverallRating($overallScore);
$grade = getGrade($overallScore);
$totalScoreMax = 25;

// Get approved by admin
$admin = dbFetchOne(
    "SELECT email FROM users WHERE user_id = ?",
    [$evaluation['approved_by']]
);
$approvedBy = $admin['email'] ?? 'Administrator';
$formRevision = evaluationFormGetById('employer', $evaluation['form_template_id'] ?? null);
$hasDynamicIndustryScores = !empty($evaluation['assessment_responses_json']);
$industryScores = $hasDynamicIndustryScores
    ? evaluationFormDecodeScores($evaluation['assessment_responses_json'], $formRevision['template'])
    : decodeIndustryAssessment($evaluation['assessment_scores'] ?? null);
$industryTotal = isset($evaluation['assessment_total_score']) && $evaluation['assessment_total_score'] !== null
    ? (float)$evaluation['assessment_total_score']
    : ($industryScores !== null ? industryAssessmentTotal($industryScores) : null);

// ============================================
// HTML CONTENT FOR PDF
// ============================================

if ($industryScores !== null) {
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
    $html = '<!DOCTYPE html>
    <html><head><meta charset="UTF-8"><title>Industry Supervisor Assessment</title>
    <style>
        body{font-family:"DejaVu Sans",Arial,sans-serif;color:#2F3B52;font-size:12px;line-height:1.5;padding:32px}
        h1{text-align:center;color:#3E6291;font-size:22px;margin-bottom:4px}
        .subtitle{text-align:center;margin-bottom:24px;color:#5e6c80}
        .details,.scores{width:100%;border-collapse:collapse;margin-bottom:22px}
        .details td,.scores th,.scores td{border:1px solid #cbd3df;padding:9px}
        .label,.scores thead th{background:#eef2f7;font-weight:bold}
        .scores th{text-align:left}.total{text-align:right;font-weight:bold;font-size:14px}
        .signature{margin-top:34px;width:50%;border-top:1px solid #2F3B52;padding-top:8px}
    </style></head><body>
    <h1>' . htmlspecialchars($siteName) . '</h1>
    <div class="subtitle">' . htmlspecialchars($formRevision['template']['title']) . '</div>
    <p>' . htmlspecialchars($formRevision['template']['instructions']) . '</p>
    <table class="details">
        <tr><td class="label">Student Name</td><td>' . htmlspecialchars($evaluation['student_name']) . '</td><td class="label">Date</td><td>' . formatDate($evaluation['evaluation_date']) . '</td></tr>
        <tr><td class="label">Company</td><td colspan="3">' . htmlspecialchars($evaluation['company_name']) . '</td></tr>
    </table>
    <table class="scores">
        <thead><tr><th>Section</th><th>Maximum marks</th><th>Score</th></tr></thead>
        <tbody>' . $assessmentRows . '</tbody>
        <tfoot><tr><th class="total" colspan="3">Total Score: ' . number_format((float)$industryTotal, 2) . ' / 40</th></tr></tfoot>
    </table>
    <div class="signature">Supervisor: ' . htmlspecialchars($evaluation['supervisor_name']) . '<br>Sign &amp; Stamp: ' . htmlspecialchars($evaluation['supervisor_signature'] ?? '') . '</div>
    </body></html>';
} else {
$html = '
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title>Internship Evaluation Report</title>
    <style>
        body {
            font-family: "DejaVu Sans", "Helvetica", Arial, sans-serif;
            font-size: 12px;
            color: #2F3B52;
            line-height: 1.6;
            margin: 0;
            padding: 40px;
        }
        
        /* Watermark */
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) rotate(-45deg);
            font-size: 72px;
            color: rgba(62, 98, 145, 0.08);
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 10px;
            pointer-events: none;
            z-index: 0;
        }
        
        .content {
            position: relative;
            z-index: 1;
        }
        
        /* Header */
        .header {
            text-align: center;
            border-bottom: 3px solid #3E6291;
            padding-bottom: 20px;
            margin-bottom: 30px;
        }
        
        .header h1 {
            font-size: 24px;
            color: #3E6291;
            margin: 0;
            text-transform: uppercase;
            letter-spacing: 2px;
        }
        
        .header .subtitle {
            font-size: 14px;
            color: #6B7789;
            margin-top: 4px;
        }
        
        .header .motto {
            font-size: 11px;
            color: #6B7789;
            margin-top: 2px;
            font-style: italic;
        }
        
        .header .document-id {
            font-size: 11px;
            color: #6B7789;
            margin-top: 8px;
            padding: 4px 12px;
            background: #F7F9FC;
            border-radius: 4px;
            display: inline-block;
        }
        
        /* Footer */
        .footer {
            position: fixed;
            bottom: 30px;
            left: 40px;
            right: 40px;
            text-align: center;
            font-size: 10px;
            color: #6B7789;
            border-top: 1px solid #E3E9F0;
            padding-top: 12px;
        }
        
        .footer .page-number {
            position: absolute;
            right: 0;
            top: 12px;
        }
        
        /* Info Grid */
        .info-grid {
            display: table;
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 24px;
        }
        
        .info-grid .row {
            display: table-row;
        }
        
        .info-grid .cell {
            display: table-cell;
            padding: 6px 10px;
            border-bottom: 1px solid #E3E9F0;
            vertical-align: top;
        }
        
        .info-grid .label {
            font-weight: 600;
            color: #6B7789;
            width: 150px;
            background: #F7F9FC;
        }
        
        .info-grid .value {
            color: #2F3B52;
        }
        
        /* Scores Table */
        .scores-table {
            width: 100%;
            border-collapse: collapse;
            margin: 16px 0 24px 0;
        }
        
        .scores-table th {
            background: #3E6291;
            color: white;
            padding: 10px 14px;
            text-align: left;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .scores-table td {
            padding: 10px 14px;
            border-bottom: 1px solid #E3E9F0;
        }
        
        .scores-table tr:nth-child(even) td {
            background: #F7F9FC;
        }
        
        .scores-table .score-bar-container {
            width: 120px;
            height: 8px;
            background: #E3E9F0;
            border-radius: 4px;
            overflow: hidden;
            display: inline-block;
            vertical-align: middle;
        }
        
        .scores-table .score-bar {
            height: 100%;
            border-radius: 4px;
            transition: width 0.3s ease;
        }
        
        .scores-table .score-value {
            font-weight: 700;
            text-align: center;
            min-width: 50px;
        }
        
        /* Overall Score Box */
        .overall-box {
            background: #EBF2FA;
            border: 2px solid #3E6291;
            border-radius: 8px;
            padding: 16px 24px;
            margin: 16px 0 24px 0;
            display: table;
            width: 100%;
        }
        
        .overall-box .row {
            display: table-row;
        }
        
        .overall-box .cell {
            display: table-cell;
            padding: 4px 12px;
            vertical-align: middle;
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
            font-size: 28px;
        }
        
        .overall-box .rating {
            font-size: 18px;
        }
        
        .overall-box .grade-box {
            background: #3E6291;
            color: white;
            padding: 4px 16px;
            border-radius: 4px;
            font-size: 20px;
            font-weight: 700;
            text-align: center;
            display: inline-block;
            min-width: 40px;
        }
        
        /* Comments */
        .comments-box {
            background: #F7F9FC;
            border: 1px solid #E3E9F0;
            border-radius: 8px;
            padding: 16px 20px;
            margin: 12px 0 16px 0;
            min-height: 60px;
            font-size: 13px;
            line-height: 1.7;
        }
        
        /* Signature */
        .signature-section {
            display: table;
            width: 100%;
            margin-top: 30px;
            border-top: 1px solid #E3E9F0;
            padding-top: 20px;
        }
        
        .signature-section .row {
            display: table-row;
        }
        
        .signature-section .cell {
            display: table-cell;
            padding: 4px 12px;
            vertical-align: top;
        }
        
        .signature-line {
            border-top: 1px solid #2F3B52;
            width: 200px;
            margin-top: 4px;
        }
        
        .stamp {
            color: #3E6291;
            font-weight: 700;
            font-size: 14px;
            text-transform: uppercase;
            letter-spacing: 1px;
            border: 2px solid #3E6291;
            padding: 4px 16px;
            border-radius: 4px;
            display: inline-block;
            transform: rotate(-5deg);
            opacity: 0.8;
        }
        
        /* Utility */
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-muted { color: #6B7789; }
        .font-bold { font-weight: 700; }
        .mt-16 { margin-top: 16px; }
        .mb-16 { margin-bottom: 16px; }
    </style>
</head>
<body>
    <!-- Watermark -->
    <div class="watermark">OFFICIAL</div>
    
    <div class="content">
        <!-- Header -->
        <div class="header">
            <h1>' . htmlspecialchars($siteName) . '</h1>
            <div class="subtitle">Internship Evaluation Report</div>
            ' . ($siteMotto ? '<div class="motto">' . htmlspecialchars($siteMotto) . '</div>' : '') . '
            <div class="document-id">Document ID: EVAL-' . str_pad($evaluationId, 6, '0', STR_PAD_LEFT) . ' | Generated: ' . date('d M Y H:i') . '</div>
        </div>
        
        <!-- Student & Internship Info -->
        <table class="info-grid">
            <tr class="row">
                <td class="cell label">Student Name</td>
                <td class="cell value">' . htmlspecialchars($evaluation['student_name']) . '</td>
                <td class="cell label">Student Number</td>
                <td class="cell value">' . htmlspecialchars($evaluation['student_number']) . '</td>
            </tr>
            <tr class="row">
                <td class="cell label">Course</td>
                <td class="cell value">' . htmlspecialchars($evaluation['course']) . '</td>
                <td class="cell label">Student Email</td>
                <td class="cell value">' . htmlspecialchars($evaluation['student_email']) . '</td>
            </tr>
            <tr class="row">
                <td class="cell label">Internship Title</td>
                <td class="cell value" colspan="3">' . htmlspecialchars($evaluation['internship_title']) . '</td>
            </tr>
            <tr class="row">
                <td class="cell label">Company</td>
                <td class="cell value">' . htmlspecialchars($evaluation['company_name']) . '</td>
                <td class="cell label">Location</td>
                <td class="cell value">' . htmlspecialchars($evaluation['location']) . '</td>
            </tr>
            <tr class="row">
                <td class="cell label">Supervisor</td>
                <td class="cell value">' . htmlspecialchars($evaluation['supervisor_name']) . '</td>
                <td class="cell label">Supervisor Email</td>
                <td class="cell value">' . htmlspecialchars($evaluation['supervisor_email']) . '</td>
            </tr>
            <tr class="row">
                <td class="cell label">Internship Period</td>
                <td class="cell value" colspan="3">' . formatDate($evaluation['start_date']) . ' to ' . formatDate($evaluation['end_date']) . '</td>
            </tr>
            <tr class="row">
                <td class="cell label">Evaluation Date</td>
                <td class="cell value" colspan="3">' . formatDate($evaluation['evaluation_date']) . '</td>
            </tr>
        </table>
        
        <!-- Scores -->
        <h3 style="color: #3E6291; margin: 20px 0 12px 0;">Evaluation Scores</h3>
        
        <table class="scores-table">
            <thead>
                <tr>
                    <th style="width: 30%;">Criteria</th>
                    <th style="width: 30%;">Score</th>
                    <th style="width: 40%;">Rating</th>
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
        
        <!-- Overall Score -->
        <div class="overall-box">
            <div class="row">
                <div class="cell label">Total Score</div>
                <td class="cell value">' . $totalScore . ' / ' . $totalScoreMax . '</td>
                <td class="cell label">Overall Average</td>
                <td class="cell value score">' . number_format($overallScore, 2) . ' / 5.00</td>
                <td class="cell label">Grade</td>
                <td class="cell value"><span class="grade-box">' . $grade . '</span></td>
            </div>
            <div class="row">
                <td class="cell label">Rating</td>
                <td class="cell value rating" colspan="5">' . $rating . '</td>
            </div>
        </div>
        
        <!-- Comments -->
        <h3 style="color: #3E6291; margin: 20px 0 8px 0;">Supervisor Comments</h3>
        <div class="comments-box">
            ' . nl2br(htmlspecialchars($evaluation['comments'])) . '
        </div>
        
        <!-- Signature -->
        <div class="signature-section">
            <div class="row">
                <div class="cell" style="width: 33%;">
                    <div class="font-bold">Approved By</div>
                    <div class="signature-line" style="width: 80%;"></div>
                    <div class="text-muted">' . htmlspecialchars($approvedBy) . '</div>
                    <div class="text-muted" style="font-size: 11px;">' . formatDate($evaluation['approved_at'], 'd F Y') . '</div>
                </div>
                <div class="cell" style="width: 33%;">
                    <div class="font-bold">Supervisor</div>
                    <div class="signature-line" style="width: 80%;"></div>
                    <div class="text-muted">' . htmlspecialchars($evaluation['supervisor_name']) . '</div>
                    <div class="text-muted" style="font-size: 11px;">' . htmlspecialchars($evaluation['company_name']) . '</div>
                </div>
                <div class="cell" style="width: 33%; text-align: right;">
                    <div class="stamp">OFFICIAL COPY</div>
                    <div class="text-muted" style="font-size: 10px; margin-top: 8px;">This is an official university-issued document</div>
                </div>
            </div>
        </div>
        
        <!-- Footer -->
        <div class="footer">
            <span>This document is the property of ' . htmlspecialchars($siteName) . ' and is confidential.</span>
            <span class="page-number">Page 1 of 1</span>
        </div>
    </div>
</body>
</html>';
}

// ============================================
// GENERATE AND OUTPUT PDF
// ============================================

try {
    // Configure Dompdf
    $options = new Options();
    $options->set('defaultFont', 'DejaVu Sans');
    $options->set('isHtml5ParserEnabled', true);
    $options->set('isRemoteEnabled', true);
    
    $dompdf = new Dompdf($options);
    $dompdf->loadHtml($html);
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->render();
    
    // Output PDF
    $filename = 'Evaluation_' . $evaluation['student_number'] . '_' . date('Ymd') . '.pdf';
    
    // Save to server (optional - for future reference)
    $pdfPath = EVALUATION_UPLOAD_PATH . '/' . $filename;
    file_put_contents($pdfPath, $dompdf->output());
    
    // Update evaluation with PDF path
    dbUpdate(
        'evaluations',
        ['pdf_path' => $filename],
        'evaluation_id = ?',
        [$evaluationId]
    );
    
    // Output to browser
    $dompdf->stream($filename, ['Attachment' => true]);
    exit;
    
} catch (Exception $e) {
    error_log('PDF Generation Error: ' . $e->getMessage());
    setFlash('error', 'Failed to generate PDF: ' . $e->getMessage());
    redirect(BASE_URL . '/public/admin/evaluations/view_evaluation.php?id=' . $evaluationId);
}
?>