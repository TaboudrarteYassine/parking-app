<?php
/**
 * register.php — Public registration (creates subscriber account only)
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

if (!empty($_SESSION['user_id'])) {
    header('Location: /parking-app/portal.php');
    exit;
}

// Handle AJAX registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && str_contains($_SERVER['CONTENT_TYPE'] ?? '', 'application/json')) {
    csrf_verify();
    $body  = json_decode(file_get_contents('php://input'), true) ?? [];
    $name  = trim($body['name']          ?? '');
    $email = trim($body['email']         ?? '');
    $phone = trim($body['phone']         ?? '');
    $plate = trim($body['vehicle_plate'] ?? '');
    $pw    = $body['password']           ?? '';
    $pw2   = $body['confirm_password']   ?? '';

    $errors = [];
    if (!$name)  $errors[] = 'Full name is required.';
    if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Valid email is required.';
    if (!$phone) $errors[] = 'Phone number is required.';
    if (!$plate) $errors[] = 'Vehicle plate is required.';
    if (strlen($pw) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($pw !== $pw2)    $errors[] = 'Passwords do not match.';

    if ($errors) {
        jsonResponse(['success' => false, 'message' => implode(' ', $errors)], 422);
    }

    $db  = getDB();

    // Check duplicate email in users table
    $chk = $db->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $chk->execute([':email' => $email]);
    if ($chk->fetch()) {
        jsonResponse(['success' => false, 'message' => 'An account with this email already exists.'], 409);
    }
    // Check in subscribers
    $chk2 = $db->prepare('SELECT id FROM subscribers WHERE email = :email LIMIT 1');
    $chk2->execute([':email' => $email]);
    if ($chk2->fetch()) {
        jsonResponse(['success' => false, 'message' => 'A subscriber with this email already exists.'], 409);
    }

    $hash = password_hash($pw, PASSWORD_BCRYPT);

    $db->beginTransaction();
    try {
        $db->prepare(
            'INSERT INTO users (name, email, password, role, status) VALUES (:n, :e, :pw, "subscriber", "active")'
        )->execute([':n' => $name, ':e' => $email, ':pw' => $hash]);
        $userId = (int)$db->lastInsertId();

        $db->prepare(
            'INSERT INTO subscribers (user_id, full_name, email, phone, vehicle_plate)
             VALUES (:uid, :fn, :em, :ph, :vp)'
        )->execute([':uid' => $userId, ':fn' => $name, ':em' => $email, ':ph' => $phone, ':vp' => $plate]);
        $subId = (int)$db->lastInsertId();

        $db->prepare(
            'INSERT INTO client_vehicles (subscriber_id, plate_number, make_model)
             VALUES (:sid, :plate, :model)'
        )->execute([':sid' => $subId, ':plate' => $plate, ':model' => $name]);

        $db->commit();

        logActivity('register', 'users', $userId, "New subscriber registered: {$email}");
        jsonResponse(['success' => true, 'message' => 'Account created! Please log in.']);
    } catch (Exception $e) {
        $db->rollBack();
        jsonResponse(['success' => false, 'message' => 'Registration failed. Please try again.'], 500);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Create your ParkEase subscriber account">
    <title>Register | ParkEase</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@700;800&family=DM+Sans:wght@400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/parking-app/assets/style.css">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body style="background:#0a0e1a;min-height:100vh;display:flex;align-items:center;justify-content:center;font-family:'DM Sans',sans-serif;padding:24px 0;">

<div style="width:100%;max-width:460px;padding:24px;">

    <div style="text-align:center;margin-bottom:28px;">
        <div style="width:52px;height:52px;background:linear-gradient(135deg,#4f8ef7,#6366f1);border-radius:14px;display:flex;align-items:center;justify-content:center;margin:0 auto 16px;font-size:1.5rem;">🅿️</div>
        <h1 style="font-family:'Syne',sans-serif;font-size:1.8rem;font-weight:800;color:#e8eaf2;margin:0;">Create Account</h1>
        <p style="color:#8892b0;margin:6px 0 0;font-size:.9rem;">Register as a parking subscriber</p>
    </div>

    <div class="card" style="padding:28px;">
        <div id="error-box" style="display:none;background:rgba(248,113,113,.12);border:1px solid rgba(248,113,113,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#f87171;font-size:.875rem;"></div>
        <div id="success-box" style="display:none;background:rgba(52,211,153,.12);border:1px solid rgba(52,211,153,.3);border-radius:8px;padding:12px 16px;margin-bottom:16px;color:#34d399;font-size:.875rem;"></div>

        <form id="reg-form" novalidate>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:14px;">
                <div class="form-group">
                    <label class="form-label" for="r-name">Full Name *</label>
                    <input type="text" id="r-name" class="form-control" placeholder="Karim Alaoui" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="r-phone">Phone *</label>
                    <input type="tel" id="r-phone" class="form-control" placeholder="+212 6XX-XXXXXX" required>
                </div>
            </div>
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" for="r-email">Email Address *</label>
                <input type="email" id="r-email" class="form-control" placeholder="you@example.com" required>
            </div>
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" for="r-plate">Vehicle Plate *</label>
                <input type="text" id="r-plate" class="form-control" placeholder="12345-A-1" required>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:24px;">
                <div class="form-group">
                    <label class="form-label" for="r-pw">Password *</label>
                    <input type="password" id="r-pw" class="form-control" placeholder="Min 8 chars" required>
                    <div id="pw-strength" style="height:3px;border-radius:2px;margin-top:6px;background:#2a3555;transition:.3s;"></div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="r-pw2">Confirm Password *</label>
                    <input type="password" id="r-pw2" class="form-control" placeholder="Repeat" required>
                </div>
            </div>
            <button type="submit" id="reg-btn" class="btn btn-primary" style="width:100%;justify-content:center;padding:12px;">
                <span id="reg-btn-text">Create Account</span>
                <span id="reg-spinner" class="spinner" style="display:none;width:16px;height:16px;"></span>
            </button>
        </form>

        <div style="text-align:center;margin-top:20px;">
            <p style="color:#8892b0;font-size:.875rem;">Already have an account? <a href="/parking-app/login.php" style="color:#4f8ef7;font-weight:600;text-decoration:none;">Sign In</a></p>
        </div>
    </div>
</div>

<script>
const csrf    = document.querySelector('meta[name="csrf-token"]').content;
const errBox  = document.getElementById('error-box');
const okBox   = document.getElementById('success-box');
const btn     = document.getElementById('reg-btn');
const btnTxt  = document.getElementById('reg-btn-text');
const spinner = document.getElementById('reg-spinner');

// Password strength
document.getElementById('r-pw').addEventListener('input', function() {
    const v = this.value;
    const bar = document.getElementById('pw-strength');
    let score = 0;
    if (v.length >= 8) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const colors = ['#f87171','#fbbf24','#34d399','#4f8ef7'];
    bar.style.background = colors[score - 1] || '#2a3555';
    bar.style.width = (score * 25) + '%';
});

document.getElementById('reg-form').addEventListener('submit', async function(e) {
    e.preventDefault();
    errBox.style.display = 'none';
    okBox.style.display  = 'none';

    const pw  = document.getElementById('r-pw').value;
    const pw2 = document.getElementById('r-pw2').value;
    if (pw !== pw2) {
        errBox.textContent = 'Passwords do not match.';
        errBox.style.display = 'block';
        return;
    }

    btnTxt.style.display  = 'none';
    spinner.style.display = 'inline-block';
    btn.disabled = true;

    try {
        const res  = await fetch('/parking-app/register.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({
                name:             document.getElementById('r-name').value.trim(),
                email:            document.getElementById('r-email').value.trim(),
                phone:            document.getElementById('r-phone').value.trim(),
                vehicle_plate:    document.getElementById('r-plate').value.trim(),
                password:         pw,
                confirm_password: pw2,
            })
        });
        const data = await res.json();

        if (data.success) {
            okBox.textContent = data.message;
            okBox.style.display = 'block';
            document.getElementById('reg-form').reset();
            setTimeout(() => window.location.href = '/parking-app/login.php', 1800);
        } else {
            errBox.textContent = data.message;
            errBox.style.display = 'block';
        }
    } catch (err) {
        errBox.textContent = 'Network error. Please try again.';
        errBox.style.display = 'block';
    } finally {
        btnTxt.style.display  = 'inline';
        spinner.style.display = 'none';
        btn.disabled = false;
    }
});
</script>
</body>
</html>
