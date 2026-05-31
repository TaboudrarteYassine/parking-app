<?php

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
$cc   = trim($body['cc_number'] ?? '');
$exp  = trim($body['cc_exp'] ?? '');
$cvv  = trim($body['cc_cvv'] ?? '');
$newType = $body['subscription_type'] ?? '';

if (!$cc || !$exp || !$cvv) {
    jsonResponse(['success' => false, 'message' => 'Please provide card details.']);
}

if (!in_array($newType, ['monthly', 'quarterly', 'annual', ''])) {
    jsonResponse(['success' => false, 'message' => 'Invalid subscription type.']);
}

$db = getDB();
$userId = (int)$_SESSION['user_id'];

$stmt = $db->prepare("
    SELECT sub.id, sub.end_date, sub.type, sub.price, sub.subscriber_id, sub.spot_id
    FROM subscriptions sub
    JOIN subscribers s ON s.id = sub.subscriber_id
    WHERE s.user_id = :uid AND sub.status = 'active'
");
$stmt->execute([':uid' => $userId]);
$sub = $stmt->fetch();

if (!$sub) {
    jsonResponse(['success' => false, 'message' => 'No active subscription found to renew.']);
}

$pendingStmt = $db->prepare("SELECT id FROM subscriptions WHERE subscriber_id = :sid AND status = 'pending'");
$pendingStmt->execute([':sid' => $sub['subscriber_id']]);
if ($pendingStmt->fetch()) {
    jsonResponse(['success' => false, 'message' => 'You cannot renew because you have a future spot pre-booked. Cancel the pre-booking first.']);
}

$currentEnd = $sub['end_date'];
$type = $newType ?: $sub['type'];

$newEnd = match($type) {
    'monthly'   => date('Y-m-d', strtotime($currentEnd . ' + 1 month')),
    'quarterly' => date('Y-m-d', strtotime($currentEnd . ' + 3 months')),
    'annual'    => date('Y-m-d', strtotime($currentEnd . ' + 1 year')),
};

// Get price for selected type
$priceStmt = $db->prepare("SELECT price FROM pricing WHERE subscription_type = :type");
$priceStmt->execute([':type' => $type]);
$price = (float)$priceStmt->fetchColumn();

$db->beginTransaction();
try {
    usleep(500000);

    $db->prepare("UPDATE subscriptions SET end_date = :end, type = :type, price = :price WHERE id = :id")
       ->execute([':end' => $newEnd, ':type' => $type, ':price' => $price, ':id' => $sub['id']]);

    $invoiceNumber = nextInvoiceNumber($db);
    $db->prepare("
        INSERT INTO payments (subscription_id, amount, method, status, invoice_number, paid_at, recorded_by)
        VALUES (:sub_id, :amt, 'card', 'paid', :inv, NOW(), :uid)
    ")->execute([
        ':sub_id' => $sub['id'], ':amt' => $price, ':inv' => $invoiceNumber, ':uid' => $userId
    ]);

    logActivity('renew', 'subscriptions', (int)$sub['id'], "Subscriber self-renewed (type: $type, Invoice $invoiceNumber)");

    $db->commit();
    jsonResponse(['success' => true, 'message' => "Renewal successful! Extended on $type plan."]);

} catch (Exception $e) {
    $db->rollBack();
    jsonResponse(['success' => false, 'message' => 'Renewal failed. Try again.'], 500);
}
