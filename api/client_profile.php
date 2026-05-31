<?php
/**
 * api/client_profile.php
 * Handles profile info update for subscribers
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAuth('subscriber');

if ($_SERVER['REQUEST_METHOD'] !== 'PUT') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
}

csrf_verify();

$body = json_decode(file_get_contents('php://input'), true) ?? [];
$id      = (int)($body['id'] ?? 0);
$name    = trim($body['full_name'] ?? '');
$phone   = trim($body['phone'] ?? '');
$address = trim($body['address'] ?? '');
$email   = trim($body['email'] ?? '');

if (!$id || !$name || !$phone) {
    jsonResponse(['success' => false, 'message' => 'Name and phone are required.']);
}

if ($email && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(['success' => false, 'message' => 'Invalid email format.'], 422);
}

$db = getDB();
$userId = (int)$_SESSION['user_id'];

// Verify this subscriber belongs to the logged in user
$stmt = $db->prepare("SELECT id FROM subscribers WHERE id = :id AND user_id = :uid");
$stmt->execute([':id' => $id, ':uid' => $userId]);
if (!$stmt->fetch()) {
    jsonResponse(['success' => false, 'message' => 'Unauthorized profile update.'], 403);
}

$db->beginTransaction();
try {
    $db->prepare("UPDATE subscribers SET full_name = :fn, phone = :ph, address = :addr WHERE id = :id")
       ->execute([':fn' => $name, ':ph' => $phone, ':addr' => $address, ':id' => $id]);

    $updates = ['name = :fn'];
    $params = [':fn' => $name, ':uid' => $userId];
    if ($email) {
        $chk = $db->prepare("SELECT id FROM users WHERE email = :em AND id != :uid");
        $chk->execute([':em' => $email, ':uid' => $userId]);
        if ($chk->fetch()) {
            jsonResponse(['success' => false, 'message' => 'Email already in use.'], 409);
        }
        $updates[] = 'email = :em';
        $params[':em'] = $email;

        $db->prepare("UPDATE subscribers SET email = :em WHERE id = :id")
           ->execute([':em' => $email, ':id' => $id]);
    }

    $db->prepare("UPDATE users SET " . implode(', ', $updates) . " WHERE id = :uid")
       ->execute($params);

    if ($email) {
        $_SESSION['user_email'] = $email;
    }

    $db->commit();
} catch (Exception $e) {
    $db->rollBack();
    jsonResponse(['success' => false, 'message' => 'Update failed. Try again.'], 500);
}

logActivity('update', 'subscribers', $id, 'Subscriber updated their own profile');

jsonResponse(['success' => true, 'message' => 'Profile updated successfully.']);
