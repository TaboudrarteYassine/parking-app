<?php
/**
 * api/client_checkout.php
 * Handles new spot reservation and simulated payment for subscribers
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

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$spotId = (int)($body['spot_id'] ?? 0);
$type   = $body['subscription_type'] ?? '';
$cc     = trim($body['cc_number'] ?? '');
$exp    = trim($body['cc_exp'] ?? '');
$cvv    = trim($body['cc_cvv'] ?? '');
$plate  = trim($body['vehicle_plate'] ?? '');

if (!$spotId || !in_array($type, ['monthly', 'quarterly', 'annual']) || !$cc || !$exp || !$cvv || !$plate) {
    jsonResponse(['success' => false, 'message' => 'Please fill out all required fields.']);
}

$db = getDB();
$userId = (int)$_SESSION['user_id'];

// Get subscriber info
$stmt = $db->prepare("SELECT id FROM subscribers WHERE user_id = :uid");
$stmt->execute([':uid' => $userId]);
$subId = $stmt->fetchColumn();

if (!$subId) {
    jsonResponse(['success' => false, 'message' => 'Subscriber profile not found.']);
}

// 1. Validate spot is free
$spotStmt = $db->prepare("SELECT status FROM spots WHERE id = :id FOR UPDATE");
$spotStmt->execute([':id' => $spotId]);
$spot = $spotStmt->fetch();

if (!$spot || $spot['status'] !== 'free') {
    jsonResponse(['success' => false, 'message' => 'This spot is no longer available.']);
}

// 2. Check if subscriber already has a pending (pre-booked) future subscription
$pendingStmt = $db->prepare("SELECT id FROM subscriptions WHERE subscriber_id = :sid AND status = 'pending'");
$pendingStmt->execute([':sid' => $subId]);
if ($pendingStmt->fetch()) {
    jsonResponse(['success' => false, 'message' => 'You already have a pre-booked subscription pending. Wait for it to start before booking another.']);
}

// 3. Check for existing active subscription — if found, new sub starts the day after it ends
$actStmt = $db->prepare("SELECT end_date FROM subscriptions WHERE subscriber_id = :sid AND status = 'active' ORDER BY end_date DESC LIMIT 1");
$actStmt->execute([':sid' => $subId]);
$currentSub = $actStmt->fetch();
$isPrebook = (bool)$currentSub;

// 3. Get pricing
$priceStmt = $db->prepare("SELECT price FROM pricing WHERE subscription_type = :type");
$priceStmt->execute([':type' => $type]);
$price = (float)$priceStmt->fetchColumn();

// 4. Calculate dates — pre-booking starts day after current sub ends
if ($isPrebook) {
    $startDate = date('Y-m-d', strtotime($currentSub['end_date'] . ' +1 day'));
} else {
    $startDate = date('Y-m-d');
}
$endDate = match($type) {
    'monthly'   => date('Y-m-d', strtotime($startDate . ' +1 month')),
    'quarterly' => date('Y-m-d', strtotime($startDate . ' +3 months')),
    'annual'    => date('Y-m-d', strtotime($startDate . ' +1 year')),
};
$subStatus = $isPrebook ? 'pending' : 'active';

$db->beginTransaction();
try {
    // Simulated payment delay
    usleep(500000); // 0.5s

    // Create subscription (active if starting today, pending if pre-booked)
    $db->prepare("
        INSERT INTO subscriptions (subscriber_id, spot_id, type, price, start_date, end_date, status, created_by)
        VALUES (:sid, :spid, :type, :price, :start, :end, :status, :uid)
    ")->execute([
        ':sid' => $subId, ':spid' => $spotId, ':type' => $type, ':price' => $price,
        ':start' => $startDate, ':end' => $endDate, ':status' => $subStatus, ':uid' => $userId
    ]);
    
    $subIdRow = (int)$db->lastInsertId();

    // Create payment record
    $invoiceNumber = nextInvoiceNumber($db);
    $db->prepare("
        INSERT INTO payments (subscription_id, amount, method, status, invoice_number, paid_at, recorded_by)
        VALUES (:sub_id, :amt, 'card', 'paid', :inv, NOW(), :uid)
    ")->execute([
        ':sub_id' => $subIdRow, ':amt' => $price, ':inv' => $invoiceNumber, ':uid' => $userId
    ]);

    // Update spot — mark as reserved (pre-booked or active)
    $db->prepare("UPDATE spots SET status = 'reserved', vehicle_plate = :plate WHERE id = :id")
       ->execute([':plate' => $plate, ':id' => $spotId]);

    // Update subscriber primary plate (if needed for legacy compat)
    $db->prepare("UPDATE subscribers SET vehicle_plate = :plate WHERE id = :sid")
       ->execute([':plate' => $plate, ':sid' => $subId]);

    logActivity('checkout', 'subscriptions', $subIdRow, "Subscriber checked out spot online (Invoice $invoiceNumber)");

    $db->commit();
    $msg = $isPrebook
        ? "Pre-booking confirmed! Your new spot is reserved from {$startDate} to {$endDate}."
        : 'Payment successful! Your spot is now reserved.';
    jsonResponse(['success' => true, 'message' => $msg]);

} catch (Exception $e) {
    $db->rollBack();
    jsonResponse(['success' => false, 'message' => 'Payment processing failed. Try again.'], 500);
}
