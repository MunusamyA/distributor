<?php

require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Product List';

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



<div class="page-head">

    <div>

        <h1>Product List</h1>

        <p>Manage product units, MRP and Sales Type pricing.</p>

    </div>

    <a class="btn btn-primary" id="addButton" href="product-form.php">

        <i data-lucide="package-plus"></i> Add Product

    </a>

</div>



<div class="row row-cols-1 row-cols-md-3 g-3 mb-3">

    <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="package"></i></span><div><div class="kpi-label">TOTAL PRODUCTS</div><div class="kpi-value" id="totalProducts">0</div></div></div></div></div></div>

    <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="circle-check"></i></span><div><div class="kpi-label">ACTIVE</div><div class="kpi-value" id="activeProducts">0</div></div></div></div></div></div>

    <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon red"><i data-lucide="circle-off"></i></span><div><div class="kpi-label">INACTIVE</div><div class="kpi-value" id="inactiveProducts">0</div></div></div></div></div></div>

</div>



<div class="card table-card">

    <div class="card-header">

        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3 align-items-end w-100">

            <div class="col-xl-4">

                <label for="productSearch" class="form-label">Search</label>

                <input id="productSearch" class="form-control" type="text" autocomplete="off" placeholder="Code, product, brand, variant, HSN or barcode">

            </div>

            <div class="col">

                <label for="categoryFilter" class="form-label">Category</label>

                <select id="categoryFilter" class="form-select"><option value="">All Categories</option></select>

            </div>

            <div class="col">

                <label for="brandFilter" class="form-label">Brand</label>

                <select id="brandFilter" class="form-select"><option value="">All Brands</option></select>

            </div>

            <div class="col">

                <label for="variantFilter" class="form-label">Variant</label>

                <select id="variantFilter" class="form-select"><option value="">All Variants</option></select>

            </div>

            <div class="col">

                <label for="statusFilter" class="form-label">Status</label>

                <select id="statusFilter" class="form-select">

                    <option value="">All Status</option>

                    <option value="1">Active</option>

                    <option value="0">Inactive</option>

                </select>

            </div>

        </div>

    </div>



    <div class="table-scroll">

        <table id="productTable" class="display data-table w-100">

            <thead>

            <tr>

                <th>Code</th>

                <th>Product</th>

                <th>Brand</th>

                <th>Variant</th>

                <th>Category</th>

                <th>MRP</th>
                    <th>Stock (Opening / Available)</th>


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

    var has = AppDataTable.has;

    var searchTimer = null;



    function esc(value) {

        return $("<div>").text(value == null ? "" : String(value)).html();

    }

    function money(value) {

        var n = Number(value || 0); if (!Number.isFinite(n)) n = 0;

        return "₹" + n.toLocaleString("en-IN", {minimumFractionDigits:2, maximumFractionDigits:2});

    }

    function unitLabel(symbol, name) { return symbol || name || ""; }

    function formatStockQty(value) {
        var n = Math.round((Number(value) || 0) * 1000) / 1000;
        return n.toLocaleString('en-IN', {maximumFractionDigits:3});
    }

    function availableStockLabel(value, row) {
        var available = Math.max(0, Math.round((Number(value) || 0) * 1000) / 1000);
        var baseUnit = unitLabel(row.base_unit_symbol, row.base_unit_name) || 'Base';
        var smallUnit = unitLabel(row.secondary_unit_symbol, row.secondary_unit_name);
        var conversion = Number(row.secondary_conversion) || 1;
        if (smallUnit && conversion > 1) {
            var primary = Math.floor((available + 0.000001) / conversion);
            var secondary = Math.round((available - primary * conversion) * 1000) / 1000;
            if (secondary >= conversion - 0.0005) { primary++; secondary = 0; }
            return formatStockQty(primary) + ' ' + baseUnit
                + (secondary > 0 ? ' + ' + formatStockQty(secondary) + ' ' + smallUnit : '');
        }
        return formatStockQty(available / Math.max(conversion, 1)) + ' ' + baseUnit;
    }



    var table = AppDataTable.init("#productTable", {

        serverSide:true,

        searching:true,

        appSearch:false,

        pageLength:10,

        lengthMenu:[[10,25,50,100],[10,25,50,100]],

        order:[[0,"asc"]],

        scrollX:false,

        autoWidth:false,

        buttons:[

            {extend:"copyHtml5",text:"Copy",title:"Product List",action:AppDataTable.serverSideExportAction,exportOptions:{columns:[0,1,2,3,4,5,6]}},

            {extend:"csvHtml5",text:"CSV",title:"Product List",action:AppDataTable.serverSideExportAction,exportOptions:{columns:[0,1,2,3,4,5,6]}},

            {extend:"excelHtml5",text:"Excel",title:"Product List",action:AppDataTable.serverSideExportAction,exportOptions:{columns:[0,1,2,3,4,5,6]}},

            {extend:"pdfHtml5",text:"PDF",title:"Product List",orientation:"landscape",pageSize:"A4",action:AppDataTable.serverSideExportAction,exportOptions:{columns:[0,1,2,3,4,5,6]}},

            {extend:"print",text:"Print",title:"Product List",action:AppDataTable.serverSideExportAction,exportOptions:{columns:[0,1,2,3,4,5,6]}}

        ],

        ajax:function(data, callback) {

            var p = new URLSearchParams();

            p.set("datatable","1"); p.set("draw",data.draw); p.set("start",data.start); p.set("length",data.length);

            p.set("search[value]",data.search.value || "");

            ["category_id","brand_id","variant_id","status"].forEach(function(key){

                var el = document.getElementById(key === "category_id" ? "categoryFilter" : key === "brand_id" ? "brandFilter" : key === "variant_id" ? "variantFilter" : "statusFilter");

                if (el && el.value !== "") p.set(key, el.value);

            });

            if (data.order && data.order[0]) { p.set("order[0][column]",data.order[0].column); p.set("order[0][dir]",data.order[0].dir); }



            App.api("api/products.php?" + p.toString()).then(function(result){

                var d = result.data || {};

                listActions = (d.list_actions || []).map(Number);

                formActions = (d.form_actions || []).map(Number);

                document.getElementById("addButton").style.display = has(formActions,2) ? "inline-flex" : "none";

                document.getElementById("totalProducts").textContent = Number((d.summary || {}).total_products || 0).toLocaleString("en-IN");

                document.getElementById("activeProducts").textContent = Number((d.summary || {}).active_products || 0).toLocaleString("en-IN");

                document.getElementById("inactiveProducts").textContent = Number((d.summary || {}).inactive_products || 0).toLocaleString("en-IN");

                AppDataTable.applyExportPermissions(table, listActions);

                callback(d.datatable || {draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]});

            }).catch(function(error){

                App.showError(error,"Unable to load Products.");

                callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]});

            });

        },

        columns:[

            {data:"product_code",defaultContent:"-"},

            {data:"product_name",defaultContent:"-"},

            {data:"brand_name",defaultContent:"-"},

            {data:"variant_name",defaultContent:"-"},

            {data:"category_name",defaultContent:"-"},

            {data:"mrp",render:function(v,t,r){ var x = money(v) + (unitLabel(r.mrp_unit_symbol,r.mrp_unit_name) ? " / " + unitLabel(r.mrp_unit_symbol,r.mrp_unit_name) : ""); return t === "display" ? esc(x) : x; }},
            {data:"available_stock_qty",orderable:false,searchable:false,className:"text-end",defaultContent:"0",render:function(v,t,r){
                // Both values are normalized into the smallest configured stock unit.
                // Opening stock is an initial quantity; Available stock is the live balance.
                // Never add them together, because doing so can double-count inventory.
                var availableQty = Number(v) || 0;
                var openingQty = Number(r.opening_stock_qty) || 0;
                var openingRemainingQty = Number(r.opening_remaining_stock_qty) || 0;
                var openingText = availableStockLabel(openingQty, r);
                var availableText = availableStockLabel(availableQty, r);
                var openingRemainingText = availableStockLabel(openingRemainingQty, r);

                if (t === "sort" || t === "type") return availableQty;
                if (t !== "display") return "Opening: " + openingText + " | Opening left: " + openingRemainingText + " | Available: " + availableText;

                return '<div class="d-inline-flex flex-column align-items-end gap-1" style="white-space:nowrap">'
                     + '<span><small class="text-secondary me-1">Opening:</small><span class="fw-semibold">' + esc(openingText) + '</span></span>'
                     + '<span><small class="text-secondary me-1">Opening left:</small><span class="fw-semibold">' + esc(openingRemainingText) + '</span></span>'
                     + '<span><small class="text-secondary me-1">Available:</small><span class="fw-semibold ' + (availableQty > 0 ? 'text-success' : 'text-danger')
                     + '" title="Sellable stock excluding expired batches">' + esc(availableText) + '</span></span>'
                     + '</div>';
            }},


            {data:null,orderable:false,searchable:false,className:"table-action-icons",render:function(d,t,r){

                if (t !== "display") return "";

                var html = '<a class="table-icon-action" href="' + esc(r.view_url) + '" title="View Product" aria-label="View Product"><i data-lucide="eye"></i></a>';

                if (has(formActions,3)) html += '<a class="table-icon-action" href="' + esc(r.edit_url) + '" title="Edit Product" aria-label="Edit Product"><i data-lucide="pencil"></i></a>';

                if (Number(r.status) === 1 && has(listActions,28)) html += '<button type="button" class="table-icon-action danger js-status" data-ref="' + esc(r.ref) + '" data-action="deactivate" title="Deactivate Product"><i data-lucide="circle-off"></i></button>';

                if (Number(r.status) === 0 && has(listActions,27)) html += '<button type="button" class="table-icon-action success js-status" data-ref="' + esc(r.ref) + '" data-action="activate" title="Activate Product"><i data-lucide="circle-check"></i></button>';

                return html;

            }}

        ],

        language:{emptyTable:"No Product records found.",zeroRecords:"No matching Product records found."},

        drawCallback:function(){ if (window.lucide) window.lucide.createIcons(); }

    });



    document.getElementById("productSearch").addEventListener("input", function(){

        clearTimeout(searchTimer); var value = this.value.trim();

        searchTimer = setTimeout(function(){ table.search(value).draw(); },350);

    });

    ["categoryFilter","brandFilter","variantFilter","statusFilter"].forEach(function(id){

        document.getElementById(id).addEventListener("change", function(){ table.ajax.reload(); });

    });



    App.api("api/products.php?list_options=1").then(function(result){

        var d = result.data || {};

        function fill(id, rows, valueKey, labelKey, first) {

            var el = document.getElementById(id); el.innerHTML = '<option value="">' + first + '</option>';

            (rows || []).forEach(function(row){ var o = document.createElement("option"); o.value = row[valueKey]; o.textContent = row[labelKey]; el.appendChild(o); });

        }

        fill("categoryFilter",d.categories,"id","category_name","All Categories");

        fill("brandFilter",d.brands,"id","brand_name","All Brands");

        fill("variantFilter",d.variants,"id","variant_name","All Variants");

    }).catch(function(){});



    $("#productTable").on("click",".js-status",async function(){

        var ref = this.getAttribute("data-ref") || ""; var action = this.getAttribute("data-action") || "";

        if (!ref || !["activate","deactivate"].includes(action)) return;

        if (!window.confirm("Are you sure you want to " + action + " this Product?")) return;

        this.disabled = true;

        try {

            var result = await App.api("api/products.php",{method:"PATCH",body:{ref:ref,action:action}});

            showToast(result.message || "Product status updated.",{type:"success",duration:2});

            table.ajax.reload(null,false);

        } catch (error) { App.showError(error,"Unable to update Product status."); this.disabled = false; }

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
