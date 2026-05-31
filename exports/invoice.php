<?php
/**
 * exports/invoice.php
 * Generates a PDF invoice using TCPDF
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
requireAuth('admin', 'agent', 'subscriber');

// Include Composer autoloader
$autoloadPath = __DIR__ . '/../vendor/autoload.php';
if (!file_exists($autoloadPath)) {
    die('TCPDF not installed. Please run "composer install" in the project root.');
}
require_once $autoloadPath;

if (empty($_GET['id'])) {
    die('Payment ID required.');
}

$db = getDB();
$payId = (int)$_GET['id'];

$stmt = $db->prepare(
    "SELECT p.*, sub.type AS sub_type, sub.start_date, sub.end_date,
            s.full_name AS subscriber_name, s.email AS subscriber_email,
            s.vehicle_plate, s.phone, s.address,
            sp.code AS spot_code, l.name AS level_name,
            u.user_id AS sub_user_id
     FROM payments p
     JOIN subscriptions sub ON sub.id = p.subscription_id
     JOIN subscribers s     ON s.id   = sub.subscriber_id
     JOIN spots sp          ON sp.id  = sub.spot_id
     JOIN levels l          ON l.id   = sp.level_id
     LEFT JOIN users u      ON u.id   = s.user_id
     WHERE p.id = :id AND p.status = 'paid' LIMIT 1"
);
$stmt->execute([':id' => $payId]);
$payment = $stmt->fetch();

if (!$payment) {
    die('Invoice not found or payment is not completed.');
}

// Ensure subscribers can only download their own invoices
if ($_SESSION['user_role'] === 'subscriber' && (int)$payment['sub_user_id'] !== (int)$_SESSION['user_id']) {
    die('Access denied.');
}

// Fetch settings
$parkingName    = getSetting('parking_name', 'ParkEase Management');
$parkingAddress = getSetting('parking_address', '123 Avenue Hassan II, Casablanca');
$currency       = getSetting('currency', 'MAD');

// Initialize TCPDF
$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);

$pdf->SetCreator(PDF_CREATOR);
$pdf->SetAuthor($parkingName);
$pdf->SetTitle('Invoice ' . $payment['invoice_number']);
$pdf->SetSubject('Parking Subscription Invoice');

$pdf->setPrintHeader(false);
$pdf->setPrintFooter(false);
$pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);
$pdf->SetMargins(15, 15, 15);
$pdf->SetAutoPageBreak(TRUE, 15);
$pdf->AddPage();

$pdf->SetFont('helvetica', '', 11);

// Header
$html = '
<table width="100%" cellpadding="5">
    <tr>
        <td width="50%">
            <h1 style="color:#4f8ef7;margin:0;font-size:24px;">' . htmlspecialchars($parkingName) . '</h1>
            <br>
            <span style="color:#5a6480;">' . nl2br(htmlspecialchars($parkingAddress)) . '</span>
        </td>
        <td width="50%" align="right">
            <h2 style="color:#1a2340;font-size:20px;margin:0;">INVOICE</h2>
            <br>
            <strong style="color:#5a6480;">Invoice #:</strong> ' . htmlspecialchars($payment['invoice_number']) . '<br>
            <strong style="color:#5a6480;">Date:</strong> ' . substr($payment['paid_at'], 0, 10) . '
        </td>
    </tr>
</table>

<hr style="border-top:1px solid #e8eaf2;margin:20px 0;">

<table width="100%" cellpadding="5">
    <tr>
        <td width="50%">
            <h3 style="color:#1a2340;border-bottom:1px solid #e8eaf2;">Billed To</h3>
            <strong style="font-size:14px;">' . htmlspecialchars($payment['subscriber_name']) . '</strong><br>
            Phone: ' . htmlspecialchars($payment['phone']) . '<br>
            Email: ' . htmlspecialchars($payment['subscriber_email']) . '<br>
            ' . (!empty($payment['address']) ? nl2br(htmlspecialchars($payment['address'])) . '<br>' : '') . '
            <br>
            <strong>Vehicle Plate:</strong> ' . htmlspecialchars($payment['vehicle_plate']) . '
        </td>
        <td width="50%" align="right">
            <h3 style="color:#1a2340;border-bottom:1px solid #e8eaf2;">Subscription Details</h3>
            <strong>Spot:</strong> ' . htmlspecialchars($payment['spot_code']) . ' (' . htmlspecialchars($payment['level_name']) . ')<br>
            <strong>Type:</strong> ' . ucfirst(htmlspecialchars($payment['sub_type'])) . '<br>
            <strong>Period:</strong> ' . $payment['start_date'] . ' to ' . $payment['end_date'] . '<br>
            <strong>Payment Method:</strong> ' . ucfirst(htmlspecialchars($payment['method'])) . '
        </td>
    </tr>
</table>

<br><br>

<table width="100%" cellpadding="8" border="1" style="border-collapse:collapse;border:1px solid #2a3555;">
    <tr style="background-color:#1f2a4a;color:#ffffff;font-weight:bold;">
        <th width="70%" align="left">Description</th>
        <th width="30%" align="right">Amount (' . htmlspecialchars($currency) . ')</th>
    </tr>
    <tr>
        <td width="70%"><br><br>Parking Subscription - ' . ucfirst(htmlspecialchars($payment['sub_type'])) . '<br>Spot: ' . htmlspecialchars($payment['spot_code']) . '<br>Period: ' . $payment['start_date'] . ' to ' . $payment['end_date'] . '<br><br></td>
        <td width="30%" align="right"><br><br>' . number_format((float)$payment['amount'], 2) . '<br><br></td>
    </tr>
    <tr style="background-color:#f8f9fa;">
        <td align="right" style="font-weight:bold;color:#1a2340;">Total Paid:</td>
        <td align="right" style="font-weight:bold;color:#34d399;">' . number_format((float)$payment['amount'], 2) . '</td>
    </tr>
</table>

<br><br><br>
<div style="text-align:center;color:#5a6480;font-size:10px;">
    Thank you for your business!<br>
    ' . htmlspecialchars($parkingName) . '
</div>
';

$pdf->writeHTML($html, true, false, true, false, '');

// Output PDF
$pdf->Output('Invoice_' . $payment['invoice_number'] . '.pdf', 'I');
