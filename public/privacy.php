<?php
// public/privacy.php - Privacy policy

$pageTitle = 'Privacy Policy';

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section style="max-width: 900px; margin: 0 auto; padding: 48px 24px;">
    <h1>Privacy Policy</h1>
    <p>We respect your privacy and are committed to protecting the personal information you provide when using the Internship Management System.</p>

    <h2>Information We Collect</h2>
    <p>The system stores information needed to manage accounts, internship applications, placements, evaluations, and communication. This may include your name, student or employment details, email address, phone number, and information submitted through the system.</p>

    <h2>How We Use Information</h2>
    <p>Information is used to provide and administer system services, support internship placement activities, communicate with users, and maintain system security and records.</p>

    <h2>Access and Protection</h2>
    <p>Access to personal information is limited to authorized users according to their roles. Users should keep their login credentials confidential and notify the system administrator if they believe their account has been accessed without permission.</p>

    <h2>Questions</h2>
    <p>For questions about this policy or your information, please contact the system administrator through the <a href="<?php echo BASE_URL; ?>/public/contact.php">Contact Us</a> page.</p>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
