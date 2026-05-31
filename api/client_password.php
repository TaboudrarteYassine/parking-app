<?php
/**
 * api/client_password.php
 * Handles password change for subscribers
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
$current = $body['current_password'] ?? '';
$new     = $body['new_password'] ?? '';
$confirm = $body['confirm_password'] ?? '';
$userId  = (int)$_SESSION['user_id'];

if (!$current || !$new || !$confirm) {
    jsonResponse(['success' => false, 'message' => 'All fields are required.']);
}

if ($new !== $confirm) {
    jsonResponse(['success' => false, 'message' => 'New passwords do not match.']);
}

if (strlen($new) < 8) {
    jsonResponse(['success' => false, 'message' => 'New password must be at least 8 characters.']);
}

$db = getDB();

$stmt = $db->prepare("SELECT password FROM users WHERE id = :id");
$stmt->execute([':id' => $userId]);
$user = $stmt->fetch();

if (!$user || !password_verify($current, $user['password'])) {
    jsonResponse(['success' => false, 'message' => 'Current password is incorrect.']);
}

$hash = password_hash($new, PASSWORD_BCRYPT);
$db->prepare("UPDATE users SET password = :hash WHERE id = :id")->execute([':hash' => $hash, ':id' => $userId]);

logActivity('update', 'users', $userId, 'Subscriber changed their password');

jsonResponse(['success' => true, 'message' => 'Password changed successfully.']);
