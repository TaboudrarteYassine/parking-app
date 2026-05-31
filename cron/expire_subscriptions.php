<?php
/**
 * cron/expire_subscriptions.php
 * 1. Auto-expire subscriptions where end_date < today and free their spots
 * 2. Auto-activate pending pre-booked subscriptions whose start_date <= today
 * Run this daily via cron
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';

// Security: Prevent access via web browser, only allow CLI execution
if (php_sapi_name() !== 'cli') {
    die('This script can only be run from the command line.');
}

$db = getDB();

echo "Starting daily subscription maintenance job...\n";

// ── STEP 1: Expire overdue active subscriptions ───────────────────────────────
$stmt = $db->query(
    "SELECT id, spot_id, subscriber_id FROM subscriptions
     WHERE status = 'active' AND end_date < CURDATE()"
);
$expiredSubs = $stmt->fetchAll();

$expiredCount = 0;
if (!empty($expiredSubs)) {
    $db->beginTransaction();
    try {
        foreach ($expiredSubs as $sub) {
            $subId  = (int)$sub['id'];
            $spotId = (int)$sub['spot_id'];

            // Check if this spot has a pending pre-booking starting today/tomorrow
            // If so, don't free it — the activation step below will take over
            $hasPending = $db->prepare(
                "SELECT id FROM subscriptions
                 WHERE spot_id = :spid AND status = 'pending' AND start_date <= CURDATE()"
            );
            $hasPending->execute([':spid' => $spotId]);

            // Mark subscription expired
            $db->prepare("UPDATE subscriptions SET status = 'expired' WHERE id = :id")
               ->execute([':id' => $subId]);

            // Only free the spot if no pending subscription is taking it over
            if (!$hasPending->fetch()) {
                $db->prepare("UPDATE spots SET status = 'free', vehicle_plate = NULL WHERE id = :id")
                   ->execute([':id' => $spotId]);
            }

            $db->prepare(
                "INSERT INTO activity_log (action, target_table, target_id, details, ip_address)
                 VALUES ('expire', 'subscriptions', :tid, 'Cron: auto-expired subscription', '127.0.0.1')"
            )->execute([':tid' => $subId]);

            $expiredCount++;
        }

        $db->commit();
        echo "Expired {$expiredCount} subscription(s).\n";

    } catch (Exception $e) {
        $db->rollBack();
        echo "Error during expiration step: " . $e->getMessage() . "\n";
        exit(1);
    }
} else {
    echo "No subscriptions to expire today.\n";
}

// ── STEP 2: Activate pre-booked subscriptions whose start date has arrived ────
$pendingStmt = $db->query(
    "SELECT s.id, s.spot_id, s.subscriber_id, cv.plate_number
     FROM subscriptions s
     LEFT JOIN client_vehicles cv ON cv.subscriber_id = s.subscriber_id
     WHERE s.status = 'pending' AND s.start_date <= CURDATE()
     GROUP BY s.id"
);
$pendingSubs = $pendingStmt->fetchAll();

$activatedCount = 0;
if (!empty($pendingSubs)) {
    $db->beginTransaction();
    try {
        foreach ($pendingSubs as $sub) {
            $subId  = (int)$sub['id'];
            $spotId = (int)$sub['spot_id'];
            $plate  = $sub['plate_number'] ?? '';

            // Activate subscription
            $db->prepare("UPDATE subscriptions SET status = 'active' WHERE id = :id")
               ->execute([':id' => $subId]);

            // Mark spot as reserved/occupied with the subscriber's plate
            $db->prepare("UPDATE spots SET status = 'reserved', vehicle_plate = :plate WHERE id = :id")
               ->execute([':plate' => $plate, ':id' => $spotId]);

            $db->prepare(
                "INSERT INTO activity_log (action, target_table, target_id, details, ip_address)
                 VALUES ('activate', 'subscriptions', :tid, 'Cron: auto-activated pre-booked subscription', '127.0.0.1')"
            )->execute([':tid' => $subId]);

            $activatedCount++;
        }

        $db->commit();
        echo "Activated {$activatedCount} pre-booked subscription(s).\n";

    } catch (Exception $e) {
        $db->rollBack();
        echo "Error during activation step: " . $e->getMessage() . "\n";
        exit(1);
    }
} else {
    echo "No pending subscriptions to activate today.\n";
}

echo "Done.\n";
