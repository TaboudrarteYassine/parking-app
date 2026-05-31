<?php
/**
 * includes/header.php
 * HTML <head> with CDN links, Google Fonts, global layout shell.
 * $pageTitle must be set before including this file.
 */

declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$pageTitle = $pageTitle ?? 'ParkEase';
$flash     = getFlash();
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="ParkEase — Modern Parking Management System for smart spot tracking, subscriptions, and billing.">
    <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?> | ParkEase</title>

    <!-- Google Fonts: Syne + DM Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Syne:wght@400;600;700;800&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">

    <!-- Tailwind CSS CDN -->
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        display: ['Syne', 'sans-serif'],
                        body:    ['DM Sans', 'sans-serif'],
                    },
                    colors: {
                        dark:    { DEFAULT: '#0a0e1a', 800: '#0f1525', 700: '#151d35' },
                        surface: { DEFAULT: '#1a2340', 2: '#1f2a4a' },
                        border:  { DEFAULT: '#2a3555', 2: '#334066' },
                        txt:     { DEFAULT: '#e8eaf2', muted: '#8892b0', dim: '#5a6480' },
                        accent:  '#4f8ef7',
                        ok:      '#34d399',
                        danger:  '#f87171',
                        warn:    '#fbbf24',
                    },
                }
            }
        }
    </script>

    <!-- Chart.js CDN -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>

    <!-- Custom styles -->
    <link rel="stylesheet" href="/parking-app/assets/style.css">

    <!-- CSRF token for JS fetch() calls -->
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
</head>
<body class="font-body bg-dark text-txt antialiased">

<?php if ($flash): ?>
<div id="flash-msg" class="flash flash-<?= htmlspecialchars($flash['type'], ENT_QUOTES, 'UTF-8') ?>">
    <?= htmlspecialchars($flash['message'], ENT_QUOTES, 'UTF-8') ?>
    <button onclick="this.parentElement.remove()" class="ml-4 opacity-60 hover:opacity-100 text-lg leading-none">&times;</button>
</div>
<script>
    setTimeout(() => {
        const el = document.getElementById('flash-msg');
        if (el) el.classList.add('flash-hide');
        setTimeout(() => el && el.remove(), 400);
    }, 4000);
</script>
<?php endif; ?>
