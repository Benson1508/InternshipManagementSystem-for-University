<?php
// student/internships.php - View active and available internships

$pageTitle = 'My Internships';
$pageSubtitle = 'View your current internship details';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions (1 directory up)
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// Fetch student details
$student = dbFetchOne(
    "SELECT student_id FROM students WHERE user_id = ?",
    [$_SESSION['user_id']]
);

$studentId = $student['student_id'] ?? 0;

// Fetch student's assigned internships
$myInternships = dbFetchAll(
    "SELECT i.*, e.company_name 
     FROM internships i
     JOIN employers e ON i.employer_id = e.employer_id
     WHERE i.student_id = ? AND i.is_deleted = 0",
    [$studentId]
);

require_once dirname(__DIR__) . '/includes/header.php';
?>

<div class="container my-4">
    <h2>My Internships</h2>
    
    <?php if (empty($myInternships)): ?>
        <div class="alert alert-info">
            You do not currently have any assigned internships.
        </div>
    <?php else: ?>
        <div class="list-group">
            <?php foreach ($myInternships as $internship): ?>
                <div class="list-group-item">
                    <h5><?php echo htmlspecialchars($internship['title']); ?></h5>
                    <p class="mb-1"><strong>Company:</strong> <?php echo htmlspecialchars($internship['company_name']); ?></p>
                    <p class="mb-1"><strong>Status:</strong> <?php echo htmlspecialchars($internship['status']); ?></p>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
    
    <div class="mt-3">
        <a href="<?php echo BASE_URL; ?>/student/submit_report.php" class="btn btn-primary">
            Submit Internship Report
        </a>
    </div>
</div>

<?php
require_once dirname(__DIR__) . '/includes/footer.php';
?>