<?php
/**
 * api/payments.php
 * GET   → list payments with filters, or totals summary
 * POST  → create payment record
 * PATCH → mark payment as paid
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

    // Summary totals
    if (!empty($_GET['summary'])) {
        $month = date('Y-m');
        $stmt  = $db->prepare(
            "SELECT
                COALESCE(SUM(CASE WHEN status = 'paid' AND DATE_FORMAT(paid_at,'%Y-%m') = :m THEN amount END), 0) AS paid_month,
                COUNT(CASE WHEN status = 'pending' THEN 1 END) AS pending_count,
                COUNT(CASE WHEN status = 'paid' THEN 1 END)    AS paid_count,
                COUNT(*) AS total_count
             FROM payments"
        );
        $stmt->execute([':m' => $month]);
        jsonResponse(['success' => true, 'data' => $stmt->fetch()]);
    }

    // Individual payment
    if (!empty($_GET['id'])) {
        $stmt = $db->prepare(
            'SELECT p.*, sub.type AS sub_type, sub.start_date, sub.end_date,
                    s.full_name AS subscriber_name, s.email AS subscriber_email,
                    s.vehicle_plate, s.phone, s.address,
                    sp.code AS spot_code, l.name AS level_name,
                    u.name AS recorded_by_name
             FROM payments p
             JOIN subscriptions sub ON sub.id = p.subscription_id
             JOIN subscribers s     ON s.id   = sub.subscriber_id
             JOIN spots sp          ON sp.id  = sub.spot_id
             JOIN levels l          ON l.id   = sp.level_id
             LEFT JOIN users u      ON u.id   = p.recorded_by
             WHERE p.id = :id LIMIT 1'
        );
        $stmt->execute([':id' => (int)$_GET['id']]);
        $row = $stmt->fetch();
        if (!$row) jsonResponse(['success' => false, 'message' => 'Payment not found.'], 404);
        jsonResponse(['success' => true, 'data' => $row]);
    }

    // Filtered list
    $where  = ['1=1'];
    $params = [];

    if (!empty($_GET['status'])) {
        $where[]  = 'p.status = :status';
        $params[':status'] = $_GET['status'];
    }
    if (!empty($_GET['method'])) {
        $where[]  = 'p.method = :method';
        $params[':method'] = $_GET['method'];
    }
    if (!empty($_GET['date_from'])) {
        $where[]  = 'DATE(p.created_at) >= :date_from';
        $params[':date_from'] = $_GET['date_from'];
    }
    if (!empty($_GET['date_to'])) {
        $where[]  = 'DATE(p.created_at) <= :date_to';
        $params[':date_to'] = $_GET['date_to'];
    }
    if (!empty($_GET['subscription_id'])) {
        $where[]  = 'p.subscription_id = :subscription_id';
        $params[':subscription_id'] = (int)$_GET['subscription_id'];
    }

    // Subscriber-only access: only their own payments
    if ($_SESSION['user_role'] === 'subscriber') {
        $where[]  = 'sub.subscriber_id = (SELECT id FROM subscribers WHERE user_id = :uid LIMIT 1)';
        $params[':uid'] = $_SESSION['user_id'];
    }

    $whereSQL = implode(' AND ', $where);

    $stmt = $db->prepare(
        "SELECT p.*, s.full_name AS subscriber_name, sp.code AS spot_code, sub.type AS sub_type
         FROM payments p
         JOIN subscriptions sub ON sub.id = p.subscription_id
         JOIN subscribers s     ON s.id   = sub.subscriber_id
         JOIN spots sp          ON sp.id  = sub.spot_id
         WHERE {$whereSQL}
         ORDER BY p.created_at DESC"
    );
    $stmt->execute($params);
    jsonResponse(['success' => true, 'data' => $stmt->fetchAll()]);
}

// ── POST — create ────────────────────────────────────────
if ($method === 'POST') {
    csrf_verify();

    $body            = json_decode(file_get_contents('php://input'), true) ?? [];
    $subscription_id = (int)($body['subscription_id'] ?? 0);
    $amount          = (float)($body['amount']         ?? 0);
    $method_pay      = $body['method'] ?? 'cash';
    $status          = $body['status'] ?? 'pending';

    if (!$subscription_id || $amount <= 0) {
        jsonResponse(['success' => false, 'message' => 'Subscription and valid amount required.'], 422);
    }
    if (!in_array($method_pay, ['cash', 'card', 'transfer'], true)) {
        jsonResponse(['success' => false, 'message' => 'Invalid payment method.'], 422);
    }
    if (!in_array($status, ['paid', 'pending', 'failed'], true)) {
        jsonResponse(['success' => false, 'message' => 'Invalid status.'], 422);
    }

    // Verify subscription exists
    $chk = $db->prepare('SELECT id FROM subscriptions WHERE id = :id LIMIT 1');
    $chk->execute([':id' => $subscription_id]);
    if (!$chk->fetch()) jsonResponse(['success' => false, 'message' => 'Subscription not found.'], 404);

    $invoice = null;
    $paid_at = null;
    if ($status === 'paid') {
        $invoice = nextInvoiceNumber();
        $paid_at = date('Y-m-d H:i:s');
    }

    $stmt = $db->prepare(
        'INSERT INTO payments (subscription_id, amount, method, status, invoice_number, paid_at, recorded_by)
         VALUES (:sub, :amt, :method, :status, :inv, :paid, :by)'
    );
    $stmt->execute([
        ':sub'    => $subscription_id,
        ':amt'    => $amount,
        ':method' => $method_pay,
        ':status' => $status,
        ':inv'    => $invoice,
        ':paid'   => $paid_at,
        ':by'     => $_SESSION['user_id'],
    ]);
    $newId = (int)$db->lastInsertId();

    logActivity('create', 'payments', $newId, "Payment {$status} — {$amount} MAD via {$method_pay}");

    jsonResponse(['success' => true, 'message' => 'Payment recorded.', 'id' => $newId, 'invoice_number' => $invoice]);
}

// ── PATCH — mark as paid ─────────────────────────────────
if ($method === 'PATCH') {
    csrf_verify();

    $body = json_decode(file_get_contents('php://input'), true) ?? [];
    $id   = (int)($body['id'] ?? 0);

    if (!$id) jsonResponse(['success' => false, 'message' => 'Payment ID required.'], 422);

    $stmt = $db->prepare('SELECT id, status FROM payments WHERE id = :id LIMIT 1');
    $stmt->execute([':id' => $id]);
    $pay = $stmt->fetch();
    if (!$pay) jsonResponse(['success' => false, 'message' => 'Payment not found.'], 404);
    if ($pay['status'] === 'paid') jsonResponse(['success' => false, 'message' => 'Payment is already paid.'], 409);

    $invoice = nextInvoiceNumber();

    $db->prepare(
        "UPDATE payments SET status = 'paid', paid_at = NOW(), invoice_number = :inv,
         recorded_by = :by WHERE id = :id"
    )->execute([':inv' => $invoice, ':by' => $_SESSION['user_id'], ':id' => $id]);

    logActivity('mark_paid', 'payments', $id, "Payment #{$id} marked as paid, invoice {$invoice}");

    jsonResponse(['success' => true, 'message' => 'Payment marked as paid.', 'invoice_number' => $invoice]);
}

jsonResponse(['success' => false, 'message' => 'Method not allowed.'], 405);
