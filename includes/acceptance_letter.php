<?php
// includes/acceptance_letter.php
// Generates a formatted PDF acceptance letter for an approved application.
// Called when an employer approves an application.

if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// ============================================
// Where acceptance letters are stored
// ============================================
if (!defined('APPLICATION_UPLOAD_PATH')) {
    define('APPLICATION_UPLOAD_PATH', PUBLIC_PATH . '/uploads/applications');
}
if (!defined('APPLICATION_UPLOAD_URL')) {
    define('APPLICATION_UPLOAD_URL', PUBLIC_URL . '/uploads/applications');
}

// ============================================
// MAIN FUNCTION
// Returns:
//   [ 'success' => true,  'path' => '17/acceptance_letter.pdf',
//     'url' => 'http://.../17/acceptance_letter.pdf', 'message' => '...' ]
//   [ 'success' => false, 'message' => '...' ]
// ============================================
if (!function_exists('generateAcceptanceLetter')) {
    function generateAcceptanceLetter($applicationId) {
        $applicationId = (int)$applicationId;

        if ($applicationId <= 0) {
            return ['success' => false, 'message' => 'Invalid application ID.'];
        }

        // ----------------------------------------------------------
        // 1. Load everything the letter needs
        // ----------------------------------------------------------
        $app = dbFetchOne(
            "SELECT a.application_id, a.status, a.submitted_at, a.reviewed_at,
                    s.student_id, s.full_name, s.student_number, s.registration_number,
                    s.course, s.email AS student_email, s.phone AS student_phone,
                    f.faculty_name,
                    o.opportunity_id, o.title AS position_title, o.description AS position_description,
                    o.academic_year, o.start_date, o.end_date, o.location,
                    o.supervisor_name, o.supervisor_email,
                    e.employer_id, e.company_name, e.industry, e.contact_name,
                    e.contact_email, e.contact_phone, e.address AS company_address,
                    e.website
             FROM applications a
             JOIN students s                 ON a.student_id     = s.student_id
             JOIN faculties f                ON s.faculty_id     = f.faculty_id
             JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
             JOIN employers e                ON o.employer_id    = e.employer_id
             WHERE a.application_id = ?",
            [$applicationId]
        );

        if (!$app) {
            return ['success' => false, 'message' => 'Application not found.'];
        }

        if ($app['status'] !== 'approved') {
            return ['success' => false, 'message' => 'Application is not approved - cannot generate acceptance letter.'];
        }

        // ----------------------------------------------------------
        // 2. Prepare file paths
        // ----------------------------------------------------------
        $appFolder = APPLICATION_UPLOAD_PATH . '/' . $applicationId;
        if (!file_exists($appFolder)) {
            if (!@mkdir($appFolder, 0755, true)) {
                return ['success' => false, 'message' => 'Could not create application folder.'];
            }
        }

        $relativePath = $applicationId . '/acceptance_letter.pdf';
        $absolutePath = APPLICATION_UPLOAD_PATH . '/' . $relativePath;
        $publicUrl    = APPLICATION_UPLOAD_URL  . '/' . $relativePath;

        // ----------------------------------------------------------
        // 3. Load site settings + Dompdf
        // ----------------------------------------------------------
        $siteSettings = function_exists('getSiteSettings') ? getSiteSettings() : [];
        $siteName  = $siteSettings['site_name']  ?? (defined('DEFAULT_SITE_NAME') ? DEFAULT_SITE_NAME : 'Internship Management System');
        $siteMotto = $siteSettings['site_motto'] ?? (defined('DEFAULT_MOTTO')     ? DEFAULT_MOTTO     : '');

        $autoload = BASE_PATH . '/vendor/autoload.php';
        if (!file_exists($autoload)) {
            return ['success' => false, 'message' => 'Dompdf not installed - vendor/autoload.php missing.'];
        }
        require_once $autoload;

        if (!class_exists('\\Dompdf\\Dompdf')) {
            return ['success' => false, 'message' => 'Dompdf library not found.'];
        }

        // ----------------------------------------------------------
        // 4. Compute display values
        // ----------------------------------------------------------
        $refYear    = date('Y', strtotime($app['reviewed_at'] ?: $app['submitted_at']));
        $refNumber  = 'APP/' . $refYear . '/' . str_pad((string)$applicationId, 5, '0', STR_PAD_LEFT);
        $issueDate  = date('d F Y');
        $startDate  = $app['start_date'] ? date('d F Y', strtotime($app['start_date'])) : 'To be confirmed';
        $endDate    = $app['end_date']   ? date('d F Y', strtotime($app['end_date']))   : 'To be confirmed';

        $safeSiteName        = htmlspecialchars($siteName, ENT_QUOTES, 'UTF-8');
        $safeSiteMotto       = htmlspecialchars($siteMotto, ENT_QUOTES, 'UTF-8');
        $safeRefNumber       = htmlspecialchars($refNumber, ENT_QUOTES, 'UTF-8');
        $safeIssueDate       = htmlspecialchars($issueDate, ENT_QUOTES, 'UTF-8');
        $safeStudentName     = htmlspecialchars($app['full_name'], ENT_QUOTES, 'UTF-8');
        $safeStudentNumber   = htmlspecialchars($app['student_number'], ENT_QUOTES, 'UTF-8');
        $safeCourse          = htmlspecialchars($app['course'], ENT_QUOTES, 'UTF-8');
        $safeFacultyName     = htmlspecialchars($app['faculty_name'], ENT_QUOTES, 'UTF-8');
        $safeCompanyName     = htmlspecialchars($app['company_name'], ENT_QUOTES, 'UTF-8');
        $safePositionTitle   = htmlspecialchars($app['position_title'], ENT_QUOTES, 'UTF-8');
        $safeCompanyAddress  = htmlspecialchars($app['company_address'] ?? '', ENT_QUOTES, 'UTF-8');
        $safeLocation        = htmlspecialchars($app['location'] ?? '', ENT_QUOTES, 'UTF-8');
        $safeStartDate       = htmlspecialchars($startDate, ENT_QUOTES, 'UTF-8');
        $safeEndDate         = htmlspecialchars($endDate, ENT_QUOTES, 'UTF-8');
        $safeAcademicYear    = htmlspecialchars($app['academic_year'], ENT_QUOTES, 'UTF-8');
        $safeSupervisorName  = htmlspecialchars($app['supervisor_name'] ?? '', ENT_QUOTES, 'UTF-8');
        $safeSupervisorEmail = htmlspecialchars($app['supervisor_email'] ?? '', ENT_QUOTES, 'UTF-8');
        $safeContactName     = htmlspecialchars($app['contact_name'], ENT_QUOTES, 'UTF-8');
        $safeContactEmail    = htmlspecialchars($app['contact_email'] ?: $app['contact_phone'], ENT_QUOTES, 'UTF-8');
        $safeContactPhone    = htmlspecialchars($app['contact_phone'] ?? '', ENT_QUOTES, 'UTF-8');
        $safeWatermark       = htmlspecialchars(strtoupper($siteName), ENT_QUOTES, 'UTF-8');

        // Optional rows
        $companyAddressRow = $safeCompanyAddress !== ''
            ? '<tr><td class="label">Company Address</td><td class="value">' . $safeCompanyAddress . '</td></tr>'
            : '';
        $workLocationRow = $safeLocation !== ''
            ? '<tr><td class="label">Work Location</td><td class="value">' . $safeLocation . '</td></tr>'
            : '';
        $supervisorEmailRow = $safeSupervisorEmail !== ''
            ? '<tr><td class="label">Supervisor Email</td><td class="value">' . $safeSupervisorEmail . '</td></tr>'
            : '';
        $contactPhoneRow = $safeContactPhone !== ''
            ? '<div class="sig-role">' . $safeContactPhone . '</div>'
            : '';
        $siteMottoBlock = $safeSiteMotto !== ''
            ? '<div class="site-motto">' . $safeSiteMotto . '</div>'
            : '';

        // ----------------------------------------------------------
        // 5. Build the letter HTML using heredoc
        //    Heredocs tolerate single/double quotes freely, so no
        //    character inside the letter text can break PHP parsing.
        // ----------------------------------------------------------
        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <style>
        @page { margin: 40px 50px; }
        body {
            font-family: "DejaVu Sans", "Helvetica", Arial, sans-serif;
            font-size: 11.5pt;
            color: #1F2A37;
            line-height: 1.6;
        }

        .header {
            border-bottom: 3px solid #2B4B3C;
            padding-bottom: 12px;
            margin-bottom: 26px;
        }
        .header-left { display: inline-block; vertical-align: middle; width: 65%; }
        .header-right {
            display: inline-block; vertical-align: middle;
            width: 34%; text-align: right;
            font-size: 9pt; color: #5E6B72;
        }
        .site-name {
            font-family: "DejaVu Serif", Georgia, serif;
            font-size: 20pt; font-weight: bold;
            color: #2B4B3C; margin: 0; letter-spacing: 0.5px;
        }
        .site-motto {
            font-size: 9.5pt; color: #5E6B72;
            font-style: italic; margin-top: 2px;
        }

        .doc-title {
            text-align: center; font-size: 15pt; font-weight: bold;
            color: #2B4B3C; margin: 14px 0 22px 0;
            letter-spacing: 2px; text-transform: uppercase;
        }

        .meta-table { width: 100%; font-size: 10pt; margin-bottom: 22px; }
        .meta-table td { vertical-align: top; padding: 2px 0; }
        .meta-right { text-align: right; }

        .salutation { margin-bottom: 14px; font-weight: bold; }
        .body-paragraph { margin-bottom: 12px; text-align: justify; }
        .body-paragraph strong { color: #2B4B3C; }

        .details-box {
            background: #F4F7F5;
            border-left: 4px solid #2B4B3C;
            padding: 14px 18px; margin: 18px 0 22px 0;
        }
        .details-table { width: 100%; font-size: 10.5pt; }
        .details-table td { padding: 3px 0; vertical-align: top; }
        .details-table .label { width: 34%; color: #5E6B72; }
        .details-table .value { color: #1F2A37; font-weight: bold; }

        .signature-block { margin-top: 42px; }
        .signature-line {
            border-top: 1px solid #1F2A37; width: 240px;
            margin-top: 46px; padding-top: 4px; font-size: 10pt;
        }
        .sig-name { font-weight: bold; }
        .sig-role { color: #5E6B72; font-size: 9.5pt; }

        .footer-note {
            margin-top: 52px; padding-top: 10px;
            border-top: 1px solid #D6D3CA;
            font-size: 8.5pt; color: #5E6B72; text-align: center;
        }

        .watermark {
            position: fixed; bottom: 200px; left: 0; right: 0;
            text-align: center; font-size: 70pt;
            color: rgba(43, 75, 60, 0.05); font-weight: bold;
            letter-spacing: 12px; z-index: -1;
            transform: rotate(-18deg);
        }
    </style>
</head>
<body>

<div class="watermark">{$safeWatermark}</div>

<div class="header">
    <div class="header-left">
        <div class="site-name">{$safeSiteName}</div>
        {$siteMottoBlock}
    </div>
    <div class="header-right">
        Ref: {$safeRefNumber}<br>
        Date: {$safeIssueDate}
    </div>
</div>

<div class="doc-title">Internship Acceptance Letter</div>

<table class="meta-table">
    <tr>
        <td>To: <strong>{$safeStudentName}</strong></td>
        <td class="meta-right">Student No: <strong>{$safeStudentNumber}</strong></td>
    </tr>
    <tr>
        <td>{$safeCourse}</td>
        <td class="meta-right">{$safeFacultyName}</td>
    </tr>
</table>

<div class="salutation">Dear {$safeStudentName},</div>

<div class="body-paragraph">
    On behalf of <strong>{$safeCompanyName}</strong>, we are pleased to inform you that your application
    for the position of <strong>{$safePositionTitle}</strong> has been accepted.
    We were impressed by your qualifications and believe you will be a valuable addition to our team.
</div>

<div class="body-paragraph">
    This letter serves as formal confirmation of your internship placement, and you are
    requested to report to the company on the start date indicated below unless otherwise
    communicated. Please bring a copy of this letter on your first day.
</div>

<div class="details-box">
    <table class="details-table">
        <tr><td class="label">Position</td><td class="value">{$safePositionTitle}</td></tr>
        <tr><td class="label">Company</td><td class="value">{$safeCompanyName}</td></tr>
        {$companyAddressRow}
        {$workLocationRow}
        <tr><td class="label">Start Date</td><td class="value">{$safeStartDate}</td></tr>
        <tr><td class="label">End Date</td><td class="value">{$safeEndDate}</td></tr>
        <tr><td class="label">Academic Year</td><td class="value">{$safeAcademicYear}</td></tr>
        <tr><td class="label">Supervisor</td><td class="value">{$safeSupervisorName}</td></tr>
        {$supervisorEmailRow}
    </table>
</div>

<div class="body-paragraph">
    We look forward to welcoming you. Should you have any questions before your start date,
    please contact <strong>{$safeContactName}</strong> at {$safeContactEmail}.
</div>

<div class="body-paragraph">
    Congratulations, and we wish you a productive internship.
</div>

<div class="signature-block">
    <div>Sincerely,</div>
    <div class="signature-line">
        <div class="sig-name">{$safeContactName}</div>
        <div class="sig-role">{$safeCompanyName}</div>
        {$contactPhoneRow}
    </div>
</div>

<div class="footer-note">
    This letter was generated by {$safeSiteName} on {$safeIssueDate}. Reference {$safeRefNumber}.
    It is an official record of an accepted internship placement.
</div>

</body>
</html>
HTML;

        // ----------------------------------------------------------
        // 6. Render with Dompdf
        // ----------------------------------------------------------
        try {
            $options = new \Dompdf\Options();
            $options->set('defaultFont', 'DejaVu Sans');
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isRemoteEnabled', true);
            $options->set('isFontSubsettingEnabled', true);

            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            $pdfOutput = $dompdf->output();
            if (empty($pdfOutput)) {
                return ['success' => false, 'message' => 'Dompdf produced an empty PDF.'];
            }

            if (file_put_contents($absolutePath, $pdfOutput) === false) {
                return ['success' => false, 'message' => 'Could not write PDF to disk.'];
            }

        } catch (\Throwable $e) {
            error_log('Acceptance letter generation failed: ' . $e->getMessage());
            return ['success' => false, 'message' => 'PDF generation error: ' . $e->getMessage()];
        }

        // ----------------------------------------------------------
        // 7. Store the path on the application row
        // ----------------------------------------------------------
        try {
            dbUpdate(
                'applications',
                ['acceptance_letter_path' => $relativePath],
                'application_id = ?',
                [$applicationId]
            );
        } catch (\Throwable $e) {
            error_log('Could not save acceptance_letter_path: ' . $e->getMessage());
            // PDF was generated but DB row wasn't updated - still return
            // success so the caller can display a download link.
        }

        return [
            'success' => true,
            'path'    => $relativePath,
            'url'     => $publicUrl,
            'message' => 'Acceptance letter generated successfully.',
        ];
    }
}

// ============================================
// CONVENIENCE: build the public URL from a stored path
// ============================================
if (!function_exists('acceptanceLetterUrl')) {
    function acceptanceLetterUrl($storedPath) {
        if (empty($storedPath)) return null;
        return APPLICATION_UPLOAD_URL . '/' . ltrim($storedPath, '/');
    }
}