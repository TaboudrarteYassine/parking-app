<?php
/**
 * users.php — Admin only user management
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin');

$pageTitle = 'User Management';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">System Users</div>
        <button class="btn btn-primary" onclick="openAddModal()">+ Add User</button>
    </div>

    <div class="page-content">
        <div class="card">
            <div class="card-body" style="padding:0;">
                <div class="table-wrapper">
                    <table>
                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Email</th>
                                <th>Role</th>
                                <th>Status</th>
                                <th>Last Login</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody id="users-tbody">
                            <tr><td colspan="6"><div class="empty-state"><div class="spinner" style="margin:0 auto;"></div></div></td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Add/Edit User Modal -->
<div class="modal-overlay" id="user-modal">
    <div class="modal" style="max-width:440px;">
        <div class="modal-header">
            <div class="modal-title" id="modal-title">Add User</div>
            <button class="modal-close" onclick="closeModal('user-modal')">✕</button>
        </div>
        <div class="modal-body">
            <input type="hidden" id="u-id">
            <div class="form-group">
                <label class="form-label">Full Name *</label>
                <input type="text" id="u-name" class="form-control" placeholder="Admin Name">
            </div>
            <div class="form-group">
                <label class="form-label">Email Address *</label>
                <input type="email" id="u-email" class="form-control" placeholder="admin@example.com">
            </div>
            <div class="form-group">
                <label class="form-label">Role *</label>
                <select id="u-role" class="form-control">
                    <option value="admin">Admin</option>
                    <option value="agent">Agent</option>
                    <option value="subscriber">Subscriber</option>
                </select>
            </div>
            <div class="form-group" style="margin-top:8px;">
                <label class="form-label">Password <span id="pw-req" style="color:var(--txt-dim);font-weight:normal;font-size:.75rem;">(* Required for new users)</span></label>
                <input type="password" id="u-password" class="form-control" placeholder="••••••••">
            </div>
        </div>
        <div class="modal-footer">
            <button class="btn btn-secondary" onclick="closeModal('user-modal')">Cancel</button>
            <button class="btn btn-primary" onclick="saveUser()">Save User</button>
        </div>
    </div>
</div>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;
const currentUserId = <?= (int)$_SESSION['user_id'] ?>;

function closeModal(id) { document.getElementById(id).classList.remove('open'); }
function openModal(id)  { document.getElementById(id).classList.add('open'); }

function escHtml(s) { return String(s||'').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;'); }

async function loadTable() {
    const res  = await fetch('/parking-app/api/users.php');
    const data = await res.json();
    const rows = data.data || [];
    const tbody = document.getElementById('users-tbody');

    const roleBadge = { admin: 'badge-amber', agent: 'badge-blue', subscriber: 'badge-gray' };

    tbody.innerHTML = rows.map(u => {
        const isSelf = parseInt(u.id) === currentUserId;
        return `<tr>
            <td style="font-weight:600;">${escHtml(u.name)} ${isSelf ? '<span style="color:var(--txt-dim);font-size:.75rem;font-weight:normal;">(You)</span>' : ''}</td>
            <td>${escHtml(u.email)}</td>
            <td><span class="badge ${roleBadge[u.role]||'badge-gray'}">${u.role}</span></td>
            <td><span class="badge ${u.status==='active'?'badge-green':'badge-red'}">${u.status}</span></td>
            <td style="font-size:.85rem;color:var(--txt-muted);">${u.last_login ? u.last_login.slice(0,16).replace('T',' ') : 'Never'}</td>
            <td>
                <div style="display:flex;gap:6px;">
                    <button class="btn btn-secondary btn-sm" onclick="openEdit(${u.id})">Edit</button>
                    ${!isSelf ? `
                        <button class="btn ${u.status==='active'?'btn-danger':'btn-success'} btn-sm" onclick="toggleStatus(${u.id})">
                            ${u.status==='active' ? 'Deactivate' : 'Activate'}
                        </button>
                    ` : ''}
                </div>
            </td>
        </tr>`;
    }).join('');
}

function openAddModal() {
    document.getElementById('modal-title').textContent = 'Add User';
    document.getElementById('u-id').value = '';
    ['u-name','u-email','u-password'].forEach(id => document.getElementById(id).value = '');
    document.getElementById('u-role').value = 'agent';
    document.getElementById('pw-req').textContent = '(* Required)';
    openModal('user-modal');
}

async function openEdit(id) {
    const res  = await fetch(`/parking-app/api/users.php?id=${id}`);
    const data = await res.json();
    const u    = data.data;
    if(!u) return;

    document.getElementById('modal-title').textContent = 'Edit User';
    document.getElementById('u-id').value       = u.id;
    document.getElementById('u-name').value     = u.name;
    document.getElementById('u-email').value    = u.email;
    document.getElementById('u-role').value     = u.role;
    document.getElementById('u-password').value = '';
    document.getElementById('pw-req').textContent = '(Leave blank to keep current)';
    openModal('user-modal');
}

async function saveUser() {
    const id = document.getElementById('u-id').value;
    const payload = {
        id:       id ? parseInt(id) : undefined,
        name:     document.getElementById('u-name').value.trim(),
        email:    document.getElementById('u-email').value.trim(),
        role:     document.getElementById('u-role').value,
        password: document.getElementById('u-password').value
    };

    if (!payload.name || !payload.email || (!id && !payload.password)) {
        showToast('Please fill required fields.', 'error'); return;
    }

    const method = id ? 'PUT' : 'POST';
    const res  = await fetch('/parking-app/api/users.php', {
        method,
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if (data.success) { closeModal('user-modal'); loadTable(); showToast(data.message, 'success'); }
    else showToast(data.message, 'error');
}

async function toggleStatus(id) {
    if (!confirm('Toggle user status?')) return;
    const res  = await fetch('/parking-app/api/users.php', {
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
    setTimeout(() => { t.classList.add('flash-hide'); setTimeout(() => t.remove(), 400); }, 3500);
}

document.querySelectorAll('.modal-overlay').forEach(m => m.addEventListener('click', e => { if(e.target===m) closeModal(m.id); }));
loadTable();
</script>
</body>
</html>
