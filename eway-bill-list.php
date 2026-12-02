<?php
require_once __DIR__.'/include/web-config.php';$pageTitle='E-Way Bills';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="<?= web_h(app_theme_color()) ?>"><title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
<link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?><script src="assets/js/runtime.js"></script>
<link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"><link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css"><link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script><script src="https://code.jquery.com/jquery-3.7.1.min.js"></script><script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script><script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script><script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script><script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script><script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script><script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script><script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>
</head><body><div class="app-shell"><?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?><section class="page-content"><script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script><script src="assets/js/datatable.js"></script>
<div class="page-head"><div><h1>E-Way Bills</h1><p>Manual entries linked to posted invoices. Official numbers are created on the government portal.</p></div><a href="eway-bill-form.php" class="btn btn-primary" id="addButton" hidden><i data-lucide="plus"></i> Add E-Way Bill</a></div>
<div class="card table-card"><div class="card-header"><div class="row row-cols-1 row-cols-md-2 g-3 w-100"><div class="col"><div class="field mb-0"><label for="search" class="form-label">Search</label><input id="search" type="search" class="form-control" placeholder="E-Way No., Invoice, Customer, Vehicle..."></div></div><div class="col"><div class="field mb-0"><label for="status" class="form-label">Status</label><select id="status" class="form-select"><option value="">All Status</option><option value="1">Active / Expired</option><option value="2">Cancelled</option></select></div></div></div></div>
<div class="table-scroll"><table id="ewayTable" class="display data-table" style="width:100%"><thead><tr><th>E-Way Bill No.</th><th>Invoice</th><th>Customer</th><th>Generated</th><th>Valid Until</th><th>Vehicle</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead></table></div></div>
<div id="notice" class="alert alert-danger mt-3" hidden></div>
</section><?php require __DIR__.'/include/footer.php'; ?></main></div>
<?php require __DIR__.'/include/eway-print-menu.php'; ?>
<script>
(function($){'use strict';
const esc=x=>$('<div>').text(x==null?'':String(x)).html(),money=x=>'₹'+Number(x||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
let rights={},timer;
const table=AppDataTable.init('#ewayTable',{serverSide:true,processing:true,searching:true,appSearch:false,pageLength:10,order:[],scrollX:false,autoWidth:false,
 buttons:[{extend:'copyHtml5',text:'Copy',action:AppDataTable.serverSideExportAction},{extend:'csvHtml5',text:'CSV',action:AppDataTable.serverSideExportAction},{extend:'excelHtml5',text:'Excel',action:AppDataTable.serverSideExportAction},{extend:'pdfHtml5',text:'PDF',orientation:'landscape',action:AppDataTable.serverSideExportAction},{extend:'print',text:'Print',action:AppDataTable.serverSideExportAction}],
 ajax:function(req,callback){const q=new URLSearchParams({action:'list',datatable:'1',draw:String(req.draw),start:String(req.start),length:String(req.length),'search[value]':req.search.value||'',status:$('#status').val()||''});
 App.api('api/eway-bills.php?'+q).then(r=>{const d=r.data||{};rights=d.permissions||{};$('#addButton').prop('hidden',!rights.create);AppDataTable.applyExportPermissions(table,d.allowed_actions||[]);callback(d.datatable||{draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});window.lucide?.createIcons();})
 .catch(e=>{$('#notice').prop('hidden',false).text(e.message||'Unable to load E-Way Bills.');callback({draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});});},
 columns:[
 {data:'eway_bill_no',render:(v,t)=>t==='display'?'<strong>'+esc(v)+'</strong>':v},
 {data:'document_no',render:esc},{data:'customer_name',render:esc},{data:'generated_at',render:esc},{data:'valid_until',render:esc},
 {data:'vehicle_no',render:v=>esc(v||'-')},{data:'grand_total',render:money,className:'text-end'},
 {data:'display_status',render:v=>'<span class="badge '+(v==='Cancelled'?'danger':v==='Expired'?'warning':'success')+'">'+esc(v)+'</span>'},
 {data:null,orderable:false,searchable:false,render:r=>{let a='<div class="table-action-icons"><a class="table-icon-action" href="eway-bill-view.php?ref='+encodeURIComponent(r.ref)+'" title="View"><i data-lucide="eye"></i></a>';
 if(rights.edit&&Number(r.status)===1)a+='<a class="table-icon-action" href="eway-bill-form.php?ref='+encodeURIComponent(r.ref)+'" title="Edit"><i data-lucide="pencil"></i></a>';
 if(rights.print)a+='<button type="button" class="table-icon-action" data-eway-print="'+esc(r.ref)+'" title="Print E-Way Bill"><i data-lucide="printer"></i></button>';
 if(rights.cancel&&Number(r.status)===1)a+='<button type="button" class="table-icon-action danger" data-eway-cancel="'+esc(r.ref)+'" title="Mark Cancelled"><i data-lucide="x-circle"></i></button>';
 return a+'</div>';}}],drawCallback:function(){window.lucide?.createIcons();}});
$('#search').on('input',function(){clearTimeout(timer);timer=setTimeout(()=>table.search(this.value.trim()).draw(),300);});$('#status').on('change',()=>table.ajax.reload());
$('#ewayTable').on('click','[data-eway-print]',function(){window.ewayPrintMenu(this.dataset.ewayPrint,this);});
$('#ewayTable').on('click','[data-eway-cancel]',async function(){const reason=prompt('Enter cancellation reason. This changes ERP status only; cancel on government portal separately.');if(reason===null)return;if(!reason.trim()){alert('Cancellation reason is mandatory.');return;}
 try{await App.api('api/eway-bills.php',{method:'POST',body:{action:'cancel',ref:this.dataset.ewayCancel,cancel_reason:reason}});table.ajax.reload(null,false);}catch(e){App.showError(e,'Cancellation failed.');}});
})(jQuery);
</script></body></html>
