<?php

error_reporting(E_ALL);
ini_set('display_errors', 1);

?>


<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="ParkEase — Modern Parking Management System for smart spot tracking, subscriptions, and automated billing.">
    <title>ParkEase — Modern Parking Management</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="/parking-app/assets/style.css">
    <style>
        .gradient-text { background: linear-gradient(135deg, #4f8ef7, #a78bfa); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text; }
        .glow-btn { box-shadow: 0 0 24px rgba(79,142,247,0.4); }
        .glow-btn:hover { box-shadow: 0 0 36px rgba(79,142,247,0.6); }
        .role-card { background: var(--surface); border: 1px solid var(--border); border-radius: 14px; padding: 28px; transition: all .3s; }
        .role-card:hover { border-color: var(--accent); transform: translateY(-4px); }
        .stat-pill { background: var(--surface); border: 1px solid var(--border); border-radius: 999px; padding: 8px 20px; display: inline-flex; align-items: center; gap: 8px; }
        @keyframes float { 0%,100% { transform: translateY(0px); } 50% { transform: translateY(-10px); } }
        .float-anim { animation: float 4s ease-in-out infinite; }
        @keyframes fadeUp { from { opacity:0; transform:translateY(30px); } to { opacity:1; transform:translateY(0); } }
        .fade-up { opacity:0; }
        .fade-up.visible { animation: fadeUp .6s ease forwards; }
    </style>
</head>
<body style="background:#0a0e1a;color:#e8eaf2;font-family:'DM Sans',sans-serif;">

<!-- ── Sticky Navbar ── -->
<nav class="landing-nav" id="navbar">
    <div style="display:flex;align-items:center;gap:12px;">
        <div style="width:38px;height:38px;background:linear-gradient(135deg,#4f8ef7,#6366f1);border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1.1rem;">🅿️</div>
        <span style="font-family:'Syne',sans-serif;font-weight:800;font-size:1.2rem;color:#e8eaf2;">ParkEase</span>
    </div>
    <div style="display:flex;align-items:center;gap:12px;">
        <a href="#features" style="color:#8892b0;text-decoration:none;font-size:.875rem;font-weight:500;transition:.2s;" onmouseover="this.style.color='#e8eaf2'" onmouseout="this.style.color='#8892b0'">Features</a>
        <a href="#roles" style="color:#8892b0;text-decoration:none;font-size:.875rem;font-weight:500;margin:0 4px;transition:.2s;" onmouseover="this.style.color='#e8eaf2'" onmouseout="this.style.color='#8892b0'">Roles</a>
        <a href="/parking-app/login.php" class="btn btn-secondary btn-sm">Sign In</a>
        <a href="/parking-app/register.php" class="btn btn-primary btn-sm glow-btn">Get Started</a>
    </div>
</nav>

<!-- ── Hero ── -->
<section class="hero-gradient" style="min-height:100vh;display:flex;align-items:center;justify-content:center;text-align:center;padding:120px 24px 80px;">
    <div style="max-width:760px;">
        <div class="stat-pill" style="margin-bottom:24px;display:inline-flex;">
            <span style="color:#34d399;font-size:.65rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;">✦ Live System</span>
            <span style="color:#8892b0;font-size:.8rem;">150 spots across 3 levels</span>
        </div>
        <h1 style="font-family:'Syne',sans-serif;font-size:clamp(2.4rem,6vw,4rem);font-weight:800;line-height:1.1;margin:0 0 24px;">
            Smart Parking<br><span class="gradient-text">Management System</span>
        </h1>
        <p style="font-size:1.1rem;color:#8892b0;max-width:540px;margin:0 auto 40px;line-height:1.7;">
            Manage spots, subscriptions, payments, and reports — all in one beautiful dashboard built for modern parking operations.
        </p>
        <div style="display:flex;gap:14px;justify-content:center;flex-wrap:wrap;">
            <a href="/parking-app/login.php" class="btn btn-primary btn-lg glow-btn">
                🚀 Launch Dashboard
            </a>
            <a href="/parking-app/register.php" class="btn btn-secondary btn-lg">
                📋 Register as Subscriber
            </a>
        </div>

        <!-- Stats row -->
        <div style="display:flex;gap:16px;justify-content:center;flex-wrap:wrap;margin-top:56px;">
            <div class="stat-pill float-anim"><span style="font-family:'Syne',sans-serif;font-weight:800;color:#4f8ef7;">150</span><span style="color:#8892b0;font-size:.82rem;">Total Spots</span></div>
            <div class="stat-pill float-anim" style="animation-delay:.5s"><span style="font-family:'Syne',sans-serif;font-weight:800;color:#34d399;">99.9%</span><span style="color:#8892b0;font-size:.82rem;">Uptime</span></div>
            <div class="stat-pill float-anim" style="animation-delay:1s"><span style="font-family:'Syne',sans-serif;font-weight:800;color:#a78bfa;">3</span><span style="color:#8892b0;font-size:.82rem;">User Roles</span></div>
            <div class="stat-pill float-anim" style="animation-delay:1.5s"><span style="font-family:'Syne',sans-serif;font-weight:800;color:#fbbf24;">PDF</span><span style="color:#8892b0;font-size:.82rem;">Invoices</span></div>
        </div>
    </div>
</section>

<!-- ── Features ── -->
<section id="features" style="padding:80px 24px;max-width:1100px;margin:0 auto;">
    <div style="text-align:center;margin-bottom:56px;">
        <h2 style="font-family:'Syne',sans-serif;font-size:2.2rem;font-weight:800;margin:0 0 12px;" class="fade-up">Everything You Need</h2>
        <p style="color:#8892b0;max-width:480px;margin:0 auto;" class="fade-up">A complete toolkit for managing your parking facility from spot to invoice.</p>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px;">

        <?php
        $features = [
            ['🅿️', '#4f8ef7', 'Spot Management', 'Color-coded real-time grid showing free, occupied, reserved, and VIP spots across all levels.'],
            ['📋', '#a78bfa', 'Subscriptions', 'Monthly, quarterly, and annual plans with auto-calculated pricing and expiry countdown badges.'],
            ['💳', '#34d399', 'Payment Tracking', 'Record cash, card, and transfer payments. Auto-generate invoices in INV-YYYY-NNNN format.'],
            ['📈', '#fbbf24', 'Reports & Analytics', 'Monthly revenue charts, occupancy rates per level, top subscribers — all exportable to CSV.'],
            ['🔐', '#f87171', 'Secure & Role-Based', 'bcrypt passwords, CSRF tokens, session auth with rate limiting and role-based page access.'],
            ['⚙️', '#22d3ee', 'Automation', 'Cron jobs auto-expire subscriptions, free spots, and send 7-day email reminders via PHPMailer.'],
        ];
        foreach ($features as $i => [$icon, $color, $title, $desc]):
        ?>
        <div class="feature-card fade-up" style="transition-delay:<?= $i * 80 ?>ms;">
            <div class="feature-icon" style="background:<?= $color ?>22;color:<?= $color ?>;"><?= $icon ?></div>
            <h3 style="font-family:'Syne',sans-serif;font-weight:700;font-size:1.05rem;margin:0 0 8px;color:#e8eaf2;"><?= $title ?></h3>
            <p style="color:#8892b0;font-size:.875rem;line-height:1.6;margin:0;"><?= $desc ?></p>
        </div>
        <?php endforeach; ?>
    </div>
</section>

<!-- ── Roles ── -->
<section id="roles" style="padding:80px 24px;max-width:1100px;margin:0 auto;">
    <div style="text-align:center;margin-bottom:56px;">
        <h2 style="font-family:'Syne',sans-serif;font-size:2.2rem;font-weight:800;margin:0 0 12px;" class="fade-up">Three Distinct Roles</h2>
        <p style="color:#8892b0;" class="fade-up">Each role sees exactly what they need — nothing more.</p>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:20px;">
        <div class="role-card fade-up">
            <div style="font-size:2rem;margin-bottom:14px;">👑</div>
            <h3 style="font-family:'Syne',sans-serif;font-weight:700;color:#4f8ef7;margin:0 0 10px;">Admin</h3>
            <ul style="color:#8892b0;font-size:.875rem;line-height:2;padding-left:18px;margin:0;">
                <li>Full system access & user management</li>
                <li>Revenue reports & CSV exports</li>
                <li>Pricing configuration</li>
                <li>Cancel subscriptions & manage users</li>
                <li>View all activity logs</li>
            </ul>
        </div>
        <div class="role-card fade-up" style="transition-delay:100ms;">
            <div style="font-size:2rem;margin-bottom:14px;">🛂</div>
            <h3 style="font-family:'Syne',sans-serif;font-weight:700;color:#34d399;margin:0 0 10px;">Agent</h3>
            <ul style="color:#8892b0;font-size:.875rem;line-height:2;padding-left:18px;margin:0;">
                <li>Manage spots — assign & free</li>
                <li>Create subscribers & subscriptions</li>
                <li>Record & track payments</li>
                <li>Register hourly sessions</li>
                <li>Download PDF invoices</li>
            </ul>
        </div>
        <div class="role-card fade-up" style="transition-delay:200ms;">
            <div style="font-size:2rem;margin-bottom:14px;">🚗</div>
            <h3 style="font-family:'Syne',sans-serif;font-weight:700;color:#a78bfa;margin:0 0 10px;">Subscriber</h3>
            <ul style="color:#8892b0;font-size:.875rem;line-height:2;padding-left:18px;margin:0;">
                <li>Personal portal with spot info</li>
                <li>View subscription status & dates</li>
                <li>Download own invoices (PDF)</li>
                <li>Edit profile & vehicle plate</li>
                <li>Request subscription renewal</li>
            </ul>
        </div>
    </div>
</section>

<!-- ── CTA ── -->
<section style="padding:80px 24px;text-align:center;">
    <div style="max-width:560px;margin:0 auto;">
        <h2 style="font-family:'Syne',sans-serif;font-size:2rem;font-weight:800;margin:0 0 16px;" class="fade-up">Ready to Get Started?</h2>
        <p style="color:#8892b0;margin:0 0 32px;" class="fade-up">Sign in with the default admin account or register as a subscriber.</p>
        <div style="display:flex;gap:14px;justify-content:center;flex-wrap:wrap;" class="fade-up">
            <a href="/parking-app/login.php" class="btn btn-primary btn-lg glow-btn">Sign In Now</a>
            <a href="/parking-app/register.php" class="btn btn-secondary btn-lg">Register Free</a>
        </div>
        <p style="color:#5a6480;font-size:.78rem;margin-top:20px;">Default: admin@parking.com / password</p>
    </div>
</section>

<!-- ── Footer ── -->
<footer style="border-top:1px solid #2a3555;padding:32px 24px;text-align:center;color:#5a6480;font-size:.82rem;">
    <div style="margin-bottom:8px;">
        <span style="font-family:'Syne',sans-serif;font-weight:700;color:#8892b0;">ParkEase</span>
        &nbsp;·&nbsp; <?= date('Y') ?> &nbsp;·&nbsp; Built with PHP 8.1 + MySQL + Tailwind CSS
    </div>
    <div>123 Avenue Hassan II, Casablanca &nbsp;·&nbsp; contact@parkease.ma</div>
</footer>

<script>
// Sticky nav background on scroll
window.addEventListener('scroll', () => {
    document.getElementById('navbar').classList.toggle('scrolled', window.scrollY > 40);
});

// IntersectionObserver for scroll animations
const observer = new IntersectionObserver((entries) => {
    entries.forEach(el => { if (el.isIntersecting) el.target.classList.add('visible'); });
}, { threshold: 0.1 });

document.querySelectorAll('.fade-up, .feature-card').forEach(el => observer.observe(el));
</script>
</body>
</html>
