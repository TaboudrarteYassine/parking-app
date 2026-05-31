<?php
/**
 * includes/sidebar.php
 * Role-aware navigation sidebar.
 * Requires session to be started and user data in $_SESSION.
 */

declare(strict_types=1);

$currentPage = basename($_SERVER['PHP_SELF']);
$userRole    = $_SESSION['user_role'] ?? 'guest';
$userName    = $_SESSION['user_name'] ?? 'User';

// Expiring subscriptions badge count
$expiringCount = 0;
try {
    $db   = getDB();
    $stmt = $db->prepare(
        "SELECT COUNT(*) FROM subscriptions
         WHERE status = 'active'
         AND end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)"
    );
    $stmt->execute();
    $expiringCount = (int) $stmt->fetchColumn();
} catch (PDOException) {}

function navItem(string $href, string $icon, string $label, string $current, ?int $badge = null): string {
    $base     = basename($href);
    $isActive = ($base === $current);
    $activeClass = $isActive
        ? 'nav-item nav-item-active'
        : 'nav-item';

    $badgeHtml = '';
    if ($badge !== null && $badge > 0) {
        $badgeHtml = '<span class="ml-auto badge badge-danger text-xs">' . $badge . '</span>';
    }

    return <<<HTML
        <a href="{$href}" class="{$activeClass}">
            <span class="nav-icon">{$icon}</span>
            <span class="nav-label">{$label}</span>
            {$badgeHtml}
        </a>
    HTML;
}

$avatarInitial = strtoupper(mb_substr($userName, 0, 1));
?>

<!-- Mobile hamburger -->
<button id="sidebar-toggle" class="fixed top-4 left-4 z-50 lg:hidden btn btn-primary p-2 rounded-lg">
    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
    </svg>
</button>

<!-- Overlay for mobile -->
<div id="sidebar-overlay" class="fixed inset-0 bg-black/50 z-30 hidden lg:hidden"></div>

<!-- Sidebar -->
<aside id="sidebar" class="sidebar">
    <!-- Logo -->
    <div class="sidebar-logo">
        <div class="sidebar-logo-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="3" width="18" height="18" rx="3"/>
                <path d="M8 12h4a2 2 0 000-4H8v8"/>
            </svg>
        </div>
        <div>
            <div class="text-txt font-display font-bold text-lg leading-tight">ParkEase</div>
            <div class="text-txt-dim text-xs"><?= htmlspecialchars(getSetting('parking_name', 'Parking'), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
    </div>

    <!-- Navigation -->
    <nav class="sidebar-nav">

        <?php if (in_array($userRole, ['admin', 'agent'])): ?>
        <div class="nav-section-label">Main</div>
        <?= navItem('/parking-app/dashboard.php', '📊', 'Dashboard', $currentPage) ?>
        <?= navItem('/parking-app/spots.php', '🅿️', 'Parking Spots', $currentPage) ?>

        <div class="nav-section-label">Management</div>
        <?= navItem('/parking-app/subscribers.php', '👥', 'Subscribers', $currentPage) ?>
        <?= navItem('/parking-app/subscriptions.php', '📋', 'Subscriptions', $currentPage, $expiringCount ?: null) ?>
        <?= navItem('/parking-app/payments.php', '💳', 'Payments', $currentPage) ?>
        <?= navItem('/parking-app/sessions.php', '🕐', 'Hourly Sessions', $currentPage) ?>
        <?php endif; ?>

        <?php if ($userRole === 'admin'): ?>
        <div class="nav-section-label">Admin</div>
        <?= navItem('/parking-app/reports.php', '📈', 'Reports', $currentPage) ?>
        <?= navItem('/parking-app/users.php', '🔐', 'Users', $currentPage) ?>
        <?= navItem('/parking-app/settings.php', '⚙️', 'Settings', $currentPage) ?>
        <?php endif; ?>

        <?php if ($userRole === 'subscriber'): ?>
        <div class="nav-section-label">My Account</div>
        <a href="/parking-app/portal.php#tab-dash" class="nav-item <?= $currentPage==='portal.php' ? 'nav-item-active' : '' ?>" onclick="if(typeof switchTab==='function'){ switchTab('tab-dash'); return false; }">
            <span class="nav-icon">📊</span><span class="nav-label">Dashboard</span>
        </a>
        <a href="/parking-app/portal.php#tab-reserve" class="nav-item" onclick="if(typeof switchTab==='function'){ switchTab('tab-reserve'); return false; }">
            <span class="nav-icon">🅿️</span><span class="nav-label">Reserve a Spot</span>
        </a>
        <a href="/parking-app/portal.php#tab-vehicles" class="nav-item" onclick="if(typeof switchTab==='function'){ switchTab('tab-vehicles'); return false; }">
            <span class="nav-icon">🚗</span><span class="nav-label">My Vehicles</span>
        </a>
        <a href="/parking-app/portal.php#tab-payments" class="nav-item" onclick="if(typeof switchTab==='function'){ switchTab('tab-payments'); return false; }">
            <span class="nav-icon">💳</span><span class="nav-label">Payments</span>
        </a>
        <a href="/parking-app/portal.php#tab-profile" class="nav-item" onclick="if(typeof switchTab==='function'){ switchTab('tab-profile'); return false; }">
            <span class="nav-icon">⚙️</span><span class="nav-label">Profile & Security</span>
        </a>
        <?php endif; ?>

    </nav>

    <!-- User info at bottom -->
    <div class="sidebar-footer">
        <div class="sidebar-user">
            <div class="user-avatar"><?= htmlspecialchars($avatarInitial, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="user-info">
                <div class="user-name"><?= htmlspecialchars($userName, ENT_QUOTES, 'UTF-8') ?></div>
                <div class="user-role badge badge-blue"><?= htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
        </div>
        <a href="/parking-app/logout.php" class="nav-item nav-item-logout mt-2">
            <span class="nav-icon">🚪</span>
            <span class="nav-label">Logout</span>
        </a>
    </div>
</aside>

<script>
// Sidebar toggle for mobile
(function() {
    const toggle  = document.getElementById('sidebar-toggle');
    const sidebar = document.getElementById('sidebar');
    const overlay = document.getElementById('sidebar-overlay');

    function open() {
        sidebar.classList.add('sidebar-open');
        overlay.classList.remove('hidden');
    }
    function close() {
        sidebar.classList.remove('sidebar-open');
        overlay.classList.add('hidden');
    }

    toggle?.addEventListener('click', open);
    overlay?.addEventListener('click', close);
})();
</script>
