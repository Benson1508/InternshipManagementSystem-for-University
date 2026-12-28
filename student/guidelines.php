<?php
// student/guidelines.php - Internship Guidelines and FAQ

// Define page title
$pageTitle = 'Internship Guidelines';
$pageSubtitle = 'Important information about internship requirements and expectations';

// Define required permissions
define('REQUIRE_LOGIN', true);
define('REQUIRE_ROLE', 'student');

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/auth_check.php';

// Get site settings
$siteSettings = getSiteSettings();
$siteName = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- GUIDELINES CONTENT -->
<!-- ============================================ -->

<div class="guidelines-page">
    
    <!-- Overview -->
    <div class="card overview-card">
        <div class="card-body">
            <div class="overview-header">
                <div class="overview-icon"></div>
                <div>
                    <h2>Internship Guidelines</h2>
                    <p>Your complete guide to internship requirements, deadlines, and expectations at <?php echo htmlspecialchars($siteName); ?></p>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Quick Navigation -->
    <div class="quick-nav">
        <a href="#section-requirements" class="quick-nav-item">
            <span class="nav-icon"></span>
            <span>Requirements</span>
        </a>
        <a href="#section-timeline" class="quick-nav-item">
            <span class="nav-icon"></span>
            <span>Timeline</span>
        </a>
        <a href="#section-reports" class="quick-nav-item">
            <span class="nav-icon"></span>
            <span>Reports</span>
        </a>
        <a href="#section-evaluation" class="quick-nav-item">
            <span class="nav-icon"></span>
            <span>Evaluation</span>
        </a>
        <a href="#section-faq" class="quick-nav-item">
            <span class="nav-icon"></span>
            <span>FAQ</span>
        </a>
        <a href="#section-contacts" class="quick-nav-item">
            <span class="nav-icon"></span>
            <span>Contacts</span>
        </a>
    </div>
    
    <!-- Section 1: Requirements -->
    <div class="section" id="section-requirements">
        <div class="section-header">
            <h3> Internship Requirements</h3>
            <span class="section-number">01</span>
        </div>
        
        <div class="section-body">
            <div class="requirement-grid">
                <div class="requirement-item">
                    <div class="requirement-icon"></div>
                    <div class="requirement-content">
                        <h4>Eligibility</h4>
                        <ul>
                            <li>Must be a registered student at <?php echo htmlspecialchars($siteName); ?></li>
                            <li>Must have completed at least one academic year</li>
                            <li>Must have a valid student number and registration</li>
                            <li>Must be in good academic standing</li>
                        </ul>
                    </div>
                </div>
                
                <div class="requirement-item">
                    <div class="requirement-icon"></div>
                    <div class="requirement-content">
                        <h4>Documentation</h4>
                        <ul>
                            <li>Updated CV/Resume uploaded to your profile</li>
                            <li>Valid student ID</li>
                            <li>Letter of introduction from the university</li>
                            <li>Internship agreement form (signed by all parties)</li>
                        </ul>
                    </div>
                </div>
                
                <div class="requirement-item">
                    <div class="requirement-icon"></div>
                    <div class="requirement-content">
                        <h4>Duration</h4>
                        <ul>
                            <li>Minimum internship duration: 8 weeks</li>
                            <li>Maximum internship duration: 6 months</li>
                            <li>Must complete the full duration to receive credit</li>
                            <li>Part-time internships must be approved in advance</li>
                        </ul>
                    </div>
                </div>
                
                <div class="requirement-item">
                    <div class="requirement-icon"></div>
                    <div class="requirement-content">
                        <h4>Academic Requirements</h4>
                        <ul>
                            <li>Submit internship reports as per schedule</li>
                            <li>Complete employer evaluation</li>
                            <li>Maintain a log of daily activities (recommended)</li>
                            <li>Attend any required internship seminars</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Section 2: Timeline -->
    <div class="section" id="section-timeline">
        <div class="section-header">
            <h3> Internship Timeline</h3>
            <span class="section-number">02</span>
        </div>
        
        <div class="section-body">
            <div class="timeline">
                <div class="timeline-step">
                    <div class="step-marker">
                        <span class="step-number">1</span>
                        <span class="step-line"></span>
                    </div>
                    <div class="step-content">
                        <h4>Pre-Internship Preparation</h4>
                        <p><strong>Timeline:</strong> 2-4 weeks before start</p>
                        <ul>
                            <li>Update your CV/Resume</li>
                            <li>Browse and apply for opportunities</li>
                            <li>Prepare for interviews</li>
                            <li>Secure placement with an approved employer</li>
                        </ul>
                    </div>
                </div>
                
                <div class="timeline-step">
                    <div class="step-marker">
                        <span class="step-number">2</span>
                        <span class="step-line"></span>
                    </div>
                    <div class="step-content">
                        <h4>Internship Placement</h4>
                        <p><strong>Timeline:</strong> Week 1-2 of internship</p>
                        <ul>
                            <li>Complete registration with the university</li>
                            <li>Sign internship agreement</li>
                            <li>Attend orientation at the host organization</li>
                            <li>Set goals and objectives with supervisor</li>
                        </ul>
                    </div>
                </div>
                
                <div class="timeline-step">
                    <div class="step-marker">
                        <span class="step-number">3</span>
                        <span class="step-line"></span>
                    </div>
                    <div class="step-content">
                        <h4>Mid-Internship Review</h4>
                        <p><strong>Timeline:</strong> Midpoint of internship</p>
                        <ul>
                            <li>Submit mid-internship report</li>
                            <li>Performance review with supervisor</li>
                            <li>Evaluate progress toward goals</li>
                            <li>Adjust objectives if necessary</li>
                        </ul>
                    </div>
                </div>
                
                <div class="timeline-step">
                    <div class="step-marker">
                        <span class="step-number">4</span>
                        <span class="step-line"></span>
                    </div>
                    <div class="step-content">
                        <h4>Final Internship Completion</h4>
                        <p><strong>Timeline:</strong> End of internship</p>
                        <ul>
                            <li>Submit final internship report</li>
                            <li>Employer evaluation submission</li>
                            <li>Exit interview with supervisor</li>
                            <li>Receive internship certificate</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Section 3: Reports -->
    <div class="section" id="section-reports">
        <div class="section-header">
            <h3> Internship Reports</h3>
            <span class="section-number">03</span>
        </div>
        
        <div class="section-body">
            <div class="report-requirements">
                <h4>Report Submission Guidelines</h4>
                
                <div class="report-type">
                    <div class="report-type-header">
                        <span class="report-type-icon"></span>
                        <h5>Mid-Internship Report</h5>
                        <span class="report-type-badge">Required</span>
                    </div>
                    <div class="report-type-body">
                        <p><strong>When:</strong> At the midpoint of your internship</p>
                        <p><strong>Format:</strong> PDF or DOCX, maximum 5MB</p>
                        <p><strong>Required Content:</strong></p>
                        <ul>
                            <li>Progress summary of internship activities</li>
                            <li>Achievements and challenges faced</li>
                            <li>Skills developed</li>
                            <li>Initial feedback from supervisor</li>
                            <li>Plan for remaining internship period</li>
                        </ul>
                    </div>
                </div>
                
                <div class="report-type">
                    <div class="report-type-header">
                        <span class="report-type-icon"></span>
                        <h5>Final Internship Report</h5>
                        <span class="report-type-badge required">Required</span>
                    </div>
                    <div class="report-type-body">
                        <p><strong>When:</strong> Within 2 weeks of internship completion</p>
                        <p><strong>Format:</strong> PDF or DOCX, maximum 10MB</p>
                        <p><strong>Required Content:</strong></p>
                        <ul>
                            <li>Comprehensive overview of internship experience</li>
                            <li>Detailed description of tasks and projects</li>
                            <li>Skills gained and knowledge acquired</li>
                            <li>Reflection on personal and professional growth</li>
                            <li>Recommendations for the organization</li>
                            <li>Overall evaluation of the internship experience</li>
                        </ul>
                    </div>
                </div>
                
                <div class="report-tips">
                    <h5> Tips for Writing Great Reports</h5>
                    <ul>
                        <li>Be specific and provide concrete examples</li>
                        <li>Use professional language and proper formatting</li>
                        <li>Include relevant data, charts, or exhibits when applicable</li>
                        <li>Proofread before submission</li>
                        <li>Submit on time to avoid delays in evaluation</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Section 4: Evaluation -->
    <div class="section" id="section-evaluation">
        <div class="section-header">
            <h3>Evaluation Criteria</h3>
            <span class="section-number">04</span>
        </div>
        
        <div class="section-body">
            <div class="evaluation-criteria">
                <p>Your internship performance will be evaluated based on the following criteria:</p>
                
                <div class="criteria-grid">
                    <div class="criteria-item">
                        <div class="criteria-header">
                            <span class="criteria-icon"></span>
                            <h4>Performance</h4>
                            <span class="criteria-weight">20%</span>
                        </div>
                        <ul>
                            <li>Quality of work produced</li>
                            <li>Ability to meet deadlines</li>
                            <li>Task completion and accuracy</li>
                            <li>Problem-solving skills</li>
                        </ul>
                    </div>
                    
                    <div class="criteria-item">
                        <div class="criteria-header">
                            <span class="criteria-icon"></span>
                            <h4>Communication</h4>
                            <span class="criteria-weight">20%</span>
                        </div>
                        <ul>
                            <li>Written communication skills</li>
                            <li>Verbal communication skills</li>
                            <li>Active listening</li>
                            <li>Presentation skills</li>
                        </ul>
                    </div>
                    
                    <div class="criteria-item">
                        <div class="criteria-header">
                            <span class="criteria-icon"></span>
                            <h4>Initiative</h4>
                            <span class="criteria-weight">20%</span>
                        </div>
                        <ul>
                            <li>Self-motivation and proactivity</li>
                            <li>Willingness to take on new tasks</li>
                            <li>Independent problem-solving</li>
                            <li>Creativity and innovation</li>
                        </ul>
                    </div>
                    
                    <div class="criteria-item">
                        <div class="criteria-header">
                            <span class="criteria-icon"></span>
                            <h4>Teamwork</h4>
                            <span class="criteria-weight">20%</span>
                        </div>
                        <ul>
                            <li>Collaboration with colleagues</li>
                            <li>Contribution to team goals</li>
                            <li>Conflict resolution skills</li>
                            <li>Positive attitude</li>
                        </ul>
                    </div>
                    
                    <div class="criteria-item">
                        <div class="criteria-header">
                            <span class="criteria-icon"></span>
                            <h4>Professionalism</h4>
                            <span class="criteria-weight">20%</span>
                        </div>
                        <ul>
                            <li>Punctuality and attendance</li>
                            <li>Professional conduct</li>
                            <li>Adherence to company policies</li>
                            <li>Ethical behavior</li>
                        </ul>
                    </div>
                </div>
                
                <div class="scoring-guide">
                    <h4>Scoring Guide</h4>
                    <div class="score-scale">
                        <div class="score-level">
                            <span class="score-label">5 - Excellent</span>
                            <span class="score-desc">Outstanding performance, exceeds expectations</span>
                        </div>
                        <div class="score-level">
                            <span class="score-label">4 - Above Average</span>
                            <span class="score-desc">Good performance, meets and sometimes exceeds expectations</span>
                        </div>
                        <div class="score-level">
                            <span class="score-label">3 - Average</span>
                            <span class="score-desc">Satisfactory performance, meets expectations</span>
                        </div>
                        <div class="score-level">
                            <span class="score-label">2 - Below Average</span>
                            <span class="score-desc">Performance below expectations, needs improvement</span>
                        </div>
                        <div class="score-level">
                            <span class="score-label">1 - Needs Improvement</span>
                            <span class="score-desc">Performance significantly below expectations</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Section 5: FAQ -->
    <div class="section" id="section-faq">
        <div class="section-header">
            <h3> Frequently Asked Questions</h3>
            <span class="section-number">05</span>
        </div>
        
        <div class="section-body">
            <div class="faq-list">
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>How do I find an internship?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>You can browse available opportunities on the <a href="<?php echo BASE_URL; ?>/public/student/browse_opportunities.php">Opportunities</a> page. You can also reach out to companies directly or consult with your faculty advisor for recommendations.</p>
                    </div>
                </div>
                
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>When should I start looking for an internship?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>We recommend starting your search at least 2-3 months before your desired start date. This gives you enough time to research opportunities, prepare applications, and complete the placement process.</p>
                    </div>
                </div>
                
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>What is the minimum duration for an internship?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>The minimum internship duration is 8 weeks (2 months). Some programs may require longer durations based on academic requirements.</p>
                    </div>
                </div>
                
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>Can I get paid for my internship?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>Some internships are paid while others are unpaid. This depends on the employer and the nature of the internship. The opportunity details will indicate whether it's paid or not.</p>
                    </div>
                </div>
                
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>What if I need to change my internship?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>If you need to change your internship, you should contact your faculty advisor and the internship coordinator as soon as possible. They will guide you through the process and help you find a suitable alternative.</p>
                    </div>
                </div>
                
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>How many reports do I need to submit?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>You need to submit at least one mid-internship report and one final internship report. Additional reports may be required based on your specific program requirements.</p>
                    </div>
                </div>
                
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>What happens if I fail the internship?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>If you fail the internship, you may be required to repeat it or complete additional assignments. Your faculty advisor will provide guidance on the next steps. It's important to communicate any challenges early.</p>
                    </div>
                </div>
                
                <div class="faq-item">
                    <div class="faq-question" onclick="toggleFaq(this)">
                        <span class="faq-icon" aria-hidden="true"></span>
                        <h4>Can I do an internship abroad?</h4>
                    </div>
                    <div class="faq-answer">
                        <p>Yes, international internships are possible. However, they require additional approvals and documentation. Contact the internship coordinator for more information about international placements.</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Section 6: Contacts -->
    <div class="section" id="section-contacts">
        <div class="section-header">
            <h3> Contact Information</h3>
            <span class="section-number">06</span>
        </div>
        
        <div class="section-body">
            <div class="contacts-grid">
                <div class="contact-card">
                    <div class="contact-icon">‍</div>
                    <div class="contact-details">
                        <h4>Internship Coordinator</h4>
                        <p class="contact-name">Dr. John Smith</p>
                        <p class="contact-email"> internship@<?php echo strtolower(str_replace(' ', '', $siteName)); ?>.com</p>
                        <p class="contact-phone"> +254 700 123 456</p>
                        <p class="contact-hours"> Mon-Fri: 9:00 AM - 5:00 PM</p>
                    </div>
                </div>
                
                <div class="contact-card">
                    <div class="contact-icon"></div>
                    <div class="contact-details">
                        <h4>Faculty Advisor</h4>
                        <p class="contact-name">Contact your faculty office</p>
                        <p class="contact-email"> faculty@<?php echo strtolower(str_replace(' ', '', $siteName)); ?>.com</p>
                        <p class="contact-phone"> +254 700 123 457</p>
                        <p class="contact-hours"> Mon-Fri: 8:30 AM - 4:30 PM</p>
                    </div>
                </div>
                
                <div class="contact-card">
                    <div class="contact-icon"></div>
                    <div class="contact-details">
                        <h4>Internship Office</h4>
                        <p class="contact-name">Student Services Building, Room 201</p>
                        <p class="contact-email"> office@<?php echo strtolower(str_replace(' ', '', $siteName)); ?>.com</p>
                        <p class="contact-phone"> +254 700 123 458</p>
                        <p class="contact-hours"> Mon-Fri: 8:00 AM - 6:00 PM</p>
                    </div>
                </div>
            </div>
            
            <div class="emergency-contact">
                <div class="emergency-icon"></div>
                <div class="emergency-content">
                    <h4>Emergency Contact</h4>
                    <p>If you have an urgent issue during your internship, please contact:</p>
                    <p><strong> +254 700 123 459</strong> (24/7 support line)</p>
                    <p class="emergency-note">For life-threatening emergencies, always call 999 first.</p>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- ============================================ -->
<!-- STYLES -->
<!-- ============================================ -->
<style>
    /* ==========================================
       GUIDELINES PAGE
       ========================================== */
    .guidelines-page {
        max-width: 1000px;
        margin: 0 auto;
    }
    
    /* ==========================================
       OVERVIEW CARD
       ========================================== */
    .overview-card {
        margin-bottom: 24px;
        background: linear-gradient(135deg, var(--accent-light), var(--page-bg));
        border: 1px solid var(--border-color);
    }
    
    .overview-card .card-body {
        padding: 24px 28px;
    }
    
    .overview-header {
        display: flex;
        align-items: center;
        gap: 20px;
    }
    
    .overview-icon {
        font-size: 48px;
        flex-shrink: 0;
    }
    
    .overview-header h2 {
        font-size: 24px;
        font-weight: 700;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }
    
    .overview-header p {
        font-size: 15px;
        color: var(--secondary-text);
        margin: 0;
    }
    
    /* ==========================================
       QUICK NAV
       ========================================== */
    .quick-nav {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
        gap: 10px;
        margin-bottom: 32px;
    }
    
    .quick-nav-item {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: 4px;
        padding: 14px 10px;
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        text-decoration: none;
        color: var(--secondary-text);
        transition: all 0.3s ease;
        text-align: center;
    }
    
    .quick-nav-item:hover {
        border-color: var(--accent-color);
        background: var(--accent-light);
        color: var(--accent-color);
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0,0,0,0.06);
    }
    
    .nav-icon {
        font-size: 24px;
    }
    
    .quick-nav-item span:last-child {
        font-size: 12px;
        font-weight: 500;
    }
    
    /* ==========================================
       SECTION
       ========================================== */
    .section {
        background: var(--card-bg);
        border: 1px solid var(--border-color);
        border-radius: 12px;
        margin-bottom: 24px;
        overflow: hidden;
    }
    
    .section-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        padding: 16px 24px;
        background: var(--page-bg);
        border-bottom: 1px solid var(--border-color);
    }
    
    .section-header h3 {
        font-size: 18px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
    }
    
    .section-number {
        font-size: 14px;
        font-weight: 700;
        color: var(--secondary-text);
        background: var(--card-bg);
        padding: 2px 12px;
        border-radius: 50px;
        border: 1px solid var(--border-color);
    }
    
    .section-body {
        padding: 24px;
    }
    
    /* ==========================================
       REQUIREMENTS
       ========================================== */
    .requirement-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 20px;
    }
    
    .requirement-item {
        display: flex;
        gap: 16px;
        padding: 16px;
        background: var(--page-bg);
        border-radius: 10px;
        border: 1px solid var(--border-color);
    }
    
    .requirement-icon {
        font-size: 32px;
        flex-shrink: 0;
    }
    
    .requirement-content h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 6px 0;
    }
    
    .requirement-content ul {
        margin: 0;
        padding: 0 0 0 18px;
        font-size: 14px;
        color: var(--secondary-text);
    }
    
    .requirement-content ul li {
        margin-bottom: 4px;
    }
    
    /* ==========================================
       TIMELINE
       ========================================== */
    .timeline {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }
    
    .timeline-step {
        display: flex;
        gap: 20px;
        padding: 16px 0;
        border-bottom: 1px solid var(--border-color);
    }
    
    .timeline-step:last-child {
        border-bottom: none;
    }
    
    .step-marker {
        display: flex;
        flex-direction: column;
        align-items: center;
        flex-shrink: 0;
        width: 32px;
    }
    
    .step-number {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        background: var(--accent-color);
        color: white;
        display: flex;
        align-items: center;
        justify-content: center;
        font-weight: 700;
        font-size: 14px;
    }
    
    .step-line {
        flex: 1;
        width: 2px;
        background: var(--border-color);
        margin: 4px 0;
    }
    
    .timeline-step:last-child .step-line {
        display: none;
    }
    
    .step-content {
        flex: 1;
    }
    
    .step-content h4 {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 4px 0;
    }
    
    .step-content p {
        font-size: 13px;
        color: var(--secondary-text);
        margin: 0 0 8px 0;
    }
    
    .step-content ul {
        margin: 0;
        padding: 0 0 0 18px;
        font-size: 14px;
        color: var(--secondary-text);
    }
    
    .step-content ul li {
        margin-bottom: 2px;
    }
    
    /* ==========================================
       REPORTS
       ========================================== */
    .report-requirements h4 {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 16px 0;
    }
    
    .report-type {
        background: var(--page-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        margin-bottom: 16px;
        overflow: hidden;
    }
    
    .report-type-header {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 18px;
        background: var(--card-bg);
        border-bottom: 1px solid var(--border-color);
    }
    
    .report-type-icon {
        font-size: 20px;
    }
    
    .report-type-header h5 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
        flex: 1;
    }
    
    .report-type-badge {
        font-size: 11px;
        font-weight: 600;
        padding: 2px 12px;
        border-radius: 50px;
        background: #EDF7F3;
        color: #2D6B56;
    }
    
    .report-type-badge.required {
        background: #FDF7EB;
        color: #8A6D2A;
    }
    
    .report-type-body {
        padding: 14px 18px;
    }
    
    .report-type-body p {
        font-size: 14px;
        color: var(--secondary-text);
        margin: 0 0 6px 0;
    }
    
    .report-type-body ul {
        margin: 0;
        padding: 0 0 0 18px;
        font-size: 14px;
        color: var(--secondary-text);
    }
    
    .report-type-body ul li {
        margin-bottom: 2px;
    }
    
    .report-tips {
        padding: 16px 20px;
        background: #EBF2FA;
        border-radius: 10px;
        border: 1px solid rgba(62, 98, 145, 0.2);
    }
    
    .report-tips h5 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 8px 0;
    }
    
    .report-tips ul {
        margin: 0;
        padding: 0 0 0 18px;
        font-size: 14px;
        color: var(--secondary-text);
    }
    
    .report-tips ul li {
        margin-bottom: 2px;
    }
    
    /* ==========================================
       EVALUATION
       ========================================== */
    .evaluation-criteria p {
        font-size: 15px;
        color: var(--secondary-text);
        margin-bottom: 20px;
    }
    
    .criteria-grid {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        gap: 16px;
        margin-bottom: 24px;
    }
    
    .criteria-item {
        background: var(--page-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        padding: 16px;
    }
    
    .criteria-header {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 8px;
    }
    
    .criteria-icon {
        font-size: 20px;
    }
    
    .criteria-header h4 {
        font-size: 14px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0;
        flex: 1;
    }
    
    .criteria-weight {
        font-size: 12px;
        font-weight: 700;
        color: var(--accent-color);
        background: var(--card-bg);
        padding: 2px 8px;
        border-radius: 50px;
        border: 1px solid var(--accent-color);
    }
    
    .criteria-item ul {
        margin: 0;
        padding: 0 0 0 16px;
        font-size: 13px;
        color: var(--secondary-text);
    }
    
    .criteria-item ul li {
        margin-bottom: 2px;
    }
    
    .scoring-guide h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 12px 0;
    }
    
    .score-scale {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 8px;
    }
    
    .score-level {
        display: flex;
        gap: 8px;
        padding: 8px 12px;
        background: var(--card-bg);
        border-radius: 6px;
        border: 1px solid var(--border-color);
    }
    
    .score-label {
        font-weight: 600;
        color: var(--primary-text);
        font-size: 13px;
        min-width: 80px;
    }
    
    .score-desc {
        font-size: 13px;
        color: var(--secondary-text);
    }
    
    /* ==========================================
       FAQ
       ========================================== */
    .faq-list {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }
    
    .faq-item {
        border: 1px solid var(--border-color);
        border-radius: 8px;
        overflow: hidden;
    }
    
    .faq-question {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 14px 18px;
        cursor: pointer;
        transition: all 0.2s ease;
        background: var(--page-bg);
    }
    
    .faq-question:hover {
        background: var(--accent-light);
    }
    
    .faq-icon {
        width: 7px;
        height: 7px;
        flex: 0 0 7px;
        color: var(--secondary-text);
        transition: transform 0.2s ease;
        border-right: 1.5px solid currentColor;
        border-bottom: 1.5px solid currentColor;
        transform: rotate(-45deg);
    }
    
    .faq-item.active .faq-icon {
        transform: rotate(45deg);
    }
    
    .faq-question h4 {
        font-size: 15px;
        font-weight: 500;
        color: var(--primary-text);
        margin: 0;
    }
    
    .faq-answer {
        display: none;
        padding: 14px 18px;
        background: var(--card-bg);
        border-top: 1px solid var(--border-color);
        font-size: 14px;
        color: var(--secondary-text);
        line-height: 1.7;
    }
    
    .faq-answer a {
        color: var(--accent-color);
        text-decoration: none;
    }
    
    .faq-answer a:hover {
        text-decoration: underline;
    }
    
    .faq-item.active .faq-answer {
        display: block;
    }
    
    /* ==========================================
       CONTACTS
       ========================================== */
    .contacts-grid {
        display: grid;
        grid-template-columns: 1fr 1fr 1fr;
        gap: 20px;
        margin-bottom: 20px;
    }
    
    .contact-card {
        background: var(--page-bg);
        border: 1px solid var(--border-color);
        border-radius: 10px;
        padding: 20px;
        text-align: center;
    }
    
    .contact-icon {
        font-size: 36px;
        margin-bottom: 8px;
    }
    
    .contact-details h4 {
        font-size: 15px;
        font-weight: 600;
        color: var(--primary-text);
        margin: 0 0 6px 0;
    }
    
    .contact-name {
        font-size: 14px;
        color: var(--primary-text);
        margin: 0 0 2px 0;
    }
    
    .contact-email,
    .contact-phone,
    .contact-hours {
        font-size: 13px;
        color: var(--secondary-text);
        margin: 2px 0;
    }
    
    .emergency-contact {
        display: flex;
        align-items: flex-start;
        gap: 16px;
        padding: 16px 20px;
        background: #FDF0ED;
        border: 1px solid #D08770;
        border-radius: 10px;
    }
    
    .emergency-icon {
        font-size: 32px;
        flex-shrink: 0;
    }
    
    .emergency-content h4 {
        font-size: 15px;
        font-weight: 600;
        color: #8A4A3A;
        margin: 0 0 4px 0;
    }
    
    .emergency-content p {
        font-size: 14px;
        color: #8A4A3A;
        margin: 0 0 2px 0;
    }
    
    .emergency-note {
        font-size: 13px !important;
        font-style: italic;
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
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 1024px) {
        .criteria-grid {
            grid-template-columns: 1fr 1fr;
        }
        
        .contacts-grid {
            grid-template-columns: 1fr 1fr;
        }
    }
    
    @media (max-width: 768px) {
        .overview-header {
            flex-direction: column;
            text-align: center;
        }
        
        .quick-nav {
            grid-template-columns: repeat(3, 1fr);
        }
        
        .requirement-grid {
            grid-template-columns: 1fr;
        }
        
        .criteria-grid {
            grid-template-columns: 1fr;
        }
        
        .contacts-grid {
            grid-template-columns: 1fr;
        }
        
        .section-header {
            flex-direction: column;
            align-items: flex-start;
            gap: 6px;
        }
        
        .score-scale {
            grid-template-columns: 1fr;
        }
        
        .timeline-step {
            flex-direction: column;
            gap: 8px;
        }
        
        .step-marker {
            flex-direction: row;
            width: auto;
            gap: 12px;
        }
        
        .step-line {
            display: none !important;
        }
        
        .emergency-contact {
            flex-direction: column;
            align-items: center;
            text-align: center;
        }
    }
    
    @media (max-width: 480px) {
        .quick-nav {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .section-body {
            padding: 16px;
        }
        
        .section-header {
            padding: 12px 16px;
        }
        
        .section-header h3 {
            font-size: 16px;
        }
        
        .report-type-body {
            padding: 10px 14px;
        }
        
        .score-level {
            flex-direction: column;
            gap: 2px;
        }
        
        .score-label {
            min-width: auto;
        }
        
        .contact-card {
            padding: 14px;
        }
    }
</style>

<!-- ============================================ -->
<!-- JAVASCRIPT -->
<!-- ============================================ -->
<script>
function toggleFaq(element) {
    var parent = element.parentElement;
    parent.classList.toggle('active');
}
</script>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>