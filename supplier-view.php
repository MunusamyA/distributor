<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Supplier View';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
    <title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>
    <link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?>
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

            <div class="page-head">
                <div><h1>Supplier View</h1></div>
                <div class="buttons">
                    <a class="btn btn-outline-secondary" href="supplier-list.php"><i data-lucide="list"></i> Supplier List</a>
                    <a class="btn btn-primary" id="editLink" href="#" hidden><i data-lucide="pencil"></i> Edit Supplier</a>
                </div>
            </div>

            <div class="card">
                <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <div><h2 id="supplierTitle">Supplier</h2><p id="supplierCode">—</p></div>
                    <span id="supplierStatus" class="badge">—</span>
                </div>

                <div class="card-header"><div><h2>Basic Details</h2></div></div>
                <div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3" id="basicDetails"></div></div>

                <div class="card-header"><div><h2>Address</h2></div></div>
                <div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3" id="addressDetails"></div></div>

                <div class="card-header"><div><h2>Credit & Opening Balance</h2></div></div>
                <div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3" id="creditDetails"></div></div>

                <div class="card-header"><div><h2>Bank Details</h2></div></div>
                <div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3" id="bankDetails"></div></div>

                <div class="card-header"><div><h2>Other Details</h2></div></div>
                <div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3" id="otherDetails"></div></div>
            </div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>

<script>
(function () {
    "use strict";

    var ref = new URLSearchParams(window.location.search).get("ref") || "";
    var editLink = document.getElementById("editLink");

    function esc(value) {
        var div = document.createElement("div");
        div.textContent = value == null || value === "" ? "—" : String(value);
        return div.innerHTML;
    }

    function money(value) {
        return "₹" + Number(value || 0).toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function item(label, value) {
        return '<div class="col"><div class="small text-secondary mb-1">' + esc(label) + '</div><div class="fw-semibold text-break">' + esc(value) + '</div></div>';
    }

    function has(actions, id) {
        return (actions || []).map(Number).indexOf(Number(id)) !== -1;
    }

    async function loadSupplier() {
        if (!ref) {
            showToast("Supplier reference is missing.", { type: "danger", duration: 4 });
            return;
        }

        try {
            var response = await App.api("api/suppliers.php?ref=" + encodeURIComponent(ref));
            var payload = response.data || {};
            var row = payload.supplier || {};
            var actions = payload.allowed_actions || [];

            document.getElementById("supplierTitle").textContent = row.supplier_name || "Supplier";
            document.getElementById("supplierCode").textContent = row.supplier_code || "—";

            var status = document.getElementById("supplierStatus");
            status.textContent = Number(row.status) === 1 ? "Active" : "Inactive";
            status.className = "badge " + (Number(row.status) === 1 ? "success" : "danger");

            if (has(actions, 3)) {
                editLink.href = "supplier-form.php?ref=" + encodeURIComponent(ref);
                editLink.hidden = false;
            }

            document.getElementById("basicDetails").innerHTML = [
                item("Mobile", row.mobile),
                item("Alternate Mobile", row.alternate_mobile),
                item("Email", row.email),
                item("GSTIN", row.gstin),
                item("PAN", row.pan),
                item("Supplier Type", row.supplier_type)
            ].join("");

            document.getElementById("addressDetails").innerHTML = [
                item("Address Line 1", row.address_line1),
                item("Address Line 2", row.address_line2),
                item("City", row.city),
                item("State", row.state_name),
                item("State Code", row.state_code),
                item("Pincode", row.pincode),
                item("Country", row.country)
            ].join("");

            document.getElementById("creditDetails").innerHTML = [
                item("Opening Balance", money(row.opening_balance)),
                item("Balance Type", Number(row.opening_balance_type) === 2 ? "Advance Paid (Dr)" : "Payable (Cr)"),
                item("Credit Limit", money(row.credit_limit)),
                item("Credit Days", String(row.credit_days || 0) + " days"),
                item("Payment Terms", row.payment_terms)
            ].join("");

            document.getElementById("bankDetails").innerHTML = [
                item("Account Holder", row.account_holder_name),
                item("Bank Name", row.bank_name),
                item("Account Number", row.account_number),
                item("IFSC Code", row.ifsc_code),
                item("Bank Branch", row.bank_branch),
                item("UPI ID", row.upi_id)
            ].join("");

            document.getElementById("otherDetails").innerHTML = [
                item("Contact Person", row.contact_person),
                item("Contact Mobile", row.contact_mobile),
                item("Notes", row.notes),
                item("Created At", row.created_at),
                item("Updated At", row.updated_at)
            ].join("");

            if (window.lucide) window.lucide.createIcons();
        } catch (error) {
            App.showError(error, "Unable to load Supplier.");
        }
    }

    loadSupplier();
    if (window.lucide) window.lucide.createIcons();
})();
</script>
</body>
</html>
