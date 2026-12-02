<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Product View';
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

<div class="page-head">
    <div>
        <h1 id="pageHeading">Product Details</h1>
        <p>View product identity, unit conversion, pricing and stock settings.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-outline-secondary" href="product-list.php"><i data-lucide="arrow-left"></i> Product List</a>
        <a class="btn btn-primary" id="editButton" href="#" hidden><i data-lucide="pencil"></i> Edit Product</a>
    </div>
</div>

<div id="loadingCard" class="card"><div class="card-body text-center py-5"><div class="text-secondary">Loading Product...</div></div></div>
<div id="productContent" hidden>
    <div class="row g-3 mb-3">
        <div class="col-12 col-xl-9">
            <div class="card h-100">
                <div class="card-header"><div><h2 id="productTitle">Product</h2><p id="productSubtitle">-</p></div><span id="statusBadge"></span></div>
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
                        <div class="col"><div class="small text-secondary mb-1">Product Code</div><div class="fw-bold text-break" id="productCode">-</div></div>
                        <div class="col"><div class="small text-secondary mb-1">Brand</div><div class="fw-bold text-break" id="brandName">-</div></div>
                        <div class="col"><div class="small text-secondary mb-1">Variant</div><div class="fw-bold text-break" id="variantName">-</div></div>
                        <div class="col"><div class="small text-secondary mb-1">Category</div><div class="fw-bold text-break" id="categoryName">-</div></div>
                        <div class="col"><div class="small text-secondary mb-1">HSN</div><div class="fw-bold text-break" id="hsnCode">-</div></div>
                        <div class="col"><div class="small text-secondary mb-1">GST</div><div class="fw-bold text-break" id="gstRate">0.00%</div></div>
                        <div class="col"><div class="small text-secondary mb-1">Barcode</div><div class="fw-bold text-break" id="barcode">-</div></div>
                        <div class="col"><div class="small text-secondary mb-1">Unit Conversion</div><div class="fw-bold text-break" id="conversionText">-</div></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-xl-3">
            <div class="card h-100"><div class="card-body"><div class="ratio ratio-1x1 border rounded bg-body-tertiary overflow-hidden"><div class="d-flex align-items-center justify-content-center p-3" id="imageBox"><span class="text-secondary small">No Product Image</span></div></div></div></div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header"><div><h2>Price Details</h2><p>MRP and automatically converted Alternative MRP.</p></div></div>
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-2 g-3">
                        <div class="col"><div class="small text-secondary mb-1">MRP</div><div class="fw-bold text-break fs-5" id="mrpValue">₹0.00</div></div>
                        <div class="col"><div class="small text-secondary mb-1">Alternative MRP</div><div class="fw-bold text-break fs-5" id="mrpEquivalent">-</div></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-12 col-lg-6">
            <div class="card h-100">
                <div class="card-header"><div><h2>Stock Behaviour</h2><p>Batch and expiry configuration.</p></div></div>
                <div class="card-body">
                    <div class="mb-3 pb-3 border-bottom">
                        <div class="small text-secondary mb-1">Available Stock (Sellable)</div>
                        <div class="fw-bold text-break fs-4" id="availableStock" aria-live="polite">—</div>
                        <div class="small text-secondary">Current stock balance in primary / secondary units.</div>
                    </div>
                    <div class="row row-cols-2 g-3">
                        <div class="col"><div class="small text-secondary mb-1">Track Batch</div><div class="fw-bold text-break" id="trackBatch">No</div></div>
                        <div class="col"><div class="small text-secondary mb-1">Track Expiry</div><div class="fw-bold text-break" id="trackExpiry">No</div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><div><h2>Sales Type Pricing</h2><p>Markup rules. Selling Price will be calculated from Purchase Rate later.</p></div></div>
        <div class="table-scroll"><table class="data-table w-100"><thead><tr><th>Sales Type</th><th>Markup Type</th><th>Markup Value</th></tr></thead><tbody id="salesPricingBody"><tr><td colspan="3" class="empty">No Sales Type pricing.</td></tr></tbody></table></div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><div><h2>Stock Settings</h2><p>Configured stock quantities and units.</p></div></div>
        <div class="table-scroll"><table class="data-table w-100"><thead><tr><th>Stock Setting</th><th>Quantity</th><th>Unit</th></tr></thead><tbody id="stockBody"></tbody></table></div>
    </div>

    <div class="card">
        <div class="card-header"><div><h2>Description</h2><p>Additional Product information.</p></div></div>
        <div class="card-body"><div id="description" class="fw-bold text-break">-</div></div>
    </div>
</div>

<script>
(function(window, document){
    "use strict";
    var ref = new URLSearchParams(window.location.search).get("ref") || "";
    if (!ref) { App.showError(null,"Product reference is missing."); return; }

    function money(v){ var n=Number(v||0); if(!Number.isFinite(n))n=0; return "₹"+n.toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2}); }
    function qty(v){ var n=Number(v||0); if(!Number.isFinite(n))n=0; return n.toLocaleString("en-IN",{minimumFractionDigits:0,maximumFractionDigits:3}); }
    function esc(v){ return String(v==null?"":v).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/\"/g,"&quot;").replace(/'/g,"&#039;"); }
    function set(id,v){ var e=document.getElementById(id); if(e)e.textContent=(v===undefined||v===null||v==="")?"-":String(v); }
    function availableStockText(p){
        // API reports sellable stock in normalized secondary/smallest units.
        if (p.available_stock_qty === undefined || p.available_stock_qty === null) return "Not available";
        var stock=Math.max(0,Math.round((Number(p.available_stock_qty)||0)*1000)/1000);
        var conversion=Number(p.secondary_conversion||p.conversion_qty)||1;
        var base=p.base_unit_symbol||p.base_unit_name||"Base";
        var secondary=p.secondary_unit_symbol||p.secondary_unit_name||"";
        if(secondary && conversion>1){
            var primary=Math.floor((stock+0.000001)/conversion);
            var remainder=Math.round((stock-primary*conversion)*1000)/1000;
            if(remainder>=conversion-0.0005){primary++;remainder=0;}
            return qty(primary)+" "+base+(remainder>0?" + "+qty(remainder)+" "+secondary:"");
        }
        return qty(stock/Math.max(conversion,1))+" "+base;
    }
    function unitText(p,id){
        id=Number(id||0);
        if(id===Number(p.primary_unit_id||p.base_unit_id||0)) return p.base_unit_symbol||p.base_unit_name||"Base";
        if(id===Number(p.secondary_unit_id||0)) return p.secondary_unit_symbol||p.secondary_unit_name||"Secondary";
        return "-";
    }
    function equivalent(value,unitId,p){
        var conv=Number(p.secondary_conversion||p.conversion_qty||0), baseId=Number(p.primary_unit_id||p.base_unit_id||0), secId=Number(p.secondary_unit_id||0), val=Number(value||0);
        if(!secId||!conv) return "-";
        if(Number(unitId)===baseId) return money(val/conv)+" / "+unitText(p,secId);
        if(Number(unitId)===secId) return money(val*conv)+" / "+unitText(p,baseId);
        return "-";
    }

    App.api("api/products.php?view=1&ref="+encodeURIComponent(ref)).then(function(result){
        var d=result.data||{}, p=d.product||{};
        document.getElementById("loadingCard").hidden=true; document.getElementById("productContent").hidden=false;
        document.getElementById("pageHeading").textContent=p.product_name||"Product Details";
        document.getElementById("productTitle").textContent=p.product_name||"Product";
        document.getElementById("productSubtitle").textContent=[p.brand_name,p.variant_name].filter(Boolean).join(" • ")||"Product Master";
        set("productCode",p.product_code); set("brandName",p.brand_name); set("variantName",p.variant_name); set("categoryName",p.category_name);
        set("hsnCode",p.hsn_code); set("gstRate",Number(p.gst_rate||0).toFixed(2)+"%"); set("barcode",p.barcode);
        var base=unitText(p,p.primary_unit_id||p.base_unit_id), sec=unitText(p,p.secondary_unit_id), conv=Number(p.secondary_conversion||p.conversion_qty||0);
        set("conversionText",p.secondary_unit_id&&conv?("1 "+base+" = "+qty(conv)+" "+sec):base);
        set("mrpValue",money(p.mrp)+" / "+unitText(p,p.mrp_unit_id));
        set("mrpEquivalent",equivalent(p.mrp,p.mrp_unit_id,p));
        set("availableStock",availableStockText(p));
        set("trackBatch",Number(p.track_batch)===1?"Yes":"No"); set("trackExpiry",Number(p.track_expiry)===1?"Yes":"No"); set("description",p.description||"-");
        document.getElementById("statusBadge").innerHTML=Number(p.status)===1?'<span class="dt-status active">Active</span>':'<span class="dt-status inactive">Inactive</span>';
        if(p.product_image){ document.getElementById("imageBox").innerHTML='<img class="img-fluid w-100 h-100 object-fit-contain" src="'+esc(p.product_image)+'" alt="'+esc(p.product_name||"Product")+'">'; }

        var rows=Array.isArray(p.sales_prices)?p.sales_prices:[];
        document.getElementById("salesPricingBody").innerHTML=rows.length?rows.map(function(r){
            var type=Number(r.markup_type)===2?"Fixed":"Percentage";
            var markup=Number(r.markup_type)===2?money(r.markup_value):(Number(r.markup_value||0).toFixed(2)+"%");
            return '<tr><td>'+esc(r.sales_type_name||"-")+'</td><td>'+esc(type)+'</td><td>'+esc(markup)+'</td></tr>';
        }).join(""):'<tr><td colspan="3" class="empty">No Sales Type pricing.</td></tr>';

        var stock=[
            ["Opening Stock",p.opening_stock_qty||p.opening_stock||0,p.opening_stock_unit_id],
            ["Minimum Stock",p.minimum_stock_qty||p.minimum_stock||0,p.minimum_stock_unit_id],
            ["Reorder Level",p.reorder_level||0,p.reorder_unit_id]
        ];
        document.getElementById("stockBody").innerHTML=stock.map(function(r){return '<tr><td><strong>'+esc(r[0])+'</strong></td><td>'+esc(qty(r[1]))+'</td><td>'+esc(unitText(p,r[2]))+'</td></tr>';}).join("");

        var formActions=(d.form_actions||[]).map(Number), edit=document.getElementById("editButton");
        if(formActions.indexOf(3)!==-1){ edit.href="product-form.php?ref="+encodeURIComponent(ref); edit.hidden=false; }
        if(window.lucide)window.lucide.createIcons();
    }).catch(function(error){
        document.getElementById("loadingCard").innerHTML='<div class="card-body"><div class="text-danger">Unable to load Product.</div></div>';
        App.showError(error,"Unable to load Product.");
    });
})(window,document);
</script>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main> 
</div>
<script src="assets/js/appearance.js"></script>
</body>
</html>
