<?php
// admin/evaluations/view_evaluation.php - View evaluation
// Scoped: a faculty admin can only view evaluations from students in
// their own faculty. Cross-faculty access by URL is blocked.

$pageTitle = 'View Evaluation';
$pageSubtitle = 'Detailed view of internship evaluation';

define('REQUIRE_LOGIN', true);
define('REQUIRE_ADMIN', true);

require_once dirname(__DIR__, 2) . '/config/config.php';
require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/functions.php';
require_once dirname(__DIR__, 2) . '/includes/auth_check.php';
require_once dirname(__DIR__, 2) . '/includes/industry_assessment.php';
require_once dirname(__DIR__, 2) . '/includes/evaluation_form_templates.php';

$facultyScope = getFacultyScope();

$evaluationId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($evaluationId <= 0) {
    setFlash('error', 'Invalid evaluation ID.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

$evaluation = dbFetchOne(
    "SELECT e.*,
            s.full_name as student_name,
            s.student_number,
            s.course,
            s.faculty_id,
            s.email as student_email,
            s.phone as student_phone,
            s.resume_path,
            f.faculty_name,
            emp.company_name,
            emp.contact_name as employer_contact,
            emp.contact_email as employer_email,
            emp.contact_phone as employer_phone,
            i.title as internship_title,
            i.start_date,
            i.end_date,
            i.location,
            i.supervisor_name,
            i.supervisor_email,
            u.email as approved_by_email
     FROM evaluations e
     JOIN students s ON e.student_id = s.student_id
     JOIN faculties f ON s.faculty_id = f.faculty_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     JOIN internships i ON e.internship_id = i.internship_id
     LEFT JOIN users u ON e.approved_by = u.user_id
     WHERE e.evaluation_id = ?",
    [$evaluationId]
);

if (!$evaluation) {
    setFlash('error', 'Evaluation not found.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

// ============================================
// Faculty scope guard
// ============================================
if ($facultyScope !== null && (int)$evaluation['faculty_id'] !== (int)$facultyScope) {
    setFlash('error', 'You do not have permission to view that evaluation.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}
if ($evaluation['status'] === 'draft') {
    setFlash('error', 'Evaluation not found.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}
if (isMainAdmin() && $evaluation['status'] !== 'approved') {
    setFlash('error', 'Only faculty-approved evaluations are available to main administrators.');
    redirect(BASE_URL . '/admin/evaluations/list_evaluations.php');
    exit;
}

$auditLogs = getAuditLogs('evaluation', $evaluationId);
$formRevision = evaluationFormGetById('employer', $evaluation['form_template_id'] ?? null);
$hasDynamicIndustryScores = !empty($evaluation['assessment_responses_json']);
$industryScores = $hasDynamicIndustryScores
    ? evaluationFormDecodeScores($evaluation['assessment_responses_json'], $formRevision['template'])
    : decodeIndustryAssessment($evaluation['assessment_scores'] ?? null);
$industryTotal = isset($evaluation['assessment_total_score']) && $evaluation['assessment_total_score'] !== null
    ? (float)$evaluation['assessment_total_score']
    : ($industryScores !== null ? industryAssessmentTotal($industryScores) : null);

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

function getScoreColor($score) {
    if ($score >= 4) return '#7FB69E';
    if ($score >= 3) return '#E4B75B';
    return '#D08770';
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

$overallScore = round((float)$evaluation['overall_score'], 2);
$rating       = getOverallRating($overallScore);
$grade        = getGrade($overallScore);
$totalScore   = $evaluation['score_performance']
              + $evaluation['score_communication']
              + $evaluation['score_initiative']
              + $evaluation['score_teamwork']
              + $evaluation['score_professionalism'];
$totalScoreMax = 25;

require_once dirname(__DIR__, 2) . '/includes/header.php';
?>

<div class="view-evaluation-page">

    <!-- Page Actions -->
    <div class="page-actions-top">
        <div class="action-group">
            <a href="<?php echo BASE_URL; ?>/admin/evaluations/list_evaluations.php" class="btn btn-secondary">
                ← Back to List
            </a>

            <?php if ($evaluation['status'] === 'pending' && !isMainAdmin()): ?>
                <a href="<?php echo BASE_URL; ?>/admin/evaluations/approve_evaluation.php?id=<?php echo (int)$evaluationId; ?>"
                   class="btn btn-primary">
                     Review & Approve
                </a>
            <?php endif; ?>

            <?php if ($evaluation['status'] === 'approved'): ?>
                <a href="<?php echo BASE_URL; ?>/admin/evaluations/download_evaluation_pdf.php?id=<?php echo (int)$evaluationId; ?>"
                   class="btn btn-success">
                     Download PDF
                </a>
            <?php endif; ?>
        </div>
    </div>

    <!-- Status Banner -->
    <div class="status-banner <?php echo htmlspecialchars($evaluation['status']); ?>">
        <div class="banner-content">
            <div class="banner-title">Status: <?php echo ucfirst(htmlspecialchars($evaluation['status'])); ?></div>
            <?php if ($evaluation['status'] === 'pending'): ?>
                <div class="banner-subtitle">This evaluation is awaiting review by an administrator.</div>
            <?php elseif ($evaluation['status'] === 'approved'): ?>
                <div class="banner-subtitle">
                    Approved by <?php echo htmlspecialchars($evaluation['approved_by_email'] ?? 'Administrator'); ?>
                    on <?php echo formatDate($evaluation['approved_at'], 'd M Y H:i'); ?>
                </div>
            <?php else: ?>
                <div class="banner-subtitle">This evaluation has been rejected.</div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Details Grid -->
    <div class="details-grid">

        <div class="card detail-card">
            <div class="card-header">
                <h3 class="card-title">‍ Student Information</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Full Name</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['student_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Student Number</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['student_number']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Course</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['course']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Faculty</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['faculty_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($evaluation['student_email']); ?>">
                            <?php echo htmlspecialchars($evaluation['student_email']); ?>
                        </a>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['student_phone']); ?></span>
                </div>
                <?php if (!empty($evaluation['resume_path'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Resume</span>
                    <span class="detail-value">
                        <a href="<?php echo PUBLIC_URL; ?>/uploads/resumes/<?php echo rawurlencode($evaluation['resume_path']); ?>"
                           target="_blank" class="btn btn-sm btn-secondary">
                             View Resume
                        </a>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="card detail-card">
            <div class="card-header">
                <h3 class="card-title"> Internship Information</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Title</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['internship_title']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Company</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['company_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Location</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['location'] ?? ''); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Period</span>
                    <span class="detail-value">
                        <?php echo formatDate($evaluation['start_date']); ?> - <?php echo formatDate($evaluation['end_date']); ?>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Supervisor</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['supervisor_name'] ?? ''); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Supervisor Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($evaluation['supervisor_email'] ?? ''); ?>">
                            <?php echo htmlspecialchars($evaluation['supervisor_email'] ?? ''); ?>
                        </a>
                    </span>
                </div>
            </div>
        </div>

        <div class="card detail-card">
            <div class="card-header">
                <h3 class="card-title"> Employer Information</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Company</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['company_name']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Contact Name</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['employer_contact']); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Contact Email</span>
                    <span class="detail-value">
                        <a href="mailto:<?php echo htmlspecialchars($evaluation['employer_email']); ?>">
                            <?php echo htmlspecialchars($evaluation['employer_email']); ?>
                        </a>
                    </span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Contact Phone</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['employer_phone']); ?></span>
                </div>
            </div>
        </div>

        <div class="card detail-card">
            <div class="card-header">
                <h3 class="card-title"> Evaluation Information</h3>
            </div>
            <div class="card-body">
                <div class="detail-row">
                    <span class="detail-label">Evaluation Date</span>
                    <span class="detail-value"><?php echo formatDate($evaluation['evaluation_date'], 'd M Y'); ?></span>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Submitted Date</span>
                    <span class="detail-value"><?php echo formatDateTime($evaluation['submitted_at']); ?></span>
                </div>
                <?php if ($evaluation['status'] === 'approved'): ?>
                <div class="detail-row">
                    <span class="detail-label">Approved Date</span>
                    <span class="detail-value"><?php echo formatDateTime($evaluation['approved_at']); ?></span>
                </div>
                <?php endif; ?>
                <?php if (!empty($evaluation['attachment_path'])): ?>
                <div class="detail-row">
                    <span class="detail-label">Attachment</span>
                    <span class="detail-value">
                        <a href="<?php echo BASE_URL; ?>/evaluation_document.php?id=<?php echo (int)$evaluation['evaluation_id']; ?>&amp;type=attachment"
                           target="_blank" class="btn btn-sm btn-secondary">
                             View Attachment
                        </a>
                    </span>
                </div>
                <?php endif; ?>
                <?php if (!empty($evaluation['pdf_path'])): ?>
                <div class="detail-row">
                    <span class="detail-label">PDF Document</span>
                    <span class="detail-value">
                        <a href="<?php echo BASE_URL; ?>/evaluation_document.php?id=<?php echo (int)$evaluation['evaluation_id']; ?>&amp;type=pdf"
                           target="_blank" class="btn btn-sm btn-success">
                             View PDF
                        </a>
                    </span>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="card scores-card">
        <div class="card-header">
            <h3 class="card-title"><?php echo $industryScores !== null
                ? htmlspecialchars($formRevision['template']['title'])
                : 'Evaluation Scores'; ?></h3>
            <span class="card-subtitle">
                <?php echo $industryScores !== null
                    ? 'Total Score: ' . (int)$industryTotal . ' / 40'
                    : 'Overall Rating: ' . htmlspecialchars($rating); ?>
            </span>
        </div>
        <div class="card-body">
            <?php if ($industryScores !== null): ?>
                <p><?php echo htmlspecialchars($formRevision['template']['instructions']); ?></p>
            <?php endif; ?>
            <?php if ($industryScores !== null): ?>
                <div class="table-wrapper">
                    <table class="assessment-table">
                        <thead><tr><th>Section</th><th>Maximum marks</th><th>Score</th></tr></thead>
                        <tbody>
                        <?php foreach ($formRevision['template']['criteria'] as $criterion):
                            $score = $industryScores[$criterion['id']] ?? null;
                            $maximum = $hasDynamicIndustryScores ? (float)$criterion['max_marks'] : 4;
                        ?>
                            <tr>
                                <th scope="row">
                                    <?php echo htmlspecialchars($criterion['label']); ?>
                                    <?php if ($criterion['description'] !== ''): ?><small><?php echo htmlspecialchars($criterion['description']); ?></small><?php endif; ?>
                                </th>
                                <td><?php echo htmlspecialchars((string)$maximum); ?></td>
                                <td><?php echo $score === null ? 'Not tested' : htmlspecialchars((string)$score); ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr><th colspan="2">Total Score</th><th><?php echo number_format((float)$industryTotal, 2); ?> / 40</th></tr></tfoot>
                    </table>
                </div>
                <div class="detail-row">
                    <span class="detail-label">Supervisor Sign &amp; Stamp</span>
                    <span class="detail-value"><?php echo htmlspecialchars($evaluation['supervisor_signature'] ?? ''); ?></span>
                </div>
            <?php else: ?>
            <div class="scores-grid">
                <?php
                $scoreFields = [
                    'score_performance'     => 'Performance',
                    'score_communication'   => 'Communication',
                    'score_initiative'      => 'Initiative',
                    'score_teamwork'        => 'Teamwork',
                    'score_professionalism' => 'Professionalism',
                ];
                foreach ($scoreFields as $field => $label):
                    $val = (int)$evaluation[$field];
                ?>
                <div class="score-item">
                    <div class="score-header">
                        <span class="score-label"><?php echo $label; ?></span>
                        <span class="score-value"><?php echo $val; ?>/5</span>
                    </div>
                    <div class="score-bar">
                        <div class="score-fill" style="width: <?php echo ($val / 5) * 100; ?>%; background: <?php echo getScoreColor($val); ?>;"></div>
                    </div>
                    <div class="score-description"><?php echo getScoreDescription($val); ?></div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="overall-summary">
                <div class="summary-item">
                    <span class="summary-label">Total Score</span>
                    <span class="summary-value"><?php echo $totalScore; ?> / <?php echo $totalScoreMax; ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Overall Average</span>
                    <span class="summary-value overall-score"><?php echo number_format($overallScore, 2); ?> / 5.00</span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Grade</span>
                    <span class="summary-value grade-badge"><?php echo $grade; ?></span>
                </div>
                <div class="summary-item">
                    <span class="summary-label">Rating</span>
                    <span class="summary-value rating-badge"><?php echo $rating; ?></span>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($industryScores === null): ?>
    <div class="card comments-card">
        <div class="card-header">
            <h3 class="card-title"> Supervisor Comments</h3>
        </div>
        <div class="card-body">
            <div class="comments-box">
                <?php echo nl2br(htmlspecialchars($evaluation['comments'] ?? '')); ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($auditLogs)): ?>
    <div class="card audit-card">
        <div class="card-header">
            <h3 class="card-title"> Audit Log</h3>
        </div>
        <div class="card-body">
            <div class="audit-list">
                <?php foreach ($auditLogs as $log): ?>
                    <div class="audit-item">
                        <div class="audit-icon">
                            <?php
                            if (strpos($log['action'], 'created') !== false) echo '';
                            elseif (strpos($log['action'], 'approved') !== false) echo '';
                            elseif (strpos($log['action'], 'rejected') !== false) echo '';
                            elseif (strpos($log['action'], 'updated') !== false) echo '';
                            else echo '';
                            ?>
                        </div>
                        <div class="audit-content">
                            <div class="audit-message">
                                <strong><?php echo htmlspecialchars($log['actor_email'] ?? 'System'); ?></strong>
                                <?php echo htmlspecialchars(str_replace('_', ' ', $log['action'])); ?>
                                <?php if (!empty($log['details'])): ?>
                                    <span class="audit-detail">- <?php echo htmlspecialchars($log['details']); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="audit-time"><?php echo formatDateTime($log['created_at']); ?></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>

<style>
    .view-evaluation-page { max-width: 1200px; margin: 0 auto; }

    .page-actions-top {
        display: flex; justify-content: space-between;
        margin-bottom: 20px; flex-wrap: wrap; gap: 10px;
    }
    .action-group { display: flex; gap: 10px; flex-wrap: wrap; }

    .status-banner {
        display: flex; align-items: center; gap: 16px;
        padding: 16px 20px; border-radius: 12px;
        margin-bottom: 24px; border-left: 4px solid transparent;
    }
    .status-banner.pending  { background: #FDF7EB; border-left-color: #E4B75B; }
    .status-banner.approved { background: #EDF7F3; border-left-color: #7FB69E; }
    .status-banner.rejected { background: #FDF0ED; border-left-color: #D08770; }

    .banner-content { flex: 1; }
    .banner-title { font-size: 18px; font-weight: 700; color: var(--primary-text); }
    .banner-subtitle { font-size: 14px; color: var(--secondary-text); margin-top: 2px; }

    .details-grid {
        display: grid; grid-template-columns: 1fr 1fr;
        gap: 20px; margin-bottom: 20px;
    }

    .card {
        background: var(--card-bg); border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        margin-bottom: 20px; overflow: hidden;
    }
    .card-header {
        display: flex; justify-content: space-between; align-items: center;
        padding: 16px 20px; border-bottom: 1px solid var(--border-color);
        background: var(--page-bg); flex-wrap: wrap; gap: 8px;
    }
    .card-title { font-size: 16px; font-weight: 600; color: var(--primary-text); margin: 0; }
    .card-subtitle { font-size: 13px; color: var(--secondary-text); }
    .card-body { padding: 16px 20px; }

    .detail-row {
        display: flex; padding: 6px 0;
        border-bottom: 1px solid var(--border-color); font-size: 14px;
    }
    .detail-row:last-child { border-bottom: none; }
    .detail-label { color: var(--secondary-text); font-weight: 500; min-width: 140px; flex-shrink: 0; }
    .detail-value { color: var(--primary-text); font-weight: 500; }
    .detail-value a { color: var(--accent-color); text-decoration: none; }
    .detail-value a:hover { text-decoration: underline; }

    .scores-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px; }
    .score-item { padding: 12px 16px; background: var(--page-bg); border-radius: 8px; border: 1px solid var(--border-color); }
    .score-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 6px; }
    .score-label { font-size: 13px; font-weight: 600; color: var(--secondary-text); text-transform: uppercase; letter-spacing: 0.3px; }
    .score-value { font-size: 18px; font-weight: 700; color: var(--primary-text); }
    .score-bar { width: 100%; height: 8px; background: var(--border-color); border-radius: 4px; overflow: hidden; margin-bottom: 4px; }
    .score-fill { height: 100%; border-radius: 4px; transition: width 0.6s ease; }
    .score-description { font-size: 12px; color: var(--secondary-text); }

    .overall-summary {
        display: grid; grid-template-columns: repeat(4, 1fr);
        gap: 16px; padding-top: 16px;
        border-top: 2px solid var(--border-color);
    }
    .summary-item { text-align: center; padding: 8px; border-radius: 8px; background: var(--page-bg); }
    .summary-label { display: block; font-size: 12px; color: var(--secondary-text); text-transform: uppercase; letter-spacing: 0.3px; margin-bottom: 4px; }
    .summary-value { font-size: 18px; font-weight: 700; color: var(--primary-text); }
    .overall-score { color: var(--accent-color); font-size: 22px; }
    .grade-badge {
        display: inline-block; background: var(--accent-color); color: white;
        padding: 2px 16px; border-radius: 4px; font-size: 20px;
    }
    .rating-badge {
        display: inline-block; background: #EBF2FA; color: var(--accent-color);
        padding: 2px 16px; border-radius: 4px; font-size: 16px;
    }

    .comments-box {
        padding: 16px; background: var(--page-bg); border-radius: 8px;
        border: 1px solid var(--border-color); font-size: 14px;
        line-height: 1.8; color: var(--primary-text); min-height: 80px;
    }

    .audit-list { display: flex; flex-direction: column; gap: 4px; }
    .audit-item {
        display: flex; align-items: flex-start; gap: 12px;
        padding: 8px 12px; border-radius: 6px; transition: all 0.2s ease;
    }
    .audit-item:hover { background: var(--page-bg); }
    .audit-icon { font-size: 18px; flex-shrink: 0; width: 32px; text-align: center; }
    .audit-content { flex: 1; min-width: 0; }
    .audit-message { font-size: 14px; color: var(--primary-text); }
    .audit-message strong { color: var(--accent-color); }
    .audit-detail { color: var(--secondary-text); font-size: 13px; }
    .audit-time { font-size: 12px; color: var(--secondary-text); margin-top: 2px; }

    .btn {
        display: inline-flex; align-items: center; gap: 6px;
        padding: 8px 18px; border-radius: 8px;
        font-size: 14px; font-weight: 500;
        text-decoration: none; border: 1px solid transparent;
        cursor: pointer; transition: all 0.2s ease;
        font-family: inherit; line-height: 1.4;
    }
    .btn-primary   { background: var(--accent-color); color: white; border-color: var(--accent-color); }
    .btn-primary:hover { background: var(--accent-dark); border-color: var(--accent-dark); color: white; }
    .btn-secondary { background: var(--page-bg); color: var(--primary-text); border-color: var(--border-color); }
    .btn-secondary:hover { background: var(--border-color); }
    .btn-success   { background: var(--success); color: white; border-color: var(--success); }
    .btn-success:hover { background: #6BA68C; border-color: #6BA68C; }
    .btn-sm { padding: 4px 12px; font-size: 12px; }

    @media (max-width: 1024px) {
        .details-grid { grid-template-columns: 1fr; }
        .scores-grid { grid-template-columns: 1fr; }
        .overall-summary { grid-template-columns: repeat(2, 1fr); }
    }
    @media (max-width: 768px) {
        .page-actions-top { flex-direction: column; }
        .action-group { width: 100%; }
        .action-group .btn { flex: 1; justify-content: center; }
        .detail-row { flex-direction: column; gap: 2px; padding: 8px 0; }
        .detail-label { min-width: auto; }
        .overall-summary { grid-template-columns: 1fr 1fr; gap: 10px; }
        .summary-value { font-size: 16px; }
        .overall-score { font-size: 18px; }
        .status-banner { flex-direction: column; text-align: center; }
    }
    @media (max-width: 480px) {
        .overall-summary { grid-template-columns: 1fr; }
        .card-header { flex-direction: column; align-items: flex-start; }
        .card-body { padding: 12px 14px; }
        .score-value { font-size: 16px; }
    }
</style>

<style>
.assessment-table{width:100%;border-collapse:collapse}.assessment-table th,.assessment-table td{text-align:left;padding:10px;border-bottom:1px solid var(--border-color)}.assessment-table tfoot th{font-weight:700}
</style>

<?php require_once dirname(__DIR__, 2) . '/includes/footer.php'; ?>