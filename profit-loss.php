<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle='Profit & Loss';
?>
<!doctype html><html lang="en"><head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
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
</head><body><div class="app-shell">
<?php require __DIR__ . '/include/sidebar.php'; ?>
<main class="main-stage"><?php require __DIR__ . '/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<script src="assets/js/datatable.js"></script>
<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="receipt-text"></i></span><div><div class="kpi-label">Net Sales (Excl. GST)</div><div class="kpi-value" id="kpiNetSales">₹0.00</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="boxes"></i></span><div><div class="kpi-label">Net Cost of Goods Sold</div><div class="kpi-value" id="kpiCogs">₹0.00</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="trending-up"></i></span><div><div class="kpi-label">Gross Profit</div><div class="kpi-value" id="kpiGross">₹0.00</div><div class="kpi-meta" id="grossMargin">0% margin</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon purple"><i data-lucide="badge-indian-rupee"></i></span><div><div class="kpi-label">Operational Profit Before Tax</div><div class="kpi-value" id="kpiNet">₹0.00</div><div class="kpi-meta" id="netMargin">0% margin</div></div></div></div></div></div>
</div>
<div class="card form-card filter-card mb-3"><div class="card-body">
  <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
    <div class="col"><div class="field mb-0"><label for="dateFrom">From Date</label><input type="date" id="dateFrom" class="form-control"></div></div>
    <div class="col"><div class="field mb-0"><label for="dateTo">To Date</label><input type="date" id="dateTo" class="form-control"></div></div>
    <div class="col"><div class="field mb-0"><label for="reportSearch">Search</label><input id="reportSearch" class="form-control" type="search" autocomplete="off" placeholder="Reference / Product / Category"></div></div>
    <div class="col"><div class="field mb-0"><label>Historical Inventory Cost</label><div class="d-flex align-items-center justify-content-between gap-2"><span class="small fw-semibold" id="costStatus">Checking…</span><button type="button" id="refreshReport" class="btn btn-outline-secondary btn-sm" title="Refresh report"><i data-lucide="refresh-cw"></i> Refresh</button></div></div></div>
  </div>
</div></div>
<div id="warnings" class="mb-3" hidden></div>
<div class="row row-cols-1 row-cols-xl-2 g-3 mb-3">
<div class="col"><div class="card h-100"><div class="card-header"><h2>Trading Account</h2></div><div class="card-body">
<div class="d-flex justify-content-between mb-2"><span>Gross Sales (Excluding GST)</span><strong id="grossSales">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Less: Sales Returns</span><strong id="salesReturns">₹0.00</strong></div>
<hr><div class="d-flex justify-content-between mb-2"><strong>Net Sales</strong><strong id="netSales">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Cost of Sold Items</span><strong id="soldCost">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Less: Cost Restocked from Sales Returns</span><strong id="returnedCost">₹0.00</strong></div>
<hr><div class="d-flex justify-content-between mb-2"><strong>Net COGS</strong><strong id="netCogs">₹0.00</strong></div>
<div class="d-flex justify-content-between"><strong>Gross Profit / (Loss)</strong><strong id="grossProfit">₹0.00</strong></div>
</div></div></div>
<div class="col"><div class="card h-100"><div class="card-header"><h2>Operating Account</h2></div><div class="card-body">
<div class="d-flex justify-content-between mb-2"><span>Gross Profit</span><strong id="operatingGross">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Less: Posted Operating Expenses (Excl. GST)</span><strong id="operatingExpenses">₹0.00</strong></div>
<hr><div class="d-flex justify-content-between mb-2"><strong>Operational Profit / (Loss)</strong><strong id="operatingProfit">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Sales Output GST (Not Revenue)</span><strong id="outputGst">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Sales Return GST Reversed</span><strong id="reverseGst">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Expense Input GST (Not Included in Expense)</span><strong id="inputGst">₹0.00</strong></div>
<hr><div class="small text-secondary">Purchases add to inventory, not directly to expenses. Supplier and customer collections are not turnover.</div>
</div></div></div>
</div>
<div class="row row-cols-1 row-cols-md-2 g-3 mb-3">
<div class="col"><div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><div class="kpi-label">Purchases Recorded in Period (Inventory In)</div><div class="kpi-value" id="purchaseValue">₹0.00</div></div><span class="kpi-icon blue"><i data-lucide="package-plus"></i></span></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body d-flex align-items-center justify-content-between"><div><div class="kpi-label">Purchase Returns (Inventory Out)</div><div class="kpi-value" id="purchaseReturns">₹0.00</div></div><span class="kpi-icon orange"><i data-lucide="package-x"></i></span></div></div></div>
</div>
<div class="card table-card mb-3">
  <div class="card-header"><div><h2>Operating Expense by Category</h2><p>Posted operating expenses, excluding GST</p></div></div>
  <div class="table-scroll"><table id="expenseTable" class="display data-table" style="width:100%"><thead><tr><th>Category</th><th>Entries</th><th class="text-end">Expense (Excl. GST)</th><th class="text-end">Input GST</th><th class="text-end">Total</th></tr></thead></table></div>
  <div class="card-footer"><div class="row g-3 justify-content-end"><div class="col-12 col-md-4"><div class="d-flex justify-content-between gap-3"><span>Total Expenses</span><strong id="expenseFooter">₹0.00</strong></div></div></div></div>
</div>
<div class="card table-card mb-3">
  <div class="card-header"><div><h2>Sales &amp; Return Transactions</h2><p>Posted invoices and sales returns, drill down to source documents</p></div></div>
  <div class="table-scroll"><table id="documentTable" class="display data-table" style="width:100%"><thead><tr><th>Date</th><th>Reference</th><th>Customer</th><th>Transaction Type</th><th class="text-end">Amount (Excl. GST)</th><th>Action</th></tr></thead></table></div>
  <div class="card-footer"><div class="row g-3 justify-content-end"><div class="col-12 col-md-4"><div class="d-flex justify-content-between gap-3"><span>Net Sales</span><strong id="documentFooter">₹0.00</strong></div></div></div></div>
</div>
<div class="card table-card mb-3">
  <div class="card-header"><div><h2>Batch Cost Audit</h2><p>Historical unit purchase costs used in the live Cost of Goods Sold calculation</p></div></div>
  <div class="table-scroll"><table id="costTable" class="display data-table" style="width:100%"><thead><tr><th>Date</th><th>Reference</th><th>Product</th><th>Transaction Type</th><th class="text-end">Base Qty</th><th class="text-end">Unit Cost</th><th class="text-end">Signed COGS</th><th>Action</th></tr></thead></table></div>
  <div class="card-body"><div id="missingDetails" class="small text-secondary"></div></div>
  <div class="card-footer"><div class="row g-3 justify-content-end"><div class="col-12 col-md-4"><div class="d-flex justify-content-between gap-3"><span>Net Cost of Goods Sold</span><strong id="costFooter">₹0.00</strong></div></div></div></div>
</div>
<div class="card table-card mb-3"><div class="card-header"><h2>Accounting Notes</h2></div><div class="card-body"><div class="small text-secondary" id="accountingNotes">P&amp;L requires historical inventory costs and complete operating expense records.</div></div></div>
</section><?php require __DIR__ . '/include/footer.php'; ?></main></div>
<script>
(function($){'use strict';
const money=v=>v==null?'—':'₹'+Number(v).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=v=>$('<div>').text(v==null?'':String(v)).html();
const qty=v=>Number(v||0).toLocaleString('en-IN',{maximumFractionDigits:3});
let allowed=[],seq=0,job=null,searchTimer=null;
const viewLink=v=>v?'<a href="'+esc(v)+'" class="table-icon-action view" title="View Transaction" aria-label="View Transaction"><i data-lucide="eye"></i></a>':'—';
function icons(){if(window.lucide)window.lucide.createIcons()}
function buildTable(selector,cols,title){return AppDataTable.init(selector,{serverSide:false,ordering:false,searching:true,appSearch:false,pageLength:25,lengthMenu:[[10,25,50,100],[10,25,50,100]],autoWidth:false,data:[],columns:cols,
 buttons:[{extend:'copyHtml5',text:'Copy',title},{extend:'csvHtml5',text:'CSV',title},{extend:'excelHtml5',text:'Excel',title},
 {extend:'pdfHtml5',text:'PDF',title,orientation:'landscape',pageSize:'A4'},{extend:'print',text:'Print',title}],drawCallback:icons});}
const expenseTable=buildTable('#expenseTable',[
 {data:'category_name',render:esc},{data:'entries',render:esc},{data:'net_amount',className:'text-end',render:money},
 {data:'input_gst',className:'text-end',render:money},{data:'including_gst',className:'text-end',render:money}], 'P&L Expenses');
const documentTable=buildTable('#documentTable',[
 {data:'date',render:esc},{data:'document',render:esc},{data:'name',render:esc},{data:'kind',render:(v,t)=>t==='display'?'<span class="badge">'+esc(v)+'</span>':v},
 {data:'value',className:'text-end',render:money},{data:'view_url',orderable:false,searchable:false,className:'table-action-icons',render:viewLink}], 'P&L Sales Returns');
const costTable=buildTable('#costTable',[
 {data:'date',render:esc},{data:'document',render:esc},{data:'product',render:esc},{data:'kind',render:(v,t)=>t==='display'?'<span class="badge">'+esc(v)+'</span>':v},
 {data:'quantity',className:'text-end',render:qty},{data:'unit_cost',className:'text-end',render:v=>Number(v||0).toFixed(4)},
 {data:'signed_cost',className:'text-end',render:money},{data:'view_url',orderable:false,searchable:false,className:'table-action-icons',render:viewLink}], 'P&L Historical Batch Costs');
function permitted(){[expenseTable,documentTable,costTable].forEach(t=>AppDataTable.applyExportPermissions(t,allowed));}
function amounts(s){const keys={kpiNetSales:'net_sales',kpiCogs:'net_cogs',kpiGross:'gross_profit',kpiNet:'net_profit_before_tax',
 grossSales:'gross_sales',salesReturns:'sales_return',netSales:'net_sales',soldCost:'sold_goods_cost',returnedCost:'saleable_return_cost',
 netCogs:'net_cogs',grossProfit:'gross_profit',operatingGross:'gross_profit',operatingExpenses:'operating_expenses',
 operatingProfit:'net_profit_before_tax',outputGst:'sales_output_gst',reverseGst:'returns_gst',inputGst:'expenses_input_gst',
 purchaseValue:'purchase_value',purchaseReturns:'purchase_return_value'};
 Object.entries(keys).forEach(([element,key])=>$('#'+element).text(money(s[key])));
 $('#grossMargin').text(s.gross_margin_percent==null?'Margin unavailable':Number(s.gross_margin_percent).toFixed(2)+'% margin');
 $('#netMargin').text(s.net_margin_percent==null?'Margin unavailable':Number(s.net_margin_percent).toFixed(2)+'% margin');
 $('#expenseFooter').text(money(s.operating_expenses));$('#documentFooter').text(money(s.net_sales));$('#costFooter').text(money(s.net_cogs));
 $('#costStatus').text(s.status||'');
 $('#costStatus').toggleClass('text-danger',!s.is_cost_complete).toggleClass('text-success',!!s.is_cost_complete);
}
async function load(){const token=++seq;const q=new URLSearchParams({date_from:$('#dateFrom').val()||'',date_to:$('#dateTo').val()||''});
 try{const resp=await App.api('api/profit-loss.php?'+q.toString());if(token!==seq)return;
  const d=resp.data||{};allowed=(d.allowed_actions||[]).map(Number);const s=d.summary||{};amounts(s);
  expenseTable.clear().rows.add(d.expense_categories||[]).draw();
  documentTable.clear().rows.add(d.documents||[]).draw();
  costTable.clear().rows.add(d.cost_breakdown||[]).draw();permitted();
  const warnings=d.warnings||[];$('#warnings').prop('hidden',!warnings.length).empty();
  warnings.forEach(message=>{const box=$('<div class="card mb-2"><div class="card-body small text-danger"></div></div>');box.find('.card-body').text(message);$('#warnings').append(box);});
  const missing=d.missing_cost||[];const details=missing.slice(0,50).map(x=>x.document+' / '+x.product+' / '+x.quantity+' units').join(' · ');
  $('#missingDetails').text(missing.length?'Missing verified historical costs ('+missing.length+'): '+details+(missing.length>50?' …':''):'All listed issue movements have a mapped historical purchase cost.');
  $('#accountingNotes').text((d.accounting_notes||[]).join(' '));icons();
 }catch(e){if(token===seq)App.showError(e,'Unable to calculate Profit & Loss.');}
}
function hideDefaultSearch(){
 [expenseTable,documentTable,costTable].forEach((t,i)=>{
  const id=['expenseTable','documentTable','costTable'][i];
  const card=document.getElementById(id)?.closest('.table-card');
  const row=card?.querySelector('.app-table-search-row');if(row)row.remove();
  const standard=card?.querySelector('.dataTables_filter');if(standard)standard.style.display='none';
 });
}
function queue(){clearTimeout(job);job=setTimeout(load,160)}
$('#reportSearch').on('input',function(){const value=this.value;clearTimeout(searchTimer);searchTimer=setTimeout(()=>{
 [expenseTable,documentTable,costTable].forEach(t=>t.search(value).draw());
},120);});
$('#dateFrom,#dateTo').on('change',queue);$('#refreshReport').on('click',load);
$(function(){const now=new Date();const today=now.getFullYear()+'-'+String(now.getMonth()+1).padStart(2,'0')+'-'+String(now.getDate()).padStart(2,'0');
 const fy=now.getFullYear()-(now.getMonth()<3?1:0);$('#dateFrom').val(fy+'-04-01');$('#dateTo').val(today);hideDefaultSearch();load();icons();});
window.addEventListener('pageshow',e=>{if(e.persisted)load()});
})(jQuery);
</script></body></html>
