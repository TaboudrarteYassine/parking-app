<?php
/**
 * api/client_vehicles.php
 * CRUD operations for subscriber vehicles
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/csrf.php';

requireAuth('subscriber');

$db = getDB();
$userId = (int)$_SESSION['user_id'];

// Get subscriber_id
$stmt = $db->prepare("SELECT id FROM subscribers WHERE user_id = :uid");
$stmt->execute([':uid' => $userId]);
$subId = $stmt->fetchColumn();

if (!$subId) {
    jsonResponse(['success' => false, 'message' => 'Subscriber profile not found.']);
}

$method = $_SERVER['REQUEST_METHOD'];

// GET: List vehicles
if ($method === 'GET') {
    $stmt = $db->prepare("SELECT * FROM client_vehicles WHERE subscriber_id = :sid ORDER BY created_at DESC");
    $stmt->execute([':sid' => $subId]);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// Write operations require CSRF
csrf_verify();
$body = json_decode(file_get_contents('php://input'), true) ?? [];

// POST: Add vehicle
if ($method === 'POST') {
    $plate = trim($body['plate_number'] ?? '');
    $model = trim($body['make_model'] ?? '');

    if (!$plate) jsonResponse(['success' => false, 'message' => 'Plate number is required.']);

    // Check duplicate plate for this sub
    $chk = $db->prepare("SELECT id FROM client_vehicles WHERE subscriber_id = :sid AND plate_number = :plate");
    $chk->execute([':sid' => $subId, ':plate' => $plate]);
    if ($chk->fetch()) jsonResponse(['success' => false, 'message' => 'Vehicle plate already exists.']);

    $db->prepare("INSERT INTO client_vehicles (subscriber_id, plate_number, make_model) VALUES (:sid, :plate, :model)")
       ->execute([':sid' => $subId, ':plate' => $plate, ':model' => $model]);
    
    jsonResponse(['success' => true, 'message' => 'Vehicle added successfully.']);
}

// PUT: Edit vehicle
if ($method === 'PUT') {
    $id = (int)($body['id'] ?? 0);
    $plate = trim($body['plate_number'] ?? '');
    $model = trim($body['make_model'] ?? '');

    if (!$id || !$plate) jsonResponse(['success' => false, 'message' => 'ID and Plate are required.']);

    $db->prepare("UPDATE client_vehicles SET plate_number = :plate, make_model = :model WHERE id = :id AND subscriber_id = :sid")
       ->execute([':plate' => $plate, ':model' => $model, ':id' => $id, ':sid' => $subId]);
    
    jsonResponse(['success' => true, 'message' => 'Vehicle updated.']);
}

// DELETE: Remove vehicle
if ($method === 'DELETE') {
    $id = (int)($body['id'] ?? 0);
    if (!$id) jsonResponse(['success' => false, 'message' => 'ID is required.']);

    $db->prepare("DELETE FROM client_vehicles WHERE id = :id AND subscriber_id = :sid")
       ->execute([':id' => $id, ':sid' => $subId]);
    
    jsonResponse(['success' => true, 'message' => 'Vehicle deleted.']);
}

jsonResponse(['success' => false, 'message' => 'Method not allowed'], 405);
