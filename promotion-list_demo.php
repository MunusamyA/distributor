<?php
require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'scheme List';

$headStyles = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css'
];

$headScripts = [
    'https://code.jquery.com/jquery-3.7.1.min.js',
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js',
    'https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js',
    'https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js'
];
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

<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">

<?php foreach ($headStyles as $styleUrl): ?>
<link rel="stylesheet" href="<?php echo web_h($styleUrl); ?>">
<?php endforeach; ?>

<link rel="stylesheet" href="assets/css/style.css">

<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>

<?php foreach ($headScripts as $scriptUrl): ?>
<script src="<?php echo web_h($scriptUrl); ?>"></script>
<?php endforeach; ?>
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

<div class="page-head">
    <div>
        <h1>scheme List</h1>
        <p>Manage date-based product and scope offer rules.</p>
    </div>

    <a id="addButton" class="btn btn-primary" href="promotion-form.php" hidden>
        <i data-lucide="plus"></i> Add Scheme
    </a>
</div>

<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 mb-3">

    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon blue"><i data-lucide="tags"></i></span>
                    <div>
                        <div class="kpi-label">TOTAL OFFERS</div>
                        <div class="kpi-value" id="kpiTotal">0</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon green"><i data-lucide="circle-check"></i></span>
                    <div>
                        <div class="kpi-label">ACTIVE OFFERS</div>
                        <div class="kpi-value" id="kpiActive">0</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon teal"><i data-lucide="calendar-clock"></i></span>
                    <div>
                        <div class="kpi-label">UPCOMING OFFERS</div>
                        <div class="kpi-value" id="kpiUpcoming">0</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon orange"><i data-lucide="calendar-x"></i></span>
                    <div>
                        <div class="kpi-label">EXPIRED OFFERS</div>
                        <div class="kpi-value" id="kpiExpired">0</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<div class="card table-card">

    <div class="card-header">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3 align-items-end w-100">

            <div class="col">
                <label class="form-label" for="promotionSearch">Search</label>
                <input id="promotionSearch" class="form-control" type="text"
                       autocomplete="off" placeholder="Product, scope or offer type">
            </div>

            <div class="col">
                <label class="form-label" for="statusFilter">Status</label>
                <select id="statusFilter" class="form-select">
                    <option value="">All Status</option>
                    <option value="Active">Active</option>
                    <option value="Upcoming">Upcoming</option>
                    <option value="Expired">Expired</option>
                    <option value="Inactive">Inactive</option>
                </select>
            </div>

            <div class="col">
                <label class="form-label" for="typeFilter">Offer Type</label>
                <select id="typeFilter" class="form-select">
                    <option value="">All Types</option>
                </select>
            </div>

        </div>
    </div>

    <div class="table-scroll">
        <table id="promotionTable" class="display data-table w-100">
            <thead>
            <tr>
                <th>Product / Scope</th>
                <th>Offer Type</th>
                <th>Validity</th>
                <th>Status</th>
                <th>Action</th>
            </tr>
            </thead>
        </table>
    </div>

</div>

<script>
(function ($, window, document) {
    "use strict";

    if (!window.AppDataTable || !AppDataTable.ensureAvailable()) return;

    var listActions = [];
    var formActions = [];
    var searchTimer = null;
    var has = AppDataTable.has;

    function esc(value) {
        return $("<div>")
            .text(value == null ? "" : String(value))
            .html();
    }

    function statusBadge(value) {
        if (value === "Active") {
            return '<span class="dt-status active">Active</span>';
        }

        if (value === "Inactive") {
            return '<span class="dt-status inactive">Inactive</span>';
        }

        return '<span class="badge">' + esc(value) + '</span>';
    }

    var table = AppDataTable.init(
        "#promotionTable",
        {
            serverSide: false,
            searching: true,
            appSearch: false,
            pageLength: 10,
            lengthMenu: [
                [10,25,50,100],
                [10,25,50,100]
            ],
            order: [],
            scrollX: false,
            autoWidth: false,
            data: [],

            buttons: [
                {
                    extend: "copyHtml5",
                    text: "Copy",
                    title: "scheme List",
                    exportOptions: {columns:[0,1,2,3]}
                },
                {
                    extend: "csvHtml5",
                    text: "CSV",
                    title: "scheme List",
                    exportOptions: {columns:[0,1,2,3]}
                },
                {
                    extend: "excelHtml5",
                    text: "Excel",
                    title: "scheme List",
                    exportOptions: {columns:[0,1,2,3]}
                },
                {
                    extend: "pdfHtml5",
                    text: "PDF",
                    title: "scheme List",
                    orientation: "landscape",
                    pageSize: "A4",
                    exportOptions: {columns:[0,1,2,3]}
                },
                {
                    extend: "print",
                    text: "Print",
                    title: "scheme List",
                    exportOptions: {columns:[0,1,2,3]}
                }
            ],

            columns: [
                {
                    data: "applies_to",
                    defaultContent: "-"
                },
                {
                    data: "promotion_type_label",
                    defaultContent: "-"
                },
                {
                    data: "validity",
                    defaultContent: "-"
                },
                {
                    data: "status_label",
                    render: function (value, type) {
                        return type === "display"
                            ? statusBadge(value)
                            : value;
                    }
                },
                {
                    data: null,
                    orderable: false,
                    searchable: false,
                    className: "table-action-icons",
                    render: function (data, type, row) {
                        if (type !== "display") return "";

                        var html = "";

                        if (has(formActions,3)) {
                            html +=
                                '<a class="table-icon-action" href="' +
                                esc(row.edit_url) +
                                '" title="Edit Promotion">' +
                                '<i data-lucide="pencil"></i>' +
                                '</a>';
                        }

                        if (has(formActions,4)) {
                            html +=
                                '<button type="button" class="table-icon-action danger js-delete" ' +
                                'data-ref="' + esc(row.ref) + '" ' +
                                'title="Delete Promotion">' +
                                '<i data-lucide="trash-2"></i>' +
                                '</button>';
                        }

                        return html || "—";
                    }
                }
            ],

            language: {
                emptyTable: "No Promotion records found.",
                zeroRecords: "No matching Promotion records found."
            },

            drawCallback: function () {
                if (window.lucide) {
                    window.lucide.createIcons();
                }
            }
        }
    );

    (function () {
        var tableElement = document.getElementById("promotionTable");
        var card = tableElement
            ? tableElement.closest(".table-card")
            : null;

        var row = card
            ? card.querySelector(".app-table-search-row")
            : null;

        if (row) row.remove();
    })();

    function updateSummary(summary) {
        summary = summary || {};

        document.getElementById("kpiTotal").textContent =
            Number(summary.total || 0).toLocaleString("en-IN");

        document.getElementById("kpiActive").textContent =
            Number(summary.active || 0).toLocaleString("en-IN");

        document.getElementById("kpiUpcoming").textContent =
            Number(summary.upcoming || 0).toLocaleString("en-IN");

        document.getElementById("kpiExpired").textContent =
            Number(summary.expired || 0).toLocaleString("en-IN");
    }

    function applyColumnFilters() {
        var status = document.getElementById("statusFilter").value;
        var offerType = document.getElementById("typeFilter").value;

        table
            .column(3)
            .search(
                status
                    ? "^" + $.fn.dataTable.util.escapeRegex(status) + "$"
                    : "",
                true,
                false
            );

        table
            .column(1)
            .search(
                offerType
                    ? "^" + $.fn.dataTable.util.escapeRegex(offerType) + "$"
                    : "",
                true,
                false
            );

        table.draw();
    }

    async function loadList() {
        try {
            var result = await App.api(
                "api/promotions.php?list=1"
            );

            var data = result.data || {};

            listActions = (data.list_actions || []).map(Number);
            formActions = (data.form_actions || []).map(Number);

            document.getElementById("addButton").hidden =
                !has(formActions,2);

            updateSummary(data.summary);

            var typeFilter =
                document.getElementById("typeFilter");

            typeFilter.innerHTML =
                '<option value="">All Types</option>';

            (data.promotion_types || []).forEach(
                function (item) {
                    var option =
                        document.createElement("option");

                    option.value =
                        item.label;

                    option.textContent =
                        item.label;

                    typeFilter.appendChild(option);
                }
            );

            if (window.GlobalSelect) {
                GlobalSelect.init(
                    "#statusFilter",
                    {placeholder:"All Status"}
                );

                GlobalSelect.init(
                    "#typeFilter",
                    {placeholder:"All Types"}
                );
            }

            table.clear();
            table.rows.add(data.rows || []);
            table.draw();

            AppDataTable.applyExportPermissions(
                table,
                listActions
            );
        } catch (error) {
            App.showError(
                error,
                "Unable to load Promotions."
            );
        }
    }

    document.getElementById("promotionSearch")
        .addEventListener(
            "input",
            function () {
                clearTimeout(searchTimer);

                var value =
                    this.value.trim();

                searchTimer =
                    setTimeout(
                        function () {
                            table.search(value).draw();
                        },
                        300
                    );
            }
        );

    document.getElementById("statusFilter")
        .addEventListener(
            "change",
            applyColumnFilters
        );

    document.getElementById("typeFilter")
        .addEventListener(
            "change",
            applyColumnFilters
        );

    $("#promotionTable")
        .on(
            "click",
            ".js-delete",
            async function () {
                var ref =
                    this.getAttribute("data-ref") || "";

                if (!ref) return;

                if (!window.confirm(
                    "Are you sure you want to delete this Promotion Rule?"
                )) {
                    return;
                }

                this.disabled = true;

                try {
                    var result =
                        await App.api(
                            "api/promotions.php",
                            {
                                method:"DELETE",
                                body:{ref:ref}
                            }
                        );

                    showToast(
                        result.message ||
                        "Promotion Rule deleted.",
                        {
                            type:"success",
                            duration:2
                        }
                    );

                    loadList();
                } catch (error) {
                    App.showError(
                        error,
                        "Unable to delete Promotion Rule."
                    );

                    this.disabled = false;
                }
            }
        );

    loadList();

})(window.jQuery, window, document);
</script>

</section>

<?php require __DIR__ . '/include/footer.php'; ?>
</main>
</div>

<script src="assets/js/appearance.js"></script>
</body>
</html>
