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

$db = getDB();
$error = null;
$validToken = false;
$token = trim($_GET['token'] ?? $_POST['token'] ?? '');

// Validate token on GET
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $token) {
    $stmt = $db->prepare("SELECT id, user_id, expires_at FROM password_resets WHERE token = :tok AND used = 0 LIMIT 1");
    $stmt->execute([':tok' => $token]);
    $row = $stmt->fetch();
    if ($row && strtotime($row['expires_at']) > time()) {
        $validToken = true;
    } else {
        $error = 'Invalid or expired reset token.';
    }
}

// Handle reset on POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    csrf_verify();
    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $token = trim($body['token'] ?? '');
    $pw    = $body['password'] ?? '';
    $pw2   = $body['confirm_password'] ?? '';

    if (!$token || !$pw || !$pw2) {
        jsonResponse(['success' => false, 'message' => 'All fields are required.'], 422);
    }
    if (strlen($pw) < 8) {
        jsonResponse(['success' => false, 'message' => 'Password must be at least 8 characters.'], 422);
    }
    if ($pw !== $pw2) {
        jsonResponse(['success' => false, 'message' => 'Passwords do not match.'], 422);
    }

    $stmt = $db->prepare("SELECT id, user_id, expires_at FROM password_resets WHERE token = :tok AND used = 0 LIMIT 1");
    $stmt->execute([':tok' => $token]);
    $row = $stmt->fetch();

    if (!$row || strtotime($row['expires_at']) <= time()) {
        jsonResponse(['success' => false, 'message' => 'Invalid or expired reset token.'], 400);
    }

    $hash = password_hash($pw, PASSWORD_BCRYPT);
    $db->beginTransaction();
    try {
        $db->prepare("UPDATE users SET password = :hash WHERE id = :uid")
           ->execute([':hash' => $hash, ':uid' => $row['user_id']]);
        $db->prepare("UPDATE password_resets SET used = 1 WHERE id = :id")
           ->execute([':id' => $row['id']]);
        $db->commit();

        logActivity('password_reset', 'users', (int)$row['user_id'], 'Password reset completed via email link');

        jsonResponse(['success' => true, 'message' => 'Password reset successful! Redirecting to login...']);
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Reset failed. Try again.'], 500);
    }
}

$pageTitle = 'Reset Password';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password | ParkEase</title>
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
        <h1 style="font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;color:#e8eaf2;margin:0;">Reset Password</h1>
        <p style="color:#8892b0;margin:6px 0 0;font-size:.9rem;">Choose a new password for your account</p>
    </div>

    <div class="card" style="padding:28px;">
        <?php if ($error): ?>
        <div style="background:rgba(248,113,113,.12);border:1px solid rgba(248,113,113,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#f87171;font-size:.875rem;">
            <?= htmlspecialchars($error) ?>
            <div style="margin-top:12px;"><a href="/parking-app/forgot_password.php" style="color:#4f8ef7;font-weight:600;text-decoration:none;">Request a new reset link</a></div>
        </div>
        <?php elseif (!$token): ?>
        <div style="background:rgba(248,113,113,.12);border:1px solid rgba(248,113,113,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#f87171;font-size:.875rem;">
            No reset token provided.
            <div style="margin-top:12px;"><a href="/parking-app/forgot_password.php" style="color:#4f8ef7;font-weight:600;text-decoration:none;">Request a reset link</a></div>
        </div>
        <?php else: ?>
        <div id="error-box" style="display:none;background:rgba(248,113,113,.12);border:1px solid rgba(248,113,113,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#f87171;font-size:.875rem;"></div>
        <div id="success-box" style="display:none;background:rgba(52,211,153,.12);border:1px solid rgba(52,211,153,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#34d399;font-size:.875rem;"></div>

        <form id="rp-form" novalidate>
            <input type="hidden" id="rp-token" value="<?= htmlspecialchars($token) ?>">
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" for="rp-pw">New Password</label>
                <input type="password" id="rp-pw" class="form-control" placeholder="Min 8 characters" required>
            </div>
            <div class="form-group" style="margin-bottom:24px;">
                <label class="form-label" for="rp-pw2">Confirm New Password</label>
                <input type="password" id="rp-pw2" class="form-control" placeholder="Repeat" required>
            </div>
            <button type="submit" id="rp-btn" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px;">
                <span id="rp-btn-text">Reset Password</span>
                <span id="rp-spinner" class="spinner" style="display:none;width:16px;height:16px;"></span>
            </button>
        </form>
        <?php endif; ?>

        <div style="text-align:center;margin-top:20px;">
            <p style="color:#8892b0;font-size:.875rem;"><a href="/parking-app/login.php" style="color:#4f8ef7;font-weight:600;text-decoration:none;">← Back to Login</a></p>
        </div>
    </div>
</div>

<script>
const csrf  = document.querySelector('meta[name="csrf-token"]').content;
const errBox = document.getElementById('error-box');
const okBox  = document.getElementById('success-box');
const btn    = document.getElementById('rp-btn');
const btnTxt = document.getElementById('rp-btn-text');
const spin   = document.getElementById('rp-spinner');

const rpForm = document.getElementById('rp-form');
if (rpForm) {
    rpForm.addEventListener('submit', async function(e) {
        e.preventDefault();
        if (errBox) errBox.style.display = 'none';
        if (okBox) okBox.style.display  = 'none';

        const pw  = document.getElementById('rp-pw').value;
        const pw2 = document.getElementById('rp-pw2').value;
        const token = document.getElementById('rp-token').value;

        if (pw !== pw2) {
            if (errBox) { errBox.textContent = 'Passwords do not match.'; errBox.style.display = 'block'; }
            return;
        }
        if (pw.length < 8) {
            if (errBox) { errBox.textContent = 'Password must be at least 8 characters.'; errBox.style.display = 'block'; }
            return;
        }

        if (btnTxt) btnTxt.style.display  = 'none';
        if (spin) spin.style.display    = 'inline-block';
        if (btn) btn.disabled = true;

        try {
            const res  = await fetch('/parking-app/reset_password.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
                body: JSON.stringify({ token, password: pw, confirm_password: pw2 })
            });
            const data = await res.json();
            if (data.success) {
                if (okBox) { okBox.textContent = data.message; okBox.style.display = 'block'; }
                if (rpForm) rpForm.style.display = 'none';
                setTimeout(() => window.location.href = '/parking-app/login.php', 2000);
            } else {
                if (errBox) { errBox.textContent = data.message; errBox.style.display = 'block'; }
            }
        } catch (err) {
            if (errBox) { errBox.textContent = 'Network error. Please try again.'; errBox.style.display = 'block'; }
        } finally {
            if (btnTxt) btnTxt.style.display  = 'inline';
            if (spin) spin.style.display    = 'none';
            if (btn) btn.disabled = false;
        }
    });
}
</script>
</body>
</html>
