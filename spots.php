<?php
/**
 * spots.php — Parking Spots Grid Management
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin', 'agent');

$db = getDB();

// Load levels
$levels = $db->query('SELECT * FROM levels ORDER BY id')->fetchAll();

// Stats
$stats = $db->query(
    "SELECT status, COUNT(*) AS cnt FROM spots GROUP BY status"
)->fetchAll(PDO::FETCH_KEY_PAIR);

$free     = (int)($stats['free']     ?? 0);
$occupied = (int)($stats['occupied'] ?? 0);
$reserved = (int)($stats['reserved'] ?? 0);

$pageTitle = 'Parking Spots';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">Parking Spots</div>
        <div style="display:flex;align-items:center;gap:12px;">
            <div class="search-bar">
                <span class="search-icon">🔍</span>
                <input type="text" id="spot-search" class="form-control" placeholder="Search spot or plate…" style="width:220px;">
            </div>
        </div>
    </div>

    <div class="page-content">

        <!-- Stats bar -->
        <div style="display:flex;gap:12px;margin-bottom:20px;flex-wrap:wrap;">
            <div class="stat-pill"><span style="color:var(--green);font-weight:700;"><?= $free ?></span><span style="color:var(--txt-muted);font-size:.82rem;">Free</span></div>
            <div class="stat-pill"><span style="color:var(--red);font-weight:700;"><?= $occupied ?></span><span style="color:var(--txt-muted);font-size:.82rem;">Occupied</span></div>
            <div class="stat-pill"><span style="color:var(--amber);font-weight:700;"><?= $reserved ?></span><span style="color:var(--txt-muted);font-size:.82rem;">Reserved</span></div>
            <div class="stat-pill"><span style="color:var(--txt);font-weight:700;"><?= $free+$occupied+$reserved ?></span><span style="color:var(--txt-muted);font-size:.82rem;">Total</span></div>
        </div>

        <!-- Level Tabs -->
        <div class="level-tabs" style="margin-bottom:20px;" id="level-tabs">
            <?php foreach ($levels as $i => $lv): ?>
            <button class="level-tab <?= $i === 0 ? 'active' : '' ?>" data-level="<?= $lv['id'] ?>"><?= htmlspecialchars($lv['name']) ?></button>
            <?php endforeach; ?>
        </div>

        <!-- Grid -->
        <div class="card">
            <div class="card-body">
                <div class="spots-grid" id="spots-grid">
                    <div class="empty-state"><div class="spinner" style="margin:0 auto;"></div></div>
                </div>
            </div>
        </div>

        <!-- Legend -->
        <div style="display:flex;gap:16px;margin-top:14px;flex-wrap:wrap;">
            <div style="display:flex;align-items:center;gap:6px;font-size:.78rem;color:var(--txt-muted);">
                <div style="width:14px;height:14px;border-radius:3px;background:var(--green-dim);border:1px solid rgba(52,211,153,.4);"></div> Free
            </div>
            <div style="display:flex;align-items:center;gap:6px;font-size:.78rem;color:var(--txt-muted);">
                <div style="width:14px;height:14px;border-radius:3px;background:var(--red-dim);border:1px solid rgba(248,113,113,.4);"></div> Occupied
            </div>
            <div style="display:flex;align-items:center;gap:6px;font-size:.78rem;color:var(--txt-muted);">
                <div style="width:14px;height:14px;border-radius:3px;background:var(--amber-dim);border:1px solid rgba(251,191,36,.4);"></div> Reserved
            </div>
            <div style="display:flex;align-items:center;gap:6px;font-size:.78rem;color:var(--txt-muted);">
                <div style="width:14px;height:14px;border-radius:3px;background:var(--blue-dim);border:1px solid rgba(79,142,247,.4);"></div> Handicap / VIP
            </div>
        </div>
    </div>
</div>
</div>

<!-- Spot Detail Modal -->
<div class="modal-overlay" id="spot-modal">
    <div class="modal" style="max-width:440px;">
        <div class="modal-header">
            <div class="modal-title" id="modal-spot-title">Spot</div>
            <button class="modal-close" onclick="closeModal()">✕</button>
        </div>
        <div class="modal-body" id="modal-body">
            <!-- filled by JS -->
        </div>
        <div class="modal-footer" id="modal-footer"></div>
    </div>
</div>

<style>
.stat-pill{background:var(--surface);border:1px solid var(--border);border-radius:999px;padding:7px 16px;display:inline-flex;align-items:center;gap:8px;font-size:.85rem;}
</style>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;
let currentLevel = <?= $levels[0]['id'] ?? 1 ?>;
let allSpots     = [];
let searchQuery  = '';

// ── Load spots ──
async function loadSpots(levelId) {
    document.getElementById('spots-grid').innerHTML = '<div class="empty-state"><div class="spinner" style="margin:0 auto;"></div></div>';
    const res   = await fetch(`/parking-app/api/spots.php?level_id=${levelId}`);
    const data  = await res.json();
    allSpots    = data.data || [];
    renderGrid(allSpots);
}

function renderGrid(spots) {
    const search = searchQuery.toLowerCase();
    const grid   = document.getElementById('spots-grid');

    const filtered = search
        ? spots.filter(s => s.code.toLowerCase().includes(search) || (s.vehicle_plate || '').toLowerCase().includes(search))
        : spots;

    if (!filtered.length) {
        grid.innerHTML = '<div class="empty-state" style="grid-column:1/-1;"><div class="empty-icon">🔍</div><div class="empty-text">No spots match your search</div></div>';
        return;
    }

    grid.innerHTML = filtered.map(spot => {
        const icons = { standard: '🚗', handicap: '♿', vip: '⭐' };
        const statusClass = spot.status === 'free'
            ? (spot.type !== 'standard' ? 'spot-' + spot.type + ' spot-free' : 'spot-free')
            : 'spot-' + spot.status;
        return `<div class="spot-cell ${statusClass}" onclick="openSpot(${spot.id})" title="${spot.code} – ${spot.status}${spot.vehicle_plate ? ' – '+spot.vehicle_plate : ''}">
            <span class="spot-icon">${icons[spot.type] || '🚗'}</span>
            <span class="spot-code">${spot.code}</span>
            ${spot.vehicle_plate ? `<span style="font-size:.55rem;opacity:.8;overflow:hidden;max-width:80px;text-overflow:ellipsis;">${spot.vehicle_plate}</span>` : ''}
        </div>`;
    }).join('');
}

// ── Open spot modal ──
async function openSpot(id) {
    const res  = await fetch(`/parking-app/api/spots.php?id=${id}`);
    const data = await res.json();
    const spot = data.data?.[0];
    if (!spot) return;

    document.getElementById('modal-spot-title').textContent = `Spot ${spot.code} — ${spot.level_name}`;

    const icons      = { standard: '🚗', handicap: '♿', vip: '⭐' };
    const statusBadge = { free: 'badge-green', occupied: 'badge-red', reserved: 'badge-amber' };

    // Subscription info block
    let subBlock = '';
    if (spot.sub_id) {
        const isPending = spot.sub_status === 'pending';
        subBlock = `
        <hr class="divider">
        <div style="font-size:.78rem;font-weight:700;letter-spacing:.06em;color:var(--txt-muted);text-transform:uppercase;margin-bottom:10px;">
            ${isPending ? '📅 Pre-Booked Subscription' : '📋 Active Subscription'}
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;font-size:.85rem;">
            <div><div class="form-label">Subscriber</div><div style="margin-top:3px;font-weight:600;">${spot.subscriber_name || '—'}</div></div>
            <div><div class="form-label">Phone</div><div style="margin-top:3px;">${spot.subscriber_phone || '—'}</div></div>
            <div><div class="form-label">Type</div><div style="margin-top:3px;">${spot.sub_type ? spot.sub_type.charAt(0).toUpperCase()+spot.sub_type.slice(1) : '—'}</div></div>
            <div><div class="form-label">Status</div><div style="margin-top:3px;"><span class="badge ${isPending ? 'badge-gray' : 'badge-green'}">${isPending ? 'Pending (pre-booked)' : 'Active'}</span></div></div>
            <div style="grid-column:1/-1"><div class="form-label">Period</div><div style="margin-top:3px;font-weight:600;">${spot.start_date} → ${spot.end_date}</div></div>
        </div>`;
    }

    const body = `
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
            <div><div class="form-label">Type</div><div style="margin-top:4px;">${icons[spot.type] || '🚗'} ${spot.type}</div></div>
            <div><div class="form-label">Status</div><div style="margin-top:4px;"><span class="badge ${statusBadge[spot.status] || 'badge-gray'}">${spot.status}</span></div></div>
            ${spot.vehicle_plate ? `<div style="grid-column:1/-1;"><div class="form-label">Vehicle Plate</div><div style="margin-top:4px;font-weight:600;">${spot.vehicle_plate}</div></div>` : ''}
        </div>
        ${subBlock}
        ${spot.status === 'free' ? `
        <hr class="divider">
        <div class="form-group">
            <label class="form-label" for="assign-plate">Vehicle Plate *</label>
            <input type="text" id="assign-plate" class="form-control" placeholder="12345-A-1" required>
        </div>
        <div class="form-group">
            <label class="form-label">Assign As</label>
            <select id="assign-status" class="form-control">
                <option value="occupied">Occupied (hourly)</option>
                <option value="reserved">Reserved (subscription)</option>
            </select>
        </div>` : ''}
    `;

    const freeLabel = spot.sub_id ? 'Free Spot & Cancel Subscription' : 'Free This Spot';
    const footer = spot.status === 'free'
        ? `<button class="btn btn-secondary" onclick="closeModal()">Cancel</button>
           <button class="btn btn-primary"  onclick="assignSpot(${spot.id})">Assign Spot</button>`
        : `<button class="btn btn-secondary" onclick="closeModal()">Close</button>
           <button class="btn btn-danger"    onclick="freeSpot(${spot.id})">${freeLabel}</button>`;

    document.getElementById('modal-body').innerHTML   = body;
    document.getElementById('modal-footer').innerHTML = footer;
    document.getElementById('spot-modal').classList.add('open');
}

function closeModal() {
    document.getElementById('spot-modal').classList.remove('open');
}

async function assignSpot(id) {
    const plate  = document.getElementById('assign-plate')?.value.trim();
    const status = document.getElementById('assign-status')?.value;
    if (!plate) { alert('Please enter a vehicle plate.'); return; }

    const res  = await fetch('/parking-app/api/spots.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ id, vehicle_plate: plate, status })
    });
    const data = await res.json();
    if (data.success) { closeModal(); loadSpots(currentLevel); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

async function freeSpot(id) {
    if (!confirm('Free this spot?')) return;
    const res  = await fetch('/parking-app/api/spots.php', {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ id })
    });
    const data = await res.json();
    if (data.success) { closeModal(); loadSpots(currentLevel); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

// ── Toast ──
function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = `flash flash-${type}`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => { t.classList.add('flash-hide'); setTimeout(() => t.remove(), 400); }, 3500);
}

// ── Level tabs ──
document.querySelectorAll('.level-tab').forEach(btn => {
    btn.addEventListener('click', function() {
        document.querySelectorAll('.level-tab').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        currentLevel = parseInt(this.dataset.level);
        loadSpots(currentLevel);
    });
});

// ── Search ──
document.getElementById('spot-search').addEventListener('input', function() {
    searchQuery = this.value.trim();
    renderGrid(allSpots);
});

// ── Close modal on overlay click ──
document.getElementById('spot-modal').addEventListener('click', function(e) {
    if (e.target === this) closeModal();
});

// ── Init ──
loadSpots(currentLevel);
</script>
</body>
</html>
