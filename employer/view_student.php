<?php
$pageTitle = 'Student Details';
$pageSubtitle = 'View a student assigned to your company';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'employer');

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

$employer = dbFetchOne(
    "SELECT employer_id FROM employers WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$employer) {
    setFlash('error', 'Employer profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
    exit;
}

$studentId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$student = $studentId > 0 ? dbFetchOne(
    "SELECT s.student_id, s.full_name, s.student_number, s.registration_number,
            s.course, s.email, s.phone, f.faculty_name,
            i.internship_id, i.title AS internship_title, i.status AS internship_status,
            i.start_date, i.end_date
     FROM internships i
     JOIN students s ON s.student_id = i.student_id
     JOIN faculties f ON f.faculty_id = s.faculty_id
     WHERE s.student_id = ? AND i.employer_id = ? AND i.is_deleted = 0
     ORDER BY i.start_date DESC
     LIMIT 1",
    [$studentId, (int)$employer['employer_id']]
) : null;

if (!$student) {
    setFlash('error', 'Student not found in your assigned internships.');
    redirect(BASE_URL . '/employer/my_students.php');
    exit;
}

require_once dirname(__DIR__) . '/includes/header.php';

$studentInitials = '';
foreach (preg_split('/\s+/', trim($student['full_name'])) as $namePart) {
    if ($namePart !== '') {
        $studentInitials .= strtoupper(substr($namePart, 0, 1));
    }
    if (strlen($studentInitials) === 2) {
        break;
    }
}
$statusClass = [
    'pending' => 'pending',
    'in_progress' => 'in-progress',
    'completed' => 'completed',
][$student['internship_status']] ?? 'default';
$statusLabel = ucfirst(str_replace('_', ' ', $student['internship_status']));
?>

<div class="student-detail-page">
    <a class="student-back-link" href="<?php echo BASE_URL; ?>/employer/my_students.php">
        <span aria-hidden="true">&larr;</span> Back to My Students
    </a>

    <section class="student-summary" aria-labelledby="student-name">
        <div class="student-avatar" aria-hidden="true"><?php echo htmlspecialchars($studentInitials); ?></div>
        <div class="student-summary-copy">
            <p class="student-eyebrow">Assigned student</p>
            <h2 id="student-name"><?php echo htmlspecialchars($student['full_name']); ?></h2>
            <p class="student-number">Student number: <?php echo htmlspecialchars($student['student_number']); ?></p>
        </div>
        <span class="internship-status status-<?php echo htmlspecialchars($statusClass); ?>">
            <?php echo htmlspecialchars($statusLabel); ?>
        </span>
    </section>

    <div class="student-detail-grid">
        <section class="student-detail-card" aria-labelledby="student-information-title">
            <div class="student-card-heading">
                <span class="student-card-icon" aria-hidden="true">01</span>
                <div>
                    <h3 id="student-information-title">Student information</h3>
                    <p>Academic and contact details</p>
                </div>
            </div>

            <dl class="student-info-list">
                <div class="student-info-item">
                    <dt>Registration number</dt>
                    <dd><?php echo htmlspecialchars($student['registration_number'] ?: 'Not provided'); ?></dd>
                </div>
                <div class="student-info-item">
                    <dt>Course</dt>
                    <dd><?php echo htmlspecialchars($student['course'] ?: 'Not provided'); ?></dd>
                </div>
                <div class="student-info-item">
                    <dt>Faculty</dt>
                    <dd><?php echo htmlspecialchars($student['faculty_name']); ?></dd>
                </div>
                <div class="student-info-item">
                    <dt>Email address</dt>
                    <dd>
                        <?php if (!empty($student['email'])): ?>
                            <a href="mailto:<?php echo htmlspecialchars($student['email']); ?>"><?php echo htmlspecialchars($student['email']); ?></a>
                        <?php else: ?>
                            Not provided
                        <?php endif; ?>
                    </dd>
                </div>
                <div class="student-info-item">
                    <dt>Phone number</dt>
                    <dd>
                        <?php if (!empty($student['phone'])): ?>
                            <a href="tel:<?php echo htmlspecialchars($student['phone']); ?>"><?php echo htmlspecialchars($student['phone']); ?></a>
                        <?php else: ?>
                            Not provided
                        <?php endif; ?>
                    </dd>
                </div>
            </dl>
        </section>

        <section class="student-detail-card" aria-labelledby="internship-information-title">
            <div class="student-card-heading">
                <span class="student-card-icon" aria-hidden="true">02</span>
                <div>
                    <h3 id="internship-information-title">Internship placement</h3>
                    <p>Placement and internship period</p>
                </div>
            </div>

            <dl class="student-info-list">
                <div class="student-info-item student-info-item-wide">
                    <dt>Placement</dt>
                    <dd><?php echo htmlspecialchars($student['internship_title']); ?></dd>
                </div>
                <div class="student-info-item">
                    <dt>Start date</dt>
                    <dd><?php echo !empty($student['start_date']) ? htmlspecialchars(formatDate($student['start_date'], 'd M Y')) : 'Not set'; ?></dd>
                </div>
                <div class="student-info-item">
                    <dt>End date</dt>
                    <dd><?php echo !empty($student['end_date']) ? htmlspecialchars(formatDate($student['end_date'], 'd M Y')) : 'Not set'; ?></dd>
                </div>
            </dl>

            <div class="placement-note">
                The placement status and dates reflect the latest internship assigned to your company.
            </div>
        </section>
    </div>

    <div class="student-detail-actions">
        <a class="btn btn-secondary" href="<?php echo BASE_URL; ?>/employer/my_students.php">Back to My Students</a>
        <?php if ($student['internship_status'] !== 'completed'): ?>
            <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/employer/evaluate_student.php?student_id=<?php echo (int)$student['student_id']; ?>">Evaluate Student</a>
        <?php endif; ?>
    </div>
</div>

<style>
    .student-detail-page {
        max-width: 1080px;
        margin: 0 auto;
    }

    .student-back-link {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 18px;
        color: var(--secondary-text);
        font-size: 13px;
        font-weight: 600;
        text-decoration: none;
    }

    .student-back-link:hover {
        color: var(--accent-color);
    }

    .student-summary {
        display: flex;
        align-items: center;
        gap: 18px;
        padding: 24px 28px;
        margin-bottom: 20px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-sm);
    }

    .student-avatar {
        display: grid;
        width: 64px;
        height: 64px;
        flex: 0 0 64px;
        place-items: center;
        border-radius: 50%;
        background: var(--accent-light);
        color: var(--accent-dark);
        font-size: 20px;
        font-weight: 700;
    }

    .student-summary-copy {
        min-width: 0;
        flex: 1;
    }

    .student-eyebrow {
        margin: 0 0 4px;
        color: var(--secondary-text);
        font-size: 12px;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
    }

    .student-summary h2 {
        margin: 0;
        color: var(--primary-text);
        font-size: 22px;
        line-height: 1.3;
    }

    .student-number {
        margin: 5px 0 0;
        color: var(--secondary-text);
        font-size: 14px;
    }

    .internship-status {
        flex: 0 0 auto;
        padding: 7px 12px;
        border-radius: 999px;
        font-size: 12px;
        font-weight: 700;
        white-space: nowrap;
    }

    .status-pending {
        background: #FDF7EB;
        color: #8A6D2A;
    }

    .status-in-progress {
        background: #EBF2FA;
        color: #2A4A6F;
    }

    .status-completed {
        background: #EDF7F3;
        color: #2D6B56;
    }

    .status-default {
        background: var(--page-bg);
        color: var(--secondary-text);
    }

    .student-detail-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        align-items: start;
        gap: 20px;
    }

    .student-detail-card {
        min-width: 0;
        padding: 22px 24px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: var(--radius-lg);
        box-shadow: var(--shadow-sm);
    }

    .student-card-heading {
        display: flex;
        align-items: center;
        gap: 12px;
        padding-bottom: 16px;
        border-bottom: 1px solid var(--border-color);
    }

    .student-card-icon {
        display: grid;
        width: 38px;
        height: 38px;
        flex: 0 0 38px;
        place-items: center;
        border-radius: 10px;
        background: var(--accent-light);
        color: var(--accent-dark);
        font-size: 12px;
        font-weight: 700;
    }

    .student-card-heading h3 {
        margin: 0;
        color: var(--primary-text);
        font-size: 16px;
    }

    .student-card-heading p {
        margin: 3px 0 0;
        color: var(--secondary-text);
        font-size: 12px;
    }

    .student-info-list {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0 20px;
        margin: 0;
    }

    .student-info-item {
        min-width: 0;
        padding: 15px 0 13px;
        border-bottom: 1px solid var(--border-color);
    }

    .student-info-item dt {
        margin-bottom: 5px;
        color: var(--secondary-text);
        font-size: 12px;
        font-weight: 500;
    }

    .student-info-item dd {
        margin: 0;
        color: var(--primary-text);
        font-size: 14px;
        font-weight: 600;
        line-height: 1.5;
        overflow-wrap: anywhere;
    }

    .student-info-item dd a {
        color: var(--accent-dark);
        text-decoration: none;
    }

    .student-info-item dd a:hover {
        text-decoration: underline;
    }

    .student-info-item-wide {
        grid-column: 1 / -1;
    }

    .placement-note {
        margin-top: 16px;
        padding: 12px 14px;
        border-radius: var(--radius-md);
        background: var(--page-bg);
        color: var(--secondary-text);
        font-size: 12px;
        line-height: 1.6;
    }

    .student-detail-actions {
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 20px;
    }

    @media (max-width: 760px) {
        .student-detail-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 520px) {
        .student-summary {
            align-items: flex-start;
            flex-wrap: wrap;
            padding: 20px;
        }

        .student-summary h2 {
            font-size: 19px;
        }

        .internship-status {
            margin-left: 82px;
        }

        .student-detail-card {
            padding: 18px;
        }

        .student-info-list {
            grid-template-columns: 1fr;
        }

        .student-info-item-wide {
            grid-column: auto;
        }

        .student-detail-actions {
            flex-direction: column-reverse;
        }

        .student-detail-actions .btn {
            justify-content: center;
        }
    }
</style>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
