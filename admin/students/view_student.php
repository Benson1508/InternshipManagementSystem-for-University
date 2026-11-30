<?php
// admin/students/view_student.php - View student profile and internship history.

$pageTitle = 'Student Details';
$pageSubtitle = 'Student profile, account, and internship information';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';

$studentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($studentId <= 0) {
    setFlash('error', 'Invalid student ID.');
    redirect(BASE_URL . '/admin/students/list_students.php');
    exit;
}

$student = dbFetchOne(
    "SELECT s.*, f.faculty_name, u.email AS account_email, u.status AS account_status,
            u.force_password_change, u.created_at AS account_created_at
     FROM students s
     JOIN faculties f ON f.faculty_id = s.faculty_id
     JOIN users u ON u.user_id = s.user_id
     WHERE s.student_id = ? AND u.is_deleted = 0",
    [$studentId]
);

if (!$student) {
    setFlash('error', 'Student not found.');
    redirect(BASE_URL . '/admin/students/list_students.php');
    exit;
}

$facultyScope = getFacultyScope();
if ($facultyScope !== null && (int)$student['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to view that student.');
    redirect(BASE_URL . '/admin/students/list_students.php');
    exit;
}

$internships = dbFetchAll(
    "SELECT i.internship_id, i.title, i.status, i.start_date, i.end_date,
            i.academic_year, e.company_name
     FROM internships i
     JOIN employers e ON e.employer_id = i.employer_id
     WHERE i.student_id = ? AND i.is_deleted = 0
     ORDER BY i.created_at DESC",
    [$studentId]
);

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="student-details-page">
    <div class="page-header-actions">
        <a href="<?php echo BASE_URL; ?>/admin/students/list_students.php" class="btn btn-secondary">Back to Students</a>
        <a href="<?php echo BASE_URL; ?>/admin/users/edit_user.php?id=<?php echo (int)$student['user_id']; ?>" class="btn btn-primary">Edit Student</a>
        <a href="<?php echo BASE_URL; ?>/admin/internships/assign_internship.php?student_id=<?php echo $studentId; ?>" class="btn btn-success">Assign Internship</a>
    </div>

    <section class="card">
        <div class="card-header student-profile-header">
            <div>
                <h2><?php echo htmlspecialchars($student['full_name']); ?></h2>
                <p><?php echo htmlspecialchars($student['student_number']); ?> · <?php echo htmlspecialchars($student['course']); ?></p>
            </div>
            <span class="status-badge <?php echo htmlspecialchars($student['account_status']); ?>">
                <?php echo ucfirst(htmlspecialchars($student['account_status'])); ?>
            </span>
        </div>
        <div class="card-body">
            <div class="student-detail-grid">
                <div class="detail-item">
                    <span class="detail-label">Registration Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($student['registration_number']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($student['faculty_name']); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Student Contact Email</span>
                    <span class="detail-value"><a href="mailto:<?php echo htmlspecialchars($student['email']); ?>"><?php echo htmlspecialchars($student['email']); ?></a></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Account Email</span>
                    <span class="detail-value"><a href="mailto:<?php echo htmlspecialchars($student['account_email']); ?>"><?php echo htmlspecialchars($student['account_email']); ?></a></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($student['phone'] ?: 'Not provided'); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Account Created</span>
                    <span class="detail-value"><?php echo htmlspecialchars(formatDateTime($student['account_created_at'])); ?></span>
                </div>
                <div class="detail-item">
                    <span class="detail-label">Password Change Required</span>
                    <span class="detail-value"><?php echo $student['force_password_change'] ? 'Yes' : 'No'; ?></span>
                </div>
                <?php if (!empty($student['resume_path'])): ?>
                    <div class="detail-item">
                        <span class="detail-label">Resume</span>
                        <span class="detail-value">
                            <a href="<?php echo PUBLIC_URL; ?>/uploads/resumes/<?php echo rawurlencode(basename($student['resume_path'])); ?>"
                               target="_blank" rel="noopener">View Resume</a>
                        </span>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <section class="card internships-card">
        <div class="card-header">
            <h3 class="card-title">Internships</h3>
            <span><?php echo count($internships); ?> total</span>
        </div>
        <?php if ($internships): ?>
            <div class="table-wrapper">
                <table>
                    <thead>
                        <tr>
                            <th>Title</th>
                            <th>Employer</th>
                            <th>Academic Year</th>
                            <th>Dates</th>
                            <th>Status</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($internships as $internship): ?>
                            <tr>
                                <td><?php echo htmlspecialchars($internship['title']); ?></td>
                                <td><?php echo htmlspecialchars($internship['company_name']); ?></td>
                                <td><?php echo htmlspecialchars($internship['academic_year']); ?></td>
                                <td><?php echo htmlspecialchars(formatDate($internship['start_date'], 'd M Y')); ?> – <?php echo htmlspecialchars(formatDate($internship['end_date'], 'd M Y')); ?></td>
                                <td><span class="status-badge <?php echo htmlspecialchars($internship['status']); ?>"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $internship['status']))); ?></span></td>
                                <td><a href="<?php echo BASE_URL; ?>/admin/internships/view_internship.php?id=<?php echo (int)$internship['internship_id']; ?>" class="btn btn-sm btn-secondary">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="empty-state"><p>This student has no internships yet.</p></div>
        <?php endif; ?>
    </section>
</div>

<style>
    .student-details-page { max-width: 1100px; margin: 0 auto; }
    .page-header-actions { display: flex; justify-content: flex-end; flex-wrap: wrap; gap: 10px; margin-bottom: 16px; }
    .student-profile-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .student-profile-header h2 { margin: 0 0 6px; }
    .student-profile-header p { margin: 0; color: var(--secondary-text); }
    .student-detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px 32px; }
    .detail-item { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
    .detail-label { color: var(--secondary-text); font-size: 12px; font-weight: 600; text-transform: uppercase; }
    .detail-value { color: var(--primary-text); overflow-wrap: anywhere; }
    .internships-card { margin-top: 20px; }
    .internships-card .card-header { display: flex; justify-content: space-between; align-items: center; }
    .table-wrapper { overflow-x: auto; }
    .table-wrapper table { width: 100%; }
    .empty-state { padding: 28px; text-align: center; color: var(--secondary-text); }
    @media (max-width: 640px) {
        .student-detail-grid { grid-template-columns: 1fr; }
        .student-profile-header { flex-direction: column; }
    }
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>
