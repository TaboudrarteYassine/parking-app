<?php
/**
 * api/subscriptions.php
 * GET   → list with filters
 * POST  → create subscription
 * PUT   → renew subscription
 * PATCH → cancel subscription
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

    if (!empty($_GET['status'])) {
        $where[]  = 'sub.status = :status';
        $params[':status'] = $_GET['status'];
    }
    if (!empty($_GET['type'])) {
        $where[]  = 'sub.type = :type';
        $params[':type'] = $_GET['type'];
    }
    if (!empty($_GET['subscriber_id'])) {
        $where[]  = 'sub.subscriber_id = :subscriber_id';
        $params[':subscriber_id'] = (int)$_GET['subscriber_id'];
    }
    if (!empty($_GET['id'])) {
        $where[]  = 'sub.id = :id';
        $params[':id'] = (int)$_GET['id'];
    }

    // Expiring within 7 days
    if (!empty($_GET['expiring'])) {
        $where[] = "sub.status = 'active' AND sub.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
    }

    $whereSQL = implode(' AND ', $where);

    $stmt = $db->prepare(
        "SELECT sub.*,
                s.full_name AS subscriber_name,
                s.email     AS subscriber_email,
                s.vehicle_plate,
                sp.code     AS spot_code,
                sp.level_id,
                l.name      AS level_name,
                DATEDIFF(sub.end_date, CURDATE()) AS days_remaining
         FROM subscriptions sub
         JOIN subscribers s  ON s.id  = sub.subscriber_id
         JOIN spots sp       ON sp.id = sub.spot_id
         JOIN levels l       ON l.id  = sp.level_id
         WHERE {$whereSQL}
         ORDER BY sub.created_at DESC"
    );
    $stmt->execute($params);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ── POST — create ────────────────────────────────────────
if ($method === 'POST') {
    csrf_verify();

    $body          = json_decode(file_get_contents('php://input'), true) ?? [];
    $subscriber_id = (int)($body['subscriber_id'] ?? 0);
    $spot_id       = (int)($body['spot_id']       ?? 0);
    $type          = $body['type']       ?? '';
    $start_date    = $body['start_date'] ?? '';

    if (!$subscriber_id || !$spot_id || !$type || !$start_date) {
        jsonResponse(['success' => false, 'message' => 'All fields are required.'], 422);
    }
    if (!in_array($type, ['monthly', 'quarterly', 'annual'], true)) {
        jsonResponse(['success' => false, 'message' => 'Invalid subscription type.'], 422);
    }

    // Validate subscriber exists
    $chkSub = $db->prepare('SELECT id FROM subscribers WHERE id = :id LIMIT 1');
    $chkSub->execute([':id' => $subscriber_id]);
    if (!$chkSub->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Subscriber not found.'], 404);
    }

    // Validate spot is free
    $chkSpot = $db->prepare("SELECT id, status FROM spots WHERE id = :id LIMIT 1");
    $chkSpot->execute([':id' => $spot_id]);
    $spot = $chkSpot->fetch();
    if (!$spot) jsonResponse(['success' => false, 'message' => 'Spot not found.'], 404);
    if ($spot['status'] !== 'free') {
        jsonResponse(['success' => false, 'message' => 'Selected spot is not available.'], 409);
    }

    // Get price from pricing table
    $pStmt = $db->prepare('SELECT price FROM pricing WHERE subscription_type = :type LIMIT 1');
    $pStmt->execute([':type' => $type]);
    $pricing = $pStmt->fetch();
    if (!$pricing) jsonResponse(['success' => false, 'message' => 'Pricing not configured.'], 500);
    $price = (float)$pricing['price'];

    // Calculate end_date
    $start = new DateTime($start_date);
    $end   = clone $start;
    match($type) {
        'monthly'   => $end->modify('+1 month'),
        'quarterly' => $end->modify('+3 months'),
        'annual'    => $end->modify('+1 year'),
    };
    $end->modify('-1 day');
    $end_date = $end->format('Y-m-d');

    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'INSERT INTO subscriptions (subscriber_id, spot_id, type, price, start_date, end_date, status, created_by)
             VALUES (:sub, :spot, :type, :price, :start, :end, "active", :by)'
        );
        $stmt->execute([
            ':sub'   => $subscriber_id,
            ':spot'  => $spot_id,
            ':type'  => $type,
            ':price' => $price,
            ':start' => $start_date,
            ':end'   => $end_date,
            ':by'    => $_SESSION['user_id'],
        ]);
        $newId = (int)$db->lastInsertId();

        // Get subscriber plate
        $plateStmt = $db->prepare('SELECT vehicle_plate FROM subscribers WHERE id = :id');
        $plateStmt->execute([':id' => $subscriber_id]);
        $plate = $plateStmt->fetchColumn();

        // Mark spot reserved
        $db->prepare("UPDATE spots SET status = 'reserved', vehicle_plate = :plate WHERE id = :id")
           ->execute([':plate' => $plate, ':id' => $spot_id]);

        $db->commit();

        logActivity('create', 'subscriptions', $newId, "Subscription {$type} created for subscriber #{$subscriber_id}");

        jsonResponse(['success' => true, 'message' => 'Subscription created.', 'id' => $newId, 'price' => $price, 'end_date' => $end_date]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Transaction failed: ' . $e->getMessage()], 500);
    }
}

// ── PUT — renew ──────────────────────────────────────────
if ($method === 'PUT') {
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($body['id'] ?? 0);

    if (!$id) jsonResponse(['success' => false, 'message' => 'Subscription ID required.'], 422);

    $stmt = $db->prepare('SELECT * FROM subscriptions WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $sub = $stmt->fetch();
    if (!$sub) jsonResponse(['success' => false, 'message' => 'Subscription not found.'], 404);

    // Calculate new end_date from current end_date or today, whichever is later
    $base = max(new DateTime($sub['end_date']), new DateTime('today'));
    $newEnd = clone $base;
    match($sub['type']) {
        'monthly'   => $newEnd->modify('+1 month'),
        'quarterly' => $newEnd->modify('+3 months'),
        'annual'    => $newEnd->modify('+1 year'),
        default     => $newEnd->modify('+1 month'),
    };
    $newEnd->modify('-1 day');
    $newEndDate = $newEnd->format('Y-m-d');

    $db->beginTransaction();
    try {
        $db->prepare("UPDATE subscriptions SET end_date = :end, status = 'active' WHERE id = :id")
           ->execute([':end' => $newEndDate, ':id' => $id]);

        // Create pending payment
        $db->prepare(
            'INSERT INTO payments (subscription_id, amount, method, status, recorded_by)
             VALUES (:sub_id, :amount, "cash", "pending", :by)'
        )->execute([
            ':sub_id' => $id,
            ':amount' => $sub['price'],
            ':by'     => $_SESSION['user_id'],
        ]);

        $db->commit();

        logActivity('renew', 'subscriptions', $id, "Subscription renewed until {$newEndDate}");

        jsonResponse(['success' => true, 'message' => 'Subscription renewed.', 'new_end_date' => $newEndDate]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Renewal failed.'], 500);
    }
}

// ── PATCH — cancel ───────────────────────────────────────
if ($method === 'PATCH') {
    requireAuth('admin');
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($body['id'] ?? 0);

    if (!$id) jsonResponse(['success' => false, 'message' => 'Subscription ID required.'], 422);

    $stmt = $db->prepare('SELECT * FROM subscriptions WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $sub = $stmt->fetch();
    if (!$sub) jsonResponse(['success' => false, 'message' => 'Subscription not found.'], 404);

    $db->beginTransaction();
    try {
        $db->prepare("UPDATE subscriptions SET status = 'cancelled' WHERE id = :id")
           ->execute([':id' => $id]);

        $db->prepare("UPDATE spots SET status = 'free', vehicle_plate = NULL WHERE id = :spot_id")
           ->execute([':spot_id' => $sub['spot_id']]);

        $db->commit();

        logActivity('cancel', 'subscriptions', $id, "Subscription cancelled, spot #{$sub['spot_id']} freed");

        jsonResponse(['success' => true, 'message' => 'Subscription cancelled and spot freed.']);
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Cancellation failed.'], 500);
    }
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
