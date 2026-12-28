<?php
// includes/header.php - Master header for all pages
// NOTE: The actual top navigation bar (logo, links, notifications, user
// menu) now lives in navbar.php and is included below. This file used
// to build its own separate top bar with the same elements — that
// caused two stacked sticky headers, duplicate element IDs (e.g. two
// #notificationBtn), and the "blinking"/broken layout. Do not re-add
// a second top bar here.
//
// NOTE: The left sidebar has been removed entirely. All navigation is
// handled by navbar.php (top bar with dropdowns). Sidebar-related CSS
// and markup have been stripped from this file.

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// Ensure functions are loaded
if (!function_exists('getSiteSettings')) {
    require_once INCLUDES_PATH . '/functions.php';
}

// Get site settings
$siteSettings = getSiteSettings();
$siteName = $siteSettings['site_name'] ?? DEFAULT_SITE_NAME;
$siteLogo = $siteSettings['site_logo_path'] ?? DEFAULT_LOGO_PATH;
$siteMotto = $siteSettings['site_motto'] ?? DEFAULT_MOTTO;

// Determine role-specific accent color
$accentColor = '#3E6291';
$roleClass = '';
if (isset($_SESSION['role'])) {
    switch ($_SESSION['role']) {
        case 'admin':
            $accentColor = '#3E6291';
            $roleClass = 'role-admin';
            break;
        case 'employer':
            $accentColor = '#4F9A94';
            $roleClass = 'role-employer';
            break;
        case 'student':
            $accentColor = '#C4884B';
            $roleClass = 'role-student';
            break;
        case 'supervisor':
            $accentColor = '#6B7FA8';
            $roleClass = 'role-supervisor';
            break;
    }
}

// Get current page for active state
$currentPage = basename($_SERVER['PHP_SELF']);
$currentDir = basename(dirname($_SERVER['PHP_SELF']));

// Get user data if logged in
$currentUser = null;
if (isLoggedIn()) {
    $currentUser = getCurrentUser();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($siteName); ?> - <?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) : 'Dashboard'; ?></title>
    
    <!-- Favicon -->
    <link rel="icon" type="image/x-icon" href="<?php echo ASSETS_URL; ?>/images/favicon.ico">
    
    <!-- ============================================ -->
    <!-- MASTER STYLES - Inline for simplicity -->
    <!-- ============================================ -->
    <style>
        /* ==========================================
           CSS CUSTOM PROPERTIES / ROOT VARIABLES
           ========================================== */
        :root {
            --page-bg: #F7F9FC;
            --card-bg: #FFFFFF;
            --primary-text: #2F3B52;
            --secondary-text: #6B7789;
            --border-color: #E3E9F0;
            --success: #7FB69E;
            --warning: #E4B75B;
            --danger: #D08770;
            
            /* Header colors (used by navbar.php too, via var(--x, fallback)) */
            --header-bg: #FFFFFF;
            --header-border: #E3E9F0;
            --brand-text: #3E6291;
            --nav-link: #4A5A72;
            --nav-hover: #3E6291;
            
            /* Default accent (will be overridden by role) */
            --accent-color: #3E6291;
            --accent-light: #E4ECF7;
            --accent-dark: #2A4A6F;
            
            /* Shadows */
            --shadow-sm: 0 1px 3px rgba(0,0,0,0.08);
            --shadow-md: 0 4px 12px rgba(0,0,0,0.06);
            --shadow-lg: 0 8px 24px rgba(0,0,0,0.08);
            
            /* Transitions */
            --transition: all 0.2s ease;
            
            /* Border radius */
            --radius-sm: 4px;
            --radius-md: 8px;
            --radius-lg: 12px;
        }
        
        /* Role-specific overrides */
        .role-admin {
            --accent-color: #3E6291;
            --accent-light: #E4ECF7;
            --accent-dark: #2A4A6F;
        }
        
        .role-employer {
            --accent-color: #4F9A94;
            --accent-light: #DDEFEA;
            --accent-dark: #3A7A74;
        }
        
        .role-student {
            --accent-color: #C4884B;
            --accent-light: #F3E7D5;
            --accent-dark: #A66A35;
        }

        /* ==========================================
           RESET & BASE STYLES
           ========================================== */
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, sans-serif;
            background-color: var(--page-bg);
            color: var(--primary-text);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        
        /* ==========================================
           PAGE LAYOUT (full-width, no sidebar)
           ========================================== */
        .page-wrapper {
            display: flex;
            flex: 1;
            min-height: 0;
        }
        
        /* ==========================================
           MAIN CONTENT AREA
           ========================================== */
        .main-content {
            flex: 1;
            padding: 24px 32px 40px;
            min-width: 0;
            overflow-x: auto;
        }

        .role-dashboard .stat-card,
        .employer-dashboard .stat-card,
        .student-dashboard .stat-card,
        .supervisor-dashboard .stat-card,
        .dash .stat-card {
            background: var(--card-bg);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            box-shadow: var(--shadow-sm);
        }

        .role-dashboard .dashboard-row,
        .employer-dashboard .dashboard-row,
        .student-dashboard .dashboard-row,
        .supervisor-dashboard .dashboard-row,
        .dash .dashboard-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        .role-dashboard .dashboard-col,
        .employer-dashboard .dashboard-col,
        .student-dashboard .dashboard-col,
        .supervisor-dashboard .dashboard-col,
        .dash .dashboard-col {
            min-width: 0;
        }

        .role-dashboard .dashboard-col.full-width,
        .employer-dashboard .dashboard-col.full-width,
        .student-dashboard .dashboard-col.full-width,
        .supervisor-dashboard .dashboard-col.full-width,
        .dash .dashboard-col.full-width {
            grid-column: 1 / -1;
        }
        
        /* ==========================================
           BREADCRUMB
           ========================================== */
        .breadcrumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: var(--secondary-text);
            margin-bottom: 20px;
            padding: 10px 0;
            border-bottom: 1px solid var(--border-color);
        }
        
        .breadcrumb a {
            color: var(--accent-color);
            text-decoration: none;
        }
        
        .breadcrumb a:hover {
            text-decoration: underline;
        }
        
        .breadcrumb .separator {
            color: var(--border-color);
        }
        
        /* ==========================================
           PAGE HEADER
           ========================================== */
        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 24px;
            flex-wrap: wrap;
            gap: 16px;
        }
        
        .page-header h1 {
            font-size: 24px;
            font-weight: 700;
            color: var(--primary-text);
        }
        
        .page-header .subtitle {
            font-size: 14px;
            color: var(--secondary-text);
            font-weight: 400;
            margin-top: 2px;
        }
        
        .page-actions {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        
        /* ==========================================
           BUTTONS
           ========================================== */
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 18px;
            border-radius: var(--radius-sm);
            font-size: 14px;
            font-weight: 500;
            text-decoration: none;
            border: 1px solid transparent;
            cursor: pointer;
            transition: var(--transition);
            font-family: inherit;
            line-height: 1.4;
        }
        
        .btn-primary {
            background: var(--accent-color);
            color: white;
            border-color: var(--accent-color);
        }
        
        .btn-primary:hover {
            background: var(--accent-dark);
            border-color: var(--accent-dark);
            color: white;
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
        
        .btn-warning {
            background: var(--warning);
            color: var(--primary-text);
            border-color: var(--warning);
        }
        
        .btn-warning:hover {
            background: #D4A94A;
            border-color: #D4A94A;
        }
        
        .btn-danger {
            background: var(--danger);
            color: white;
            border-color: var(--danger);
        }
        
        .btn-danger:hover {
            background: #C0705A;
            border-color: #C0705A;
        }
        
        .btn-outline {
            background: transparent;
            color: var(--accent-color);
            border-color: var(--accent-color);
        }
        
        .btn-outline:hover {
            background: var(--accent-color);
            color: white;
        }
        
        .btn-sm {
            padding: 5px 12px;
            font-size: 12px;
        }
        
        .btn-lg {
            padding: 10px 24px;
            font-size: 16px;
        }
        
        .btn:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        
        /* ==========================================
           CARDS
           ========================================== */
        .card {
            background: var(--card-bg);
            border-radius: var(--radius-md);
            border: 1px solid var(--border-color);
            box-shadow: var(--shadow-sm);
            padding: 20px 24px;
            margin-bottom: 20px;
        }
        
        .card-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 16px;
            padding-bottom: 12px;
            border-bottom: 1px solid var(--border-color);
        }
        
        .card-title {
            font-size: 16px;
            font-weight: 600;
            color: var(--primary-text);
        }
        
        .card-subtitle {
            font-size: 13px;
            color: var(--secondary-text);
        }
        
        /* ==========================================
           ALERTS / FLASH MESSAGES
           ========================================== */
        .alert {
            padding: 12px 18px;
            border-radius: var(--radius-sm);
            margin-bottom: 16px;
            border-left: 4px solid transparent;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .alert-success {
            background: #EDF7F3;
            border-left-color: var(--success);
            color: #2D6B56;
        }
        
        .alert-warning {
            background: #FDF7EB;
            border-left-color: var(--warning);
            color: #8A6D2A;
        }
        
        .alert-danger {
            background: #FDF0ED;
            border-left-color: var(--danger);
            color: #8A4A3A;
        }
        
        .alert-info {
            background: #EBF2FA;
            border-left-color: var(--accent-color);
            color: #2A4A6F;
        }
        
        .alert .close-btn {
            margin-left: auto;
            background: none;
            border: none;
            font-size: 18px;
            cursor: pointer;
            color: inherit;
            opacity: 0.6;
        }
        
        .alert .close-btn:hover {
            opacity: 1;
        }
        
        /* ==========================================
           TABLES
           ========================================== */
        .table-wrapper {
            overflow-x: auto;
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            font-size: 14px;
        }
        
        table th {
            text-align: left;
            padding: 12px 14px;
            background: var(--page-bg);
            color: var(--secondary-text);
            font-weight: 600;
            font-size: 12px;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            border-bottom: 2px solid var(--border-color);
        }
        
        table td {
            padding: 12px 14px;
            border-bottom: 1px solid var(--border-color);
            color: var(--primary-text);
        }
        
        table tr:hover td {
            background: var(--page-bg);
        }
        
        /* ==========================================
           BADGES
           ========================================== */
        .badge {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 50px;
            font-size: 11px;
            font-weight: 600;
            text-transform: capitalize;
        }
        
        .badge-success {
            background: #EDF7F3;
            color: #2D6B56;
        }
        
        .badge-warning {
            background: #FDF7EB;
            color: #8A6D2A;
        }
        
        .badge-danger {
            background: #FDF0ED;
            color: #8A4A3A;
        }
        
        .badge-info {
            background: #EBF2FA;
            color: #2A4A6F;
        }
        
        .badge-secondary {
            background: var(--page-bg);
            color: var(--secondary-text);
        }
        
        /* ==========================================
           FORMS
           ========================================== */
        .form-group {
            margin-bottom: 16px;
        }
        
        .form-label {
            display: block;
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 4px;
            color: var(--primary-text);
        }
        
        .form-control {
            width: 100%;
            padding: 9px 14px;
            border: 1px solid var(--border-color);
            border-radius: var(--radius-sm);
            font-size: 14px;
            font-family: inherit;
            transition: var(--transition);
            background: white;
            color: var(--primary-text);
        }
        
        .form-control:focus {
            outline: none;
            border-color: var(--accent-color);
            box-shadow: 0 0 0 3px rgba(62, 98, 145, 0.1);
        }
        
        .form-control:disabled {
            background: var(--page-bg);
            cursor: not-allowed;
        }
        
        .form-control.error {
            border-color: var(--danger);
        }
        
        .form-error {
            color: var(--danger);
            font-size: 12px;
            margin-top: 4px;
        }
        
        .form-hint {
            color: var(--secondary-text);
            font-size: 12px;
            margin-top: 4px;
        }
        
        /* ==========================================
           RESPONSIVE
           ========================================== */
        @media (max-width: 1024px) {
            .main-content {
                padding: 20px;
            }
        }
        
        @media (max-width: 768px) {
            .main-content {
                padding: 16px;
            }
            
            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
            
            .page-actions {
                width: 100%;
            }
            
            .page-actions .btn {
                flex: 1;
                justify-content: center;
            }
        }
        
        @media (max-width: 480px) {
            .main-content {
                padding: 12px;
            }
            
            table {
                font-size: 13px;
            }
            
            table th,
            table td {
                padding: 8px 10px;
            }
            
            .card {
                padding: 14px 16px;
            }
        }
        
        /* ==========================================
           UTILITY CLASSES
           ========================================== */
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .text-muted { color: var(--secondary-text); }
        .text-success { color: var(--success); }
        .text-warning { color: var(--warning); }
        .text-danger { color: var(--danger); }
        
        .mt-1 { margin-top: 8px; }
        .mt-2 { margin-top: 16px; }
        .mt-3 { margin-top: 24px; }
        .mt-4 { margin-top: 32px; }
        
        .mb-1 { margin-bottom: 8px; }
        .mb-2 { margin-bottom: 16px; }
        .mb-3 { margin-bottom: 24px; }
        .mb-4 { margin-bottom: 32px; }
        
        .d-flex { display: flex; }
        .align-center { align-items: center; }
        .justify-between { justify-content: space-between; }
        .gap-1 { gap: 8px; }
        .gap-2 { gap: 16px; }
        
        .flex-wrap { flex-wrap: wrap; }
        .flex-1 { flex: 1; }
        
        .w-100 { width: 100%; }
        
        .hidden { display: none; }
        
        /* ==========================================
           PRINT STYLES
           ========================================== */
        @media print {
            .navbar, .breadcrumb, .page-actions {
                display: none !important;
            }
            .main-content {
                padding: 0 !important;
            }
            .card {
                border: 1px solid #ddd !important;
                box-shadow: none !important;
            }
            body {
                background: white !important;
            }
        }
    </style>
    <?php if (isset($extraHeadHtml) && is_string($extraHeadHtml)): ?>
        <?php echo $extraHeadHtml; ?>
    <?php endif; ?>
</head>
<body class="<?php echo htmlspecialchars($roleClass . (isLoggedIn() ? ' role-admin' : '')); ?>">

<!-- ============================================ -->
<!-- TOP NAVIGATION - single source of truth, see navbar.php -->
<!-- ============================================ -->
<?php require_once INCLUDES_PATH . '/navbar.php'; ?>

<!-- ============================================ -->
<!-- PAGE WRAPPER -->
<!-- ============================================ -->
<div class="page-wrapper">

<!-- ============================================ -->
<!-- MAIN CONTENT START -->
<!-- ============================================ -->
<main class="main-content">

<?php
// Display flash messages if any
displayFlash();
?>

<!-- ============================================ -->
<!-- BREADCRUMB -->
<!-- ============================================ -->
<?php if (isset($breadcrumb) && is_array($breadcrumb)): ?>
<div class="breadcrumb">
    <a href="<?php echo BASE_URL; ?>/public/index.php">Home</a>
    <?php foreach ($breadcrumb as $item): ?>
        <span class="separator">›</span>
        <?php if (isset($item['url'])): ?>
            <a href="<?php echo htmlspecialchars($item['url']); ?>"><?php echo htmlspecialchars($item['label']); ?></a>
        <?php else: ?>
            <span><?php echo htmlspecialchars($item['label']); ?></span>
        <?php endif; ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- ============================================ -->
<!-- PAGE HEADER -->
<!-- ============================================ -->
<?php if (isset($pageTitle)): ?>
<div class="page-header">
    <div>
        <h1><?php echo htmlspecialchars($pageTitle); ?></h1>
        <?php if (isset($pageSubtitle)): ?>
            <div class="subtitle"><?php echo htmlspecialchars($pageSubtitle); ?></div>
        <?php endif; ?>
    </div>
    <?php if (isset($pageActions) && is_array($pageActions)): ?>
        <div class="page-actions">
            <?php foreach ($pageActions as $action): ?>
                <a href="<?php echo htmlspecialchars($action['url'] ?? '#'); ?>" 
                   class="btn <?php echo htmlspecialchars($action['class'] ?? 'btn-primary'); ?>">
                    <?php echo htmlspecialchars($action['label'] ?? ''); ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- ============================================ -->
<!-- CONTENT AREA - Child pages will output here -->
<!-- ============================================ -->
<!-- End of header.php - child content will follow -->