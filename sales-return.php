<?php
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Sales Return';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="<?= web_h(app_theme_color()) ?>">
    <title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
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
            <script src="assets/js/global-select.js"></script>
            <script src="assets/js/validation.js"></script>

            <div id="message" class="alert alert-info mb-3" hidden role="status" aria-live="polite"></div>
            <div id="workspace" hidden>
                <div class="card mb-3">
                    <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">
                        <div>
                            <h2>Sales Return</h2>
                            <div class="small text-secondary mt-1">Search a posted Sales Invoice directly, then return its originally sold products.</div>
                        </div>
                        <div class="d-flex gap-2 flex-wrap"><a href="sales-return-list.php" class="btn btn-outline-primary btn-sm"><i data-lucide="list"></i> Return List</a><a href="sales.php" class="btn btn-outline-secondary btn-sm"><i data-lucide="arrow-left"></i> Sales Billing</a></div>
                    </div>

                    <form id="salesReturnForm" novalidate>
                    <div class="card-body border-bottom">
                        <div class="fw-semibold mb-3">Original Sales Invoice</div>
                            <div class="row g-3 align-items-end">
                                <div class="col-12 col-md-6 col-xl-3"><div class="field mb-0">
                                    <label for="lineSelect">Line</label>
                                    <select id="lineSelect" class="form-select" data-global-select data-placeholder="All Lines"><option value="">All Lines</option></select>
                                    <small class="text-secondary">Select Line to filter Customers.</small>
                                </div></div>
                                <div class="col-12 col-md-6 col-xl-3"><div class="field mb-0">
                                    <label for="customerSelect">Customer</label>
                                    <select id="customerSelect" class="form-select" data-global-select data-placeholder="Search Customer"><option value="">All Customers</option></select>
                                    <small class="text-secondary">Selecting Customer fills its Line.</small>
                                </div></div>
                                <div class="col-12 col-md-8 col-xl-4"><div class="field mb-0">
                                    <label for="invoiceSelect" class="required">Posted Invoice</label>
                                    <select name="invoice_ref" id="invoiceSelect" class="form-select" data-global-select data-placeholder="Search invoice / customer / mobile" required><option value="">Search Posted Invoice</option></select>
                                    <small class="text-secondary">Posted Final Invoice or Line Sale only.</small>
                                </div></div>
                                <div class="col-12 col-md-4 col-xl-2"><div class="field mb-0">
                                    <label for="returnDate" class="required">Return Date</label>
                                    <input type="date" name="return_date" id="returnDate" class="form-control" value="<?= web_h(date('Y-m-d')) ?>" required>
                                </div></div>
                                <div class="col-12 col-md-4"><div class="field mb-0">
                                    <label for="returnNo">Return No.</label><input id="returnNo" class="form-control" value="Auto on Save" readonly>
                                </div></div>
                                <input type="hidden" id="customerDisplay">
                            </div>
                        <div id="invoiceSummary" class="row g-3 mt-2" hidden></div>
                    </div>

                    <div id="itemsSection" class="border-bottom" hidden>
                        <div class="card-body d-flex justify-content-between align-items-center gap-2 flex-wrap">
                            <div class="fw-semibold">Return Items</div>
                            <span class="small text-secondary">The original invoice's saved ON/OFF quantity mode, discounts and GST are used.</span>
                        </div>
                        <div class="table-scroll">
                            <table class="data-table table align-middle mb-0">
                                <thead><tr>
                                    <th id="returnProductHeading">Product / Original Batch</th>
                                    <th>Sold / Returned / Available</th>
                                    <th>Return Qty</th>
                                    <th>Reason</th>
                                    <th>Stock</th>
                                    <th class="text-end">Return Amount</th>
                                </tr></thead>
                                <tbody id="returnRows"></tbody>
                            </table>
                        </div>
                        <div class="card-body border-top">
                            <div class="small text-secondary mb-2">GST and discounts follow the posted invoice. Restock is allowed only to an original issued batch; already returned quantities cannot be returned again.</div>
                            <div class="row g-4 mt-2">
                                <div class="col-12 col-xl-8">
                                    <div class="fw-semibold mb-2">Refund / Store Credit</div>
                                    <div class="small text-secondary mb-3">Return value first settles this original invoice's unpaid balance. Only the excess can be refunded now or carried forward as Customer Credit.</div>
                                    <div id="paymentArea">
                                        <div id="refundPermissionNote" class="small text-secondary mb-2" hidden>Refund permission is required to record money-out transactions.</div>
                                        <div class="d-flex flex-wrap gap-2 mb-3" id="paymentModes">
                                            <button type="button" class="btn btn-outline-success js-add-refund" data-mode="1"><i data-lucide="banknote"></i> Cash</button>
                                            <button type="button" class="btn btn-outline-primary js-add-refund" data-mode="2"><i data-lucide="smartphone"></i> UPI</button>
                                            <button type="button" class="btn btn-outline-info js-add-refund" data-mode="3"><i data-lucide="landmark"></i> Bank</button>
                                            <button type="button" class="btn btn-outline-warning js-add-refund" data-mode="4"><i data-lucide="receipt-text"></i> Cheque</button>
                                        </div>
                                        <div class="table-scroll mb-2"><table class="data-table table align-middle mb-0"><thead><tr><th>Mode</th><th>Account</th><th>Amount</th><th>Reference / Cheque</th><th>Action</th></tr></thead><tbody id="refundRows"><tr><td colspan="5" class="text-center text-secondary py-3">No Refund entered yet.</td></tr></tbody></table></div>
                                    </div>
                                </div>
                                <div class="col-12 col-xl-4"><div class="border rounded p-3 h-100">
                                    <div class="fw-semibold mb-3">Return / Payment Summary</div>
                                    <div class="d-flex justify-content-between gap-3 mb-2"><span>Taxable Value</span><strong id="previewTaxable">₹0.00</strong></div>
                                    <div class="d-flex justify-content-between gap-3 mb-2"><span>GST Reversal</span><strong id="previewGst">₹0.00</strong></div>
                                    <div class="d-flex justify-content-between gap-3 border-top pt-2 mb-3"><span class="fw-semibold">Return Total</span><strong id="returnTotal" class="fs-5">₹0.00</strong></div>
                                    <input id="invoiceAdjustment" name="invoice_adjustment" type="hidden" value="0.00">
                                    <div class="d-flex justify-content-between gap-3 mb-2" id="legacyInvoiceAdjustment"><span>Original Invoice Adjustment</span><strong id="previewInvoiceAdjust">₹0.00</strong></div>
                                    <div class="d-flex justify-content-between gap-3 mb-2"><span>Original Invoice Outstanding After Return</span><strong id="previewDueAfter">₹0.00</strong></div>
                                    <div class="d-flex justify-content-between gap-3 mb-2"><span>Return Value for Refund / Credit</span><strong id="previewAvailable">₹0.00</strong></div>
                                    <div class="d-flex justify-content-between gap-3 mb-2"><span>Refund Paid Now</span><strong id="previewRefund">₹0.00</strong></div>
                                    <div class="d-flex justify-content-between gap-3 mb-2"><span>Customer Credit</span><strong id="previewCredit">₹0.00</strong></div>
                                    <div class="d-flex justify-content-between gap-3 border-top pt-2"><span class="fw-semibold">Remaining Credit</span><strong id="previewPending" aria-live="polite">₹0.00</strong></div>
                                    <div id="creditAutoNote" class="small text-secondary mt-2" role="status" aria-live="polite">Return credit is first applied against the original invoice. Only the excess can be refunded or carried forward.</div>
                                    <div id="refundPreviewError" class="alert alert-danger mt-3 mb-0 small" role="alert" aria-live="polite" hidden></div>
                                    <div id="refundInvoiceNote" class="alert alert-info mt-3 mb-0 small" role="status" hidden></div>
                                    <div id="gstSnapshotWarning" class="alert alert-warning mt-3 mb-0 small" role="alert" hidden></div>
                                </div></div>
                            </div>
                            <div class="d-flex justify-content-end align-items-center mt-3">
                                <button type="button" id="saveReturn" class="btn btn-primary"><i data-lucide="save"></i> Save Sales Return</button>
                            </div>
                        </div>
                    </div>

                    </form>
                    <div id="detailsSection" class="border-bottom" hidden>
                        <div class="card-body d-flex justify-content-between align-items-center gap-2 flex-wrap">
                            <div class="fw-semibold" id="detailsTitle">Saved Return / Refund</div>
                            <span class="small text-secondary" id="detailsInvoice"></span>
                        </div>
                        <div class="table-scroll">
                            <table class="data-table table align-middle mb-0">
                                <thead><tr>
                                    <th>Product</th><th>Return Qty</th><th>Reason</th>
                                    <th class="text-end">Return Amount</th><th class="text-end">Refund Available</th><th>Action</th>
                                </tr></thead>
                                <tbody id="detailRows"></tbody>
                            </table>
                        </div>
                        <div class="card-body border-top">
                            <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                                <span class="small text-secondary">Refunds after posting consume the customer's oldest available returned-item credit first. To refund a newer return, clear older return credits first. Other customer credits are unaffected.</span>
                                <div class="fw-semibold">Saved Return: <output id="detailTotal">₹0.00</output></div>
                            </div>
                        </div>
                        <div id="refundPanel" class="card-body border-top" hidden>
                            <div class="fw-semibold mb-3" id="refundHeading">Pay Refund</div>
                            <div class="row g-3">
                                <div class="col-12 col-md-6 col-xl-4"><div class="field mb-0"><label for="refundDate">Refund Date</label><input type="date" id="refundDate" class="form-control" value="<?= web_h(date('Y-m-d')) ?>"></div></div>
                                <div class="col-12 col-md-6 col-xl-4"><div class="field mb-0"><label for="refundMode">Refund Mode</label><select id="refundMode" class="form-select"><option value="1">Cash</option><option value="2">UPI</option><option value="3">Bank</option><option value="4">Cheque</option></select></div></div>
                                <div class="col-12 col-md-6 col-xl-4"><div class="field mb-0"><label for="refundAccount">Refund Account</label><select id="refundAccount" class="form-select"><option value="">Select Account</option></select></div></div>
                                <div class="col-12 col-md-6 col-xl-4"><div class="field mb-0"><label for="refundAmount">Amount (₹)</label><input type="text" inputmode="decimal" id="refundAmount" class="form-control" data-regex="^[0-9]+(?:\.[0-9]{1,2})?$" data-regex-message="Enter a positive amount with up to 2 decimal places."></div></div>
                                <div class="col-12 col-md-6 col-xl-4"><div class="field mb-0"><label for="refundReference">Reference / Cheque No.</label><input id="refundReference" class="form-control" placeholder="Required for non-cash refunds"></div></div>
                                <div class="col-12 col-md-6 col-xl-4" id="chequeWrap" hidden><div class="field mb-0"><label for="chequeDate">Cheque Date</label><input type="date" id="chequeDate" class="form-control"></div></div>
                            </div>
                            <div class="d-flex justify-content-end gap-2 flex-wrap mt-3">
                                <button type="button" id="cancelRefund" class="btn btn-outline-secondary">Cancel</button>
                                <button type="button" id="payRefund" class="btn btn-primary"><i data-lucide="check-circle"></i> Record Refund Payment</button>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script>
(()=>{'use strict';
const $=id=>document.getElementById(id);
const editRef=new URLSearchParams(window.location.search).get('ref')||'';
const state={showBatchColumn:true,permissions:null,lines:[],customers:[],lineId:"",customerRef:"",invoices:[],invoice:null,items:[],saved:null,accounts:[],refundItem:null,refundMax:0,busy:false,editing:false,editItems:[],loadingSelector:false,editOriginalAdjustment:0};
const fmt=v=>'₹'+Number(v||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const n=v=>{const x=Number(v);return Number.isFinite(x)&&x>=0?x:0;};
const r2=v=>Math.round((Number(v)+Number.EPSILON)*100)/100;
function validDecimal(value,precision=3){return new RegExp('^(?:0|[1-9]\\d*)(?:\\.\\d{1,'+precision+'})?$').test(String(value).trim());}
const esc=v=>String(v==null?'':v).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
// Use the mode saved on this invoice line, never current Settings.
function returnBase(item,primary,secondary){
 const p=n(primary),s=n(secondary),conversion=n(item.conversion)||1;
 return Math.round(((Number(item.quantity_mode)===0&&p>0&&s>0)?p*s:p*conversion+s)*1000)/1000;
}
const qtyText=x=>n(x).toLocaleString('en-IN',{maximumFractionDigits:3});
const returnMode=item=>Number(item.quantity_mode)===0?'OFF · Multiply':'ON · Add';
function returnedQtyDescription(item,p,s){
 const conv=n(item.conversion)||1;
 if(Number(item.quantity_mode)===0&&p>0&&s>0)return `${qtyText(p)} × ${qtyText(s)} = ${qtyText(returnBase(item,p,s))}`;
 return `(${qtyText(p)} × ${qtyText(conv)}) + ${qtyText(s)} = ${qtyText(returnBase(item,p,s))}`;
}

const say=(message,error=false)=>{if(error)App.showError({message},message);else if(typeof showToast==='function')showToast(message,{type:'success'});const e=$('message');e.textContent=message;e.classList.toggle('alert-danger',!!error);e.classList.toggle('alert-info',!error);e.hidden=false;};
const call=async(action,params={})=>{const q=new URLSearchParams({action,...params});const result=await App.api('api/sales.php?'+q.toString());return result.data||{};};
function fail(e){say(e.message||String(e),true);if(window.Validation?.applyErrors)Validation.applyErrors($('salesReturnForm'),e.errors||{});}
function yes(perm){return state.permissions && state.permissions[perm]===true;}
function option(ref,label){const e=document.createElement('option');e.value=ref;e.textContent=label;return e;}
const widgets={};let invoiceTimer,invoiceSeq=0,customerTimer,customerSeq=0;
function setValue(id,value){$(id).value=String(value||'');widgets[id]?.refresh();}
function clearInvoice(){invoiceSeq++;state.invoice=null;state.items=[];state.editOriginalAdjustment=0;$('invoiceAdjustment').value='0.00';$('customerDisplay').value='Select invoice first';$('invoiceSummary').hidden=true;$('itemsSection').hidden=true;$('detailsSection').hidden=true;$('refundPanel').hidden=true;$('returnNo').value='Auto on Save';$('refundRows').innerHTML='<tr><td colspan="5" class="text-center text-secondary py-3">No Refund entered yet.</td></tr>';syncSettlement();}
async function loadLines(){
 const data=await call('return_lines');state.lines=data.lines||[];
 const sel=$('lineSelect');sel.replaceChildren(option('','All Lines'));
 state.lines.forEach(l=>sel.appendChild(option(String(l.id),l.line_name+' · '+l.line_code)));
 widgets.lineSelect?.refresh();
}
async function loadCustomers(query='',preferredCode=''){
 const seq=++customerSeq;
 const data=await call('return_customers',{q:query,line_id:state.lineId,limit:100});
 if(seq!==customerSeq)return;
 state.customers=data.customers||[];
 const sel=$('customerSelect');const priorCode=preferredCode || (state.customers.find(c=>c.ref===state.customerRef)?.customer_code||'');
 sel.replaceChildren(option('','All Customers'));
 state.customers.forEach(c=>sel.appendChild(option(c.ref,c.customer_name+' · '+c.mobile+' · '+c.customer_code)));
 let match=state.customers.find(c=>c.customer_code===priorCode) || state.customers.find(c=>c.ref===state.customerRef);
 if(match){state.customerRef=match.ref;sel.value=match.ref;}
 else if(state.customerRef){sel.appendChild(option(state.customerRef,preferredCode||'Selected Customer'));sel.value=state.customerRef;}
 widgets.customerSelect?.refresh();
}
function attachCustomerSearch(){
 const widget=widgets.customerSelect;if(!widget)return;
 widget.input.addEventListener('input',()=>{
  const term=widget.input.value;clearTimeout(customerTimer);
  customerTimer=setTimeout(()=>loadCustomers(term).then(()=>{if(document.activeElement===widget.input){widget.input.value=term;widget.open(term);}}).catch(fail),280);
 });
}
async function onLineChange(){
 if(state.loadingSelector)return;
 state.lineId=$('lineSelect').value;
 state.customerRef='';setValue('customerSelect','');
 clearInvoice();setValue('invoiceSelect','');
 await loadCustomers('');await loadInvoices('');
}
async function onCustomerChange(){
 if(state.loadingSelector)return;
 state.customerRef=$('customerSelect').value;
 const chosen=state.customers.find(c=>c.ref===state.customerRef);
 if(chosen){state.lineId=String(chosen.line_id);setValue('lineSelect',state.lineId);}
 clearInvoice();setValue('invoiceSelect','');
 await loadInvoices('');
}
async function loadInvoices(query='',preferred=''){
 const serial=++invoiceSeq;
 const data=await call('return_invoice_search',{q:query,line_id:state.lineId,customer_ref:state.customerRef,limit:100});
 if(serial!==invoiceSeq)return;
 state.invoices=data.invoices||[];
 const chosen=preferred||$('invoiceSelect').value;
 if(chosen&&state.invoice?.document_no){
   const match=state.invoices.find(i=>i.document_no===state.invoice.document_no);
   if(match)match.ref=chosen;else state.invoices.unshift({...state.invoice,ref:chosen});
 }
 const sel=$('invoiceSelect');sel.replaceChildren(option('','Search Posted Invoice'));
 if(chosen && !state.invoices.some(i=>i.ref===chosen)){
   // Edit URLs contain encrypted refs; token bytes are not stable across searches.
   // Resolve this exact invoice through the server rather than comparing ciphertext.
   const detail=await call('return_invoice',{ref:chosen,...(editRef?{edit_return_ref:editRef}:{})});
   if(serial!==invoiceSeq)return;
   state.invoices.unshift({...detail.invoice,ref:chosen});
 }
 state.invoices.forEach(i=>sel.appendChild(option(i.ref,`${i.document_no} · ${i.customer_name} · ${i.document_date} · ${fmt(i.grand_total)}`)));
 sel.value=chosen;
 widgets.invoiceSelect?.refresh();
}
function attachInvoiceSearch(){
 const widget=widgets.invoiceSelect;if(!widget)return;
 widget.input.addEventListener('input',()=>{
  const term=widget.input.value;clearTimeout(invoiceTimer);
  invoiceTimer=setTimeout(()=>loadInvoices(term).then(()=>{if(document.activeElement===widget.input){widget.input.value=term;widget.open(term);}}).catch(fail),280);
 });
}
function renderRefundRows(){
 const body=$('refundRows');if(body.querySelector('tr[data-mode]'))return;
 body.innerHTML='<tr><td colspan="5" class="text-center text-secondary py-3">No Refund entered yet.</td></tr>';
}
function refreshRefundAccounts(row){
 const mode=Number(row.dataset.mode),select=row.querySelector('.js-account'),prior=select.value;
 select.replaceChildren(option('','Select Account'));
 state.accounts.filter(a=>Number(a.account_type)===(mode===1?1:2)).forEach(a=>select.appendChild(option(a.ref,a.account_name)));
 select.value=prior;
}
function addRefundRow(mode){
 if(!yes('refund'))return say('Refund permission required.',true);
 if(!state.invoice)return say('Select a posted invoice first.',true);
 const body=$('refundRows');
 const existing=body.querySelector('tr[data-mode="'+String(mode)+'"]');
 if(existing){existing.querySelector('.js-refund-amount')?.focus();return;}
 if(!body.querySelector('tr[data-mode]'))body.innerHTML='';
 const tr=document.createElement('tr');tr.dataset.mode=String(mode);
 const label={1:'Cash',2:'UPI',3:'Bank',4:'Cheque'}[mode];
 tr.innerHTML=`<td>${label}</td><td><select class="form-select form-select-sm js-account" aria-label="Refund account"><option value="">Select Account</option></select></td><td><input type="text" inputmode="decimal" data-regex="^[0-9]+(?:\\.[0-9]{1,2})?$" data-regex-message="Enter a positive amount with up to 2 decimal places." class="form-control form-control-sm js-refund-amount" placeholder="0.00" aria-label="Refund amount"></td><td><input class="form-control form-control-sm js-reference" maxlength="100" placeholder="${mode===1?'Optional':mode===4?'Cheque No.':'Reference / UTR'}" aria-label="Reference">${mode===4?'<input type="date" class="form-control form-control-sm mt-1 js-cheque-date" aria-label="Cheque date">':''}</td><td><button type="button" class="btn btn-outline-danger btn-sm js-remove-refund" aria-label="Remove refund"><i data-lucide="trash-2"></i></button></td>`;
 body.appendChild(tr);refreshRefundAccounts(tr);window.lucide?.createIcons();calculate();
}
function paymentRows(){
 return Array.from(document.querySelectorAll('#refundRows tr[data-mode]')).map(row=>({
  mode:Number(row.dataset.mode),account_ref:row.querySelector('.js-account').value,
  amount:r2(n(row.querySelector('.js-refund-amount').value)),raw_amount:row.querySelector('.js-refund-amount').value.trim(),
  reference:row.querySelector('.js-reference').value.trim(),
  cheque_date:row.querySelector('.js-cheque-date')?.value||''
 })).filter(p=>p.raw_amount!=='' || p.amount>0);
}
function syncSettlement(){
 $('paymentArea').hidden=state.editing;
 $('refundPermissionNote').hidden=yes('refund');
 $('paymentModes').querySelectorAll('button').forEach(b=>b.disabled=!yes('refund')||state.editing);
 calculate();
}
function batchCell(item,index){
 if(!item.batches.length)return '<span class="small text-danger">No stock issue found — return blocked</span>';
 if(item.batches.length===1){const b=item.batches[0];return `<span class="small text-primary" ${state.showBatchColumn?'':'hidden'}>${esc(b.batch_no)}${b.expiry_date?' · Exp '+esc(b.expiry_date):''} · Batch available ${n(b.returnable_qty)}</span>${!state.showBatchColumn&&b.expiry_date?`<span class="small text-secondary">Expiry: ${esc(b.expiry_date)}</span>`:''}<input type="hidden" class="js-batch-ref" value="${esc(b.ref)}">`;}
 return `<select class="form-select form-select-sm js-batch-ref" aria-label="Original issued batch for row ${index+1}"><option value="">Select original batch</option>${item.batches.map(b=>`<option value="${esc(b.ref)}">${esc(b.batch_no)}${b.expiry_date?' · '+esc(b.expiry_date):''} · Issued ${n(b.issued_qty)}</option>`).join('')}</select>`;
}
async function loadInvoice(ref){
 state.invoice=null;state.items=[];$('itemsSection').hidden=true;$('invoiceSummary').hidden=true;
 if(!ref)return;
 const data=await call('return_invoice',{ref,...(editRef?{edit_return_ref:editRef}:{})});
 if($('invoiceSelect').value!==ref)return;
 state.invoice={...data.invoice,ref};state.items=data.items||[];$('invoiceAdjustment').value='0.00';
 $('customerDisplay').value=(data.invoice.customer_name||'')+' / '+(data.invoice.line_name||'—');
 state.loadingSelector=true;
 state.lineId=String(data.invoice.line_id||'');
 setValue('lineSelect',state.lineId);
 state.customerRef=data.invoice.customer_ref;
 state.loadingSelector=false;
 await loadCustomers(data.invoice.customer_code||'',data.invoice.customer_code||'');
 $('invoiceSummary').innerHTML=`<div class="col-12 col-md-6"><div class="border rounded p-3 h-100"><div class="fw-semibold">${esc(data.invoice.document_no)}</div><div class="small text-secondary">Original date: ${esc(data.invoice.document_date)} · Line: ${esc(data.invoice.line_name||'—')}</div></div></div><div class="col-12 col-md-6"><div class="border rounded p-3 h-100"><div class="fw-semibold">${esc(data.invoice.customer_name)}</div><div class="small text-secondary">Original total: ${fmt(data.invoice.grand_total)} · Outstanding: ${fmt(data.invoice.outstanding)} · Other older dues: ${fmt(data.invoice.other_outstanding||0)}</div></div></div>`;
 $('invoiceSummary').hidden=false;
 const tbody=$('returnRows');tbody.innerHTML=state.items.map((item,i)=>{
 const noStock=!item.batches.length; const max=n(item.returnable_base);const dis=max<0.0005||noStock;
 return `<tr data-index="${i}"><td><strong>${esc(item.product_name)}</strong><div class="small text-secondary">HSN: ${esc(item.hsn_code||'—')} · Rate ${fmt(item.rate)} / ${esc(item.primary_unit)}</div><div class="mt-2">${batchCell(item,i)}</div></td>
 <td><div class="small fw-semibold">${esc(returnMode(item))}</div><div class="small text-secondary">Sold entry: ${qtyText(item.sold_input_primary_qty)} P / ${qtyText(item.sold_input_secondary_qty)} S</div><div>Sold: <b>${qtyText(item.sold_base)}</b></div><div>Returned: ${qtyText(item.returned_base)}</div><div>Available: <b>${qtyText(max)}</b> ${item.secondary_unit?esc(item.secondary_unit):esc(item.primary_unit)}</div></td>
 <td><div class="d-flex gap-2"><div class="field mb-0"><label>${esc(item.primary_unit)}</label><input class="form-control form-control-sm js-return-primary" inputmode="decimal" type="text" data-regex="^[0-9]+(?:\\.[0-9]{1,3})?$" data-regex-message="Enter a valid quantity up to 3 decimal places." value="0" aria-label="Return quantity in ${esc(item.primary_unit)}" ${dis?'disabled':''}></div>${item.secondary_unit?`<div class="field mb-0"><label>${esc(item.secondary_unit)}</label><input class="form-control form-control-sm js-return-secondary" inputmode="decimal" type="text" data-regex="^[0-9]+(?:\\.[0-9]{1,3})?$" data-regex-message="Enter a valid quantity up to 3 decimal places." value="0" aria-label="Return quantity in ${esc(item.secondary_unit)}" ${dis?'disabled':''}></div>`:''}</div><div class="small text-secondary mt-1 js-return-effective" aria-live="polite">= 0 ${esc(item.secondary_unit||item.primary_unit)}</div></td>
 <td><select class="form-select form-select-sm js-return-reason"><option value="">Select reason</option>${['Damaged','Expired','Wrong Item','Excess Stock','Quality Issue','Customer Return','Other'].map(x=>`<option>${esc(x)}</option>`).join('')}</select></td>
 <td><label class="form-check d-flex align-items-center gap-2 mb-0"><input class="form-check-input js-return-restock" type="checkbox" checked> Restock original batch</label></td>
 <td class="text-end fw-semibold js-line-return-amount">₹0.00</td></tr>`;
 }).join('');
 $('itemsSection').hidden=false;calculate();
}
function calculate(){
 let taxable=0,gst=0,sum=0;
 document.querySelectorAll('#returnRows tr[data-index]').forEach(row=>{
  const item=state.items[+row.dataset.index];const p=n(row.querySelector('.js-return-primary').value),s=n(row.querySelector('.js-return-secondary')?.value);
  const base=returnBase(item,p,s);
  const effective=row.querySelector('.js-return-effective');if(effective)effective.textContent=returnedQtyDescription(item,p,s)+' '+(item.secondary_unit||item.primary_unit);
  const ratio=n(item.sold_base)>0?base/n(item.sold_base):0;
  const tax=r2(n(item.taxable_amount)*ratio);
  const taxGst=['cgst_amount','sgst_amount','igst_amount'].reduce((acc,key)=>acc+r2(n(item[key])*ratio),0);
  const amount=base>0?r2(tax+taxGst):0;
  row.querySelector('.js-line-return-amount').textContent=fmt(amount);
  row.dataset.base=String(base);taxable+=tax;gst+=taxGst;sum+=amount;
  row.classList.toggle('table-danger',base>(state.editing?n(row.dataset.originalMax):n(item.returnable_base))+0.0005);
 });
 // Return first settles the original invoice; refund can only use the excess.
 // Editing: outstanding currently excludes the old original-invoice allocation;
 // add it back for the preview, matching the API's transactional reversal.
 const total=r2(sum);
 const refund=r2(paymentRows().reduce((acc,p)=>acc+p.amount,0));
 const due=r2(n(state.invoice?.outstanding)+(state.editing?n(state.editOriginalAdjustment):0));
 const adjust=r2(Math.min(total,due));
 $('invoiceAdjustment').value=adjust.toFixed(2);
 const older=r2(Math.min(Math.max(0,total-adjust),n(state.invoice?.other_outstanding)));
 const available=r2(Math.max(0,total-adjust-older));
 const excess=r2(Math.max(0,refund-available));
 const credit=r2(Math.max(0,available-refund));
 const dueAfter=r2(Math.max(0,due-adjust));
 const invalidAdjust=false; // calculated by server from the live invoice due
 $('legacyInvoiceAdjustment').hidden=false;
 $('returnTotal').textContent=fmt(total);$('previewTaxable').textContent=fmt(r2(taxable));$('previewGst').textContent=fmt(r2(gst));
 $('previewInvoiceAdjust').textContent=fmt(adjust);$('previewAvailable').textContent=fmt(available);
 $('previewDueAfter').textContent=fmt(dueAfter);
 $('previewRefund').textContent=fmt(refund);$('previewCredit').textContent=fmt(credit);
 $('previewPending').textContent=fmt(credit);
 $('creditAutoNote').textContent=available<=0.005
  ? 'The return reduces the unpaid original invoice and other dues. No new customer credit or cash receipt is created.'
  : 'Available Credit = Return Total - Original Invoice Adjustment - Older Dues Adjustment ('+fmt(older)+') - Refund Paid.';
 const warning=$('refundPreviewError');
 if(excess>0.005){
  warning.textContent='Refund exceeds the amount available after settling all older dues by '+fmt(excess)+'. Reduce the refund amount.';
  warning.hidden=false;
 }else{warning.textContent='';warning.hidden=true;}
 const note=$('refundInvoiceNote');
 if(dueAfter>0.005){
  note.textContent='The original invoice still has '+fmt(dueAfter)+' unpaid. Other older debts are settled only after this invoice.';
  note.hidden=false;
 }else{note.textContent='';note.hidden=true;}
 const gstWarning=$('gstSnapshotWarning');
 const snapshotIssue=Boolean(total>0.005 && n(state.invoice?.tax_mode)===1 && state.items.some((it,i)=>{const row=document.querySelector('#returnRows tr[data-index="'+i+'"]');return n(row?.dataset.base)>0.0005 && n(it.taxable_amount)>0.005 && n(it.gst_rate)>0 && n(it.cgst_amount)+n(it.sgst_amount)+n(it.igst_amount)<0.005;}));
 gstWarning.hidden=!snapshotIssue;
 gstWarning.textContent=snapshotIssue?'The original posted invoice has a GST rate but its saved tax amounts are zero. Correct the original Sales invoice tax snapshot before posting a GST Sales Return; this page does not invent tax.':'';
 const invalid=invalidAdjust||excess>0.005||refund>total+0.005||snapshotIssue;
 document.querySelectorAll('#refundRows .js-refund-amount').forEach(input=>{
  input.classList.toggle('is-invalid',excess>0.005||refund>total+0.005);
  input.setAttribute('aria-invalid',excess>0.005?'true':'false');
 });
 $('saveReturn').disabled=state.busy||invalid;
 return {total,adjust,older,available,refund,credit,excess,invalidAdjust,snapshotIssue,dueAfter};
}
function checkForm(){
 const form=$('salesReturnForm');
 if(window.Validation?.validateForm && !Validation.validateForm(form))return false;
 if(!$('invoiceSelect').value){say('Select a posted invoice.',true);return false;}
 if(!$('returnDate').value){say('Return Date is required.',true);return false;}
 return true;
}
function verifyRefunds(){
 const totals=calculate();
 const payments=paymentRows();
 const used=new Set();
 for(const p of payments){
  if(used.has(p.mode))throw new Error('Only one payment row per refund mode is allowed.');used.add(p.mode);
  if(!/^(?:0|[1-9]\d*)(?:\.\d{1,2})?$/.test(String(p.raw_amount||''))||p.amount<=0)throw new Error('Refund amount must be positive and use no more than 2 decimal places.');
  if(!p.account_ref)throw new Error('Select an Account for each Refund payment.');
  if(p.mode!==1&&!p.reference)throw new Error('UPI, Bank and Cheque refunds require a reference.');
  if(p.mode===4&&!p.cheque_date)throw new Error('Cheque date is required.');
 }
 if(totals.invalidAdjust)throw new Error('Unable to calculate original invoice adjustment.');
 if(totals.snapshotIssue)throw new Error('Original invoice GST amounts are inconsistent. Correct the posted invoice tax first.');
 if(totals.refund>totals.available+0.005)throw new Error('Refund cannot exceed the return amount remaining after settling the original invoice.');
 if(payments.length&&!yes('refund'))throw new Error('You do not have the Refund permission.');
 return payments;
}
async function saveReturn(){
 if(state.editing){try{await saveReturnCorrection();}catch(e){fail(e);}return;}
 if(!yes('return'))return say('Sales Return permission required.',true);
 if(!checkForm()||!state.invoice)return;
 const date=$('returnDate').value;
 if(date<state.invoice.document_date)return say('Return date cannot precede the original invoice.',true);
 const payload=[];
 for(const row of document.querySelectorAll('#returnRows tr[data-index]')){
  const item=state.items[+row.dataset.index],p=n(row.querySelector('.js-return-primary').value),s=n(row.querySelector('.js-return-secondary')?.value);
  if(!validDecimal(row.querySelector('.js-return-primary').value)|| (row.querySelector('.js-return-secondary')&&!validDecimal(row.querySelector('.js-return-secondary').value)))return say(item.product_name+': enter valid non-negative quantities with up to 3 decimal places.',true);
  const base=returnBase(item,p,s);if(base<=0.00001)continue;
  if(base>n(item.returnable_base)+0.0005)return say(`${item.product_name}: return quantity exceeds the remaining sold quantity.`,true);
  const batch=row.querySelector('.js-batch-ref')?.value||'';
  if(item.batches.length>1&&!batch)return say(`${item.product_name}: select its original issued batch.`,true);
  const b=item.batches.find(x=>x.ref===batch);
  if(b&&base>n(b.returnable_qty)+0.0005)return say(`${item.product_name}: exceeds quantity issued from selected batch.`,true);
  const reason=row.querySelector('.js-return-reason').value;
  if(!reason){row.querySelector('.js-return-reason').classList.add('is-invalid');return say(`${item.product_name}: Return Reason is required.`,true);}
  if(reason.toLowerCase()==='expired'&&row.querySelector('.js-return-restock').checked)return say('Expired products cannot be restocked as saleable stock.',true);
  payload.push({item_ref:item.ref,primary_qty:p,secondary_qty:s,batch_ref:batch,reason,settlement_type:1,restock:row.querySelector('.js-return-restock').checked?1:0});
 }
 if(!payload.length)return say('Enter Return Qty for at least one available invoice item.',true);
 let payments;try{payments=verifyRefunds();}catch(e){fail(e);return;}
 const allocationPreview=calculate();
 if(!window.confirm('Post this Sales Return?\nReturn Total: '+fmt(allocationPreview.total)+'\nOriginal Invoice Adjusted: '+fmt(allocationPreview.adjust)+'\nRefund Paid Now: '+fmt(allocationPreview.refund)+'\nCustomer Credit: '+fmt(allocationPreview.credit)+'\nOriginal Invoice Due After: '+fmt(allocationPreview.dueAfter)+'\n\nOnly unspent credit can be used on a later invoice. Continue?'))return;
 if(state.busy)return;state.busy=true;$('saveReturn').disabled=true;
 try{
  const response=await App.api('api/sales.php',{method:'POST',body:{action:'return',invoice_ref:state.invoice.ref,customer_ref:state.invoice.customer_ref,return_date:date,items:payload,invoice_adjustment:$('invoiceAdjustment').value.trim(),refund_payments:payments}});
  if(typeof showToast==='function')showToast(response.message||'Sales Return saved.',{type:'success'});
  window.location.href='sales-return-view.php?ref='+encodeURIComponent(response.data.ref);
 }catch(e){fail(e);}finally{state.busy=false;$('saveReturn').disabled=false;}
}
async function prepareReturnCorrection(){
 if(!editRef)return;
 const data=await call('return_edit_load',{ref:editRef});
 if(!data.permissions?.edit)throw new Error('Sales Return List Edit permission required.');
 const record=data.return||{};
 if(Number(record.status)!==1)throw new Error('Only posted returns can be edited.');
 if(!record.invoice_ref)throw new Error('Original invoice reference is missing.');
 await loadInvoices('',record.invoice_ref);
 setValue('invoiceSelect',record.invoice_ref);
 await loadInvoice(record.invoice_ref);
 state.editing=true;state.editItems=data.items||[];state.editOriginalAdjustment=n(data.original_adjusted);$('invoiceAdjustment').value=state.editOriginalAdjustment.toFixed(2);
 $('returnDate').value=record.return_date;$('returnNo').value=record.return_no;
 $('invoiceSelect').disabled=true;widgets.invoiceSelect?.refresh();$('customerSelect').disabled=true;widgets.customerSelect?.refresh();$('lineSelect').disabled=true;widgets.lineSelect?.refresh();
 const edits=[];
 for(const tr of document.querySelectorAll('#returnRows tr[data-index]')){
   const item=state.items[Number(tr.dataset.index)],old=item.edit_item;
   if(!old){tr.hidden=true;continue;}
   edits.push(old);
   tr.querySelector('.js-return-primary').disabled=false;tr.querySelector('.js-return-primary').value=old.primary_qty;
   if(tr.querySelector('.js-return-secondary')){tr.querySelector('.js-return-secondary').disabled=false;tr.querySelector('.js-return-secondary').value=old.secondary_qty;}
   const batch=tr.querySelector('.js-batch-ref');if(batch){batch.value=old.batch_ref||'';batch.disabled=true;}
   const reason=tr.querySelector('.js-return-reason');
   if(!Array.from(reason.options).some(x=>x.value===old.return_reason))reason.add(new Option(old.return_reason,old.return_reason));
   reason.value=old.return_reason||'';
   tr.querySelector('.js-return-restock').checked=Number(old.restock)===1;tr.querySelector('.js-return-restock').disabled=(old.return_reason||'').toLowerCase()==='expired';
   tr.dataset.returnItemRef=old.ref;
   tr.dataset.originalMax=String(n(item.returnable_base)+n(old.stored_primary_qty)*n(item.conversion)+n(old.stored_secondary_qty));
 }
 if(edits.length!==state.editItems.length)throw Error('Saved return items could not all be matched to the original invoice.');
 const settlementTypes=Array.from(new Set(edits.map(x=>String(x.settlement_type))));
 if(settlementTypes.length!==1)throw Error('This older return has different settlement types per item; this form cannot merge them safely.');
 syncSettlement();
 $('paymentArea').hidden=true;
 $('saveReturn').textContent='Update Sales Return';document.title='Edit Sales Return · '+record.return_no;
 calculate();say('Editing '+record.return_no+'. Stock, taxes and credit recalculate. Already-paid refunds must be reconciled separately before the return can be changed.');
}
async function saveReturnCorrection(){
 if(state.busy||!checkForm())return;
 const items=[];
 for(const row of document.querySelectorAll('#returnRows tr[data-return-item-ref]')){
   const original=state.items[+row.dataset.index];
   const p=n(row.querySelector('.js-return-primary').value),s=n(row.querySelector('.js-return-secondary')?.value);
   if(!validDecimal(row.querySelector('.js-return-primary').value)||(row.querySelector('.js-return-secondary')&&!validDecimal(row.querySelector('.js-return-secondary').value)))throw new Error(original.product_name+': enter valid quantities up to 3 decimal places.');
   const effectiveQty=returnBase(original,p,s);
   if(effectiveQty<=0)throw new Error('Each existing return item needs positive quantity.');
   if(effectiveQty>n(row.dataset.originalMax)+0.0005)throw new Error('Return quantity exceeds originally sold quantity.');
   const reason=row.querySelector('.js-return-reason').value;
   if(!reason)throw new Error('Select a return reason for '+original.product_name+'.');
   if(reason.toLowerCase()==='expired'&&row.querySelector('.js-return-restock').checked)throw new Error('Expired products cannot be restocked.');
   items.push({return_item_ref:row.dataset.returnItemRef,primary_qty:p,secondary_qty:s,
      reason,settlement_type:1,
      restock:row.querySelector('.js-return-restock').checked?1:0});
 }
 if(items.length!==state.editItems.length)throw new Error('Return edit rows do not match the saved return.');
 if(!window.confirm('Update this Sales Return? Stock, GST, original invoice adjustment and customer credit will be recalculated. Already paid refunds cannot be changed here.'))return;
 state.busy=true;$('saveReturn').disabled=true;
 try {
   const response=await App.api('api/sales.php',{method:'POST',body:{action:'edit_return',ref:editRef,
      return_date:$('returnDate').value,invoice_adjustment:$('invoiceAdjustment').value.trim(),items}});
   if(typeof showToast==='function')showToast(response.message||'Sales Return updated.',{type:'success'});
   window.location.href='sales-return-view.php?ref='+encodeURIComponent(editRef);
 } catch(e){fail(e);} finally{state.busy=false;$('saveReturn').disabled=false;}
}
async function showReturn(ref){
 const data=await call('return_detail',{ref});state.saved=data;const r=data.return;
 $('detailsTitle').textContent=`Return ${r.return_no}`;$('detailsInvoice').textContent=`${r.document_no} · ${r.customer_name} · ${r.return_date}`;
 $('detailTotal').textContent=fmt(data.total);
 $('detailRows').innerHTML=(data.items||[]).map(item=>`<tr><td><strong>${esc(item.product_name)}</strong></td><td>${qtyText(item.input_primary_qty??item.primary_qty)} / ${qtyText(item.input_secondary_qty??item.secondary_qty)}<div class="small text-secondary">${esc(Number(item.quantity_mode)===0?'OFF':'ON')} · ${qtyText(n(item.primary_qty)*n(item.secondary_conversion||1)+n(item.secondary_qty))} base</div></td><td>${esc(item.return_reason||'—')}</td><td class="text-end">${fmt(item.return_amount)}</td><td class="text-end">${fmt(item.refund_remaining)}</td><td>${yes('refund')&&n(item.refund_remaining)>0.009&&item.ref===data.fifo_refund_item_ref?`<button class="btn btn-primary btn-sm js-select-refund" data-ref="${esc(item.ref)}">Pay FIFO Refund</button>`:'—'}</td></tr>`).join('');
 $('detailsSection').hidden=false;$('refundPanel').hidden=true;
 $('detailsSection').scrollIntoView({behavior:'smooth',block:'start'});
}
async function loadAccounts(){
 if(!yes('refund'))return;const data=await call('return_accounts');state.accounts=data.accounts||[];refreshAccountOptions();
}
function refreshAccountOptions(){
 const mode=Number($('refundMode').value);let list=state.accounts.filter(a=>Number(a.account_type)===(mode===1?1:2));
 if(mode===2)list.sort((a,b)=>Boolean(b.upi_id)-Boolean(a.upi_id));
 $('refundAccount').replaceChildren(option('','Select refund account'));
 list.forEach(a=>$('refundAccount').appendChild(option(a.ref,a.account_name)));
 $('chequeWrap').hidden=mode!==4;$('refundReference').placeholder=mode===1?'Optional':'Required for non-cash refunds';
}
function beginRefund(ref){
 if(!yes('refund'))return say('Refund permission required.',true);
 const item=(state.saved?.items||[]).find(x=>x.ref===ref);if(!item)return;
 state.refundItem=item;state.refundMax=n(state.saved.fifo_refund_available);
 $('refundHeading').textContent=`FIFO Refund: oldest available return first (Total available ${fmt(state.refundMax)}). May include other returns.`;
 $('refundAmount').value=state.refundMax.toFixed(2);$('refundReference').value='';
 const now=new Date(),today=[now.getFullYear(),String(now.getMonth()+1).padStart(2,'0'),String(now.getDate()).padStart(2,'0')].join('-');
 $('refundDate').value=today<state.saved.return.return_date?state.saved.return.return_date:today;
 $('refundPanel').hidden=false;refreshAccountOptions();$('refundPanel').scrollIntoView({behavior:'smooth'});
}
async function payRefund(){
 if(state.busy||!state.refundItem)return;
 const mode=Number($('refundMode').value),account=$('refundAccount').value,amount=n($('refundAmount').value);
 const date=$('refundDate').value,ref=$('refundReference').value.trim();
 if(!account)return say('Choose the refund payment account.',true);
 if(amount<=0 || amount>state.refundMax+0.001)return say('Refund amount must be positive and must not exceed the available amount.',true);
 if(mode!==1&&!ref)return say('Enter the UPI/Bank/Cheque reference.',true);
 if(mode===4&&!$('chequeDate').value)return say('Cheque date is required.',true);
 if(!date||date<state.saved.return.return_date)return say('Refund date cannot precede the Sales Return date.',true);
 if(!confirm(`Record an actual refund payment of ${fmt(amount)}?`))return;
 state.busy=true;$('payRefund').disabled=true;
 try{
  const response=await App.api('api/sales.php',{method:'POST',body:{action:'refund',return_item_ref:state.refundItem.ref,transaction_date:date,payments:[{mode,account_ref:account,amount,reference:ref,cheque_date:mode===4?$('chequeDate').value:''}]}});
  say(`Refund ${response.data.refund_no} recorded: ${fmt(response.data.amount)}.`);
  $('refundPanel').hidden=true;await showReturn(state.saved.return.ref);
 }catch(e){fail(e);}finally{state.busy=false;$('payRefund').disabled=false;}
}
async function init(){
 try{
  const data=await call('permissions');state.permissions=data.permissions;state.showBatchColumn=data.show_batch_column!=='off';$('returnProductHeading').textContent=state.showBatchColumn?'Product / Original Batch':'Product';
  if(!yes('view')||!yes('return'))return say('Sales Return permission required. Ask the administrator to grant access.',true);
  $('workspace').hidden=false;
  widgets.lineSelect=GlobalSelect.init('#lineSelect',{placeholder:'All Lines'});
  widgets.customerSelect=GlobalSelect.init('#customerSelect',{placeholder:'Search Customer'});
  widgets.invoiceSelect=GlobalSelect.init('#invoiceSelect',{placeholder:'Search invoice / customer / mobile'});
  attachCustomerSearch();attachInvoiceSearch();
  await loadLines();await loadCustomers('');await loadInvoices('');
  await loadAccounts();
  syncSettlement();
  const query=new URLSearchParams(location.search);
  if(editRef){await prepareReturnCorrection();return;}
  const invoiceRef=query.get('invoice_ref')||'',returnRef=query.get('return_ref')||'';
  if(invoiceRef||returnRef){
   const saved=returnRef?await call('return_detail',{ref:returnRef}):null;
   const selectedInvoice=invoiceRef||saved?.return?.invoice_ref||'';
   if(selectedInvoice){
    const detail=await call('return_invoice',{ref:selectedInvoice});
    state.invoice={...detail.invoice,ref:selectedInvoice};
    await loadInvoices('',selectedInvoice);setValue('invoiceSelect',selectedInvoice);
    await loadInvoice(selectedInvoice);
   }
   if(returnRef){await showReturn(returnRef);}
  }
 }catch(e){fail(e);}
}
$('invoiceSelect').addEventListener('change',()=>{const ref=$('invoiceSelect').value;clearInvoice();loadInvoice(ref).catch(fail);});
$('returnRows').addEventListener('input',calculate);
$('returnRows').addEventListener('change',e=>{
 if(e.target.classList.contains('js-return-reason')){
  e.target.classList.remove('is-invalid');
  const row=e.target.closest('tr[data-index]'),restock=row?.querySelector('.js-return-restock');
  if(restock){const expired=e.target.value.toLowerCase()==='expired';if(expired)restock.checked=false;restock.disabled=expired;}
 }
 calculate();
});
$('lineSelect').addEventListener('change',()=>onLineChange().catch(fail));
$('customerSelect').addEventListener('change',()=>onCustomerChange().catch(fail));
$('paymentModes').addEventListener('click',e=>{const b=e.target.closest('.js-add-refund');if(b)addRefundRow(Number(b.dataset.mode));});
$('refundRows').addEventListener('click',e=>{if(e.target.closest('.js-remove-refund')){e.target.closest('tr[data-mode]').remove();renderRefundRows();calculate();}});
$('refundRows').addEventListener('input',calculate);
$('refundRows').addEventListener('change',calculate);
$('saveReturn').addEventListener('click',saveReturn);
$('detailRows').addEventListener('click',e=>{const b=e.target.closest('.js-select-refund');if(b)beginRefund(b.dataset.ref);});
$('refundMode').addEventListener('change',refreshAccountOptions);
$('cancelRefund').addEventListener('click',()=>$('refundPanel').hidden=true);
$('payRefund').addEventListener('click',payRefund);
init();
})();

</script>
</body>
</html>
