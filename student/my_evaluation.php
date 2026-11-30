<?php
// student/my_evaluation.php - View student's evaluation

// Define page title
$pageTitle = 'My Evaluation';
$pageSubtitle = 'View your internship evaluation';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// Get student details
$student = dbFetchOne(
    "SELECT student_id, full_name, student_number, course, email, phone, faculty_id 
     FROM students 
     WHERE user_id = ?",
    [$_SESSION['user_id']]
);

if (!$student) {
    setFlash('error', 'Student profile not found.');
    redirect(BASE_URL . '/auth/logout.php');
}

$studentId = $student['student_id'];

// Get evaluation
$evaluation = dbFetchOne(
    "SELECT e.evaluation_id, e.status, e.submitted_at, e.evaluation_date,
            NULL AS attachment_path, NULL AS pdf_path,
            i.title AS internship_title, i.start_date, i.end_date,
            i.location, i.supervisor_name, i.supervisor_email,
            emp.company_name, emp.contact_name AS employer_contact,
            emp.contact_email AS employer_email, emp.contact_phone AS employer_phone
     FROM evaluations e
     JOIN internships i ON e.internship_id = i.internship_id
     JOIN employers emp ON e.employer_id = emp.employer_id
     WHERE e.student_id = ?
     ORDER BY e.submitted_at DESC
     LIMIT 1",
    [$studentId]
);
$industryScores = null;

// Helper functions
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

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- MY EVALUATION -->
<!-- ============================================ -->

<div class="my-evaluation-page">
    
    <?php if ($evaluation && $evaluation['status'] === 'approved'): ?>
        <div class="card scores-card">
            <div class="card-header">
                <h3 class="card-title">Evaluation status</h3>
            </div>
            <div class="card-body">
                <p>An evaluation has been submitted. Results are confidential and available only to authorized faculty and university administrators.</p>
            </div>
        </div>
    <?php elseif ($evaluation && in_array($evaluation['status'], ['pending', 'rejected'], true)): ?>
        
        <!-- Status Banner -->
        <div class="status-banner <?php echo $evaluation['status']; ?>">
            <div class="banner-icon">
                <?php if ($evaluation['status'] === 'pending'): ?>
                    ⏳
                <?php elseif ($evaluation['status'] === 'approved'): ?>
                    
                <?php else: ?>
                    
                <?php endif; ?>
            </div>
            <div class="banner-content">
                <div class="banner-title">Status: <?php echo ucfirst($evaluation['status']); ?></div>
                <?php if ($evaluation['status'] === 'pending'): ?>
                    <div class="banner-subtitle">Your evaluation has been submitted to the faculty administrator for review. Results are not available to students.</div>
                <?php elseif ($evaluation['status'] === 'approved'): ?>
                    <div class="banner-subtitle">
                        Approved by <?php echo htmlspecialchars($evaluation['approved_by_email'] ?? 'Administrator'); ?> 
                        on <?php echo formatDate($evaluation['approved_at'], 'd M Y H:i'); ?>
                    </div>
                <?php else: ?>
                    <div class="banner-subtitle">Your evaluation has been rejected. Please contact the administrator for more information.</div>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Evaluation Details -->
        <div class="details-grid">
            
            <!-- Internship Information -->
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
                        <span class="detail-value"><?php echo htmlspecialchars($evaluation['location']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Period</span>
                        <span class="detail-value">
                            <?php echo formatDate($evaluation['start_date']); ?> - <?php echo formatDate($evaluation['end_date']); ?>
                        </span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Supervisor</span>
                        <span class="detail-value"><?php echo htmlspecialchars($evaluation['supervisor_name']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Supervisor Email</span>
                        <span class="detail-value">
                            <a href="mailto:<?php echo htmlspecialchars($evaluation['supervisor_email']); ?>">
                                <?php echo htmlspecialchars($evaluation['supervisor_email']); ?>
                            </a>
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- Employer Information -->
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
                        <span class="detail-label">Contact Person</span>
                        <span class="detail-value"><?php echo htmlspecialchars($evaluation['employer_contact']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Email</span>
                        <span class="detail-value">
                            <a href="mailto:<?php echo htmlspecialchars($evaluation['employer_email']); ?>">
                                <?php echo htmlspecialchars($evaluation['employer_email']); ?>
                            </a>
                        </span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Phone</span>
                        <span class="detail-value"><?php echo htmlspecialchars($evaluation['employer_phone']); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Evaluation Date</span>
                        <span class="detail-value"><?php echo formatDate($evaluation['evaluation_date'], 'd M Y'); ?></span>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Submitted</span>
                        <span class="detail-value"><?php echo formatDateTime($evaluation['submitted_at']); ?></span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Evaluation Scores -->
        <div class="card scores-card">
            <div class="card-header">
                <h3 class="card-title">⭐ Evaluation Scores</h3>
                <?php if ($evaluation['status'] === 'approved'): ?>
                    <span class="card-subtitle">
                        <?php if ($industryScores !== null): ?>
                            Total Score: <?php echo (int)$industryTotal; ?> / 40
                        <?php else: ?>
                            Overall Rating: <?php echo getOverallRating(round($evaluation['overall_score'], 2)); ?>
                        <?php endif; ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php if ($evaluation['status'] === 'pending'): ?>
                    <div class="pending-message">
                        <span class="pending-icon">⏳</span>
                        <div>
                            <h4>Evaluation Received, Pending Review</h4>
                            <p>Your evaluation has been submitted by the employer and is awaiting review by the administrator. 
                               Evaluation results are confidential and are not available to students.</p>
                        </div>
                    </div>
                <?php elseif ($evaluation['status'] === 'rejected'): ?>
                    <div class="rejected-message">
                        <span class="rejected-icon"></span>
                        <div>
                            <h4>Evaluation Rejected</h4>
                            <p>Your evaluation has been rejected. Please contact the administrator for more information.</p>
                        </div>
                    </div>
                <?php else: ?>
                    <?php if ($industryScores !== null): ?>
                    <div class="assessment-table-wrapper">
                        <table class="assessment-table">
                            <thead><tr><th>Objective</th><th>Rating</th></tr></thead>
                            <tbody>
                            <?php foreach (industryAssessmentObjectives() as $objective => $label): ?>
                                <tr>
                                    <th scope="row"><?php echo htmlspecialchars($label); ?></th>
                                    <td><?php echo $industryScores[$objective] === null ? 'Not tested' : (int)$industryScores[$objective] . ' / 4'; ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot><tr><th>Total Score</th><th><?php echo (int)$industryTotal; ?> / 40</th></tr></tfoot>
                        </table>
                    </div>
                    <div class="detail-row">
                        <span class="detail-label">Supervisor Sign &amp; Stamp</span>
                        <span class="detail-value"><?php echo htmlspecialchars($evaluation['supervisor_signature'] ?? ''); ?></span>
                    </div>
                    <?php else: ?>
                    <!-- Scores Grid -->
                    <div class="scores-grid">
                        <div class="score-item">
                            <div class="score-header">
                                <span class="score-label">Performance</span>
                                <span class="score-value"><?php echo $evaluation['score_performance']; ?>/5</span>
                            </div>
                            <div class="score-bar">
                                <div class="score-fill" style="width: <?php echo ($evaluation['score_performance'] / 5) * 100; ?>%; background: <?php echo getScoreColor($evaluation['score_performance']); ?>;"></div>
                            </div>
                            <div class="score-description"><?php echo getScoreDescription($evaluation['score_performance']); ?></div>
                        </div>
                        
                        <div class="score-item">
                            <div class="score-header">
                                <span class="score-label">Communication</span>
                                <span class="score-value"><?php echo $evaluation['score_communication']; ?>/5</span>
                            </div>
                            <div class="score-bar">
                                <div class="score-fill" style="width: <?php echo ($evaluation['score_communication'] / 5) * 100; ?>%; background: <?php echo getScoreColor($evaluation['score_communication']); ?>;"></div>
                            </div>
                            <div class="score-description"><?php echo getScoreDescription($evaluation['score_communication']); ?></div>
                        </div>
                        
                        <div class="score-item">
                            <div class="score-header">
                                <span class="score-label">Initiative</span>
                                <span class="score-value"><?php echo $evaluation['score_initiative']; ?>/5</span>
                            </div>
                            <div class="score-bar">
                                <div class="score-fill" style="width: <?php echo ($evaluation['score_initiative'] / 5) * 100; ?>%; background: <?php echo getScoreColor($evaluation['score_initiative']); ?>;"></div>
                            </div>
                            <div class="score-description"><?php echo getScoreDescription($evaluation['score_initiative']); ?></div>
                        </div>
                        
                        <div class="score-item">
                            <div class="score-header">
                                <span class="score-label">Teamwork</span>
                                <span class="score-value"><?php echo $evaluation['score_teamwork']; ?>/5</span>
                            </div>
                            <div class="score-bar">
                                <div class="score-fill" style="width: <?php echo ($evaluation['score_teamwork'] / 5) * 100; ?>%; background: <?php echo getScoreColor($evaluation['score_teamwork']); ?>;"></div>
                            </div>
                            <div class="score-description"><?php echo getScoreDescription($evaluation['score_teamwork']); ?></div>
                        </div>
                        
                        <div class="score-item">
                            <div class="score-header">
                                <span class="score-label">Professionalism</span>
                                <span class="score-value"><?php echo $evaluation['score_professionalism']; ?>/5</span>
                            </div>
                            <div class="score-bar">
                                <div class="score-fill" style="width: <?php echo ($evaluation['score_professionalism'] / 5) * 100; ?>%; background: <?php echo getScoreColor($evaluation['score_professionalism']); ?>;"></div>
                            </div>
                            <div class="score-description"><?php echo getScoreDescription($evaluation['score_professionalism']); ?></div>
                        </div>
                    </div>
                    
                    <!-- Overall Score Summary -->
                    <?php
                    $overallScore = round($evaluation['overall_score'], 2);
                    $totalScore = $evaluation['score_performance'] + 
                                  $evaluation['score_communication'] + 
                                  $evaluation['score_initiative'] + 
                                  $evaluation['score_teamwork'] + 
                                  $evaluation['score_professionalism'];
                    $totalScoreMax = 25;
                    $rating = getOverallRating($overallScore);
                    $grade = getGrade($overallScore);
                    ?>
                    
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
                <?php endif; ?>
            </div>
        </div>
        
        <?php if ($industryScores === null): ?>
        <!-- Supervisor Comments -->
        <div class="card comments-card">
            <div class="card-header">
                <h3 class="card-title"> Supervisor Comments</h3>
            </div>
            <div class="card-body">
                <?php if ($evaluation['status'] === 'approved'): ?>
                    <div class="comments-box">
                        <?php echo nl2br(htmlspecialchars($evaluation['comments'])); ?>
                    </div>
                <?php elseif ($evaluation['status'] === 'pending'): ?>
                    <div class="comments-pending">
                        <p>Comments will be visible once the evaluation is approved.</p>
                    </div>
                <?php else: ?>
                    <div class="comments-rejected">
                        <p>Comments are not available for rejected evaluations.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
        
        <!-- Attachment -->
        <?php if ($evaluation['attachment_path'] && $evaluation['status'] === 'approved'): ?>
            <div class="card attachment-card">
                <div class="card-header">
                    <h3 class="card-title"> Attachment</h3>
                </div>
                <div class="card-body">
                    <a href="<?php echo BASE_URL; ?>/evaluation_document.php?id=<?php echo (int)$evaluation['evaluation_id']; ?>&amp;type=attachment" 
                       target="_blank" class="btn btn-secondary">
                         View Attachment
                    </a>
                </div>
            </div>
        <?php endif; ?>
        
        <!-- PDF Download (Approved Only) -->
        <?php if ($evaluation['status'] === 'approved'): ?>
            <div class="card download-card">
                <div class="card-header">
                    <h3 class="card-title"> Official Evaluation PDF</h3>
                </div>
                <div class="card-body">
                    <?php if ($evaluation['pdf_path']): ?>
                        <a href="<?php echo BASE_URL; ?>/evaluation_document.php?id=<?php echo (int)$evaluation['evaluation_id']; ?>&amp;type=pdf" 
                           target="_blank" class="btn btn-success">
                             Download Official PDF
                        </a>
                        <p class="download-note">This is the official university-issued evaluation document.</p>
                    <?php else: ?>
                        <p>PDF not yet generated. Please check back later.</p>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>
        
    <?php else: ?>
        <!-- No Evaluation -->
        <div class="empty-state">
            <div class="empty-icon"></div>
            <h3>No Evaluation Found</h3>
            <p>You haven't received any evaluation yet.</p>
            <p class="text-muted">Your evaluation will appear here once your employer submits it and it is approved by the administrator.</p>
        </div>
    <?php endif; ?>
</div>

<style>
.assessment-table-wrapper{overflow-x:auto}.assessment-table{width:100%;border-collapse:collapse}.assessment-table th,.assessment-table td{text-align:left;padding:10px;border-bottom:1px solid var(--border-color)}.assessment-table tfoot th{font-weight:700}
</style>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       MY EVALUATION PAGE
       ========================================== */
    .my-evaluation-page {
        max-width: 1000px;
        margin: 0 auto;
    }
    
    /* ==========================================
       STATUS BANNER
       ========================================== */
    .status-banner {
        display: flex;
        align-items: center;
        gap: 16px;
        padding: 16px 20px;
        border-radius: 12px;
        margin-bottom: 24px;
        border-left: 4px solid transparent;
    }
    
    .status-banner.pending {
        background: #FDF7EB;
        border-left-color: #E4B75B;
    }
    
    .status-banner.approved {
        background: #EDF7F3;
        border-left-color: #7FB69E;
    }
    
    .status-banner.rejected {
        background: #FDF0ED;
        border-left-color: #D08770;
    }
    
    .banner-icon {
        font-size: 32px;
        flex-shrink: 0;
    }
    
    .banner-content {
        flex: 1;
    }
    
    .banner-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-text);
    }
    
    .banner-subtitle {
        font-size: 14px;
        color: var(--secondary-text);
        margin-top: 2px;
    }
    
    /* ==========================================
       DETAILS GRID
       ========================================== */
    .details-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }
    
    /* ==========================================
       CARD
       ========================================== */
    .card {
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
        box-shadow: 0 1px 3px rgba(0,0,0,0.06);
        overflow: hidden;
        margin-bottom: 20px;
    }
    
    .card-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 14px 20px;
        border-bottom: 1px solid var(--border-color);
        background: var(--page-bg);
        flex-wrap: wrap;
        gap: 8px;
    }
    
    .card-title {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
    }
    
    .card-subtitle {
        font-size: 13px;
        color: var(--secondary-text);
    }
    
    .card-body {
        padding: 16px 20px;
    }
    
    /* ==========================================
       DETAIL ROWS
       ========================================== */
    .detail-row {
        display: flex;
        justify-content: space-between;
        padding: 6px 0;
        border-bottom: 1px solid var(--border-color);
        font-size: 14px;
    }
    
    .detail-row:last-child {
        border-bottom: none;
    }
    
    .detail-label {
        color: var(--secondary-text);
        font-weight: 500;
    }
    
    .detail-value {
        color: var(--primary-text);
        font-weight: 500;
        text-align: right;
    }
    
    .detail-value a {
        color: var(--accent-color);
        text-decoration: none;
    }
    
    .detail-value a:hover {
        text-decoration: underline;
    }
    
    /* ==========================================
       SCORES
       ========================================== */
    .pending-message,
    .rejected-message {
        display: flex;
        gap: 16px;
        align-items: flex-start;
        padding: 16px;
        border-radius: 8px;
    }
    
    .pending-message {
        background: #FDF7EB;
        border: 1px solid #E4B75B;
    }
    
    .rejected-message {
        background: #FDF0ED;
        border: 1px solid #D08770;
    }
    
    .pending-icon,
    .rejected-icon {
        font-size: 28px;
        flex-shrink: 0;
    }
    
    .pending-message h4,
    .rejected-message h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }
    
    .pending-message p,
    .rejected-message p {
        font-size: 14px;
        color: var(--secondary-text);
        margin: 0;
    }
    
    .scores-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 16px;
        margin-bottom: 20px;
    }
    
    .score-item {
        padding: 12px 16px;
        background: var(--page-bg);
        border-radius: 8px;
        border: 1px solid var(--border-color);
    }
    
    .score-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 6px;
    }
    
    .score-label {
        font-size: 13px;
        font-weight: 600;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.3px;
    }
    
    .score-value {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-text);
    }
    
    .score-bar {
        width: 100%;
        height: 8px;
        background: var(--border-color);
        border-radius: 4px;
        overflow: hidden;
        margin-bottom: 4px;
    }
    
    .score-fill {
        height: 100%;
        border-radius: 4px;
        transition: width 0.6s ease;
    }
    
    .score-description {
        font-size: 12px;
        color: var(--secondary-text);
    }
    
    /* ==========================================
       OVERALL SUMMARY
       ========================================== */
    .overall-summary {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 16px;
        padding-top: 16px;
        border-top: 2px solid var(--border-color);
    }
    
    .summary-item {
        text-align: center;
        padding: 10px;
        border-radius: 8px;
        background: var(--page-bg);
    }
    
    .summary-label {
        display: block;
        font-size: 12px;
        color: var(--secondary-text);
        text-transform: uppercase;
        letter-spacing: 0.3px;
        margin-bottom: 4px;
    }
    
    .summary-value {
        font-size: 18px;
        font-weight: 700;
        color: var(--primary-text);
    }
    
    .overall-score {
        color: var(--accent-color);
        font-size: 22px;
    }
    
    .grade-badge {
        display: inline-block;
        background: var(--accent-color);
        color: white;
        padding: 2px 16px;
        border-radius: 4px;
        font-size: 20px;
    }
    
    .rating-badge {
        display: inline-block;
        background: #EBF2FA;
        color: var(--accent-color);
        padding: 2px 16px;
        border-radius: 4px;
        font-size: 16px;
    }
    
    /* ==========================================
       COMMENTS
       ========================================== */
    .comments-box {
        padding: 16px;
        background: var(--page-bg);
        border-radius: 8px;
        border: 1px solid var(--border-color);
        font-size: 14px;
        line-height: 1.8;
        color: var(--primary-text);
        min-height: 60px;
    }
    
    .comments-pending,
    .comments-rejected {
        padding: 16px;
        border-radius: 8px;
        font-size: 14px;
        color: var(--secondary-text);
        text-align: center;
    }
    
    .comments-pending {
        background: #FDF7EB;
        border: 1px solid #E4B75B;
    }
    
    .comments-rejected {
        background: #FDF0ED;
        border: 1px solid #D08770;
    }
    
    /* ==========================================
       DOWNLOAD
       ========================================== */
    .download-note {
        font-size: 13px;
        color: var(--secondary-text);
        margin-top: 8px;
    }
    
    /* ==========================================
       BUTTONS
       ========================================== */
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
    
    .btn-secondary {
        background: var(--page-bg);
        color: var(--primary-text);
        border-color: var(--border-color);
    }
    
    .btn-secondary:hover {
        background: var(--border-color);
    }
    
    .btn-success {
        background: var(--success);
        color: white;
        border-color: var(--success);
    }
    
    .btn-success:hover {
        background: #6BA68C;
        border-color: #6BA68C;
    }
    
    /* ==========================================
       EMPTY STATE
       ========================================== */
    .empty-state {
        text-align: center;
        padding: 60px 20px;
        background: var(--card-bg);
        border-radius: 12px;
        border: 1px solid var(--border-color);
    }
    
    .empty-icon {
        font-size: 64px;
        margin-bottom: 16px;
        opacity: 0.5;
    }
    
    .empty-state h3 {
        font-size: 22px;
        color: var(--primary-text);
        margin-bottom: 8px;
    }
    
    .empty-state p {
        color: var(--secondary-text);
        margin-bottom: 20px;
    }
    
    .text-muted {
        color: var(--secondary-text);
        font-size: 14px;
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 768px) {
        .details-grid {
            grid-template-columns: 1fr;
            gap: 16px;
        }
        
        .scores-grid {
            grid-template-columns: 1fr;
        }
        
        .overall-summary {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .detail-row {
            flex-direction: column;
            align-items: flex-start;
            gap: 2px;
        }
        
        .detail-value {
            text-align: left;
        }
        
        .status-banner {
            flex-direction: column;
            text-align: center;
        }
        
        .pending-message,
        .rejected-message {
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
    }
    
    @media (max-width: 480px) {
        .card-body {
            padding: 12px 14px;
        }
        
        .card-header {
            flex-direction: column;
            align-items: flex-start;
        }
        
        .overall-summary {
            grid-template-columns: 1fr;
        }
        
        .summary-value {
            font-size: 16px;
        }
        
        .overall-score {
            font-size: 18px;
        }
        
        .score-value {
            font-size: 16px;
        }
    }
</style>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>