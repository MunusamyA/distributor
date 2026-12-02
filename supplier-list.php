<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Supplier List';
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
    <link rel="icon" href="assets/images/favicon.ico?v=1">
    <link rel="manifest" href="manifest.webmanifest?v=4">
    <?php render_frontend_config_script(); ?>
    <script src="assets/js/runtime.js"></script>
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
<script src="assets/js/global-select.js"></script>
<script src="assets/js/datatable.js"></script>

<div class="page-head">
    <div>
        <h1>Supplier Master</h1>
        <p>Maintain supplier contact, GST and opening balance information.</p>
    </div>
    <a class="btn btn-primary" id="addSupplier" href="supplier-form.php" style="display:none">
        <i data-lucide="plus"></i>Add Supplier
    </a>
</div>

<!-- Supplier KPIs: use the same Bootstrap structure as Customer Master. -->
<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
    <div class="col">
        <div class="card h-100"><div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="kpi-icon blue"><i data-lucide="contact-round"></i></span>
                <div class="flex-grow-1 min-w-0">
                    <div class="kpi-label">Total Suppliers</div>
                    <div class="kpi-value" id="supplierTotal">0</div>
                </div>
            </div>
        </div></div>
    </div>
    <div class="col">
        <div class="card h-100"><div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="kpi-icon green"><i data-lucide="circle-check-big"></i></span>
                <div class="flex-grow-1 min-w-0">
                    <div class="kpi-label">Active Suppliers</div>
                    <div class="kpi-value" id="supplierActive">0</div>
                </div>
            </div>
        </div></div>
    </div>
    <div class="col">
        <div class="card h-100"><div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="kpi-icon orange"><i data-lucide="indian-rupee"></i></span>
                <div class="flex-grow-1 min-w-0">
                    <div class="kpi-label">Opening Payable</div>
                    <div class="kpi-value" id="supplierPayable">₹0.00</div>
                </div>
            </div>
        </div></div>
    </div>
    <div class="col">
        <div class="card h-100"><div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="kpi-icon teal"><i data-lucide="wallet"></i></span>
                <div class="flex-grow-1 min-w-0">
                    <div class="kpi-label">Opening Advance</div>
                    <div class="kpi-value" id="supplierAdvance">₹0.00</div>
                </div>
            </div>
        </div></div>
    </div>
</div>

<!-- Compact, aligned filters above the existing server-side supplier table. -->
<div class="card table-card">
    <div class="card-header d-block">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-6">
                <div class="field mb-0">
                    <label for="supplierSearch">Search</label>
                    <input id="supplierSearch" class="form-control" type="search" autocomplete="off"
                           placeholder="Supplier code, name, mobile, GSTIN or city..." aria-label="Search suppliers">
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="field mb-0">
                    <label for="supplierStatusFilter">Status</label>
                    <select id="supplierStatusFilter" class="form-select" aria-label="Filter suppliers by status">
                        <option value="">All Statuses</option>
                        <option value="1">Active</option>
                        <option value="0">Inactive</option>
                    </select>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="field mb-0">
                    <label for="supplierTypeFilter">Supplier Type</label>
                    <select id="supplierTypeFilter" class="form-select" aria-label="Filter suppliers by supplier type">
                        <option value="">All Types</option>
                    </select>
                </div>
            </div>
        </div>
    </div>
    <div class="table-scroll">
        <table id="supplierTable" class="display data-table" style="width:100%">
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Supplier</th>
                    <th>Supplier Type</th>
                    <th>Mobile</th>
                    <th>GSTIN</th>
                    <th>State</th>
                    <th>Opening Balance</th>
                    <th>Status</th>
                    <th>Manage</th>
                </tr>
            </thead>
        </table>
    </div>
</div>

<script>
(function ($, window, document) {
    "use strict";
    if (!window.AppDataTable || !AppDataTable.ensureAvailable()) return;

    var actions = [];
    var statusFilterValue = "";
    var supplierTypeFilterValue = "";
    var addButton = document.getElementById("addSupplier");
    var typeFilterLoaded = false;

    function has(actionId) {
        return actions.indexOf(Number(actionId)) !== -1;
    }

    function escapeValue(value) {
        var div=document.createElement("div");
        div.textContent=value == null ? "" : String(value);
        return div.innerHTML;
    }

    function money(value, type) {
        var number = Number(value || 0);
        if (type !== "display") return number;
        return number.toLocaleString("en-IN", {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    async function changeStatus(row) {
        var activate = Number(row.status) !== 1;
        var label = activate ? "Activate" : "Deactivate";
        if (!window.confirm(label + ' supplier "' + row.supplier_name + '"?')) return;

        try {
            var result = await App.api("api/suppliers.php", {
                method: "PATCH",
                body: {
                    ref: row.ref,
                    status: activate ? 1 : 0
                }
            });
            showToast(result.message, { type: "success", duration: 2 });
            table.ajax.reload(null, false);
        } catch (error) {
            App.showError(error, "Unable to change supplier status.");
        }
    }

    var table = AppDataTable.init("#supplierTable", {
        serverSide: true,
        searching: true,
        searchDelay: 300,
        appSearch: false,
        appLoaderText: "Loading suppliers...",
        pageLength: 25,
        lengthMenu: [[10,25,50,100],[10,25,50,100]],
        order: [],
        scrollX: false,
        autoWidth: false,
        buttons: [
            { extend:"copyHtml5", text:"Copy", title:"Supplier Master", action:AppDataTable.serverSideExportAction, exportOptions:{columns:[0,1,2,3,4,5,6,7]} },
            { extend:"csvHtml5", text:"CSV", title:"Supplier Master", action:AppDataTable.serverSideExportAction, exportOptions:{columns:[0,1,2,3,4,5,6,7]} },
            { extend:"excelHtml5", text:"Excel", title:"Supplier Master", action:AppDataTable.serverSideExportAction, exportOptions:{columns:[0,1,2,3,4,5,6,7]} },
            { extend:"pdfHtml5", text:"PDF", title:"Supplier Master", orientation:"landscape", pageSize:"A4", action:AppDataTable.serverSideExportAction, exportOptions:{columns:[0,1,2,3,4,5,6,7]} },
            { extend:"print", text:"Print", title:"Supplier Master", action:AppDataTable.serverSideExportAction, exportOptions:{columns:[0,1,2,3,4,5,6,7]} }
        ],
        ajax: function (data, callback) {
            var params = new URLSearchParams();
            params.set("datatable", "1");
            params.set("draw", data.draw);
            params.set("start", data.start);
            params.set("length", data.length);
            params.set("search[value]", data.search.value || "");
            if (statusFilterValue !== "") params.set("status", statusFilterValue);
            if (supplierTypeFilterValue !== "") params.set("supplier_type", supplierTypeFilterValue);
            if (data.order && data.order[0]) {
                params.set("order[0][column]", data.order[0].column);
                params.set("order[0][dir]", data.order[0].dir);
            }

            App.api("api/suppliers.php?" + params.toString()).then(function (result) {
                actions = (result.data.allowed_actions || []).map(Number);
                addButton.style.display = has(2) ? "inline-flex" : "none";
                var stats = result.data.summary || {};
                document.getElementById("supplierTotal").textContent = Number(stats.total_suppliers || 0).toLocaleString("en-IN");
                document.getElementById("supplierActive").textContent = Number(stats.active_suppliers || 0).toLocaleString("en-IN");
                document.getElementById("supplierPayable").textContent = "₹" + money(stats.opening_payable || 0, "display");
                document.getElementById("supplierAdvance").textContent = "₹" + money(stats.opening_advance || 0, "display");
                if (!typeFilterLoaded) {
                    typeFilterLoaded = true;
                    var typeSelect = document.getElementById("supplierTypeFilter");
                    (result.data.supplier_types || []).forEach(function (value) {
                        var option = document.createElement("option");
                        option.value = String(value);
                        option.textContent = String(value);
                        typeSelect.appendChild(option);
                    });
                }
                AppDataTable.applyExportPermissions(table, actions);
                callback(result.data.datatable);
                setTimeout(function () {
                    if (window.lucide) window.lucide.createIcons();
                }, 0);
            }).catch(function (error) {
                App.showError(error, "Unable to load suppliers.");
                callback({ draw:data.draw, recordsTotal:0, recordsFiltered:0, data:[] });
            });
        },
        columns: [
            { data:"supplier_code", defaultContent:"-", render: function(v,t){ return t === "display" ? '<span class="badge blue">' + escapeValue(v || "-") + '</span>' : (v || "-"); } },
            { data:"supplier_name", defaultContent:"-", render: function(v,t,row){
                if (t !== "display") return v || "-";
                var name = '<div class="fw-semibold">' + escapeValue(v || "-") + '</div>';
                if (row.contact_person) name += '<div class="muted">Contact: ' + escapeValue(row.contact_person) + '</div>';
                return name;
            } },
            { data:"supplier_type", defaultContent:"-", orderable:false, render: function(v,t){ return t === "display" ? escapeValue(v || "-") : (v || "-"); } },
            {
                data:null,
                orderable:false,
                render:function (data, type, row) {
                    var value = row.mobile || "-";
                    if (type !== "display") return value;
                    var html = '<div>' + escapeValue(value) + '</div>';
                    if (row.email) html += '<div class="muted">' + escapeValue(row.email) + '</div>';
                    return html;
                }
            },
            { data:"gstin", defaultContent:"-", render: function(v,t){ return t === "display" ? escapeValue(v || "-") : (v || "-"); } },
            { data:"state_name", defaultContent:"-", orderable:false, render: function(v,t){ return t === "display" ? escapeValue(v || "-") : (v || "-"); } },
            { data:"opening_balance", render:money },
            {
                data:"status",
                render:function (value, type) {
                    if (type !== "display") return Number(value);
                    return Number(value) === 1
                        ? '<span class="dt-status active">Active</span>'
                        : '<span class="dt-status inactive">Inactive</span>';
                }
            },
            {
                data:null,
                orderable:false,
                searchable:false,
                className:"table-action-icons",
                render:function (data, type, row) {
                    if (type !== "display") return "";
                    var html = "";
                    var urlRef = encodeURIComponent(row.ref || "");
                    html += '<a class="table-icon-action view" href="supplier-view.php?ref=' + urlRef + '" title="View Supplier"><i data-lucide="eye"></i></a>';
                    if (has(3)) {
                        html += '<a class="table-icon-action edit" href="supplier-form.php?ref=' + urlRef + '" title="Edit Supplier"><i data-lucide="pencil"></i></a>';
                    }
                    if (Number(row.status) === 1 && has(28)) {
                        html += '<button type="button" class="table-icon-action danger js-supplier-status" title="Deactivate supplier" aria-label="Deactivate supplier"><i data-lucide="circle-off"></i></button>';
                    }
                    if (Number(row.status) === 0 && has(27)) {
                        html += '<button type="button" class="table-icon-action success js-supplier-status" title="Activate supplier" aria-label="Activate supplier"><i data-lucide="circle-check"></i></button>';
                    }
                    return html || '<span class="muted">View only</span>';
                }
            }
        ],
        language: {
            emptyTable:"No suppliers found.",
            zeroRecords:"No matching suppliers found."
        }
    });

    var supplierSearch = document.getElementById("supplierSearch");
    var supplierSearchTimer = null;
    if (supplierSearch) {
        supplierSearch.addEventListener("input", function () {
            window.clearTimeout(supplierSearchTimer);
            var term = supplierSearch.value;
            supplierSearchTimer = window.setTimeout(function () {
                table.search(term).draw();
            }, 300);
        });
    }

    document.getElementById("supplierStatusFilter").addEventListener("change", function () {
        statusFilterValue = this.value;
        table.ajax.reload();
    });
    document.getElementById("supplierTypeFilter").addEventListener("change", function () {
        supplierTypeFilterValue = this.value;
        table.ajax.reload();
    });

    $(document).on("click", ".js-supplier-status", function () {
        var row = table.row($(this).closest("tr")).data();
        if (row) changeStatus(row);
    });
})(window.jQuery, window, document);
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main>
</div>
<script src="assets/js/appearance.js"></script>
</body>
</html>
