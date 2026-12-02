<?php
require_once __DIR__.'/include/web-config.php';$pageTitle='E-Way Bill Details';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="<?= web_h(app_theme_color()) ?>"><title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title><link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?><script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css"><script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script></head><body><div class="app-shell"><?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?><section class="page-content"><script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<div class="page-head"><div><h1>E-Way Bill Details</h1><p>Local manual record against a posted Sales invoice. Not a government-verified copy.</p></div><div class="d-flex gap-2 flex-wrap"><a href="eway-bill-list.php" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> List</a><a id="editLink" class="btn btn-primary" hidden><i data-lucide="pencil"></i> Edit</a><button id="printButton" data-eway-print class="btn btn-outline-secondary" hidden><i data-lucide="printer"></i> Print <i data-lucide="chevron-down"></i></button><button id="cancelButton" class="btn btn-outline-danger" hidden>Mark Cancelled</button></div></div>
<div class="alert alert-info mb-3">Official E-Way Bills must be generated, cancelled and checked separately on the government portal. This is the ERP's recorded information.</div>
<div id="notice" class="alert alert-danger" hidden></div><div class="card mb-3"><div class="card-header"><h2 id="documentNo">Loading...</h2><span id="statusBadge"></span></div><div class="card-body"><div class="row g-3" id="details"></div></div></div>
<div class="card"><div class="card-header"><h2>Products from Linked Invoice</h2></div><div class="table-scroll"><table class="data-table" style="width:100%"><thead><tr><th>Product</th><th>HSN</th><th>Primary Qty</th><th>Secondary Qty</th><th>GST %</th><th>Taxable</th><th>Tax</th></tr></thead><tbody id="items"></tbody></table></div></div>
</section><?php require __DIR__.'/include/footer.php'; ?></main></div>
<?php require __DIR__.'/include/eway-print-menu.php'; ?>
<script>
(()=>{'use strict';const ref=new URLSearchParams(location.search).get('ref')||'',$=id=>document.getElementById(id);
const esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=x=>'₹'+Number(x||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const cell=(k,v)=>'<div class="col-12 col-md-6 col-xl-3"><div class="kpi-label">'+esc(k)+'</div><div class="fw-semibold text-break">'+esc(v==null||v===''?'-':v)+'</div></div>';
const modes=['','Road','Rail','Air','Ship'];let record=null;
async function load(){if(!ref)throw Error('E-Way Bill reference is missing.');const res=await App.api('api/eway-bills.php?action=show&ref='+encodeURIComponent(ref));const d=res.data||{},r=d.record||{},p=d.permissions||{};record=r;
$('documentNo').textContent='E-Way Bill '+(r.eway_bill_no||'');$('statusBadge').innerHTML='<span class="badge '+(r.display_status==='Cancelled'?'danger':r.display_status==='Expired'?'warning':'success')+'">'+esc(r.display_status)+'</span>';
const details=[['Linked Invoice',r.document_no],['Invoice Date',r.document_date],['Customer',r.customer_name],['GSTIN',r.customer_gstin||'Unregistered'],['Invoice Amount',money(r.grand_total)],['Generated At',r.generated_at],['Valid Until',r.valid_until],['Transport Mode',modes[Number(r.transport_mode)]||''],['Transporter Name',r.transporter_name],['Transporter ID',r.transporter_id],['Vehicle No.',r.vehicle_no],['Vehicle Type',Number(r.vehicle_type)===2?'Over Dimensional Cargo':'Regular'],['Distance',r.distance_km+' km'],['Transport Document No.',r.transport_doc_no],['Transport Document Date',r.transport_doc_date],['Dispatch From',r.dispatch_from],['Dispatch State',r.dispatch_state_code],['Dispatch PIN',r.dispatch_pincode],['Ship To',r.ship_to],['Ship State',r.ship_state_code],['Ship PIN',r.ship_pincode],['Recorded By',r.created_by_name],['Updated By',r.updated_by_name],['Notes',r.notes]];
if(r.cancel_reason)details.push(['Cancellation Reason',r.cancel_reason],['Cancelled At',r.cancelled_at]);
$('details').innerHTML=details.map(x=>cell(x[0],x[1])).join('');
$('items').innerHTML=(d.items||[]).map(i=>'<tr><td>'+esc(i.product_name)+'</td><td>'+esc(i.hsn_code||'-')+'</td><td>'+esc(i.primary_qty)+'</td><td>'+esc(i.secondary_qty)+'</td><td>'+esc(i.gst_rate)+'</td><td>'+money(i.taxable_amount)+'</td><td>'+money(Number(i.cgst_amount||0)+Number(i.sgst_amount||0)+Number(i.igst_amount||0))+'</td></tr>').join('');
$('editLink').hidden=!p.edit||Number(r.status)!==1;$('editLink').href='eway-bill-form.php?ref='+encodeURIComponent(ref);
$('printButton').hidden=!p.print;$('cancelButton').hidden=!p.cancel||Number(r.status)!==1;window.lucide?.createIcons();}
$('printButton').addEventListener('click',e=>window.ewayPrintMenu(ref,e.currentTarget));
$('cancelButton').addEventListener('click',async()=>{const reason=prompt('Enter cancellation reason (ERP status only, not government portal).');if(reason===null)return;if(!reason.trim()){alert('Cancellation reason required.');return;}try{await App.api('api/eway-bills.php',{method:'POST',body:{action:'cancel',ref,cancel_reason:reason}});location.reload();}catch(e){App.showError(e,'Unable to cancel.');}});
load().catch(e=>{$('notice').hidden=false;$('notice').textContent=e.message||'Unable to load E-Way Bill.';});
})();
</script></body></html>
