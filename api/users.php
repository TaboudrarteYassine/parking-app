<?php
/**
 * api/users.php — Admin only
 * GET   → list all users
 * POST  → create user
 * PUT   → update user
 * PATCH → toggle active/inactive status
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAuth('admin');

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// ── GET ──────────────────────────────────────────────────
if ($method === 'GET') {
    if (!empty($_GET['id'])) {
        $stmt = $db->prepare('SELECT id, name, email, role, status, last_login, created_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int)$_GET['id']]);
        $row = $stmt->fetch();
        if (!$row) jsonResponse(['success' => false, 'message' => 'User not found.'], 404);
        jsonResponse(['success' => true, 'data' => $row]);
    }

    $stmt = $db->prepare('SELECT id, name, email, role, status, last_login, created_at FROM users ORDER BY created_at DESC');
    $stmt->execute();
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ── POST — create ────────────────────────────────────────
if ($method === 'POST') {
    csrf_verify();

    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $name     = trim($body['name']     ?? '');
    $email    = trim($body['email']    ?? '');
    $password = trim($body['password'] ?? '');
    $role     = $body['role'] ?? 'agent';

    if (!$name || !$email || !$password) {
        jsonResponse(['success' => false, 'message' => 'Name, email, and password are required.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Invalid email format.'], 422);
    }
    if (!in_array($role, ['admin', 'agent', 'subscriber'], true)) {
        jsonResponse(['success' => false, 'message' => 'Invalid role.'], 422);
    }
    if (strlen($password) < 8) {
        jsonResponse(['success' => false, 'message' => 'Password must be at least 8 characters.'], 422);
    }

    $chk = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $chk->execute([':email' => $email]);
    if ($chk->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Email already in use.'], 409);
    }

    $hash = password_hash($password, PASSWORD_BCRYPT);

    $stmt = $db->prepare(
        'INSERT INTO users (name, email, password, role, status) VALUES (:name, :email, :pw, :role, "active")'
    );
    $stmt->execute([':name' => $name, ':email' => $email, ':pw' => $hash, ':role' => $role]);
    $newId = (int)$db->lastInsertId();

    logActivity('create', 'users', $newId, "Created user: {$email} ({$role})");
    jsonResponse(['success' => true, 'message' => 'User created.', 'id' => $newId]);
}

// ── PUT — update ─────────────────────────────────────────
if ($method === 'PUT') {
    csrf_verify();

    $body     = json_decode(file_get_contents('php://input'), true) ?? [];
    $id       = (int)($body['id']    ?? 0);
    $name     = trim($body['name']   ?? '');
    $email    = trim($body['email']  ?? '');
    $password = trim($body['password'] ?? '');
    $role     = $body['role'] ?? '';

    if (!$id || !$name || !$email || !$role) {
        jsonResponse(['success' => false, 'message' => 'ID, name, email, and role are required.'], 422);
    }

    // Cannot change own role
    if ($id === (int)$_SESSION['user_id'] && $role !== $_SESSION['user_role']) {
        jsonResponse(['success' => false, 'message' => 'You cannot change your own role.'], 403);
    }

    $chk = $db->prepare('SELECT id FROM users WHERE email = :email AND id != :id LIMIT 1');
    $chk->execute([':email' => $email, ':id' => $id]);
    if ($chk->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Email already in use by another user.'], 409);
    }

    if ($password) {
        if (strlen($password) < 8) {
            jsonResponse(['success' => false, 'message' => 'Password must be at least 8 characters.'], 422);
        }
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $db->prepare('UPDATE users SET name = :name, email = :email, password = :pw, role = :role WHERE id = :id')
           ->execute([':name' => $name, ':email' => $email, ':pw' => $hash, ':role' => $role, ':id' => $id]);
    } else {
        $db->prepare('UPDATE users SET name = :name, email = :email, role = :role WHERE id = :id')
           ->execute([':name' => $name, ':email' => $email, ':role' => $role, ':id' => $id]);
    }

    logActivity('update', 'users', $id, "Updated user: {$email}");
    jsonResponse(['success' => true, 'message' => 'User updated.']);
}

// ── PATCH — toggle status ─────────────────────────────────
if ($method === 'PATCH') {
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($body['id'] ?? 0);

    if (!$id) jsonResponse(['success' => false, 'message' => 'User ID required.'], 422);
    if ($id === (int)$_SESSION['user_id']) {
        jsonResponse(['success' => false, 'message' => 'You cannot deactivate your own account.'], 403);
    }

    $stmt = $db->prepare('SELECT status FROM users WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $user = $stmt->fetch();
    if (!$user) jsonResponse(['success' => false, 'message' => 'User not found.'], 404);

    $newStatus = $user['status'] === 'active' ? 'inactive' : 'active';
    $db->prepare('UPDATE users SET status = :status WHERE id = :id')
       ->execute([':status' => $newStatus, ':id' => $id]);

    logActivity('toggle_status', 'users', $id, "User status changed to {$newStatus}");
    jsonResponse(['success' => true, 'message' => "User {$newStatus}.", 'status' => $newStatus]);
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
