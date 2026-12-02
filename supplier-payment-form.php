<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Supplier Payment';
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

            <div class="page-head">
                <div><h1 id="pageHeading">Supplier Payment</h1></div>
                <a href="supplier-payment-list.php" class="btn btn-outline-secondary">
                    <i data-lucide="list"></i> Payment List
                </a>
            </div>

            <div class="card mb-3">
                <div class="card-header">
                    <h2>Payment Information</h2>
                </div>
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
                        <div class="col">
                            <div class="field mb-0">
                                <label>Payment No.</label>
                                <input id="paymentNo" class="form-control" readonly>
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label class="required">Payment Date</label>
                                <input id="paymentDate" type="date" class="form-control" required>
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label class="required">Supplier</label>
                                <select id="supplierRef" class="form-select" data-placeholder="Select Supplier">
                                    <option value="">Select Supplier</option>
                                </select>
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label class="required">Payment Against</label>
                                <select id="paymentFor" class="form-select" data-placeholder="Select Payment Against">
                                    <option value="">Select Payment Against</option>
                                    <option value="1">Opening Balance</option>
                                    <option value="2">Overall</option>
                                    <option value="3">Particular Invoice</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <div class="row row-cols-1 row-cols-sm-3 g-3 mt-1">
                        <div class="col">
                            <div class="card h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="kpi-icon orange"><i data-lucide="landmark"></i></span>
                                        <div>
                                            <div class="kpi-label">Opening Payable</div>
                                            <div class="kpi-value" id="openingOutstanding">₹0.00</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col">
                            <div class="card h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="kpi-icon blue"><i data-lucide="receipt-text"></i></span>
                                        <div>
                                            <div class="kpi-label">Purchase Outstanding</div>
                                            <div class="kpi-value" id="purchaseOutstanding">₹0.00</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col">
                            <div class="card h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center gap-3">
                                        <span class="kpi-icon purple"><i data-lucide="wallet-cards"></i></span>
                                        <div>
                                            <div class="kpi-label">Total Outstanding</div>
                                            <div class="kpi-value" id="totalOutstanding">₹0.00</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div id="invoiceArea" class="row g-3 mt-1" hidden>
                        <div class="col-12 col-xl-6">
                            <div class="field mb-0">
                                <label class="required">Purchase Invoice</label>
                                <select id="purchaseRef" class="form-select" data-placeholder="Select Purchase Invoice">
                                    <option value="">Select Purchase Invoice</option>
                                </select>
                            </div>
                        </div>

                        <div class="col-12 col-xl-6">
                            <div class="card h-100">
                                <div class="card-body d-flex flex-wrap gap-4 align-items-center">
                                    <span>Invoice Total: <strong id="invoiceTotal">₹0.00</strong></span>
                                    <span>Paid/Credit: <strong id="invoiceSettled">₹0.00</strong></span>
                                    <span>Balance: <strong id="invoiceBalance">₹0.00</strong></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-3 mb-3">

                <!-- LEFT: PAYMENT AMOUNT -->
                <div class="col-12 col-xl-6">
                    <div class="card h-100">
                        <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap">
                            <h2 class="m-0">Payment Amount</h2>

                            <div class="d-flex gap-1 flex-wrap">
                                <button type="button" class="btn btn-success btn-sm js-payment-mode" data-mode="1">
                                    Cash
                                </button>
                                <button type="button" class="btn btn-primary btn-sm js-payment-mode" data-mode="2">
                                    UPI
                                </button>
                                <button type="button" class="btn btn-info btn-sm js-payment-mode" data-mode="3">
                                    Bank
                                </button>
                                <button type="button" class="btn btn-warning btn-sm js-payment-mode" data-mode="4">
                                    Cheque
                                </button>
                            </div>
                        </div>

                        <div class="card-body d-flex flex-column">
                            <div class="row g-2 align-items-center mb-2 d-none d-md-flex">
                                <div class="col-2"><div class="small fw-semibold text-secondary">Mode</div></div>
                                <div class="col-4"><div class="small fw-semibold text-secondary">Account</div></div>
                                <div class="col-2"><div class="small fw-semibold text-secondary">Amount</div></div>
                                <div class="col-3"><div class="small fw-semibold text-secondary">Reference / Cheque</div></div>
                                <div class="col-1"></div>
                            </div>

                            <div id="paymentRows"></div>

                            <div class="row g-2 align-items-center border-top pt-3 mt-2">
                                <div class="col-7">
                                    <label class="form-label mb-0" for="settlementDiscount">Settlement Discount</label>
                                    <div class="small text-secondary">Reduces invoice balance only. No Cash/Bank movement.</div>
                                </div>
                                <div class="col-5">
                                    <input id="settlementDiscount" class="form-control form-control-sm text-end" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" value="0.00" placeholder="0.00">
                                </div>
                            </div>

                            <div class="d-flex justify-content-between align-items-center pt-3">
                                <span>Payment Total</span>
                                <strong id="paymentTotal">₹0.00</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center pt-2">
                                <span class="fw-semibold">Total Settlement</span>
                                <strong class="fs-5" id="totalSettlement">₹0.00</strong>
                            </div>
                        </div>
                    </div>
                </div>


                <!-- RIGHT: ALLOCATION PREVIEW -->
                <div class="col-12 col-xl-6">
                    <div class="card h-100">
                        <div class="card-header">
                            <h2 class="m-0">Allocation Preview</h2>
                        </div>

                        <div class="table-scroll">
                            <table class="table align-middle mb-0">
                                <thead>
                                <tr>
                                    <th>Against</th>
                                    <th class="text-end">Outstanding</th>
                                    <th class="text-end">Payment</th>
                                    <th class="text-end">Settle Disc.</th>
                                    <th class="text-end">Balance</th>
                                </tr>
                                </thead>

                                <tbody id="allocationPreview">
                                <tr>
                                    <td colspan="5" class="text-center text-secondary py-4">
                                        Select Supplier and Payment Against.
                                    </td>
                                </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="card-body border-top mt-auto">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>Target Outstanding</span>
                                <strong id="targetOutstanding">₹0.00</strong>
                            </div>

                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>Payment Amount</span>
                                <strong id="allocationPaymentAmount">₹0.00</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>Settlement Discount</span>
                                <strong id="allocationSettlementDiscount">₹0.00</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span>Total Settlement</span>
                                <strong id="allocationTotalSettlement">₹0.00</strong>
                            </div>
                            <div class="d-flex justify-content-between align-items-center">
                                <span class="fw-semibold">Balance After Settlement</span>
                                <strong class="fs-5" id="balanceAfter">₹0.00</strong>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <div class="d-flex justify-content-end">
                <button id="savePayment" type="button" class="btn btn-primary">
                    <i data-lucide="save"></i> POST PAYMENT
                </button>
            </div>
        </section>

        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>

<script>
(function () {
    "use strict";

    var queryParams =
        new URLSearchParams(window.location.search);

    var reference =
        queryParams.get("ref") || "";

    var prefillSupplierRef =
        queryParams.get("supplier_ref") || "";

    var prefillPurchaseRef =
        queryParams.get("purchase_ref") || "";

    var suppliers = [];
    var accounts = [];
    var invoices = [];
    var invoiceByRef = {};
    var outstanding = {
        opening_outstanding:0,
        purchase_outstanding:0,
        total_outstanding:0
    };

    var supplierSelect = GlobalSelect.init("#supplierRef", {placeholder:"Select Supplier"});
    var paymentForSelect = GlobalSelect.init("#paymentFor", {placeholder:"Select Payment Against"});
    var purchaseSelect = GlobalSelect.init("#purchaseRef", {placeholder:"Select Purchase Invoice"});

    function money(value) {
        return "₹" + Number(value || 0).toLocaleString("en-IN", {
            minimumFractionDigits:2,
            maximumFractionDigits:2
        });
    }

    function num(value) {
        var n = parseFloat(value);
        return isFinite(n) ? n : 0;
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

    function today() {
        var d = new Date();
        return d.getFullYear() + "-" +
            String(d.getMonth()+1).padStart(2,"0") + "-" +
            String(d.getDate()).padStart(2,"0");
    }

    function modeName(mode) {
        return {1:"Cash",2:"UPI",3:"Bank",4:"Cheque"}[mode] || "Payment";
    }

    function accountsForMode(mode) {
        if (mode === 1) {
            return accounts.filter(function (account) {
                return Number(account.type) === 1;
            });
        }

        var bankAccounts = accounts.filter(function (account) {
            return Number(account.type) === 2;
        });

        if (mode === 2) {
            bankAccounts.sort(function (a, b) {
                var aHasUpi = String(a.upi_id || "").trim() !== "" ? 1 : 0;
                var bHasUpi = String(b.upi_id || "").trim() !== "" ? 1 : 0;
                return bHasUpi - aHasUpi;
            });
        }

        return bankAccounts;
    }

    function paymentTotal() {
        var total = 0;
        document.querySelectorAll("#paymentRows .js-pay-amount").forEach(function (input) {
            total += num(input.value);
        });
        return Number(total.toFixed(2));
    }

    function settlementDiscount() {
        return Number(num(document.getElementById("settlementDiscount").value).toFixed(2));
    }

    function totalSettlement() {
        return Number((paymentTotal() + settlementDiscount()).toFixed(2));
    }

    function selectedInvoice() {
        return invoiceByRef[document.getElementById("purchaseRef").value] || null;
    }

    function targetOutstanding() {
        var type = Number(document.getElementById("paymentFor").value || 0);
        if (type === 1) return num(outstanding.opening_outstanding);
        if (type === 2) return num(outstanding.total_outstanding);
        if (type === 3) {
            var invoice = selectedInvoice();
            return invoice ? num(invoice.balance_amount) : 0;
        }
        return 0;
    }

    function updateSummary() {
        var paid = paymentTotal();
        var discount = settlementDiscount();
        var settlement = Number((paid + discount).toFixed(2));
        var target = targetOutstanding();

        document.getElementById("paymentTotal").textContent = money(paid);
        document.getElementById("totalSettlement").textContent = money(settlement);
        document.getElementById("allocationPaymentAmount").textContent = money(paid);
        document.getElementById("allocationSettlementDiscount").textContent = money(discount);
        document.getElementById("allocationTotalSettlement").textContent = money(settlement);
        document.getElementById("targetOutstanding").textContent = money(target);
        document.getElementById("balanceAfter").textContent = money(Math.max(0, target - settlement));

        var invoice = selectedInvoice();
        document.getElementById("invoiceTotal").textContent = money(invoice ? invoice.grand_total : 0);
        document.getElementById("invoiceSettled").textContent = money(
            invoice ? num(invoice.paid_amount) + num(invoice.settlement_discount) + num(invoice.credit_used) : 0
        );
        document.getElementById("invoiceBalance").textContent = money(invoice ? invoice.balance_amount : 0);
        renderAllocationPreview();
    }



    function renderAllocationPreview() {
        var body = document.getElementById("allocationPreview");
        var type = Number(document.getElementById("paymentFor").value || 0);
        var remainingPayment = paymentTotal();
        var discount = settlementDiscount();
        var rows = [];
        var lastInvoiceIndex = null;

        function addRow(label, before, payment, settleDiscount) {
            before = num(before);
            payment = Math.min(num(payment), before);
            settleDiscount = Math.max(0, num(settleDiscount));
            rows.push({
                label:label,before:before,payment:payment,discount:settleDiscount,
                after:Math.max(0,before-payment-settleDiscount)
            });
            return rows.length-1;
        }

        if (!document.getElementById("supplierRef").value || !type) {
            body.innerHTML='<tr><td colspan="5" class="text-center text-secondary py-4">Select Supplier and Payment Against.</td></tr>';
            return;
        }

        if (type===1) {
            addRow("Opening Balance",outstanding.opening_outstanding,remainingPayment,0);
        } else if (type===3) {
            var invoice=selectedInvoice();
            if(invoice) addRow(invoice.purchase_no+" / "+invoice.supplier_invoice_no,invoice.balance_amount,remainingPayment,discount);
        } else {
            if(num(outstanding.opening_outstanding)>0 && remainingPayment>0){
                var openPay=Math.min(remainingPayment,num(outstanding.opening_outstanding));
                addRow("Opening Balance",outstanding.opening_outstanding,openPay,0);
                remainingPayment=Number((remainingPayment-openPay).toFixed(2));
            }
            invoices.forEach(function(invoice){
                if(remainingPayment<=0) return;
                var pay=Math.min(remainingPayment,num(invoice.balance_amount));
                if(pay<=0) return;
                lastInvoiceIndex=addRow(invoice.purchase_no+" / "+invoice.supplier_invoice_no,invoice.balance_amount,pay,0);
                remainingPayment=Number((remainingPayment-pay).toFixed(2));
            });
            if(discount>0 && lastInvoiceIndex!==null){
                var last=rows[lastInvoiceIndex];
                var capacity=Math.max(0,last.before-last.payment);
                last.discount=Math.min(discount,capacity);
                last.after=Math.max(0,last.before-last.payment-last.discount);
            }
        }

        if(!rows.length){
            body.innerHTML='<tr><td colspan="5" class="text-center text-secondary py-4">No outstanding amount available for this selection.</td></tr>';
            return;
        }

        body.innerHTML=rows.map(function(row){
            return '<tr><td>'+esc(row.label)+'</td><td class="text-end">'+money(row.before)+'</td><td class="text-end fw-bold">'+money(row.payment)+'</td><td class="text-end fw-bold">'+money(row.discount)+'</td><td class="text-end">'+money(row.after)+'</td></tr>';
        }).join("");
    }



    function addPaymentMode(mode, existingData) {
        var existing = document.querySelector('#paymentRows [data-mode="' + mode + '"]');
        if (existing) {
            existing.querySelector(".js-pay-amount").focus();
            return;
        }

        var availableAccounts = accountsForMode(mode);
        if (!availableAccounts.length) {
            var accountKind = mode === 1 ? "Cash" : "Bank";
            App.showError(
                new Error("No active " + accountKind + " account is configured."),
                "Account not available."
            );
            return;
        }

        var row = document.createElement("div");
        row.className = "row g-2 align-items-center mb-2";
        row.dataset.mode = String(mode);

        var detailField = '<div class="text-secondary small">—</div>';

        if (mode === 2 || mode === 3) {
            detailField =
                '<input class="form-control form-control-sm js-reference" ' +
                'type="text" maxlength="100" placeholder="Reference No.">';
        }

        if (mode === 4) {
            detailField =
                '<div class="row g-1">' +
                    '<div class="col-6">' +
                        '<input class="form-control form-control-sm js-cheque-no" ' +
                               'type="text" maxlength="100" placeholder="Cheque No.">' +
                    '</div>' +
                    '<div class="col-6">' +
                        '<input class="form-control form-control-sm js-cheque-date" ' +
                               'type="date">' +
                    '</div>' +
                '</div>';
        }

        row.innerHTML =
            '<div class="col-12 col-md-2">' +
                '<div class="fw-semibold text-nowrap">' + esc(modeName(mode)) + '</div>' +
            '</div>' +

            '<div class="col-12 col-md-4">' +
                '<select class="form-select form-select-sm js-account" data-placeholder="Select Account">' +
                    '<option value="">Select Account</option>' +
                '</select>' +
            '</div>' +

            '<div class="col-12 col-md-2">' +
                '<input class="form-control form-control-sm js-pay-amount" ' +
                       'type="text" inputmode="decimal" ' +
                       'data-validation="decimal" data-decimal-places="2" placeholder="Amount">' +
            '</div>' +

            '<div class="col-12 col-md-3">' +
                detailField +
            '</div>' +

            '<div class="col-12 col-md-1 d-flex justify-content-md-end">' +
                '<button type="button" class="btn btn-outline-danger btn-sm js-remove" title="Remove">' +
                    '<i data-lucide="trash-2"></i>' +
                '</button>' +
            '</div>';

        document.getElementById("paymentRows").appendChild(row);

        var accountSelect = GlobalSelect.init(row.querySelector(".js-account"), {
            placeholder:"Select Account"
        });

        accountSelect.setOptions(
            availableAccounts.map(function (account) {
                var suffix = "";

                if (mode === 2 && account.upi_id) {
                    suffix = " - " + account.upi_id;
                } else if (account.bank_name) {
                    suffix = " - " + account.bank_name;
                }

                return {
                    value:account.ref,
                    text:account.name + suffix
                };
            }),
            ""
        );

        /*
         * Auto account selection:
         * Cash   -> Default Cash account, otherwise first Cash account.
         * UPI    -> Bank account with UPI ID first, otherwise first Bank account.
         * Bank   -> First active Bank account.
         * Cheque -> First active Bank account.
         */
        var autoAccount = null;

        if (mode === 1) {
            autoAccount = availableAccounts.find(function (account) {
                return Number(account.default_cash) === 1;
            }) || availableAccounts[0];
        } else if (mode === 2) {
            autoAccount = availableAccounts.find(function (account) {
                return String(account.upi_id || "").trim() !== "";
            }) || availableAccounts[0];
        } else {
            autoAccount = availableAccounts[0];
        }

        if (existingData) {
            var editAccount =
                availableAccounts.find(function (account) {
                    return String(account.code || "") ===
                        String(existingData.account_code || "");
                }) ||
                availableAccounts.find(function (account) {
                    return String(account.name || "") ===
                        String(existingData.account_name || "");
                }) ||
                availableAccounts[0];

            if (editAccount) {
                selectGlobal(
                    accountSelect,
                    row.querySelector(".js-account"),
                    editAccount.ref
                );
            }
        } else if (autoAccount) {
            selectGlobal(
                accountSelect,
                row.querySelector(".js-account"),
                autoAccount.ref
            );
        }

        if (existingData) {
            row.querySelector(".js-pay-amount").value =
                Number(existingData.amount || 0).toFixed(2);

            if (row.querySelector(".js-reference")) {
                row.querySelector(".js-reference").value =
                    existingData.reference_no || "";
            }

            if (row.querySelector(".js-cheque-no")) {
                row.querySelector(".js-cheque-no").value =
                    existingData.cheque_no || "";
            }

            if (row.querySelector(".js-cheque-date")) {
                row.querySelector(".js-cheque-date").value =
                    existingData.cheque_date || "";
            }
        } else {
            var currentTarget = targetOutstanding();
            var remaining = Math.max(0, currentTarget - paymentTotal());

            if (remaining > 0) {
                row.querySelector(".js-pay-amount").value =
                    remaining.toFixed(2);
            }
        }

        row.querySelector(".js-pay-amount").addEventListener("input", updateSummary);
        row.querySelector(".js-pay-amount").addEventListener("change", updateSummary);

        row.querySelector(".js-remove").addEventListener("click", function () {
            if (accountSelect && typeof accountSelect.close === "function") {
                accountSelect.close(false);
            }

            row.remove();
            updateSummary();
        });

        if (window.lucide) {
            window.lucide.createIcons();
        }

        updateSummary();
        row.querySelector(".js-pay-amount").focus();
    }

    function fillInvoices() {
        invoiceByRef = {};
        invoices.forEach(function (invoice) {
            invoiceByRef[invoice.ref] = invoice;
        });

        purchaseSelect.setOptions(
            invoices.map(function (invoice) {
                return {
                    value:invoice.ref,
                    text:invoice.purchase_no + " / " + invoice.supplier_invoice_no +
                        " - Balance " + money(invoice.balance_amount)
                };
            }),
            ""
        );
    }

    async function loadOutstanding() {
        var supplierRef = document.getElementById("supplierRef").value;

        outstanding = {
            opening_outstanding:0,
            purchase_outstanding:0,
            total_outstanding:0
        };
        invoices = [];
        fillInvoices();

        if (!supplierRef) {
            document.getElementById("openingOutstanding").textContent = money(0);
            document.getElementById("purchaseOutstanding").textContent = money(0);
            document.getElementById("totalOutstanding").textContent = money(0);
            updateSummary();
            return;
        }

        try {
            var outstandingUrl =
                "api/supplier-payments.php?outstanding=1&supplier_ref=" +
                encodeURIComponent(supplierRef);

            if (reference) {
                outstandingUrl +=
                    "&exclude_payment_ref=" +
                    encodeURIComponent(reference);
            }

            var response = await App.api(outstandingUrl);
            outstanding = (response.data || {}).outstanding || outstanding;
            invoices = outstanding.invoices || [];

            document.getElementById("openingOutstanding").textContent = money(outstanding.opening_outstanding);
            document.getElementById("purchaseOutstanding").textContent = money(outstanding.purchase_outstanding);
            document.getElementById("totalOutstanding").textContent = money(outstanding.total_outstanding);

            fillInvoices();
            updatePaymentForAvailability();
            updateSummary();
        } catch (error) {
            App.showError(error, "Unable to load Supplier outstanding.");
        }
    }

    function updatePaymentForAvailability() {
        var type = Number(document.getElementById("paymentFor").value || 0);

        if (type === 1 && num(outstanding.opening_outstanding) <= 0) {
            selectGlobal(
                paymentForSelect,
                document.getElementById("paymentFor"),
                ""
            );
            type = 0;
        }

        if (type === 3 && !invoices.length) {
            selectGlobal(
                paymentForSelect,
                document.getElementById("paymentFor"),
                ""
            );
            type = 0;
        }

        document.getElementById("invoiceArea").hidden = type !== 3;
    }

    function onPaymentForChange() {
        var type=Number(document.getElementById("paymentFor").value||0);
        document.getElementById("invoiceArea").hidden=type!==3;
        selectGlobal(
            purchaseSelect,
            document.getElementById("purchaseRef"),
            ""
        );

        var discountInput=document.getElementById("settlementDiscount");
        if(type===1){
            discountInput.value="0.00";
            discountInput.disabled=true;
        }else{
            discountInput.disabled=false;
        }
        updateSummary();
    }



    function buildPayload() {
        var supplierRef = document.getElementById("supplierRef").value;
        var paymentFor = Number(document.getElementById("paymentFor").value || 0);

        if (!supplierRef) throw new Error("Select Supplier.");
        if (!document.getElementById("paymentDate").value) throw new Error("Select Payment Date.");
        if (![1,2,3].includes(paymentFor)) throw new Error("Select Payment Against.");

        var payload = {
            supplier_ref:supplierRef,
            payment_date:document.getElementById("paymentDate").value,
            payment_for:paymentFor,
            settlement_discount:settlementDiscount(),
            payments:[]
        };

        if (reference) {
            payload.ref = reference;
        }

        if (paymentFor === 3) {
            payload.purchase_ref = document.getElementById("purchaseRef").value;
            if (!payload.purchase_ref) throw new Error("Select Purchase Invoice.");
        }

        document.querySelectorAll("#paymentRows > [data-mode]").forEach(function (row) {
            var amount = num(row.querySelector(".js-pay-amount").value);
            if (amount <= 0) return;

            var account = row.querySelector(".js-account").value;
            if (!account) throw new Error(modeName(Number(row.dataset.mode)) + ": select Account.");

            payload.payments.push({
                mode:Number(row.dataset.mode),
                account_ref:account,
                amount:amount,
                reference_no:row.querySelector(".js-reference") ? row.querySelector(".js-reference").value.trim() : "",
                cheque_no:row.querySelector(".js-cheque-no") ? row.querySelector(".js-cheque-no").value.trim() : "",
                cheque_date:row.querySelector(".js-cheque-date") ? row.querySelector(".js-cheque-date").value : ""
            });
        });

        if (!payload.payments.length) throw new Error("Add payment amount.");

        var total=paymentTotal();
        var discount=settlementDiscount();
        var settlement=Number((total+discount).toFixed(2));
        var target=targetOutstanding();

        if(target<=0) throw new Error("No outstanding amount is available for this selection.");
        if(paymentFor===1 && discount>0) throw new Error("Settlement Discount can be applied only to a Purchase Invoice.");
        if(settlement>target+0.01) throw new Error("Payment + Settlement Discount cannot exceed Target Outstanding "+money(target)+".");

        if(paymentFor===2 && discount>0){
            var remaining=total;
            if(num(outstanding.opening_outstanding)>0){
                remaining=Math.max(0,remaining-num(outstanding.opening_outstanding));
            }
            var lastInvoice=null,paidOnLast=0;
            invoices.forEach(function(invoice){
                if(remaining<=0) return;
                var take=Math.min(remaining,num(invoice.balance_amount));
                if(take>0){
                    lastInvoice=invoice; paidOnLast=take;
                    remaining=Number((remaining-take).toFixed(2));
                }
            });
            if(!lastInvoice) throw new Error("Overall Settlement Discount requires the payment to reach a Purchase Invoice.");
            var capacity=num(lastInvoice.balance_amount)-paidOnLast;
            if(capacity<=0.009) throw new Error("The final invoice receiving payment is already fully paid. Reduce Payment Amount before entering Settlement Discount.");
            if(discount>capacity+0.01) throw new Error("Settlement Discount cannot exceed "+money(capacity)+" remaining on "+lastInvoice.purchase_no+".");
        }

        return payload;
    }

    async function savePayment() {
        var button = document.getElementById("savePayment");

        try {
            var payload = buildPayload();
            button.disabled = true;
            button.textContent = reference ? "Updating..." : "Posting...";

            var response = await App.api("api/supplier-payments.php", {
                method:reference ? "PUT" : "POST",
                body:payload
            });

            var payment = response.data && response.data.payment
                ? response.data.payment
                : null;

            showToast(response.message || "Supplier Payment posted successfully.", {
                type:"success",
                duration:2
            });

            window.location.href =
                payment && payment.ref
                    ? "supplier-payment-view.php?ref=" + encodeURIComponent(payment.ref)
                    : "supplier-payment-list.php";
        } catch (error) {
            App.showError(error, error.message || "Unable to post Supplier Payment.");
            button.disabled = false;
            button.innerHTML = reference
                ? '<i data-lucide="save"></i> UPDATE PAYMENT'
                : '<i data-lucide="save"></i> POST PAYMENT';
            if (window.lucide) window.lucide.createIcons();
        }
    }

    function findSupplierOptionByCode(code) {
        code = String(code || "").trim().toLowerCase();

        return suppliers.find(function (supplier) {
            return String(supplier.code || "")
                .trim()
                .toLowerCase() === code;
        }) || null;
    }

    function findInvoiceByPurchase(purchase) {
        if (!purchase) {
            return null;
        }

        var purchaseNo =
            String(purchase.purchase_no || "")
                .trim()
                .toLowerCase();

        var supplierInvoiceNo =
            String(purchase.supplier_invoice_no || "")
                .trim()
                .toLowerCase();

        return invoices.find(function (invoice) {
            return String(invoice.purchase_no || "")
                .trim()
                .toLowerCase() === purchaseNo;
        }) ||
        invoices.find(function (invoice) {
            return supplierInvoiceNo !== "" &&
                String(invoice.supplier_invoice_no || "")
                    .trim()
                    .toLowerCase() === supplierInvoiceNo;
        }) ||
        null;
    }

    async function prefillFromSupplierLink(rawSupplierRef) {
        /*
         * The encrypted ref in the URL can be different from the ref generated
         * in the Payment options call. Resolve the Supplier first, then match
         * by stable Supplier Code.
         */
        var resolvedResponse =
            await App.api(
                "api/supplier-payments.php?outstanding=1&supplier_ref=" +
                encodeURIComponent(rawSupplierRef)
            );

        var resolvedOutstanding =
            (resolvedResponse.data || {}).outstanding || {};

        var resolvedSupplier =
            resolvedOutstanding.supplier || {};

        var supplier =
            findSupplierOptionByCode(resolvedSupplier.code);

        if (!supplier) {
            throw new Error(
                "The selected Supplier is not available in Supplier Payment."
            );
        }

        selectGlobal(
            supplierSelect,
            document.getElementById("supplierRef"),
            supplier.ref
        );

        await loadOutstanding();

        /*
         * From Supplier List the natural target is Overall.
         * User can still change it to Opening or Particular Invoice.
         */
        selectGlobal(
            paymentForSelect,
            document.getElementById("paymentFor"),
            "2"
        );

        document.getElementById("invoiceArea").hidden = true;
        document.getElementById("settlementDiscount").disabled = false;

        updateSummary();
    }

    async function prefillFromPurchaseLink(rawPurchaseRef) {
        /*
         * Load the Purchase record so we can match Supplier + Purchase using
         * stable codes instead of comparing encrypted refs across API calls.
         */
        var purchaseResponse =
            await App.api(
                "api/purchases.php?ref=" +
                encodeURIComponent(rawPurchaseRef)
            );

        var purchase =
            purchaseResponse.data &&
            purchaseResponse.data.purchase
                ? purchaseResponse.data.purchase
                : null;

        if (!purchase) {
            throw new Error("Purchase was not found.");
        }

        if (Number(purchase.status) !== 1) {
            throw new Error(
                "Deleted/Cancelled Purchase cannot receive a payment."
            );
        }

        if (Number(purchase.balance_total || 0) <= 0.009) {
            throw new Error(
                "This Purchase is already fully settled."
            );
        }

        var supplier =
            findSupplierOptionByCode(
                purchase.supplier_code
            );

        if (!supplier) {
            throw new Error(
                "The Purchase Supplier is not available in Supplier Payment."
            );
        }

        selectGlobal(
            supplierSelect,
            document.getElementById("supplierRef"),
            supplier.ref
        );

        await loadOutstanding();

        /*
         * Purchase List payment means this exact Purchase Invoice.
         */
        selectGlobal(
            paymentForSelect,
            document.getElementById("paymentFor"),
            "3"
        );

        document.getElementById("invoiceArea").hidden = false;
        document.getElementById("settlementDiscount").disabled = false;

        var invoice =
            findInvoiceByPurchase(purchase);

        if (!invoice) {
            throw new Error(
                "This Purchase is not available in the Supplier outstanding list."
            );
        }

        selectGlobal(
            purchaseSelect,
            document.getElementById("purchaseRef"),
            invoice.ref
        );

        updateSummary();
    }

    async function init() {
        document.getElementById("paymentDate").value = today();

        try {
            var response = await App.api(
                "api/supplier-payments.php?options=1"
            );

            var data = response.data || {};
            var options = data.options || {};

            suppliers = options.suppliers || [];
            accounts = options.accounts || [];

            supplierSelect.setOptions(
                suppliers.map(function (supplier) {
                    return {
                        value:supplier.ref,
                        text:supplier.code + " - " + supplier.name
                    };
                }),
                ""
            );

            if (!reference) {
                document.getElementById("paymentNo").value =
                    options.next_payment_no || "";

                if (prefillPurchaseRef) {
                    await prefillFromPurchaseLink(
                        prefillPurchaseRef
                    );
                } else if (prefillSupplierRef) {
                    await prefillFromSupplierLink(
                        prefillSupplierRef
                    );
                } else {
                    updateSummary();
                }

                return;
            }

            var paymentResponse = await App.api(
                "api/supplier-payments.php?ref=" +
                encodeURIComponent(reference)
            );

            var payment =
                paymentResponse.data &&
                paymentResponse.data.payment
                    ? paymentResponse.data.payment
                    : null;

            if (!payment) {
                throw new Error("Supplier Payment was not found.");
            }

            if (Number(payment.status) !== 1) {
                throw new Error("Cancelled Supplier Payment cannot be edited.");
            }

            document.getElementById("pageHeading").textContent =
                "Edit Supplier Payment";

            document.getElementById("savePayment").innerHTML =
                '<i data-lucide="save"></i> UPDATE PAYMENT';

            document.getElementById("paymentNo").value =
                payment.payment_no || "";

            document.getElementById("paymentDate").value =
                payment.payment_date || today();

            /*
             * IMPORTANT:
             * encrypted refs can differ between API calls.
             * Match the edit record to the CURRENT option list by stable code,
             * then select the current encrypted ref.
             */
            var editSupplier =
                suppliers.find(function (supplier) {
                    return String(supplier.code || "") ===
                        String(payment.supplier_code || "");
                }) ||
                suppliers.find(function (supplier) {
                    return String(supplier.name || "") ===
                        String(payment.supplier_name || "");
                });

            if (!editSupplier) {
                throw new Error(
                    "The Supplier used in this payment is not available in the current Supplier list."
                );
            }

            selectGlobal(
                supplierSelect,
                document.getElementById("supplierRef"),
                editSupplier.ref
            );

            /*
             * Load balances excluding this payment so the form sees the
             * original outstanding before this payment was posted.
             */
            await loadOutstanding();

            selectGlobal(
                paymentForSelect,
                document.getElementById("paymentFor"),
                String(payment.payment_for || 2)
            );

            document.getElementById("invoiceArea").hidden =
                Number(payment.payment_for || 0) !== 3;

            if (Number(payment.payment_for) === 3) {
                var targetAllocation =
                    (payment.allocations || []).find(function (allocation) {
                        return Number(allocation.type) === 2;
                    }) || null;

                var targetPurchaseNo =
                    targetAllocation
                        ? String(targetAllocation.purchase_no || "")
                        : "";

                var editInvoice =
                    invoices.find(function (invoice) {
                        return String(invoice.purchase_no || "") ===
                            targetPurchaseNo;
                    }) ||
                    invoices.find(function (invoice) {
                        return String(invoice.supplier_invoice_no || "") ===
                            String(
                                targetAllocation
                                    ? targetAllocation.supplier_invoice_no || ""
                                    : ""
                            );
                    });

                if (!editInvoice) {
                    throw new Error(
                        "The Purchase Invoice used by this payment is not available for edit."
                    );
                }

                selectGlobal(
                    purchaseSelect,
                    document.getElementById("purchaseRef"),
                    editInvoice.ref
                );
            }

            document.getElementById("paymentRows").innerHTML = "";
            document.getElementById("settlementDiscount").value=Number(payment.settlement_discount_total||0).toFixed(2);
            document.getElementById("settlementDiscount").disabled =
                Number(payment.payment_for || 0) === 1;

            (payment.splits || []).forEach(function (split) {
                addPaymentMode(Number(split.mode), split);
            });

            updateSummary();

            if (window.lucide) {
                window.lucide.createIcons();
            }
        } catch (error) {
            document.getElementById("savePayment").disabled = true;
            App.showError(
                error,
                reference
                    ? "Unable to load Supplier Payment for edit."
                    : "Unable to load Supplier Payment."
            );
        }
    }

    document.querySelectorAll(".js-payment-mode").forEach(function (button) {
        button.addEventListener("click", function () {
            addPaymentMode(Number(this.dataset.mode));
        });
    });

    document.getElementById("settlementDiscount").addEventListener("input", updateSummary);
    document.getElementById("settlementDiscount").addEventListener("change", updateSummary);
    document.getElementById("supplierRef").addEventListener("change", loadOutstanding);
    document.getElementById("paymentFor").addEventListener("change", onPaymentForChange);
    document.getElementById("purchaseRef").addEventListener("change", updateSummary);
    document.getElementById("savePayment").addEventListener("click", savePayment);
    document.addEventListener("DOMContentLoaded", init);

    if (window.lucide) window.lucide.createIcons();
})();
</script>
</body>
</html>
