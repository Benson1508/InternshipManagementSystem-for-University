<?php
// admin/internships/view_internship.php - View internship details

$pageTitle = 'Internship Details';
$pageSubtitle = 'View placement, student, and employer information';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

$internshipId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($internshipId <= 0) {
    setFlash('error', 'Invalid internship ID.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

$internship = dbFetchOne(
    "SELECT i.*,
            s.full_name AS student_name,
            s.student_number,
            s.course,
            s.faculty_id,
            f.faculty_name,
            e.company_name,
            e.contact_name AS employer_contact,
            e.contact_email AS employer_email,
            e.contact_phone AS employer_phone,
            o.title AS opportunity_title,
            (SELECT COUNT(*) FROM evaluations ev WHERE ev.internship_id = i.internship_id) AS evaluation_count,
            (SELECT COUNT(*) FROM internship_reports r WHERE r.internship_id = i.internship_id) AS report_count
     FROM internships i
     JOIN students s ON i.student_id = s.student_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     JOIN employers e ON i.employer_id = e.employer_id
     LEFT JOIN internship_opportunities o ON i.opportunity_id = o.opportunity_id
     WHERE i.internship_id = ? AND i.is_deleted = 0",
    [$internshipId]
);

if (!$internship) {
    setFlash('error', 'Internship not found.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

$facultyScope = getFacultyScope();
if ($facultyScope !== null && (int)$internship['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to view that internship.');
    redirect(BASE_URL . '/admin/internships/list_internships.php');
    exit;
}

$statusLabels = [
    'pending' => 'Pending',
    'in_progress' => 'In Progress',
    'completed' => 'Completed',
];

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="internship-details-page">
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/internships/list_internships.php" class="btn btn-secondary">Back to Internships</a>
        <a href="<?php echo BASE_URL; ?>/admin/internships/edit_internship.php?id=<?php echo $internshipId; ?>" class="btn btn-primary">Edit Internship</a>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><?php echo htmlspecialchars($internship['title']); ?></h3>
            <span class="status-badge <?php echo htmlspecialchars($internship['status']); ?>">
                <?php echo htmlspecialchars($statusLabels[$internship['status']] ?? ucfirst($internship['status'])); ?>
            </span>
        </div>
        <div class="card-body">
            <div class="detail-grid">
                <div class="detail-item">
                    <span class="detail-label">Student</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['student_name']); ?> (<?php echo htmlspecialchars($internship['student_number']); ?>)</span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Course</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['course'] ?: 'Not specified'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['faculty_name']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Employer</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['company_name']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Employer Contact</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['employer_contact'] ?: 'Not provided'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Employer Email</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['employer_email'] ?: 'Not provided'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Opportunity</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['opportunity_title'] ?: 'Direct placement'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Academic Year</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['academic_year']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Start Date</span>
                    <span class="detail-value"><?php echo htmlspecialchars(formatDate($internship['start_date'], 'd M Y')); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">End Date</span>
                    <span class="detail-value"><?php echo htmlspecialchars(formatDate($internship['end_date'], 'd M Y')); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Location</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['location']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Workplace Supervisor</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['supervisor_name']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Supervisor Email</span>
                    <span class="detail-value"><?php echo htmlspecialchars($internship['supervisor_email']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Reports</span>
                    <span class="detail-value"><?php echo (int)$internship['report_count']; ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Evaluations</span>
                    <span class="detail-value"><?php echo (int)$internship['evaluation_count']; ?></span>
                </div>
            </div>

            <div class="description-section">
                <span class="detail-label">Description</span>
                <div class="detail-value description-value"><?php echo $internship['description'] !== '' ? nl2br(htmlspecialchars($internship['description'])) : 'No description provided.'; ?></div>
            </div>
        </div>
    </div>
</div>

<style>
    .internship-details-page { max-width: 1000px; margin: 0 auto; }
    .page-header-actions { display: flex; justify-content: flex-end; gap: 10px; margin-bottom: 16px; }
    .detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px 32px; }
    .detail-item { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
    .detail-label { color: var(--secondary-text); font-size: 12px; font-weight: 600; text-transform: uppercase; }
    .detail-value { color: var(--primary-text); overflow-wrap: anywhere; }
    .description-section { display: flex; flex-direction: column; gap: 8px; margin-top: 24px; padding-top: 20px; border-top: 1px solid var(--border-color); }
    .description-value { line-height: 1.6; }
    @media (max-width: 640px) { .detail-grid { grid-template-columns: 1fr; gap: 16px; } }
</style>