<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Purchase Return View';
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
                <div><h1>Purchase Return</h1></div>

                <div class="d-flex gap-2 flex-wrap">
                    <a id="editButton" href="#" class="btn btn-outline-primary" hidden>
                        <i data-lucide="pencil"></i>
                        Edit / Settlement
                    </a>

                    <button id="deleteButton" type="button" class="btn btn-outline-danger" hidden>
                        <i data-lucide="trash-2"></i>
                        Delete
                    </button>

                    <a href="purchase-return-list.php" class="btn btn-outline-secondary">
                        <i data-lucide="list"></i>
                        Return List
                    </a>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
                        <div class="col">
                            <div class="kpi-label">Return No.</div>
                            <div class="kpi-value" id="returnNo">—</div>
                        </div>

                        <div class="col">
                            <div class="kpi-label">Return Date</div>
                            <div class="kpi-value" id="returnDate">—</div>
                        </div>

                        <div class="col">
                            <div class="kpi-label">Return Total</div>
                            <div class="kpi-value" id="returnTotal">₹0.00</div>
                        </div>

                        <div class="col">
                            <div class="kpi-label">Pending</div>
                            <div class="kpi-value" id="pendingTotal">₹0.00</div>
                            <div id="statusBadges" class="mt-2"></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-body">
                    <div class="row g-4">
                        <div class="col-12 col-xl-8">
                            <div class="fw-semibold mb-3">Return Information</div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="small text-secondary">Supplier</div>
                                    <div class="fw-semibold" id="supplier">—</div>
                                </div>

                                <div class="col-md-6">
                                    <div class="small text-secondary">Purchase</div>
                                    <div class="fw-semibold" id="purchase">—</div>
                                </div>

                                <div class="col-md-6">
                                    <div class="small text-secondary">Supplier Invoice</div>
                                    <div class="fw-semibold" id="invoice">—</div>
                                </div>

                                <div class="col-md-6">
                                    <div class="small text-secondary">Reference No.</div>
                                    <div class="fw-semibold" id="referenceNo">—</div>
                                </div>

                                <div class="col-12">
                                    <div class="small text-secondary">Notes</div>
                                    <div id="notes">—</div>
                                </div>
                            </div>
                        </div>

                        <div class="col-12 col-xl-4">
                            <div class="border rounded p-3 h-100">
                                <div class="fw-semibold mb-3">Settlement</div>

                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span>Refund</span>
                                    <strong id="refundTotal">₹0.00</strong>
                                </div>

                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span>Original Purchase Adjusted</span>
                                    <strong id="originalAdjusted">₹0.00</strong>
                                </div>
                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span>Older Supplier Balances Adjusted</span>
                                    <strong id="olderDuesAdjusted">₹0.00</strong>
                                </div>
                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span>Return Credit Source (including allocated credit)</span>
                                    <strong id="creditTotal">₹0.00</strong>
                                </div>
                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span>Credit Remaining for Future Purchase</span>
                                    <strong id="futureCredit">₹0.00</strong>
                                </div>

                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span>Credit Used</span>
                                    <strong id="creditUsed">₹0.00</strong>
                                </div>

                                <div class="d-flex justify-content-between gap-3 border-top pt-2">
                                    <span class="fw-semibold">Pending</span>
                                    <strong id="settlementPending">₹0.00</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header">
                    <h2>Returned Items</h2>
                </div>

                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Product</th>
                            <th>Qty</th>
                            <th>Reason</th>
                            <th class="text-end">Taxable</th>
                            <th class="text-end">GST</th>
                            <th class="text-end">Amount</th>
                        </tr>
                        </thead>

                        <tbody id="itemRows"></tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <h2>Refund Details</h2>
                </div>

                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                        <tr>
                            <th>Mode</th>
                            <th>Account</th>
                            <th class="text-end">Amount</th>
                            <th>Reference / Cheque</th>
                        </tr>
                        </thead>

                        <tbody id="refundRows">
                            <tr>
                                <td colspan="4" class="text-center text-secondary py-4">
                                    No Refund entered yet.
                                </td>
                            </tr>
                        </tbody>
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

    var ref =
        new URLSearchParams(window.location.search).get("ref") || "";

    var actions = [];

    function hasAction(id) {
        return actions.map(Number).indexOf(Number(id)) !== -1;
    }

    function money(value) {
        return "₹" + Number(value || 0).toLocaleString("en-IN", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function esc(value) {
        return App.escapeHtml(String(value == null ? "" : value));
    }

    function modeName(mode) {
        return {
            1: "Cash",
            2: "UPI",
            3: "Bank",
            4: "Cheque"
        }[Number(mode)] || "Refund";
    }

    function settlementBadge(status) {
        var text = String(status || "PENDING").toUpperCase();
        var cls = text === "SETTLED"
            ? "success"
            : (text === "PARTIAL" ? "warning" : "danger");

        return '<span class="badge ' + cls + '">' + esc(text) + '</span>';
    }

    function qtyText(item) {
        var parts = [];

        if (Number(item.primary_qty || 0) > 0) {
            parts.push(
                Number(item.primary_qty) + " " + String(item.primary_unit || "")
            );
        }

        if (Number(item.secondary_qty || 0) > 0) {
            parts.push(
                Number(item.secondary_qty) + " " + String(item.secondary_unit || "")
            );
        }

        return parts.join(" + ") || "0";
    }

    async function deleteReturn() {
        if (
            !ref ||
            !window.confirm(
                "Delete this Purchase Return? Stock and Refund account movements will be reversed."
            )
        ) {
            return;
        }

        try {
            var response = await App.api(
                "api/purchase-returns.php",
                {
                    method: "DELETE",
                    body: { ref: ref }
                }
            );

            if (window.showToast) {
                showToast(
                    response.message || "Purchase Return deleted.",
                    { type: "success", duration: 3 }
                );
            }

            window.location.href = "purchase-return-list.php";
        } catch (error) {
            App.showError(
                error,
                error.message || "Unable to delete Purchase Return."
            );
        }
    }

    async function loadReturn() {
        if (!ref) {
            throw new Error("Purchase Return reference is missing.");
        }

        var response = await App.api(
            "api/purchase-returns.php?ref=" + encodeURIComponent(ref)
        );

        var data = response.data || {};
        var record = data.purchase_return || null;

        actions = (data.allowed_actions || []).map(Number);

        if (!record) {
            throw new Error("Purchase Return was not found.");
        }

        document.getElementById("returnNo").textContent =
            record.return_no || "—";

        document.getElementById("returnDate").textContent =
            record.return_date || "—";

        document.getElementById("returnTotal").textContent =
            money(record.grand_total);

        document.getElementById("pendingTotal").textContent =
            money(record.pending_total);

        document.getElementById("supplier").textContent =
            record.supplier_code + " - " + record.supplier_name;

        document.getElementById("purchase").textContent =
            record.purchase_no || "—";

        document.getElementById("invoice").textContent =
            record.supplier_invoice_no || "—";

        document.getElementById("referenceNo").textContent =
            record.reference_no || "—";

        document.getElementById("notes").textContent =
            record.notes || "—";

        document.getElementById("refundTotal").textContent =
            money(record.refund_total);

        document.getElementById("originalAdjusted").textContent =
            money(record.original_purchase_adjusted);
        document.getElementById("olderDuesAdjusted").textContent =
            money(record.older_dues_adjusted);
        document.getElementById("creditTotal").textContent =
            money(record.store_credit_amount);
        document.getElementById("futureCredit").textContent =
            money(record.future_credit_remaining);

        document.getElementById("creditUsed").textContent =
            money(record.store_credit_used);

        document.getElementById("settlementPending").textContent =
            money(record.pending_total);

        document.getElementById("statusBadges").innerHTML =
            settlementBadge(record.settlement_status) +
            " " +
            (
                Number(record.status) === 1
                    ? '<span class="badge success">Posted</span>'
                    : '<span class="badge danger">Deleted</span>'
            );

        document.getElementById("itemRows").innerHTML =
            (record.items || []).map(function (item) {
                var gst =
                    Number(item.cgst_amount || 0) +
                    Number(item.sgst_amount || 0) +
                    Number(item.igst_amount || 0);

                return (
                    "<tr>" +
                        "<td>" +
                            '<div class="fw-semibold">' +
                                esc(item.product_name) +
                            "</div>" +
                            '<div class="small text-secondary">' +
                                esc(item.product_code) +
                            "</div>" +
                        "</td>" +

                        "<td>" + esc(qtyText(item)) + "</td>" +
                        "<td>" + esc(item.reason) + "</td>" +
                        '<td class="text-end">' + money(item.taxable_amount) + "</td>" +
                        '<td class="text-end">' + money(gst) + "</td>" +
                        '<td class="text-end fw-bold">' + money(item.line_total) + "</td>" +
                    "</tr>"
                );
            }).join("");

        var refunds = record.refunds || [];

        if (refunds.length) {
            document.getElementById("refundRows").innerHTML =
                refunds.map(function (refund) {
                    var reference =
                        Number(refund.mode) === 4
                            ? (
                                (refund.cheque_no || "—") +
                                (refund.cheque_date
                                    ? " / " + refund.cheque_date
                                    : "")
                            )
                            : (refund.reference_no || "—");

                    return (
                        "<tr>" +
                            "<td>" + esc(modeName(refund.mode)) + "</td>" +
                            "<td>" +
                                esc(refund.account_code + " - " + refund.account_name) +
                            "</td>" +
                            '<td class="text-end fw-bold">' +
                                money(refund.amount) +
                            "</td>" +
                            "<td>" + esc(reference) + "</td>" +
                        "</tr>"
                    );
                }).join("");
        }

        var active = Number(record.status) === 1;

        document.getElementById("editButton").hidden =
            !(active && hasAction(3));

        document.getElementById("deleteButton").hidden =
            !(active && hasAction(4));

        document.getElementById("editButton").href =
            "purchase-return-form.php?ref=" + encodeURIComponent(ref);

        if (window.lucide) {
            window.lucide.createIcons();
        }
    }

    document.getElementById("deleteButton").addEventListener(
        "click",
        deleteReturn
    );

    document.addEventListener("DOMContentLoaded", function () {
        loadReturn().catch(function (error) {
            App.showError(
                error,
                "Unable to load Purchase Return."
            );
        });
    });

    if (window.lucide) {
        window.lucide.createIcons();
    }
})();
</script>
</body>
</html>
