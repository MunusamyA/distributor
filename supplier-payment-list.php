<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Supplier Payments';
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
            <script src="assets/js/global-select.js"></script>
            <script src="assets/js/datatable.js"></script>

            <div class="page-head">
                <div><h1>Supplier Payments</h1></div>
                <a id="makePaymentButton" href="supplier-payment-form.php" class="btn btn-primary" hidden>
                    <i data-lucide="badge-indian-rupee"></i> Make Payment
                </a>
            </div>

            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="list-checks"></i></span><div><div class="kpi-label">Payments</div><div class="kpi-value" id="kpiCount">0</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="indian-rupee"></i></span><div><div class="kpi-label">Posted Amount</div><div class="kpi-value" id="kpiPosted">₹0.00</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="calendar-days"></i></span><div><div class="kpi-label">Today Paid</div><div class="kpi-value" id="kpiToday">₹0.00</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon purple"><i data-lucide="calendar-range"></i></span><div><div class="kpi-label">This Month Paid</div><div class="kpi-value" id="kpiMonth">₹0.00</div></div></div></div></div></div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3">
                        <div class="col">
                            <div class="field mb-0">
                                <label>Search</label>
                                <input id="paymentSearch" class="form-control" type="search" autocomplete="off" placeholder="Payment no, supplier...">
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label>Supplier</label>
                                <select id="supplierFilter" class="form-select" data-placeholder="All Suppliers">
                                    <option value="">All Suppliers</option>
                                </select>
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label>Status</label>
                                <select id="statusFilter" class="form-select" data-placeholder="All Status">
                                    <option value="">All Status</option>
                                    <option value="1">Posted</option>
                                    <option value="0">Cancelled</option>
                                </select>
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label>From Date</label>
                                <input id="dateFrom" class="form-control" type="date">
                            </div>
                        </div>

                        <div class="col">
                            <div class="field mb-0">
                                <label>To Date</label>
                                <input id="dateTo" class="form-control" type="date">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="table-scroll">
                    <table id="paymentTable" class="display data-table">
                        <thead>
                        <tr>
                            <th>Payment No.</th>
                            <th>Date</th>
                            <th>Supplier</th>
                            <th class="text-end">Payment Amount</th>
                            <th class="text-end">Settle Disc.</th>
                            <th class="text-end">Total Settlement</th>
                            <th>Allocations</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                        </thead>
                    </table>
                </div>
            </div>
        </section>

        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>

<script>
(function ($) {
    "use strict";

    var allowedActions = [];
    var searchTimer = null;
    var supplierSelect = GlobalSelect.init("#supplierFilter", {placeholder:"All Suppliers"});
    var statusSelect = GlobalSelect.init("#statusFilter", {placeholder:"All Status"});

    function money(value) {
        return "₹" + Number(value || 0).toLocaleString("en-IN", {
            minimumFractionDigits:2,
            maximumFractionDigits:2
        });
    }

    function esc(value) {
        return $("<div>").text(value == null ? "" : String(value)).html();
    }

    function hasAction(id) {
        return allowedActions.map(Number).indexOf(Number(id)) !== -1;
    }

    async function loadFilterOptions() {
        try {
            var response = await App.api("api/supplier-payments.php?options=1");
            var data = response.data || {};
            var options = data.options || {};
            allowedActions = (data.allowed_actions || []).map(Number);

            supplierSelect.setOptions(
                (options.suppliers || []).map(function (supplier) {
                    return {
                        value:supplier.ref,
                        text:supplier.code + " - " + supplier.name
                    };
                }),
                ""
            );

            $("#makePaymentButton").prop("hidden", !(hasAction(30) || hasAction(2)));
        } catch (error) {
            App.showError(error, "Unable to load payment filters.");
        }
    }

    var table = AppDataTable.init("#paymentTable", {
        serverSide:true,
        searching:true,
        appSearch:false,
        pageLength:10,
        autoWidth:false,
        order:[],
        buttons:[
            {extend:"copyHtml5",text:"Copy",title:"Supplier Payments",action:AppDataTable.serverSideExportAction},
            {extend:"csvHtml5",text:"CSV",title:"Supplier Payments",action:AppDataTable.serverSideExportAction},
            {extend:"excelHtml5",text:"Excel",title:"Supplier Payments",action:AppDataTable.serverSideExportAction},
            {extend:"pdfHtml5",text:"PDF",title:"Supplier Payments",action:AppDataTable.serverSideExportAction},
            {extend:"print",text:"Print",title:"Supplier Payments",action:AppDataTable.serverSideExportAction}
        ],
        ajax:function (data, callback) {
            var params = new URLSearchParams();
            params.set("datatable","1");
            params.set("draw",data.draw);
            params.set("start",data.start);
            params.set("length",data.length);
            params.set("search[value]",data.search.value || "");
            params.set("supplier_ref",$("#supplierFilter").val() || "");
            params.set("status",$("#statusFilter").val() || "");
            params.set("date_from",$("#dateFrom").val() || "");
            params.set("date_to",$("#dateTo").val() || "");

            return App.api("api/supplier-payments.php?" + params.toString())
                .then(function (response) {
                    var payload = response.data || {};
                    var summary = payload.summary || {};
                    allowedActions = (payload.allowed_actions || []).map(Number);

                    AppDataTable.applyExportPermissions(table, allowedActions);
                    $("#makePaymentButton").prop("hidden", !(hasAction(30) || hasAction(2)));

                    $("#kpiCount").text(Number(summary.payment_count || 0));
                    $("#kpiPosted").text(money(summary.posted_amount));
                    $("#kpiToday").text(money(summary.today_amount));
                    $("#kpiMonth").text(money(summary.month_amount));

                    callback(payload.datatable || {
                        draw:data.draw,
                        recordsTotal:0,
                        recordsFiltered:0,
                        data:[]
                    });

                    window.setTimeout(function () {
                        if (window.lucide) window.lucide.createIcons();
                    }, 0);
                })
                .catch(function (error) {
                    App.showError(error, "Unable to load Supplier Payments.");
                    callback({
                        draw:data.draw,
                        recordsTotal:0,
                        recordsFiltered:0,
                        data:[]
                    });
                });
        },
        columns:[
            {data:"payment_no",render:esc},
            {data:"payment_date",render:esc},
            {data:null,render:function (row) {
                return esc(row.supplier_code + " - " + row.supplier_name);
            }},
            {data:"total_amount",className:"text-end",render:function (value) { return money(value); }},
            {data:"settlement_discount_total",className:"text-end",render:function (value) { return money(value); }},
            {data:"total_settlement",className:"text-end",render:function (value) { return money(value); }},
            {data:"allocation_count",render:function (value) {
                return esc(String(value || 0));
            }},
            {data:"status",render:function (value) {
                return Number(value) === 1
                    ? '<span class="badge success">Posted</span>'
                    : '<span class="badge danger">Cancelled</span>';
            }},
            {data:null,orderable:false,searchable:false,render:function (row) {
                var html = '<div class="table-action-icons">';
                html += '<a class="table-icon-action view" href="supplier-payment-view.php?ref=' +
                    encodeURIComponent(row.ref) + '" title="View"><i data-lucide="eye"></i></a>';

                if (Number(row.status) === 1 && hasAction(3)) {
                    html += '<a class="table-icon-action edit" href="supplier-payment-form.php?ref=' +
                        encodeURIComponent(row.ref) + '" title="Edit"><i data-lucide="pencil"></i></a>';
                }

                if (Number(row.status) === 1 && hasAction(4)) {
                    html += '<button type="button" class="table-icon-action delete js-delete" data-ref="' +
                        esc(row.ref) + '" title="Cancel Payment"><i data-lucide="trash-2"></i></button>';
                }

                html += '</div>';
                return html;
            }}
        ]
    });

    function reload() {
        table.ajax.reload(null, false);
    }

    $("#paymentSearch").on("input", function () {
        var value = this.value;
        window.clearTimeout(searchTimer);
        searchTimer = window.setTimeout(function () {
            table.search(value).draw();
        }, 250);
    });

    $("#supplierFilter,#statusFilter,#dateFrom,#dateTo").on("change", reload);

    $(document).on("click",".js-delete",async function () {
        var ref = this.dataset.ref;
        if (!ref) return;

        if (!window.confirm(
            "Cancel this Supplier Payment? Allocations and cash/bank ledger entries will be reversed. This DOES NOT physically return money from the supplier."
        )) {
            return;
        }

        try {
            var response = await App.api(
                "api/supplier-payments.php",
                {
                    method:"DELETE",
                    body:{ref:ref}
                }
            );

            showToast(
                response.message || "Supplier Payment cancelled.",
                {
                    type:"success",
                    duration:2
                }
            );

            reload();
        } catch (error) {
            App.showError(
                error,
                "Unable to cancel Supplier Payment."
            );
        }
    });

    loadFilterOptions();
})(window.jQuery);
</script>
</body>
</html>
