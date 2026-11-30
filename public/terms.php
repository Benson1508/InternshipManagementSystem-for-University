<?php
// public/terms.php - Terms of service

$pageTitle = 'Terms of Service';

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/header.php';
?>

<section style="max-width: 900px; margin: 0 auto; padding: 48px 24px;">
    <h1>Terms of Service</h1>
    <p>By accessing or using the Internship Management System, you agree to use it responsibly and in accordance with these terms and applicable institutional policies.</p>

    <h2>Accounts</h2>
    <p>You are responsible for providing accurate information, keeping your login credentials secure, and using only the account assigned to you. Notify the system administrator if you suspect unauthorized access to your account.</p>

    <h2>Acceptable Use</h2>
    <p>Use the system only for its intended internship management activities. Do not attempt to access information or functions you are not authorized to use, disrupt the service, or submit information that is knowingly false or misleading.</p>

    <h2>System Information</h2>
    <p>Information in the system is provided to support internship applications, placements, supervision, reporting, and evaluation. Users should contact the relevant administrator if they identify information that needs correction.</p>

    <h2>Changes and Support</h2>
    <p>System features and these terms may be updated as needed. For questions or assistance, please contact the system administrator through the <a href="<?php echo BASE_URL; ?>/public/contact.php">Contact Us</a> page.</p>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
