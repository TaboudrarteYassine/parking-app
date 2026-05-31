<?php
/**
 * settings.php — Admin only
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/csrf.php';

requireAuth('admin');

$pageTitle = 'Settings';
require_once __DIR__ . '/includes/header.php';
?>
<div class="app-layout">
<?php require_once __DIR__ . '/includes/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="topbar-title">System Settings</div>
    </div>

    <div class="page-content" style="max-width:800px;">

        <div class="card" style="margin-bottom:24px;">
            <div class="card-header"><div class="card-title">General Information</div></div>
            <div class="card-body">
                <form id="settings-general">
                    <div class="form-group" style="margin-bottom:16px;">
                        <label class="form-label">Parking Name</label>
                        <input type="text" id="parking_name" class="form-control">
                    </div>
                    <div class="form-group" style="margin-bottom:16px;">
                        <label class="form-label">Parking Address</label>
                        <textarea id="parking_address" class="form-control"></textarea>
                    </div>
                    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
                        <div class="form-group">
                            <label class="form-label">Hourly Rate (Sessions)</label>
                            <input type="number" step="0.01" id="hourly_rate" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Currency</label>
                            <input type="text" id="currency" class="form-control" value="MAD" readonly style="opacity:0.7;">
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <div class="card" style="margin-bottom:24px;">
            <div class="card-header"><div class="card-title">Subscription Pricing</div></div>
            <div class="card-body">
                <form id="settings-pricing">
                    <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:16px;">
                        <div class="form-group">
                            <label class="form-label">Monthly Price</label>
                            <input type="number" step="0.01" id="price_monthly" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Quarterly Price</label>
                            <input type="number" step="0.01" id="price_quarterly" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Annual Price</label>
                            <input type="number" step="0.01" id="price_annual" class="form-control">
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <button class="btn btn-primary btn-lg" onclick="saveSettings()" style="width:100%;justify-content:center;">💾 Save All Settings</button>

    </div>
</div>
</div>

<script>
const csrf = document.querySelector('meta[name="csrf-token"]').content;

async function loadSettings() {
    const res = await fetch('/parking-app/api/settings.php');
    const data = await res.json();
    if(data.success) {
        document.getElementById('parking_name').value    = data.settings.parking_name || '';
        document.getElementById('parking_address').value = data.settings.parking_address || '';
        document.getElementById('hourly_rate').value     = data.settings.hourly_rate || '';
        document.getElementById('currency').value        = data.settings.currency || 'MAD';

        document.getElementById('price_monthly').value   = data.pricing.monthly || '';
        document.getElementById('price_quarterly').value = data.pricing.quarterly || '';
        document.getElementById('price_annual').value    = data.pricing.annual || '';
    }
}

async function saveSettings() {
    const payload = {
        parking_name:    document.getElementById('parking_name').value,
        parking_address: document.getElementById('parking_address').value,
        hourly_rate:     document.getElementById('hourly_rate').value,
        price_monthly:   document.getElementById('price_monthly').value,
        price_quarterly: document.getElementById('price_quarterly').value,
        price_annual:    document.getElementById('price_annual').value
    };

    const res = await fetch('/parking-app/api/settings.php', {
        method: 'PUT',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify(payload)
    });
    const data = await res.json();
    if(data.success) {
        const t = document.createElement('div');
        t.className = 'flash flash-success';
        t.textContent = data.message;
        document.body.appendChild(t);
        setTimeout(() => { t.classList.add('flash-hide'); setTimeout(()=>t.remove(),400); }, 3500);
    } else {
        alert(data.message);
    }
}

loadSettings();
</script>
</body>
</html>
