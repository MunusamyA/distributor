<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Purchases';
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

            <div class="page-head">
                <div><h1>Purchases</h1></div>
                <a class="btn btn-primary" id="addPurchaseButton" href="purchase-form.php" hidden><i data-lucide="plus"></i> New Purchase</a>
            </div>

            <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3">
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="shopping-cart"></i></span><div><div class="kpi-label">Purchases</div><div class="kpi-value" id="kpiCount">0</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon purple"><i data-lucide="badge-indian-rupee"></i></span><div><div class="kpi-label">Purchase Amount</div><div class="kpi-value" id="kpiAmount">₹0.00</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="circle-check"></i></span><div><div class="kpi-label">Paid</div><div class="kpi-value" id="kpiPaid">₹0.00</div></div></div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="wallet-cards"></i></span><div><div class="kpi-label">Balance</div><div class="kpi-value" id="kpiBalance">₹0.00</div></div></div></div></div></div>
            </div>

            <div class="card">
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-3 g-3">
                        <div class="col"><div class="field mb-0"><label>Search</label><input id="purchaseSearch" class="form-control" placeholder="Purchase, supplier, invoice..."></div></div>
                        <div class="col"><div class="field mb-0"><label>From Date</label><input id="fromDate" type="date" class="form-control"></div></div>
                        <div class="col"><div class="field mb-0"><label>To Date</label><input id="toDate" type="date" class="form-control"></div></div>
                    </div>
                </div>
                <div class="table-scroll">
                    <table id="purchaseTable" class="display data-table">
                        <thead><tr>
                            <th>Purchase No.</th><th>Date</th><th>Supplier</th><th>Invoice No.</th><th>Grand Total</th><th>Paid</th><th>Settle Disc.</th><th>Credit</th><th>Balance</th><th>Status</th><th>Actions</th>
                        </tr></thead>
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
    var timer = null;
    function hasAction(id){ return allowedActions.map(Number).indexOf(Number(id)) !== -1; }
    function esc(v){ return $("<div>").text(v == null ? "" : String(v)).html(); }
    function money(v){ return "₹" + Number(v || 0).toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2}); }
    function statusBadge(row){
        var status=String(row.payment_status || "UNPAID").toUpperCase();
        var cls="danger";
        if(status==="PAID") cls="success";
        else if(status==="PART PAID") cls="warning";
        return '<span class="badge '+cls+'">'+esc(status)+'</span>';
    }

    async function deletePurchase(ref){
        if(!window.confirm("Delete this Purchase? Items, batches and stock will be recalculated. Payment-linked Purchases must have their Supplier Payment edited/deleted first.")) return;
        try{
            var response=await App.api("api/purchases.php",{method:"DELETE",body:{ref:ref}});
            if(window.showToast) showToast(response.message || "Purchase deleted.",{type:"success",duration:3});
            table.ajax.reload(null,false);
        }catch(error){ App.showError(error,error.message || "Unable to delete Purchase."); }
    }

    var table = AppDataTable.init("#purchaseTable", {
        serverSide:true, searching:true, appSearch:false, pageLength:10, autoWidth:false, order:[],
        buttons:[
            {extend:"copyHtml5",text:"Copy",title:"Purchases",action:AppDataTable.serverSideExportAction},
            {extend:"csvHtml5",text:"CSV",title:"Purchases",action:AppDataTable.serverSideExportAction},
            {extend:"excelHtml5",text:"Excel",title:"Purchases",action:AppDataTable.serverSideExportAction},
            {extend:"pdfHtml5",text:"PDF",title:"Purchases",action:AppDataTable.serverSideExportAction},
            {extend:"print",text:"Print",title:"Purchases",action:AppDataTable.serverSideExportAction}
        ],
        ajax:function(data,callback){
            var p = new URLSearchParams();
            p.set("datatable","1"); p.set("draw",data.draw); p.set("start",data.start); p.set("length",data.length);
            p.set("search[value]",data.search.value || ""); p.set("from",$("#fromDate").val() || ""); p.set("to",$("#toDate").val() || "");
            App.api("api/purchases.php?" + p.toString()).then(function(response){
                var d=response.data || {}, s=d.summary || {};
                allowedActions=(d.allowed_actions || []).map(Number);
                AppDataTable.applyExportPermissions(table,allowedActions);
                $("#addPurchaseButton").prop("hidden",!hasAction(2));
                $("#kpiCount").text(Number(s.total_purchases || 0));
                $("#kpiAmount").text(money(s.purchase_amount));
                $("#kpiPaid").text(money(s.paid_amount));
                $("#kpiBalance").text(money(s.balance_amount));
                callback(d.datatable || {draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]});
                setTimeout(function(){ if(window.lucide) window.lucide.createIcons(); },0);
            }).catch(function(error){ App.showError(error,"Unable to load Purchases."); callback({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]}); });
        },
        columns:[
            {data:"purchase_no",render:esc},
            {data:"purchase_date",render:esc},
            {data:"supplier_name",render:esc},
            {data:"supplier_invoice_no",render:esc},
            {data:"grand_total",className:"text-end",render:money},
            {data:"paid_total",className:"text-end",render:money},
            {data:"settlement_discount_total",className:"text-end",render:money},
            {data:"credit_used",className:"text-end",render:money},
            {data:"balance_total",className:"text-end",render:money},
            {data:null,render:statusBadge},
            {data:null,orderable:false,searchable:false,render:function(row){
                var html='<div class="table-action-icons">';
                html+='<a class="table-icon-action view" href="purchase-view.php?ref='+encodeURIComponent(row.ref)+'" title="View"><i data-lucide="eye"></i></a>';

                if(
                    Number(row.status)===1 &&
                    Number(row.balance_total || 0) > 0.009
                ) {
                    html+='<a class="table-icon-action success" href="supplier-payment-form.php?purchase_ref='+
                        encodeURIComponent(row.ref)+
                        '" title="Pay Supplier"><i data-lucide="indian-rupee"></i></a>';
                }

                if(Number(row.status)===1 && hasAction(3)) html+='<a class="table-icon-action edit" href="purchase-form.php?ref='+encodeURIComponent(row.ref)+'" title="Edit"><i data-lucide="pencil"></i></a>';
                if(Number(row.status)===1 && hasAction(4)) html+='<button type="button" class="table-icon-action delete js-delete" data-ref="'+esc(row.ref)+'" title="Delete"><i data-lucide="trash-2"></i></button>';
                html+='</div>';
                return html;
            }}
        ],
        drawCallback:function(){
            if(window.lucide) window.lucide.createIcons();
            document.querySelectorAll(".js-delete").forEach(function(btn){ btn.onclick=function(){ deletePurchase(this.dataset.ref); }; });
        }
    });
    $("#purchaseSearch").on("input",function(){ var v=this.value || ""; clearTimeout(timer); timer=setTimeout(function(){ table.search(v).draw(); },250); });
    $("#fromDate,#toDate").on("change",function(){ table.ajax.reload(); });
    if(window.lucide) window.lucide.createIcons();
})(window.jQuery);
</script>
</body>
</html>
