<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Supplier Form';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
    <title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>
    <link rel="icon" href="assets/images/favicon.ico?v=1">
    <link rel="manifest" href="manifest.webmanifest?v=4">
    <?php render_frontend_config_script(); ?>
    <script src="assets/js/runtime.js"></script>
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head>
<body>
<div class="app-shell">
    <?php require __DIR__ . '/include/sidebar.php'; ?>
    <main class="main-stage">
        <?php require __DIR__ . '/include/topbar.php'; ?>
        <section class="page-content">
            <script src="assets/js/toaster.js"></script>
            <script src="assets/js/app.js"></script>
            <script src="assets/js/theme.js"></script>
            <script src="assets/js/layout.js"></script>
            <script src="assets/js/global-select.js"></script>
            <script src="assets/js/validation.js"></script>

            <div class="page-head">
                <div>
                    <h1 id="pageHeading">Add Supplier</h1>
                    <p>Maintain supplier contact, GST, address, bank and opening balance details.</p>
                </div>
                <a class="btn btn-outline-secondary" href="supplier-list.php"><i data-lucide="list"></i> Supplier List</a>
            </div>

            <div class="card form-card">
    <form id="supplierForm" novalidate>
<div class="card-header d-flex align-items-start gap-2">
        <span class="kpi-icon blue" aria-hidden="true"><i data-lucide="contact-round"></i></span>
        <div><h2>Basic Details</h2><p>Supplier identity, contact and GST registration.</p></div>
    </div>
    <div class="card-body">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            <div class="col"><div class="field">
        <label class="form-label" for="supplier_code">Supplier Code</label>
        <input class="form-control" id="supplier_code" name="supplier_code" type="text" placeholder="Assigned on save" readonly>
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="supplier_name">Supplier Name <span class="required-mark">*</span></label>
        <input class="form-control" id="supplier_name" name="supplier_name" type="text" maxlength="150" required placeholder="Enter supplier or company name" autocomplete="organization">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="mobile">Mobile <span class="required-mark">*</span></label>
        <input class="form-control" id="mobile" name="mobile" type="text" maxlength="10" required placeholder="10-digit mobile number" inputmode="numeric" data-validation="mobile" autocomplete="tel">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="alternate_mobile">Alternate Mobile</label>
        <input class="form-control" id="alternate_mobile" name="alternate_mobile" type="text" maxlength="10" placeholder="Optional alternate number" inputmode="numeric" data-validation="mobile">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="email">Email</label>
        <input class="form-control" id="email" name="email" type="text" maxlength="190" placeholder="name@example.com" data-validation="email" autocomplete="email">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="supplier_type">Supplier Type</label>
        <input class="form-control" id="supplier_type" name="supplier_type" type="text" maxlength="50" placeholder="e.g. Wholesaler, Manufacturer">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="gstin">GSTIN</label>
        <input class="form-control" id="gstin" name="gstin" type="text" maxlength="15" placeholder="15-character GSTIN" data-validation="gst" style="text-transform:uppercase">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="pan">PAN</label>
        <input class="form-control" id="pan" name="pan" type="text" maxlength="10" placeholder="10-character PAN" data-validation="pan" style="text-transform:uppercase">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="status">Status</label>
        <select class="form-select" id="status" name="status"><option value="1">Active</option><option value="0">Inactive</option></select>
        
    </div></div>
        </div>
    </div><div class="card-header d-flex align-items-start gap-2">
        <span class="kpi-icon blue" aria-hidden="true"><i data-lucide="map-pin"></i></span>
        <div><h2>Address</h2><p>Registered and delivery address information.</p></div>
    </div>
    <div class="card-body">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            <div class="col-md-6 col-xl-6"><div class="field">
        <label class="form-label" for="address_line1">Address Line 1</label>
        <input class="form-control" id="address_line1" name="address_line1" type="text" maxlength="255" placeholder="Street / door number">
        
    </div></div><div class="col-md-6 col-xl-6"><div class="field">
        <label class="form-label" for="address_line2">Address Line 2</label>
        <input class="form-control" id="address_line2" name="address_line2" type="text" maxlength="255" placeholder="Area / landmark">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="city">City</label>
        <input class="form-control" id="city" name="city" type="text" maxlength="100" placeholder="City or town">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="state_name">State</label>
        <input class="form-control" id="state_name" name="state_name" type="text" maxlength="100" placeholder="e.g. Tamil Nadu">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="state_code">GST State Code</label>
        <input class="form-control" id="state_code" name="state_code" type="text" maxlength="2" placeholder="e.g. 33" inputmode="numeric">
        <div class="form-text">Use the registered GST state code.</div>
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="pincode">Pincode</label>
        <input class="form-control" id="pincode" name="pincode" type="text" maxlength="6" placeholder="6-digit PIN" inputmode="numeric">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="country">Country</label>
        <input class="form-control" id="country" name="country" type="text" maxlength="100" value="India">
        
    </div></div>
        </div>
    </div><div class="card-header d-flex align-items-start gap-2">
        <span class="kpi-icon blue" aria-hidden="true"><i data-lucide="wallet"></i></span>
        <div><h2>Credit &amp; Opening Balance</h2><p>Opening payable or advance and credit terms.</p></div>
    </div>
    <div class="card-body">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            <div class="col"><div class="field">
        <label class="form-label" for="opening_balance">Opening Balance (₹)</label>
        <input class="form-control" id="opening_balance" name="opening_balance" type="text" value="0.00" inputmode="decimal" data-validation="decimal">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="opening_balance_type">Opening Balance Type</label>
        <select class="form-select" id="opening_balance_type" name="opening_balance_type"><option value="1">Payable (Cr)</option><option value="2">Advance Paid (Dr)</option></select>
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="credit_limit">Credit Limit (₹)</label>
        <input class="form-control" id="credit_limit" name="credit_limit" type="text" value="0.00" inputmode="decimal" data-validation="decimal">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="credit_days">Credit Days</label>
        <input class="form-control" id="credit_days" name="credit_days" type="text" value="0" inputmode="numeric">
        
    </div></div><div class="col-md-12 col-xl-8"><div class="field">
        <label class="form-label" for="payment_terms">Payment Terms</label>
        <input class="form-control" id="payment_terms" name="payment_terms" type="text" maxlength="255" placeholder="e.g. 30 days from invoice date">
        
    </div></div>
        </div>
    </div><div class="card-header d-flex align-items-start gap-2">
        <span class="kpi-icon blue" aria-hidden="true"><i data-lucide="landmark"></i></span>
        <div><h2>Bank &amp; Contact Information</h2><p>Payment account and day-to-day supplier contacts.</p></div>
    </div>
    <div class="card-body">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            <div class="col"><div class="field">
        <label class="form-label" for="account_holder_name">Account Holder</label>
        <input class="form-control" id="account_holder_name" name="account_holder_name" type="text" maxlength="150" placeholder="Account holder name">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="bank_name">Bank Name</label>
        <input class="form-control" id="bank_name" name="bank_name" type="text" maxlength="150" placeholder="Bank name">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="account_number">Account Number</label>
        <input class="form-control" id="account_number" name="account_number" type="text" maxlength="100" placeholder="Bank account number">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="ifsc_code">IFSC Code</label>
        <input class="form-control" id="ifsc_code" name="ifsc_code" type="text" maxlength="11" placeholder="e.g. SBIN0001234" style="text-transform:uppercase">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="bank_branch">Bank Branch</label>
        <input class="form-control" id="bank_branch" name="bank_branch" type="text" maxlength="150" placeholder="Branch name">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="upi_id">UPI ID</label>
        <input class="form-control" id="upi_id" name="upi_id" type="text" maxlength="150" placeholder="name@bank">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="contact_person">Contact Person</label>
        <input class="form-control" id="contact_person" name="contact_person" type="text" maxlength="150" placeholder="Contact person">
        
    </div></div><div class="col"><div class="field">
        <label class="form-label" for="contact_mobile">Contact Mobile</label>
        <input class="form-control" id="contact_mobile" name="contact_mobile" type="text" maxlength="10" placeholder="10-digit contact number" inputmode="numeric">
        
    </div></div><div class="col-12"><div class="field">
    <label class="form-label" for="notes">Notes</label>
    <textarea class="form-control" id="notes" name="notes" rows="3" maxlength="1000" placeholder="Additional supplier information (optional)"></textarea>
</div></div>
        </div>
    </div><div class="card-footer">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2">
            <small class="text-body-secondary">Fields marked <span class="required-mark">*</span> are required.</small>
            <div class="buttons">
                <a class="btn btn-outline-secondary" href="supplier-list.php">Cancel</a>
                <button id="saveSupplier" type="submit" class="btn btn-primary" disabled><i data-lucide="save"></i><span id="saveText">Save Supplier</span></button>
            </div>
        </div>
    </div>
    </form>
</div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script src="assets/js/appearance.js"></script>
<script>
(function () {
    "use strict";
    var form = document.getElementById('supplierForm');
    var save = document.getElementById('saveSupplier');
    var saveText = document.getElementById('saveText');
    var ref = new URLSearchParams(location.search).get('ref') || '';
    var edit = ref.length > 0;
    var actions = [];
    var fields = [
        'supplier_name','mobile','alternate_mobile','email','gstin','pan','supplier_type',
        'address_line1','address_line2','city','state_name','state_code','pincode','country',
        'opening_balance','opening_balance_type','credit_limit','credit_days','payment_terms',
        'account_holder_name','bank_name','account_number','ifsc_code','bank_branch','upi_id',
        'contact_person','contact_mobile','notes','status'
    ];
    var has = function (id) { return actions.indexOf(id) !== -1; };
    var field = function (name) { return form.elements.namedItem(name); };
    function populate(data) {
        field('supplier_code').value = data.supplier_code || '';
        fields.forEach(function (name) {
            var el = field(name);
            if (!el || data[name] === null || data[name] === undefined) return;
            el.value = String(data[name]);
        });
        var currentStatus = Number(data.status) === 1 ? 1 : 0;
        field('status').disabled = !(has(currentStatus === 1 ? 28 : 27));
    }
    async function initialize() {
        try {
            var options = await App.api('api/suppliers.php?options=1');
            actions = (options.data.allowed_actions || []).map(Number);
            if (edit) {
                if (!has(3)) throw new Error('You do not have permission to edit suppliers.');
                document.getElementById('pageHeading').textContent = 'Edit Supplier';
                saveText.textContent = 'Update Supplier';
                var existing = await App.api('api/suppliers.php?ref=' + encodeURIComponent(ref));
                actions = (existing.data.allowed_actions || actions).map(Number);
                populate(existing.data.supplier || {});
            } else {
                if (!has(2)) throw new Error('You do not have permission to create suppliers.');
                field('supplier_code').value = options.data.next_supplier_code || 'Assigned on save';
                field('status').disabled = !has(28);
            }
            save.disabled = false;
        } catch (error) {
            App.showError(error, 'Unable to load Supplier Master.');
        }
        if (window.lucide) window.lucide.createIcons();
    }
    field('gstin').addEventListener('blur', function () {
        var val = String(this.value || '').trim().toUpperCase();
        this.value = val;
        if (val.length === 15) {
            if (!field('state_code').value.trim()) field('state_code').value = val.slice(0,2);
            if (!field('pan').value.trim()) field('pan').value = val.slice(2,12);
        }
    });
    form.addEventListener('submit', async function (event) {
        event.preventDefault();
        if (save.disabled) return;
        if (window.Validation && typeof Validation.validateForm === 'function' && !Validation.validateForm(form)) return;
        var payload = {};
        fields.forEach(function (name) { payload[name] = field(name).value.trim(); });
        payload.status = Number(payload.status);
        payload.opening_balance_type = Number(payload.opening_balance_type);
        payload.credit_days = Number(payload.credit_days || 0);
        if (!/^[6-9][0-9]{9}$/.test(payload.mobile)) {
            showToast('Enter a valid 10 digit supplier mobile number.', {type:'danger', duration:3});
            field('mobile').focus(); return;
        }
        if (!payload.supplier_name) {
            showToast('Supplier name is required.', {type:'danger', duration:3});
            field('supplier_name').focus(); return;
        }
        if (edit) payload.ref = ref;
        save.disabled = true;
        saveText.textContent = edit ? 'Updating...' : 'Saving...';
        try {
            var result = await App.api('api/suppliers.php', {method: edit ? 'PUT' : 'POST', body:payload});
            showToast(result.message || (edit ? 'Supplier updated.' : 'Supplier created.'), {type:'success', duration:3});
            location.href = 'supplier-list.php';
        } catch (error) {
            App.showError(error, 'Unable to save supplier.');
            save.disabled = false;
            saveText.textContent = edit ? 'Update Supplier' : 'Save Supplier';
        }
    });
    initialize();
})();
</script>
</body>
</html>
