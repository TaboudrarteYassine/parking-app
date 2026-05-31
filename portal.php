<?php
/**
 * portal.php — Subscriber personal space with full self-service
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('subscriber');

$db = getDB();
$uid = $_SESSION['user_id'];

// Get subscriber info
$stmt = $db->prepare('SELECT * FROM subscribers WHERE user_id = :uid LIMIT 1');
$stmt->execute([':uid' => $uid]);
$sub = $stmt->fetch();

if (!$sub) {
    die('Subscriber profile not found. Please contact administration.');
}

$subId = $sub['id'];

// Active subscription
$actStmt = $db->prepare(
    "SELECT sub.*, sp.code AS spot_code, l.name AS level_name,
            DATEDIFF(sub.end_date, CURDATE()) AS days_left
     FROM subscriptions sub
     JOIN spots sp ON sp.id = sub.spot_id
     JOIN levels l ON l.id = sp.level_id
     WHERE sub.subscriber_id = :sid AND sub.status = 'active'
     ORDER BY sub.end_date DESC LIMIT 1"
);
$actStmt->execute([':sid' => $subId]);
$activeSub = $actStmt->fetch();

// Pending pre-booked subscription
$pendStmt = $db->prepare(
    "SELECT sub.*, sp.code AS spot_code, l.name AS level_name
     FROM subscriptions sub
     JOIN spots sp ON sp.id = sub.spot_id
     JOIN levels l ON l.id = sp.level_id
     WHERE sub.subscriber_id = :sid AND sub.status = 'pending'
     ORDER BY sub.start_date ASC LIMIT 1"
);
$pendStmt->execute([':sid' => $subId]);
$pendingSub = $pendStmt->fetch();

// All payments
$payStmt = $db->prepare(
    "SELECT p.*, sub.type AS sub_type
     FROM payments p
     JOIN subscriptions sub ON sub.id = p.subscription_id
     WHERE sub.subscriber_id = :sid
     ORDER BY p.created_at DESC"
);
$payStmt->execute([':sid' => $subId]);
$payments = $payStmt->fetchAll();

// Get subscriber vehicle plates for session lookup
$vehStmt = $db->prepare("SELECT plate_number FROM client_vehicles WHERE subscriber_id = :sid");
$vehStmt->execute([':sid' => $subId]);
$vehiclePlates = $vehStmt->fetchAll(PDO::FETCH_COLUMN);
if ($sub['vehicle_plate'] && !in_array($sub['vehicle_plate'], $vehiclePlates)) {
    $vehiclePlates[] = $sub['vehicle_plate'];
}

// Hourly sessions for this subscriber's vehicles
$sessions = [];
if (!empty($vehiclePlates)) {
    $placeholders = implode(',', array_fill(0, count($vehiclePlates), '?'));
    $sesStmt = $db->prepare(
        "SELECT ses.*, sp.code AS spot_code, l.name AS level_name
         FROM sessions ses
         JOIN spots sp ON sp.id = ses.spot_id
         JOIN levels l ON l.id = sp.level_id
         WHERE ses.vehicle_plate IN ($placeholders)
         ORDER BY ses.entry_time DESC LIMIT 20"
    );
    $sesStmt->execute($vehiclePlates);
    $sessions = $sesStmt->fetchAll();
}

// Activity log for this user
$actStmt = $db->prepare(
    "SELECT action, details, created_at FROM activity_log WHERE user_id = :uid ORDER BY created_at DESC LIMIT 20"
);
$actStmt->execute([':uid' => $uid]);
$activities = $actStmt->fetchAll();

// Past subscriptions (expired / cancelled)
$pastStmt = $db->prepare(
    "SELECT sub.*, sp.code AS spot_code, l.name AS level_name
     FROM subscriptions sub
     JOIN spots sp ON sp.id = sub.spot_id
     JOIN levels l ON l.id = sp.level_id
     WHERE sub.subscriber_id = :sid AND sub.status IN ('expired', 'cancelled')
     ORDER BY sub.end_date DESC LIMIT 20"
);
$pastStmt->execute([':sid' => $subId]);
$pastSubs = $pastStmt->fetchAll();

// Spots for reservation — grouped by level with status
$levels = $db->query("SELECT id, name, capacity FROM levels ORDER BY id")->fetchAll();
$spotsByLevel = [];
foreach ($levels as $lv) {
    $st = $db->prepare(
        "SELECT id, code, type, status FROM spots WHERE level_id = :lid ORDER BY code"
    );
    $st->execute([':lid' => $lv['id']]);
    $spots = $st->fetchAll();
    $freeCount = count(array_filter($spots, fn($s) => $s['status'] === 'free'));
    $spotsByLevel[$lv['id']] = [
        'name'     => $lv['name'],
        'capacity' => (int)$lv['capacity'],
        'spots'    => $spots,
        'free'     => $freeCount,
    ];
}

// Pricing
$pricing = $db->query("SELECT subscription_type, price FROM pricing")->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'My Portal';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">My Portal</div>
    </div>

    <div class="page-content" style="max-width:1100px;margin:0 auto;">

        <div class="portal-welcome" style="margin-bottom:24px;">
            <h2 style="font-family:'Syne',sans-serif;font-size:1.6rem;font-weight:700;margin:0 0 4px;">Welcome back, <?= htmlspecialchars($sub['full_name']) ?>!</h2>
            <div style="margin-top:8px;">
                <?php if ($activeSub): ?>
                    <span class="badge badge-green">Active Subscription</span>
                    <?php if ($pendingSub): ?>
                    <span class="badge badge-gray" style="margin-left:6px;">📅 Pre-Booked from <?= $pendingSub['start_date'] ?></span>
                    <?php endif; ?>
                <?php elseif ($pendingSub): ?>
                    <span class="badge badge-gray">📅 Pre-Booked — Starts <?= $pendingSub['start_date'] ?></span>
                <?php else: ?>
                    <span class="badge badge-gray">No Active Subscription</span>
                <?php endif; ?>
            </div>
        </div>

        <!-- Tabs Navigation handled by Sidebar now -->

        <!-- ── TAB: DASHBOARD ── -->
        <div class="tab-pane active" id="tab-dash">
            <?php if ($activeSub): ?>
            <div class="card">
                <div class="card-header"><div class="card-title">My Parking Spot</div></div>
                <div class="card-body">
                    <div style="display:flex;align-items:center;gap:20px;margin-bottom:20px;">
                        <div style="width:80px;height:80px;border-radius:12px;background:var(--blue-dim);border:1px solid rgba(79,142,247,.3);display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-weight:800;font-size:1.5rem;color:var(--accent);">
                            <?= htmlspecialchars($activeSub['spot_code']) ?>
                        </div>
                        <div style="flex:1;">
                            <div style="font-weight:600;font-size:1.1rem;"><?= htmlspecialchars($activeSub['level_name']) ?></div>
                            <div style="color:var(--txt-muted);font-size:.85rem;margin-top:4px;">Type: <?= ucfirst($activeSub['type']) ?></div>
                        </div>
                        <div>
                            <button class="btn btn-primary" onclick="openRenewModal()">Renew Online</button>
                            <button class="btn btn-danger" onclick="cancelSubscription()">Cancel Sub</button>
                        </div>
                    </div>
                    <div style="background:var(--bg-800);border:1px solid var(--border);border-radius:8px;padding:16px;">
                        <div style="display:flex;justify-content:space-between;margin-bottom:8px;">
                            <span style="color:var(--txt-muted);font-size:.85rem;">Period</span>
                            <span style="font-size:.85rem;font-weight:600;"><?= $activeSub['start_date'] ?> → <?= $activeSub['end_date'] ?></span>
                        </div>
                        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
                            <span style="color:var(--txt-muted);font-size:.85rem;">Status</span>
                            <?php 
                                $d = (int)$activeSub['days_left'];
                                $badge = $d < 0 ? 'badge-red' : ($d <= 7 ? 'badge-red' : 'badge-green');
                            ?>
                            <span class="badge <?= $badge ?>"><?= $d < 0 ? 'Expired' : $d . ' days left' ?></span>
                        </div>
                        <?php 
                            $start = new DateTime($activeSub['start_date']);
                            $end   = new DateTime($activeSub['end_date']);
                            $today = new DateTime('today');
                            $total = max(1, (int)$start->diff($end)->days);
                            $elapsed = max(0, min($total, (int)$start->diff($today)->days));
                            $pct = round(($elapsed / $total) * 100);
                        ?>
                        <div style="display:flex;align-items:center;gap:10px;">
                            <div style="flex:1;height:6px;background:var(--border);border-radius:3px;overflow:hidden;">
                                <div style="width:<?= $pct ?>%;height:100%;background:<?= $pct > 90 ? 'var(--red)' : ($pct > 75 ? 'var(--warn)' : 'var(--accent)') ?>;border-radius:3px;transition:width .5s;"></div>
                            </div>
                            <span style="font-size:.75rem;color:var(--txt-dim);white-space:nowrap;"><?= $pct ?>% used</span>
                        </div>
                    </div>
                </div>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">🚗</div>
                <div class="empty-text">You do not have an active parking spot.</div>
                <button class="btn btn-primary" style="margin-top:14px;" onclick="switchTab('tab-reserve')">Reserve a Spot Now</button>
            </div>
            <?php endif; ?>

            <?php if ($pendingSub): ?>
            <div class="card" style="margin-top:20px;border:1px solid rgba(79,142,247,.3);">
                <div class="card-header" style="background:rgba(79,142,247,.06);">
                    <div class="card-title" style="display:flex;align-items:center;gap:8px;">
                        <span>📅</span> Pre-Booked Spot
                    </div>
                    <span class="badge badge-gray">Pending</span>
                </div>
                <div class="card-body">
                    <div style="display:flex;align-items:center;gap:20px;">
                        <div style="width:64px;height:64px;border-radius:12px;background:rgba(79,142,247,.1);border:1px solid rgba(79,142,247,.3);display:flex;align-items:center;justify-content:center;font-family:'Syne',sans-serif;font-weight:800;font-size:1.2rem;color:var(--accent);">
                            <?= htmlspecialchars($pendingSub['spot_code']) ?>
                        </div>
                        <div style="flex:1;">
                            <div style="font-weight:600;"><?= htmlspecialchars($pendingSub['level_name']) ?></div>
                            <div style="color:var(--txt-muted);font-size:.83rem;margin-top:4px;">
                                Starts: <strong style="color:var(--accent);"><?= $pendingSub['start_date'] ?></strong>
                                &nbsp;→&nbsp; Ends: <strong><?= $pendingSub['end_date'] ?></strong>
                            </div>
                            <div style="color:var(--txt-muted);font-size:.78rem;margin-top:2px;">Type: <?= ucfirst($pendingSub['type']) ?> · <?= number_format((float)$pendingSub['price'], 2) ?> MAD · Will activate automatically</div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($pastSubs)): ?>
            <div class="card" style="margin-top:20px;">
                <div class="card-header"><div class="card-title">Subscription History</div></div>
                <div class="card-body" style="padding:0;">
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>Spot</th><th>Level</th><th>Type</th><th>Period</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($pastSubs as $ps): ?>
                                <tr>
                                    <td><code style="background:var(--surface-2);padding:2px 6px;border-radius:4px;"><?= htmlspecialchars($ps['spot_code']) ?></code></td>
                                    <td style="font-size:.85rem;color:var(--txt-muted);"><?= htmlspecialchars($ps['level_name']) ?></td>
                                    <td><span class="badge badge-gray"><?= ucfirst($ps['type']) ?></span></td>
                                    <td style="font-size:.85rem;color:var(--txt-muted);"><?= $ps['start_date'] ?> → <?= $ps['end_date'] ?></td>
                                    <td><span class="badge <?= $ps['status']==='expired'?'badge-amber':'badge-red' ?>"><?= ucfirst($ps['status']) ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($sessions)): ?>
            <div class="card" style="margin-top:20px;">
                <div class="card-header"><div class="card-title">Hourly Parking Sessions</div></div>
                <div class="card-body" style="padding:0;">
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>Spot</th><th>Plate</th><th>Entry</th><th>Exit</th><th>Duration</th><th>Amount</th><th>Paid</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($sessions as $ses): ?>
                                <tr>
                                    <td><code style="background:var(--surface-2);padding:2px 6px;border-radius:4px;"><?= htmlspecialchars($ses['spot_code']) ?></code></td>
                                    <td><code style="background:var(--surface-2);padding:2px 6px;border-radius:4px;"><?= htmlspecialchars($ses['vehicle_plate']) ?></code></td>
                                    <td style="font-size:.85rem;color:var(--txt-muted);"><?= $ses['entry_time'] ?></td>
                                    <td style="font-size:.85rem;color:var(--txt-muted);"><?= $ses['exit_time'] ?: '—' ?></td>
                                    <td style="font-size:.85rem;"><?= $ses['duration_minutes'] ? $ses['duration_minutes'] . ' min' : '—' ?></td>
                                    <td style="font-weight:600;"><?= $ses['amount_charged'] ? number_format((float)$ses['amount_charged'],2).' MAD' : '—' ?></td>
                                    <td><span class="badge <?= $ses['paid'] ? 'badge-green' : 'badge-red' ?>"><?= $ses['paid'] ? 'Paid' : 'Unpaid' ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>

            <?php if (!empty($activities)): ?>
            <div class="card" style="margin-top:20px;">
                <div class="card-header"><div class="card-title">Recent Activity</div></div>
                <div class="card-body" style="padding:0;">
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>Action</th><th>Details</th><th>Date</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($activities as $act): ?>
                                <tr>
                                    <td><span class="badge badge-gray"><?= htmlspecialchars($act['action']) ?></span></td>
                                    <td style="font-size:.85rem;color:var(--txt-muted);"><?= htmlspecialchars($act['details'] ?? '—') ?></td>
                                    <td style="font-size:.82rem;color:var(--txt-dim);"><?= $act['created_at'] ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- ── TAB: RESERVATIONS ── -->
        <div class="tab-pane" id="tab-reserve">
            <div class="card">
                <div class="card-header"><div class="card-title">Reserve a New Spot</div></div>
                <div class="card-body">
                    <?php if ($pendingSub): ?>
                        <!-- Already has a pre-booking — show status, hide form -->
                        <div style="background:rgba(79,142,247,.07);border:1px solid rgba(79,142,247,.25);border-radius:12px;padding:20px 22px;display:flex;align-items:center;gap:16px;">
                            <span style="font-size:2rem;">📅</span>
                            <div style="flex:1;">
                                <div style="font-weight:700;font-size:1rem;margin-bottom:4px;">You already have a pre-booked spot</div>
                                <div style="color:var(--txt-muted);font-size:.85rem;">
                                    Spot <strong style="color:var(--accent);"><?= htmlspecialchars($pendingSub['spot_code']) ?></strong>
                                    · <?= htmlspecialchars($pendingSub['level_name']) ?>
                                    · <?= ucfirst($pendingSub['type']) ?>
                                </div>
                                <div style="color:var(--txt-muted);font-size:.82rem;margin-top:4px;">
                                    Starts <strong style="color:var(--accent);"><?= $pendingSub['start_date'] ?></strong>
                                    &nbsp;→&nbsp; Ends <strong><?= $pendingSub['end_date'] ?></strong>
                                    &nbsp;· Will activate automatically
                                </div>
                            </div>
                        </div>
                    <?php elseif ($activeSub): ?>
                        <div style="background:rgba(79,142,247,.08);border:1px solid rgba(79,142,247,.25);border-radius:10px;padding:14px 18px;margin-bottom:20px;display:flex;align-items:center;gap:14px;">
                            <span style="font-size:1.6rem;">📅</span>
                            <div>
                                <div style="font-weight:600;font-size:.95rem;margin-bottom:2px;">Pre-book your next spot</div>
                                <div style="color:var(--txt-muted);font-size:.83rem;">Your current subscription runs until <strong style="color:var(--accent);"><?= $activeSub['end_date'] ?></strong>. Your new subscription will automatically start the day after it ends.</div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <?php if ($pendingSub): /* hide form if already pre-booked */ ?>
                    <?php else: ?>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
                        <div>
                            <div class="form-group" style="margin-bottom:14px;">
                                <label class="form-label" style="margin-bottom:10px;">1. Choose a Free Spot</label>
                                <input type="hidden" id="checkout-spot" value="">
                                <div class="form-group" style="margin-bottom:10px;">
                                    <select id="level-select" class="form-control" onchange="showLevelSpots(this.value)">
                                        <option value="">-- Select a Level --</option>
                                        <?php foreach ($spotsByLevel as $lvId => $lvData): ?>
                                        <option value="lv-<?= $lvId ?>"><?= htmlspecialchars($lvData['name']) ?> (<?= $lvData['free'] ?>/<?= $lvData['capacity'] ?> free)</option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div id="spots-level-container">
                                    <div id="spots-placeholder" style="text-align:center;padding:20px;color:var(--txt-muted);font-size:.85rem;background:var(--surface-2);border:1px solid var(--border);border-radius:8px;">Select a level to see available spots</div>
                                    <?php foreach ($spotsByLevel as $lvId => $lvData): ?>
                                    <div id="spots-lv-<?= $lvId ?>" class="spots-level-wrapper" style="display:none;">
                                        <div class="spots-level-grid" style="display:flex;flex-wrap:wrap;gap:6px;">
                                            <?php foreach ($lvData['spots'] as $sp):
                                                $spotIcons = ['standard' => '🚗', 'handicap' => '♿', 'vip' => '⭐'];
                                                $isFree = $sp['status'] === 'free';
                                                $statusClass = 'spot-' . $sp['status'];
                                                $extraClass = $sp['type'] !== 'standard' ? ' spot-' . $sp['type'] : '';
                                                $onclick = $isFree ? "selectSpot(this, {$sp['id']})" : '';
                                                $cursor = $isFree ? 'pointer' : 'default';
                                            ?>
                                            <div class="spot-cell <?= $statusClass ?> <?= $extraClass ?> <?= $isFree ? 'spot-selectable' : '' ?>" data-spot-id="<?= $sp['id'] ?>" data-spot-code="<?= htmlspecialchars($sp['code']) ?>" onclick="<?= $onclick ?>" title="Spot <?= htmlspecialchars($sp['code']) ?> — <?= $sp['status'] ?>" style="cursor:<?= $cursor ?>;opacity:<?= $isFree ? 1 : 0.55 ?>;">
                                                <span class="spot-icon"><?= $spotIcons[$sp['type']] ?? '🚗' ?></span>
                                                <span class="spot-code"><?= htmlspecialchars($sp['code']) ?></span>
                                            </div>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <div style="display:flex;gap:12px;margin-top:8px;flex-wrap:wrap;">
                                    <div style="display:flex;align-items:center;gap:4px;font-size:.7rem;color:var(--txt-muted);">
                                        <div style="width:10px;height:10px;border-radius:2px;background:var(--green-dim);border:1px solid rgba(52,211,153,.4);"></div> Free
                                    </div>
                                    <div style="display:flex;align-items:center;gap:4px;font-size:.7rem;color:var(--txt-muted);">
                                        <div style="width:10px;height:10px;border-radius:2px;background:var(--amber-dim);border:1px solid rgba(251,191,36,.4);"></div> Reserved
                                    </div>
                                    <div style="display:flex;align-items:center;gap:4px;font-size:.7rem;color:var(--txt-muted);">
                                        <div style="width:10px;height:10px;border-radius:2px;background:var(--red-dim);border:1px solid rgba(248,113,113,.4);"></div> Occupied
                                    </div>
                                    <div style="display:flex;align-items:center;gap:4px;font-size:.7rem;color:var(--txt-muted);">
                                        <div style="width:10px;height:10px;border-radius:2px;background:var(--blue-dim);border:1px solid rgba(79,142,247,.4);"></div> Handicap / VIP
                                    </div>
                                </div>
                                <div style="font-size:.75rem;margin-top:6px;color:var(--txt-dim);">Selected: <strong id="selected-spot-label">None</strong></div>
                            </div>
                            <div class="form-group" style="margin-bottom:14px;">
                                <label class="form-label">2. Select Your Vehicle</label>
                                <select id="checkout-vehicle" class="form-control">
                                    <option value="">-- Select Vehicle --</option>
                                    <!-- populated via JS -->
                                </select>
                                <div style="font-size:.75rem;margin-top:6px;color:var(--txt-muted);">If empty, add one in the Vehicles tab.</div>
                            </div>
                            <div class="form-group">
                                <label class="form-label">3. Select Duration</label>
                                <select id="checkout-type" class="form-control" onchange="updateCheckoutPrice()">
                                    <option value="monthly">Monthly (<?= $pricing['monthly'] ?> MAD)</option>
                                    <option value="quarterly">Quarterly (<?= $pricing['quarterly'] ?> MAD)</option>
                                    <option value="annual">Annual (<?= $pricing['annual'] ?> MAD)</option>
                                </select>
                            </div>
                        </div>
                        <div style="background:var(--surface-2);border:1px solid var(--border);border-radius:12px;padding:24px;">
                            <h3 style="font-family:'Syne',sans-serif;font-size:1.2rem;margin:0 0 16px;">Simulated Secure Checkout</h3>
                            <p style="color:var(--txt-muted);font-size:.85rem;margin-bottom:16px;">Enter your card details below to finalize your reservation.</p>
                            
                            <div class="form-group" style="margin-bottom:12px;">
                                <label class="form-label">Card Number</label>
                                <input type="text" id="cc-number" class="form-control" placeholder="•••• •••• •••• ••••" maxlength="19">
                            </div>
                            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px;">
                                <div class="form-group">
                                    <label class="form-label">Expiry (MM/YY)</label>
                                    <input type="text" id="cc-exp" class="form-control" placeholder="MM/YY" maxlength="5">
                                </div>
                                <div class="form-group">
                                    <label class="form-label">CVV</label>
                                    <input type="text" id="cc-cvv" class="form-control" placeholder="123" maxlength="4">
                                </div>
                            </div>

                            <div style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--border);padding-top:16px;margin-bottom:16px;">
                                <span style="color:var(--txt-dim);">Total Due:</span>
                                <span style="font-size:1.3rem;font-weight:700;color:var(--green);" id="checkout-total"><?= $pricing['monthly'] ?> MAD</span>
                            </div>

                            <button class="btn btn-primary" style="width:100%;justify-content:center;padding:12px;" onclick="processCheckout()">Pay & Reserve</button>
                        </div>
                    </div>
                    <?php endif; /* end pendingSub hide */ ?>
                </div>
            </div>
        </div>

        <!-- ── TAB: VEHICLES ── -->
        <div class="tab-pane" id="tab-vehicles">
            <div class="card">
                <div class="card-header">
                    <div class="card-title">My Vehicles</div>
                    <button class="btn btn-primary btn-sm" onclick="openVehicleModal()">+ Add Vehicle</button>
                </div>
                <div class="card-body" style="padding:0;">
                    <table id="vehicles-table">
                        <thead><tr><th>Plate Number</th><th>Make / Model</th><th>Added On</th><th style="text-align:right;">Actions</th></tr></thead>
                        <tbody id="vehicles-tbody"><tr><td colspan="4"><div class="spinner" style="margin:0 auto;"></div></td></tr></tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- ── TAB: PAYMENTS ── -->
        <div class="tab-pane" id="tab-payments">
            <div class="card">
                <div class="card-header"><div class="card-title">Payment History</div></div>
                <div class="card-body" style="padding:0;">
                    <div class="table-wrapper">
                        <table>
                            <thead>
                                <tr><th>Invoice #</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th><th>Download</th></tr>
                            </thead>
                            <tbody>
                                <?php if (empty($payments)): ?>
                                <tr><td colspan="6"><div class="empty-state"><div class="empty-text">No payment records found</div></div></td></tr>
                                <?php else: ?>
                                    <?php foreach ($payments as $p): ?>
                                    <tr>
                                        <td style="font-family:monospace;font-size:.82rem;color:var(--accent);"><?= $p['invoice_number'] ?: '—' ?></td>
                                        <td style="font-size:.85rem;color:var(--txt-muted);"><?= substr($p['created_at'],0,10) ?></td>
                                        <td><span class="badge badge-gray"><?= $p['method'] ?></span></td>
                                        <td style="font-weight:700;color:var(--green);"><?= number_format((float)$p['amount'], 2) ?> MAD</td>
                                        <td><span class="badge <?= $p['status'] === 'paid' ? 'badge-green' : ($p['status']==='pending'?'badge-amber':'badge-red') ?>"><?= $p['status'] ?></span></td>
                                        <td>
                                            <?php if ($p['invoice_number']): ?>
                                                <a href="/parking-app/exports/invoice.php?id=<?= $p['id'] ?>" target="_blank" class="btn btn-secondary btn-sm">PDF Invoice</a>
                                            <?php else: ?>—<?php endif; ?>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- ── TAB: PROFILE ── -->
        <div class="tab-pane" id="tab-profile">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:24px;">
                <!-- Personal Info -->
                <div class="card">
                    <div class="card-header"><div class="card-title">Personal Information</div></div>
                    <div class="card-body">
                        <input type="hidden" id="p-id" value="<?= $sub['id'] ?>">
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">Full Name</label>
                            <input type="text" id="p-name" class="form-control" value="<?= htmlspecialchars($sub['full_name']) ?>">
                        </div>
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">Email</label>
                            <input type="email" id="p-email" class="form-control" value="<?= htmlspecialchars($sub['email']) ?>">
                        </div>
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">Phone</label>
                            <input type="text" id="p-phone" class="form-control" value="<?= htmlspecialchars($sub['phone']) ?>">
                        </div>
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">Address</label>
                            <input type="text" id="p-address" class="form-control" value="<?= htmlspecialchars($sub['address']??'') ?>">
                        </div>
                        <button class="btn btn-primary" onclick="saveProfile()" style="width:100%;justify-content:center;margin-top:10px;">Update Profile</button>
                    </div>
                </div>

                <!-- Security -->
                <div class="card">
                    <div class="card-header"><div class="card-title">Change Password</div></div>
                    <div class="card-body">
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">Current Password</label>
                            <input type="password" id="pw-current" class="form-control">
                        </div>
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">New Password</label>
                            <input type="password" id="pw-new" class="form-control">
                        </div>
                        <div class="form-group" style="margin-bottom:12px;">
                            <label class="form-label">Confirm New Password</label>
                            <input type="password" id="pw-confirm" class="form-control">
                        </div>
                        <button class="btn btn-secondary" onclick="changePassword()" style="width:100%;justify-content:center;margin-top:10px;">Change Password</button>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
</div>

<!-- Add/Edit Vehicle Modal -->
<div class="modal-overlay" id="vehicle-modal">
    <div class="modal" style="max-width:400px;">
        <div class="modal-header">
            <div class="modal-title" id="vm-title">Add Vehicle</div>
            <button class="modal-close" onclick="closeModal('vehicle-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="v-id">
            <div class="form-group" style="margin-bottom:12px;">
                <label class="form-label">Plate Number *</label>
                <input type="text" id="v-plate" class="form-control" placeholder="12345-A-1">
            </div>
            <div class="form-group">
                <label class="form-label">Make & Model</label>
                <input type="text" id="v-model" class="form-control" placeholder="Toyota Corolla">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('vehicle-modal')">Cancel</button>
            <button class="btn btn-primary" onclick="saveVehicle()">Save Vehicle</button>
        </div>
    </div>
</div>

<!-- Renew Modal -->
<div class="modal-overlay" id="renew-modal">
    <div class="modal" style="max-width:440px;">
        <div class="modal-header">
            <div class="modal-title">Renew Subscription Online</div>
            <button class="modal-close" onclick="closeModal('renew-modal')">✕</button>
        </div>
        <div class="modal-body">
            <p style="color:var(--txt-muted);font-size:.9rem;margin-bottom:16px;">Extend your subscription by one billing cycle. You can keep the same plan or switch to a different one.</p>

            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label">Plan Type</label>
                <select id="r-type" class="form-control" onchange="updateRenewPrice()">
                    <option value="monthly" <?= $activeSub && $activeSub['type']==='monthly' ? 'selected' : '' ?>>Monthly (<?= $pricing['monthly'] ?> MAD)</option>
                    <option value="quarterly" <?= $activeSub && $activeSub['type']==='quarterly' ? 'selected' : '' ?>>Quarterly (<?= $pricing['quarterly'] ?> MAD)</option>
                    <option value="annual" <?= $activeSub && $activeSub['type']==='annual' ? 'selected' : '' ?>>Annual (<?= $pricing['annual'] ?> MAD)</option>
                </select>
            </div>
            
            <div class="form-group" style="margin-bottom:12px;">
                <label class="form-label">Card Number</label>
                <input type="text" id="r-cc-number" class="form-control" placeholder="•••• •••• •••• ••••">
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:20px;">
                <div class="form-group">
                    <label class="form-label">Expiry (MM/YY)</label>
                    <input type="text" id="r-cc-exp" class="form-control" placeholder="MM/YY">
                </div>
                <div class="form-group">
                    <label class="form-label">CVV</label>
                    <input type="text" id="r-cc-cvv" class="form-control" placeholder="123">
                </div>
            </div>

            <div style="display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--border);padding-top:16px;">
                <span style="color:var(--txt-dim);">Amount to charge:</span>
                <span style="font-size:1.3rem;font-weight:700;color:var(--green);" id="renew-total"><?= $activeSub ? number_format((float)$activeSub['price'],2) : '0.00' ?> MAD</span>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('renew-modal')">Cancel</button>
            <button class="btn btn-primary" onclick="processRenew()">Pay & Renew</button>
        </div>
    </div>
</div>

<style>
.tab-pane { display: none; }
.tab-pane.active { display: block; animation: fadeIn .3s ease; }
@keyframes fadeIn { from{opacity:0;transform:translateY(5px);} to{opacity:1;transform:translateY(0);} }
.spots-level-grid { display: flex; flex-wrap: wrap; gap: 6px; }
.spots-level-grid .spot-cell { width: 52px; aspect-ratio: 1; font-size: .55rem; }
.spots-level-grid .spot-selected { border-color: var(--accent) !important; box-shadow: 0 0 0 3px var(--accent), 0 0 16px rgba(79,142,247,.4) !important; transform: scale(1.1); background: rgba(79,142,247,.25) !important; }
</style>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const pricing = <?= json_encode($pricing) ?>;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

// Tabs
function switchTab(tabId) {
    document.querySelectorAll('.tab-pane').forEach(el => el.classList.remove('active'));
    // Update sidebar active state
    document.querySelectorAll('.nav-item').forEach(el => el.classList.remove('nav-item-active'));
    
    const targetTab = document.getElementById(tabId) || document.getElementById('tab-dash');
    if(targetTab) targetTab.classList.add('active');
    
    const sidebarLink = document.querySelector(`.nav-item[href="/parking-app/portal.php#${tabId}"]`);
    if(sidebarLink) sidebarLink.classList.add('nav-item-active');
    
    history.replaceState(null, null, '#' + tabId);
}

window.addEventListener('hashchange', () => {
    const hash = window.location.hash.substring(1);
    if(hash) switchTab(hash);
});

// Init tabs on load
document.addEventListener('DOMContentLoaded', () => {
    const hash = window.location.hash.substring(1);
    if(hash) switchTab(hash);
});

function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = `flash flash-${type}`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => { t.classList.add('flash-hide'); setTimeout(()=>t.remove(),400); }, 3500);
}

function escHtml(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

/* ── VEHICLES ── */
async function loadVehicles() {
    const tbody = document.getElementById('vehicles-tbody');
    const vSelect = document.getElementById('checkout-vehicle');
    try {
        const res = await fetch('/parking-app/api/client_vehicles.php');
        const text = await res.text();
        let data;
        try { data = JSON.parse(text); }
        catch(e) {
            console.error('Vehicles API non-JSON response:', text);
            tbody.innerHTML = '<tr><td colspan="4"><div class="empty-state"><div class="empty-text">Server error loading vehicles. Check console for details.</div></div></td></tr>';
            return;
        }

        if (!data.success) {
            tbody.innerHTML = `<tr><td colspan="4"><div class="empty-state"><div class="empty-text">${escHtml(data.message || 'Error loading vehicles.')}</div></div></td></tr>`;
            return;
        }

        if (!data.data || !data.data.length) {
            tbody.innerHTML = '<tr><td colspan="4"><div class="empty-state"><div class="empty-text">No vehicles added yet</div></div></td></tr>';
            if(vSelect) vSelect.innerHTML = '<option value="">-- No vehicles --</option>';
            return;
        }

        tbody.innerHTML = data.data.map(v => `
            <tr>
                <td><code style="background:var(--surface-2);padding:2px 6px;border-radius:4px;">${escHtml(v.plate_number)}</code></td>
                <td>${escHtml(v.make_model) || '—'}</td>
                <td style="font-size:.85rem;color:var(--txt-muted);">${v.created_at.slice(0,10)}</td>
                <td style="text-align:right;">
                    <button class="btn btn-secondary btn-sm" onclick="openVehicleEdit(${v.id},'${escHtml(v.plate_number)}','${escHtml(v.make_model)}')">Edit</button>
                    <button class="btn btn-danger btn-sm" onclick="deleteVehicle(${v.id})">Delete</button>
                </td>
            </tr>
        `).join('');

        if(vSelect) {
            vSelect.innerHTML = '<option value="">-- Select Vehicle --</option>' +
                data.data.map(v => `<option value="${escHtml(v.plate_number)}">${escHtml(v.plate_number)} ${v.make_model ? '('+escHtml(v.make_model)+')':''}</option>`).join('');
        }
    } catch(err) {
        console.error('loadVehicles error:', err);
        tbody.innerHTML = '<tr><td colspan="4"><div class="empty-state"><div class="empty-text">Network error loading vehicles.</div></div></td></tr>';
    }
}

function openVehicleModal() {
    document.getElementById('vm-title').textContent = 'Add Vehicle';
    document.getElementById('v-id').value = '';
    document.getElementById('v-plate').value = '';
    document.getElementById('v-model').value = '';
    openModal('vehicle-modal');
}

function openVehicleEdit(id, plate, model) {
    document.getElementById('vm-title').textContent = 'Edit Vehicle';
    document.getElementById('v-id').value = id;
    document.getElementById('v-plate').value = plate;
    document.getElementById('v-model').value = model !== 'null' ? model : '';
    openModal('vehicle-modal');
}

async function saveVehicle() {
    const id = document.getElementById('v-id').value;
    const plate = document.getElementById('v-plate').value.trim();
    if(!plate) { showToast('Plate is required', 'error'); return; }

    const method = id ? 'PUT' : 'POST';
    const payload = { id, plate_number: plate, make_model: document.getElementById('v-model').value.trim() };

    const res = await fetch('/parking-app/api/client_vehicles.php', {
        method, headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(payload)
    });
    const data = await res.json();
    if(data.success) { closeModal('vehicle-modal'); loadVehicles(); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

async function deleteVehicle(id) {
    if(!confirm('Delete this vehicle?')) return;
    const res = await fetch('/parking-app/api/client_vehicles.php', {
        method:'DELETE', headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({id})
    });
    const data = await res.json();
    if(data.success) { loadVehicles(); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

/* ── PROFILE & SECURITY ── */
async function saveProfile() {
    const payload = {
        id: document.getElementById('p-id').value,
        full_name: document.getElementById('p-name').value.trim(),
        email: document.getElementById('p-email').value.trim(),
        phone: document.getElementById('p-phone').value.trim(),
        vehicle_plate: 'migration-handled',
        address: document.getElementById('p-address').value.trim()
    };
    const res = await fetch('/parking-app/api/client_profile.php', {
        method:'PUT', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify(payload)
    });
    const data = await res.json();
    if(data.success) { showToast('Profile updated!', 'success'); }
    else showToast(data.message, 'error');
}

async function changePassword() {
    const payload = {
        current_password: document.getElementById('pw-current').value,
        new_password:     document.getElementById('pw-new').value,
        confirm_password: document.getElementById('pw-confirm').value
    };
    const res = await fetch('/parking-app/api/client_password.php', {
        method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify(payload)
    });
    const data = await res.json();
    if(data.success) { 
        showToast(data.message, 'success'); 
        ['pw-current','pw-new','pw-confirm'].forEach(id => document.getElementById(id).value='');
    } else showToast(data.message, 'error');
}

/* ── CARD VALIDATION ── */
function luhnCheck(num) {
    num = num.replace(/\D/g, '');
    let sum = 0, alt = false;
    for (let i = num.length - 1; i >= 0; i--) {
        let d = parseInt(num[i], 10);
        if (alt) { d *= 2; if (d > 9) d -= 9; }
        sum += d; alt = !alt;
    }
    return sum % 10 === 0;
}

function validateExpiry(exp) {
    const m = exp.match(/^(\d{2})\/(\d{2})$/);
    if (!m) return false;
    const month = parseInt(m[1], 10), year = parseInt(m[2], 10) + 2000;
    if (month < 1 || month > 12) return false;
    const now = new Date();
    const expDate = new Date(year, month);
    return expDate > now;
}

function validateCard(ccNum, ccExp, ccCvv) {
    if (!ccNum || !ccExp || !ccCvv) return 'Please fill all card fields.';
    if (!luhnCheck(ccNum)) return 'Invalid card number.';
    if (!validateExpiry(ccExp)) return 'Invalid or expired card date.';
    const cvv = ccCvv.replace(/\D/g, '');
    if (cvv.length < 3 || cvv.length > 4) return 'Invalid CVV.';
    return null;
}

/* ── CHECKOUT & RESERVATIONS ── */

function selectSpot(el, spotId) {
    document.querySelectorAll('.spots-level-grid .spot-selectable').forEach(s => {
        s.classList.remove('spot-selected');
        const icon = s.querySelector('.spot-icon');
        const code = s.querySelector('.spot-code');
        if (icon && icon.textContent.startsWith('✓')) icon.textContent = icon.dataset.origIcon || icon.textContent;
    });
    el.classList.add('spot-selected');
    const icon = el.querySelector('.spot-icon');
    if (icon && !icon.dataset.origIcon) icon.dataset.origIcon = icon.textContent;
    if (icon) icon.textContent = '✓';
    document.getElementById('checkout-spot').value = spotId;
    document.getElementById('selected-spot-label').textContent = el.dataset.spotCode;
}

function showLevelSpots(val) {
    document.querySelectorAll('.spots-level-grid .spot-selectable').forEach(s => {
        s.classList.remove('spot-selected');
        const icon = s.querySelector('.spot-icon');
        if (icon && icon.textContent.startsWith('✓')) icon.textContent = icon.dataset.origIcon || icon.textContent;
    });
    document.getElementById('checkout-spot').value = '';
    document.getElementById('selected-spot-label').textContent = 'None';
    document.querySelectorAll('.spots-level-wrapper').forEach(el => el.style.display = 'none');
    document.getElementById('spots-placeholder').style.display = 'none';
    if (val) {
        const target = document.getElementById('spots-' + val);
        if (target) target.style.display = 'block';
    } else {
        document.getElementById('spots-placeholder').style.display = 'block';
    }
}
function updateCheckoutPrice() {
    const t = document.getElementById('checkout-type').value;
    document.getElementById('checkout-total').textContent = pricing[t] + ' MAD';
}

async function processCheckout() {
    const ccNum = document.getElementById('cc-number').value;
    const ccExp = document.getElementById('cc-exp').value;
    const ccCvv = document.getElementById('cc-cvv').value;
    const cardErr = validateCard(ccNum, ccExp, ccCvv);
    if (cardErr) { showToast(cardErr, 'error'); return; }

    const spotId = document.getElementById('checkout-spot').value;
    if(!spotId) { showToast('Please select a parking spot', 'error'); return; }

    const payload = {
        spot_id: spotId,
        vehicle_plate: document.getElementById('checkout-vehicle').value,
        subscription_type: document.getElementById('checkout-type').value,
        cc_number: ccNum,
        cc_exp: ccExp,
        cc_cvv: ccCvv
    };
    if(!payload.vehicle_plate) {
        showToast('Please select a vehicle', 'error'); return;
    }

    const res = await fetch('/parking-app/api/client_checkout.php', {
        method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify(payload)
    });
    const data = await res.json();
    if(data.success) { showToast(data.message, 'success'); setTimeout(()=>location.reload(), 1500); }
    else showToast(data.message, 'error');
}

function openRenewModal() {
    updateRenewPrice();
    openModal('renew-modal');
}

function updateRenewPrice() {
    const t = document.getElementById('r-type').value;
    document.getElementById('renew-total').textContent = pricing[t] + ' MAD';
}

async function processRenew() {
    const ccNum = document.getElementById('r-cc-number').value;
    const ccExp = document.getElementById('r-cc-exp').value;
    const ccCvv = document.getElementById('r-cc-cvv').value;
    const cardErr = validateCard(ccNum, ccExp, ccCvv);
    if (cardErr) { showToast(cardErr, 'error'); return; }

    const payload = {
        subscription_type: document.getElementById('r-type').value,
        cc_number: ccNum,
        cc_exp: ccExp,
        cc_cvv: ccCvv
    };
    const res = await fetch('/parking-app/api/client_renew.php', {
        method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf}, body:JSON.stringify(payload)
    });
    const data = await res.json();
    if(data.success) { showToast(data.message, 'success'); setTimeout(()=>location.reload(), 1500); }
    else showToast(data.message, 'error');
}

async function cancelSubscription() {
    if(!confirm('Are you sure you want to cancel your active subscription? You will lose access to your spot.')) return;
    const res = await fetch('/parking-app/api/client_cancel.php', {
        method:'POST', headers:{'Content-Type':'application/json','X-CSRF-TOKEN':csrf}
    });
    const data = await res.json();
    if(data.success) { showToast(data.message, 'success'); setTimeout(()=>location.reload(), 1500); }
    else showToast(data.message, 'error');
}

document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if(e.target===m) closeModal(m.id); }));

// Init
loadVehicles();
</script>
</body>
</html>
