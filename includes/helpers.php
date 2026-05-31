<?php
/**
 * includes/helpers.php
 * Core application helpers:
 *  - requireAuth()       Role-based access enforcement
 *  - logActivity()       Write to activity_log table
 *  - flash() / getFlash() Session flash messages
 *  - formatCurrency()    Moroccan currency format
 *  - formatDate()        dd/mm/yyyy
 *  - daysUntil()         Days to a future date
 *  - nextInvoiceNumber() INV-YYYY-NNNN generation
 *  - jsonResponse()      JSON output helper
 *  - getSetting()        Fetch a setting from DB
 */

declare(strict_types=1);

require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// ─────────────────────────────────────────────────────────
// Authentication & Authorization
// ─────────────────────────────────────────────────────────

/**
 * Enforce authentication and optional role check.
 * Redirects to login.php if not authenticated or role not allowed.
 *
 * @param string ...$roles  Accepted roles. Empty = any authenticated user.
 */
function requireAuth(string ...$roles): void
{
    if (empty($_SESSION['user_id'])) {
        flash('error', 'Please log in to continue.');
        header('Location: /parking-app/login.php');
        exit;
    }

    if (!empty($roles) && !in_array($_SESSION['user_role'], $roles, true)) {
        http_response_code(403);
        $role = $_SESSION['user_role'] ?? '';
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) || str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Access denied.']);
        } else {
            flash('error', 'You do not have permission to access that page.');
            $redirect = $role === 'subscriber' ? '/parking-app/portal.php' : '/parking-app/dashboard.php';
            header('Location: ' . $redirect);
        }
        exit;
    }
}

// ─────────────────────────────────────────────────────────
// Activity Logging
// ─────────────────────────────────────────────────────────

/**
 * Log a user action to activity_log.
 */
function logActivity(string $action, string $table, int $targetId, string $details = ''): void
{
    try {
        $db  = getDB();
        $uid = $_SESSION['user_id'] ?? null;
        $ip  = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? null;

        $stmt = $db->prepare(
            'INSERT INTO activity_log (user_id, action, target_table, target_id, details, ip_address)
             VALUES (:uid, :action, :tbl, :tid, :details, :ip)'
        );
        $stmt->execute([
            ':uid'     => $uid,
            ':action'  => $action,
            ':tbl'     => $table,
            ':tid'     => $targetId,
            ':details' => $details,
            ':ip'      => $ip,
        ]);
    } catch (PDOException) {
        // Logging must never break the main flow
    }
}

// ─────────────────────────────────────────────────────────
// Flash Messages
// ─────────────────────────────────────────────────────────

function flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

function getFlash(): ?array
{
    if (!empty($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// ─────────────────────────────────────────────────────────
// Formatting
// ─────────────────────────────────────────────────────────

function formatCurrency(float $amount): string
{
    return number_format($amount, 2, '.', ' ') . ' MAD';
}

function formatDate(string $date): string
{
    try {
        $dt = new DateTime($date);
        return $dt->format('d/m/Y');
    } catch (Exception) {
        return $date;
    }
}

function daysUntil(string $date): int
{
    try {
        $now    = new DateTime('today');
        $target = new DateTime($date);
        $diff   = $now->diff($target);
        return $diff->invert ? -$diff->days : $diff->days;
    } catch (Exception) {
        return 0;
    }
}

// ─────────────────────────────────────────────────────────
// Invoice Number Generation
// ─────────────────────────────────────────────────────────

function nextInvoiceNumber(): string
{
    $db   = getDB();
    $year = date('Y');

    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM payments
         WHERE invoice_number LIKE :prefix AND invoice_number IS NOT NULL"
    );
    $stmt->execute([':prefix' => "INV-{$year}-%"]);
    $count = (int) $stmt->fetchColumn();

    return sprintf('INV-%s-%04d', $year, $count + 1);
}

// ─────────────────────────────────────────────────────────
// JSON Response
// ─────────────────────────────────────────────────────────

function jsonResponse(array $data, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ─────────────────────────────────────────────────────────
// Settings
// ─────────────────────────────────────────────────────────

function getSetting(string $key, string $default = ''): string
{
    static $cache = [];
    if (isset($cache[$key])) {
        return $cache[$key];
    }
    try {
        $db   = getDB();
        $stmt = $db->prepare('SELECT setting_value FROM settings WHERE setting_key = :k LIMIT 1');
        $stmt->execute([':k' => $key]);
        $val        = $stmt->fetchColumn();
        $cache[$key] = $val !== false ? $val : $default;
    } catch (PDOException) {
        $cache[$key] = $default;
    }
    return $cache[$key];
}
