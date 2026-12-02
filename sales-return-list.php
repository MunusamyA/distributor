<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Sales Return List';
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
<script src="assets/js/global-select.js"></script>
<script src="assets/js/datatable.js"></script>
<div id="listAlert" class="alert alert-danger mb-3" role="alert" hidden></div>
<div class="page-head">
<div><h1>Sales Return List</h1><p>Review posted customer returns and open pending refunds by employee, line and customer.</p></div>
<div class="d-flex align-items-center gap-2 flex-wrap">
<a id="secondaryLink" href="sales-list.php" class="btn btn-outline-secondary" hidden><i data-lucide="arrow-left"></i> Sales List</a>
<a id="createButton" href="sales-return.php" class="btn btn-primary" hidden><i data-lucide="plus"></i> New Sales Return</a>
</div></div>
<div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3">
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="undo-2"></i></span><div><div class="kpi-label">Total Returns</div><div id="kpiCount" class="kpi-value">0</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="indian-rupee"></i></span><div><div class="kpi-label">Return Amount</div><div id="kpiAmount" class="kpi-value">0</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="wallet"></i></span><div><div class="kpi-label">Available Customer Credit</div><div id="kpiCredit" class="kpi-value">0</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="hand-coins"></i></span><div><div class="kpi-label">Refund Paid</div><div id="kpiRefund" class="kpi-value">0</div></div></div></div></div></div>
</div>
<div class="card table-card">
<div class="card-header d-block">
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 align-items-end">
<div class="col"><div class="field mb-0"><label for="searchInput">Search</label><input id="searchInput" class="form-control" type="search" placeholder="Return no., invoice no., customer..." autocomplete="off"></div></div>
<div class="col"><div class="field mb-0"><label for="lineFilter">Line</label><select id="lineFilter" class="form-select" data-global-select data-placeholder="All Lines"><option value="">All Lines</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="customerFilter">Customer</label><select id="customerFilter" class="form-select" data-global-select data-placeholder="All Customers"><option value="">All Customers</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="employeeFilter">Employee (Created By)</label><select id="employeeFilter" class="form-select" data-global-select data-placeholder="All Employees"><option value="">All Employees</option></select></div></div>

<div class="col"><div class="field mb-0"><label for="dateFrom">From Date</label><input id="dateFrom" class="form-control" type="date"></div></div>
<div class="col"><div class="field mb-0"><label for="dateTo">To Date</label><input id="dateTo" class="form-control" type="date"></div></div>

</div></div>
<div class="table-scroll"><table id="returnTable" class="display data-table" style="width:100%"><thead><tr><th>Return No.</th><th>Date</th><th>Original Invoice</th><th>Customer</th><th>Employee</th><th>Amount (₹)</th><th>Actions</th></tr></thead></table></div>
</div>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main>
</div>
<script>
(function($){
'use strict';
const MODE='return';
const ENDPOINT='api/sales.php';
const REFUND_MODE = MODE==='return';
const permissionAction=REFUND_MODE?'return_list_permissions':'list_permissions';
const listAction=REFUND_MODE?'return_list':'sales_list';
const tableId=REFUND_MODE?'#returnTable':'#salesTable';
const filters={line:$('#lineFilter'),customer:$('#customerFilter'),employee:$('#employeeFilter')};
const widgets={};
let permissions={};let allowedActions=[];let table=null;
let customers=[],selectedCustomer=null,customerRequest=0,customerTimer=null,searchTimer=null;
const docLabels={1:'Quotation',2:'Proforma',3:'Sales Bill',4:'Final Invoice',5:'Line Sale'};
const docStatuses={0:'Draft',1:'Issued',2:'Posted',3:'Cancelled',4:'Converted'};
const money=value=>'₹'+Number(value||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=value=>$('<div>').text(value==null?'':String(value)).html();
const icons=()=>{if(window.lucide)window.lucide.createIcons();};
function error(e){App.showError(e, (e&&e.message)||'Unable to load list.');}
function clearError(){$('#listAlert').prop('hidden',true);}
async function api(action,params={}){const q=new URLSearchParams({action,...params});const r=await App.api(ENDPOINT+'?'+q.toString());return r.data||{};}
function populate(id,items,placeholder,selected=''){
  const s=$(id), native=s[0];
  native.replaceChildren(new Option(placeholder,''),...items.map(i=>new Option(i.text,String(i.value))));
  s.val(selected);
  if(widgets[native.id])widgets[native.id].refresh();
}
function customerLabel(c){return c.customer_name+(c.mobile?' · '+c.mobile:'')+(c.customer_code?' · '+c.customer_code:'');}
async function lines(){const result=await api('list_lines',{scope:REFUND_MODE?'return':'sales'});populate('#lineFilter',(result.lines||[]).map(x=>({value:x.id,text:x.line_name+(x.line_code?' · '+x.line_code:'')})),'All Lines');}
async function employees(){const result=await api('list_employees',{scope:REFUND_MODE?'return':'sales'});populate('#employeeFilter',(result.employees||[]).map(x=>({value:x.ref,text:(x.employee_name||x.account_name||'Employee')+(x.employee_code?' · '+x.employee_code:'')})),'All Employees');}
async function loadCustomers(term='',keep=''){
 const index=++customerRequest,line=filters.line.val()||'';
 const result=await api('list_customers',{scope:REFUND_MODE?'return':'sales',line_id:line,q:term,limit:100});
 if(index!==customerRequest||line!==(filters.line.val()||''))return;
 customers=result.customers||[];
 if(selectedCustomer&&(!line||Number(line)===Number(selectedCustomer.line_id))&&!customers.some(x=>x.ref===selectedCustomer.ref))customers.unshift(selectedCustomer);
 populate('#customerFilter',customers.map(x=>({value:x.ref,text:customerLabel(x)})),'All Customers',keep||filters.customer.val()||'');
}
function reload(){if(!table)return;clearError();table.ajax.reload(null,true);}
async function onLineChanged(){
 const line=filters.line.val()||'';
 if(selectedCustomer && (!line||Number(selectedCustomer.line_id)!==Number(line))){selectedCustomer=null;filters.customer.val('');widgets.customerFilter.refresh();}
 await loadCustomers('',selectedCustomer?selectedCustomer.ref:'');reload();
}
async function onCustomerChanged(){
 selectedCustomer=customers.find(x=>x.ref===filters.customer.val())||null;
 if(selectedCustomer&&selectedCustomer.line_id){filters.line.val(String(selectedCustomer.line_id));widgets.lineFilter.refresh();await loadCustomers('',selectedCustomer.ref);}
 reload();
}
function requestParams(request){
 const params=new URLSearchParams({
  datatable:'1',draw:String(request.draw),start:String(request.start),length:String(request.length),
  q:$('#searchInput').val()||'',line_id:filters.line.val()||'',customer_ref:filters.customer.val()||'',
  employee_ref:filters.employee.val()||'',from:$('#dateFrom').val()||'',to:$('#dateTo').val()||''
 });
 if(!REFUND_MODE){params.set('document_type',$('#docTypeFilter').val()||'');params.set('status',$('#statusFilter').val()||'');}
 return params;
}
function exportButtons(){
 const title=REFUND_MODE?'Sales Returns':'Sales List';
 return [
  {extend:'copyHtml5',text:'Copy',title,exportOptions:{columns:':not(:last-child)'},action:AppDataTable.serverSideExportAction},
  {extend:'csvHtml5',text:'CSV',title,exportOptions:{columns:':not(:last-child)'},action:AppDataTable.serverSideExportAction},
  {extend:'excelHtml5',text:'Excel',title,exportOptions:{columns:':not(:last-child)'},action:AppDataTable.serverSideExportAction},
  {extend:'pdfHtml5',text:'PDF',title,orientation:'landscape',pageSize:'A3',exportOptions:{columns:':not(:last-child)'},action:AppDataTable.serverSideExportAction},
  {extend:'print',text:'Print',title,exportOptions:{columns:':not(:last-child)'},action:AppDataTable.serverSideExportAction}
 ];
}
function salesColumns(){return [
 {data:'document_no',render:(v,t)=>t==='display'?'<strong>'+esc(v)+'</strong>':esc(v)},
 {data:'document_date',render:esc},
 {data:'document_type',render:v=>esc(docLabels[v]||'—')},
 {data:null,render:r=>esc(r.customer_name)+(r.mobile?'<div class="small text-secondary">'+esc(r.mobile)+'</div>':'')},
 {data:'line_name',render:esc},
 {data:'employee_name',render:esc},
 {data:'status',render:v=>'<span class="badge '+(Number(v)===2?'success':Number(v)===3?'danger':'')+'">'+esc(docStatuses[v]||'Unknown')+'</span>'},
 {data:'grand_total',render:(v,t)=>t==='display'?'<span class="fw-semibold">'+money(v)+'</span>':Number(v||0).toFixed(2),className:'text-end'},
 {data:null,orderable:false,searchable:false,render:r=>{
   const active=![3,4].includes(Number(r.status));
   let actions='<div class="table-action-icons"><a class="table-icon-action view" href="sales-view.php?ref='+encodeURIComponent(r.ref)+'" title="View Sales"><i data-lucide="eye"></i></a>';
   if(active&&permissions.edit)actions+='<a class="table-icon-action edit" href="sales.php?ref='+encodeURIComponent(r.ref)+'" title="Edit & recalculate"><i data-lucide="pencil"></i></a>';
   if(active&&permissions.delete)actions+='<button type="button" class="table-icon-action danger" data-cancel-ref="'+esc(r.ref)+'" title="Cancel sale and reverse stock"><i data-lucide="trash-2"></i></button>';
   if(permissions.return&&Number(r.status)===2&&[4,5].includes(Number(r.document_type)))actions+='<a class="table-icon-action" href="sales-return.php?invoice_ref='+encodeURIComponent(r.ref)+'" title="Create Return"><i data-lucide="undo-2"></i></a>';
   return actions+'</div>';
 }}
 ];}
function returnColumns(){return [
 {data:'return_no',render:v=>'<strong>'+esc(v)+'</strong>'},
 {data:'return_date',render:esc},
 {data:'document_no',render:esc},
 {data:'customer_name',render:esc},
 {data:'employee_name',render:esc},
 {data:'total',render:(v,t)=>t==='display'?'<span class="fw-semibold">'+money(v)+'</span>':Number(v||0).toFixed(2),className:'text-end'},
 {data:null,orderable:false,searchable:false,render:r=>{
   let actions='<div class="table-action-icons"><a class="table-icon-action view" href="sales-return-view.php?ref='+encodeURIComponent(r.ref)+'" title="View Return"><i data-lucide="eye"></i></a>';
   if(permissions.edit)actions+='<a class="table-icon-action edit" href="sales-return.php?ref='+encodeURIComponent(r.ref)+'" title="Edit and recalculate return"><i data-lucide="pencil"></i></a>';
   if(permissions.delete)actions+='<button type="button" class="table-icon-action danger" data-cancel-ref="'+esc(r.ref)+'" title="Cancel return and reverse stock"><i data-lucide="trash-2"></i></button>';
   if(permissions.refund&&permissions.return)actions+='<a class="table-icon-action" href="sales-return.php?return_ref='+encodeURIComponent(r.ref)+'" title="Process Refund"><i data-lucide="wallet"></i></a>';
   return actions+'</div>';
 }}
 ];}
function renderSummary(s){
 if(REFUND_MODE){
   $('#kpiCount').text(Number(s.total_returns||0));
   $('#kpiAmount').text(money(s.return_amount));
   $('#kpiCredit').text(money(s.store_credit_amount));
   $('#kpiRefund').text(money(s.refund_requested_amount));
 }else{
   $('#kpiCount').text(Number(s.total_invoices||0));
   $('#kpiAmount').text(money(s.total_amount));
   $('#kpiPosted').text(money(s.posted_amount));
   $('#kpiDraft').text(Number(s.draft_count||0));
 }
}
function setupTable(){
 table=AppDataTable.init(tableId,{
  serverSide:true,processing:true,searching:true,appSearch:false,pageLength:10,scrollX:false,autoWidth:false,order:[],
  buttons:exportButtons(),
  ajax:function(request,callback){
   const from=$('#dateFrom').val(),to=$('#dateTo').val();
   if(from&&to&&from>to){error(new Error('From Date must be on or before To Date.'));callback({draw:request.draw,recordsTotal:0,recordsFiltered:0,data:[]});return;}
   const query=requestParams(request);query.set('action',listAction);
   App.api(ENDPOINT+'?'+query.toString()).then(function(response){
    const data=response.data||{};
    renderSummary(data.summary||{});
    allowedActions=(data.allowed_actions||[]).map(Number);
    AppDataTable.applyExportPermissions(table,allowedActions);
    callback(data.datatable||{draw:request.draw,recordsTotal:0,recordsFiltered:0,data:[]});
    setTimeout(icons,0);
   }).catch(function(err){error(err);callback({draw:request.draw,recordsTotal:0,recordsFiltered:0,data:[]});});
  },
  columns:REFUND_MODE?returnColumns():salesColumns()
 });
 // DataTables export toolbar is disabled until the API returns verified permissions.
 AppDataTable.applyExportPermissions(table,[]);
 table.on('draw',icons);
}
async function cancelRecord(ref){
 const title=REFUND_MODE?'Sales Return':'Sales invoice';
 if(!permissions.delete)throw new Error('Delete permission denied.');
 if(!confirm('Cancel this '+title+'? Stock and customer allocations will be reversed. Existing cash/bank receipts are not automatically refunded.'))return;
 if(!confirm('Final confirmation: This will mark the '+title+' as cancelled. Continue?'))return;
 const action=REFUND_MODE?'cancel_return':'cancel_sale';
 const result=await App.api(ENDPOINT,{method:'POST',body:{action,ref,confirm:'CANCEL'}});
 if(typeof showToast==='function')showToast(result.message||title+' cancelled.',{type:'success'});reload();
}
function bind(){
 $('#searchInput').on('input',function(){clearTimeout(searchTimer);searchTimer=setTimeout(reload,300);});
 filters.line.on('change',()=>onLineChanged().catch(error));
 filters.customer.on('change',()=>onCustomerChanged().catch(error));
 ['employeeFilter','docTypeFilter','statusFilter','dateFrom','dateTo'].forEach(id=>$('#'+id).on('change',reload));

 $(tableId).on('click','[data-cancel-ref]',function(){cancelRecord(this.dataset.cancelRef).catch(error);});
 
}
function attachCustomerSearch(){
 const widget=widgets.customerFilter;
 if(!widget||!widget.input)return;
 widget.input.addEventListener('input',function(){
  const term=this.value;
  clearTimeout(customerTimer);
  customerTimer=setTimeout(()=>loadCustomers(term).then(()=>{
   if(document.activeElement===widget.input){widget.input.value=term;if(widget.open)widget.open(term);}
  }).catch(error),275);
 });
}
async function init(){
 try{
  // Page permissions are loaded before DataTables and all actions are shown.
  const result=await api(permissionAction);permissions=result.permissions||{};
  if(!permissions.view)throw new Error('You do not have permission to view this list.');
  ['lineFilter','customerFilter','employeeFilter','docTypeFilter','statusFilter'].forEach(id=>{
   if(document.getElementById(id))widgets[id]=GlobalSelect.init('#'+id,{placeholder:$('#'+id+' option').first().text()});
  });
  $('#createButton').prop('hidden',!(REFUND_MODE?permissions.return:permissions.post));
  if(REFUND_MODE){
   try{const secondary=await api('list_permissions');$('#secondaryLink').prop('hidden',!(secondary.permissions&&secondary.permissions.view));}catch(e){$('#secondaryLink').prop('hidden',true);}
  }else{
   try{const secondary=await api('return_list_permissions');$('#secondaryLink').prop('hidden',!(secondary.permissions&&secondary.permissions.view));}catch(e){$('#secondaryLink').prop('hidden',true);}
  }
  bind();setupTable();
  await Promise.all([lines(),employees()]);
  await loadCustomers();
  attachCustomerSearch();icons();
 }catch(e){error(e);}
}
init();
})(jQuery);
</script>
</body></html>
