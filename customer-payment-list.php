<?php
require_once __DIR__.'/include/web-config.php';$pageTitle='Customer Payments';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>"><title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>
<link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?><script src="assets/js/runtime.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
<link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css">
<link rel="stylesheet" href="assets/css/style.css"><script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>
<script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
</head><body><div class="app-shell">
<?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content"><script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script><script src="assets/js/global-select.js"></script><script src="assets/js/datatable.js"></script>
<div class="page-head"><div><h1>Customer Payments</h1><p>Opening Balance, Overall (FIFO) and Particular Invoice collections.</p></div>
<a id="newButton" class="btn btn-primary" href="customer-payment-form.php" hidden><i data-lucide="badge-indian-rupee"></i> Receive Payment</a></div>
<div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="receipt-text"></i></span><div><div class="kpi-label">Posted Receipts</div><div id="kpiCount" class="kpi-value">0</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="indian-rupee"></i></span><div><div class="kpi-label">Collected Amount</div><div id="kpiAmount" class="kpi-value">₹0.00</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="calendar-check"></i></span><div><div class="kpi-label">Today Collected</div><div id="kpiToday" class="kpi-value">₹0.00</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon purple"><i data-lucide="calendar-range"></i></span><div><div class="kpi-label">This Month</div><div id="kpiMonth" class="kpi-value">₹0.00</div></div></div></div></div></div>
</div>
<div class="card table-card"><div class="card-body"><div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
<div class="col"><div class="field mb-0"><label for="search">Search</label><input id="search" class="form-control" placeholder="Receipt no, customer, mobile..."></div></div>
<div class="col"><div class="field mb-0"><label for="lineFilter">Line</label><select id="lineFilter" class="form-select"><option value="">All Lines</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="customerFilter">Customer</label><select id="customerFilter" class="form-select"><option value="">All Customers</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="statusFilter">Status</label><select id="statusFilter" class="form-select"><option value="">All Status</option><option value="1">Posted</option><option value="2">Cancelled</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="fromDate">From Date</label><input id="fromDate" type="date" class="form-control"></div></div>
<div class="col"><div class="field mb-0"><label for="toDate">To Date</label><input id="toDate" type="date" class="form-control"></div></div>
</div></div>
<div class="table-scroll"><table id="paymentTable" class="display data-table"><thead><tr><th>Receipt No.</th><th>Date</th><th>Customer</th><th>Line</th><th>Against</th><th>Amount</th><th>Discount</th><th>Allocated</th><th>Advance</th><th>Status</th><th>Actions</th></tr></thead></table></div>
</div></section><?php require __DIR__.'/include/footer.php'; ?></main></div>
<script>
(function($){'use strict';let actions=[],options={customers:[],lines:[]},timer;
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=v=>$('<div>').text(v==null?'':String(v)).html();
const has=id=>actions.map(Number).includes(id);
const type={1:'Opening Balance',2:'Overall',3:'Particular Invoice',4:'Advance'};
const lineWidget=GlobalSelect.init('#lineFilter',{placeholder:'All Lines'});
const customerWidget=GlobalSelect.init('#customerFilter',{placeholder:'All Customers'});
const statusWidget=GlobalSelect.init('#statusFilter',{placeholder:'All Status'});
function refresh(){if(window.lucide)lucide.createIcons();}
document.addEventListener('DOMContentLoaded',refresh);
function repopulate(){const prior=$('#customerFilter').val();const line=$('#lineFilter').val();const c=options.customers.filter(x=>!line||String(x.line_id)===String(line));
 $('#customerFilter').html('<option value="">All Customers</option>'+c.map(x=>'<option value="'+esc(x.ref)+'">'+esc(x.customer_name+' · '+x.customer_code)+'</option>').join(''));
 if(c.some(x=>x.ref===prior))$('#customerFilter').val(prior);customerWidget.refresh();}
function loadOptions(d){options=d||options;
 const prior=$('#lineFilter').val();$('#lineFilter').html('<option value="">All Lines</option>'+(options.lines||[]).map(x=>'<option value="'+esc(x.id)+'">'+esc(x.line_name)+'</option>').join(''));
 if(prior)$('#lineFilter').val(prior);lineWidget.refresh();repopulate();}
async function removeReceipt(ref){if(!has(4))return;
 if(!confirm('Cancel this Customer Receipt? Its invoice/opening allocations and cash/bank ledger entries will be reversed. This DOES NOT automatically return physical cash to the customer.'))return;
 try{const x=await App.api('api/customer-payments.php',{method:'DELETE',body:{ref}});if(window.showToast)showToast(x.message||'Receipt cancelled.',{type:'success',duration:3});table.ajax.reload(null,false);}
 catch(e){App.showError(e,'Unable to cancel this Customer Payment.');}}
const table=AppDataTable.init('#paymentTable',{
 serverSide:true,searching:true,appSearch:false,pageLength:10,autoWidth:false,order:[],
 buttons:[
 {extend:'copyHtml5',text:'Copy',title:'Customer Payments',action:AppDataTable.serverSideExportAction},
 {extend:'csvHtml5',text:'CSV',title:'Customer Payments',action:AppDataTable.serverSideExportAction},
 {extend:'excelHtml5',text:'Excel',title:'Customer Payments',action:AppDataTable.serverSideExportAction},
 {extend:'pdfHtml5',text:'PDF',title:'Customer Payments',action:AppDataTable.serverSideExportAction},
 {extend:'print',text:'Print',title:'Customer Payments',action:AppDataTable.serverSideExportAction}],
 ajax:(req,done)=>{const p=new URLSearchParams({datatable:'1',draw:req.draw,start:req.start,length:req.length,'search[value]':req.search.value||'',
 line_id:$('#lineFilter').val()||'',customer_ref:$('#customerFilter').val()||'',status:$('#statusFilter').val()||'',from:$('#fromDate').val()||'',to:$('#toDate').val()||''});
 App.api('api/customer-payments.php?'+p.toString()).then(r=>{
 const d=r.data||{},s=d.summary||{};actions=(d.allowed_actions||[]).map(Number);
 AppDataTable.applyExportPermissions(table,actions);$('#newButton').prop('hidden',!has(30));
 $('#kpiCount').text(s.count||0);$('#kpiAmount').text(money(s.amount));$('#kpiToday').text(money(s.today));$('#kpiMonth').text(money(s.month));
 if(!(options.customers||[]).length)loadOptions(d.options||{});
 done(d.datatable||{draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});setTimeout(refresh,0);
 }).catch(e=>{App.showError(e,'Could not load Customer Payments.');done({draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});});},
 columns:[
 {data:'transaction_no',render:esc}, {data:'transaction_date',render:esc},
 {data:null,render:r=>esc(r.customer_name)+'<div class="small text-body-secondary">'+esc(r.mobile)+'</div>'},
 {data:'line_name',render:esc},{data:'payment_for',render:x=>esc(type[Number(x)]||'—')},
 {data:'amount',render:money},{data:'settlement_discount',render:money},{data:'allocated',render:money},{data:'advance',render:money},
 {data:'status',render:s=>Number(s)===1?'<span class="badge success">Posted</span>':'<span class="badge danger">Cancelled</span>'},
 {data:null,orderable:false,searchable:false,render:r=>{
 let html='<div class="table-action-icons"><a class="table-icon-action view" title="View" href="customer-payment-view.php?ref='+encodeURIComponent(r.ref)+'"><i data-lucide="eye"></i></a>';
 if(Number(r.status)===1&&has(3))html+='<a class="table-icon-action edit" title="Edit" href="customer-payment-form.php?ref='+encodeURIComponent(r.ref)+'"><i data-lucide="pencil"></i></a>';
 if(Number(r.status)===1&&has(4))html+='<button type="button" class="table-icon-action danger js-delete" data-ref="'+esc(r.ref)+'" title="Delete"><i data-lucide="trash-2"></i></button>';
 return html+'</div>';}}]
});
$('#paymentTable').on('click','.js-delete',function(){removeReceipt($(this).attr('data-ref'));});
$('#lineFilter').on('change',()=>{repopulate();table.ajax.reload();});
$('#customerFilter,#statusFilter,#fromDate,#toDate').on('change',()=>table.ajax.reload());
$('#search').on('input',()=>{clearTimeout(timer);timer=setTimeout(()=>table.search($('#search').val()).draw(),300);});

})(jQuery);
</script></body></html>
