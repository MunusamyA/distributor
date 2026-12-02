<?php

require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Purchase Return';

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

            <script src="assets/js/global-select.js"></script>

            <script src="assets/js/validation.js"></script>



            <!-- SINGLE CARD -->

            <div class="card mb-3">

                <div class="card-header">

                    <h2 id="formHeading">Purchase Return</h2>

                </div>



                <!-- SUPPLIER / PURCHASE -->

                <div class="card-body border-bottom">

                    <div class="row g-4">

                        <div class="col-12 col-xl-8">

                            <div class="row g-3">



                                <div class="col-12 col-md-6">

                                    <div class="field mb-0">

                                        <label class="required">Supplier</label>

                                        <select

                                            id="supplierRef"

                                            class="form-select"

                                            data-placeholder="Select Supplier"

                                            required

                                        >

                                            <option value="">Select Supplier</option>

                                        </select>

                                    </div>

                                </div>



                                <div class="col-12 col-md-6">

                                    <div class="field mb-0">

                                        <label class="required">Purchase Invoice</label>

                                        <select

                                            id="purchaseRef"

                                            class="form-select"

                                            data-placeholder="Select Purchase Invoice"

                                            required

                                        >

                                            <option value="">Select Purchase Invoice</option>

                                        </select>

                                    </div>

                                </div>



                                <div class="col-12 col-md-6">

                                    <div class="field mb-0">

                                        <label>Return No.</label>

                                        <input id="returnNo" class="form-control" readonly>

                                    </div>

                                </div>



                                <div class="col-12 col-md-6">

                                    <div class="field mb-0">

                                        <label class="required">Return Date</label>

                                        <input id="returnDate" type="date" class="form-control" required>

                                    </div>

                                </div>



                                <div class="col-12 col-md-6">

                                    <div class="field mb-0">

                                        <label>Reference No.</label>

                                        <input

                                            id="referenceNo"

                                            class="form-control"

                                            maxlength="100"

                                            placeholder="Optional"

                                        >

                                    </div>

                                </div>



                                <div class="col-12 col-md-6">

                                    <div class="field mb-0">

                                        <label>Notes</label>

                                        <input

                                            id="notes"

                                            class="form-control"

                                            maxlength="1000"

                                            placeholder="Optional"

                                        >

                                    </div>

                                </div>



                            </div>

                        </div>



                        <div class="col-12 col-xl-4">

                            <div class="border rounded p-3 h-100">

                                <div class="fw-semibold mb-3">Purchase Summary</div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span class="text-secondary">Purchase</span>

                                    <strong id="summaryPurchaseNo">—</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span class="text-secondary">Invoice</span>

                                    <strong id="summaryInvoiceNo">—</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span class="text-secondary">Purchase Total</span>

                                    <strong id="summaryGrandTotal">₹0.00</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 border-top pt-2">

                                    <span class="fw-semibold">Outstanding</span>

                                    <strong id="summaryOutstanding">₹0.00</strong>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>



                <!-- ITEMS -->

                <div class="card-body border-bottom">

                    <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">

                        <div class="fw-semibold">Return Items</div>

                        <div class="small text-secondary">

                            Enter Return Qty and Return Reason.

                        </div>

                    </div>



                    <div class="table-scroll">

                        <table class="data-table">

                            <thead>

                            <tr>

                                <th>Product</th>

                                <th>Return Qty</th>

                                <th>Return Reason</th>

                                <th class="text-end">Amount</th>

                                <th>Action</th>

                            </tr>

                            </thead>



                            <tbody id="returnItemRows">

                                <tr>

                                    <td colspan="5" class="text-center text-secondary py-4">

                                        Select Supplier and Purchase Invoice.

                                    </td>

                                </tr>

                            </tbody>

                        </table>

                    </div>

                </div>



                <!-- SETTLEMENT / TOTAL -->

                <div class="card-body">

                    <div class="row g-4">



                        <div class="col-12 col-xl-8">

                            <div class="fw-semibold mb-2">Return Settlement</div>



                            <div class="small text-secondary mb-3">

                                You can save the Return now and update Refund / Store Credit after some days.

                            </div>



                            <div class="d-flex gap-2 flex-wrap mb-3">

                                <button type="button" class="btn btn-outline-success js-refund-mode" data-mode="1">

                                    <i data-lucide="banknote"></i> Cash

                                </button>



                                <button type="button" class="btn btn-outline-primary js-refund-mode" data-mode="2">

                                    <i data-lucide="smartphone"></i> UPI

                                </button>



                                <button type="button" class="btn btn-outline-info js-refund-mode" data-mode="3">

                                    <i data-lucide="landmark"></i> Bank

                                </button>



                                <button type="button" class="btn btn-outline-warning js-refund-mode" data-mode="4">

                                    <i data-lucide="receipt-text"></i> Cheque

                                </button>

                            </div>



                            <div class="table-scroll mb-3">

                                <table class="data-table">

                                    <thead>

                                    <tr>

                                        <th>Mode</th>

                                        <th>Account</th>

                                        <th>Amount</th>

                                        <th>Reference / Cheque</th>

                                        <th>Action</th>

                                    </tr>

                                    </thead>



                                    <tbody id="refundRows">

                                        <tr>

                                            <td colspan="5" class="text-center text-secondary py-4">

                                                No Refund entered yet.

                                            </td>

                                        </tr>

                                    </tbody>

                                </table>

                            </div>



                            <div class="row g-3">

                                <div class="col-12 col-md-6">

                                    <div class="field mb-0">

                                        <label>Total Supplier Credit Generated</label>
                                        <div class="small text-secondary mb-1">Automatically calculated after refund. The original Purchase is settled first.</div>

                                        <input

                                            id="storeCredit"
                                            readonly
                                            type="text"

                                            inputmode="decimal"

                                            class="form-control text-end"

                                            value="0.00"

                                            placeholder="0.00"

                                        >

                                    </div>

                                </div>



                                <div class="col-12 col-md-6">

                                    <div id="usedCreditInfo" class="small text-secondary pt-4" hidden>

                                        Total Credit Already Allocated (including original Purchase):

                                        <strong id="usedCreditAmount">₹0.00</strong>

                                    </div>

                                </div>

                            </div>

                        </div>



                        <div class="col-12 col-xl-4">

                            <div class="border rounded p-3 h-100">

                                <div class="fw-semibold mb-3">Return / Settlement</div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span>Subtotal</span>

                                    <strong id="subtotal">₹0.00</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span>Discount</span>

                                    <strong id="discountTotal">₹0.00</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span>GST</span>

                                    <strong id="gstTotal">₹0.00</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 border-top pt-2 mb-3">

                                    <span class="fw-semibold">Return Total</span>

                                    <strong id="returnTotal" class="fs-5" data-value="0">₹0.00</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span>Refund</span>

                                    <strong id="previewRefund">₹0.00</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 mb-2">

                                    <span>Original Purchase Adjustment</span>
                                    <strong id="previewOriginal">₹0.00</strong>
                                </div>
                                <div class="d-flex justify-content-between gap-3 mb-2">
                                    <span>Supplier Credit Available for Next Purchase</span>
                                    <strong id="previewCredit">₹0.00</strong>

                                </div>



                                <div class="d-flex justify-content-between gap-3 border-top pt-2">

                                    <span class="fw-semibold">Pending</span>

                                    <strong id="previewPending" class="fs-5">₹0.00</strong>
                                </div>
                                <div id="refundLimitWarning" class="small text-danger mt-2" hidden></div>

                            </div>

                        </div>



                    </div>

                </div>



                <div class="card-footer d-flex justify-content-end">

                    <button id="saveReturn" type="button" class="btn btn-primary">

                        <i data-lucide="save"></i>

                        <span id="saveText">Save Purchase Return</span>

                    </button>

                </div>

            </div>

        </section>



        <?php require __DIR__ . '/include/footer.php'; ?>

    </main>

</div>



<script>

(function () {

    "use strict";



    var qs = new URLSearchParams(window.location.search);

    var editRef = qs.get("ref") || "";

    var prefillPurchaseRef = qs.get("purchase_ref") || "";



    var suppliers = [];

    var accounts = [];

    var purchases = [];

    var currentPurchase = null;

    var currentReturn = null;



    var supplierSelect = GlobalSelect.init("#supplierRef", {

        placeholder: "Select Supplier"

    });



    var purchaseSelect = GlobalSelect.init("#purchaseRef", {

        placeholder: "Select Purchase Invoice"

    });



    function money(value) {

        return "₹" + Number(value || 0).toLocaleString("en-IN", {

            minimumFractionDigits: 2,

            maximumFractionDigits: 2

        });

    }



    function num(value) {

        var n = parseFloat(value);

        return isFinite(n) ? n : 0;

    }



    function round2(value) {

        return Math.round((Number(value || 0) + Number.EPSILON) * 100) / 100;

    }



    function today() {

        var d = new Date();

        return d.getFullYear() + "-" +

            String(d.getMonth() + 1).padStart(2, "0") + "-" +

            String(d.getDate()).padStart(2, "0");

    }



    function esc(value) {

        return App.escapeHtml(String(value == null ? "" : value));

    }



    function selectGlobal(instance, element, value) {

        value = value == null ? "" : String(value);



        if (instance && typeof instance.selectValue === "function") {

            instance.selectValue(value);

            return;

        }



        if (instance && typeof instance.setNativeValue === "function") {

            instance.setNativeValue(value, false);



            if (typeof instance.refresh === "function") {

                instance.refresh();

            }



            return;

        }



        if (element) {

            element.value = value;

        }



        if (instance && typeof instance.refresh === "function") {

            instance.refresh();

        }

    }



    function reasons(selected) {

        var values = [

            "",

            "Damaged",

            "Expired",

            "Wrong Item",

            "Excess Stock",

            "Quality Issue",

            "Other"

        ];



        return values.map(function (value) {

            return '<option value="' + esc(value) + '"' +

                (String(selected || "") === value ? " selected" : "") +

                '>' + esc(value || "Select Reason") + '</option>';

        }).join("");

    }



    function refundModeName(mode) {

        return {

            1: "Cash",

            2: "UPI",

            3: "Bank",

            4: "Cheque"

        }[Number(mode)] || "Refund";

    }



    function accountsForMode(mode) {

        if (Number(mode) === 1) {

            return accounts.filter(function (account) {

                return Number(account.type) === 1;

            });

        }



        var rows = accounts.filter(function (account) {

            return Number(account.type) === 2;

        });



        if (Number(mode) === 2) {

            rows.sort(function (a, b) {

                return (

                    (String(b.upi_id || "").trim() !== "" ? 1 : 0) -

                    (String(a.upi_id || "").trim() !== "" ? 1 : 0)

                );

            });

        }



        return rows;

    }



    function clearPurchase() {

        currentPurchase = null;



        document.getElementById("summaryPurchaseNo").textContent = "—";

        document.getElementById("summaryInvoiceNo").textContent = "—";

        document.getElementById("summaryGrandTotal").textContent = money(0);

        document.getElementById("summaryOutstanding").textContent = money(0);



        document.getElementById("returnItemRows").innerHTML =

            '<tr><td colspan="5" class="text-center text-secondary py-4">' +

            'Select Supplier and Purchase Invoice.</td></tr>';



        calculateTotals();

    }



    function round3(value) {
        return Math.round((num(value) + Number.EPSILON) * 1000) / 1000;
    }

    function calculateRow(row) {
        var conversion = Math.max(1, num(row.dataset.conversion));
        function readBase(primaryClass, secondaryClass) {
            var q1 = num(row.querySelector(primaryClass).value);
            var input2 = row.querySelector(secondaryClass);
            var q2 = input2 ? num(input2.value) : 0;
            return round3(q1 * conversion + q2);
        }
        var paidBase = readBase('.js-return-primary', '.js-return-secondary');
        var freeBase = readBase('.js-return-free-primary', '.js-return-free-secondary');
        var paidMax = num(row.dataset.returnablePaidBase);
        var freeMax = num(row.dataset.returnableFreeBase);
        var stockMax = num(row.dataset.availableStockBase);
        function normalize(primaryClass, secondaryClass, base) {
            var pInput = row.querySelector(primaryClass);
            var sInput = row.querySelector(secondaryClass);
            pInput.value = sInput ? String(Math.floor(round3(base / conversion))) : String(round3(base));
            if (sInput) {
                var q1 = num(pInput.value);
                var q2 = round3(base - q1 * conversion);
                sInput.value = q2 > 0 ? String(q2) : '';
            }
            if (num(pInput.value) === 0) pInput.value = '';
        }
        if (paidBase > paidMax + 0.0005) {
            paidBase = paidMax;
            normalize('.js-return-primary', '.js-return-secondary', paidBase);
        }
        if (freeBase > freeMax + 0.0005) {
            freeBase = freeMax;
            normalize('.js-return-free-primary', '.js-return-free-secondary', freeBase);
        }
        if (paidBase + freeBase > stockMax + 0.0005) {
            freeBase = Math.max(0, round3(stockMax - paidBase));
            normalize('.js-return-free-primary', '.js-return-free-secondary', freeBase);
        }
        var sourcePaid = num(row.dataset.sourcePaidBase);
        var ratio = sourcePaid > 0 ? paidBase / sourcePaid : 0;
        var gross = round2(num(row.dataset.sourceGross) * ratio);
        var discount = round2((num(row.dataset.sourceDiscount) + num(row.dataset.sourceOverallDiscount)) * ratio);
        var gst = round2(num(row.dataset.sourceGst) * ratio);
        var total = round2(num(row.dataset.sourceTotal) * ratio);
        row.dataset.returnBase = round3(paidBase + freeBase).toFixed(3);
        row.dataset.gross = gross.toFixed(2);
        row.dataset.discount = discount.toFixed(2);
        row.dataset.gst = gst.toFixed(2);
        row.dataset.total = total.toFixed(2);
        row.querySelector('.js-line-total').textContent = money(total);
    }

    function calculateTotals() {

        var subtotal = 0;

        var discount = 0;

        var gst = 0;

        var total = 0;



        document.querySelectorAll(".return-item-row").forEach(function (row) {

            calculateRow(row);



            subtotal += num(row.dataset.gross);

            discount += num(row.dataset.discount);

            gst += num(row.dataset.gst);

            total += num(row.dataset.total);

        });



        subtotal = round2(subtotal);

        discount = round2(discount);

        gst = round2(gst);

        total = round2(total);



        document.getElementById("subtotal").textContent = money(subtotal);

        document.getElementById("discountTotal").textContent = money(discount);

        document.getElementById("gstTotal").textContent = money(gst);

        document.getElementById("returnTotal").textContent = money(total);

        document.getElementById("returnTotal").dataset.value = total.toFixed(2);



        updateSettlement();

    }



    function bindItemRows() {

        document.querySelectorAll(".return-item-row").forEach(function (row) {

            row.querySelectorAll("input,select").forEach(function (control) {

                control.addEventListener("input", calculateTotals);

                control.addEventListener("change", calculateTotals);

            });



            row.querySelector(".js-remove-row").addEventListener("click", function () {

                row.remove();

                calculateTotals();



                if (window.lucide) {

                    window.lucide.createIcons();

                }

            });

        });

    }



    function renderItems(items) {
        var body = document.getElementById('returnItemRows');
        if (!Array.isArray(items) || !items.length) {
            body.innerHTML = '<tr><td colspan="5" class="text-center text-secondary py-4">No returnable stock is available for this Purchase.</td></tr>';
            calculateTotals();
            return;
        }
        body.innerHTML = items.map(function (item) {
            function inputs(prefix, pQty, sQty) {
                return '<div class="d-flex gap-2">' +
                    '<input type="text" inputmode="decimal" class="form-control form-control-sm js-return-' + prefix + 'primary" placeholder="' + esc(item.primary_unit) + '" value="' + (num(pQty) || '') + '">' +
                    (item.secondary_unit ? '<input type="text" inputmode="decimal" class="form-control form-control-sm js-return-' + prefix + 'secondary" placeholder="' + esc(item.secondary_unit) + '" value="' + (num(sQty) || '') + '">' : '') + '</div>';
            }
            var sourceGst = num(item.cgst_amount)+num(item.sgst_amount)+num(item.igst_amount);
            var batchText = document.body.classList.contains('batch-column-hidden') ? '' : (item.batch_no ? 'Batch: ' + item.batch_no : 'Non-batch stock');
            if (item.expiry_date) batchText += (batchText ? ' | ' : '') + 'Expiry: ' + item.expiry_date;
            return '<tr class="return-item-row" ' +
                'data-item-ref="' + esc(item.item_ref) + '" ' +
                'data-conversion="' + num(item.conversion) + '" ' +
                'data-returnable-paid-base="' + num(item.returnable_paid_base_qty) + '" ' +
                'data-returnable-free-base="' + num(item.returnable_free_base_qty) + '" ' +
                'data-available-stock-base="' + num(item.available_stock_base_qty) + '" ' +
                'data-source-paid-base="' + num(item.source_paid_base_qty) + '" ' +
                'data-source-gross="' + num(item.gross_amount) + '" ' +
                'data-source-discount="' + num(item.discount_amount) + '" ' +
                'data-source-overall-discount="' + num(item.overall_discount_amount) + '" ' +
                'data-source-gst="' + sourceGst + '" ' +
                'data-source-total="' + num(item.line_total) + '">' +
                '<td><div class="fw-semibold">' + esc(item.product_name) + '</div>' +
                '<div class="small text-secondary">' + esc(item.product_code) + '</div>' +
                (batchText ? '<div class="small text-secondary">' + esc(batchText) + '</div>' : '') +
                '<div class="small text-secondary">Available: ' + num(item.available_stock_base_qty) + ' ' + esc(item.secondary_unit || item.primary_unit) + ' | Paid returnable: ' + num(item.returnable_paid_base_qty) + ' | Free returnable: ' + num(item.returnable_free_base_qty) + '</div></td>' +
                '<td><div class="small fw-semibold mb-1">Paid Qty</div>' + inputs('', item.edit_primary_qty, item.edit_secondary_qty) +
                // Keep existing free-quantity data available for calculations and Edit,
                // without displaying an editable Free Qty input group in the UI.
                '<input type="hidden" class="js-return-free-primary" value="' + num(item.edit_free_primary_qty) + '">' +
                (item.secondary_unit ? '<input type="hidden" class="js-return-free-secondary" value="' + num(item.edit_free_secondary_qty) + '">' : '') + '</td>' +
                '<td><select class="form-select form-select-sm js-reason">' + reasons(item.edit_reason) + '</select></td>' +
                '<td class="text-end fw-semibold js-line-total">' + money(0) + '</td>' +
                '<td><button type="button" class="table-icon-action delete js-remove-row" title="Remove"><i data-lucide="trash-2"></i></button></td>' +
                '</tr>';
        }).join('');
        bindItemRows();
        calculateTotals();
        if (window.lucide) window.lucide.createIcons();
    }

    function refundTotal() {

        var total = 0;



        document.querySelectorAll("#refundRows .js-refund-amount").forEach(function (input) {

            total += num(input.value);

        });



        return round2(total);

    }



    function purchaseOriginalOutstanding() {
        if (!currentPurchase) return 0;
        // On Edit, the Purchase balance already includes this return's
        // existing credit allocation; add only that amount back.
        return round2(num(currentPurchase.balance_total) +
            (currentReturn ? num(currentReturn.original_purchase_adjusted) : 0));
    }
    function updateSettlement() {
        var returnTotal = num(document.getElementById("returnTotal").dataset.value);
        var refund = refundTotal();
        var original = Math.min(returnTotal, purchaseOriginalOutstanding());
        var older = Math.min(Math.max(0,round2(returnTotal-original)),num(currentPurchase?.older_balance_due));
        var excess = round2(returnTotal - original - older);
        var credit = Math.max(0, round2(returnTotal - refund));
        var future = Math.max(0, round2(excess - refund));
        document.getElementById("storeCredit").value = credit.toFixed(2);
        document.getElementById("previewRefund").textContent = money(refund);
        document.getElementById("previewOriginal").textContent = money(original);
        if(!document.getElementById('olderDueNotice')){
            var olderNotice=document.createElement('div');
            olderNotice.id='olderDueNotice';olderNotice.className='small text-secondary mt-1';
            document.getElementById('previewOriginal').parentElement.appendChild(olderNotice);
        }
        document.getElementById("previewCredit").textContent = money(future);
        var olderNote=document.getElementById('olderDueNotice');
        if(olderNote)olderNote.textContent='Older supplier dues adjusted: '+money(older);
        document.getElementById("previewPending").textContent = money(0);
        var warning = document.getElementById("refundLimitWarning");
        if (warning) {
            warning.hidden = refund <= excess + 0.009;
            warning.textContent = 'Refund cannot exceed available excess of ' + money(excess) +
                ' after settling the original Purchase and older supplier dues.';
        }
    }



    function addRefundMode(mode, existing) {

        var body = document.getElementById("refundRows");

        var duplicate = body.querySelector('[data-mode="' + mode + '"]');



        if (duplicate && !existing) {

            duplicate.querySelector(".js-refund-amount").focus();

            return;

        }



        if (

            body.children.length === 1 &&

            body.children[0].querySelector('[colspan="5"]')

        ) {

            body.innerHTML = "";

        }



        var row = document.createElement("tr");

        row.dataset.mode = String(mode);



        var referenceControl = "";



        if (Number(mode) === 4) {

            referenceControl =

                '<div class="d-flex gap-2">' +

                    '<input class="form-control form-control-sm js-cheque-no" ' +

                    'placeholder="Cheque No." value="' +

                    esc(existing ? existing.cheque_no || "" : "") + '">' +

                    '<input type="date" class="form-control form-control-sm js-cheque-date" value="' +

                    esc(existing ? existing.cheque_date || "" : "") + '">' +

                '</div>';

        } else if (Number(mode) === 2 || Number(mode) === 3) {

            referenceControl =

                '<input class="form-control form-control-sm js-reference" ' +

                'placeholder="Reference No." value="' +

                esc(existing ? existing.reference_no || "" : "") + '">';

        } else {

            referenceControl = '<span class="text-secondary">—</span>';

        }



        row.innerHTML =

            '<td class="fw-semibold">' + esc(refundModeName(mode)) + '</td>' +

            '<td><select class="form-select form-select-sm js-account">' +

                '<option value="">Select Account</option>' +

            '</select></td>' +

            '<td><input type="text" inputmode="decimal" ' +

                'class="form-control form-control-sm text-end js-refund-amount" ' +

                'placeholder="0.00" value="' +

                (existing ? Number(existing.amount || 0).toFixed(2) : "") + '"></td>' +

            '<td>' + referenceControl + '</td>' +

            '<td><button type="button" class="table-icon-action delete js-remove-refund" title="Remove">' +

                '<i data-lucide="trash-2"></i>' +

            '</button></td>';



        body.appendChild(row);



        var available = accountsForMode(mode);

        var accountSelect = GlobalSelect.init(row.querySelector(".js-account"), {

            placeholder: Number(mode) === 1 ? "Cash Account" : "Bank Account"

        });



        accountSelect.setOptions(

            available.map(function (account) {

                return {

                    value: account.ref,

                    text: account.code + " - " + account.name

                };

            }),

            ""

        );



        var target = null;



        if (existing) {

            target = available.find(function (account) {

                return String(account.code || "") === String(existing.account_code || "");

            }) || null;

        }



        if (!target) {

            if (Number(mode) === 1) {

                target = available.find(function (a) {

                    return Number(a.default_cash) === 1;

                }) || available[0] || null;

            } else if (Number(mode) === 2) {

                target = available.find(function (a) {

                    return String(a.upi_id || "").trim() !== "";

                }) || available[0] || null;

            } else {

                target = available[0] || null;

            }

        }



        if (target) {

            selectGlobal(accountSelect, row.querySelector(".js-account"), target.ref);

        }



        row.querySelector(".js-refund-amount").addEventListener("input", updateSettlement);



        row.querySelector(".js-remove-refund").addEventListener("click", function () {

            row.remove();



            if (!body.querySelector("tr[data-mode]")) {

                body.innerHTML =

                    '<tr><td colspan="5" class="text-center text-secondary py-4">' +

                    'No Refund entered yet.</td></tr>';

            }



            updateSettlement();



            if (window.lucide) {

                window.lucide.createIcons();

            }

        });



        if (window.lucide) {

            window.lucide.createIcons();

        }

    }



    async function loadOptions() {
        const batchDisplay = await App.api('api/settings.php?section=display');
        document.body.classList.toggle('batch-column-hidden',batchDisplay.data?.show_batch_column==='off');

        var response = await App.api("api/purchase-returns.php?options=1");

        var options = (response.data || {}).options || {};



        suppliers = options.suppliers || [];

        accounts = options.accounts || [];



        supplierSelect.setOptions(

            suppliers.map(function (supplier) {

                return {

                    value: supplier.ref,

                    text: supplier.code + " - " + supplier.name

                };

            }),

            ""

        );



        if (!editRef) {

            document.getElementById("returnNo").value = options.next_return_no || "";

            document.getElementById("returnDate").value = today();

        }

    }



    async function loadPurchases(targetPurchaseNo) {

        var supplierRef = document.getElementById("supplierRef").value;



        purchases = [];

        purchaseSelect.setOptions([], "");

        clearPurchase();



        if (!supplierRef) {

            return;

        }



        var response = await App.api(

            "api/purchase-returns.php?purchases=1&supplier_ref=" +

            encodeURIComponent(supplierRef)

        );



        purchases = (response.data || {}).purchases || [];



        purchaseSelect.setOptions(

            purchases.map(function (purchase) {

                return {

                    value: purchase.ref,

                    text: purchase.purchase_no + " - " +

                        (purchase.supplier_invoice_no || "No Invoice")

                };

            }),

            ""

        );



        if (targetPurchaseNo) {

            var target = purchases.find(function (purchase) {

                return String(purchase.purchase_no) === String(targetPurchaseNo);

            });



            if (target) {

                selectGlobal(

                    purchaseSelect,

                    document.getElementById("purchaseRef"),

                    target.ref

                );



                await loadPurchase();

            }

        }

    }



    async function loadPurchase() {

        var purchaseRef = document.getElementById("purchaseRef").value;



        clearPurchase();



        if (!purchaseRef) {

            return;

        }



        var url =

            "api/purchase-returns.php?purchase=1&purchase_ref=" +

            encodeURIComponent(purchaseRef);



        if (editRef) {

            url += "&return_ref=" + encodeURIComponent(editRef);

        }



        var response = await App.api(url);

        var loadedPurchase = (response.data || {}).purchase || null;
        // The API wraps purchase master fields under purchase and returnable items
        // alongside it. Preserve the original purchase grand total/outstanding.
        currentPurchase = loadedPurchase && loadedPurchase.purchase
            ? Object.assign({}, loadedPurchase.purchase, {items: loadedPurchase.items || []})
            : loadedPurchase;



        if (!currentPurchase) {

            throw new Error("Purchase was not found.");

        }



        document.getElementById("summaryPurchaseNo").textContent =

            currentPurchase.purchase_no || "—";



        document.getElementById("summaryInvoiceNo").textContent =

            currentPurchase.supplier_invoice_no || "—";



        document.getElementById("summaryGrandTotal").textContent =

            money(currentPurchase.grand_total);



        document.getElementById("summaryOutstanding").textContent =

            money(currentPurchase.balance_total);



        renderItems(currentPurchase.items || []);

    }



    async function loadEdit() {

        var response = await App.api(

            "api/purchase-returns.php?ref=" + encodeURIComponent(editRef)

        );



        currentReturn =

            response.data && response.data.purchase_return

                ? response.data.purchase_return

                : null;



        if (!currentReturn) {

            throw new Error("Purchase Return was not found.");

        }



        if (Number(currentReturn.status) !== 1) {

            throw new Error("Deleted Purchase Return cannot be edited.");

        }



        document.getElementById("formHeading").textContent = "Edit Purchase Return";

        document.getElementById("saveText").textContent = "Update Purchase Return";



        document.getElementById("returnNo").value = currentReturn.return_no || "";

        document.getElementById("returnDate").value = currentReturn.return_date || today();

        document.getElementById("referenceNo").value = currentReturn.reference_no || "";

        document.getElementById("notes").value = currentReturn.notes || "";

        document.getElementById("storeCredit").value =

            Number(currentReturn.store_credit_amount || 0).toFixed(2);



        if (num(currentReturn.store_credit_used) > 0.009) {

            document.getElementById("usedCreditInfo").hidden = false;

            document.getElementById("usedCreditAmount").textContent =

                money(currentReturn.store_credit_used);

        }



        var supplier = suppliers.find(function (item) {

            return String(item.code || "") ===

                String(currentReturn.supplier_code || "");

        });



        if (!supplier) {

            throw new Error("Return Supplier is not available.");

        }



        selectGlobal(

            supplierSelect,

            document.getElementById("supplierRef"),

            supplier.ref

        );



        document.getElementById("supplierRef").disabled = true;



        await loadPurchases(currentReturn.purchase_no);



        document.getElementById("purchaseRef").disabled = true;



        document.getElementById("refundRows").innerHTML = "";



        (currentReturn.refunds || []).forEach(function (refund) {

            addRefundMode(Number(refund.mode), refund);

        });



        if (!(currentReturn.refunds || []).length) {

            document.getElementById("refundRows").innerHTML =

                '<tr><td colspan="5" class="text-center text-secondary py-4">' +

                'No Refund entered yet.</td></tr>';

        }



        updateSettlement();

    }



    async function prefillPurchase() {

        if (!prefillPurchaseRef || editRef) {

            return;

        }



        var response = await App.api(

            "api/purchases.php?ref=" + encodeURIComponent(prefillPurchaseRef)

        );



        var purchase =

            response.data && response.data.purchase

                ? response.data.purchase

                : null;



        if (!purchase) {

            return;

        }



        var supplier = suppliers.find(function (item) {

            return String(item.code || "") === String(purchase.supplier_code || "");

        });



        if (!supplier) {

            return;

        }



        selectGlobal(

            supplierSelect,

            document.getElementById("supplierRef"),

            supplier.ref

        );



        await loadPurchases(purchase.purchase_no);

    }



    function buildPayload() {

        if (!currentPurchase) {

            throw new Error("Select Purchase Invoice.");

        }



        var items = [];



        document.querySelectorAll(".return-item-row").forEach(function (row) {

            if (num(row.dataset.returnBase) <= 0.0005) {

                return;

            }



            var reason = row.querySelector(".js-reason").value;



            if (!reason) {

                throw new Error("Select Return Reason for every returned Product.");

            }



            items.push({

                purchase_item_ref: row.dataset.itemRef,

                return_primary_qty: num(row.querySelector(".js-return-primary").value),

                return_secondary_qty: row.querySelector(".js-return-secondary")
                    ? num(row.querySelector(".js-return-secondary").value) : 0,
                return_free_primary_qty: num(row.querySelector(".js-return-free-primary").value),
                return_free_secondary_qty: row.querySelector(".js-return-free-secondary")
                    ? num(row.querySelector(".js-return-free-secondary").value) : 0,
                reason: reason

            });

        });



        if (!items.length) {

            throw new Error("Enter Return Qty for at least one Product.");

        }



        var refunds = [];



        document.querySelectorAll("#refundRows tr[data-mode]").forEach(function (row) {

            var amount = num(row.querySelector(".js-refund-amount").value);



            if (amount <= 0.009) {

                return;

            }



            var accountRef = row.querySelector(".js-account").value;



            if (!accountRef) {

                throw new Error("Select Account for every Refund.");

            }



            refunds.push({

                mode: Number(row.dataset.mode),

                account_ref: accountRef,

                amount: amount,

                reference_no: row.querySelector(".js-reference")

                    ? row.querySelector(".js-reference").value

                    : "",

                cheque_no: row.querySelector(".js-cheque-no")

                    ? row.querySelector(".js-cheque-no").value

                    : "",

                cheque_date: row.querySelector(".js-cheque-date")

                    ? row.querySelector(".js-cheque-date").value

                    : ""

            });

        });



        var returnTotal = num(document.getElementById("returnTotal").dataset.value);

        var refund = refundTotal();

        var original = Math.min(returnTotal, purchaseOriginalOutstanding());
        var older = Math.min(Math.max(0,round2(returnTotal-original)),num(currentPurchase?.older_balance_due));
        var excess = round2(returnTotal - original - older);
        if (refund > excess + 0.009) {
            throw new Error("Original Purchase and older supplier dues must be settled first. Supplier refund cannot exceed " + money(excess) + ".");
        }
        var credit = round2(returnTotal - refund);



        var payload = {

            return_date: document.getElementById("returnDate").value,

            supplier_ref: document.getElementById("supplierRef").value,

            purchase_ref: document.getElementById("purchaseRef").value,

            reference_no: document.getElementById("referenceNo").value,

            notes: document.getElementById("notes").value,

            items: items,

            refunds: refunds,

            store_credit: credit

        };



        if (editRef) {

            payload.ref = editRef;

        }



        return payload;

    }



    async function saveReturn() {

        var button = document.getElementById("saveReturn");



        try {

            button.disabled = true;



            var response = await App.api(

                "api/purchase-returns.php",

                {

                    method: editRef ? "PUT" : "POST",

                    body: buildPayload()

                }

            );



            if (window.showToast) {

                showToast(

                    response.message || "Purchase Return saved.",

                    { type: "success", duration: 3 }

                );

            }



            window.location.href = "purchase-return-list.php";

        } catch (error) {

            App.showError(

                error,

                error.message || "Unable to save Purchase Return."

            );



            button.disabled = false;

        }

    }



    document.querySelectorAll(".js-refund-mode").forEach(function (button) {

        button.addEventListener("click", function () {

            addRefundMode(Number(this.dataset.mode));

        });

    });



    document.getElementById("storeCredit").addEventListener("input", updateSettlement);



    document.getElementById("supplierRef").addEventListener("change", async function () {

        if (editRef) {

            return;

        }



        try {

            await loadPurchases();

        } catch (error) {

            App.showError(error, "Unable to load Purchases.");

        }

    });



    document.getElementById("purchaseRef").addEventListener("change", async function () {

        try {

            await loadPurchase();

        } catch (error) {

            App.showError(error, "Unable to load Purchase Items.");

        }

    });



    document.getElementById("saveReturn").addEventListener("click", saveReturn);



    document.addEventListener("DOMContentLoaded", async function () {

        try {

            await loadOptions();



            if (editRef) {

                await loadEdit();

            } else {

                await prefillPurchase();

            }

        } catch (error) {

            document.getElementById("saveReturn").disabled = true;

            App.showError(error, "Unable to load Purchase Return.");

        }



        calculateTotals();

        updateSettlement();



        if (window.lucide) {

            window.lucide.createIcons();

        }

    });



    if (window.lucide) {

        window.lucide.createIcons();

    }

})();

</script>

</body>

</html>
