<?php
/**
 * api/client_cancel.php
 * Handles active subscription cancellation by the client
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAuth('subscriber');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

csrf_verify();

$db = getDB();
$userId = (int)$_SESSION['user_id'];

// Get active/pending subscriptions for this user
$stmt = $db->prepare("
    SELECT sub.id, sub.spot_id, sub.status 
    FROM subscriptions sub
    JOIN subscribers s ON s.id = sub.subscriber_id
    WHERE s.user_id = :uid AND sub.status IN ('active', 'pending')
");
$stmt->execute([':uid' => $userId]);
$subs = $stmt->fetchAll();

if (!$subs) {
    jsonResponse(['success' => false, 'message' => 'No active or pending subscription found.']);
}

$db->beginTransaction();
try {
    foreach ($subs as $sub) {
        // Cancel subscription
        $db->prepare("UPDATE subscriptions SET status = 'cancelled' WHERE id = :id")
           ->execute([':id' => $sub['id']]);

        // Free the spot
        $db->prepare("UPDATE spots SET status = 'free', vehicle_plate = NULL WHERE id = :id")
           ->execute([':id' => $sub['spot_id']]);

        $type = $sub['status'] === 'pending' ? 'pre-booked ' : '';
        logActivity('cancel', 'subscriptions', (int)$sub['id'], "Subscriber self-cancelled their {$type}subscription");
    }

    $db->commit();
    jsonResponse(['success' => true, 'message' => 'Subscription cancelled successfully.']);

} catch (Exception $e) {
    $db->rollBack();
    jsonResponse(['success' => false, 'message' => 'Cancellation failed. Try again.'], 500);
}
