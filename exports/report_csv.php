<?php
/**
 * exports/report_csv.php
 * Export monthly payments to CSV
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
requireAuth('admin');

$month = $_GET['month'] ?? date('Y-m');

if (!preg_match('/^\d{4}-\d{2}$/', $month)) {
    die('Invalid month format. Expected YYYY-MM');
}

$db = getDB();

$stmt = $db->prepare(
    "SELECT p.invoice_number, s.full_name AS subscriber, sp.code AS spot,
            sub.type, p.amount, p.method, p.status, p.created_at
     FROM payments p
     JOIN subscriptions sub ON sub.id = p.subscription_id
     JOIN subscribers s     ON s.id   = sub.subscriber_id
     JOIN spots sp          ON sp.id  = sub.spot_id
     WHERE DATE_FORMAT(p.created_at, '%Y-%m') = :m
     ORDER BY p.created_at DESC"
);
$stmt->execute([':m' => $month]);

$filename = "ParkEase_Revenue_Report_{$month}.csv";

header('Content-Type: text/csv; charset=utf-8');
header("Content-Disposition: attachment; filename=\"{$filename}\"");

$output = fopen('php://output', 'w');
fputcsv($output, ['Invoice Number', 'Subscriber', 'Spot', 'Subscription Type', 'Amount (MAD)', 'Payment Method', 'Status', 'Date']);

while ($row = $stmt->fetch()) {
    fputcsv($output, [
        $row['invoice_number'] ?: '—',
        $row['subscriber'],
        $row['spot'],
        ucfirst($row['type']),
        $row['amount'],
        ucfirst($row['method']),
        ucfirst($row['status']),
        $row['created_at']
    ]);
}

fclose($output);
exit;
