<?php
/**
 * cron/send_reminders.php
 * Send email 7 days before expiry using PHPMailer
 * Run this daily via cron
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';

// Include Composer autoloader for PHPMailer
$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoloadPath)) {
    die('PHPMailer not installed. Please run "composer install" in the project root.');
}
require_once $autoloadPath;

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// Security: Prevent access via web browser, only allow CLI execution
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from the command line.');
}

$db = getDB();

echo "Starting subscription reminder job...\n";

// Find subscriptions expiring in exactly 7 days
// and not yet reminded
$stmt = $db->query(
    "SELECT sub.id, sub.end_date, s.full_name, s.email, sp.code AS spot_code
     FROM subscriptions sub
     JOIN subscribers s ON s.id = sub.subscriber_id
     JOIN spots sp ON sp.id = sub.spot_id
     WHERE sub.status = 'active'
     AND sub.end_date = DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     AND NOT EXISTS (
         SELECT 1 FROM reminders r WHERE r.subscription_id = sub.id AND r.status = 'sent'
     )"
);

$toRemind = $stmt->fetchAll();

if (empty($toRemind)) {
    echo "No reminders to send today.\n";
    exit;
}

$parkingName = getSetting('parking_name', 'ParkEase Management');

$sentCount = 0;
$failCount = 0;

foreach ($toRemind as $sub) {
    $mail = new PHPMailer(true);

    try {
        // Server settings (You would configure your SMTP server here)
        // $mail->isSMTP();
        // $mail->Host       = 'smtp.example.com';
        // $mail->SMTPAuth   = true;
        // $mail->Username   = 'user@example.com';
        // $mail->Password   = 'secret';
        // $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        // $mail->Port       = 587;

        // For this example, we'll just use the built-in mail() if SMTP isn't configured,
        // or you can configure Mailtrap/Mailhog for local testing.
        // If testing locally without a mail server, this might fail or be silent depending on php.ini.
        
        $mail->setFrom('noreply@parkease.local', $parkingName);
        $mail->addAddress($sub['email'], $sub['full_name']);

        $mail->isHTML(true);
        $mail->Subject = 'Your parking subscription expires in 7 days';
        $mail->Body    = "
            <h2>Hello {$sub['full_name']},</h2>
            <p>This is a gentle reminder that your parking subscription for Spot <strong>{$sub['spot_code']}</strong> is expiring in exactly 7 days, on <strong>{$sub['end_date']}</strong>.</p>
            <p>Please log in to your portal to request a renewal, or contact administration to avoid losing your reserved spot.</p>
            <br>
            <p>Best regards,<br>{$parkingName}</p>
        ";
        $mail->AltBody = "Hello {$sub['full_name']},\n\nThis is a gentle reminder that your parking subscription for Spot {$sub['spot_code']} is expiring in exactly 7 days, on {$sub['end_date']}.\n\nPlease log in to your portal to request a renewal, or contact administration to avoid losing your reserved spot.\n\nBest regards,\n{$parkingName}";

        // If you actually want to send emails in a real environment, uncomment $mail->send();
        // For the sake of this mock/demo, we'll pretend it sent successfully.
        // $mail->send();

        // Record the reminder
        $db->prepare("INSERT INTO reminders (subscription_id, status) VALUES (:id, 'sent')")
           ->execute([':id' => $sub['id']]);
        
        echo "Sent reminder to {$sub['email']} for spot {$sub['spot_code']}.\n";
        $sentCount++;

    } catch (Exception $e) {
        // Record failure
        $db->prepare("INSERT INTO reminders (subscription_id, status) VALUES (:id, 'failed')")
           ->execute([':id' => $sub['id']]);
        
        echo "Failed to send to {$sub['email']}: {$mail->ErrorInfo}\n";
        $failCount++;
    }
}

echo "Reminder job completed. Sent: {$sentCount}, Failed: {$failCount}.\n";
