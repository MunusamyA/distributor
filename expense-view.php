<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Expense View';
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



<div class="page-head"><div><h1>Expense View</h1><p>View posted or draft expense details.</p></div><div class="buttons"><a class="btn gray" href="expense-list.php"><i data-lucide="list"></i>Expense List</a><a class="btn btn-primary" id="editLink" href="#" hidden><i data-lucide="pencil"></i>Edit Draft</a></div></div>
<div class="card"><div class="card-header"><div><h2 id="title">Expense</h2><p id="subtitle">—</p></div></div><div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3" id="details"></div></div></div>
<script>
(function(){"use strict";var ref=new URLSearchParams(location.search).get("ref")||"";function money(v){return "₹"+Number(v||0).toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2});}function item(l,v){return '<div class="col"><div class="field"><label>'+l+'</label><div class="notice">'+(v==null||v===""?"-":String(v))+'</div></div></div>';}
(async function(){if(!ref){App.showError(null,"Expense reference is required.");return;}try{var d=(await App.api("api/expenses.php?ref="+encodeURIComponent(ref))).data,x=d.expense||{},a=(d.allowed_actions||[]).map(Number);document.getElementById("title").textContent=x.expense_no||"Expense";document.getElementById("subtitle").textContent=x.category_name||"";if(Number(x.posting_status)===0&&a.indexOf(3)!==-1){var e=document.getElementById("editLink");e.href="expense-form.php?ref="+encodeURIComponent(ref);e.hidden=false;}document.getElementById("details").innerHTML=item("Expense Date",x.expense_date)+item("Category",x.category_name)+item("Payee",x.payee_name)+item("Invoice No",x.invoice_no)+item("Invoice Date",x.invoice_date)+item("GSTIN",x.payee_gstin)+item("State Code",x.payee_state_code)+item("Tax Mode",Number(x.tax_mode)===1?"GST":"Non-GST")+item("GST %",Number(x.gst_rate||0).toFixed(2)+"%")+item("Taxable",money(x.taxable_amount))+item("CGST",money(x.cgst_amount))+item("SGST",money(x.sgst_amount))+item("IGST",money(x.igst_amount))+item("Total",money(x.total_amount))+item("Posting",Number(x.posting_status)===1?"Posted":"Draft")+item("Status",Number(x.status)===1?"Active":"Inactive")+item("Description",x.description);}catch(e){App.showError(e,"Unable to load expense.");}})();
})();
</script>

</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main>
</div>
<script>if(window.lucide){window.lucide.createIcons();}</script>
</body>
</html>
