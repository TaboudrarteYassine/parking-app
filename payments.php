<?php
/**
 * payments.php — Payments history and recording
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin', 'agent');

$db = getDB();

// Active subscriptions for dropdown
$activeSubs = $db->query(
    "SELECT sub.id, s.full_name, sp.code AS spot_code, sub.type, sub.price
     FROM subscriptions sub
     JOIN subscribers s ON s.id = sub.subscriber_id
     JOIN spots sp      ON sp.id = sub.spot_id
     WHERE sub.status = 'active'
     ORDER BY s.full_name"
)->fetchAll();

$pageTitle = 'Payments';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">Payments</div>
        <div style="display:flex;gap:10px;align-items:center;">
            <input type="date" id="filter-from" class="form-control" style="width:145px;">
            <input type="date" id="filter-to"   class="form-control" style="width:145px;">
            <select id="filter-method" class="form-control" style="width:120px;">
                <option value="">All Methods</option>
                <option value="cash">Cash</option>
                <option value="card">Card</option>
                <option value="transfer">Transfer</option>
            </select>
            <select id="filter-status" class="form-control" style="width:120px;">
                <option value="">All Status</option>
                <option value="paid">Paid</option>
                <option value="pending">Pending</option>
                <option value="failed">Failed</option>
            </select>
            <button class="btn btn-primary" onclick="openAddModal()">+ Record Payment</button>
        </div>
    </div>

    <div class="page-content">

        <!-- Summary Totals -->
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-bottom:20px;" id="summary-cards">
            <div class="stat-card green">
                <div class="stat-label">Paid This Month</div>
                <div class="stat-value" id="s-paid" style="font-size:1.5rem;">—</div>
            </div>
            <div class="stat-card amber">
                <div class="stat-label">Pending Payments</div>
                <div class="stat-value" id="s-pending">—</div>
            </div>
            <div class="stat-card accent">
                <div class="stat-label">Collection Rate</div>
                <div class="stat-value" id="s-rate">—</div>
            </div>
        </div>

        <div class="card">
            <div class="card-body" style="padding:0;">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Invoice #</th>
                                <th>Subscriber</th>
                                <th>Amount</th>
                                <th>Method</th>
                                <th>Date</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="pay-tbody">
                            <tr><td colspan="7"><div class="empty-state"><div class="spinner" style="margin:0 auto;"></div></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Record Payment Modal -->
<div class="modal-overlay" id="pay-modal">
    <div class="modal">
        <div class="modal-header">
            <div class="modal-title">Record Payment</div>
            <button class="modal-close" onclick="closeModal('pay-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label class="form-label">Subscription *</label>
                <select id="p-sub" class="form-control" onchange="fillAmount()">
                    <option value="">Select subscription…</option>
                    <?php foreach ($activeSubs as $sub): ?>
                    <option value="<?= $sub['id'] ?>" data-price="<?= $sub['price'] ?>">
                        <?= htmlspecialchars($sub['full_name']) ?> — Spot <?= htmlspecialchars($sub['spot_code']) ?> (<?= $sub['type'] ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;">
                <div class="form-group">
                    <label class="form-label">Amount (MAD) *</label>
                    <input type="number" id="p-amount" class="form-control" step="0.01" min="0" placeholder="0.00">
                </div>
                <div class="form-group">
                    <label class="form-label">Method *</label>
                    <select id="p-method" class="form-control">
                        <option value="cash">Cash</option>
                        <option value="card">Card</option>
                        <option value="transfer">Transfer</option>
                    </select>
                </div>
            </div>
            <div class="form-group">
                <label class="form-label">Status</label>
                <select id="p-status" class="form-control">
                    <option value="paid">Paid (auto-generate invoice)</option>
                    <option value="pending">Pending</option>
                    <option value="failed">Failed</option>
                </select>
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('pay-modal')">Cancel</button>
            <button class="btn btn-primary" onclick="savePayment()">Record Payment</button>
        </div>
    </div>
</div>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function openAddModal() { document.getElementById('p-sub').value=''; document.getElementById('p-amount').value=''; openModal('pay-modal'); }

function fillAmount() {
    const sel = document.getElementById('p-sub');
    const opt = sel.options[sel.selectedIndex];
    document.getElementById('p-amount').value = opt?.dataset?.price || '';
}

async function loadSummary() {
    const res  = await fetch('/parking-app/api/payments.php?summary=1');
    const data = await res.json();
    const d    = data.data || {};
    document.getElementById('s-paid').textContent    = parseFloat(d.paid_month||0).toLocaleString('fr-MA',{minimumFractionDigits:2}) + ' MAD';
    document.getElementById('s-pending').textContent = d.pending_count || 0;
    const rate = d.total_count > 0 ? Math.round((d.paid_count / d.total_count) * 100) : 0;
    document.getElementById('s-rate').textContent    = rate + '%';
}

async function loadTable() {
    const from   = document.getElementById('filter-from').value;
    const to     = document.getElementById('filter-to').value;
    const method = document.getElementById('filter-method').value;
    const status = document.getElementById('filter-status').value;

    let url = '/parking-app/api/payments.php?1=1';
    if (from)   url += `&date_from=${from}`;
    if (to)     url += `&date_to=${to}`;
    if (method) url += `&method=${method}`;
    if (status) url += `&status=${status}`;

    const res  = await fetch(url);
    const data = await res.json();
    const rows = data.data || [];
    const tbody = document.getElementById('pay-tbody');

    const methodBadge = { cash:'badge-amber', card:'badge-blue', transfer:'badge-green' };
    const statBadge   = { paid:'badge-green', pending:'badge-amber', failed:'badge-red' };

    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="7"><div class="empty-state"><div class="empty-icon">💳</div><div class="empty-text">No payments found</div></div></td></tr>`;
        return;
    }

    tbody.innerHTML = rows.map(p => `
        <tr>
            <td style="font-family:monospace;font-size:.82rem;color:var(--accent);">${p.invoice_number || '—'}</td>
            <td>
                <div style="font-weight:600;">${escHtml(p.subscriber_name)}</div>
                <div style="color:var(--txt-dim);font-size:.75rem;">${p.sub_type}</div>
            </td>
            <td style="font-weight:700;color:var(--green);">${parseFloat(p.amount).toFixed(2)} MAD</td>
            <td><span class="badge ${methodBadge[p.method]||'badge-gray'}">${p.method}</span></td>
            <td style="font-size:.82rem;color:var(--txt-muted);">${p.created_at?.slice(0,10) || '—'}</td>
            <td><span class="badge ${statBadge[p.status]||'badge-gray'}">${p.status}</span></td>
            <td>
                <div style="display:flex;gap:6px;">
                    ${p.status !== 'paid' ? `<button class="btn btn-success btn-sm" onclick="markPaid(${p.id})">Mark Paid</button>` : ''}
                    ${p.invoice_number ? `<a href="/parking-app/exports/invoice.php?id=${p.id}" target="_blank" class="btn btn-secondary btn-sm">📄 Invoice</a>` : ''}
                </div>
            </td>
        </tr>`).join('');
}

async function savePayment() {
    const payload = {
        subscription_id: parseInt(document.getElementById('p-sub').value),
        amount:          parseFloat(document.getElementById('p-amount').value),
        method:          document.getElementById('p-method').value,
        status:          document.getElementById('p-status').value,
    };
    if (!payload.subscription_id || !payload.amount) { showToast('Fill all required fields.', 'error'); return; }
    const res  = await fetch('/parking-app/api/payments.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.success) { closeModal('pay-modal'); loadTable(); loadSummary(); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

async function markPaid(id) {
    if (!confirm('Mark this payment as paid?')) return;
    const res  = await fetch('/parking-app/api/payments.php', {
        method: 'PATCH',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ id })
    });
    const data = await res.json();
    if (data.success) { loadTable(); loadSummary(); showToast(data.message + ' Invoice: ' + data.invoice_number, 'success'); }
    else showToast(data.message, 'error');
}

function escHtml(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = `flash flash-${type}`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => { t.classList.add('flash-hide'); setTimeout(() => t.remove(), 400); }, 4000);
}

['filter-from','filter-to','filter-method','filter-status'].forEach(id =>
    document.getElementById(id).addEventListener('change', loadTable)
);
document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if(e.target===m) m.classList.remove('open'); }));

loadSummary();
loadTable();
</script>
</body>
</html>
