<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Supplier Payment View';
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
                <div>
                    <h1>Supplier Payment</h1>
                    <div class="text-secondary" id="paymentSubtitle">Loading...</div>
                </div>

                <div class="d-flex gap-2 flex-wrap">
                    <a id="editPayment" href="#" class="btn btn-outline-primary" hidden>
                        <i data-lucide="pencil"></i> Edit Payment
                    </a>
                    <button id="deletePayment" type="button" class="btn btn-outline-danger" hidden>
                        <i data-lucide="trash-2"></i> Cancel Payment
                    </button>
                    <a href="supplier-payment-list.php" class="btn btn-outline-secondary">
                        <i data-lucide="list"></i> Payment List
                    </a>
                </div>
            </div>

            <div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3 mb-3">
                <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Payment No.</div><div class="kpi-value" id="paymentNo">—</div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Payment Date</div><div class="kpi-value" id="paymentDate">—</div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Payment Amount</div><div class="kpi-value" id="paymentAmount">₹0.00</div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Settlement Discount</div><div class="kpi-value" id="paymentDiscount">₹0.00</div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Total Settlement</div><div class="kpi-value" id="paymentSettlement">₹0.00</div><div class="small mt-1" id="paymentStatus">—</div></div></div></div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h2>Supplier</h2></div>
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-2 g-3">
                        <div class="col"><div class="small text-secondary">Supplier Code</div><div class="fw-bold" id="supplierCode">—</div></div>
                        <div class="col"><div class="small text-secondary">Supplier Name</div><div class="fw-bold" id="supplierName">—</div></div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h2>Payment Splits</h2></div>
                <div class="table-scroll">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Mode</th>
                            <th>Account</th>
                            <th>Reference</th>
                            <th>Cheque</th>
                            <th class="text-end">Amount</th>
                        </tr>
                        </thead>
                        <tbody id="splitRows"></tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h2>Allocation</h2></div>
                <div class="table-scroll">
                    <table class="table align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Against</th>
                            <th>Purchase No.</th>
                            <th>Supplier Invoice</th>
                            <th>Purchase Date</th>
                            <th class="text-end">Payment</th>
                            <th class="text-end">Settle Disc.</th>
                            <th class="text-end">Total</th>
                        </tr>
                        </thead>
                        <tbody id="allocationRows"></tbody>
                    </table>
                </div>
            </div>
        </section>

        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>

<script>
(function () {
    "use strict";

    var ref = new URLSearchParams(window.location.search).get("ref") || "";
    var payment = null;
    var allowedActions = [];

    function money(value) {
        return "₹" + Number(value || 0).toLocaleString("en-IN", {
            minimumFractionDigits:2,
            maximumFractionDigits:2
        });
    }

    function esc(value) {
        return App.escapeHtml(String(value == null ? "" : value));
    }

    function hasAction(id) {
        return allowedActions.map(Number).indexOf(Number(id)) !== -1;
    }

    function render() {
        document.getElementById("paymentSubtitle").textContent =
            payment.supplier_code + " - " + payment.supplier_name;

        document.getElementById("paymentNo").textContent = payment.payment_no || "—";
        document.getElementById("paymentDate").textContent = payment.payment_date || "—";
        document.getElementById("paymentAmount").textContent=money(payment.total_amount);
        document.getElementById("paymentDiscount").textContent=money(payment.settlement_discount_total);
        document.getElementById("paymentSettlement").textContent=money(payment.total_settlement);
        document.getElementById("paymentStatus").innerHTML =
            Number(payment.status) === 1
                ? '<span class="badge success">Posted</span>'
                : '<span class="badge danger">Cancelled</span>';

        document.getElementById("supplierCode").textContent = payment.supplier_code || "—";
        document.getElementById("supplierName").textContent = payment.supplier_name || "—";

        var canEdit =
            Number(payment.status) === 1 &&
            hasAction(3);

        var canDelete =
            Number(payment.status) === 1 &&
            hasAction(4);

        var editLink =
            document.getElementById("editPayment");

        editLink.hidden = !canEdit;
        editLink.href =
            canEdit
                ? "supplier-payment-form.php?ref=" +
                  encodeURIComponent(payment.ref)
                : "#";

        document.getElementById("deletePayment").hidden =
            !canDelete;

        document.getElementById("splitRows").innerHTML =
            (payment.splits || []).map(function (row) {
                var cheque = row.cheque_no
                    ? row.cheque_no + (row.cheque_date ? " / " + row.cheque_date : "")
                    : "—";

                return '<tr>' +
                    '<td>' + esc(row.mode_label) + '</td>' +
                    '<td>' + esc(row.account_code + " - " + row.account_name) + '</td>' +
                    '<td>' + esc(row.reference_no || "—") + '</td>' +
                    '<td>' + esc(cheque) + '</td>' +
                    '<td class="text-end fw-bold">' + money(row.amount) + '</td>' +
                    '</tr>';
            }).join("");

        document.getElementById("allocationRows").innerHTML =
            (payment.allocations || []).map(function (row) {
                return '<tr>' +
                    '<td>' + esc(row.type_label) + '</td>' +
                    '<td>' + esc(row.purchase_no || "—") + '</td>' +
                    '<td>' + esc(row.supplier_invoice_no || "—") + '</td>' +
                    '<td>' + esc(row.purchase_date || "—") + '</td>' +
                    '<td class="text-end fw-bold">' + money(row.amount) + '</td>' +
                    '<td class="text-end fw-bold">' + money(row.settlement_discount_amount) + '</td>' +
                    '<td class="text-end fw-bold">' + money(row.total_settlement) + '</td>' +
                    '</tr>';
            }).join("");

        if (window.lucide) window.lucide.createIcons();
    }

    async function load() {
        if (!ref) {
            App.showError(new Error("Supplier Payment reference is required."), "Unable to load Supplier Payment.");
            return;
        }

        try {
            var response = await App.api(
                "api/supplier-payments.php?ref=" + encodeURIComponent(ref)
            );
            var data = response.data || {};
            payment = data.payment || {};
            allowedActions = (data.allowed_actions || []).map(Number);
            render();
        } catch (error) {
            App.showError(error, "Unable to load Supplier Payment.");
        }
    }

    document.getElementById("deletePayment").addEventListener(
        "click",
        async function () {
            if (!payment || Number(payment.status) !== 1) {
                return;
            }

            if (!window.confirm(
                "Cancel this Supplier Payment? Allocations and cash/bank ledger entries will be reversed. This DOES NOT physically return money from the supplier."
            )) {
                return;
            }

            var button = this;
            button.disabled = true;

            try {
                var response = await App.api(
                    "api/supplier-payments.php",
                    {
                        method:"DELETE",
                        body:{ref:ref}
                    }
                );

                payment = response.data.payment;

                showToast(
                    response.message || "Supplier Payment cancelled.",
                    {
                        type:"success",
                        duration:2
                    }
                );

                render();
            } catch (error) {
                App.showError(
                    error,
                    "Unable to cancel Supplier Payment."
                );
            } finally {
                button.disabled = false;
            }
        }
    );

    document.addEventListener("DOMContentLoaded", load);
})();
</script>
</body>
</html>
