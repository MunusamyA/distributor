<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle='Customer Ledger';
?>
<!doctype html>
<html lang="en"><head>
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
<script src="assets/js/global-select.js"></script><script src="assets/js/datatable.js"></script>
<!-- Supplier Ledger reference: four KPI icons above one filter row -->
<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
  <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="wallet-cards"></i></span><div><div class="kpi-label">Opening Balance</div><div class="kpi-value" id="kpiOpening">₹0.00</div><div class="kpi-meta" id="openingType">Settled</div></div></div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="receipt-text"></i></span><div><div class="kpi-label">Total Sales</div><div class="kpi-value" id="kpiSales">₹0.00</div></div></div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="indian-rupee"></i></span><div><div class="kpi-label">Total Payment</div><div class="kpi-value" id="kpiReceipts">₹0.00</div></div></div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon purple"><i data-lucide="badge-indian-rupee"></i></span><div><div class="kpi-label">Closing Balance</div><div class="kpi-value" id="kpiClosing">₹0.00</div><div class="kpi-meta" id="closingType">Settled</div></div></div></div></div></div>
</div>
<div class="card form-card filter-card mb-3"><div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-6 g-3">
  <div class="col"><div class="field mb-0"><label for="lineFilter">Line</label><select id="lineFilter" class="form-select" data-placeholder="All Lines"><option value="">All Lines</option></select></div></div>
  <div class="col"><div class="field mb-0"><label for="customerRef" class="required">Customer</label><select id="customerRef" class="form-select" data-placeholder="Select Customer"><option value="">Select Customer</option></select></div></div>
  <div class="col"><div class="field mb-0"><label for="transactionType">Transaction Type</label><select id="transactionType" class="form-select" data-placeholder="All Transactions"><option value="">All Transactions</option></select></div></div>
  <div class="col"><div class="field mb-0"><label for="dateFrom">From Date</label><input type="date" id="dateFrom" class="form-control"></div></div>
  <div class="col"><div class="field mb-0"><label for="dateTo">To Date</label><input type="date" id="dateTo" class="form-control"></div></div>
  <div class="col"><div class="field mb-0"><label for="ledgerSearch">Search</label><input id="ledgerSearch" class="form-control" type="search" placeholder="Reference / Transaction" autocomplete="off"></div></div>
</div></div></div>
<div class="card table-card mb-3">
  <div class="card-header d-flex align-items-center justify-content-between gap-3 flex-wrap">
    <div><h2>Transactions</h2><p id="customerDescription">Select a Customer to view Ledger.</p></div>
    <button type="button" class="btn btn-outline-secondary btn-sm" id="refreshLedger" title="Refresh live ledger"><i data-lucide="refresh-cw"></i> Refresh</button>
  </div>
  <div class="table-scroll"><table id="ledgerTable" class="display data-table" style="width:100%"><thead><tr>
    <th>Date</th><th>Transaction Type</th><th>Reference</th><th>Particulars</th>
    <th class="text-end">Debit</th><th class="text-end">Credit</th><th class="text-end">Balance</th><th>Action</th>
  </tr></thead></table></div>
  <div class="card-footer"><div class="row g-3 justify-content-end">
    <div class="col-12 col-md-3"><div class="d-flex justify-content-between gap-3"><span>Total Debit</span><strong id="footerDebit">₹0.00</strong></div></div>
    <div class="col-12 col-md-3"><div class="d-flex justify-content-between gap-3"><span>Total Credit</span><strong id="footerCredit">₹0.00</strong></div></div>
    <div class="col-12 col-md-3"><div class="d-flex justify-content-between gap-3"><span class="fw-semibold">Closing Balance</span><strong id="footerClosing">₹0.00 Settled</strong></div></div>
  </div></div>
</div>
<!-- Additional reference totals are informational, not separate debit/credit postings. -->
<div class="card mb-3"><div class="card-body">
  <div class="row g-3">
    <div class="col-12 col-md-4"><div class="d-flex justify-content-between align-items-center gap-2"><span>Sales Returns</span><strong id="sumReturns">₹0.00</strong></div></div>
    <div class="col-12 col-md-4"><div class="d-flex justify-content-between align-items-center gap-2"><span>Refunds Paid</span><strong id="sumRefunds">₹0.00</strong></div></div>
    <div class="col-12 col-md-4"><div class="d-flex justify-content-between align-items-center gap-2"><span>Available Customer Credit</span><strong id="sumCredit">₹0.00</strong></div></div>
  </div><div class="small text-secondary mt-2" id="ledgerNotice">Available credit is not an additional ledger posting.</div>
</div></div>
</section><?php require __DIR__ . '/include/footer.php'; ?></main></div>
<script>
(function($){
'use strict';
const money = v => '₹' + Math.abs(Number(v || 0)).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc = v => $('<div>').text(v == null ? '' : String(v)).html();
const amountCell = v => Math.abs(Number(v || 0)) > 0.009 ? money(v) : '—';
function balanceText(v) { const n=Number(v||0); return money(n) + (n>0.009?' Dr':(n< -0.009?' Cr':' Settled')); }
function balanceHtml(v) {
  const n=Number(v||0); return '<strong>'+money(n)+'</strong> <span class="text-secondary">'+(n>0.009?'Dr / Receivable':(n < -0.009?'Cr / Advance':'Settled'))+'</span>';
}
function icons(){ if(window.lucide) window.lucide.createIcons(); }
let customers=[],allowed=[],requestSeq=0,queueTimer=null,searchTimer=null;
const lineSel=GlobalSelect.init('#lineFilter',{placeholder:'All Lines'});
const customerSel=GlobalSelect.init('#customerRef',{placeholder:'Select Customer'});
const typeSel=GlobalSelect.init('#transactionType',{placeholder:'All Transactions'});
const table=AppDataTable.init('#ledgerTable',{
 serverSide:false,processing:false,pageLength:25,lengthMenu:[[10,25,50,100],[10,25,50,100]],
 ordering:false,searching:true,appSearch:false,autoWidth:false,data:[],
 language:{emptyTable:'Select a Customer to view Ledger.',zeroRecords:'No matching ledger transactions found.'},
 columns:[
  {data:'date',defaultContent:'—',render:(v,t)=>t==='display'?esc(v):v},
  {data:'type_label',render:(v,t)=>t==='display'?'<span class="badge">'+esc(v)+'</span>':v},
  {data:'reference',render:(v,t)=>t==='display'?esc(v):v},
  {data:'particulars',render:(v,t)=>t==='display'?esc(v):v},
  {data:'debit',className:'text-end',render:(v,t)=>t==='display'?amountCell(v):Number(v||0)},
  {data:'credit',className:'text-end',render:(v,t)=>t==='display'?amountCell(v):Number(v||0)},
  {data:'running_balance',className:'text-end',render:(v,t)=>t==='display'?balanceHtml(v):Number(v||0)},
  {data:'view_url',orderable:false,searchable:false,className:'table-action-icons',
   render:(v,t)=>t==='display'?(v?'<a class="table-icon-action view" title="View Transaction" aria-label="View transaction" href="'+esc(v)+'"><i data-lucide="eye"></i></a>':'<span class="text-secondary">—</span>'):''}
 ],
 buttons:[
  {extend:'copyHtml5',text:'Copy',title:'Customer Ledger',exportOptions:{columns:[0,1,2,3,4,5,6]}},
  {extend:'csvHtml5',text:'CSV',title:'Customer Ledger',exportOptions:{columns:[0,1,2,3,4,5,6]}},
  {extend:'excelHtml5',text:'Excel',title:'Customer Ledger',exportOptions:{columns:[0,1,2,3,4,5,6]}},
  {extend:'pdfHtml5',text:'PDF',title:'Customer Ledger',orientation:'landscape',pageSize:'A4',exportOptions:{columns:[0,1,2,3,4,5,6]}},
  {extend:'print',text:'Print',title:'Customer Ledger',exportOptions:{columns:[0,1,2,3,4,5,6]}}
 ],drawCallback:icons
});
// Supplier Ledger uses a single custom search rather than DataTables' default search input.
function hideDefaultSearch(){
  const card=document.getElementById('ledgerTable')?.closest('.table-card');
  const row=card?.querySelector('.app-table-search-row');if(row)row.remove();
  const standard=card?.querySelector('.dataTables_filter'); if(standard) standard.style.display='none';
}
hideDefaultSearch();
function updateCustomerOptions(keep=true){
  const current=keep?$('#customerRef').val():'';
  const line=$('#lineFilter').val()||'';
  const opts=customers.filter(c=>!line||String(c.line_id)===String(line)).map(c=>({value:c.ref,text:c.customer_code+' - '+c.customer_name+(c.mobile?' | '+c.mobile:'')}));
  customerSel.setOptions(opts,opts.some(x=>x.value===current)?current:'');
}
function clearSummary(){
 ['kpiOpening','kpiSales','kpiReceipts','kpiClosing','sumReturns','sumRefunds','sumCredit','footerDebit','footerCredit'].forEach(id=>$('#'+id).text(money(0)));
 $('#footerClosing').text('₹0.00 Settled'); $('#openingType,#closingType').text('Settled');
 $('#customerDescription').text('Select a Customer to view Ledger.');
 $('#ledgerNotice').text('Available credit is not an additional ledger posting.');
}
async function load(){
 const ref=$('#customerRef').val(),seq=++requestSeq;
 if(!ref){table.clear().draw();clearSummary();return;}
 const q=new URLSearchParams({customer_ref:ref,transaction_type:$('#transactionType').val()||'',date_from:$('#dateFrom').val()||'',date_to:$('#dateTo').val()||''});
 try {
  const response=await App.api('api/customer-ledger.php?'+q.toString()); if(seq!==requestSeq)return;
  const d=response.data||{},s=d.summary||{};
  table.clear().rows.add(d.transactions||[]).draw();
  $('#kpiOpening').text(money(s.opening_balance));
  $('#openingType').text(Number(s.opening_balance)>0.009?'Dr / Receivable':(Number(s.opening_balance)<-0.009?'Cr / Advance':'Settled'));
  $('#kpiSales').text(money(s.sales));$('#kpiReceipts').text(money(s.receipts));
  $('#kpiClosing').text(money(s.closing_balance));
  $('#closingType').text(Number(s.closing_balance)>0.009?'Dr / Receivable':(Number(s.closing_balance)<-0.009?'Cr / Advance':'Settled'));
  $('#sumReturns').text(money(s.returns));$('#sumRefunds').text(money(s.refunds));$('#sumCredit').text(money(s.available_credit_now));
  $('#footerDebit').text(money(s.total_debit));$('#footerCredit').text(money(s.total_credit));
  $('#footerClosing').text(balanceText(s.closing_balance));
  $('#customerDescription').text(d.customer?d.customer.customer_code+' - '+d.customer.customer_name+(d.customer.mobile?' | '+d.customer.mobile:''):'Customer Ledger');
  $('#ledgerNotice').text(d.credit_note||'Available credit is a matching balance, not a separate ledger posting.');
  icons();
 } catch(error){if(seq===requestSeq){table.clear().draw();clearSummary();App.showError(error,'Unable to load Customer Ledger.');}}
}
function queue(){clearTimeout(queueTimer);queueTimer=setTimeout(load,120);}
async function init(){
 clearSummary();hideDefaultSearch();icons();
 try {
  const initialRef=new URLSearchParams(location.search).get('customer_ref');
  const path='api/customer-ledger.php?options=1'+(initialRef?'&selected_ref='+encodeURIComponent(initialRef):'');
  const result=await App.api(path),d=result.data||{};
  allowed=(d.allowed_actions||[]).map(Number);customers=d.customers||[];
  const lines=new Map();customers.forEach(c=>{if(c.line_id)lines.set(String(c.line_id),c.line_name||('Line '+c.line_id));});
  lineSel.setOptions([...lines.entries()].map(([value,text])=>({value,text})).sort((a,b)=>a.text.localeCompare(b.text)),'');
  typeSel.setOptions((d.transaction_types||[]).filter(x=>x.value).map(x=>({value:x.value,text:x.label})),'');
  updateCustomerOptions(false);
  AppDataTable.applyExportPermissions(table,allowed);
  if(d.selected_customer_code){
   const match=customers.find(c=>c.customer_code===d.selected_customer_code);
   if(match){lineSel.setNativeValue(String(match.line_id||''),false);lineSel.refresh();updateCustomerOptions(false);customerSel.setNativeValue(match.ref,false);customerSel.refresh();}
  }
  await load();icons();
 }catch(error){App.showError(error,'Unable to initialize Customer Ledger.');}
}
$('#lineFilter').on('change',()=>{updateCustomerOptions(false);queue();});
$('#customerRef,#transactionType,#dateFrom,#dateTo').on('change',queue);
$('#ledgerSearch').on('input',function(){const value=this.value;clearTimeout(searchTimer);searchTimer=setTimeout(()=>table.search(value).draw(),120);});
$('#refreshLedger').on('click',load);
$(init);
window.addEventListener('pageshow',e=>{if(e.persisted)load();});
})(jQuery);
</script></body></html>
