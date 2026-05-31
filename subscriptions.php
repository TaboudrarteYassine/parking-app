<?php
/**
 * subscriptions.php — Subscriptions list and management
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin', 'agent');

$db = getDB();

// Pre-load data for modals
$subscribers = $db->query("SELECT id, full_name, vehicle_plate FROM subscribers ORDER BY full_name")->fetchAll();
$freeSpots   = $db->query("SELECT s.id, s.code, l.name AS level_name FROM spots s JOIN levels l ON l.id=s.level_id WHERE s.status='free' ORDER BY l.id, s.code")->fetchAll();
$pricing     = $db->query("SELECT subscription_type, price FROM pricing")->fetchAll(PDO::FETCH_KEY_PAIR);

$pageTitle = 'Subscriptions';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">Subscriptions</div>
        <div style="display:flex;gap:10px;align-items:center;">
            <select id="filter-status" class="form-control" style="width:140px;">
                <option value="">All Statuses</option>
                <option value="active">Active</option>
                <option value="expired">Expired</option>
                <option value="cancelled">Cancelled</option>
            </select>
            <select id="filter-type" class="form-control" style="width:140px;">
                <option value="">All Types</option>
                <option value="monthly">Monthly</option>
                <option value="quarterly">Quarterly</option>
                <option value="annual">Annual</option>
            </select>
            <button class="btn btn-primary" onclick="openAddModal()">+ New Subscription</button>
        </div>
    </div>

    <div class="page-content">
        <div class="card">
            <div class="card-body" style="padding:0;">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Subscriber</th>
                                <th>Spot</th>
                                <th>Type</th>
                                <th>Start Date</th>
                                <th>End Date</th>
                                <th>Days Left</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="sub-tbody">
                            <tr><td colspan="8"><div class="empty-state"><div class="spinner" style="margin:0 auto;"></div></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<!-- New Subscription Modal -->
<div class="modal-overlay" id="add-modal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">New Subscription</div>
            <button class="modal-close" onclick="closeModal('add-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label class="form-label">Subscriber *</label>
                <select id="n-subscriber" class="form-control" onchange="">
                    <option value="">Select subscriber…</option>
                    <?php foreach ($subscribers as $s): ?>
                    <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['full_name']) ?> (<?= htmlspecialchars($s['vehicle_plate']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Free Spot *</label>
                <select id="n-spot" class="form-control">
                    <option value="">Select spot…</option>
                    <?php foreach ($freeSpots as $sp): ?>
                    <option value="<?= $sp['id'] ?>"><?= htmlspecialchars($sp['code']) ?> — <?= htmlspecialchars($sp['level_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                <div class="form-group">
                    <label class="form-label">Type *</label>
                    <select id="n-type" class="form-control" onchange="updatePrice()">
                        <option value="monthly">Monthly</option>
                        <option value="quarterly">Quarterly</option>
                        <option value="annual">Annual</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Price (MAD)</label>
                    <input type="text" id="n-price" class="form-control" readonly style="opacity:.7;">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Start Date *</label>
                <input type="date" id="n-start" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('add-modal')">Cancel</button>
            <button class="btn btn-primary" onclick="createSubscription()">Create Subscription</button>
        </div>
    </div>
</div>

<!-- Renew Modal -->
<div class="modal-overlay" id="renew-modal">
    <div class="modal" style="max-width:400px;">
        <div class="modal-header">
            <div class="modal-title">Renew Subscription</div>
            <button class="modal-close" onclick="closeModal('renew-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="renew-id">
            <p style="color:var(--txt-muted);font-size:.9rem;">This will extend the subscription by one full period and create a pending payment record.</p>
            <div id="renew-info" style="background:var(--surface-2);border-radius:8px;padding:14px;font-size:.875rem;"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('renew-modal')">Cancel</button>
            <button class="btn btn-primary" onclick="renewSubscription()">Confirm Renewal</button>
        </div>
    </div>
</div>

<script>
const csrf    = document.querySelector('meta[name="csrf-token"]').content;
const isAdmin = <?= json_encode($_SESSION['user_role'] === 'admin') ?>;
const pricing  = <?= json_encode($pricing) ?>;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

function updatePrice() {
    const type = document.getElementById('n-type').value;
    document.getElementById('n-price').value = (pricing[type] || 0) + ' MAD';
}
updatePrice();

function openAddModal() { openModal('add-modal'); }

async function loadTable() {
    const status = document.getElementById('filter-status').value;
    const type   = document.getElementById('filter-type').value;
    let url = '/parking-app/api/subscriptions.php?1=1';
    if (status) url += `&status=${status}`;
    if (type)   url += `&type=${type}`;

    const res  = await fetch(url);
    const data = await res.json();
    const rows = data.data || [];
    const tbody = document.getElementById('sub-tbody');

    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="empty-state"><div class="empty-icon">📋</div><div class="empty-text">No subscriptions found</div></div></td></tr>`;
        return;
    }

    const typeBadge  = { monthly: 'badge-blue', quarterly: 'badge-amber', annual: 'badge-green' };
    const statBadge  = { active: 'badge-green', expired: 'badge-red', cancelled: 'badge-gray' };

    tbody.innerHTML = rows.map(s => {
        const days = parseInt(s.days_remaining);
        const daysBadge = days < 0 ? 'badge-red' : days <= 7 ? 'badge-red' : days <= 30 ? 'badge-amber' : 'badge-green';
        const daysText  = days < 0 ? `${Math.abs(days)}d ago` : `${days}d`;
        return `<tr>
            <td>
                <div style="font-weight:600;">${escHtml(s.subscriber_name)}</div>
                <div style="color:var(--txt-dim);font-size:.75rem;">${escHtml(s.vehicle_plate)}</div>
            </td>
            <td><code style="background:var(--surface-2);padding:2px 7px;border-radius:4px;font-size:.8rem;">${escHtml(s.spot_code)}</code><br><span style="color:var(--txt-dim);font-size:.72rem;">${escHtml(s.level_name)}</span></td>
            <td><span class="badge ${typeBadge[s.type]||'badge-gray'}">${s.type}</span></td>
            <td style="font-size:.85rem;">${s.start_date}</td>
            <td style="font-size:.85rem;">${s.end_date}</td>
            <td><span class="badge ${daysBadge}">${daysText}</span></td>
            <td><span class="badge ${statBadge[s.status]||'badge-gray'}">${s.status}</span></td>
            <td>
                <div style="display:flex;gap:6px;">
                    <button class="btn btn-secondary btn-sm" onclick="openRenew(${s.id},'${escHtml(s.subscriber_name)}','${s.type}','${s.end_date}')">Renew</button>
                    ${isAdmin && s.status==='active' ? `<button class="btn btn-danger btn-sm" onclick="cancelSub(${s.id})">Cancel</button>` : ''}
                </div>
            </td>
        </tr>`;
    }).join('');
}

function escHtml(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

async function createSubscription() {
    const payload = {
        subscriber_id: parseInt(document.getElementById('n-subscriber').value),
        spot_id:       parseInt(document.getElementById('n-spot').value),
        type:          document.getElementById('n-type').value,
        start_date:    document.getElementById('n-start').value,
    };
    if (!payload.subscriber_id || !payload.spot_id || !payload.start_date) {
        showToast('Please fill all required fields.', 'error'); return;
    }
    const res  = await fetch('/parking-app/api/subscriptions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.success) { closeModal('add-modal'); loadTable(); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

function openRenew(id, name, type, endDate) {
    document.getElementById('renew-id').value = id;
    document.getElementById('renew-info').innerHTML = `
        <div><strong>Subscriber:</strong> ${escHtml(name)}</div>
        <div><strong>Type:</strong> ${type}</div>
        <div><strong>Current end:</strong> ${endDate}</div>
        <div style="margin-top:8px;color:var(--green);"><strong>New end:</strong> will be calculated automatically</div>`;
    openModal('renew-modal');
}

async function renewSubscription() {
    const id   = document.getElementById('renew-id').value;
    const res  = await fetch('/parking-app/api/subscriptions.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ id: parseInt(id) })
    });
    const data = await res.json();
    if (data.success) { closeModal('renew-modal'); loadTable(); showToast(data.message + ' New end: ' + data.new_end_date, 'success'); }
    else showToast(data.message, 'error');
}

async function cancelSub(id) {
    if (!confirm('Cancel this subscription and free the spot?')) return;
    const res  = await fetch('/parking-app/api/subscriptions.php', {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ id })
    });
    const data = await res.json();
    if (data.success) { loadTable(); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = `flash flash-${type}`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => { t.classList.add('flash-hide'); setTimeout(() => t.remove(), 400); }, 4000);
}

document.getElementById('filter-status').addEventListener('change', loadTable);
document.getElementById('filter-type').addEventListener('change', loadTable);
document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if(e.target===m) m.classList.remove('open'); }));

loadTable();
</script>
</body>
</html>
