<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Purchase View';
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
    <style>
        .summary-grid{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:12px}.summary-item{padding:12px;border:1px solid #e5e7eb;border-radius:8px}.summary-item small{display:block;color:#64748b;margin-bottom:4px}.summary-item strong{word-break:break-word}.totals-view{max-width:420px;margin-left:auto}.totals-view>div{display:flex;justify-content:space-between;padding:5px 0}.totals-view .grand{font-size:18px;font-weight:800;border-top:1px solid #cbd5e1;margin-top:5px;padding-top:10px}.settlement-row{display:flex;justify-content:space-between;gap:16px;border-bottom:1px solid #e5e7eb;padding:9px 0}.status-badge{display:inline-flex;padding:3px 8px;border-radius:999px;font-size:11px;font-weight:700;background:#f1f5f9;color:#475569}.status-badge.paid{background:#dcfce7;color:#166534}.status-badge.part{background:#fef3c7;color:#92400e}.status-badge.cancelled{background:#fee2e2;color:#991b1b}@media(max-width:900px){.summary-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}@media(max-width:560px){.summary-grid{grid-template-columns:1fr}}
    </style>
<style>body.batch-column-hidden .batch-display-column{display:none!important}</style></head>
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

            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h2 class="m-0">Purchase View</h2>
                    <div class="d-flex gap-2 flex-wrap">
                        <a id="editButton" class="btn btn-outline-primary" href="#" hidden><i data-lucide="pencil"></i> Edit</a>
                        <button id="deleteButton" type="button" class="btn btn-outline-danger" hidden><i data-lucide="trash-2"></i> Delete</button>
                        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i data-lucide="printer"></i> Print</button>
                        <a class="btn btn-outline-secondary" href="purchase-list.php"><i data-lucide="list"></i> Purchase List</a>
                    </div>
                </div>
                <div class="card-body"><div class="summary-grid" id="purchaseSummary"></div></div>
            </div>

            <div class="card mb-3">
                <div class="card-header"><h2 class="m-0">Items</h2></div>
                <div class="table-scroll">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Product</th><th>HSN / Tax Type</th><th>Qty</th><th>Free Qty</th><th class="batch-display-column">Batch</th><th>Expiry</th><th class="text-end">MRP</th><th class="text-end">Rate</th><th>Discount</th><th class="text-end">GST</th><th class="text-end">Amount</th></tr></thead>
                        <tbody id="itemBody"></tbody>
                    </table>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-lg-7">
                    <div class="card h-100">
                        <div class="card-header"><h2 class="m-0">Settlement</h2></div>
                        <div class="card-body">
                            <div id="paymentBody"></div>
                            <div id="creditBody"></div>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="card h-100">
                        <div class="card-header"><h2 class="m-0">Totals</h2></div>
                        <div class="card-body"><div class="totals-view" id="totalsBox"></div></div>
                    </div>
                </div>
            </div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script>
(function(){
    "use strict";
    var purchaseRef="";
    var allowedActions=[];
    function hasAction(id){ return allowedActions.map(Number).indexOf(Number(id))!==-1; }
    function esc(v){ var d=document.createElement("div"); d.textContent=v==null?"":String(v); return d.innerHTML; }
    function money(v){ return "₹"+Number(v||0).toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2}); }
    function qty(item,free){
        var a=[], p=free?Number(item.free_primary_qty||0):Number(item.primary_qty||0), s=free?Number(item.free_secondary_qty||0):Number(item.secondary_qty||0);
        var pu=item.primary_unit_symbol||item.primary_unit_name||""; var su=item.secondary_unit_symbol||item.secondary_unit_name||"";
        if(p) a.push(p+" "+pu); if(s) a.push(s+" "+su); return a.length?a.join(" + "):"—";
    }
    function statusHtml(status){
        status=String(status||"UNPAID").toUpperCase();
        var cls=status==="PAID"?"paid":(status==="PART PAID"?"part":((status==="DELETED"||status==="CANCELLED")?"cancelled":""));
        return '<span class="status-badge '+cls+'">'+esc(status)+'</span>';
    }
    async function deletePurchase(){
        if(!purchaseRef || !window.confirm("Delete this Purchase? Items, batches and stock will be recalculated. Active Supplier Payment settlements must be removed first.")) return;
        try{
            var response=await App.api("api/purchases.php",{method:"DELETE",body:{ref:purchaseRef}});
            if(window.showToast) showToast(response.message || "Purchase deleted.",{type:"success",duration:3});
            await loadPurchase();
        }catch(error){ App.showError(error,error.message || "Unable to delete Purchase."); }
    }
    async function loadPurchase(){
        const batchDisplay = await App.api('api/settings.php?section=display');
        document.body.classList.toggle('batch-column-hidden',batchDisplay.data?.show_batch_column==='off');

        var response=await App.api("api/purchases.php?ref="+encodeURIComponent(purchaseRef));
        var d=response.data||{}, p=d.purchase||{};
        allowedActions=(d.allowed_actions||[]).map(Number);

        document.getElementById("purchaseSummary").innerHTML=[
            ["Purchase No.",p.purchase_no],
            ["Purchase Date",p.purchase_date],
            ["Supplier",(p.supplier_code||"")+" - "+(p.supplier_name||"")],
            ["Invoice No.",p.supplier_invoice_no],
            ["Invoice Date",p.invoice_date],
            ["Status",statusHtml(p.payment_status)]
        ].map(function(x){return '<div class="summary-item"><small>'+esc(x[0])+'</small><strong>'+(x[0]==="Status"?x[1]:esc(x[1]))+'</strong></div>';}).join("");

        document.getElementById("itemBody").innerHTML=(p.items||[]).map(function(i){
            var disc=Number(i.discount_type)===2?money(i.discount_value):Number(i.discount_value||0)+"%";
            var taxType=Number(i.purchase_tax_type)===1?"Inclusive":"Exclusive";
            var hsnTax=(i.hsn_code||"—")+" / "+taxType;
            return '<tr><td><strong>'+esc(i.product_code+" - "+i.product_name)+'</strong>'+((i.batch_selling_rates||[]).length?'<div class="small text-secondary mt-1">'+i.batch_selling_rates.map(x=>esc(x.name)+' '+money(x.rate)).join(' · ')+'</div>':'')+'</td><td>'+esc(hsnTax)+'</td><td>'+esc(qty(i,false))+'</td><td>'+esc(qty(i,true))+'</td><td class="batch-display-column">'+esc(i.batch_no||"—")+'</td><td>'+esc(i.expiry_date||"—")+'</td><td class="text-end">'+money(i.mrp)+esc(i.mrp_unit_label?" / "+i.mrp_unit_label+(i.mrp_unit_legacy?" (assumed)":""):"")+'</td><td class="text-end">'+money(i.purchase_rate)+'</td><td>'+esc(disc)+'</td><td class="text-end">'+esc(Number(i.gst_rate||0)+"%")+'</td><td class="text-end"><strong>'+money(i.line_total)+'</strong></td></tr>';
        }).join("");

        var payments=p.payments||[];
        document.getElementById("paymentBody").innerHTML=payments.length?'<div class="fw-bold mb-1">Payments</div>'+payments.map(function(x){
            var text=(x.payment_no||"Payment")+" · "+(x.payment_date||"")+" · "+(x.modes||"");
            var detail='<div class="text-end"><div><strong>'+money(x.allocated_amount)+'</strong></div>'+(Number(x.settlement_discount_amount||0)>0?'<div class="small text-secondary">Settle Disc. '+money(x.settlement_discount_amount)+'</div>':'')+'</div>';
            return '<div class="settlement-row"><span>'+esc(text)+'</span>'+detail+'</div>';
        }).join(""):'<div class="text-muted mb-2">No supplier payment allocated.</div>';

        var credits=p.credits||[];
        document.getElementById("creditBody").innerHTML=credits.length?'<div class="fw-bold mt-3 mb-1">Store Credit</div>'+credits.map(function(x){
            var source=Number(x.credit_source_type)===1?"Opening Advance":Number(x.credit_source_type)===3?("Supplier Credit SCR"+String(x.additional_credit_id||"").padStart(8,"0")+" · "+(x.credit_remarks||"")):("Purchase Return "+(x.return_no||""));
            return '<div class="settlement-row"><span>'+esc(source)+'</span><strong>'+money(x.amount)+'</strong></div>';
        }).join(""):'';

        document.getElementById("totalsBox").innerHTML=''
            +'<div><span>Sub Total</span><strong>'+money(p.subtotal)+'</strong></div>'
            +'<div><span>Item Discount</span><strong>'+money(p.discount_total)+'</strong></div>'
            +'<div><span>Overall Discount</span><strong>'+money(p.overall_discount_amount||0)+'</strong></div>'
            +'<div><span>GST</span><strong>'+money(p.gst_total)+'</strong></div>'
            +'<div><span>Round Off</span><strong>'+money(p.round_off)+'</strong></div>'
            +'<div class="grand"><span>Grand Total</span><span>'+money(p.grand_total)+'</span></div>'
            +'<div><span>Paid</span><strong>'+money(p.paid_total)+'</strong></div>'
            +'<div><span>Settlement Discount</span><strong>'+money(p.settlement_discount_total||0)+'</strong></div>'
            +'<div><span>Credit Used</span><strong>'+money(p.credit_used)+'</strong></div>'
            +'<div><span>Balance</span><strong>'+money(p.balance_total)+'</strong></div>';

        var active=Number(p.status)===1;
        var edit=document.getElementById("editButton");
        edit.hidden=!(active&&hasAction(3));
        edit.href="purchase-form.php?ref="+encodeURIComponent(purchaseRef);
        document.getElementById("deleteButton").hidden=!(active&&hasAction(4));
        if(window.lucide) window.lucide.createIcons();
    }
    async function init(){
        purchaseRef=new URLSearchParams(location.search).get("ref")||"";
        if(!purchaseRef){ location.href="purchase-list.php"; return; }
        try{ await loadPurchase(); }catch(error){ App.showError(error,"Unable to load Purchase."); }
    }
    document.getElementById("deleteButton").addEventListener("click",deletePurchase);
    document.addEventListener("DOMContentLoaded",init);
})();
</script>
</body>
</html>
