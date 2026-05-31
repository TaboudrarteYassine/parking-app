<?php
/**
 * sessions.php — Hourly parking sessions
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin', 'agent');

$db        = getDB();
$freeSpots = $db->query(
    "SELECT s.id, s.code, l.name AS level_name FROM spots s JOIN levels l ON l.id=s.level_id WHERE s.status='free' ORDER BY l.id, s.code"
)->fetchAll();
$hourlyRate = getSetting('hourly_rate', '15');

$pageTitle = 'Hourly Sessions';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">Hourly Sessions</div>
        <div style="display:flex;gap:10px;align-items:center;">
            <input type="date" id="filter-from" class="form-control" style="width:145px;">
            <input type="date" id="filter-to"   class="form-control" style="width:145px;">
            <select id="filter-paid" class="form-control" style="width:120px;">
                <option value="">All</option>
                <option value="1">Paid</option>
                <option value="0">Unpaid</option>
            </select>
            <button class="btn btn-secondary btn-sm" onclick="loadTable(true)">Active Only</button>
            <button class="btn btn-primary" onclick="openEntryModal()">+ New Entry</button>
        </div>
    </div>

    <div class="page-content">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
            <div style="color:var(--txt-muted);font-size:.85rem;">Hourly rate: <strong style="color:var(--accent);"><?= htmlspecialchars($hourlyRate) ?> MAD/hr</strong></div>
        </div>

        <div class="card">
            <div class="card-body" style="padding:0;">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Spot</th>
                                <th>Vehicle Plate</th>
                                <th>Entry Time</th>
                                <th>Exit Time</th>
                                <th>Duration</th>
                                <th>Amount</th>
                                <th>Paid</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="sess-tbody">
                            <tr><td colspan="8"><div class="empty-state"><div class="spinner" style="margin:0 auto;"></div></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<!-- New Entry Modal -->
<div class="modal-overlay" id="entry-modal">
    <div class="modal" style="max-width:420px;">
        <div class="modal-header">
            <div class="modal-title">Register Entry</div>
            <button class="modal-close" onclick="closeModal('entry-modal')">✕</button>
        </div>
        <div class="modal-body">
            <div class="form-group">
                <label class="form-label">Free Spot *</label>
                <select id="e-spot" class="form-control">
                    <option value="">Select spot…</option>
                    <?php foreach ($freeSpots as $sp): ?>
                    <option value="<?= $sp['id'] ?>"><?= htmlspecialchars($sp['code']) ?> — <?= htmlspecialchars($sp['level_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Vehicle Plate *</label>
                <input type="text" id="e-plate" class="form-control" placeholder="12345-A-1">
            </div>
            <div class="form-group">
                <label class="form-label">Entry Time</label>
                <input type="datetime-local" id="e-time" class="form-control" value="<?= date('Y-m-d\TH:i') ?>">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('entry-modal')">Cancel</button>
            <button class="btn btn-primary" onclick="registerEntry()">Register Entry</button>
        </div>
    </div>
</div>

<!-- Exit Modal -->
<div class="modal-overlay" id="exit-modal">
    <div class="modal" style="max-width:420px;">
        <div class="modal-header">
            <div class="modal-title">Register Exit</div>
            <button class="modal-close" onclick="closeModal('exit-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="x-id">
            <div id="x-info" style="background:var(--surface-2);border-radius:8px;padding:14px;margin-bottom:4px;font-size:.875rem;"></div>
            <div class="form-group">
                <label class="form-label">Exit Time</label>
                <input type="datetime-local" id="x-time" class="form-control" value="<?= date('Y-m-d\TH:i') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Payment Status</label>
                <select id="x-paid" class="form-control">
                    <option value="1">Paid</option>
                    <option value="0">Unpaid</option>
                </select>
            </div>
            <div id="x-estimate" style="background:var(--green-dim);border:1px solid rgba(52,211,153,.3);border-radius:8px;padding:12px;font-size:.875rem;color:var(--green);display:none;"></div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('exit-modal')">Cancel</button>
            <button class="btn btn-success" onclick="registerExit()">Confirm Exit</button>
        </div>
    </div>
</div>

<script>
const csrf       = document.querySelector('meta[name="csrf-token"]').content;
const hourlyRate = <?= (float)$hourlyRate ?>;
let showActive   = false;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }
function openEntryModal() { openModal('entry-modal'); }

function escHtml(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

function fmtDuration(minutes) {
    if (!minutes) return '—';
    const h = Math.floor(minutes / 60), m = minutes % 60;
    return h > 0 ? `${h}h ${m}m` : `${m}m`;
}

async function loadTable(activeOnly = false) {
    showActive = activeOnly;
    const from   = document.getElementById('filter-from').value;
    const to     = document.getElementById('filter-to').value;
    const paid   = document.getElementById('filter-paid').value;

    let url = '/parking-app/api/sessions.php?1=1';
    if (activeOnly) url += '&active=1';
    if (from) url += `&date_from=${from}`;
    if (to)   url += `&date_to=${to}`;
    if (paid !== '') url += `&paid=${paid}`;

    const res  = await fetch(url);
    const data = await res.json();
    const rows = data.data || [];
    const tbody = document.getElementById('sess-tbody');

    if (!rows.length) {
        tbody.innerHTML = `<tr><td colspan="8"><div class="empty-state"><div class="empty-icon">🕐</div><div class="empty-text">No sessions found</div></div></td></tr>`;
        return;
    }

    tbody.innerHTML = rows.map(s => {
        const isOpen = !s.exit_time;
        return `<tr>
            <td>
                <code style="background:var(--surface-2);padding:2px 7px;border-radius:4px;font-size:.8rem;">${escHtml(s.spot_code)}</code>
                <div style="color:var(--txt-dim);font-size:.72rem;">${escHtml(s.level_name)}</div>
            </td>
            <td style="font-weight:600;">${escHtml(s.vehicle_plate)}</td>
            <td style="font-size:.82rem;">${s.entry_time?.slice(0,16).replace('T',' ') || '—'}</td>
            <td style="font-size:.82rem;">${isOpen ? '<span class="badge badge-green">Active</span>' : (s.exit_time?.slice(0,16).replace('T',' ') || '—')}</td>
            <td>${fmtDuration(s.duration_minutes)}</td>
            <td style="font-weight:600;color:${s.amount_charged ? 'var(--green)' : 'var(--txt-dim)'};">${s.amount_charged ? parseFloat(s.amount_charged).toFixed(2)+' MAD' : '—'}</td>
            <td>${s.paid ? '<span class="badge badge-green">Paid</span>' : '<span class="badge badge-amber">Unpaid</span>'}</td>
            <td>
                ${isOpen
                    ? `<button class="btn btn-primary btn-sm" onclick="openExitModal(${s.id},'${escHtml(s.vehicle_plate)}','${escHtml(s.spot_code)}','${s.entry_time}')">Register Exit</button>`
                    : '<span style="color:var(--txt-dim);font-size:.8rem;">Closed</span>'
                }
            </td>
        </tr>`;
    }).join('');
}

async function registerEntry() {
    const spotId = parseInt(document.getElementById('e-spot').value);
    const plate  = document.getElementById('e-plate').value.trim();
    const time   = document.getElementById('e-time').value;
    if (!spotId || !plate) { showToast('Spot and plate required.', 'error'); return; }

    const res  = await fetch('/parking-app/api/sessions.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ spot_id: spotId, vehicle_plate: plate, entry_time: time.replace('T',' ') })
    });
    const data = await res.json();
    if (data.success) { closeModal('entry-modal'); loadTable(); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

function openExitModal(id, plate, spotCode, entryTime) {
    document.getElementById('x-id').value = id;
    document.getElementById('x-info').innerHTML = `<div><strong>Vehicle:</strong> ${escHtml(plate)}</div><div><strong>Spot:</strong> ${escHtml(spotCode)}</div><div><strong>Entry:</strong> ${entryTime?.slice(0,16).replace('T',' ')}</div>`;

    // Live estimate
    function updateEstimate() {
        const exitVal = document.getElementById('x-time').value;
        if (!exitVal || !entryTime) return;
        const entry    = new Date(entryTime);
        const exit     = new Date(exitVal.replace('T',' '));
        const diffMins = Math.max(1, Math.round((exit - entry) / 60000));
        const amount   = ((diffMins / 60) * hourlyRate).toFixed(2);
        const h = Math.floor(diffMins/60), m = diffMins%60;
        const el = document.getElementById('x-estimate');
        el.style.display = 'block';
        el.textContent   = `Estimated: ${h > 0 ? h+'h ' : ''}${m}m → ${amount} MAD`;
    }

    document.getElementById('x-time').value = '<?= date('Y-m-d\TH:i') ?>';
    document.getElementById('x-time').addEventListener('input', updateEstimate);
    updateEstimate();
    openModal('exit-modal');
}

async function registerExit() {
    const id       = parseInt(document.getElementById('x-id').value);
    const exitTime = document.getElementById('x-time').value;
    const paid     = parseInt(document.getElementById('x-paid').value);
    if (!exitTime) { showToast('Exit time required.', 'error'); return; }

    const res  = await fetch('/parking-app/api/sessions.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ id, exit_time: exitTime.replace('T',' '), paid })
    });
    const data = await res.json();
    if (data.success) {
        closeModal('exit-modal');
        loadTable();
        showToast(`Exit registered. Duration: ${fmtDuration(data.duration)} — ${parseFloat(data.amount).toFixed(2)} MAD`, 'success');
    } else showToast(data.message, 'error');
}

function showToast(msg, type) {
    const t = document.createElement('div');
    t.className = `flash flash-${type}`;
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(() => { t.classList.add('flash-hide'); setTimeout(() => t.remove(), 400); }, 4500);
}

['filter-from','filter-to','filter-paid'].forEach(id =>
    document.getElementById(id).addEventListener('change', () => loadTable(showActive))
);
document.querySelectorAll('.modal-overlay').forEach(m =>
    m.addEventListener('click', e => { if(e.target===m) m.classList.remove('open'); })
);

loadTable();
</script>
</body>
</html>
