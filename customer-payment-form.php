<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Customer Payment';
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
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
</head><body><div class="app-shell">
<?php require __DIR__.'/include/sidebar.php'; ?>
<main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<script src="assets/js/global-select.js"></script><script src="assets/js/validation.js"></script>
<div class="page-head"><div><h1 id="pageHeading">Customer Payment</h1><p>Opening balance, overall FIFO collection or particular invoice payment.</p></div>
<a class="btn btn-outline-secondary" href="customer-payment-list.php"><i data-lucide="list"></i> Payment List</a></div>
<form id="paymentForm" novalidate>
<div class="card mb-3"><div class="card-header"><h2>Payment Information</h2></div><div class="card-body">
<div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
<div class="col"><div class="field"><label>Receipt No.</label><input id="receiptNo" class="form-control" readonly value="Automatic"></div></div>
<div class="col"><div class="field"><label class="required" for="paymentDate">Payment Date</label><input id="paymentDate" type="date" class="form-control" required></div></div>
<div class="col"><div class="field"><label for="lineSelect">Line</label><select id="lineSelect" class="form-select" data-placeholder="All Lines"><option value="">All Lines</option></select></div></div>
<div class="col"><div class="field"><label class="required" for="customerSelect">Customer</label><select id="customerSelect" class="form-select" required><option value="">Select Customer</option></select></div></div>
<div class="col"><div class="field"><label class="required" for="paymentFor">Payment Against</label><select id="paymentFor" class="form-select" required>
<option value="">Select Payment Against</option><option value="1">Opening Balance</option><option value="2">Overall (Opening → Oldest Invoice)</option>
<option value="3">Particular Invoice</option><option value="4">Advance (Unallocated Credit)</option></select></div></div>
<div class="col" id="invoiceArea" hidden><div class="field"><label class="required" for="invoiceSelect">Posted Invoice</label><select id="invoiceSelect" class="form-select"><option value="">Select Posted Invoice</option></select></div></div>
</div>
<div class="row row-cols-1 row-cols-sm-3 g-3 mt-2">
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon orange"><i data-lucide="landmark"></i></span><div><div class="kpi-label">Opening Receivable</div><div class="kpi-value" id="kpiOpening">₹0.00</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon blue"><i data-lucide="receipt-text"></i></span><div><div class="kpi-label">Unpaid Posted Invoices</div><div class="kpi-value" id="kpiInvoice">₹0.00</div></div></div></div></div></div>
<div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3"><span class="kpi-icon purple"><i data-lucide="wallet-cards"></i></span><div><div class="kpi-label">Total Due</div><div class="kpi-value" id="kpiDue">₹0.00</div></div></div></div></div></div>
</div></div></div>
<div class="row g-3 mb-3"><div class="col-12 col-xl-7"><div class="card h-100">
<div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap"><h2>Payment Amount</h2>
<div class="d-flex flex-wrap gap-1"><button type="button" class="btn btn-success btn-sm js-mode" data-mode="1">Cash</button>
<button type="button" class="btn btn-primary btn-sm js-mode" data-mode="2">UPI</button>
<button type="button" class="btn btn-info btn-sm js-mode" data-mode="3">Bank</button>
<button type="button" class="btn btn-warning btn-sm js-mode" data-mode="4">Cheque</button></div></div>
<div class="card-body"><div class="table-scroll"><table class="data-table" style="width:100%"><thead><tr><th>Mode</th><th>Account</th><th>Amount</th><th>Reference / Cheque</th><th>Action</th></tr></thead>
<tbody id="paymentRows"><tr><td colspan="5" class="text-center text-secondary">Choose a payment mode above.</td></tr></tbody></table></div>
<div class="text-body-secondary small mt-2">Each payment mode can appear only once. Amount fields use text input with project validation.</div></div></div></div>
<div class="col-12 col-xl-5"><div class="card h-100"><div class="card-header"><h2>Collection / Allocation Summary</h2></div><div class="card-body">
<div id="allocationPreview" class="small mb-3 text-body-secondary">Select a customer to see allocation details.</div>
<div class="d-flex justify-content-between mb-2"><span>Selected Outstanding</span><strong id="targetDue">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Payment Collected</span><strong id="payTotal">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Applied to Dues</span><strong id="payApplied">₹0.00</strong></div>
<div class="row g-2 my-3 border-top pt-3"><div class="col-12 col-sm-6"><div class="field mb-0"><label for="settlementDiscountType">Settlement Discount Type</label><select id="settlementDiscountType" class="form-select"><option value="0">No Discount</option><option value="1">Percentage (%)</option><option value="2">Fixed Amount (₹)</option></select></div></div><div class="col-12 col-sm-6"><div class="field mb-0"><label for="settlementDiscountValue">Discount Value</label><input type="text" inputmode="decimal" id="settlementDiscountValue" class="form-control" value="0" placeholder="0.00" data-regex="^[0-9]+(\.[0-9]{1,2})?$" data-regex-message="Enter a non-negative value (up to 2 decimals)." disabled></div></div><div class="col-12 small text-body-secondary">Percentage is calculated on Selected Outstanding. Discounts reduce receivables, not cash collected. Not applicable to Advance.</div></div>
<div class="d-flex justify-content-between mb-2"><span>Settlement Discount</span><strong id="payDiscount">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><strong>Total Settled</strong><strong id="paySettled">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Customer Advance</span><strong id="payAdvance">₹0.00</strong></div>
<div class="border-top pt-2 d-flex justify-content-between"><strong>Outstanding After Payment</strong><strong id="payBalance">₹0.00</strong></div>
<p id="paymentWarning" class="text-danger mt-3" hidden></p></div></div></div></div>
<div class="d-flex justify-content-end gap-2"><a class="btn btn-outline-secondary" href="customer-payment-list.php">Cancel</a>
<button id="saveButton" type="submit" class="btn btn-primary"><i data-lucide="save"></i> Save Customer Payment</button></div>
</form></section><?php require __DIR__.'/include/footer.php'; ?></main></div>
<script>
(function(){'use strict';
const qs=id=>document.getElementById(id),money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=v=>{const x=document.createElement('div');x.textContent=v==null?'':String(v);return x.innerHTML;};
const editRef=new URLSearchParams(location.search).get('ref')||'';
let options={customers:[],lines:[],accounts:[]},balances=null,record=null,saving=false,selectedCustomer='',selectedLine='',rows=new Map();
let settlementDiscountType='0',settlementDiscountValue='0';
const widgets={};
const display=(id,text)=>qs(id).textContent=text;
const modeNames={1:'Cash',2:'UPI',3:'Bank',4:'Cheque'};
function refreshIcons(){if(window.lucide)lucide.createIcons();}
document.addEventListener('DOMContentLoaded',refreshIcons);
function putOptions(id,values,first){const s=qs(id),prev=s.value;s.innerHTML='<option value="">'+esc(first)+'</option>'+values.map(x=>'<option value="'+esc(x.value)+'">'+esc(x.text)+'</option>').join(''); if([...s.options].some(x=>x.value===prev))s.value=prev;widgets[id]?.refresh();}
function initSelects(){for(const id of ['lineSelect','customerSelect','paymentFor','invoiceSelect']){try{widgets[id]=GlobalSelect.init('#'+id,{placeholder:qs(id).options[0]?.textContent||'Select'});}catch(e){}}}
function renderCustomerList(){const c=options.customers.filter(x=>!selectedLine||String(x.line_id)===selectedLine);
    putOptions('customerSelect',c.map(x=>({value:x.ref,text:x.customer_code+' · '+x.customer_name+(x.mobile?' · '+x.mobile:'')})),'Select Customer');
    if(selectedCustomer && c.some(x=>x.ref===selectedCustomer)){qs('customerSelect').value=selectedCustomer;widgets.customerSelect?.refresh();}
}
function renderLines(){putOptions('lineSelect',options.lines.map(x=>({value:x.id,text:x.line_name+' · '+x.line_code})),'All Lines');}
function renderAccounts(){const optsByMode={};for(let k=1;k<=4;k++)optsByMode[k]=options.accounts.filter(x=>Number(x.account_type)===(k===1?1:2));return optsByMode;}
function renderRows(){const tr=[...rows.entries()].sort((a,b)=>a[0]-b[0]);
    qs('paymentRows').innerHTML=tr.length?tr.map(([mode,r])=>{
      const acc=renderAccounts()[mode];return '<tr data-mode="'+mode+'"><td>'+modeNames[mode]+'</td><td><select class="form-select js-account" aria-label="Account">'+
      '<option value="">Select Account</option>'+acc.map(a=>'<option value="'+esc(a.ref)+'"'+(a.ref===r.account_ref?' selected':'')+'>'+esc(a.account_name)+'</option>').join('')+'</select></td><td><input type="text" class="form-control js-amount" inputmode="decimal" data-regex="^[0-9]+(\\.[0-9]{1,2})?$" data-regex-message="Enter a positive amount (2 decimals)." placeholder="0.00" value="'+esc(r.amount)+'"></td><td><input type="text" class="form-control js-reference" maxlength="100" placeholder="'+(mode===1?'Optional':mode===4?'Cheque No.':'Reference / UTR')+'" value="'+esc(r.reference_no||'')+'">'+(mode===4?'<input type="date" class="form-control js-cheque mt-1" value="'+esc(r.cheque_date||'')+'">':'')+'</td><td><button type="button" class="btn btn-outline-danger btn-sm js-remove" title="Remove"><i data-lucide="trash-2"></i></button></td></tr>';
    }).join(''):'<tr><td colspan="5" class="text-center text-secondary">Choose a payment mode above.</td></tr>';
    refreshIcons();renderSummary();
}
function readRows(){document.querySelectorAll('#paymentRows tr[data-mode]').forEach(tr=>{const m=Number(tr.dataset.mode),r=rows.get(m);if(!r)return;r.account_ref=tr.querySelector('.js-account').value;r.amount=tr.querySelector('.js-amount').value;r.reference_no=tr.querySelector('.js-reference').value;r.cheque_date=tr.querySelector('.js-cheque')?.value||'';});}
function chosenInvoice(){return (balances?.invoices||[]).find(x=>x.ref===qs('invoiceSelect').value);}
function renderInvoices(keep=''){const values=(balances?.invoices||[]).filter(x=>x.balance>0||x.ref===keep);
    putOptions('invoiceSelect',values.map(x=>({value:x.ref,text:x.document_no+' · '+x.document_date+' · Due '+money(x.balance)})),'Select Posted Invoice');
    if(keep&&values.some(x=>x.ref===keep)){qs('invoiceSelect').value=keep;widgets.invoiceSelect?.refresh();}
}
function renderSummary(){readRows();const total=[...rows.values()].reduce((s,r)=>s+(Number(r.amount)||0),0),f=Number(qs('paymentFor').value||0);
  const open=Number(balances?.opening_outstanding||0),invoice=Number(balances?.invoice_outstanding||0);
  let targets=[];if(f===1||f===2)targets.push({name:'Opening Balance',due:open});
  if(f===3){const inv=chosenInvoice();if(inv)targets.push({name:inv.document_no,due:Number(inv.balance)});}
  if(f===2)targets.push(...(balances?.invoices||[]).filter(x=>x.balance>0).map(x=>({name:x.document_no,due:Number(x.balance)})));
   const target=targets.reduce((sum,t)=>sum+t.due,0);
   const dtype=Number(qs('settlementDiscountType').value||0);
   const value=Number(qs('settlementDiscountValue').value||0);
   const discount=f===4 || !dtype?0:Math.round((dtype===1?target*value/100:value)*100)/100;
   const capacity=Math.max(0,target-total);
   let remaining=total,applied=0,preview=[];
  for(const target of targets){const used=Math.max(0,Math.min(remaining,target.due));if(used>0)preview.push('<div class="d-flex justify-content-between"><span>'+esc(target.name)+'</span><strong>'+money(used)+'</strong></div>');applied+=used;remaining-=used;}
   const advance=f===4?total:Math.max(0,total-applied);
  display('targetDue',money(target));display('payTotal',money(total));display('payApplied',money(applied));display('payDiscount',money(discount));display('paySettled',money(applied+discount));display('payAdvance',money(advance));display('payBalance',money(Math.max(0,target-applied-discount)));
  qs('allocationPreview').innerHTML=preview.join('')||'<span class="text-body-secondary">No allocations yet.</span>';
  const invalid=(f===1||f===3)&&total>target+.005;
   const invalidDiscount=discount>capacity+.005 || (dtype===1 && value>100) || (dtype>0 && (value<=0 || f===4 || target<=0));
  qs('paymentWarning').hidden=!(invalid||invalidDiscount);qs('paymentWarning').textContent=invalidDiscount?'Settlement Discount exceeds remaining outstanding, or is not permitted for this payment type.':invalid?'Payment exceeds selected outstanding. Use Overall or Advance for excess amounts.':'';
}
async function loadBalance(preferredInvoice=''){
 if(!selectedCustomer){balances=null;display('kpiOpening',money(0));display('kpiInvoice',money(0));display('kpiDue',money(0));renderInvoices();renderSummary();return;}
 try{const p=new URLSearchParams({outstanding:'1',customer_ref:selectedCustomer});if(editRef && record && (options.customers.find(x=>x.ref===selectedCustomer)?.customer_code===record.customer_code))p.set('exclude_ref',editRef);
 const result=await App.api('api/customer-payments.php?'+p.toString());if(selectedCustomer!==p.get('customer_ref'))return;balances=result.data||{};
 display('kpiOpening',money(balances.opening_outstanding));display('kpiInvoice',money(balances.invoice_outstanding));display('kpiDue',money(balances.total_outstanding));renderInvoices(preferredInvoice);renderSummary();
 }catch(e){App.showError(e,'Unable to load customer outstanding.');}
}
function updateDiscountControl(){
 const advance=qs('paymentFor').value==='4';
 const select=qs('settlementDiscountType'),input=qs('settlementDiscountValue');
 select.disabled=advance;
 if(advance){select.value='0';input.value='0';}
 input.disabled=advance || select.value==='0';
 input.placeholder=select.value==='1'?'Discount %':'Discount ₹';
}
function onCustomer(){selectedCustomer=qs('customerSelect').value;const c=options.customers.find(x=>x.ref===selectedCustomer);
 if(c){selectedLine=String(c.line_id);qs('lineSelect').value=selectedLine;widgets.lineSelect?.refresh();renderCustomerList();}loadBalance();}
function onLine(){selectedLine=qs('lineSelect').value;const c=options.customers.find(x=>x.ref===selectedCustomer);
 if(c && selectedLine && String(c.line_id)!==selectedLine)selectedCustomer='';renderCustomerList();loadBalance();}
function addMode(mode,data){readRows();if(rows.has(mode)){const el=document.querySelector('tr[data-mode="'+mode+'"] .js-amount');el?.focus();return;}
 const accounts=renderAccounts()[mode];rows.set(mode,{account_ref:accounts.length===1?accounts[0].ref:'',amount:'',reference_no:'',cheque_date:'',...(data||{})});renderRows();}
async function init(){initSelects();qs('paymentDate').value=new Date().toLocaleDateString('en-CA',{timeZone:'Asia/Kolkata'});
 try{let resp=await App.api('api/customer-payments.php?options=1');options=resp.data?.options||options;renderLines();renderCustomerList();
 // A payment shortcut from Sales/Customer List uses encrypted refs; compare
 // verified stable master codes, never ciphertext generated in separate API calls.
 const url=new URLSearchParams(location.search);
 if(!editRef && url.get('customer_ref')){
   const req=new URLSearchParams({prefill:'1',customer_ref:url.get('customer_ref')});
   if(url.get('invoice_ref'))req.set('invoice_ref',url.get('invoice_ref'));
   const verified=(await App.api('api/customer-payments.php?'+req.toString())).data||{};
   const selected=options.customers.find(c=>c.customer_code===verified.customer_code);
   if(!selected)throw Error('The linked customer is not active in your branch.');
   selectedCustomer=selected.ref;selectedLine=String(selected.line_id);
   qs('lineSelect').value=selectedLine;widgets.lineSelect?.refresh();renderCustomerList();
   qs('customerSelect').value=selectedCustomer;widgets.customerSelect?.refresh();
   if(verified.invoice_no){
      qs('paymentFor').value='3';widgets.paymentFor?.refresh();qs('invoiceArea').hidden=false;
      await loadBalance();
      const found=(balances?.invoices||[]).find(i=>i.document_no===verified.invoice_no);
      if(!found)throw Error('The selected invoice is not available for payment.');
      renderInvoices(found.ref);qs('invoiceSelect').value=found.ref;widgets.invoiceSelect?.refresh();renderSummary();
      if(Number(found.balance)<=0.005){qs('saveButton').disabled=true;throw Error('This invoice has already been fully paid. No further payment can be collected against it.');}
   }else await loadBalance();
 }
 if(editRef){resp=await App.api('api/customer-payments.php?ref='+encodeURIComponent(editRef));record=resp.data?.receipt||null;if(!record)throw Error('Receipt not found.');
 if(Number(record.status)!==1)throw Error('Cancelled payments cannot be edited.');
 display('pageHeading','Edit Customer Payment');display('receiptNo',record.transaction_no);qs('paymentDate').value=record.transaction_date;
 selectedLine=String(record.line_id);qs('lineSelect').value=selectedLine;widgets.lineSelect?.refresh();
 const existingCustomer=options.customers.find(x=>x.customer_code===record.customer_code);if(!existingCustomer)throw Error('Original customer is not available for editing.');
 selectedCustomer=existingCustomer.ref;renderCustomerList();qs('customerSelect').value=selectedCustomer;widgets.customerSelect?.refresh();
 qs('paymentFor').value=String(record.payment_for);qs('settlementDiscountType').value=String(record.settlement_discount_type||0);qs('settlementDiscountValue').value=String(record.settlement_discount_value||0);updateDiscountControl();qs('saveButton').innerHTML='<i data-lucide="save"></i> Update Customer Payment';
 const seenModes=new Set();(record.payments||[]).forEach(p=>{if(seenModes.has(Number(p.payment_mode)))throw Error('This older receipt has multiple splits of the same payment mode. Correct it through a reconciliation workflow; no payment row will be silently discarded.');seenModes.add(Number(p.payment_mode));const account=options.accounts.find(a=>a.account_code===p.account_code);if(!account)throw Error('Original payment account is unavailable.');addMode(Number(p.payment_mode),{account_ref:account.ref,amount:p.amount,reference_no:p.reference_no,cheque_date:p.cheque_date});});
 qs('invoiceArea').hidden=qs('paymentFor').value!=='3';
 const preferredNo=record.allocations?.find(x=>Number(x.target_type)===2)?.document_no||'';await loadBalance();
 if(preferredNo){const match=(balances?.invoices||[]).find(x=>x.document_no===preferredNo);if(match){renderInvoices(match.ref);qs('invoiceSelect').value=match.ref;widgets.invoiceSelect?.refresh();renderSummary();}}
 }refreshIcons();
 }catch(e){App.showError(e,'Unable to initialize Customer Payment.');qs('saveButton').disabled=true;}
}
qs('lineSelect').addEventListener('change',onLine);qs('customerSelect').addEventListener('change',onCustomer);
qs('paymentFor').addEventListener('change',()=>{qs('invoiceArea').hidden=qs('paymentFor').value!=='3';updateDiscountControl();renderSummary();});
qs('settlementDiscountType').addEventListener('change',()=>{if(qs('settlementDiscountType').value==='0')qs('settlementDiscountValue').value='0';updateDiscountControl();renderSummary();});
qs('settlementDiscountValue').addEventListener('input',renderSummary);
qs('invoiceSelect').addEventListener('change',renderSummary);
document.querySelectorAll('.js-mode').forEach(b=>b.addEventListener('click',()=>addMode(Number(b.dataset.mode))));
qs('paymentRows').addEventListener('click',e=>{const b=e.target.closest('.js-remove');if(!b)return;readRows();rows.delete(Number(b.closest('tr').dataset.mode));renderRows();});
qs('paymentRows').addEventListener('input',renderSummary);qs('paymentRows').addEventListener('change',renderSummary);
qs('paymentForm').addEventListener('submit',async e=>{e.preventDefault();if(saving)return;readRows();
 try{
 if(window.Validation && !Validation.validateForm(qs('paymentForm')))return;
 const f=Number(qs('paymentFor').value);if(!selectedCustomer)throw Error('Select a Customer.');if(!f)throw Error('Select Payment Against.');if(f===3&&!qs('invoiceSelect').value)throw Error('Select a posted invoice.');
 const payments=[...rows.entries()].map(([mode,r])=>({...r,payment_mode:mode}));if(!payments.length)throw Error('Add at least one payment mode.');
 const total=payments.reduce((s,p)=>s+Number(p.amount||0),0);if(total<=0)throw Error('Payment amount must be positive.');
 if((f===1||f===3) && total>Number(qs('targetDue').textContent.replace(/[^0-9.]/g,''))+.005)throw Error('Payment exceeds selected outstanding.');
 saving=true;qs('saveButton').disabled=true;
 const dtype=Number(qs('settlementDiscountType').value||0),dvalue=Number(qs('settlementDiscountValue').value||0);
 if(dtype && (!Number.isFinite(dvalue)||dvalue<=0 || (dtype===1&&dvalue>100)))throw Error('Enter a valid Settlement Discount.');
 const target=Number(qs('targetDue').textContent.replace(/[^0-9.]/g,''))||0;
 const discount=dtype===1?Math.round(target*dvalue)/100:dtype===2?dvalue:0;
 if(discount>Math.max(0,target-total)+.005)throw Error('Payment plus Settlement Discount exceeds selected outstanding.');
 const body={customer_ref:selectedCustomer,payment_date:qs('paymentDate').value,payment_for:f,invoice_ref:qs('invoiceSelect').value,payments,settlement_discount_type:dtype,settlement_discount_value:dtype?qs('settlementDiscountValue').value:'0'};if(editRef)body.ref=editRef;
 const response=await App.api('api/customer-payments.php',{method:editRef?'PUT':'POST',body});if(window.showToast)showToast(response.message||'Customer Receipt saved.',{type:'success',duration:3});
 const ref=response.data?.ref;if(ref)location.href='customer-payment-view.php?ref='+encodeURIComponent(ref);else location.href='customer-payment-list.php';
 }catch(err){if(window.Validation && (err.errors||err.fields))Validation.applyErrors(qs('paymentForm'),err.errors||err.fields);App.showError(err,err.message||'Unable to save Customer Payment.');}
 finally{saving=false;qs('saveButton').disabled=false;}
});
updateDiscountControl();init();
})();
</script></body></html>
