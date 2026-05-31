<?php
/**
 * api/spots.php
 * GET  → list spots (filter by level_id, status)
 * POST → assign spot (set occupied/reserved + vehicle_plate)
 * DELETE → free spot
 */

declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAuth('admin', 'agent');

$db     = getDB();
$method = $_SERVER['REQUEST_METHOD'];

// ── GET ──────────────────────────────────────────────────
if ($method === 'GET') {
    $where  = ['1=1'];
    $params = [];

    if (!empty($_GET['level_id'])) {
        $where[]  = 's.level_id = :level_id';
        $params[':level_id'] = (int)$_GET['level_id'];
    }
    if (!empty($_GET['status'])) {
        $where[]  = 's.status = :status';
        $params[':status'] = $_GET['status'];
    }
    if (!empty($_GET['search'])) {
        $where[]  = '(s.code LIKE :search OR s.vehicle_plate LIKE :search)';
        $params[':search'] = '%' . $_GET['search'] . '%';
    }
    if (!empty($_GET['id'])) {
        $where[]  = 's.id = :id';
        $params[':id'] = (int)$_GET['id'];
    }

    $sql  = "SELECT s.*, l.name AS level_name,
                    sub.id AS sub_id, sub.status AS sub_status,
                    sub.type AS sub_type, sub.start_date, sub.end_date,
                    sr.full_name AS subscriber_name, sr.phone AS subscriber_phone
             FROM spots s
             JOIN levels l ON l.id = s.level_id
             LEFT JOIN subscriptions sub ON sub.spot_id = s.id
                 AND sub.status IN ('active','pending')
             LEFT JOIN subscribers sr ON sr.id = sub.subscriber_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY s.level_id, s.code";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $spots = $stmt->fetchAll();

    jsonResponse(['success' => true, 'data' => $spots]);
}

// ── POST — assign spot ───────────────────────────────────
if ($method === 'POST') {
    csrf_verify();

    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $id     = (int)($body['id'] ?? 0);
    $plate  = trim($body['vehicle_plate'] ?? '');
    $status = $body['status'] ?? 'occupied'; // occupied or reserved

    if (!$id || !$plate) {
        jsonResponse(['success' => false, 'message' => 'Spot ID and vehicle plate are required.'], 422);
    }
    if (!in_array($status, ['occupied', 'reserved'], true)) {
        jsonResponse(['success' => false, 'message' => 'Invalid status.'], 422);
    }

    // Check spot exists and is free
    $stmt = $db->prepare('SELECT id, status FROM spots WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $spot = $stmt->fetch();

    if (!$spot) {
        jsonResponse(['success' => false, 'message' => 'Spot not found.'], 404);
    }
    if ($spot['status'] !== 'free') {
        jsonResponse(['success' => false, 'message' => 'Spot is not available.'], 409);
    }

    $db->prepare('UPDATE spots SET status = :status, vehicle_plate = :plate WHERE id = :id')
       ->execute([':status' => $status, ':plate' => $plate, ':id' => $id]);

    logActivity('assign', 'spots', $id, "Spot assigned: plate={$plate}, status={$status}");

    jsonResponse(['success' => true, 'message' => 'Spot assigned successfully.']);
}

// ── DELETE — free spot ───────────────────────────────────
if ($method === 'DELETE') {
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($body['id'] ?? 0);

    if (!$id) {
        jsonResponse(['success' => false, 'message' => 'Spot ID is required.'], 422);
    }

    $stmt = $db->prepare('SELECT id FROM spots WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    if (!$stmt->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Spot not found.'], 404);
    }

    // Cancel any linked active or pending subscription
    $subStmt = $db->prepare(
        "SELECT id FROM subscriptions WHERE spot_id = :id AND status IN ('active','pending') LIMIT 1"
    );
    $subStmt->execute([':id' => $id]);
    $linkedSub = $subStmt->fetch();

    $db->beginTransaction();
    try {
        $db->prepare("UPDATE spots SET status = 'free', vehicle_plate = NULL WHERE id = :id")
           ->execute([':id' => $id]);

        if ($linkedSub) {
            $db->prepare("UPDATE subscriptions SET status = 'cancelled' WHERE id = :sid")
               ->execute([':sid' => $linkedSub['id']]);
            logActivity('cancel', 'subscriptions', (int)$linkedSub['id'], 'Admin freed spot — subscription cancelled');
        }

        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Failed to free spot.'], 500);
    }

    logActivity('free', 'spots', $id, 'Spot freed by admin');

    jsonResponse(['success' => true, 'message' => 'Spot freed and subscription cancelled.']);
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
