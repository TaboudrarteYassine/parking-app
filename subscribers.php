<?php
/**
 * subscribers.php — Subscribers list and management
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin', 'agent');

$pageTitle = 'Subscribers';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">Subscribers</div>
        <div style="display:flex;align-items:center;gap:10px;">
            <div class="search-bar">
                <span class="search-icon">🔍</span>
                <input type="text" id="search-input" class="form-control" placeholder="Search name, plate, email…" style="width:240px;">
            </div>
            <button class="btn btn-primary" onclick="openAddModal()">+ Add Subscriber</button>
        </div>
    </div>

    <div class="page-content">
        <div class="card">
            <div class="card-body" style="padding:0;">
                <div class="table-wrapper">
                    <table id="sub-table">
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Phone</th>
                                <th>Vehicle Plate</th>
                                <th>Subscription</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="sub-tbody">
                            <tr><td colspan="6" class="empty-state"><div class="spinner" style="margin:0 auto;"></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Pagination -->
        <div style="display:flex;justify-content:space-between;align-items:center;margin-top:16px;">
            <div id="page-info" style="color:var(--txt-dim);font-size:.82rem;"></div>
            <div class="pagination" id="pagination"></div>
        </div>
    </div>
</div>
</div>

<!-- Add/Edit Modal -->
<div class="modal-overlay" id="sub-modal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title" id="modal-title">Add Subscriber</div>
            <button class="modal-close" onclick="closeModal('sub-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="sub-id">
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                <div class="form-group">
                    <label class="form-label">Full Name *</label>
                    <input type="text" id="s-name" class="form-control" placeholder="Karim Alaoui">
                </div>
                <div class="form-group">
                    <label class="form-label">Phone *</label>
                    <input type="tel" id="s-phone" class="form-control" placeholder="+212 6XX-XXXXXX">
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Email *</label>
                <input type="email" id="s-email" class="form-control" placeholder="email@example.com">
            </div>
            <div class="form-group">
                <label class="form-label">Vehicle Plate *</label>
                <input type="text" id="s-plate" class="form-control" placeholder="12345-A-1">
            </div>
            <div class="form-group">
                <label class="form-label">Address</label>
                <textarea id="s-address" class="form-control" placeholder="Street, City"></textarea>
            </div>
            <div class="form-group">
                <label class="form-label">Notes</label>
                <textarea id="s-notes" class="form-control" placeholder="Any notes…"></textarea>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('sub-modal')">Cancel</button>
            <button class="btn btn-primary" id="save-btn" onclick="saveSubscriber()">Save</button>
        </div>
    </div>
</div>

<!-- Subscriber History Panel -->
<div class="slide-panel" id="history-panel">
    <div class="slide-panel-header">
        <div class="modal-title" id="panel-name">Subscriber History</div>
        <button class="modal-close" onclick="closePanel()">✕</button>
    </div>
    <div style="padding:20px;" id="panel-body">
        <div class="spinner" style="margin:40px auto;display:block;"></div>
    </div>
</div>
<div id="panel-overlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:89;" onclick="closePanel()"></div>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const isAdmin = <?= json_encode($_SESSION['user_role'] === 'admin') ?>;
let currentPage = 1;
let searchTimer;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

// ── Load table ──
async function loadTable(page = 1) {
    currentPage = page;
    const search = document.getElementById('search-input').value.trim();
    const res    = await fetch(`/parking-app/api/subscribers.php?page=${page}&search=${encodeURIComponent(search)}`);
    const data   = await res.json();
    const tbody  = document.getElementById('sub-tbody');
    const subs   = data.data || [];

    document.getElementById('page-info').textContent = `Showing ${subs.length} of ${data.total} subscribers`;

    if (!subs.length) {
        tbody.innerHTML = `<tr><td colspan="6"><div class="empty-state"><div class="empty-icon">👥</div><div class="empty-text">No subscribers found</div></div></td></tr>`;
    } else {
        const subBadge = s => s === 'active' ? '<span class="badge badge-green">Active</span>' : s === 'none' ? '<span class="badge badge-gray">None</span>' : `<span class="badge badge-amber">${s}</span>`;
        tbody.innerHTML = subs.map(s => `
            <tr>
                <td><a href="#" style="color:var(--accent);font-weight:600;text-decoration:none;" onclick="openHistory(${s.id},'${escHtml(s.full_name)}')">${escHtml(s.full_name)}</a></td>
                <td style="color:var(--txt-muted);">${escHtml(s.email)}</td>
                <td>${escHtml(s.phone)}</td>
                <td><code style="background:var(--surface-2);padding:2px 7px;border-radius:4px;font-size:.8rem;">${escHtml(s.vehicle_plate)}</code></td>
                <td>${subBadge(s.sub_status)}</td>
                <td>
                    <div style="display:flex;gap:6px;">
                        <button class="btn btn-secondary btn-sm" onclick="openEdit(${s.id})">Edit</button>
                        ${isAdmin ? `<button class="btn btn-danger btn-sm" onclick="deleteSub(${s.id})">Delete</button>` : ''}
                    </div>
                </td>
            </tr>`).join('');
    }

    // Pagination
    const pages = data.pages || 1;
    const pg    = document.getElementById('pagination');
    pg.innerHTML = '';
    for (let i = 1; i <= pages; i++) {
        const btn = document.createElement('button');
        btn.className = 'page-btn' + (i === page ? ' active' : '');
        btn.textContent = i;
        btn.onclick = () => loadTable(i);
        pg.appendChild(btn);
    }
}

function escHtml(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

// ── Add ──
function openAddModal() {
    document.getElementById('modal-title').textContent = 'Add Subscriber';
    document.getElementById('sub-id').value = '';
    ['s-name','s-phone','s-email','s-plate','s-address','s-notes'].forEach(id => document.getElementById(id).value = '');
    openModal('sub-modal');
}

// ── Edit ──
async function openEdit(id) {
    const res  = await fetch(`/parking-app/api/subscribers.php?id=${id}`);
    const data = await res.json();
    const s    = data.data;
    document.getElementById('modal-title').textContent = 'Edit Subscriber';
    document.getElementById('sub-id').value      = s.id;
    document.getElementById('s-name').value      = s.full_name;
    document.getElementById('s-phone').value     = s.phone;
    document.getElementById('s-email').value     = s.email;
    document.getElementById('s-plate').value     = s.vehicle_plate;
    document.getElementById('s-address').value   = s.address || '';
    document.getElementById('s-notes').value     = s.notes   || '';
    openModal('sub-modal');
}

// ── Save ──
async function saveSubscriber() {
    const id = document.getElementById('sub-id').value;
    const payload = {
        id:            id ? parseInt(id) : undefined,
        full_name:     document.getElementById('s-name').value.trim(),
        email:         document.getElementById('s-email').value.trim(),
        phone:         document.getElementById('s-phone').value.trim(),
        vehicle_plate: document.getElementById('s-plate').value.trim(),
        address:       document.getElementById('s-address').value.trim(),
        notes:         document.getElementById('s-notes').value.trim(),
    };

    if (!payload.full_name || !payload.email || !payload.phone || !payload.vehicle_plate) {
        showToast('Please fill in all required fields.', 'error'); return;
    }

    const method = id ? 'PUT' : 'POST';
    const res    = await fetch('/parking-app/api/subscribers.php', {
        method,
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.success) { closeModal('sub-modal'); loadTable(currentPage); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

// ── Delete ──
async function deleteSub(id) {
    if (!confirm('Delete this subscriber? This action cannot be undone.')) return;
    const res  = await fetch('/parking-app/api/subscribers.php', {
        method: 'DELETE',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ id })
    });
    const data = await res.json();
    if (data.success) { loadTable(currentPage); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

// ── History Panel ──
async function openHistory(id, name) {
    document.getElementById('panel-name').textContent = name;
    document.getElementById('panel-body').innerHTML = '<div class="spinner" style="margin:40px auto;display:block;"></div>';
    document.getElementById('history-panel').classList.add('open');
    document.getElementById('panel-overlay').style.display = 'block';

    const res  = await fetch(`/parking-app/api/subscribers.php?history=${id}`);
    const data = await res.json();

    let html = '<h4 style="font-family:Syne,sans-serif;margin:0 0 12px;">Subscriptions</h4>';
    if (!data.subscriptions?.length) { html += '<p style="color:var(--txt-dim);font-size:.85rem;">No subscriptions.</p>'; }
    else {
        html += data.subscriptions.map(s => `
            <div style="background:var(--surface-2);border:1px solid var(--border);border-radius:8px;padding:12px;margin-bottom:8px;">
                <div style="display:flex;justify-content:space-between;align-items:center;">
                    <span style="font-weight:600;">Spot ${escHtml(s.spot_code)} — ${s.type}</span>
                    <span class="badge ${s.status==='active'?'badge-green':s.status==='expired'?'badge-red':'badge-gray'}">${s.status}</span>
                </div>
                <div style="color:var(--txt-muted);font-size:.78rem;margin-top:4px;">${s.start_date} → ${s.end_date}</div>
            </div>`).join('');
    }

    html += '<hr class="divider"><h4 style="font-family:Syne,sans-serif;margin:0 0 12px;">Payments</h4>';
    if (!data.payments?.length) { html += '<p style="color:var(--txt-dim);font-size:.85rem;">No payments.</p>'; }
    else {
        html += data.payments.map(p => `
            <div style="display:flex;justify-content:space-between;align-items:center;padding:8px 0;border-bottom:1px solid var(--border);">
                <div>
                    <div style="font-size:.85rem;font-weight:600;">${p.invoice_number || 'Pending'}</div>
                    <div style="color:var(--txt-muted);font-size:.75rem;">${p.method} · ${p.created_at?.slice(0,10)}</div>
                </div>
                <div style="text-align:right;">
                    <div style="font-weight:700;color:var(--green);">${parseFloat(p.amount).toFixed(2)} MAD</div>
                    <span class="badge ${p.status==='paid'?'badge-green':p.status==='pending'?'badge-amber':'badge-red'}">${p.status}</span>
                </div>
            </div>`).join('');
    }

    document.getElementById('panel-body').innerHTML = html;
}

function closePanel() {
    document.getElementById('history-panel').classList.remove('open');
    document.getElementById('panel-overlay').style.display = 'none';
}

function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = `flash flash-${type}`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => { t.classList.add('flash-hide'); setTimeout(() => t.remove(), 400); }, 3500);
}

document.getElementById('search-input').addEventListener('input', function() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => loadTable(1), 350);
});

document.getElementById('sub-modal').addEventListener('click', e => { if (e.target === e.currentTarget) closeModal('sub-modal'); });

loadTable(1);
</script>
</body>
</html>
