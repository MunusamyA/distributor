<?php
require_once __DIR__.'/include/web-config.php';
$pageTitle='Manual E-Way Bill';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="<?= web_h(app_theme_color()) ?>"><title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title><link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?><script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css"><script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script></head>
<body><div class="app-shell"><?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?><section class="page-content">
<script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script><script src="assets/js/global-select.js"></script>
<div class="page-head"><div><h1 id="pageTitle">Manual E-Way Bill Entry</h1><p>Record the official government E-Way Bill number against a posted Sales invoice. This form does not connect to GSTN.</p></div><a href="eway-bill-list.php" class="btn btn-outline-secondary"><i data-lucide="arrow-left"></i> E-Way Bill List</a></div>
<div id="notice" class="alert alert-danger mb-3" hidden></div>
<form id="ewayForm" class="card form-card" novalidate>
<div class="card-header"><div><h2>Invoice &amp; E-Way Bill Details</h2><p>Invoice amounts are read-only and come from saved Sales data.</p></div></div>
<div class="card-body">
<div class="row g-3 mb-3"><div class="col-12 col-lg-6 field"><label for="invoiceSearch" class="form-label">Search Posted Invoice</label><input id="invoiceSearch" class="form-control mb-2" type="search" placeholder="Search invoice number or customer" autocomplete="off"><label for="invoiceSelect" class="form-label required">Posted Sales Invoice</label><select id="invoiceSelect" class="form-select" required><option value="">Select posted invoice</option></select></div>
<div class="col-12 col-lg-6"><div id="invoiceFacts" class="border rounded p-3 h-100 text-secondary">Choose an invoice to see its customer, date, amount and HSN details.</div></div></div>
<div class="row g-3">
<div class="col-12 col-md-4 field"><label class="form-label required" for="eway_bill_no">Official E-Way Bill No.</label><input id="eway_bill_no" class="form-control" maxlength="12" inputmode="numeric" pattern="[0-9]{12}" required placeholder="12 digits issued on government portal"></div>
<div class="col-12 col-md-4 field"><label class="form-label required" for="generated_at">Generation Date &amp; Time</label><input id="generated_at" class="form-control" type="datetime-local" required></div>
<div class="col-12 col-md-4 field"><label class="form-label required" for="valid_until">Valid Until</label><input id="valid_until" class="form-control" type="datetime-local" required></div>
<div class="col-12 col-md-4 field"><label class="form-label required" for="transport_mode">Transport Mode</label><select id="transport_mode" class="form-select" required><option value="1">Road</option><option value="2">Rail</option><option value="3">Air</option><option value="4">Ship</option></select></div>
<div class="col-12 col-md-4 field"><label class="form-label" for="transporter_name">Transporter Name</label><input id="transporter_name" class="form-control" maxlength="160"></div>
<div class="col-12 col-md-4 field"><label class="form-label" for="transporter_id">Transporter ID / GSTIN</label><input id="transporter_id" class="form-control" maxlength="20" autocomplete="off"></div>
<div class="col-12 col-md-4 field"><label class="form-label" for="vehicle_no">Vehicle Number (Road)</label><input id="vehicle_no" class="form-control" maxlength="20" placeholder="TN29AB1234"></div>
<div class="col-12 col-md-4 field"><label class="form-label" for="vehicle_type">Vehicle Type</label><select id="vehicle_type" class="form-select"><option value="1">Regular</option><option value="2">Over Dimensional Cargo</option></select></div>
<div class="col-12 col-md-4 field"><label class="form-label required" for="distance_km">Distance (km)</label><input id="distance_km" class="form-control" type="number" step="1" min="1" max="99999" required></div>
<div class="col-12 col-md-6 field"><label class="form-label" for="transport_doc_no">Transport Document No. (Rail/Air/Ship)</label><input id="transport_doc_no" class="form-control" maxlength="60"></div>
<div class="col-12 col-md-6 field"><label class="form-label" for="transport_doc_date">Transport Document Date</label><input id="transport_doc_date" class="form-control" type="date"></div>
</div>
<div class="card-section-title mt-3"><div><strong>Dispatch From</strong><small>Verify the actual dispatch location; invoice information is only a suggestion.</small></div></div>
<div class="row g-3"><div class="col-12 field"><label class="form-label required" for="dispatch_from">Dispatch Address</label><textarea id="dispatch_from" class="form-control" rows="2" maxlength="500" required></textarea></div><div class="col-12 col-sm-6 field"><label class="form-label required" for="dispatch_state_code">GST State Code</label><input id="dispatch_state_code" class="form-control" maxlength="2" inputmode="numeric" required placeholder="33"></div><div class="col-12 col-sm-6 field"><label class="form-label required" for="dispatch_pincode">PIN Code</label><input id="dispatch_pincode" class="form-control" maxlength="6" inputmode="numeric" required></div></div>
<div class="card-section-title mt-3"><div><strong>Ship To</strong><small>Confirm the actual delivery destination, not just the customer's registered address.</small></div></div>
<div class="row g-3"><div class="col-12 field"><label class="form-label required" for="ship_to">Delivery Address</label><textarea id="ship_to" class="form-control" rows="2" maxlength="500" required></textarea></div><div class="col-12 col-sm-6 field"><label class="form-label required" for="ship_state_code">GST State Code</label><input id="ship_state_code" class="form-control" maxlength="2" inputmode="numeric" required placeholder="33"></div><div class="col-12 col-sm-6 field"><label class="form-label required" for="ship_pincode">PIN Code</label><input id="ship_pincode" class="form-control" maxlength="6" inputmode="numeric" required></div></div>
<div class="field mt-3"><label class="form-label" for="notes">Internal Notes (optional)</label><textarea id="notes" class="form-control" rows="2" maxlength="1000"></textarea></div>
<div class="alert alert-warning mt-3 mb-0">This saves an ERP record only. Generate and validate the official number on the government E-Way Bill portal. Marking a record cancelled here does not cancel it on the portal.</div>
</div><div class="card-footer d-flex justify-content-end gap-2"><a href="eway-bill-list.php" class="btn btn-outline-secondary">Cancel</a><button class="btn btn-primary" type="submit" id="saveButton"><i data-lucide="save"></i> Save E-Way Bill</button></div></form>
</section><?php require __DIR__.'/include/footer.php'; ?></main></div>
<script>
(()=>{'use strict';
const $=id=>document.getElementById(id), qs=new URLSearchParams(location.search), editRef=qs.get('ref')||'', initialInvoice=qs.get('invoice_ref')||'';
const fields=['eway_bill_no','generated_at','valid_until','transport_mode','transporter_name','transporter_id','vehicle_no','vehicle_type','transport_doc_no','transport_doc_date','distance_km','dispatch_from','dispatch_state_code','dispatch_pincode','ship_to','ship_state_code','ship_pincode','notes'];
let invoiceRef='', loadedInvoice=null, existing=false;
const esc=s=>String(s??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
function err(e){$('notice').textContent=e?.message||String(e);$('notice').hidden=false;window.App?.showError?.(e,'Unable to process E-Way Bill.');}
function fillInvoice(v,items){loadedInvoice=v;$('invoiceFacts').innerHTML='<strong>'+esc(v.document_no)+'</strong> · '+esc(v.document_date)+'<div>'+esc(v.customer_name)+'</div><div class="fw-bold">'+money(v.grand_total)+'</div><div class="small text-secondary">'+(items||[]).map(i=>esc(i.product_name)+' (HSN '+esc(i.hsn_code||'-')+')').join(' · ')+'</div>';}
async function loadInvoice(ref,prefill=true){
 const r=await App.api('api/eway-bills.php?action=invoice&ref='+encodeURIComponent(ref)), d=r.data||{};
 if(d.existing_ref&&!editRef){location.href='eway-bill-view.php?ref='+encodeURIComponent(d.existing_ref);return;}
 invoiceRef=ref;fillInvoice(d.invoice||{},d.items||[]);
 if(prefill){const x=d.invoice||{};const defaults={dispatch_from:x.dispatch_from_default||x.branch_name||'',dispatch_state_code:x.branch_state_code||x.current_branch_state||'',dispatch_pincode:x.dispatch_pin_default||'',ship_to:x.customer_address||'',ship_state_code:x.customer_state_code||'',ship_pincode:x.customer_pincode||''};Object.entries(defaults).forEach(([k,v])=>{$(k).value=String(v||'');});}
}
async function init(){
 const perm=(await App.api('api/eway-bills.php?action=capabilities')).data?.permissions||{};
 if(editRef&&!perm.edit||!editRef&&!perm.create)throw Error('Your role does not allow this operation.');
 if(editRef){
  const d=(await App.api('api/eway-bills.php?action=show&ref='+encodeURIComponent(editRef))).data||{},rec=d.record;
  if(!rec)throw Error('E-Way Bill not found.');if(Number(rec.status)!==1)throw Error('Cancelled E-Way Bills cannot be edited.');
  existing=true;invoiceRef=rec.invoice_ref;$('invoiceSelect').innerHTML='<option value="'+esc(invoiceRef)+'">'+esc(rec.document_no)+'</option>';$('invoiceSelect').disabled=true;
  fillInvoice(rec,d.items||[]);fields.forEach(k=>{let v=rec[k];if(['generated_at','valid_until'].includes(k)&&v)v=String(v).replace(' ','T').substring(0,16);$(k).value=v??'';});$('pageTitle').textContent='Edit Manual E-Way Bill';
 }else{
  const rows=(await App.api('api/eway-bills.php?action=invoice_options')).data?.invoices||[];
  rows.forEach(v=>$('invoiceSelect').add(new Option(v.document_no+' · '+v.customer_name+' · '+money(v.grand_total),v.ref)));
  if(initialInvoice){
   if(!rows.some(x=>x.ref===initialInvoice)){$('invoiceSelect').add(new Option('Selected invoice',initialInvoice));}
   $('invoiceSelect').value=initialInvoice;await loadInvoice(initialInvoice);
  }
  $('invoiceSelect').addEventListener('change',()=>{$('notice').hidden=true;if($('invoiceSelect').value)loadInvoice($('invoiceSelect').value).catch(err);else invoiceRef='';});
  let searchTimer;
  $('invoiceSearch').addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(async()=>{
   try{const q=$('invoiceSearch').value.trim();const found=(await App.api('api/eway-bills.php?action=invoice_options&q='+encodeURIComponent(q))).data?.invoices||[];
    const chosen=$('invoiceSelect').value, originalText=$('invoiceSelect').selectedOptions[0]?.textContent||'Selected invoice';
    $('invoiceSelect').replaceChildren(new Option('Select posted invoice',''));
    found.forEach(v=>$('invoiceSelect').add(new Option(v.document_no+' · '+v.customer_name+' · '+money(v.grand_total),v.ref)));
    if(chosen&&!found.some(v=>v.ref===chosen))$('invoiceSelect').add(new Option(originalText,chosen));
    $('invoiceSelect').value=chosen;
   }catch(e){err(e);}
  },250);});

 }
 window.lucide?.createIcons();
}
$('ewayForm').addEventListener('submit',async e=>{e.preventDefault();$('notice').hidden=true;if(!invoiceRef)return err(new Error('Select a posted invoice.'));
 const required=['eway_bill_no','generated_at','valid_until','distance_km','dispatch_from','dispatch_state_code','dispatch_pincode','ship_to','ship_state_code','ship_pincode'];
 for(const key of required){if(!String($(key).value||'').trim()){$(key).focus();const label=$(key).closest('.field')?.querySelector('label')?.textContent?.trim()||key;return err(new Error('Please complete: '+label));}}
 if(!/^\d{12}$/.test($('eway_bill_no').value.trim())){$('eway_bill_no').focus();return err(new Error('Enter the official 12-digit E-Way Bill number.'));}
 const body={action:'save',ref:editRef||'',invoice_ref:invoiceRef};fields.forEach(k=>body[k]=$(k).value.trim());
 $('saveButton').disabled=true;try{const r=await App.api('api/eway-bills.php',{method:'POST',body});location.href='eway-bill-view.php?ref='+encodeURIComponent(r.data.ref);}catch(e){err(e);}finally{$('saveButton').disabled=false;}
});
init().catch(err);
})();
</script></body></html>
