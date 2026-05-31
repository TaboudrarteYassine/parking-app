<?php

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: /parking-app/portal.php');
    exit;
}

$autoloadPath = __DIR__ . '/vendor/autoload.php';
$mailerAvailable = file_exists($autoloadPath);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    csrf_verify();
    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $email = trim($body['email'] ?? '');

    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['success' => false, 'message' => 'Valid email is required.'], 422);
    }

    $db = getDB();

    $stmt = $db->prepare("SELECT id, name FROM users WHERE email = :em LIMIT 1");
    $stmt->execute([':em' => $email]);
    $user = $stmt->fetch();

    if (!$user) {
        jsonResponse(['success' => false, 'message' => 'If that email exists, a reset link has been sent.']);
    }

    $token = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

    $db->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (:uid, :tok, :exp)")
       ->execute([':uid' => $user['id'], ':tok' => $token, ':exp' => $expires]);

    $resetLink = '/parking-app/reset_password.php?token=' . urlencode($token);

    $parkingName = getSetting('parking_name', 'ParkEase');

    if ($mailerAvailable) {
        try {
            $mail = new PHPMailer(true);
            $mail->setFrom('noreply@parkease.local', $parkingName);
            $mail->addAddress($email, $user['name']);
            $mail->isHTML(true);
            $mail->Subject = 'Reset Your Password';
            $mail->Body    = "
                <h2>Hello {$user['name']},</h2>
                <p>You requested a password reset. Click the link below to set a new password. This link expires in 1 hour.</p>
                <p><a href=\"{$resetLink}\">{$resetLink}</a></p>
                <p>If you did not request this, please ignore this email.</p>
                <br><p>Best regards,<br>{$parkingName}</p>
            ";
            $mail->AltBody = "Hello {$user['name']},\n\nYou requested a password reset. Copy this link into your browser to set a new password (expires in 1 hour):\n\n{$resetLink}\n\nIf you did not request this, please ignore this email.\n\nBest regards,\n{$parkingName}";
        } catch (Exception $e) {
            // Fall through to show link on screen
        }
    }

    logActivity('password_reset_request', 'users', (int)$user['id'], "Password reset requested for: {$email}");

    jsonResponse(['success' => true, 'message' => 'If that email exists, a reset link has been sent.']);
}

$pageTitle = 'Forgot Password';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password | ParkEase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/parking-app/assets/style.css">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body style="background:#0a0e1a;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:'DM Sans',sans-serif;">

<div style="width:100%;max-width:420px;padding:24px;">

    <div style="text-align:center;margin-bottom:32px;">
        <div style="width:52px;height:52px;background:linear-gradient(135deg,#4f8ef7,#6366f1);border-radius:14px;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:1.5rem;">🅿️</div>
        <h1 style="font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;color:#e8eaf2;margin:0;">Forgot Password</h1>
        <p style="color:#8892b0;margin:6px 0 0;font-size:.9rem;">Enter your email to receive a reset link</p>
    </div>

    <div class="card" style="padding:28px;">
        <div id="error-box" style="display:none;background:rgba(248,113,113,.12);border:1px solid rgba(248,113,113,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#f87171;font-size:.875rem;"></div>
        <div id="success-box" style="display:none;background:rgba(52,211,153,.12);border:1px solid rgba(52,211,153,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#34d399;font-size:.875rem;"></div>

        <form id="fp-form" novalidate>
            <div class="form-group" style="margin-bottom:24px;">
                <label class="form-label" for="fp-email">Email Address</label>
                <input type="email" id="fp-email" class="form-control" placeholder="you@example.com" required>
            </div>
            <button type="submit" id="fp-btn" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px;">
                <span id="fp-btn-text">Send Reset Link</span>
                <span id="fp-spinner" class="spinner" style="display:none;width:16px;height:16px;"></span>
            </button>
        </form>

        <div style="text-align:center;margin-top:20px;">
            <p style="color:#8892b0;font-size:.875rem;"><a href="/parking-app/login.php" style="color:#4f8ef7;font-weight:600;text-decoration:none;">← Back to Login</a></p>
        </div>
    </div>
</div>

<script>
const csrf  = document.querySelector('meta[name="csrf-token"]').content;
const errBox = document.getElementById('error-box');
const okBox  = document.getElementById('success-box');
const btn    = document.getElementById('fp-btn');
const btnTxt = document.getElementById('fp-btn-text');
const spin   = document.getElementById('fp-spinner');

document.getElementById('fp-form').addEventListener('submit', async function(e) {
    e.preventDefault();
    errBox.style.display = 'none';
    okBox.style.display  = 'none';

    const email = document.getElementById('fp-email').value.trim();
    if (!email) {
        errBox.textContent = 'Please enter your email.';
        errBox.style.display = 'block';
        return;
    }

    btnTxt.style.display  = 'none';
    spin.style.display    = 'inline-block';
    btn.disabled = true;

    try {
        const res  = await fetch('/parking-app/forgot_password.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ email })
        });
        const data = await res.json();
        if (data.success) {
            okBox.textContent = data.message;
            okBox.style.display = 'block';
            document.getElementById('fp-email').value = '';
        } else {
            errBox.textContent = data.message;
            errBox.style.display = 'block';
        }
    } catch (err) {
        errBox.textContent = 'Network error. Please try again.';
        errBox.style.display = 'block';
    } finally {
        btnTxt.style.display  = 'inline';
        spin.style.display    = 'none';
        btn.disabled = false;
    }
});
</script>
</body>
</html>
