<?php require_once __DIR__.'/include/web-config.php';$pageTitle='Customer Payment View'; ?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>"><title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>
<link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?><script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css">
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script></head><body><div class="app-shell">
<?php require __DIR__.'/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__.'/include/topbar.php'; ?>
<section class="page-content"><script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<div class="page-head"><div><h1>Customer Receipt Details</h1><p>Recorded collection, account split and invoice allocations.</p></div>
<div class="buttons"><a class="btn btn-outline-secondary" href="customer-payment-list.php"><i data-lucide="list"></i> Payment List</a>
<a id="editButton" class="btn btn-primary" hidden href="#"><i data-lucide="pencil"></i> Edit</a>
<button id="printButton" type="button" class="btn btn-outline-secondary" onclick="window.print()" hidden><i data-lucide="printer"></i> Print</button></div></div>
<div class="card mb-3"><div class="card-header"><div><h2 id="receiptTitle">Customer Payment</h2><p id="receiptDate">—</p></div><span id="receiptStatus" class="badge">—</span></div>
<div class="card-body"><div id="info" class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3"></div></div></div>
<div class="row g-3"><div class="col-12 col-xl-6"><div class="card h-100"><div class="card-header"><h2>Payment Splits</h2></div>
<div class="table-scroll"><table class="data-table" style="width:100%"><thead><tr><th>Mode</th><th>Account</th><th>Amount</th><th>Reference / Cheque</th></tr></thead><tbody id="splits"></tbody></table></div></div></div>
<div class="col-12 col-xl-6"><div class="card h-100"><div class="card-header"><h2>Settlement Allocations</h2></div>
<div class="table-scroll"><table class="data-table" style="width:100%"><thead><tr><th>Allocated Against</th><th class="text-end">Amount</th></tr></thead><tbody id="allocations"></tbody></table></div>
<div class="card-body border-top">
<div class="d-flex justify-content-between mb-2"><span>Money Received</span><strong id="received">₹0.00</strong></div>
<div class="d-flex justify-content-between mb-2"><span>Settlement Discount</span><strong id="settleDiscount">₹0.00</strong></div>
<div class="small text-secondary mb-2" id="discountRule" hidden></div>
<div class="d-flex justify-content-between mb-2 border-top pt-2"><strong>Total Settled Against Dues</strong><strong id="totalSettled">₹0.00</strong></div>
<div class="d-flex justify-content-between"><strong>Unallocated Customer Advance</strong><strong id="advance">₹0.00</strong></div></div>
</div></div></div></section><?php require __DIR__.'/include/footer.php'; ?></main></div>
<script>
(async()=>{'use strict';const ref=new URLSearchParams(location.search).get('ref')||'';
const $=id=>document.getElementById(id),money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=v=>{const s=document.createElement('span');s.textContent=v==null?'':String(v);return s.innerHTML;};
const field=(name,value)=>'<div class="col"><div class="border-bottom pb-2 h-100"><div class="small text-body-secondary mb-1">'+esc(name)+'</div><div class="fw-semibold text-break">'+esc(value??'—')+'</div></div></div>';
const against={1:'Opening Balance',2:'Overall (FIFO)',3:'Particular Invoice',4:'Advance'};
const mode={1:'Cash',2:'UPI',3:'Bank',4:'Cheque'};
try{if(!ref)throw Error('Customer Payment reference is required.');
 const x=await App.api('api/customer-payments.php?ref='+encodeURIComponent(ref)),r=x.data?.receipt||{},actions=(x.data?.allowed_actions||[]).map(Number);
 $('receiptTitle').textContent=r.transaction_no||'Customer Payment';$('receiptDate').textContent=r.transaction_date||'';
 $('receiptStatus').textContent=Number(r.status)===1?'Posted':'Cancelled';$('receiptStatus').className='badge '+(Number(r.status)===1?'success':'danger');
 $('info').innerHTML=field('Customer',r.customer_name)+' '+field('Customer Code',r.customer_code)+' '+field('Line',r.line_name)+
 field('Mobile',r.mobile)+field('Receipt Date',r.transaction_date)+field('Payment Against',against[Number(r.payment_for)]||'—')+
 field('Payment Total',money(r.amount))+field('Created By',r.created_name||'—');
 $('splits').innerHTML=(r.payments||[]).map(p=>'<tr><td>'+esc(mode[Number(p.payment_mode)]||'—')+'</td><td>'+esc(p.account_name)+'</td><td>'+money(p.amount)+'</td><td>'+esc(p.reference_no||'')+(p.cheque_date?' · '+esc(p.cheque_date):'')+'</td></tr>').join('')||'<tr><td colspan="4">No payment details</td></tr>';
 $('allocations').innerHTML=(r.allocations||[]).map(p=>'<tr><td>'+esc(p.target)+(p.is_discount?' · Settlement Discount':' · Payment')+(Number(p.allocation_status)===0?' (Reversed)':'')+'</td><td class="text-end">'+money(p.amount)+'</td></tr>').join('')||'<tr><td colspan="2">Unallocated advance</td></tr>';
 $('advance').textContent=money(r.unallocated_advance);
 $('received').textContent=money(r.amount);
 $('settleDiscount').textContent=money(r.settlement_discount_amount);
 $('totalSettled').textContent=money(Number(r.cash_applied||0)+Number(r.settlement_discount_amount||0));
 const rule=Number(r.settlement_discount_type)===1?'Percentage ('+Number(r.settlement_discount_value||0)+'%)':Number(r.settlement_discount_type)===2?'Fixed ₹'+Number(r.settlement_discount_value||0).toFixed(2):'';
 $('discountRule').hidden=!rule;$('discountRule').textContent=rule?'Discount Type: '+rule:'';
 $('printButton').hidden=!actions.includes(9);
 if(Number(r.status)===1 && actions.includes(3)){$('editButton').href='customer-payment-form.php?ref='+encodeURIComponent(ref);$('editButton').hidden=false;}
 if(window.lucide)lucide.createIcons();
}catch(e){App.showError(e,'Unable to load Customer Receipt.');}
})();
</script></body></html>
