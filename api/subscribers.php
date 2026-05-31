<?php
/**
 * api/subscribers.php
 * GET    → paginated list with search, or single by ?id=X
 * POST   → create subscriber
 * PUT    → update subscriber
 * DELETE → delete subscriber (admin only, no active subscription)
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
    // Single record
    if (!empty($_GET['id'])) {
        $stmt = $db->prepare(
            'SELECT s.*, u.role, u.status AS user_status,
                    (SELECT status FROM subscriptions WHERE subscriber_id = s.id AND status = "active" LIMIT 1) AS sub_status
             FROM subscribers s
             LEFT JOIN users u ON u.id = s.user_id
             WHERE s.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => (int)$_GET['id']]);
        $row = $stmt->fetch();
        if (!$row) jsonResponse(['success' => false, 'message' => 'Not found.'], 404);
        jsonResponse(['success' => true, 'data' => $row]);
    }

    // History for subscriber detail panel
    if (!empty($_GET['history'])) {
        $sid = (int)$_GET['history'];

        $subStmt = $db->prepare(
            'SELECT sub.*, sp.code AS spot_code
             FROM subscriptions sub
             JOIN spots sp ON sp.id = sub.spot_id
             WHERE sub.subscriber_id = :sid
             ORDER BY sub.created_at DESC'
        );
        $subStmt->execute([':sid' => $sid]);

        $payStmt = $db->prepare(
            'SELECT p.*, sub.type AS sub_type
             FROM payments p
             JOIN subscriptions sub ON sub.id = p.subscription_id
             WHERE sub.subscriber_id = :sid
             ORDER BY p.created_at DESC'
        );
        $payStmt->execute([':sid' => $sid]);

        jsonResponse([
            'success'       => true,
            'subscriptions' => $subStmt->fetchAll(),
            'payments'      => $payStmt->fetchAll(),
        ]);
    }

    // Paginated list
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = 10;
    $offset = ($page - 1) * $limit;
    $search = $_GET['search'] ?? '';

    $where  = ['1=1'];
    $params = [];

    if ($search !== '') {
        $where[]  = '(s.full_name LIKE :search OR s.vehicle_plate LIKE :search OR s.email LIKE :search)';
        $params[':search'] = '%' . $search . '%';
    }

    $whereSQL = implode(' AND ', $where);

    $countStmt = $db->prepare("SELECT COUNT(*) FROM subscribers s WHERE {$whereSQL}");
    $countStmt->execute($params);
    $total = (int)$countStmt->fetchColumn();

    $params[':limit']  = $limit;
    $params[':offset'] = $offset;

    $stmt = $db->prepare(
        "SELECT s.*,
                COALESCE(
                    (SELECT status FROM subscriptions WHERE subscriber_id = s.id AND status = 'active' LIMIT 1),
                    'none'
                ) AS sub_status
         FROM subscribers s
         WHERE {$whereSQL}
         ORDER BY s.created_at DESC
         LIMIT :limit OFFSET :offset"
    );
    $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
    $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
    foreach ($params as $k => $v) {
        if ($k !== ':limit' && $k !== ':offset') $stmt->bindValue($k, $v);
    }
    $stmt->execute();

    jsonResponse([
        'success' => true,
        'data'    => $stmt->fetchAll(),
        'total'   => $total,
        'pages'   => (int)ceil($total / $limit),
        'page'    => $page,
    ]);
}

// ── POST — create ────────────────────────────────────────
if ($method === 'POST') {
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $full_name     = trim($body['full_name']     ?? '');
    $email         = trim($body['email']         ?? '');
    $phone         = trim($body['phone']         ?? '');
    $vehicle_plate = trim($body['vehicle_plate'] ?? '');
    $address       = trim($body['address']       ?? '');
    $notes         = trim($body['notes']         ?? '');

    if (!$full_name || !$email || !$phone || !$vehicle_plate) {
        jsonResponse(['success' => false, 'message' => 'Full name, email, phone, and vehicle plate are required.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Invalid email format.'], 422);
    }

    // Duplicate email check
    $check = $db->prepare('SELECT id FROM subscribers WHERE email = :email LIMIT 1');
    $check->execute([':email' => $email]);
    if ($check->fetch()) {
        jsonResponse(['success' => false, 'message' => 'A subscriber with this email already exists.'], 409);
    }

    $stmt = $db->prepare(
        'INSERT INTO subscribers (full_name, email, phone, vehicle_plate, address, notes)
         VALUES (:fn, :em, :ph, :vp, :addr, :notes)'
    );
    $stmt->execute([
        ':fn'    => $full_name,
        ':em'    => $email,
        ':ph'    => $phone,
        ':vp'    => $vehicle_plate,
        ':addr'  => $address,
        ':notes' => $notes,
    ]);
    $newId = (int)$db->lastInsertId();

    logActivity('create', 'subscribers', $newId, "Created subscriber: {$full_name}");

    jsonResponse(['success' => true, 'message' => 'Subscriber created.', 'id' => $newId]);
}

// ── PUT — update ─────────────────────────────────────────
if ($method === 'PUT') {
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id            = (int)($body['id'] ?? 0);
    $full_name     = trim($body['full_name']     ?? '');
    $email         = trim($body['email']         ?? '');
    $phone         = trim($body['phone']         ?? '');
    $vehicle_plate = trim($body['vehicle_plate'] ?? '');
    $address       = trim($body['address']       ?? '');
    $notes         = trim($body['notes']         ?? '');

    if (!$id || !$full_name || !$email || !$phone || !$vehicle_plate) {
        jsonResponse(['success' => false, 'message' => 'All required fields must be provided.'], 422);
    }

    // Duplicate email check (excluding self)
    $check = $db->prepare('SELECT id FROM subscribers WHERE email = :email AND id != :id LIMIT 1');
    $check->execute([':email' => $email, ':id' => $id]);
    if ($check->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Email already in use by another subscriber.'], 409);
    }

    $db->prepare(
        'UPDATE subscribers SET full_name = :fn, email = :em, phone = :ph,
         vehicle_plate = :vp, address = :addr, notes = :notes
         WHERE id = :id'
    )->execute([
        ':fn'    => $full_name,
        ':em'    => $email,
        ':ph'    => $phone,
        ':vp'    => $vehicle_plate,
        ':addr'  => $address,
        ':notes' => $notes,
        ':id'    => $id,
    ]);

    logActivity('update', 'subscribers', $id, "Updated subscriber: {$full_name}");

    jsonResponse(['success' => true, 'message' => 'Subscriber updated.']);
}

// ── DELETE ───────────────────────────────────────────────
if ($method === 'DELETE') {
    requireAuth('admin');
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($body['id'] ?? 0);

    if (!$id) jsonResponse(['success' => false, 'message' => 'ID required.'], 422);

    // Check no active subscription
    $check = $db->prepare("SELECT id FROM subscriptions WHERE subscriber_id = :id AND status = 'active' LIMIT 1");
    $check->execute([':id' => $id]);
    if ($check->fetch()) {
        jsonResponse(['success' => false, 'message' => 'Cannot delete subscriber with an active subscription.'], 409);
    }

    $db->prepare('DELETE FROM subscribers WHERE id = :id')->execute([':id' => $id]);

    logActivity('delete', 'subscribers', $id, "Deleted subscriber #{$id}");

    jsonResponse(['success' => true, 'message' => 'Subscriber deleted.']);
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
