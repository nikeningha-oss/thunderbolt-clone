
<?php

require_once __DIR__ . '/config/mail.php';

try {
    $mail = createMailer();

    // Send test email to the administrator
    $mail->addAddress($_ENV['ADMIN_EMAIL']);

    $mail->isHTML(true);
    $mail->Subject = 'Thunderbolt Carriers - Email Test';

    $mail->Body = '
        <h2>Thunderbolt Carriers</h2>
        <p>Your Gmail SMTP connection is working!</p>
        <p>PHPMailer is successfully sending emails from your website.</p>
    ';

    $mail->AltBody = 'Thunderbolt Carriers email connection test successful.';

    $mail->send();

    echo "SUCCESS: Test email sent successfully!";

} catch (Exception $e) {
    error_log('Mail error: ' . $e->getMessage());

    echo "ERROR: Email could not be sent. Check your SMTP configuration.";
}
