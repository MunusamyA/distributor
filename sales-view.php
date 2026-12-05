<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Sales Invoice Details';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="<?= web_h(app_theme_color()) ?>"><title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
<link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?><script src="assets/js/runtime.js"></script><link rel="stylesheet" href="assets/css/style.css"><script defer src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"></script><style>body.batch-column-hidden .batch-display-column{display:none!important}</style></head>
<body><div class="app-shell"><?php require __DIR__ . '/include/sidebar.php'; ?><main class="main-stage"><?php require __DIR__ . '/include/topbar.php'; ?><section class="page-content">
<script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script><script src="assets/js/automobile-local-thermal.js"></script><script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>
<div class="page-head"><div><h1>Sales Document Details</h1><p>Original invoice values, taxes and item snapshots.</p></div><div class="d-flex gap-2 flex-wrap"><a class="btn btn-outline-secondary" href="sales-list.php"><i data-lucide="arrow-left"></i> Sales List</a><a id="editLink" class="btn btn-primary" hidden><i data-lucide="pencil"></i> Edit</a><a id="ewayLink" class="btn btn-outline-secondary" hidden><i data-lucide="truck"></i> E-Way Bill</a><button id="printButton" class="btn btn-outline-secondary" type="button" hidden><i data-lucide="printer"></i> Print</button></div></div>
<div id="promotionSummary" class="card mb-3" hidden><div class="card-body"><div class="fw-semibold mb-2">Applied Promotions</div><div id="promotionDetails" class="small"></div></div></div><div id="msg" class="alert alert-danger" role="alert" hidden></div><div class="card mb-3"><div class="card-body"><div class="row g-3" id="invoiceInfo"><p>Loading invoice...</p></div></div></div>
<div class="card table-card"><div class="card-header"><strong>Invoice Items</strong></div><div class="table-scroll"><table class="data-table" style="width:100%"><thead><tr><th>Product / HSN</th><th class="batch-display-column">Batch</th><th>Primary Qty</th><th>Secondary Qty</th><th>Rate</th><th>Discount</th><th>Taxable</th><th>CGST</th><th>SGST</th><th>IGST</th><th>Total</th></tr></thead><tbody id="itemRows"></tbody></table></div><div class="card-body d-flex justify-content-end"><strong id="grandTotal">Grand Total: —</strong></div></div>
<div class="card table-card mt-3" id="returnCreditCard" hidden>
  <div class="card-header"><strong>Sales Return Credit Adjustments</strong></div>
  <div class="table-scroll"><table class="data-table" style="width:100%">
    <thead><tr><th>Original Invoice</th><th>Return No.</th><th>Product</th><th>Returned Qty (Full)</th><th class="text-end">Credit Used</th></tr></thead>
    <tbody id="returnCreditRows"></tbody></table></div>
  <div class="card-body d-flex justify-content-end"><strong id="returnCreditTotal"></strong></div>
</div>
</section><?php require __DIR__ . '/include/footer.php'; ?></main></div>
<script>
(()=>{'use strict';const ref=new URLSearchParams(location.search).get('ref');const $=id=>document.getElementById(id);const txt=x=>String(x??'');const esc=x=>txt(x).replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));const money=x=>'₹'+Number(x||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});const cell=(name,value)=>'<div class="col-12 col-md-6 col-xl-3"><div class="kpi-label">'+esc(name)+'</div><div class="fw-semibold">'+esc(value)+'</div></div>';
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
function openSalesPrintOptions(){salesFpdfPrint(ref,$('printButton'));}
async function load(){
        const batchDisplay = await App.api('api/settings.php?section=display');
        document.body.classList.toggle('batch-column-hidden',batchDisplay.data?.show_batch_column==='off');
if(!ref)throw Error('Sales reference is missing.');const res=await App.api('api/sales.php?action=sales_edit_load&ref='+encodeURIComponent(ref));const d=res.data||{},inv=d.invoice||{},items=d.items||[],labels=['','Quotation','Proforma','Sales Bill','Final Invoice','Line Sale'];const statuses=['Draft','Issued','Posted','Cancelled','Converted'];$('invoiceInfo').innerHTML=cell('Invoice No.',inv.document_no)+cell('Document Date',inv.document_date)+cell('Document Type',labels[Number(inv.document_type)]||'—')+cell('Status',statuses[Number(inv.status)]||'—')+cell('Customer',inv.customer_name)+cell('Customer Address',inv.customer_address||'—')+cell('Mobile',inv.mobile||'—')+cell('Line',inv.line_name||'—')+cell('GST Mode',Number(inv.tax_mode)===1?'GST':'Non-GST')+cell('Customer GSTIN',inv.customer_gstin||'Unregistered')+cell('Overall Discount',inv.overall_discount_value)+cell('Round Off',money(inv.round_off))+cell('Invoice Total',money(inv.grand_total))+cell('Allocated Receipts / Credit',money(inv.allocated_amount))+cell('Outstanding',money(inv.outstanding_amount));const promos=d.applied_promotions||[];if(promos.length){$('promotionSummary').hidden=false;$('promotionDetails').innerHTML=promos.map(p=>'<div>'+esc(p.promotion_type.replaceAll('_',' '))+' · Discount '+money(p.discount_amount)+(Number(p.free_qty)>0?' · Free Qty '+esc(p.free_qty):'')+(Number(p.cashback_credit_amount)>0?' · Cashback '+money(p.cashback_credit_amount):'')+'</div>').join('');} $('itemRows').innerHTML=items.map(x=>{const tax=Number(x.taxable_amount)+Number(x.cgst_amount)+Number(x.sgst_amount)+Number(x.igst_amount);return '<tr><td><strong>'+esc(x.product_name)+'</strong>'+(Number(x.is_free_item)===1?'<span class="badge success">FREE</span>':'')+(Number(x.promotion_discount_amount)>0?'<div class="small text-success">scheme discount '+money(x.promotion_discount_amount)+'</div>':'')+'<div class="small text-secondary">HSN '+esc(x.hsn_code||'—')+'</div></td><td class="batch-display-column">'+(x.issued_batches?.length?x.issued_batches.map(b=>esc(b.batch_no)+' ('+esc(b.qty)+')').join(', '):esc(x.batch_no||'Auto / Multiple'))+'</td><td>'+esc(x.primary_qty)+'</td><td>'+esc(x.secondary_qty)+'</td><td>'+money(x.rate)+'</td><td>'+esc(x.discount_value)+(Number(x.discount_type)===1?'%':' ₹')+'</td><td>'+money(x.taxable_amount)+'</td><td>'+money(x.cgst_amount)+'</td><td>'+money(x.sgst_amount)+'</td><td>'+money(x.igst_amount)+'</td><td class="fw-semibold">'+money(tax)+'</td></tr>';}).join('');$('grandTotal').textContent='Grand Total: '+money(inv.grand_total);const prior=d.return_credit_breakdown||{items:[]};if((prior.items||[]).length){
 $('returnCreditCard').hidden=false;
 $('returnCreditRows').innerHTML=prior.items.map(x=>'<tr><td>'+esc(x.original_invoice)+(x.is_original_invoice_return?' (Same Invoice)':'')+'</td><td>'+esc(x.return_no)+'</td><td>'+esc(x.product_name)+'</td><td>'+esc(x.returned_qty)+'</td><td class="text-end">'+money(x.credit_used)+'</td></tr>').join('');
 $('returnCreditTotal').textContent='Original Invoice Return Adjusted: '+money(prior.same_invoice_return_adjustment||0)+' | Earlier Return Credit Used: '+money(prior.previous_invoice_return_credit_used||0)+' | Other Credit: '+money(prior.other_credit_used)+' | Receipts: '+money(prior.receipt_used)+' | Invoice Outstanding: '+money(Math.max(0,Number(inv.grand_total)-Number(prior.total_settled)));
}if(Number(inv.status)===2&&[4,5].includes(Number(inv.document_type))){
try{const ewayRes=await App.api('api/eway-bills.php?action=capabilities');if(ewayRes.data?.permissions?.create){$('ewayLink').hidden=false;$('ewayLink').href='eway-bill-form.php?invoice_ref='+encodeURIComponent(ref);}}catch(e){}
}if(d.permissions?.edit&&[0,1,2].includes(Number(inv.status))){$('editLink').hidden=false;$('editLink').href='sales.php?ref='+encodeURIComponent(ref);}if(d.permissions?.print){$('printButton').hidden=false;$('printButton').addEventListener('click',()=>openSalesPrintOptions());}window.lucide?.createIcons();if(new URLSearchParams(location.search).get('print')==='1'&&d.permissions?.print){setTimeout(openSalesPrintOptions,150);}}
load().catch(e=>{$('msg').textContent=e.message;$('msg').hidden=false;});window.lucide?.createIcons();})();
</script></body></html>
