<?php
/**
 * api/sessions.php
 * GET  → list sessions with filters
 * POST → register entry
 * PUT  → register exit (calculate duration + amount)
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

    if (isset($_GET['paid']) && $_GET['paid'] !== '') {
        $where[]  = 'sess.paid = :paid';
        $params[':paid'] = (int)$_GET['paid'];
    }
    if (!empty($_GET['date_from'])) {
        $where[]  = 'DATE(sess.entry_time) >= :date_from';
        $params[':date_from'] = $_GET['date_from'];
    }
    if (!empty($_GET['date_to'])) {
        $where[]  = 'DATE(sess.entry_time) <= :date_to';
        $params[':date_to'] = $_GET['date_to'];
    }
    if (!empty($_GET['active'])) {
        $where[] = 'sess.exit_time IS NULL';
    }

    $whereSQL = implode(' AND ', $where);

    $stmt = $db->prepare(
        "SELECT sess.*, sp.code AS spot_code, l.name AS level_name
         FROM sessions sess
         JOIN spots sp ON sp.id = sess.spot_id
         JOIN levels l ON l.id  = sp.level_id
         WHERE {$whereSQL}
         ORDER BY sess.entry_time DESC"
    );
    $stmt->execute($params);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ── POST — register entry ────────────────────────────────
if ($method === 'POST') {
    csrf_verify();

    $body         = json_decode(file_get_contents('php://input'), true) ?? [];
    $spot_id      = (int)($body['spot_id']       ?? 0);
    $plate        = trim($body['vehicle_plate']   ?? '');
    $entry_time   = $body['entry_time'] ?? date('Y-m-d H:i:s');

    if (!$spot_id || !$plate) {
        jsonResponse(['success' => false, 'message' => 'Spot and vehicle plate required.'], 422);
    }

    // Validate spot is free
    $chk = $db->prepare("SELECT id, status FROM spots WHERE id = :id LIMIT 1");
    $chk->execute([':id' => $spot_id]);
    $spot = $chk->fetch();
    if (!$spot) jsonResponse(['success' => false, 'message' => 'Spot not found.'], 404);
    if ($spot['status'] !== 'free') {
        jsonResponse(['success' => false, 'message' => 'Spot is not free.'], 409);
    }

    $db->beginTransaction();
    try {
        $stmt = $db->prepare(
            'INSERT INTO sessions (spot_id, vehicle_plate, entry_time) VALUES (:spot, :plate, :entry)'
        );
        $stmt->execute([
            ':spot'  => $spot_id,
            ':plate' => $plate,
            ':entry' => $entry_time,
        ]);
        $newId = (int)$db->lastInsertId();

        $db->prepare("UPDATE spots SET status = 'occupied', vehicle_plate = :plate WHERE id = :id")
           ->execute([':plate' => $plate, ':id' => $spot_id]);

        $db->commit();

        logActivity('entry', 'sessions', $newId, "Vehicle {$plate} entered on spot #{$spot_id}");

        jsonResponse(['success' => true, 'message' => 'Entry registered.', 'id' => $newId]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Failed to register entry.'], 500);
    }
}

// ── PUT — register exit ──────────────────────────────────
if ($method === 'PUT') {
    csrf_verify();

    $body      = json_decode(file_get_contents('php://input'), true) ?? [];
    $id        = (int)($body['id']   ?? 0);
    $exit_time = $body['exit_time']  ?? date('Y-m-d H:i:s');
    $paid      = (int)($body['paid'] ?? 0);

    if (!$id) jsonResponse(['success' => false, 'message' => 'Session ID required.'], 422);

    $stmt = $db->prepare('SELECT * FROM sessions WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $session = $stmt->fetch();
    if (!$session) jsonResponse(['success' => false, 'message' => 'Session not found.'], 404);
    if ($session['exit_time'] !== null) {
        jsonResponse(['success' => false, 'message' => 'Session already closed.'], 409);
    }

    // Calculate duration in minutes
    $entry    = new DateTime($session['entry_time']);
    $exitDt   = new DateTime($exit_time);
    $diff     = $entry->diff($exitDt);
    $minutes  = max(1, ($diff->days * 24 * 60) + ($diff->h * 60) + $diff->i);

    // Hourly rate → per minute
    $hourlyRate = (float)getSetting('hourly_rate', '15');
    $amount     = round(($minutes / 60) * $hourlyRate, 2);

    $db->beginTransaction();
    try {
        $db->prepare(
            'UPDATE sessions SET exit_time = :exit, duration_minutes = :dur, amount_charged = :amt, paid = :paid
             WHERE id = :id'
        )->execute([
            ':exit' => $exit_time,
            ':dur'  => $minutes,
            ':amt'  => $amount,
            ':paid' => $paid,
            ':id'   => $id,
        ]);

        $db->prepare("UPDATE spots SET status = 'free', vehicle_plate = NULL WHERE id = :id")
           ->execute([':id' => $session['spot_id']]);

        $db->commit();

        logActivity('exit', 'sessions', $id, "Vehicle exited — {$minutes} min, {$amount} MAD");

        jsonResponse([
            'success'  => true,
            'message'  => 'Exit registered.',
            'duration' => $minutes,
            'amount'   => $amount,
        ]);
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Failed to register exit.'], 500);
    }
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
