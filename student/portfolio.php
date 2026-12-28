<?php
$pageTitle = 'My Internship Portfolio';
$pageSubtitle = 'Record achievements, projects, skills, certificates and reflections';
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

$student = dbFetchOne(
    'SELECT s.*, f.faculty_name FROM students s JOIN faculties f ON s.faculty_id = f.faculty_id WHERE s.user_id = ?',
    [(int)$_SESSION['user_id']]
);
$student = is_array($student) ? $student : [];
if (empty($student)) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}
$studentId = (int)($student['student_id'] ?? 0);
$studentName = trim((string)($student['full_name'] ?? 'Student'));
$studentCourse = trim((string)($student['course'] ?? 'Not specified'));
$studentSkills = trim((string)($student['skills'] ?? ''));
$today = date('Y-m-d');
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please try again.';
    } else {
        $type = trim((string)($_POST['entry_type'] ?? 'achievement'));
        $title = trim((string)($_POST['title'] ?? ''));
        $description = trim((string)($_POST['description'] ?? ''));
        $occurredOn = trim((string)($_POST['occurred_on'] ?? ''));
        if (mb_strlen($title) < 3 || mb_strlen($description) < 5) {
            $errors[] = 'Enter a title and meaningful description.';
        } elseif ($occurredOn !== '' && !validateDate($occurredOn)) {
            $errors[] = 'Enter a valid date.';
        } else {
            dbInsert('student_portfolio_entries', [
                'student_id' => $studentId,
                'entry_type' => $type,
                'title' => $title,
                'description' => $description,
                'occurred_on' => $occurredOn ?: null,
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            setFlash('success', 'Portfolio entry added.');
            redirect(BASE_URL . '/student/portfolio.php');
        }
    }
}
$entries = dbFetchAll(
    'SELECT * FROM student_portfolio_entries WHERE student_id = ? ORDER BY COALESCE(occurred_on, DATE(created_at)) DESC',
    [$studentId]
);
$completedInternships = dbCount('internships', 'student_id = ? AND status = "completed" AND is_deleted = 0', [$studentId]);
require_once dirname(__DIR__) . '/includes/header.php';
?>
<div class="portfolio-page">
    <div class="card"><div class="card-header"><h3><?php echo htmlspecialchars($studentName, ENT_QUOTES, 'UTF-8'); ?> - Internship Portfolio</h3></div><div class="card-body"><p><strong>Course:</strong> <?php echo htmlspecialchars($studentCourse, ENT_QUOTES, 'UTF-8'); ?> · <strong>Completed internships:</strong> <?php echo (int)$completedInternships; ?></p><p><strong>Skills:</strong> <?php echo htmlspecialchars($studentSkills !== '' ? $studentSkills : 'No skills recorded yet', ENT_QUOTES, 'UTF-8'); ?></p></div></div>
    <div class="card"><div class="card-header"><h3>Add portfolio entry</h3></div><div class="card-body">
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div><?php endforeach; ?>
        <form method="POST"><?php echo csrfField(); ?>
            <div class="form-group"><label>Type</label><select name="entry_type" class="form-control"><option value="achievement">Achievement</option><option value="project">Project</option><option value="skill">Skill</option><option value="certificate">Certificate</option><option value="reflection">Reflection</option></select></div>
            <div class="form-group"><label>Title</label><input type="text" name="title" class="form-control" required></div>
            <div class="form-group"><label>Description</label><textarea name="description" class="form-control" rows="4" required></textarea></div>
            <div class="form-group"><label>Date (optional)</label><input type="date" name="occurred_on" class="form-control" value="<?php echo htmlspecialchars($today, ENT_QUOTES, 'UTF-8'); ?>"></div>
            <button type="submit" class="btn btn-primary">Add entry</button>
        </form>
    </div></div>
    <div class="card"><div class="card-header"><h3>My entries</h3></div><div class="card-body">
        <?php if (!$entries): ?><p>No portfolio entries yet.</p><?php endif; ?>
        <?php foreach ($entries as $entry):
            $entryTitle = trim((string)($entry['title'] ?? 'Untitled'));
            $entryType = trim((string)($entry['entry_type'] ?? 'achievement'));
            $entryDescription = trim((string)($entry['description'] ?? ''));
        ?><div style="border-bottom:1px solid #e5e7eb;padding:12px 0;"><strong><?php echo htmlspecialchars($entryTitle, ENT_QUOTES, 'UTF-8'); ?></strong> · <?php echo htmlspecialchars(ucfirst($entryType), ENT_QUOTES, 'UTF-8'); ?><p><?php echo nl2br(htmlspecialchars($entryDescription, ENT_QUOTES, 'UTF-8')); ?></p></div><?php endforeach; ?>
    </div></div>
</div>
