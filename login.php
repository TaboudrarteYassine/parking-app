<?php
/**
 * login.php — Public login page
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

// Already logged in?
if (!empty($_SESSION['user_id'])) {
    $role = $_SESSION['user_role'] ?? '';
    header('Location: ' . ($role === 'subscriber' ? '/parking-app/portal.php' : '/parking-app/dashboard.php'));
    exit;
}

$pageTitle = 'Login';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Sign in to ParkEase Parking Management System">
    <title>Login | ParkEase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/parking-app/assets/style.css">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body style="background:#0a0e1a; min-height:100vh; display:flex; align-items:center; justify-content:center; font-family:'DM Sans',sans-serif;">

<?php $flash = getFlash(); if ($flash): ?>
<div id="flash-msg" class="flash flash-<?= $flash['type'] ?>">
    <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
    <button onclick="this.parentElement.remove()" style="margin-left:12px;opacity:.6;font-size:1.1rem;">&times;</button>
</div>
<script>setTimeout(()=>{const e=document.getElementById('flash-msg');if(e){e.classList.add('flash-hide');setTimeout(()=>e.remove(),400);}},4000);</script>
<?php endif; ?>

<div style="width:100%;max-width:420px;padding:24px;">

    <!-- Logo -->
    <div style="text-align:center;margin-bottom:32px;">
        <div style="width:52px;height:52px;background:linear-gradient(135deg,#4f8ef7,#6366f1);border-radius:14px;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:1.5rem;">🅿️</div>
        <h1 style="font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;color:#e8eaf2;margin:0;">ParkEase</h1>
        <p style="color:#8892b0;margin:6px 0 0;font-size:.9rem;">Sign in to your account</p>
    </div>

    <!-- Card -->
    <div class="card" style="padding:28px;">
        <div id="error-box" style="display:none;background:rgba(248,113,113,0.12);border:1px solid rgba(248,113,113,0.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#f87171;font-size:.875rem;"></div>

        <!-- Lock countdown -->
        <div id="lock-box" style="display:none;background:rgba(251,191,36,0.12);border:1px solid rgba(251,191,36,0.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#fbbf24;font-size:.875rem;text-align:center;">
            🔒 Account locked. Try again in <strong id="countdown">--</strong>
        </div>

        <form id="login-form" novalidate>
            <div class="form-group" style="margin-bottom:16px;">
                <label class="form-label" for="email">Email Address</label>
                <input type="email" id="email" name="email" class="form-control" placeholder="you@example.com" autocomplete="email" required>
            </div>
            <div class="form-group" style="margin-bottom:24px;">
                <label class="form-label" for="password">Password</label>
                <div style="position:relative;">
                    <input type="password" id="password" name="password" class="form-control" placeholder="••••••••" autocomplete="current-password" required style="padding-right:44px;">
                    <button type="button" id="toggle-pw" style="position:absolute;right:12px;top:50%;transform:translateY(-50%);background:none;border:none;color:#8892b0;cursor:pointer;font-size:1rem;">👁</button>
                </div>
            </div>
            <button type="submit" id="submit-btn" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px;">
                <span id="btn-text">Sign In</span>
                <span id="btn-spinner" class="spinner" style="display:none;width:16px;height:16px;"></span>
            </button>
        </form>

        <div style="text-align:center;margin-top:12px;">
            <a href="/parking-app/forgot_password.php" style="color:#8892b0;font-size:.8rem;text-decoration:none;">Forgot Password?</a>
        </div>
        <div style="text-align:center;margin-top:8px;">
            <p style="color:#8892b0;font-size:.875rem;">Don't have an account? <a href="/parking-app/register.php" style="color:#4f8ef7;font-weight:600;text-decoration:none;">Register</a></p>
        </div>
    </div>

    <p style="text-align:center;color:#5a6480;font-size:.75rem;margin-top:20px;">
        <a href="/parking-app/index.php" style="color:#5a6480;text-decoration:none;">← Back to home</a>
    </p>
</div>

<script>
const csrfToken = document.querySelector('meta[name="csrf-token"]').content;
const form      = document.getElementById('login-form');
const errorBox  = document.getElementById('error-box');
const lockBox   = document.getElementById('lock-box');
const btnText   = document.getElementById('btn-text');
const btnSpin   = document.getElementById('btn-spinner');
const submitBtn = document.getElementById('submit-btn');
let countdownInterval = null;

document.getElementById('toggle-pw').addEventListener('click', function() {
    const pw = document.getElementById('password');
    pw.type = pw.type === 'password' ? 'text' : 'password';
    this.textContent = pw.type === 'password' ? '👁' : '🙈';
});

function startCountdown(seconds) {
    lockBox.style.display = 'block';
    errorBox.style.display = 'none';
    submitBtn.disabled = true;
    clearInterval(countdownInterval);

    function update() {
        if (seconds <= 0) {
            clearInterval(countdownInterval);
            lockBox.style.display = 'none';
            submitBtn.disabled = false;
            return;
        }
        const m = Math.floor(seconds / 60);
        const s = seconds % 60;
        document.getElementById('countdown').textContent = m > 0 ? `${m}m ${s}s` : `${s}s`;
        seconds--;
    }
    update();
    countdownInterval = setInterval(update, 1000);
}

form.addEventListener('submit', async function(e) {
    e.preventDefault();
    errorBox.style.display = 'none';

    const email    = document.getElementById('email').value.trim();
    const password = document.getElementById('password').value;

    if (!email || !password) {
        errorBox.textContent = 'Please enter your email and password.';
        errorBox.style.display = 'block';
        return;
    }

    btnText.style.display = 'none';
    btnSpin.style.display = 'inline-block';
    submitBtn.disabled = true;

    try {
        const res  = await fetch('/parking-app/api/auth.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrfToken },
            body: JSON.stringify({ email, password })
        });
        const data = await res.json();

        if (data.success) {
            btnText.textContent = '✓ Redirecting…';
            btnText.style.display = 'inline';
            btnSpin.style.display = 'none';
            window.location.href = data.redirect;
        } else if (data.locked) {
            startCountdown(data.remaining);
            btnText.style.display = 'inline';
            btnSpin.style.display = 'none';
        } else {
            errorBox.textContent = data.message || 'Login failed.';
            errorBox.style.display = 'block';
            btnText.style.display = 'inline';
            btnSpin.style.display = 'none';
            submitBtn.disabled = false;
        }
    } catch (err) {
        errorBox.textContent = 'Network error. Please try again.';
        errorBox.style.display = 'block';
        btnText.style.display = 'inline';
        btnSpin.style.display = 'none';
        submitBtn.disabled = false;
    }
});
</script>
</body>
</html>
