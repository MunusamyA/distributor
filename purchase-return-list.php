<?php

require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Purchase Returns';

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

                <div><h1>Purchase Returns</h1></div>



                <a

                    id="addReturnButton"

                    href="purchase-return-form.php"

                    class="btn btn-primary"

                    hidden

                >

                    <i data-lucide="plus"></i>

                    New Return

                </a>

            </div>



            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-5 g-3 mb-3">

                <div class="col">

                    <div class="card h-100">

                        <div class="card-body">

                            <div class="d-flex align-items-center gap-3">

                                <span class="kpi-icon blue">

                                    <i data-lucide="undo-2"></i>

                                </span>



                                <div>

                                    <div class="kpi-label">Total Returns</div>

                                    <div class="kpi-value" id="kpiCount">0</div>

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

                                    <div class="kpi-label">Return Amount</div>

                                    <div class="kpi-value" id="kpiAmount">₹0.00</div>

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

                                    <i data-lucide="banknote"></i>

                                </span>



                                <div>

                                    <div class="kpi-label">Refunded</div>

                                    <div class="kpi-value" id="kpiRefund">₹0.00</div>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>



                <div class="col">

                    <div class="card h-100">

                        <div class="card-body">

                            <div class="d-flex align-items-center gap-3">

                                <span class="kpi-icon orange">

                                    <i data-lucide="wallet-cards"></i>

                                </span>



                                <div>

                                    <div class="kpi-label">Credit Generated</div>

                                    <div class="kpi-value" id="kpiCredit">₹0.00</div>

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

                                    <i data-lucide="clock-3"></i>

                                </span>



                                <div>

                                    <div class="kpi-label">Pending</div>

                                    <div class="kpi-value" id="kpiPending">₹0.00</div>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>

            </div>



            <div class="card">

                <div class="card-body">

                    <div class="row row-cols-1 row-cols-md-2 g-3 mb-3">

                        <div class="col">

                            <div class="field mb-0">

                                <label for="returnSearch">Search</label>

                                <input

                                    id="returnSearch"

                                    class="form-control"

                                    type="search"

                                    placeholder="Return, supplier, purchase, invoice..."

                                >

                            </div>

                        </div>



                        <div class="col">

                            <div class="field mb-0">

                                <label for="statusFilter">Status</label>

                                <select

                                    id="statusFilter"

                                    class="form-select"

                                    data-placeholder="All Status"

                                >

                                    <option value="">All Status</option>

                                    <option value="1">Posted</option>

                                    <option value="0">Deleted</option>

                                </select>

                            </div>

                        </div>

                    </div>

                </div>



                <div class="table-scroll">

                    <table id="returnTable" class="display data-table">

                        <thead>

                        <tr>

                            <th>Return No.</th>

                            <th>Date</th>

                            <th>Supplier</th>

                            <th>Purchase</th>

                            <th>Invoice</th>

                            <th class="text-end">Return Total</th>

                            <th class="text-end">Refund</th>

                            <th class="text-end">Credit Generated</th>

                            <th class="text-end">Pending</th>

                            <th>Settlement</th>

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



    var actions = [];

    var timer = null;



    var statusSelect = GlobalSelect.init("#statusFilter", {

        placeholder: "All Status"

    });



    function hasAction(id) {

        return actions.map(Number).indexOf(Number(id)) !== -1;

    }



    function esc(value) {

        return $("<div>")

            .text(value == null ? "" : String(value))

            .html();

    }



    function money(value) {

        return "₹" + Number(value || 0).toLocaleString("en-IN", {

            minimumFractionDigits: 2,

            maximumFractionDigits: 2

        });

    }



    function settlementBadge(value) {

        var text = String(value || "PENDING").toUpperCase();

        var cls = text === "SETTLED"

            ? "success"

            : (text === "PARTIAL" ? "warning" : "danger");



        return '<span class="badge ' + cls + '">' + esc(text) + '</span>';

    }



    function statusBadge(value) {

        return Number(value) === 1

            ? '<span class="badge success">Posted</span>'

            : '<span class="badge danger">Deleted</span>';

    }



    async function deleteReturn(ref) {

        if (

            !window.confirm(

                "Delete this Purchase Return? Stock and Refund account movements will be reversed. Credit used on another Purchase must be released first."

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



            table.ajax.reload(null, false);

        } catch (error) {

            App.showError(

                error,

                error.message || "Unable to delete Purchase Return."

            );

        }

    }



    var table = AppDataTable.init("#returnTable", {

        serverSide: true,

        searching: true,

        appSearch: false,

        pageLength: 10,

        autoWidth: false,

        order: [],

        buttons: [

            {

                extend: "copyHtml5",

                text: "Copy",

                title: "Purchase Returns",

                action: AppDataTable.serverSideExportAction

            },

            {

                extend: "csvHtml5",

                text: "CSV",

                title: "Purchase Returns",

                action: AppDataTable.serverSideExportAction

            },

            {

                extend: "excelHtml5",

                text: "Excel",

                title: "Purchase Returns",

                action: AppDataTable.serverSideExportAction

            },

            {

                extend: "pdfHtml5",

                text: "PDF",

                title: "Purchase Returns",

                action: AppDataTable.serverSideExportAction

            },

            {

                extend: "print",

                text: "Print",

                title: "Purchase Returns",

                action: AppDataTable.serverSideExportAction

            }

        ],

        ajax: function (data, callback) {

            var p = new URLSearchParams();



            p.set("datatable", "1");

            p.set("draw", data.draw);

            p.set("start", data.start);

            p.set("length", data.length);

            p.set("search[value]", data.search.value || "");

            p.set("status", $("#statusFilter").val() || "");



            App.api("api/purchase-returns.php?" + p.toString())

                .then(function (response) {

                    var d = response.data || {};

                    var s = d.summary || {};



                    actions = (d.allowed_actions || []).map(Number);



                    AppDataTable.applyExportPermissions(

                        table,

                        actions

                    );



                    $("#addReturnButton").prop(

                        "hidden",

                        !hasAction(2)

                    );



                    $("#kpiCount").text(

                        Number(s.total_returns || 0)

                    );



                    $("#kpiAmount").text(

                        money(s.return_amount)

                    );



                    $("#kpiRefund").text(

                        money(s.refund_amount)

                    );



                    $("#kpiCredit").text(

                        money(s.store_credit_amount)

                    );



                    $("#kpiPending").text(

                        money(s.pending_amount)

                    );



                    callback(

                        d.datatable || {

                            draw: data.draw,

                            recordsTotal: 0,

                            recordsFiltered: 0,

                            data: []

                        }

                    );



                    setTimeout(function () {

                        if (window.lucide) {

                            window.lucide.createIcons();

                        }

                    }, 0);

                })

                .catch(function (error) {

                    App.showError(

                        error,

                        "Unable to load Purchase Returns."

                    );



                    callback({

                        draw: data.draw,

                        recordsTotal: 0,

                        recordsFiltered: 0,

                        data: []

                    });

                });

        },

        columns: [

            { data: "return_no", render: esc },

            { data: "return_date", render: esc },

            { data: "supplier_name", render: esc },

            { data: "purchase_no", render: esc },

            {

                data: "supplier_invoice_no",

                render: function (value) {

                    return esc(value || "—");

                }

            },

            {

                data: "grand_total",

                className: "text-end",

                render: money

            },

            {

                data: "refund_total",

                className: "text-end",

                render: money

            },

            {

                data: "store_credit_amount",

                className: "text-end",

                render: money

            },

            {

                data: "pending_total",

                className: "text-end",

                render: money

            },

            {

                data: "settlement_status",

                render: settlementBadge

            },

            {

                data: "status",

                render: statusBadge

            },

            {

                data: null,

                orderable: false,

                searchable: false,

                render: function (row) {

                    var html = '<div class="table-action-icons">';



                    html +=

                        '<a class="table-icon-action view" ' +

                        'href="purchase-return-view.php?ref=' +

                        encodeURIComponent(row.ref) +

                        '" title="View">' +

                        '<i data-lucide="eye"></i>' +

                        '</a>';



                    if (

                        Number(row.status) === 1 &&

                        hasAction(3)

                    ) {

                        html +=

                            '<a class="table-icon-action edit" ' +

                            'href="purchase-return-form.php?ref=' +

                            encodeURIComponent(row.ref) +

                            '" title="Edit / Update Settlement">' +

                            '<i data-lucide="pencil"></i>' +

                            '</a>';

                    }



                    if (

                        Number(row.status) === 1 &&

                        hasAction(4)

                    ) {

                        html +=

                            '<button type="button" ' +

                            'class="table-icon-action delete js-delete" ' +

                            'data-ref="' + esc(row.ref) + '" title="Delete">' +

                            '<i data-lucide="trash-2"></i>' +

                            '</button>';

                    }



                    return html + '</div>';

                }

            }

        ],

        drawCallback: function () {

            if (window.lucide) {

                window.lucide.createIcons();

            }



            document.querySelectorAll(".js-delete").forEach(function (button) {

                button.onclick = function () {

                    deleteReturn(this.dataset.ref);

                };

            });

        }

    });



    $("#returnSearch").on("input", function () {

        var value = this.value || "";



        clearTimeout(timer);



        timer = setTimeout(function () {

            table.search(value).draw();

        }, 250);

    });



    $("#statusFilter").on("change", function () {

        table.ajax.reload();

    });



    if (window.lucide) {

        window.lucide.createIcons();

    }

})(window.jQuery);

</script>

</body>

</html>
