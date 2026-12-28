<?php
// public/index.php - Landing page for Internship Management System

// Define page title
// $pageTitle = 'Home';

// Include configuration and functions
require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';

// Get site settings
$siteSettings = getSiteSettings();
$siteName = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;
$siteMotto = $siteSettings['site_motto'] ?? DEFAULT_MOTTO;

// Get partner companies count
$partnerCount = dbCount('employers', 'consent_listed = 1');

// Get statistics
$totalStudents = dbCount('students');
$totalEmployers = dbCount('employers');
$totalInternships = dbCount('internships', 'is_deleted = 0');
$activeInternships = dbCount(
    'internships',
    'status IN (?, ?) AND start_date <= CURDATE() AND end_date >= CURDATE() AND is_deleted = 0',
    ['pending', 'in_progress']
);
$completedInternships = dbCount('internships', 'status = "completed" AND is_deleted = 0');

// Get featured opportunities (latest 3 open opportunities)
$featuredOpportunities = dbFetchAll(
    "SELECT o.*, e.company_name 
     FROM internship_opportunities o
     JOIN employers e ON o.employer_id = e.employer_id
     WHERE o.status = 'open'
       AND (o.application_deadline IS NULL OR o.application_deadline >= CURDATE())
     ORDER BY o.created_at DESC
     LIMIT 3"
);

// Get partner companies (consented)
$partners = dbFetchAll(
    "SELECT company_name, industry, website, contact_email 
     FROM employers 
     WHERE consent_listed = 1 
     ORDER BY company_name 
     LIMIT 6"
);

$partnerLogos = [
    'bank of uganda' => ASSETS_URL . '/images/partner-bank-of-uganda.png',
    'raridali company limited' => ASSETS_URL . '/images/partner-raridali.png',
    'uganda police force' => ASSETS_URL . '/images/partner-uganda-police-force.png',
];

// Include header
require_once dirname(__DIR__) . '/includes/header.php';
?>

<!-- ============================================ -->
<!-- LANDING PAGE CONTENT -->
<!-- ============================================ -->

<!-- Hero Section -->
<section class="hero-section">
    <div class="hero-container">
        <div class="hero-content">
            <h1 class="hero-title">
                Welcome to <span class="hero-highlight"><?php echo htmlspecialchars($siteName); ?></span>
            </h1>
            <p class="hero-subtitle">
                <?php echo htmlspecialchars($siteMotto ?: 'Connecting students with industry partners for meaningful, well-supervised internship placements.'); ?>
            </p>
            <div class="hero-buttons">
                <?php if (isLoggedIn()): ?>
                    <a href="<?php echo BASE_URL; ?>/<?php echo $_SESSION['role']; ?>/dashboard.php" class="btn btn-hero btn-hero-primary">
                        Go to Dashboard →
                    </a>
                <?php else: ?>
                    <a href="<?php echo BASE_URL; ?>/public/partners.php" class="btn btn-hero btn-hero-primary">
                        Browse Opportunities
                    </a>
                    <a href="<?php echo BASE_URL; ?>/auth/login.php" class="btn btn-hero btn-hero-secondary">
                        Login
                    </a>
                <?php endif; ?>
            </div>
        </div>
        <div class="hero-image">
            <div class="hero-path-card">
                <div class="hero-path-figure">
                    <span class="path-node">Student</span>
                    <span class="path-line"></span>
                    <span class="path-node">Internship</span>
                    <span class="path-line"></span>
                    <span class="path-node path-node-end">Career</span>
                </div>
                <div class="hero-path-count">
                    <span class="hero-path-number"><?php echo number_format($activeInternships); ?></span>
                    <span class="hero-path-label">Internships running right now</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Stats Section -->
<section class="stats-section">
    <div class="stats-container">
        <div class="stat-card">
            <div class="stat-number"><?php echo number_format($totalStudents); ?></div>
            <div class="stat-label">Students registered</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo number_format($totalEmployers); ?></div>
            <div class="stat-label">Partner employers</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo number_format($totalInternships); ?></div>
            <div class="stat-label">Total internships</div>
        </div>
        <div class="stat-card">
            <div class="stat-number"><?php echo number_format($completedInternships); ?></div>
            <div class="stat-label">Completed internships</div>
        </div>
    </div>
</section>

<!-- How It Works Section -->
<section class="how-it-works-section">
    <div class="container">
        <h2 class="section-title">How It Works</h2>
        <p class="section-subtitle">A simple process to get you started with your internship journey</p>
        
        <div class="steps-timeline">
            <div class="step-item">
                <div class="step-marker">01</div>
                <h3 class="step-title">Get your account</h3>
                <p class="step-description">Your administrator creates your student account and provides your sign-in details.</p>
            </div>
            <div class="step-item">
                <div class="step-marker">02</div>
                <h3 class="step-title">Browse opportunities</h3>
                <p class="step-description">Explore available internship opportunities posted by partner companies.</p>
            </div>
            <div class="step-item">
                <div class="step-marker">03</div>
                <h3 class="step-title">Get assigned</h3>
                <p class="step-description">Get matched with an employer and start your internship journey.</p>
            </div>
            <div class="step-item">
                <div class="step-marker">04</div>
                <h3 class="step-title">Submit reports</h3>
                <p class="step-description">Submit your internship reports and get evaluated by your employer.</p>
            </div>
        </div>
    </div>
</section>

<!-- Featured Opportunities -->
<?php if (!empty($featuredOpportunities)): ?>
<section class="opportunities-section">
    <div class="container">
        <h2 class="section-title">Featured Opportunities</h2>
        <p class="section-subtitle">Check out these available internship positions</p>
        
        <div class="opportunities-carousel" data-carousel aria-label="Featured internship opportunities" aria-roledescription="carousel">
            <div class="carousel-viewport">
                <div class="carousel-track">
                    <?php foreach ($featuredOpportunities as $slideIndex => $opportunity): ?>
                    <article class="carousel-slide" role="group" aria-roledescription="slide"
                             aria-label="<?php echo ($slideIndex + 1) . ' of ' . count($featuredOpportunities); ?>"
                             aria-hidden="<?php echo $slideIndex === 0 ? 'false' : 'true'; ?>"
                             <?php echo $slideIndex === 0 ? '' : 'inert'; ?>>
                        <div class="opportunity-card">
                            <div class="opportunity-header">
                                <h3 class="opportunity-title"><?php echo htmlspecialchars($opportunity['title']); ?></h3>
                                <span class="opportunity-badge">Open</span>
                            </div>
                            <p class="opportunity-company"><?php echo htmlspecialchars($opportunity['company_name']); ?></p>
                            <p class="opportunity-description"><?php echo htmlspecialchars(truncateText($opportunity['description'], 120)); ?></p>
                            <div class="opportunity-footer">
                                <span class="opportunity-slots"><?php echo $opportunity['slots_available']; ?> slots</span>
                                <span class="opportunity-year"><?php echo htmlspecialchars($opportunity['academic_year']); ?></span>
                            </div>
                            <?php if (isLoggedIn() && hasRole('student')): ?>
                                <a href="<?php echo BASE_URL; ?>/student/browse_opportunities.php" class="btn btn-sm btn-primary">View Details</a>
                            <?php elseif (!isLoggedIn()): ?>
                                <a href="<?php echo BASE_URL; ?>/auth/login.php" class="btn btn-sm btn-primary">Login to Apply</a>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="carousel-controls" data-carousel-controls>
                <button class="carousel-arrow" type="button" data-carousel-prev aria-label="Previous opportunity">
                    <span aria-hidden="true">&larr;</span>
                </button>
                <div class="carousel-dots" aria-label="Choose an opportunity">
                    <?php foreach ($featuredOpportunities as $slideIndex => $opportunity): ?>
                    <button class="carousel-dot<?php echo $slideIndex === 0 ? ' is-active' : ''; ?>"
                            type="button" data-carousel-dot="<?php echo $slideIndex; ?>"
                            aria-label="Show opportunity <?php echo $slideIndex + 1; ?>"
                            aria-pressed="<?php echo $slideIndex === 0 ? 'true' : 'false'; ?>"></button>
                    <?php endforeach; ?>
                </div>
                <button class="carousel-arrow" type="button" data-carousel-next aria-label="Next opportunity">
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </div>
        </div>
        
        <div class="text-center mt-3">
            <a href="<?php echo BASE_URL; ?>/public/partners.php" class="btn btn-secondary">View All Opportunities →</a>
        </div>
    </div>
</section>
<?php endif; ?>

<!-- Partner Companies -->
<?php if (!empty($partners)): ?>
<section class="partners-section">
    <div class="container">
        <h2 class="section-title">Our Partner Companies</h2>
        <p class="section-subtitle">Trusted companies providing internship opportunities</p>
        
        <div class="partners-carousel" data-carousel aria-label="Partner companies" aria-roledescription="carousel">
            <div class="carousel-viewport">
                <div class="carousel-track">
                    <?php foreach ($partners as $partnerIndex => $partner): ?>
                    <?php $partnerLogo = $partnerLogos[mb_strtolower(trim($partner['company_name']))] ?? null; ?>
                    <article class="carousel-slide" role="group" aria-roledescription="slide"
                             aria-label="<?php echo ($partnerIndex + 1) . ' of ' . count($partners); ?>"
                             aria-hidden="<?php echo $partnerIndex === 0 ? 'false' : 'true'; ?>"
                             <?php echo $partnerIndex === 0 ? '' : 'inert'; ?>>
                        <div class="partner-card">
                            <?php if ($partnerLogo): ?>
                                <img class="partner-logo" src="<?php echo htmlspecialchars($partnerLogo); ?>"
                                     alt="<?php echo htmlspecialchars($partner['company_name']); ?> logo"
                                     width="220" height="100" loading="eager" decoding="async"
                                     onerror="this.hidden=true; this.nextElementSibling.hidden=false;">
                                <div class="partner-mark" hidden><?php echo htmlspecialchars(mb_strtoupper(mb_substr($partner['company_name'], 0, 1))); ?></div>
                            <?php else: ?>
                                <div class="partner-mark"><?php echo htmlspecialchars(mb_strtoupper(mb_substr($partner['company_name'], 0, 1))); ?></div>
                            <?php endif; ?>
                            <h3 class="partner-name"><?php echo htmlspecialchars($partner['company_name']); ?></h3>
                            <p class="partner-industry"><?php echo htmlspecialchars($partner['industry']); ?></p>
                            <?php if ($partner['website']): ?>
                                <a href="<?php echo htmlspecialchars($partner['website']); ?>" target="_blank" rel="noopener noreferrer" class="partner-link">Visit Website →</a>
                            <?php endif; ?>
                        </div>
                    </article>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="carousel-controls" data-carousel-controls>
                <button class="carousel-arrow" type="button" data-carousel-prev aria-label="Previous partner">
                    <span aria-hidden="true">&larr;</span>
                </button>
                <div class="carousel-dots" aria-label="Choose a partner">
                    <?php foreach ($partners as $partnerIndex => $partner): ?>
                        <button class="carousel-dot<?php echo $partnerIndex === 0 ? ' is-active' : ''; ?>"
                            type="button" data-carousel-dot="<?php echo $partnerIndex; ?>"
                            aria-label="Show <?php echo htmlspecialchars($partner['company_name']); ?>"
                            aria-pressed="<?php echo $partnerIndex === 0 ? 'true' : 'false'; ?>"></button>
                    <?php endforeach; ?>
                </div>
                <button class="carousel-arrow" type="button" data-carousel-next aria-label="Next partner">
                    <span aria-hidden="true">&rarr;</span>
                </button>
            </div>
        </div>
        
        <?php if ($partnerCount > 6): ?>
        <div class="text-center mt-3">
            <a href="<?php echo BASE_URL; ?>/public/partners.php" class="btn btn-secondary">View All Partners</a>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php endif; ?>

<!-- Call to Action -->
<section class="cta-section">
    <div class="cta-container">
        <div class="cta-content">
            <h2 class="cta-title">Ready to Start Your Internship Journey?</h2>
            <p class="cta-text">Student accounts are created by your administrator. Sign in with the details they provide.</p>
            <?php if (!isLoggedIn()): ?>
                <a href="<?php echo BASE_URL; ?>/auth/login.php" class="btn btn-cta">Login →</a>
            <?php else: ?>
                <a href="<?php echo BASE_URL; ?>/<?php echo $_SESSION['role']; ?>/dashboard.php" class="btn btn-cta">Go to Dashboard →</a>
            <?php endif; ?>
        </div>
    </div>
</section>

<!-- ============================================ -->
<!-- LANDING PAGE STYLES -->
<!-- ============================================ -->
<style>
    @import url('https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,600;9..144,700&family=Inter:wght@400;500;600;700&display=swap');

    :root {
        --primary-text: #1C2B3A;
        --secondary-text: #5E6B72;
        --accent-color: #B98A2E;
        --accent-dark: #96701F;
        --forest: #2B4B3C;
        --page-bg: #F4F5F1;
        --card-bg: #FFFFFF;
        --border-color: #E1E0D6;
    }

    .hero-section, .stats-section, .how-it-works-section, .opportunities-section,
    .partners-section, .cta-section, .section-title, .section-subtitle {
        font-family: 'Inter', -apple-system, sans-serif;
    }

    .hero-title, .cta-title, .section-title, .hero-path-number, .stat-number {
        font-family: 'Fraunces', Georgia, serif;
    }

    /* ==========================================
       HERO SECTION
       ========================================== */
    .hero-section {
        background: var(--page-bg);
        padding: 72px 24px 88px;
        margin-top: -20px;
    }
    
    .hero-container {
        max-width: 1200px;
        margin: 0 auto;
        display: flex;
        align-items: center;
        gap: 60px;
    }
    
    .hero-content {
        flex: 1;
    }
    
    .hero-title {
        font-size: 50px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
        line-height: 1.15;
        letter-spacing: -0.01em;
        margin-bottom: 16px;
    }
    
    .hero-highlight {
        color: var(--accent-color, #3E6291);
    }
    
    .hero-subtitle {
        font-size: 18px;
        color: var(--secondary-text, #6B7789);
        line-height: 1.7;
        max-width: 540px;
        margin-bottom: 32px;
    }
    
    .hero-buttons {
        display: flex;
        gap: 12px;
        flex-wrap: wrap;
    }
    
    .btn-hero {
        padding: 14px 32px;
        border-radius: 8px;
        font-size: 16px;
        font-weight: 600;
        text-decoration: none;
        transition: all 0.3s ease;
        display: inline-block;
    }
    
    .btn-hero-primary {
        background: var(--accent-color, #3E6291);
        color: white;
        border: 2px solid var(--accent-color, #3E6291);
    }
    
    .btn-hero-primary:hover {
        background: var(--accent-dark, #2A4A6F);
        border-color: var(--accent-dark, #2A4A6F);
        transform: translateY(-2px);
        box-shadow: 0 8px 24px rgba(62, 98, 145, 0.25);
        color: white;
    }
    
    .btn-hero-secondary {
        background: transparent;
        color: var(--accent-color, #3E6291);
        border: 2px solid var(--accent-color, #3E6291);
    }
    
    .btn-hero-secondary:hover {
        background: var(--accent-color, #3E6291);
        color: white;
        transform: translateY(-2px);
    }
    
    .hero-image {
        flex: 1;
        display: flex;
        justify-content: center;
        align-items: center;
    }
    
    .hero-path-card {
        background: var(--card-bg, #fff);
        border: 1px solid var(--border-color, #E1E0D6);
        border-radius: 4px;
        padding: 44px 40px;
        min-width: 340px;
        box-shadow: 0 24px 48px rgba(28, 43, 58, 0.08);
    }

    .hero-path-figure {
        display: flex;
        align-items: center;
        margin-bottom: 40px;
    }

    .path-node {
        font-size: 14px;
        font-weight: 600;
        color: var(--secondary-text);
        white-space: nowrap;
    }

    .path-node-end {
        color: var(--forest);
    }

    .path-line {
        flex: 1;
        height: 1px;
        background: var(--border-color);
        margin: 0 10px;
        position: relative;
        top: 1px;
    }

    .hero-path-count {
        border-top: 1px solid var(--border-color);
        padding-top: 24px;
    }

    .hero-path-number {
        display: block;
        font-size: 44px;
        font-weight: 600;
        color: var(--accent-color);
        line-height: 1;
    }

    .hero-path-label {
        display: block;
        font-size: 14px;
        color: var(--secondary-text);
        margin-top: 8px;
    }
    
    /* ==========================================
       STATS SECTION
       ========================================== */
    .stats-section {
        padding: 40px 24px;
        background: var(--card-bg, #FFFFFF);
        border-bottom: 1px solid var(--border-color, #E3E9F0);
    }
    
    .stats-container {
        max-width: 1200px;
        margin: 0 auto;
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 24px;
    }
    
    .stat-card {
        text-align: center;
        padding: 20px 16px 0;
        border-top: 2px solid var(--accent-color);
    }

    .stat-card .stat-number {
        font-size: 30px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
    }
    
    .stat-card .stat-label {
        font-size: 14px;
        color: var(--secondary-text, #6B7789);
        margin-top: 4px;
    }
    
    /* ==========================================
       SECTION COMMON STYLES
       ========================================== */
    .container {
        max-width: 1200px;
        margin: 0 auto;
        padding: 0 24px;
    }
    
    .section-title {
        font-size: 32px;
        font-weight: 700;
        color: var(--primary-text, #2F3B52);
        text-align: center;
        margin-bottom: 8px;
    }
    
    .section-subtitle {
        font-size: 16px;
        color: var(--secondary-text, #6B7789);
        text-align: center;
        margin-bottom: 40px;
    }
    
    .text-center {
        text-align: center;
    }
    
    .mt-3 {
        margin-top: 24px;
    }
    
    /* ==========================================
       HOW IT WORKS SECTION
       ========================================== */
    .how-it-works-section {
        padding: 60px 24px;
        background: var(--page-bg, #F7F9FC);
    }
    
    .steps-timeline {
        display: grid;
        grid-template-columns: repeat(4, 1fr);
        gap: 32px;
        position: relative;
    }

    .steps-timeline::before {
        content: '';
        position: absolute;
        top: 19px;
        left: calc(12.5% + 20px);
        right: calc(12.5% + 20px);
        height: 1px;
        background: var(--border-color);
    }

    .step-item {
        position: relative;
        text-align: left;
    }

    .step-marker {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: var(--card-bg);
        border: 1px solid var(--accent-color);
        color: var(--accent-color);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        font-weight: 600;
        margin-bottom: 20px;
        position: relative;
        z-index: 1;
    }
    
    .step-title {
        font-size: 17px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
        margin-bottom: 8px;
    }
    
    .step-description {
        font-size: 14px;
        color: var(--secondary-text, #6B7789);
        line-height: 1.6;
        margin: 0;
    }
    
    /* ==========================================
       OPPORTUNITIES SECTION
       ========================================== */
    .opportunities-section {
        padding: 60px 24px;
        background: var(--card-bg, #FFFFFF);
    }
    
    .opportunities-carousel {
        max-width: 720px;
        margin: 0 auto;
    }
    
    .opportunity-card {
        background: var(--page-bg, #F7F9FC);
        padding: 24px;
        border-radius: 12px;
        border: 1px solid var(--border-color, #E3E9F0);
        transition: all 0.3s ease;
        display: flex;
        flex-direction: column;
    }
    
    .opportunity-card:hover {
        transform: translateY(-4px);
        box-shadow: 0 8px 32px rgba(0,0,0,0.08);
    }
    
    .opportunity-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 12px;
        margin-bottom: 8px;
    }
    
    .opportunity-title {
        font-size: 17px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
        margin: 0;
        flex: 1;
    }
    
    .opportunity-badge {
        font-size: 11px;
        font-weight: 600;
        padding: 2px 10px;
        border-radius: 50px;
        background: #EDF7F3;
        color: #2D6B56;
        white-space: nowrap;
    }
    
    .opportunity-company {
        font-size: 14px;
        color: var(--secondary-text, #6B7789);
        margin-bottom: 12px;
    }
    
    .opportunity-description {
        font-size: 14px;
        color: var(--secondary-text, #6B7789);
        line-height: 1.6;
        flex: 1;
        margin-bottom: 16px;
    }
    
    .opportunity-footer {
        display: flex;
        gap: 16px;
        font-size: 13px;
        color: var(--secondary-text, #6B7789);
        margin-bottom: 16px;
    }
    
    .btn-sm {
        padding: 6px 16px;
        font-size: 13px;
        border-radius: 6px;
    }
    
    .btn-primary {
        background: var(--accent-color, #3E6291);
        color: white;
        border: none;
        text-decoration: none;
        display: inline-block;
        text-align: center;
        transition: all 0.3s ease;
    }
    
    .btn-primary:hover {
        background: var(--accent-dark, #2A4A6F);
        color: white;
    }
    
    .btn-secondary {
        background: var(--page-bg, #F7F9FC);
        color: var(--primary-text, #2F3B52);
        border: 1px solid var(--border-color, #E3E9F0);
        text-decoration: none;
        display: inline-block;
        padding: 10px 24px;
        border-radius: 6px;
        transition: all 0.3s ease;
    }
    
    .btn-secondary:hover {
        background: var(--border-color, #E3E9F0);
    }
    
    /* ==========================================
       PARTNERS SECTION
       ========================================== */
    .partners-section {
        padding: 60px 24px;
        background: var(--page-bg, #F7F9FC);
    }
    
    .partners-carousel {
        max-width: 560px;
        margin: 0 auto;
    }

    .carousel-viewport {
        overflow: hidden;
        border-radius: 12px;
    }

    .carousel-track {
        display: flex;
        transition: transform 450ms ease;
        will-change: transform;
    }

    .carousel-slide {
        flex: 0 0 100%;
        min-width: 0;
    }

    .carousel-controls {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 16px;
        margin-top: 20px;
    }

    .carousel-arrow {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        width: 40px;
        height: 40px;
        border: 1px solid var(--border-color);
        border-radius: 50%;
        background: var(--card-bg);
        color: var(--primary-text);
        font: inherit;
        font-size: 20px;
        cursor: pointer;
    }

    .carousel-arrow:hover, .carousel-arrow:focus-visible {
        border-color: var(--forest);
        color: var(--forest);
    }

    .carousel-dots {
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }

    .carousel-dot {
        width: 9px;
        height: 9px;
        padding: 0;
        border: 0;
        border-radius: 8px;
        background: #B8C0B9;
        cursor: pointer;
        transition: width 180ms ease, background-color 180ms ease;
    }

    .carousel-dot.is-active {
        width: 24px;
        background: var(--forest);
    }
    
    .partner-card {
        background: transparent;
        padding: 24px;
        border-radius: 0;
        text-align: center;
        border: 0;
        min-height: 220px;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: center;
    }
    
    .partner-logo {
        display: block;
        width: min(220px, 100%);
        height: 100px;
        object-fit: contain;
        object-position: center;
        margin: 0 auto 12px;
    }

    .partner-mark {
        width: 44px;
        height: 44px;
        border-radius: 50%;
        background: var(--page-bg);
        color: var(--forest);
        font-family: 'Fraunces', serif;
        font-weight: 600;
        font-size: 18px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin: 0 auto 12px;
    }
    
    .partner-name {
        font-size: 16px;
        font-weight: 600;
        color: var(--primary-text, #2F3B52);
        margin-bottom: 4px;
    }
    
    .partner-industry {
        font-size: 13px;
        color: var(--secondary-text, #6B7789);
        margin-bottom: 12px;
    }
    
    .partner-link {
        font-size: 13px;
        color: var(--accent-color, #3E6291);
        text-decoration: none;
        font-weight: 500;
    }
    
    .partner-link:hover {
        text-decoration: underline;
    }
    
    /* ==========================================
       CTA SECTION
       ========================================== */
    .cta-section {
        padding: 64px 24px;
        background: var(--forest);
    }
    
    .cta-container {
        max-width: 800px;
        margin: 0 auto;
        text-align: center;
    }
    
    .cta-title {
        font-size: 32px;
        font-weight: 700;
        color: white;
        margin-bottom: 12px;
    }
    
    .cta-text {
        font-size: 17px;
        color: rgba(255,255,255,0.85);
        margin-bottom: 28px;
    }
    
    .btn-cta {
        background: white;
        color: var(--accent-color, #3E6291);
        padding: 14px 36px;
        border-radius: 8px;
        font-size: 16px;
        font-weight: 600;
        text-decoration: none;
        display: inline-block;
        transition: all 0.3s ease;
    }
    
    .btn-cta:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 32px rgba(255,255,255,0.25);
        color: var(--forest);
    }
    
    /* ==========================================
       RESPONSIVE
       ========================================== */
    @media (max-width: 1024px) {
        .hero-title {
            font-size: 36px;
        }
        
        .stats-container {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .steps-timeline {
            grid-template-columns: repeat(2, 1fr);
            row-gap: 40px;
        }

        .steps-timeline::before {
            display: none;
        }
        
    }
    
    @media (max-width: 768px) {
        .hero-container {
            flex-direction: column;
            gap: 40px;
            text-align: center;
        }
        
        .hero-subtitle {
            max-width: 100%;
            margin-left: auto;
            margin-right: auto;
        }
        
        .hero-buttons {
            justify-content: center;
        }
        
        .hero-path-card {
            min-width: auto;
            padding: 28px 24px;
            width: 100%;
            max-width: 400px;
        }
        
        .hero-title {
            font-size: 30px;
        }
        
        .stats-container {
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }
        
        .stat-card .stat-number {
            font-size: 22px;
        }
        
        .steps-timeline {
            grid-template-columns: 1fr;
            max-width: 400px;
            margin: 0 auto;
            row-gap: 28px;
        }
        
        .section-title {
            font-size: 26px;
        }
        
        .cta-title {
            font-size: 26px;
        }
    }
    
    @media (max-width: 480px) {
        .hero-section {
            padding: 40px 16px 60px;
        }
        
        .hero-title {
            font-size: 24px;
        }
        
        .hero-subtitle {
            font-size: 15px;
        }
        
        .stats-container {
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }
        
        .stat-card {
            padding: 16px;
        }
        
        .stat-card .stat-number {
            font-size: 20px;
        }
        
        .stat-card .stat-label {
            font-size: 12px;
        }
        
        .hero-path-card {
            padding: 24px 20px;
        }

        .hero-path-number {
            font-size: 34px;
        }

        .path-node {
            font-size: 12px;
        }
        
        .btn-hero {
            padding: 10px 20px;
            font-size: 14px;
            width: 100%;
            text-align: center;
        }
        
        .hero-buttons {
            flex-direction: column;
            width: 100%;
        }
    }
</style>

<style>
    @media (prefers-reduced-motion: reduce) {
        .carousel-track { transition: none; }
    }
</style>

<script>
document.querySelectorAll('[data-carousel]').forEach((carousel) => {
    const track = carousel.querySelector('.carousel-track');
    const slides = Array.from(carousel.querySelectorAll('.carousel-slide'));
    const dots = Array.from(carousel.querySelectorAll('[data-carousel-dot]'));
    const controls = carousel.querySelector('[data-carousel-controls]');
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let activeIndex = 0;
    let timer = null;

    if (slides.length < 2) {
        controls.hidden = true;
        return;
    }

    const showSlide = (index) => {
        activeIndex = (index + slides.length) % slides.length;
        track.style.transform = `translateX(-${activeIndex * 100}%)`;
        slides.forEach((slide, slideIndex) => {
            const isHidden = slideIndex !== activeIndex;
            slide.setAttribute('aria-hidden', String(isHidden));
            slide.inert = isHidden;
        });
        dots.forEach((dot, dotIndex) => {
            const isActive = dotIndex === activeIndex;
            dot.classList.toggle('is-active', isActive);
            dot.setAttribute('aria-pressed', String(isActive));
        });
    };

    const stopAutoplay = () => {
        window.clearInterval(timer);
        timer = null;
    };

    const startAutoplay = () => {
        if (reducedMotion || timer || carousel.matches(':hover') || carousel.contains(document.activeElement) || document.hidden) return;
        timer = window.setInterval(() => showSlide(activeIndex + 1), 4500);
    };

    carousel.querySelector('[data-carousel-prev]').addEventListener('click', () => showSlide(activeIndex - 1));
    carousel.querySelector('[data-carousel-next]').addEventListener('click', () => showSlide(activeIndex + 1));
    dots.forEach((dot) => dot.addEventListener('click', () => showSlide(Number(dot.dataset.carouselDot))));

    carousel.addEventListener('mouseenter', stopAutoplay);
    carousel.addEventListener('mouseleave', startAutoplay);
    carousel.addEventListener('focusin', stopAutoplay);
    carousel.addEventListener('focusout', (event) => {
        if (!carousel.contains(event.relatedTarget)) startAutoplay();
    });
    document.addEventListener('visibilitychange', () => document.hidden ? stopAutoplay() : startAutoplay());

    startAutoplay();
});
</script>

<?php
// Include footer
require_once dirname(__DIR__) . '/includes/footer.php';
?>