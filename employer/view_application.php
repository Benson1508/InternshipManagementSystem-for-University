<?php
// employer/view_application.php - Review a single application
// Scoped to applications on opportunities owned by this employer.

$pageTitle = 'Review Application';
$pageSubtitle = 'Review the student\'s submission and documents';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';
require_once dirname(__DIR__) . '/includes/acceptance_letter.php';

// ============================================
// Load this employer's row
// ============================================
$employer = dbFetchOne(
    "SELECT employer_id, company_name, contact_name
     FROM employers
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$employerId = (int)$employer['employer_id'];

// ============================================
// Load the application (scoped to this employer's opportunities)
// ============================================
$applicationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($applicationId <= 0) {
    setFlash('error', 'Invalid application ID.');
    redirect(BASE_URL . '/employer/applications.php');
    exit;
}

$app = dbFetchOne(
    "SELECT a.*,
            s.student_id, s.full_name AS student_name, s.student_number,
            s.registration_number, s.course, s.phone AS student_phone,
            s.email AS student_email, s.user_id AS student_user_id, s.resume_path, s.faculty_id,
            f.faculty_name,
            o.opportunity_id, o.title AS opportunity_title,
            o.description AS opportunity_description,
            o.academic_year, o.start_date, o.end_date, o.location,
            o.supervisor_name, o.supervisor_email,
            e.employer_id, e.company_name, e.contact_name AS employer_contact_name,
            u.email AS reviewer_email
     FROM applications a
     JOIN internship_opportunities o ON a.opportunity_id = o.opportunity_id
     JOIN students s                 ON a.student_id     = s.student_id
     JOIN faculties f                ON s.faculty_id     = f.faculty_id
     JOIN employers e                ON o.employer_id    = e.employer_id
     LEFT JOIN users u               ON a.reviewed_by    = u.user_id
     WHERE a.application_id = ? AND o.employer_id = ?",
    [$applicationId, $employerId]
);

if (!$app) {
    setFlash('error', 'Application not found.');
    redirect(BASE_URL . '/employer/applications.php');
    exit;
}

// ============================================
// Load attached documents
// ============================================
$documents = dbFetchAll(
    "SELECT document_id, document_type, file_path, original_name, uploaded_at
     FROM application_documents
     WHERE application_id = ?
     ORDER BY uploaded_at ASC",
    [$applicationId]
);

// ============================================
// Document type labels + icons
// ============================================
$docTypeLabels = [
    'academic_details'   => 'Academic Details',
    'application_letter' => 'Application Letter',
    'id_document'        => 'ID Document',
    'cv'                 => 'Curriculum Vitae',
    'other'              => 'Other Document',
];

$docTypeIcons = [
    'academic_details'   => '',
    'application_letter' => '',
    'id_document'        => '',
    'cv'                 => '',
    'other'              => '',
];

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="view-application-page">

    <!-- Back link -->
    <a href="<?php echo BASE_URL; ?>/employer/applications.php" class="back-link">
        ← Back to Applications
    </a>

    <!-- Status banner -->
    <?php
    $bannerClass = [
        'submitted'    => 'banner-submitted',
        'under_review' => 'banner-review',
        'approved'     => 'banner-approved',
        'rejected'     => 'banner-rejected',
    ][$app['status']] ?? 'banner-submitted';

    $bannerIcon = [
        'submitted'    => '',
        'under_review' => '',
        'approved'     => '',
        'rejected'     => '',
    ][$app['status']] ?? '';
    ?>
    <div class="status-banner <?php echo $bannerClass; ?>">
        <div class="banner-icon"><?php echo $bannerIcon; ?></div>
        <div class="banner-text">
            <strong>
                <?php echo [
                    'submitted'    => 'Application submitted — awaiting your review',
                    'under_review' => 'Application marked as under review',
                    'approved'     => 'Application approved',
                    'rejected'     => 'Application marked as not successful',
                ][$app['status']] ?? 'Application'; ?>
            </strong>
            <?php if ($app['status'] === 'approved' && !empty($app['reviewed_at'])): ?>
                <div class="banner-sub">
                    Approved on <?php echo formatDate($app['reviewed_at'], 'd M Y H:i'); ?>
                    <?php if (!empty($app['reviewer_email'])): ?>
                        by <?php echo htmlspecialchars($app['reviewer_email']); ?>
                    <?php endif; ?>
                </div>
            <?php elseif ($app['status'] === 'rejected' && !empty($app['reviewed_at'])): ?>
                <div class="banner-sub">
                    Reviewed on <?php echo formatDate($app['reviewed_at'], 'd M Y H:i'); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Two-column layout: student on the left, opportunity on the right -->
    <div class="grid-2">

        <!-- Student card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">‍ Student</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Full Name</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['student_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Student Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['student_number']); ?></span>
                </div>
                <?php if (!empty($app['registration_number'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Registration No.</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['registration_number']); ?></span>
                </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Course</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['course']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['faculty_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($app['student_email']); ?>">
                            <?php echo htmlspecialchars($app['student_email']); ?>
                        </a>
                    </span>
                </div>
                <?php if (!empty($app['student_phone'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['student_phone']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($app['resume_path'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Resume (from profile)</span>
                    <span class="detail-value">
                        <a href="<?php echo PUBLIC_URL; ?>/uploads/resumes/<?php echo rawurlencode($app['resume_path']); ?>"
                           target="_blank" class="link-inline">
                             Open resume
                        </a>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Opportunity card -->
        <div class="card">
            <div class="card-header">
                <h3 class="card-title"> Opportunity</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Position</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['opportunity_title']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Academic Year</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['academic_year']); ?></span>
                </div>
                <?php if (!empty($app['start_date'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Start Date</span>
                    <span class="detail-value"><?php echo formatDate($app['start_date'], 'd M Y'); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($app['end_date'])): ?>
                <div class="detail-row">
                    <span class="detail-label">End Date</span>
                    <span class="detail-value"><?php echo formatDate($app['end_date'], 'd M Y'); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($app['location'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Location</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['location']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($app['supervisor_name'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Supervisor</span>
                    <span class="detail-value"><?php echo htmlspecialchars($app['supervisor_name']); ?></span>
                </div>
                <?php endif; ?>
                <div class="detail-row">
                    <span class="detail-label">Applied On</span>
                    <span class="detail-value"><?php echo formatDate($app['submitted_at'], 'd M Y H:i'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Cover note -->
    <?php if (!empty($app['cover_note'])): ?>
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Cover Note</h3>
        </div>
        <div class="card-body">
            <div class="cover-note">
                <?php echo nl2br(htmlspecialchars($app['cover_note'])); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Documents -->
    <div class="card">
        <div class="card-header">
            <h3 class="card-title"> Attached Documents</h3>
            <span class="card-subtitle">
                <?php echo count($documents); ?> file<?php echo count($documents) === 1 ? '' : 's'; ?>
            </span>
        </div>
        <div class="card-body">
            <?php if (!empty($documents)): ?>
                <div class="documents-list">
                    <?php foreach ($documents as $doc): ?>
                        <?php
                        $icon = $docTypeIcons[$doc['document_type']] ?? '';
                        $label = $docTypeLabels[$doc['document_type']] ?? ucfirst($doc['document_type']);
                        $ext  = strtolower(pathinfo($doc['file_path'], PATHINFO_EXTENSION));
                        $viewUrl = BASE_URL . '/employer/view_application_document.php?id=' . (int)$doc['document_id'];
                        $downloadUrl = $viewUrl . '&download=1';
                        $openUrl = $ext === 'pdf' ? $viewUrl . '&raw=1' : $viewUrl;
                        ?>
                        <div class="document-item">
                            <div class="doc-icon"><?php echo $icon; ?></div>
                            <div class="doc-info">
                                <div class="doc-label"><?php echo htmlspecialchars($label); ?></div>
                                <div class="doc-meta">
                                    <?php if (!empty($doc['original_name'])): ?>
                                        <?php echo htmlspecialchars($doc['original_name']); ?>
                                        ·
                                    <?php endif; ?>
                                    <?php echo strtoupper($ext); ?>
                                    · Uploaded <?php echo formatDate($doc['uploaded_at'], 'd M Y H:i'); ?>
                                </div>
                            </div>
                            <div class="doc-actions">
                                <a href="<?php echo htmlspecialchars($downloadUrl); ?>"
                                   class="btn btn-sm btn-primary">
                                    Download
                                </a>
                                <a href="<?php echo htmlspecialchars($openUrl); ?>"
                                   target="_blank"
                                   rel="noopener"
                                   class="btn btn-sm btn-secondary">
                                    Open in new tab
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-message">
                    No documents were attached to this application.
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Decision section -->
    <?php if ($app['status'] === 'submitted' || $app['status'] === 'under_review'): ?>
        <div class="card decision-card">
            <div class="card-header">
                <h3 class="card-title"> Make a Decision</h3>
            </div>
            <div class="card-body">
                <p class="decision-note">
                    Review the student's information and attached documents above, then choose how to proceed.
                </p>
                <div class="decision-actions">
                    <a href="<?php echo BASE_URL; ?>/employer/approve_application.php?id=<?php echo (int)$app['application_id']; ?>"
                       class="btn btn-approve">
                         Approve Application
                    </a>
                    <a href="<?php echo BASE_URL; ?>/employer/reject_application.php?id=<?php echo (int)$app['application_id']; ?>"
                       class="btn btn-reject">
                         Reject Application
                    </a>
                </div>
            </div>
        </div>
    <?php elseif ($app['status'] === 'approved'): ?>
        <div class="card decision-card decision-approved">
            <div class="card-body">
                <div class="decision-done">
                    <span class="decision-icon"></span>
                    <div>
                        <strong>This application has been approved.</strong>
                        <p>
                            The student can see the approval in My Applications. Review the message and recipient before sending the acceptance letter.
                        </p>
                    </div>
                </div>
                <div class="decision-actions">
                    <?php if (!empty($app['acceptance_letter_path'])): ?>
                        <a class="btn btn-sm btn-secondary"
                           href="<?php echo htmlspecialchars(acceptanceLetterUrl($app['acceptance_letter_path'])); ?>"
                           target="_blank" rel="noopener">
                            Download Acceptance Letter
                        </a>
                    <?php endif; ?>
                    <a class="btn btn-sm btn-primary"
                       href="<?php echo BASE_URL; ?>/employer/email_acceptance_letter.php?id=<?php echo (int)$applicationId; ?>">
                        Review &amp; Email Acceptance Letter
                    </a>
                </div>
            </div>
        </div>
    <?php elseif ($app['status'] === 'rejected'): ?>
        <div class="card decision-card decision-rejected">
            <div class="card-body">
                <div class="decision-done">
                    <span class="decision-icon"></span>
                    <div>
                        <strong>This application was rejected.</strong>
                        <?php if (!empty($app['rejection_reason'])): ?>
                            <div class="reason-box">
                                <span class="reason-label">Reason given:</span>
                                <p><?php echo nl2br(htmlspecialchars($app['rejection_reason'])); ?></p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<style>
    .view-application-page { max-width: 1100px; margin: 0 auto; }

    .back-link {
        display: inline-block;
        margin-bottom: 16px;
        color: var(--accent-color);
        text-decoration: none;
        font-size: 14px;
        font-weight: 500;
    }
    .back-link:hover { text-decoration: underline; }

    /* Status banner */
    .status-banner {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 16px 22px;
        border-radius: 12px;
        margin-bottom: 20px;
        border-left: 4px solid transparent;
    }
    .banner-submitted { background: #EBF2FA; border-left-color: #4A6FA5; }
    .banner-review    { background: #FDF7EB; border-left-color: #E4B75B; }
    .banner-approved  { background: #EDF7F3; border-left-color: #7FB69E; }
    .banner-rejected  { background: #FDF0ED; border-left-color: #D08770; }

    .banner-icon { font-size: 30px; flex-shrink: 0; }
    .banner-text { font-size: 14px; color: var(--primary-text); }
    .banner-text strong { display: block; font-size: 15px; margin-bottom: 2px; }
    .banner-sub { font-size: 12.5px; color: var(--secondary-text); }

    /* Two-column grid */
    .grid-2 {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }

    /* Cards */
    .card {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px;
        overflow: hidden;
    }
    .card-header {
        padding: 14px 22px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }
    .card-title { font-size: 15px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 12.5px; color: var(--secondary-text); }
    .card-body { padding: 16px 22px; }

    /* Detail rows */
    .detail-row {
        display: flex;
        justify-content: space-between;
        gap: 12px;
        padding: 8px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label {
        color: var(--secondary-text);
        font-weight: 500;
        flex-shrink: 0;
    }
    .detail-value {
        color: var(--primary-text);
        font-weight: 500;
        text-align: right;
        word-break: break-word;
    }
    .detail-value a { color: var(--accent-color); text-decoration: none; }
    .detail-value a:hover { text-decoration: underline; }
    .link-inline { font-size: 13px; }

    /* Cover note */
    .cover-note {
        padding: 14px 16px;
        background: var(--page-bg);
        border-radius: 8px;
        font-size: 14px;
        line-height: 1.7;
        color: var(--primary-text);
        white-space: pre-wrap;
    }

    /* Documents */
    .documents-list {
        display: flex;
        flex-direction: column;
        gap: 10px;
    }
    .document-item {
        display: flex;
        align-items: center;
        gap: 14px;
        padding: 12px 14px;
        background: var(--page-bg);
        border: 1px solid var(--border-color);
        border-radius: 8px;
        flex-wrap: wrap;
    }
    .doc-icon {
        font-size: 26px;
        flex-shrink: 0;
        width: 40px;
        text-align: center;
    }
    .doc-info { flex: 1; min-width: 0; }
    .doc-label {
        font-weight: 600;
        font-size: 14px;
        color: var(--primary-text);
        margin-bottom: 2px;
    }
    .doc-meta {
        font-size: 12px;
        color: var(--secondary-text);
        word-break: break-word;
    }
    .doc-actions {
        display: flex;
        gap: 6px;
        flex-wrap: wrap;
        flex-shrink: 0;
    }

    /* Empty message */
    .empty-message {
        padding: 20px;
        text-align: center;
        color: var(--secondary-text);
        font-size: 14px;
    }

    /* Decision card */
    .decision-card { border-left: 4px solid var(--accent-color); }
    .decision-approved { border-left-color: #7FB69E; }
    .decision-rejected { border-left-color: #D08770; }

    .decision-note {
        margin: 0 0 16px 0;
        font-size: 14px;
        color: var(--secondary-text);
        line-height: 1.6;
    }
    .decision-actions {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }

    .btn-approve,
    .btn-reject {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        padding: 12px 28px;
        border-radius: 8px;
        font-size: 15px;
        font-weight: 600;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
    }
    .btn-approve {
        background: #7FB69E;
        color: white;
        border-color: #7FB69E;
    }
    .btn-approve:hover {
        background: #6BA68C;
        border-color: #6BA68C;
        color: white;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(127,182,158,0.3);
    }
    .btn-reject {
        background: #D08770;
        color: white;
        border-color: #D08770;
    }
    .btn-reject:hover {
        background: #C0705A;
        border-color: #C0705A;
        color: white;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(208,135,112,0.3);
    }

    /* Decision done state */
    .decision-done {
        display: flex;
        align-items: flex-start;
        gap: 14px;
        font-size: 14px;
        color: var(--primary-text);
    }
    .decision-icon { font-size: 28px; flex-shrink: 0; }
    .decision-done strong { display: block; margin-bottom: 4px; font-size: 15px; }
    .decision-done p { margin: 0; font-size: 13px; color: var(--secondary-text); }

    /* Reason box (rejections) */
    .reason-box {
        margin-top: 10px;
        padding: 10px 14px;
        background: rgba(255,255,255,0.6);
        border-left: 3px solid #D08770;
        border-radius: 4px;
    }
    .reason-label {
        display: block;
        font-size: 11px;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.4px;
        font-weight: 600;
        margin-bottom: 4px;
    }
    .reason-box p {
        margin: 0;
        font-size: 13px;
        color: var(--primary-text);
        line-height: 1.6;
    }

    /* Buttons (generic) */
    .btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 18px;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        text-decoration: none;
        border: 1px solid transparent;
        cursor: pointer;
        transition: all 0.2s ease;
        font-family: inherit;
        line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-sm { padding: 5px 12px; font-size: 12px; }

    /* Responsive */
    @media (max-width: 900px) {
        .grid-2 { grid-template-columns: 1fr; }
    }
    @media (max-width: 640px) {
        .view-application-page { padding: 0 12px; }
        .card-body { padding: 14px 16px; }
        .card-header { padding: 12px 16px; }
        .detail-row { flex-direction: column; align-items: flex-start; gap: 2px; }
        .detail-value { text-align: left; }
        .document-item { flex-direction: column; align-items: stretch; }
        .doc-actions { width: 100%; }
        .doc-actions .btn { flex: 1; justify-content: center; }
        .decision-actions { flex-direction: column; }
        .btn-approve,
        .btn-reject { width: 100%; justify-content: center; }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>