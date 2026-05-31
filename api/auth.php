<?php
/**
 * api/auth.php
 * Handles login (POST) with rate limiting — max 5 attempts / 15 min lockout.
 * Returns JSON for use with fetch().
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

header('Content-Type: application/json; charset=utf-8');

$method = $_SERVER['REQUEST_METHOD'];

if ($method !== 'POST') {
    jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
}

// ── Rate limiting (session-based) ──
$attempts  = $_SESSION['login_attempts']  ?? 0;
$lockUntil = $_SESSION['login_lock_until'] ?? 0;

if ($lockUntil > time()) {
    $remaining = $lockUntil - time();
    jsonResponse([
        'success'   => false,
        'locked'    => true,
        'remaining' => $remaining,
        'message'   => "Too many failed attempts. Try again in {$remaining} seconds.",
    ], 429);
}

// ── CSRF ──
csrf_verify();

// ── Input ──
$body  = json_decode(file_get_contents('php://input'), true) ?? [];
$email    = trim($body['email']    ?? '');
$password = trim($body['password'] ?? '');

if (!$email || !$password) {
    jsonResponse(['success' => false, 'message' => 'Email and password are required.'], 422);
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonResponse(['success' => false, 'message' => 'Invalid email format.'], 422);
}

// ── Lookup user ──
$db   = getDB();
$stmt = $db->prepare(
    'SELECT id, name, email, password, role, status
     FROM users WHERE email = :email LIMIT 1'
);
$stmt->execute([':email' => $email]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password'])) {
    // Increment attempts
    $_SESSION['login_attempts'] = $attempts + 1;
    if ($_SESSION['login_attempts'] >= 5) {
        $_SESSION['login_lock_until'] = time() + 900; // 15 minutes
        jsonResponse([
            'success'   => false,
            'locked'    => true,
            'remaining' => 900,
            'message'   => 'Account locked for 15 minutes due to too many failed attempts.',
        ], 429);
    }
    $left = 5 - $_SESSION['login_attempts'];
    jsonResponse(['success' => false, 'message' => "Invalid credentials. {$left} attempt(s) remaining."], 401);
}

if ($user['status'] !== 'active') {
    jsonResponse(['success' => false, 'message' => 'Your account has been deactivated.'], 403);
}

// ── Success ──
$_SESSION['login_attempts']  = 0;
$_SESSION['login_lock_until'] = 0;

session_regenerate_id(true);
$_SESSION['user_id']    = (int) $user['id'];
$_SESSION['user_name']  = $user['name'];
$_SESSION['user_email'] = $user['email'];
$_SESSION['user_role']  = $user['role'];

// Update last_login
$db->prepare('UPDATE users SET last_login = NOW() WHERE id = :id')
   ->execute([':id' => $user['id']]);

logActivity('login', 'users', (int)$user['id'], "User logged in: {$user['email']}");

$redirect = match($user['role']) {
    'admin', 'agent' => '/parking-app/dashboard.php',
    'subscriber'     => '/parking-app/portal.php',
    default          => '/parking-app/login.php',
};

jsonResponse(['success' => true, 'redirect' => $redirect]);
