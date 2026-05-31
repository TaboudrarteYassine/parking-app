<?php
/**
 * includes/csrf.php
 * CSRF token generation, field rendering, and verification.
 * Works with both form submissions and fetch() with X-CSRF-TOKEN header.
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Generate (or retrieve existing) CSRF token stored in session.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Returns an HTML hidden input for use in forms.
 */
function csrf_field(): string
{
    $token = csrf_token();
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify CSRF token from POST body or X-CSRF-TOKEN header.
 * Kills the request with 403 if invalid.
 */
function csrf_verify(): void
{
    $token = $_SESSION['csrf_token'] ?? '';

    // Check POST field first, then header
    $submitted = $_POST['csrf_token']
        ?? $_SERVER['HTTP_X_CSRF_TOKEN']
        ?? '';

    if (!$token || !hash_equals($token, $submitted)) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Invalid CSRF token.']);
        exit;
    }
}
