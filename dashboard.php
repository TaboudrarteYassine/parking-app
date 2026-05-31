<?php
/**
 * dashboard.php — Admin + Agent
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin', 'agent');

$db = getDB();

// ── Stats ──
$totalSpots = (int)$db->query('SELECT COUNT(*) FROM spots')->fetchColumn();

$occupiedStmt = $db->query("SELECT COUNT(*) FROM spots WHERE status != 'free'");
$occupied = (int)$occupiedStmt->fetchColumn();
$occupiedPct = $totalSpots ? round(($occupied / $totalSpots) * 100) : 0;

$revenueStmt = $db->prepare(
    "SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND DATE_FORMAT(paid_at,'%Y-%m')=:m"
);
$revenueStmt->execute([':m' => date('Y-m')]);
$revMonth = (float)$revenueStmt->fetchColumn();

$activeSubs = (int)$db->query("SELECT COUNT(*) FROM subscriptions WHERE status='active'")->fetchColumn();

// ── Monthly revenue last 6 months ──
$chartData = [];
for ($i = 5; $i >= 0; $i--) {
    $ts  = strtotime("-{$i} months");
    $ym  = date('Y-m', $ts);
    $lbl = date('M Y', $ts);
    $st  = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='paid' AND DATE_FORMAT(paid_at,'%Y-%m')=:m");
    $st->execute([':m' => $ym]);
    $chartData[] = ['label' => $lbl, 'value' => (float)$st->fetchColumn()];
}

// ── Expiring within 7 days ──
$expiringStmt = $db->prepare(
    "SELECT sub.*, s.full_name, s.email, s.vehicle_plate, sp.code AS spot_code,
            DATEDIFF(sub.end_date, CURDATE()) AS days_remaining
     FROM subscriptions sub
     JOIN subscribers s ON s.id = sub.subscriber_id
     JOIN spots sp      ON sp.id = sub.spot_id
     WHERE sub.status='active'
     AND sub.end_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
     ORDER BY sub.end_date ASC LIMIT 10"
);
$expiringStmt->execute();
$expiring = $expiringStmt->fetchAll();

// ── Recent activity ──
$actStmt = $db->prepare(
    "SELECT al.*, u.name AS user_name
     FROM activity_log al
     LEFT JOIN users u ON u.id = al.user_id
     ORDER BY al.created_at DESC LIMIT 10"
);
$actStmt->execute();
$activities = $actStmt->fetchAll();

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <!-- Topbar -->
    <div class="topbar">
        <div class="topbar-title">Dashboard</div>
        <div class="topbar-date"><?= date('l, d F Y') ?></div>
    </div>

    <div class="page-content">

        <!-- Stat Cards -->
        <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:18px;margin-bottom:28px;">
            <div class="stat-card accent">
                <div class="stat-icon">🅿️</div>
                <div class="stat-label">Total Spots</div>
                <div class="stat-value"><?= $totalSpots ?></div>
                <div class="stat-sub">Across 3 levels</div>
            </div>
            <div class="stat-card <?= $occupiedPct > 80 ? 'red' : ($occupiedPct > 50 ? 'amber' : 'green') ?>">
                <div class="stat-icon">📊</div>
                <div class="stat-label">Occupancy Rate</div>
                <div class="stat-value"><?= $occupiedPct ?>%</div>
                <div class="stat-sub"><?= $occupied ?> of <?= $totalSpots ?> spots in use</div>
            </div>
            <div class="stat-card green">
                <div class="stat-icon">💰</div>
                <div class="stat-label">Revenue This Month</div>
                <div class="stat-value" style="font-size:1.4rem;"><?= formatCurrency($revMonth) ?></div>
                <div class="stat-sub"><?= date('F Y') ?></div>
            </div>
            <div class="stat-card amber">
                <div class="stat-icon">📋</div>
                <div class="stat-label">Active Subscriptions</div>
                <div class="stat-value"><?= $activeSubs ?></div>
                <div class="stat-sub"><?= count($expiring) ?> expiring this week</div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:28px;">

            <!-- Revenue Chart -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Monthly Revenue</div>
                    <span class="badge badge-blue">Last 6 months</span>
                </div>
                <div class="card-body">
                    <div class="chart-container" style="height:220px;">
                        <canvas id="revenueChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Expiring Subscriptions -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">⚠️ Expiring Soon</div>
                    <a href="/parking-app/subscriptions.php" class="btn btn-secondary btn-sm">View All</a>
                </div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($expiring)): ?>
                        <div class="empty-state"><div class="empty-icon">✅</div><div class="empty-text">No subscriptions expiring this week</div></div>
                    <?php else: ?>
                    <table>
                        <tbody>
                        <?php foreach ($expiring as $ex): ?>
                        <tr>
                            <td>
                                <div style="font-weight:600;font-size:.85rem;"><?= htmlspecialchars($ex['full_name']) ?></div>
                                <div style="color:var(--txt-dim);font-size:.75rem;">Spot <?= htmlspecialchars($ex['spot_code']) ?></div>
                            </td>
                            <td>
                                <?php $d = (int)$ex['days_remaining']; ?>
                                <span class="badge <?= $d <= 0 ? 'badge-red' : ($d <= 3 ? 'badge-red' : 'badge-amber') ?>">
                                    <?= $d <= 0 ? 'Today' : $d . 'd left' ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;">

            <!-- Recent Activity -->
            <div class="card">
                <div class="card-header">
                    <div class="card-title">Recent Activity</div>
                </div>
                <div class="card-body">
                    <?php if (empty($activities)): ?>
                        <div class="empty-state"><div class="empty-text">No activity yet</div></div>
                    <?php else: ?>
                    <?php foreach ($activities as $act): ?>
                    <div class="activity-item">
                        <div class="activity-dot"></div>
                        <div class="activity-text">
                            <span style="color:var(--txt);font-weight:500;"><?= htmlspecialchars($act['user_name'] ?? 'System') ?></span>
                            &nbsp;<?= htmlspecialchars($act['action']) ?> on <span style="color:var(--accent);"><?= htmlspecialchars($act['target_table']) ?></span>
                            <?php if ($act['details']): ?>
                            <br><span style="font-size:.75rem;"><?= htmlspecialchars($act['details']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="activity-time"><?= date('d/m H:i', strtotime($act['created_at'])) ?></div>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="card">
                <div class="card-header"><div class="card-title">Quick Actions</div></div>
                <div class="card-body" style="display:flex;flex-direction:column;gap:10px;">
                    <a href="/parking-app/subscribers.php" class="btn btn-primary" style="justify-content:center;">
                        👥 New Subscriber
                    </a>
                    <a href="/parking-app/subscriptions.php" class="btn btn-secondary" style="justify-content:center;">
                        📋 New Subscription
                    </a>
                    <a href="/parking-app/payments.php" class="btn btn-secondary" style="justify-content:center;">
                        💳 Record Payment
                    </a>
                    <a href="/parking-app/sessions.php" class="btn btn-secondary" style="justify-content:center;">
                        🕐 New Session
                    </a>
                    <a href="/parking-app/spots.php" class="btn btn-secondary" style="justify-content:center;">
                        🅿️ View Spots
                    </a>
                    <?php if ($_SESSION['user_role'] === 'admin'): ?>
                    <a href="/parking-app/reports.php" class="btn btn-secondary" style="justify-content:center;">
                        📈 View Reports
                    </a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    </div><!-- /page-content -->
</div><!-- /main-content -->
</div><!-- /app-layout -->

<script>
const labels = <?= json_encode(array_column($chartData, 'label')) ?>;
const values = <?= json_encode(array_column($chartData, 'value')) ?>;

new Chart(document.getElementById('revenueChart'), {
    type: 'bar',
    data: {
        labels,
        datasets: [{
            label: 'Revenue (MAD)',
            data: values,
            backgroundColor: 'rgba(79,142,247,0.3)',
            borderColor: '#4f8ef7',
            borderWidth: 2,
            borderRadius: 6,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: '#8892b0', font: { family: 'DM Sans', size: 11 } }, grid: { color: '#2a3555' } },
            y: { ticks: { color: '#8892b0', font: { family: 'DM Sans', size: 11 }, callback: v => v.toLocaleString() + ' MAD' }, grid: { color: '#2a3555' } }
        }
    }
});
</script>
</body>
</html>
