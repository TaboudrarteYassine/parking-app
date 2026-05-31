<?php
/**
 * api/settings.php
 * GET → fetch all settings
 * PUT → update settings (admin only)
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAuth('admin');

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $stmt = $db->query('SELECT setting_key, setting_value FROM settings');
    $rows = $stmt->fetchAll();
    $out  = [];
    foreach ($rows as $r) $out[$r['setting_key']] = $r['setting_value'];

    // Also include pricing
    $pStmt = $db->query('SELECT subscription_type, price FROM pricing');
    $pricing = [];
    foreach ($pStmt->fetchAll() as $p) $pricing[$p['subscription_type']] = $p['price'];

    jsonResponse(['success' => true, 'settings' => $out, 'pricing' => $pricing]);
}

if ($method === 'PUT') {
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    $allowed = ['parking_name', 'parking_address', 'hourly_rate', 'currency'];
    foreach ($allowed as $key) {
        if (isset($body[$key])) {
            $db->prepare('UPDATE settings SET setting_value = :val WHERE setting_key = :key')
               ->execute([':val' => trim($body[$key]), ':key' => $key]);
        }
    }

    // Update pricing
    $pricingKeys = ['monthly', 'quarterly', 'annual'];
    foreach ($pricingKeys as $type) {
        if (isset($body["price_{$type}"])) {
            $price = (float)$body["price_{$type}"];
            if ($price > 0) {
                $db->prepare('UPDATE pricing SET price = :price WHERE subscription_type = :type')
                   ->execute([':price' => $price, ':type' => $type]);
            }
        }
    }

    logActivity('update', 'settings', 0, 'Settings updated');
    jsonResponse(['success' => true, 'message' => 'Settings saved successfully.']);
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
