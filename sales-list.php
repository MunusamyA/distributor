<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Sales List';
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
<style>
#salesTable .sales-list-status.primary{color:var(--primary,#21115b);background:var(--ui-brand-soft,#eef0fa);border:1px solid var(--ui-brand-border,#c8cbe5)}
#salesTable .sales-list-status.warning{color:var(--warning,#8a5200);background:var(--ui-surface,#fff);border:1px solid currentColor}
#salesTable .sales-list-conversion-description{margin-top:4px;font-size:11px;line-height:1.4;color:var(--ui-text-2,#475569);white-space:normal;min-width:115px;overflow-wrap:anywhere}
/* Converted uses the same compact badge sizing as Posted; only the colors differ. */
#salesTable .badge.sales-list-status.sales-list-converted{color:var(--ui-converted-text,#1d4ed8);background:#eaf0ff;border:1px solid #a9bdf0}
</style>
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
<script src="assets/js/app.js"></script><script src="assets/js/automobile-local-thermal.js"></script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/layout.js"></script>
<script src="assets/js/global-select.js"></script>
<script src="assets/js/datatable.js"></script>
<div id="listAlert" class="alert alert-danger mb-3" role="alert" hidden></div>
<div class="page-head">
<div><h1>Sales List</h1><p>Manage quotations, proformas, sales bills and invoices with permission-controlled actions.</p></div>
<div class="d-flex align-items-center gap-2 flex-wrap">
<a id="secondaryLink" href="sales-return-list.php" class="btn btn-outline-secondary" hidden><i data-lucide="undo-2"></i> Sales Return List</a>
<a id="createButton" href="sales.php" class="btn btn-primary" hidden><i data-lucide="plus"></i> New Sale</a>
</div></div>
<div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3">
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="receipt"></i></span><div><div class="kpi-label">Sales Documents</div><div id="kpiCount" class="kpi-value">0</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon green"><i data-lucide="indian-rupee"></i></span><div><div class="kpi-label">Document Value</div><div id="kpiAmount" class="kpi-value">0</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon teal"><i data-lucide="circle-check-big"></i></span><div><div class="kpi-label">Posted Value</div><div id="kpiPosted" class="kpi-value">0</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="file-edit"></i></span><div><div class="kpi-label">Draft Documents</div><div id="kpiDraft" class="kpi-value">0</div></div></div></div></div></div>
</div>
<div class="card table-card">
<div class="card-header d-block">
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 align-items-end">
<div class="col"><div class="field mb-0"><label for="searchInput">Search</label><input id="searchInput" class="form-control" type="search" placeholder="Invoice no., customer, mobile..." autocomplete="off"></div></div>
<div class="col"><div class="field mb-0"><label for="lineFilter">Line</label><select id="lineFilter" class="form-select" data-global-select data-placeholder="All Lines"><option value="">All Lines</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="customerFilter">Customer</label><select id="customerFilter" class="form-select" data-global-select data-placeholder="All Customers"><option value="">All Customers</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="employeeFilter">Employee (Created By)</label><select id="employeeFilter" class="form-select" data-global-select data-placeholder="All Employees"><option value="">All Employees</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="docTypeFilter">Document Type</label><select id="docTypeFilter" class="form-select" data-global-select data-placeholder="All Types"><option value="">All Types</option><option value="invoices">All Invoices</option><option value="1">Quotation</option><option value="2">Proforma</option><option value="3">Sales Bill</option><option value="4">Final Invoice</option><option value="5">Line Sale</option></select></div></div><div class="col"><div class="field mb-0"><label for="statusFilter">Status</label><select id="statusFilter" class="form-select" data-global-select data-placeholder="All Status"><option value="">All Status</option><option value="0">Draft</option><option value="1">Issued</option><option value="2">Posted</option><option value="3">Cancelled</option><option value="4">Converted</option></select></div></div>
<div class="col"><div class="field mb-0"><label for="dateFrom">From Date</label><input id="dateFrom" class="form-control" type="date"></div></div>
<div class="col"><div class="field mb-0"><label for="dateTo">To Date</label><input id="dateTo" class="form-control" type="date"></div></div>

</div></div>
<div class="table-scroll"><table id="salesTable" class="display data-table" style="width:100%"><thead><tr><th>Document No.</th><th>Date</th><th>Type</th><th>Customer</th><th>Line</th><th>Employee</th><th>Status</th><th>Amount (₹)</th><th>Payment Status</th><th>Balance (₹)</th><th>Pending Days</th><th>Actions</th></tr></thead></table></div>
</div>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main>
</div>
<script>
(function($){
'use strict';
const MODE='sales';
const ENDPOINT='api/sales.php';
const REFUND_MODE = MODE==='return';
const permissionAction=REFUND_MODE?'return_list_permissions':'list_permissions';
const listAction=REFUND_MODE?'return_list':'sales_list';
const tableId=REFUND_MODE?'#returnTable':'#salesTable';
const filters={line:$('#lineFilter'),customer:$('#customerFilter'),employee:$('#employeeFilter')};
const widgets={};
let permissions={};let allowedActions=[];let table=null;let customerPaymentAllowed=false;let ewayCreateAllowed=false;
let customers=[],selectedCustomer=null,customerRequest=0,customerTimer=null,searchTimer=null;
const docLabels={1:'Quotation',2:'Proforma',3:'Sales Bill',4:'Final Invoice',5:'Line Sale'};
const docStatuses={0:'Draft',1:'Issued',2:'Posted',3:'Cancelled',4:'Converted'};
const money=value=>'₹'+Number(value||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=value=>$('<div>').text(value==null?'':String(value)).html();
const icons=()=>{if(window.lucide)window.lucide.createIcons();};
function salesFpdfPrint(ref, anchor = null) {
    if (!ref) {
        alert('Save or issue the Sales document before printing.');
        return false;
    }
    if (!String(window.App?.getToken?.() || '')) {
        alert('Your login has expired. Please sign in again.');
        return false;
    }

    let menu = document.getElementById('salesPrintFormatMenu');
    if (!menu) {
        menu = document.createElement('div');
        menu.id = 'salesPrintFormatMenu';
        menu.setAttribute('role', 'menu');
        menu.setAttribute('aria-label', 'Sales print formats');
        menu.hidden = true;
        menu.style.cssText = 'position:fixed;display:none;z-index:2147483001;width:215px;max-width:calc(100vw - 16px);box-sizing:border-box;padding:5px;background:var(--ui-surface,#fff);color:var(--ui-text,#172033);border:1px solid var(--ui-border,#d6dce7);border-radius:9px;box-shadow:0 12px 28px rgba(15,23,42,.2);font:13px system-ui,Arial,sans-serif;';
        menu.innerHTML = `
            <div style="font-weight:700;font-size:12px;padding:8px 10px 7px;border-bottom:1px solid var(--ui-border,#e6e9ef);margin-bottom:4px;">Print Format</div>
            <button type="button" role="menuitem" data-paper="A4" data-orientation="L" style="display:block;width:100%;text-align:left;background:transparent;color:inherit;border:0;border-radius:5px;padding:9px 10px;cursor:pointer;">A4 · Landscape <span style="float:right;font-size:11px;opacity:.65;">Default</span></button>
            <button type="button" role="menuitem" data-paper="A4" data-orientation="P" style="display:block;width:100%;text-align:left;background:transparent;color:inherit;border:0;border-radius:5px;padding:9px 10px;cursor:pointer;">A4 · Portrait</button>
            <button type="button" role="menuitem" data-paper="A5" data-orientation="L" style="display:block;width:100%;text-align:left;background:transparent;color:inherit;border:0;border-radius:5px;padding:9px 10px;cursor:pointer;">A5 · Landscape</button>
            <button type="button" role="menuitem" data-paper="A5" data-orientation="P" style="display:block;width:100%;text-align:left;background:transparent;color:inherit;border:0;border-radius:5px;padding:9px 10px;cursor:pointer;">A5 · Portrait</button>
            <button type="button" role="menuitem" data-paper="T58" data-orientation="P" style="display:block;width:100%;text-align:left;background:transparent;color:inherit;border:0;border-radius:5px;padding:9px 10px;cursor:pointer;">58mm · Thermal (.NET)</button>
            <button type="button" role="menuitem" data-paper="T80" data-orientation="P" style="display:block;width:100%;text-align:left;background:transparent;color:inherit;border:0;border-radius:5px;padding:9px 10px;cursor:pointer;">80mm · Thermal (.NET)</button>`;
        document.body.appendChild(menu);

        const closeMenu = () => {
            menu.hidden = true;
            menu.style.display = 'none';
            if (menu._printAnchor) menu._printAnchor.setAttribute('aria-expanded', 'false');
            menu._printAnchor = null;
        };
        menu._closePrintMenu = closeMenu;
        menu.addEventListener('mouseover', event => {
            const button = event.target.closest('button[data-paper]');
            if (button) button.style.background = 'var(--ui-hover,#eef1f7)';
        });
        menu.addEventListener('mouseout', event => {
            const button = event.target.closest('button[data-paper]');
            if (button) button.style.background = 'transparent';
        });
        menu.addEventListener('click', event => {
            const choice = event.target.closest('button[data-paper][data-orientation]');
            if (!choice) return;
            const token = String(window.App?.getToken?.() || '');
            const selectedRef = menu.dataset.printRef || '';
            if (!token || !selectedRef) {
                closeMenu();
                alert('Your login has expired, or no saved Sales document was selected.');
                return;
            }
            // Submit directly to the FPDF endpoint. No HTML print preview or modal.
            // The token stays in the POST body and is never added to the URL.
            if(window.AutoLocalThermal.isThermal(choice.dataset.paper)){
                closeMenu();
                window.AutoLocalThermal.printSaved(selectedRef,choice.dataset.paper).then(result=>{
                    if(window.showToast)showToast('Thermal print sent to '+result.printer,{type:'success'});
                }).catch(error=>{if(window.showToast)showToast(error.message,{type:'error',duration:7});else alert(error.message);});
                return;
            }
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = 'sales-print.php';
            form.target = '_blank';
            form.rel = 'noopener';
            form.style.display = 'none';
            for (const [name, value] of Object.entries({
                ref: selectedRef, auth_token: token,
                paper_size: choice.dataset.paper,
                paper_orientation: choice.dataset.orientation
            })) {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = value;
                form.appendChild(input);
            }
            document.body.appendChild(form);
            try { form.submit(); }
            finally { form.remove(); closeMenu(); }
        });
        document.addEventListener('pointerdown', event => {
            if (!menu.hidden && !menu.contains(event.target) && !(menu._printAnchor && menu._printAnchor.contains(event.target))) closeMenu();
        }, true);
        document.addEventListener('keydown', event => {
            if (menu.hidden) return;
            if (event.key === 'Escape') { event.preventDefault(); const returnTo = menu._printAnchor; closeMenu(); returnTo?.focus(); }
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                const entries = Array.from(menu.querySelectorAll('button[data-paper]'));
                const at = entries.indexOf(document.activeElement);
                const next = (at + (event.key === 'ArrowDown' ? 1 : entries.length - 1)) % entries.length;
                event.preventDefault(); entries[next].focus();
            }
        });
        window.addEventListener('resize', closeMenu);
        window.addEventListener('scroll', closeMenu, true);
    }

    const wasOpen = !menu.hidden;
    const sameAnchor = menu._printAnchor === anchor;
    menu._closePrintMenu();
    if (wasOpen && sameAnchor) return true;
    menu.dataset.printRef = ref;
    menu._printAnchor = anchor || null;
    menu.hidden = false;
    menu.style.display = 'block';
    if (anchor) {
        anchor.setAttribute('aria-haspopup', 'menu');
        anchor.setAttribute('aria-expanded', 'true');
    }
    const rect = anchor?.getBoundingClientRect() || {left: 8, right: 223, top: 30, bottom: 60};
    const menuW = menu.offsetWidth;
    const menuH = menu.offsetHeight;
    menu.style.left = `${Math.max(8, Math.min(rect.right - menuW, window.innerWidth - menuW - 8))}px`;
    menu.style.top = `${window.innerHeight - rect.bottom >= menuH + 8 ? rect.bottom + 5 : Math.max(8, rect.top - menuH - 5)}px`;
    menu.querySelector('button[data-paper]')?.focus();
    return true;
}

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
 {data:'status',render:(v,t,r)=>{
   const label=esc(docStatuses[v]||'Unknown');
   const cls=({0:'primary',1:'warning',2:'success',3:'danger',4:'sales-list-converted'})[Number(v)]||'primary';
   const convertedBill=Number(v)===4&&Number(r.document_type)===3;
   const description=convertedBill?'Sales Bill → Final Invoice'+(r.converted_invoice_no?' · '+r.converted_invoice_no:''):'';
   if(t!=='display')return label+(description?' — '+esc(description):'');
   return '<span class="badge '+cls+' sales-list-status">'+label+'</span>'+(description?'<div class="sales-list-conversion-description">'+esc(description)+'</div>':'');
 }},
 {data:'grand_total',render:(v,t)=>t==='display'?'<span class="fw-semibold">'+money(v)+'</span>':Number(v||0).toFixed(2),className:'text-end'},
 {data:'payment_status',render:v=>{const map={UNPAID:['danger','Unpaid'],PART_PAID:['warning','Part Paid'],PAID:['success','Paid'],OVERPAID:['danger','Overpaid · Check'],NOT_APPLICABLE:['','—']};const b=map[v]||map.NOT_APPLICABLE;return '<span class="badge '+b[0]+'">'+b[1]+'</span>'; }},
 {data:'outstanding_amount',render:(v,t)=>t==='display'?money(v):Number(v||0).toFixed(2),className:'text-end'},
 {data:'pending_days',defaultContent:'',orderable:false,className:'text-end',render:(v,t)=>{
   if(v===null||v===undefined||v===''||!Number.isInteger(Number(v))||Number(v)<0)return t==='display'?'—':'';
   const n=Number(v);
   return t==='display'?'<span class="badge '+(n>0?'warning sales-list-status':'primary sales-list-status')+'" title="Calendar days since invoice date">'+n+' '+(n===1?'day':'days')+'</span>':n;
 }},
 {data:null,orderable:false,searchable:false,render:r=>{
   const active=![3,4].includes(Number(r.status));
   let actions='<div class="table-action-icons"><a class="table-icon-action view" href="sales-view.php?ref='+encodeURIComponent(r.ref)+'" title="View Sales"><i data-lucide="eye"></i></a>';
   if(permissions.print && Number(r.status)!==3)actions+='<button type="button" class="table-icon-action" data-sales-print-ref="'+esc(r.ref)+'" title="Choose A4/A5 and orientation" aria-label="Print saved Sales document"><i data-lucide="printer"></i></button>';
   if(active&&permissions.edit)actions+='<a class="table-icon-action edit" href="sales.php?ref='+encodeURIComponent(r.ref)+'" title="Edit & recalculate"><i data-lucide="pencil"></i></a>';
   if(active&&permissions.delete)actions+='<button type="button" class="table-icon-action danger" data-cancel-ref="'+esc(r.ref)+'" title="Cancel sale and reverse stock"><i data-lucide="trash-2"></i></button>';
   if(ewayCreateAllowed&&Number(r.status)===2&&[4,5].includes(Number(r.document_type)))actions+='<a class="table-icon-action" href="eway-bill-form.php?invoice_ref='+encodeURIComponent(r.ref)+'" title="Record/View E-Way Bill"><i data-lucide="truck"></i></a>';
   if(permissions.return&&Number(r.status)===2&&[4,5].includes(Number(r.document_type)))actions+='<a class="table-icon-action" href="sales-return.php?invoice_ref='+encodeURIComponent(r.ref)+'" title="Create Return"><i data-lucide="undo-2"></i></a>';
   // Payment shortcut is not shown unless the current role can Make Customer Payments.
   // Cancelled, converted, fully paid, and non-posted documents are not payable.
   if(customerPaymentAllowed&&Number(r.status)===2&&[4,5].includes(Number(r.document_type))
      &&Number(r.outstanding_amount)>0.005&&r.customer_ref&&r.payment_status!=='OVERPAID'){
     actions+='<a class="table-icon-action success" href="customer-payment-form.php?customer_ref='+encodeURIComponent(r.customer_ref)
       +'&amp;invoice_ref='+encodeURIComponent(r.ref)+'" title="Receive Payment for This Invoice"><i data-lucide="wallet-cards"></i></a>';
   }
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

 $(tableId).on('click','[data-sales-print-ref]',function(){
   if (!permissions.print) return;
   salesFpdfPrint(this.dataset.salesPrintRef, this);
 });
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
  // Load payment creation permission independently from Sales permissions.
  // The Customer Payment API enforces Action 30 again on POST.
  try{
    const payResp=await App.api('api/customer-payments.php?options=1');
    customerPaymentAllowed=(payResp.data?.allowed_actions||[]).map(Number).includes(30);
  }catch(e){customerPaymentAllowed=false;}
  try{const ewayResp=await App.api('api/eway-bills.php?action=capabilities');ewayCreateAllowed=Boolean(ewayResp.data?.permissions?.create);}catch(e){ewayCreateAllowed=false;}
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
