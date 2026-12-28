<?php
// student/view_opportunity.php - View detailed internship opportunity information

// Define page title
$pageTitle = 'Opportunity Details';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// Get opportunity ID from URL
$opportunityId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($opportunityId <= 0) {
    setFlash('error', 'Invalid opportunity specified.');
    redirect(BASE_URL . '/student/browse_opportunities.php');
}

// Get student details
$student = dbFetchOne(
    "SELECT student_id, full_name, student_number, course, faculty_id 
     FROM students 
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

$studentId = $student['student_id'];

// A pending placement or started internship blocks new applications.
$hasActiveInternship = dbFetchOne(
    "SELECT internship_id FROM internships 
     WHERE student_id = ? AND status IN ('pending', 'in_progress', 'active') AND is_deleted = 0",
    [$studentId]
);

// Fetch opportunity details with employer info (omitting non-existent columns)
$opportunity = dbFetchOne(
    "SELECT o.*, 
            e.company_name, 
            e.industry, 
            e.contact_name as employer_contact, 
            e.contact_email as employer_email,
            (SELECT COUNT(*) FROM internships i WHERE i.opportunity_id = o.opportunity_id AND i.is_deleted = 0) as assigned_count
     FROM internship_opportunities o
     JOIN employers e ON o.employer_id = e.employer_id
     WHERE o.opportunity_id = ?
       AND o.status = 'open'
       AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())",
    [$opportunityId]
);

if (!$opportunity) {
    setFlash('error', 'Opportunity not found.');
    redirect(BASE_URL . '/student/browse_opportunities.php');
}

$availableSlots = $opportunity['slots_available'] - $opportunity['assigned_count'];
$isFull = $availableSlots <= 0;
$isOpen = $opportunity['status'] === 'open';

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="view-opportunity-page">
    <div class="back-navigation">
        <a href="browse_opportunities.php" class="btn btn-secondary btn-sm">&larr; Back to Opportunities</a>
    </div>

    <div class="opportunity-detail-card">
        <div class="detail-header">
            <div>
                <span class="badge <?php echo $isOpen && !$isFull ? 'badge-open' : 'badge-closed'; ?>">
                    <?php echo $isOpen ? ($isFull ? 'Full' : 'Open') : 'Closed'; ?>
                </span>
                <h1 class="opportunity-title"><?php echo htmlspecialchars($opportunity['title']); ?></h1>
                <p class="company-name"> <?php echo htmlspecialchars($opportunity['company_name']); ?></p>
            </div>
            
            <div class="header-actions">
                <?php if ($isOpen && !$isFull && !$hasActiveInternship): ?>
                    <a href="apply_opportunity.php?id=<?php echo $opportunity['opportunity_id']; ?>" class="btn btn-primary btn-lg">
                        Apply through IMS
                    </a>
                <?php elseif ($hasActiveInternship): ?>
                    <button class="btn btn-secondary btn-lg" disabled>Internship already started or pending</button>
                <?php else: ?>
                    <button class="btn btn-secondary btn-lg" disabled>Unavailable</button>
                <?php endif; ?>
                <?php if (!$hasActiveInternship && !empty($opportunity['application_url'])): ?>
                    <a href="<?php echo htmlspecialchars($opportunity['application_url'], ENT_QUOTES, 'UTF-8'); ?>"
                       class="btn btn-secondary btn-lg" target="_blank" rel="noopener noreferrer">
                        Apply on Company Site
                    </a>
                <?php endif; ?>
            </div>
        </div>

        <hr class="divider" />

        <div class="detail-grid">
            <div class="detail-main">
                <section class="section">
                    <h3>Description</h3>
                    <p class="description-text"><?php echo nl2br(htmlspecialchars($opportunity['description'])); ?></p>
                </section>

                <?php if (!empty($opportunity['requirements'])): ?>
                    <section class="section">
                        <h3>Requirements & Qualifications</h3>
                        <p class="description-text"><?php echo nl2br(htmlspecialchars($opportunity['requirements'])); ?></p>
                    </section>
                <?php endif; ?>
            </div>

            <div class="detail-sidebar">
                <div class="sidebar-box">
                    <h4>Overview</h4>
                    
                    <div class="sidebar-item">
                        <span class="label">Industry:</span>
                        <span class="value"><?php echo htmlspecialchars($opportunity['industry']); ?></span>
                    </div>

                    <div class="sidebar-item">
                        <span class="label">Academic Year:</span>
                        <span class="value"><?php echo htmlspecialchars($opportunity['academic_year']); ?></span>
                    </div>

                    <div class="sidebar-item">
                        <span class="label">Available Slots:</span>
                        <span class="value"><?php echo max(0, $availableSlots); ?> / <?php echo $opportunity['slots_available']; ?></span>
                    </div>

                    <?php if (!empty($opportunity['application_deadline'])): ?>
                        <div class="sidebar-item">
                            <span class="label">Deadline:</span>
                            <span class="value"><?php echo date('M d, Y', strtotime($opportunity['application_deadline'])); ?></span>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="sidebar-box">
                    <h4>Employer Contact</h4>
                    <p class="contact-name"><?php echo htmlspecialchars($opportunity['employer_contact']); ?></p>
                    <p class="contact-detail"> <?php echo htmlspecialchars($opportunity['employer_email']); ?></p>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .view-opportunity-page {
        max-width: 1000px;
        margin: 0 auto;
        padding-bottom: 40px;
    }
    .back-navigation {
        margin-bottom: 20px;
    }
    .opportunity-detail-card {
        background: var(--card-bg, #ffffff);
        border: 1px solid var(--border-color, #e0e0e0);
        border-radius: 12px;
        padding: 32px;
    }
    .detail-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 20px;
        flex-wrap: wrap;
    }
    .opportunity-title {
        font-size: 26px;
        margin: 8px 0;
        color: var(--primary-text, #333);
    }
    .company-name {
        font-size: 16px;
        color: var(--secondary-text, #666);
        margin: 0;
    }
    .badge {
        display: inline-block;
        padding: 4px 12px;
        border-radius: 50px;
        font-size: 12px;
        font-weight: 600;
        text-transform: uppercase;
    }
    .badge-open {
        background: #EDF7F3;
        color: #2D6B56;
    }
    .badge-closed {
        background: #FDF0ED;
        color: #8A4A3A;
    }
    .divider {
        border: 0;
        border-top: 1px solid var(--border-color, #eee);
        margin: 24px 0;
    }
    .detail-grid {
        display: grid;
        grid-template-columns: 2fr 1fr;
        gap: 32px;
    }
    .section {
        margin-bottom: 24px;
    }
    .section h3 {
        font-size: 18px;
        margin-bottom: 12px;
    }
    .description-text {
        line-height: 1.6;
        color: var(--primary-text, #444);
    }
    .sidebar-box {
        background: var(--page-bg, #f9f9f9);
        border: 1px solid var(--border-color, #eee);
        border-radius: 8px;
        padding: 20px;
        margin-bottom: 20px;
    }
    .sidebar-box h4 {
        margin-top: 0;
        margin-bottom: 16px;
        font-size: 16px;
    }
    .sidebar-item {
        display: flex;
        justify-content: space-between;
        margin-bottom: 12px;
        font-size: 14px;
    }
    .sidebar-item .label {
        color: var(--secondary-text, #666);
    }
    .sidebar-item .value {
        font-weight: 600;
    }
    .contact-name {
        font-weight: 600;
        margin-bottom: 6px;
    }
    .contact-detail {
        font-size: 13px;
        color: var(--secondary-text, #666);
        margin: 4px 0;
    }
    @media (max-width: 768px) {
        .detail-grid {
            grid-template-columns: 1fr;
        }
    }
</style>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>