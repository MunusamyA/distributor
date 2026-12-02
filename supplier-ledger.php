<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Supplier Ledger';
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

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css">
    <link rel="stylesheet" href="assets/css/style.css">

    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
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
            <script src="assets/js/datatable.js"></script>
            <script src="assets/js/global-select.js"></script>
<!-- TOP: EXACTLY 4 STATS -->
            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
                <div class="col">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-3">
                                <span class="kpi-icon orange">
                                    <i data-lucide="wallet-cards"></i>
                                </span>

                                <div>
                                    <div class="kpi-label">Opening Balance</div>
                                    <div class="kpi-value" id="sumOpening">₹0.00</div>
                                    <div class="kpi-meta" id="sumOpeningLabel">Settled</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-3">
                                <span class="kpi-icon blue">
                                    <i data-lucide="shopping-cart"></i>
                                </span>

                                <div>
                                    <div class="kpi-label">Total Purchase</div>
                                    <div class="kpi-value" id="sumPurchase">₹0.00</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-3">
                                <span class="kpi-icon green">
                                    <i data-lucide="indian-rupee"></i>
                                </span>

                                <div>
                                    <div class="kpi-label">Total Payment</div>
                                    <div class="kpi-value" id="sumPayment">₹0.00</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col">
                    <div class="card h-100">
                        <div class="card-body">
                            <div class="d-flex align-items-center gap-3">
                                <span class="kpi-icon purple">
                                    <i data-lucide="badge-indian-rupee"></i>
                                </span>

                                <div>
                                    <div class="kpi-label">Closing Balance</div>
                                    <div class="kpi-value" id="sumClosing">₹0.00</div>
                                    <div class="kpi-meta" id="sumClosingLabel">Settled</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SINGLE ROW FILTERS -->
            <div class="card form-card filter-card mb-3">
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3">

                        <div class="col">
                            <div class="field mb-0">
                                <label for="supplierRef" class="required">Supplier</label>

                                <select
                                    id="supplierRef"
                                    class="form-select"
                                    data-placeholder="Select Supplier"
                                >
                                    <option value="">Select Supplier</option>
                                </select>
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label for="transactionType">Transaction Type</label>

                                <select
                                    id="transactionType"
                                    class="form-select"
                                    data-placeholder="All Transactions"
                                >
                                    <option value="">All Transactions</option>
                                </select>
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label for="dateFrom">From Date</label>

                                <input
                                    id="dateFrom"
                                    type="date"
                                    class="form-control"
                                >
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label for="dateTo">To Date</label>

                                <input
                                    id="dateTo"
                                    type="date"
                                    class="form-control"
                                >
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label for="ledgerSearch">Search</label>

                                <input
                                    id="ledgerSearch"
                                    type="search"
                                    class="form-control"
                                    placeholder="Reference / Invoice / Transaction"
                                >
                            </div>
                        </div>

                    </div>
                </div>
            </div>

            <!-- LEDGER TABLE -->
            <div class="card table-card">
                <div class="card-header">
                    <div>
                        <h2>Transactions</h2>
                        <p id="supplierInfo">Select a Supplier to view Ledger.</p>
                    </div>
                </div>

                <div class="table-scroll">
                    <table
                        id="ledgerTable"
                        class="display data-table"
                        style="width:100%"
                    >
                        <thead>
                        <tr>
                            <th>Date</th>
                            <th>Transaction Type</th>
                            <th>Reference</th>
                            <th>Particulars</th>
                            <th class="text-end">Debit</th>
                            <th class="text-end">Credit</th>
                            <th class="text-end">Balance</th>
                            <th>Action</th>
                        </tr>
                        </thead>
                    </table>
                </div>

                <div class="card-footer">
                    <div class="row g-3 justify-content-end">

                        <div class="col-12 col-md-3">
                            <div class="d-flex justify-content-between gap-3">
                                <span>Total Debit</span>
                                <strong id="footerDebit">₹0.00</strong>
                            </div>
                        </div>

                        <div class="col-12 col-md-3">
                            <div class="d-flex justify-content-between gap-3">
                                <span>Total Credit</span>
                                <strong id="footerCredit">₹0.00</strong>
                            </div>
                        </div>

                        <div class="col-12 col-md-3">
                            <div class="d-flex justify-content-between gap-3">
                                <span class="fw-semibold">Closing Balance</span>
                                <strong id="footerClosing">₹0.00 Settled</strong>
                            </div>
                        </div>

                    </div>
                </div>
            </div>

        </section>

        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>

<script>
(function ($) {
    "use strict";

    if (
        !window.AppDataTable ||
        !AppDataTable.ensureAvailable()
    ) {
        return;
    }

    var supplierSelect = null;
    var typeSelect = null;
    var suppliers = [];
    var allowedActions = [];
    var searchTimer = null;
    var reloadTimer = null;

    function el(id) {
        return document.getElementById(id);
    }

    function esc(value) {
        return $("<div>")
            .text(value == null ? "" : String(value))
            .html();
    }

    function money(value) {
        return "₹" +
            Math.abs(
                Number(value || 0)
            ).toLocaleString(
                "en-IN",
                {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }
            );
    }

    function balanceText(value, label) {
        var n = Number(value || 0);

        if (Math.abs(n) <= 0.009) {
            return money(0) + " Settled";
        }

        return money(n) + " " +
            (
                label ||
                (
                    n > 0
                        ? "Cr"
                        : "Dr"
                )
            );
    }

    function balanceHtml(value, label) {
        var n = Number(value || 0);

        if (Math.abs(n) <= 0.009) {
            return '<strong>' +
                money(0) +
                '</strong> <span class="text-secondary">Settled</span>';
        }

        return '<strong>' +
            money(n) +
            '</strong> <span class="text-secondary">' +
            esc(
                label ||
                (
                    n > 0
                        ? "Cr"
                        : "Dr"
                )
            ) +
            '</span>';
    }

    function amountCell(value) {
        var n = Number(value || 0);

        return n > 0.009
            ? money(n)
            : "—";
    }

    function typeBadge(value) {
        return '<span class="badge">' +
            esc(value || "") +
            '</span>';
    }

    var table = AppDataTable.init(
        "#ledgerTable",
        {
            serverSide: false,
            processing: false,
            searching: true,
            appSearch: false,
            pageLength: 25,
            lengthMenu: [
                [10,25,50,100],
                [10,25,50,100]
            ],
            order: [],
            autoWidth: false,
            data: [],
            language: {
                emptyTable:
                    "Select a Supplier to view Ledger.",
                zeroRecords:
                    "No matching Ledger transactions found."
            },
            buttons: [
                {
                    extend: "copyHtml5",
                    text: "Copy",
                    title: "Supplier Ledger",
                    exportOptions: {
                        columns: [0,1,2,3,4,5,6]
                    }
                },
                {
                    extend: "csvHtml5",
                    text: "CSV",
                    title: "Supplier Ledger",
                    exportOptions: {
                        columns: [0,1,2,3,4,5,6]
                    }
                },
                {
                    extend: "excelHtml5",
                    text: "Excel",
                    title: "Supplier Ledger",
                    exportOptions: {
                        columns: [0,1,2,3,4,5,6]
                    }
                },
                {
                    extend: "pdfHtml5",
                    text: "PDF",
                    title: "Supplier Ledger",
                    orientation: "landscape",
                    pageSize: "A4",
                    exportOptions: {
                        columns: [0,1,2,3,4,5,6]
                    }
                },
                {
                    extend: "print",
                    text: "Print",
                    title: "Supplier Ledger",
                    exportOptions: {
                        columns: [0,1,2,3,4,5,6]
                    }
                }
            ],
            columns: [
                {
                    data: "date",
                    defaultContent: "—"
                },
                {
                    data: "type_label",
                    render: function (value, type) {
                        return type === "display"
                            ? typeBadge(value)
                            : String(value || "");
                    }
                },
                {
                    data: "reference",
                    defaultContent: "—"
                },
                {
                    data: "particulars",
                    defaultContent: "—",
                    render: function(value,type){ return type === "display" ? esc(value || "—") : String(value || ""); }
                },
                {
                    data: "debit",
                    className: "text-end",
                    render: function (value, type) {
                        return type === "display"
                            ? amountCell(value)
                            : Number(value || 0);
                    }
                },
                {
                    data: "credit",
                    className: "text-end",
                    render: function (value, type) {
                        return type === "display"
                            ? amountCell(value)
                            : Number(value || 0);
                    }
                },
                {
                    data: "running_balance",
                    className: "text-end",
                    render: function (value, type, row) {
                        return type === "display"
                            ? balanceHtml(
                                value,
                                row.balance_label
                            )
                            : Number(value || 0);
                    }
                },
                {
                    data: "view_url",
                    orderable: false,
                    searchable: false,
                    className: "table-action-icons",
                    render: function (value, type) {
                        if (type !== "display") {
                            return "";
                        }

                        if (!value) {
                            return '<span class="text-secondary">—</span>';
                        }

                        return (
                            '<a ' +
                                'class="table-icon-action view" ' +
                                'href="' + esc(value) + '" ' +
                                'title="View Transaction">' +
                                '<i data-lucide="eye"></i>' +
                            '</a>'
                        );
                    }
                }
            ],
            drawCallback: function () {
                if (window.lucide) {
                    window.lucide.createIcons();
                }
            }
        }
    );

    table.clear().draw();

    /*
     * Remove DataTable default search row.
     * This page already has one custom Search field.
     */
    (function () {
        var tableElement = el("ledgerTable");
        var card = tableElement
            ? tableElement.closest(".table-card")
            : null;
        var row = card
            ? card.querySelector(".app-table-search-row")
            : null;

        if (row) {
            row.remove();
        }
    })();

    function setGlobal(
        instance,
        element,
        value
    ) {
        value = value == null
            ? ""
            : String(value);

        if (
            instance &&
            typeof instance.selectValue === "function"
        ) {
            instance.selectValue(value);
            return;
        }

        if (
            instance &&
            typeof instance.setNativeValue === "function"
        ) {
            instance.setNativeValue(
                value,
                false
            );

            if (
                typeof instance.refresh === "function"
            ) {
                instance.refresh();
            }

            return;
        }

        element.value = value;

        if (
            instance &&
            typeof instance.refresh === "function"
        ) {
            instance.refresh();
        }
    }

    function fillOptions(data) {
        suppliers = data.suppliers || [];

        el("supplierRef").innerHTML =
            '<option value="">Select Supplier</option>';

        suppliers.forEach(function (supplier) {
            var option = document.createElement("option");

            option.value = supplier.ref;
            option.textContent =
                supplier.supplier_code +
                " - " +
                supplier.supplier_name +
                (
                    supplier.mobile
                        ? " | " + supplier.mobile
                        : ""
                );

            el("supplierRef").appendChild(option);
        });

        el("transactionType").innerHTML = "";

        (data.transaction_types || []).forEach(
            function (item) {
                var option = document.createElement("option");

                option.value = item.value;
                option.textContent = item.label;

                el("transactionType").appendChild(option);
            }
        );

        supplierSelect = GlobalSelect.init(
            "#supplierRef",
            {
                placeholder: "Select Supplier"
            }
        );

        typeSelect = GlobalSelect.init(
            "#transactionType",
            {
                placeholder: "All Transactions"
            }
        );
    }

    function clearSummary() {
        el("sumOpening").textContent = money(0);
        el("sumOpeningLabel").textContent = "Settled";

        el("sumPurchase").textContent = money(0);
        el("sumPayment").textContent = money(0);

        el("sumClosing").textContent = money(0);
        el("sumClosingLabel").textContent = "Settled";

        el("footerDebit").textContent = money(0);
        el("footerCredit").textContent = money(0);
        el("footerClosing").textContent =
            money(0) + " Settled";

        el("supplierInfo").textContent =
            "Select a Supplier to view Ledger.";
    }

    function setSummary(summary) {
        summary = summary || {};

        var opening =
            Number(
                summary.opening_balance || 0
            );

        var closing =
            Number(
                summary.closing_balance || 0
            );

        el("sumOpening").textContent =
            money(opening);

        el("sumOpeningLabel").textContent =
            Math.abs(opening) <= 0.009
                ? "Settled"
                : (
                    opening > 0
                        ? "Cr / Payable"
                        : "Dr / Advance"
                );

        el("sumPurchase").textContent =
            money(
                summary.purchases || 0
            );

        el("sumPayment").textContent =
            money(
                summary.payments || 0
            );

        el("sumClosing").textContent =
            money(closing);

        el("sumClosingLabel").textContent =
            Math.abs(closing) <= 0.009
                ? "Settled"
                : (
                    closing > 0
                        ? "Cr / Payable"
                        : "Dr / Supplier Advance"
                );

        el("footerDebit").textContent =
            money(
                summary.total_debit || 0
            );

        el("footerCredit").textContent =
            money(
                summary.total_credit || 0
            );

        el("footerClosing").textContent =
            balanceText(
                closing,
                summary.closing_label
            );
    }

    function scheduleLedgerReload() {
        clearTimeout(reloadTimer);

        reloadTimer = setTimeout(
            function () {
                loadLedger();
            },
            100
        );
    }

    async function loadLedger(
        supplierRefOverride
    ) {
        var supplierRef =
            supplierRefOverride ||
            el("supplierRef").value;

        if (!supplierRef) {
            table.clear().draw();
            clearSummary();
            return;
        }

        var params = new URLSearchParams();

        params.set(
            "supplier_ref",
            supplierRef
        );

        params.set(
            "date_from",
            el("dateFrom").value
        );

        params.set(
            "date_to",
            el("dateTo").value
        );

        params.set(
            "transaction_type",
            el("transactionType").value
        );

        try {
            var response = await App.api(
                "api/supplier-ledger.php?" +
                params.toString()
            );

            var data = response.data || {};

            allowedActions =
                (
                    data.allowed_actions ||
                    allowedActions ||
                    []
                ).map(Number);

            AppDataTable.applyExportPermissions(
                table,
                allowedActions
            );

            table.clear();
            table.rows.add(
                data.transactions || []
            );
            table.draw();

            setSummary(
                data.summary
            );

            if (data.supplier) {
                var info =
                    data.supplier.supplier_code +
                    " - " +
                    data.supplier.supplier_name;

                if (data.supplier.mobile) {
                    info +=
                        " | " +
                        data.supplier.mobile;
                }

                if (data.supplier.gstin) {
                    info +=
                        " | GSTIN: " +
                        data.supplier.gstin;
                }

                el("supplierInfo").textContent =
                    info;
            }

            /*
             * Deep-link support:
             * URL ref can be a valid encrypted Supplier reference
             * different from the ref generated by options.
             * Match back to current option by Supplier Code.
             */
            if (
                supplierRefOverride &&
                data.supplier
            ) {
                var optionSupplier =
                    suppliers.find(
                        function (supplier) {
                            return (
                                String(
                                    supplier.supplier_code || ""
                                ) ===
                                String(
                                    data.supplier.supplier_code || ""
                                )
                            );
                        }
                    );

                if (optionSupplier) {
                    setGlobal(
                        supplierSelect,
                        el("supplierRef"),
                        optionSupplier.ref
                    );
                }
            }

            if (window.lucide) {
                window.lucide.createIcons();
            }
        } catch (error) {
            App.showError(
                error,
                "Unable to load Supplier Ledger."
            );
        }
    }

    /*
     * NO Apply / Reset buttons.
     * Filters refresh automatically.
     */
    el("supplierRef").addEventListener(
        "change",
        scheduleLedgerReload
    );

    el("transactionType").addEventListener(
        "change",
        scheduleLedgerReload
    );

    el("dateFrom").addEventListener(
        "change",
        scheduleLedgerReload
    );

    el("dateTo").addEventListener(
        "change",
        scheduleLedgerReload
    );

    /*
     * Search filters the already loaded DataTable instantly.
     * No API request is needed for every character.
     */
    el("ledgerSearch").addEventListener(
        "input",
        function () {
            var value = this.value || "";

            clearTimeout(searchTimer);

            searchTimer = setTimeout(
                function () {
                    table.search(
                        value.trim()
                    ).draw();
                },
                250
            );
        }
    );

    App.api(
        "api/supplier-ledger.php?options=1"
    )
        .then(function (response) {
            var data = response.data || {};

            allowedActions =
                (
                    data.allowed_actions || []
                ).map(Number);

            fillOptions(data);

            AppDataTable.applyExportPermissions(
                table,
                allowedActions
            );

            var initialRef =
                new URLSearchParams(
                    window.location.search
                ).get("ref") || "";

            if (initialRef) {
                loadLedger(initialRef);
            }
        })
        .catch(function (error) {
            App.showError(
                error,
                "Unable to load Supplier Ledger options."
            );
        });

    if (window.lucide) {
        window.lucide.createIcons();
    }
})(window.jQuery);
</script>
</body>
</html>
