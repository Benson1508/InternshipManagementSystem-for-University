<?php
// public/contact.php - Contact information page

$pageTitle = 'Contact Us';

require_once dirname(__DIR__) . '/config/config.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/functions.php';
require_once dirname(__DIR__) . '/includes/mailer.php';

$supportEmail = filter_var(SMTP_FROM_EMAIL, FILTER_VALIDATE_EMAIL)
    ? SMTP_FROM_EMAIL
    : '';
$errors = [];
$senderEmail = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senderEmail = trim($_POST['email'] ?? '');
    $message = trim($_POST['message'] ?? '');

    if (!validateCsrf()) {
        $errors[] = 'Security validation failed. Please refresh the page and try again.';
    } elseif ($supportEmail === '') {
        $errors[] = 'Contact email is not configured. Please try again later.';
    } else {
        if (!validateEmail($senderEmail)) {
            $errors[] = 'Enter a valid email address.';
        }

        if ($message === '') {
            $errors[] = 'Enter a message.';
        } elseif (mb_strlen($message) > 10000) {
            $errors[] = 'Your message must be 10,000 characters or fewer.';
        }
    }

    if (!$errors) {
        $contactMessageId = dbInsert('contact_messages', [
            'sender_email' => $senderEmail,
            'message' => $message,
            'created_at' => date('Y-m-d H:i:s')
        ]);

        $subject = 'Contact Us message';
        $safeSenderEmail = htmlspecialchars($senderEmail, ENT_QUOTES, 'UTF-8');
        $safeMessage = nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8'));
        $emailBody = '<p>New message from the Contact Us form.</p>'
            . '<p><strong>Reply to:</strong> ' . $safeSenderEmail . '</p>'
            . '<p><strong>Message:</strong></p><p>' . $safeMessage . '</p>';
        $plainBody = "New message from the Contact Us form.\n"
            . "Reply to: {$senderEmail}\n\n"
            . "Message:\n{$message}";

        $emailSent = $supportEmail !== ''
            && sendEmail($supportEmail, $subject, $emailBody, $plainBody, [], [], [], $senderEmail);

        if ($emailSent) {
            setFlash('success', 'Your message has been sent. We will get back to you by email.');
        } else {
            error_log('Contact form email notification could not be sent for message ' . (int)$contactMessageId . '.');
            setFlash('warning', 'Your message was received and saved. The support team can view it in the system and will get back to you by email.');
        }

        redirect(BASE_URL . '/public/contact.php');
        exit;
    }
}

require_once dirname(__DIR__) . '/includes/header.php';
?>

<section class="contact-page" style="max-width: 900px; margin: 0 auto; padding: 48px 24px;">
    <div style="text-align: center; margin-bottom: 32px;">
        <h1>Contact Us</h1>
        <p>Need help with the Internship Management System? Get in touch with our support team.</p>
    </div>

    <div style="max-width: 680px; margin: 0 auto; padding: 32px; background: var(--card-bg); border: 1px solid var(--border-color); border-radius: 12px;">
        <?php displayFlash(); ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger" role="alert">
                <strong>Your message could not be sent:</strong>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo htmlspecialchars($error); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="<?php echo BASE_URL; ?>/public/contact.php">
            <?php echo csrfField(); ?>

            <div class="form-group">
                <label class="form-label" for="email">Your email address</label>
                <input class="form-control"
                       type="email"
                       id="email"
                       name="email"
                       value="<?php echo htmlspecialchars($senderEmail, ENT_QUOTES, 'UTF-8'); ?>"
                       maxlength="254"
                       autocomplete="email"
                       required>
            </div>

            <div class="form-group" style="margin-top: 20px;">
                <label class="form-label" for="message">Message</label>
                <textarea class="form-control"
                          id="message"
                          name="message"
                          rows="7"
                          maxlength="10000"
                          required><?php echo htmlspecialchars($message, ENT_QUOTES, 'UTF-8'); ?></textarea>
                <small class="form-hint">Up to 10,000 characters.</small>
            </div>

            <button class="btn btn-primary" type="submit" style="margin-top: 20px;">
                Send Message
            </button>
        </form>

        <?php if ($supportEmail !== ''): ?>
            <p style="margin-top: 24px;">
                Your message will be sent to
                <a href="mailto:<?php echo htmlspecialchars($supportEmail, ENT_QUOTES, 'UTF-8'); ?>">
                    <?php echo htmlspecialchars($supportEmail); ?>
                </a>.
            </p>
        <?php endif; ?>
    </div>
</section>

<?php require_once dirname(__DIR__) . '/includes/footer.php'; ?>
