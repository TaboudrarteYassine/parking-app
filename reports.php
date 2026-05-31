<?php
/**
 * reports.php — Admin only
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin');

$db = getDB();

// Monthly revenue table data (last 12 months)
$revenueTable = [];
for ($i = 0; $i < 12; $i++) {
    $ts  = strtotime("-{$i} months");
    $ym  = date('Y-m', $ts);
    $lbl = date('F Y', $ts);

    $st = $db->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN status='paid' THEN amount END), 0) AS paid,
            COALESCE(SUM(CASE WHEN status='pending' THEN amount END), 0) AS pending,
            COUNT(*) as cnt
         FROM payments WHERE DATE_FORMAT(created_at, '%Y-%m') = :ym"
    );
    $st->execute([':ym' => $ym]);
    $res = $st->fetch();

    $revenueTable[] = [
        'month'   => $lbl,
        'ym'      => $ym,
        'paid'    => (float)$res['paid'],
        'pending' => (float)$res['pending'],
        'count'   => (int)$res['cnt']
    ];
}

// Occupancy rate per level (chart data)
$levelsStmt = $db->query(
    "SELECT l.name, COUNT(s.id) AS total, SUM(CASE WHEN s.status != 'free' THEN 1 ELSE 0 END) AS occupied
     FROM levels l
     LEFT JOIN spots s ON s.level_id = l.id
     GROUP BY l.id"
);
$occData = [];
foreach ($levelsStmt->fetchAll() as $row) {
    $total = (int)$row['total'];
    $occ   = (int)$row['occupied'];
    $pct   = $total > 0 ? round(($occ / $total) * 100) : 0;
    $occData[] = ['label' => $row['name'], 'value' => $pct];
}

// Top 5 subscribers
$topSubs = $db->query(
    "SELECT s.full_name, s.vehicle_plate, SUM(p.amount) AS total_paid
     FROM subscribers s
     JOIN subscriptions sub ON sub.subscriber_id = s.id
     JOIN payments p ON p.subscription_id = sub.id
     WHERE p.status = 'paid'
     GROUP BY s.id
     ORDER BY total_paid DESC
     LIMIT 5"
)->fetchAll();

$pageTitle = 'Reports';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">Reports & Analytics</div>
        <div>
            <!-- Form to trigger CSV export for a specific month -->
            <form action="/parking-app/exports/report_csv.php" method="GET" style="display:flex;gap:10px;align-items:center;">
                <input type="month" name="month" class="form-control" style="width:180px;" value="<?= date('Y-m') ?>" required>
                <button type="submit" class="btn btn-primary">⬇️ Export CSV</button>
            </form>
        </div>
    </div>

    <div class="page-content">

        <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;margin-bottom:24px;">
            <!-- Occupancy Chart -->
            <div class="card">
                <div class="card-header"><div class="card-title">Occupancy Rate by Level</div></div>
                <div class="card-body">
                    <div class="chart-container" style="height:240px;">
                        <canvas id="occChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Top Subscribers -->
            <div class="card">
                <div class="card-header"><div class="card-title">Top 5 Subscribers (Revenue)</div></div>
                <div class="card-body" style="padding:0;">
                    <?php if (empty($topSubs)): ?>
                        <div class="empty-state"><div class="empty-text">No data yet</div></div>
                    <?php else: ?>
                    <table>
                        <thead>
                            <tr>
                                <th>Subscriber</th>
                                <th>Plate</th>
                                <th style="text-align:right;">Total Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topSubs as $i => $ts): ?>
                            <tr>
                                <td>
                                    <span style="display:inline-block;width:24px;height:24px;background:var(--surface-2);border-radius:50%;text-align:center;line-height:24px;font-size:.75rem;margin-right:8px;color:var(--txt-muted);">#<?= $i+1 ?></span>
                                    <strong style="color:var(--txt);"><?= htmlspecialchars($ts['full_name']) ?></strong>
                                </td>
                                <td><code style="background:var(--surface-2);padding:2px 6px;border-radius:4px;font-size:.8rem;"><?= htmlspecialchars($ts['vehicle_plate']) ?></code></td>
                                <td style="text-align:right;color:var(--green);font-weight:700;"><?= number_format((float)$ts['total_paid'], 2) ?> MAD</td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Monthly Revenue Table -->
        <div class="card">
            <div class="card-header"><div class="card-title">Monthly Revenue Breakdown (Last 12 Months)</div></div>
            <div class="card-body" style="padding:0;">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Month</th>
                                <th>Transactions</th>
                                <th>Paid Revenue</th>
                                <th>Pending Revenue</th>
                                <th style="text-align:right;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($revenueTable as $rt): ?>
                            <tr>
                                <td style="font-weight:600;"><?= $rt['month'] ?></td>
                                <td><?= $rt['count'] ?></td>
                                <td style="color:var(--green);font-weight:700;"><?= number_format($rt['paid'], 2) ?> MAD</td>
                                <td style="color:var(--amber);"><?= number_format($rt['pending'], 2) ?> MAD</td>
                                <td style="text-align:right;">
                                    <a href="/parking-app/exports/report_csv.php?month=<?= $rt['ym'] ?>" class="btn btn-secondary btn-sm" title="Export this month">⬇️ CSV</a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    </div>
</div>
</div>

<script>
const occLabels = <?= json_encode(array_column($occData, 'label')) ?>;
const occValues = <?= json_encode(array_column($occData, 'value')) ?>;

new Chart(document.getElementById('occChart'), {
    type: 'bar',
    data: {
        labels: occLabels,
        datasets: [{
            label: 'Occupancy %',
            data: occValues,
            backgroundColor: 'rgba(52,211,153,0.3)',
            borderColor: '#34d399',
            borderWidth: 2,
            borderRadius: 6,
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: {
            x: { ticks: { color: '#8892b0', font: { family: 'DM Sans', size: 12 } }, grid: { display: false } },
            y: { max: 100, ticks: { color: '#8892b0', font: { family: 'DM Sans', size: 11 }, callback: v => v + '%' }, grid: { color: '#2a3555', borderDash: [4, 4] } }
        }
    }
});
</script>
</body>
</html>
