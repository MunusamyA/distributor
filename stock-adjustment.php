<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Stock Adjustments';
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
            <script src="assets/js/datatable.js"></script>
            <script src="assets/js/global-select.js"></script>
            <script src="assets/js/validation.js"></script>
            <div class="page-head" id="saPageHead">
                <div><h1>Stock Adjustments</h1></div>
                <button type="button" id="saNew" class="btn btn-primary" hidden><i data-lucide="plus"></i> New Adjustment</button>
            </div>
            <div id="saStatus" role="status" class="mb-2" aria-live="polite"></div>
            <div class="card mb-3" id="saEntry" hidden>
                <form id="saForm" novalidate>
                    <div class="card-header"><h2>New Stock Adjustment</h2></div>
                    <div class="card-body">
                        <div class="row row-cols-1 row-cols-md-3 g-3 mb-3">
                            <div class="col"><div class="field"><label for="saDate">Date</label><input id="saDate" class="form-control" readonly></div></div>
                            <div class="col"><div class="field"><label for="saReason">Reason</label><select id="saReason" class="form-select" required data-global-select><option>Physical stock mismatch</option><option>Damaged stock</option><option>Expired stock</option><option>Missing stock</option><option>Excess stock</option><option>Other</option></select></div></div>
                            <div class="col"><div class="field"><label for="saRemarks">Remarks</label><input id="saRemarks" maxlength="500" class="form-control" placeholder="Remarks"></div></div>
                        </div>
                        <div class="table-scroll">
                            <table class="data-table" id="saItems">
                                <thead><tr><th>Product</th><th>Type</th><th id="saBatchHeading">Batch</th><th>Qty (Primary / Secondary)</th><th>System Stock</th><th>Difference</th><th>Final Stock</th><th>Action</th></tr></thead>
                                <tbody id="saRows"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer d-flex gap-2 flex-wrap justify-content-end">
                        <div class="d-flex gap-2 flex-wrap"><button type="button" id="saClose" class="btn btn-outline-secondary">Close</button><button type="submit" id="saPost" class="btn btn-primary"><i data-lucide="check"></i> Post Adjustment</button></div>
                    </div>
                </form>
            </div>
            <div class="card" id="saHistoryCard">
                <div class="card-body">
                    <div class="row row-cols-1 row-cols-md-3 g-3">
                        <div class="col"><div class="field mb-0"><label for="saSearch">Search</label><input id="saSearch" class="form-control" placeholder="Adjustment, reason, user..."></div></div>
                        <div class="col"><div class="field mb-0"><label for="saFrom">From Date</label><input type="date" id="saFrom" class="form-control"></div></div>
                        <div class="col"><div class="field mb-0"><label for="saTo">To Date</label><input type="date" id="saTo" class="form-control"></div></div>
                    </div>
                </div>
                <div class="table-scroll"><table class="display data-table" id="saHistory"><thead><tr><th>Adjustment No.</th><th>Date</th><th>Reason</th><th>Products</th><th>Created By</th><th>Status</th><th>Actions</th></tr></thead><tbody></tbody></table></div>
                <div class="card-body text-muted small">Latest 500 records within the selected dates.</div>
            </div>
            <div class="card mt-3" id="saDetail" hidden>
                <div class="card-header d-flex justify-content-between align-items-center gap-2"><h2 id="saDetailTitle"></h2><div id="saDetailActions" class="d-flex gap-2"><button type="button" id="saPrint" class="btn btn-outline-secondary" hidden><i data-lucide="printer"></i> Print</button><button type="button" id="saDetailClose" class="btn btn-outline-secondary">Close</button></div></div>
                <div class="card-body"><p id="saDetailMeta"></p><div class="table-scroll"><table class="data-table"><thead><tr><th>Product</th><th>Lot</th><th>Before</th><th>Change</th><th>After</th></tr></thead><tbody id="saDetailRows"></tbody></table></div></div>
            </div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script>
(()=>{'use strict';const $=id=>document.getElementById(id),esc=x=>String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c])),num=x=>Number(x||0),fmt=x=>num(x).toLocaleString('en-IN',{maximumFractionDigits:3}),api=(action,extra={})=>App.api('api/stock-adjustment.php?'+new URLSearchParams({action,...extra})),post=(action,extra)=>App.api('api/stock-adjustment.php',{method:'POST',body:{action,...extra}});let opts={},rows=[],history=[],saving=false,token='',table=null,historySeq=0,searchTimer=null;const allowed=id=>(opts.actions||[]).map(Number).includes(id);const message=(s,error=false)=>{$('saStatus').textContent=s;$('saStatus').className=error?'alert alert-danger':'mb-2';};const uid=()=>Array.from(crypto.getRandomValues(new Uint8Array(16)),x=>x.toString(16).padStart(2,'0')).join('');
function scope(r){return r.choice.value==='auto'?num(r.info?.total):num(r.info?.lots.find(l=>l.ref===r.choice.value)?.stock_qty);}
function entered(r){return r.primary.value.trim()!==''||(!r.secondary.disabled&&r.secondary.value.trim()!=='');}
function delta(r){if(!r.info||!entered(r))return null;const q=num(r.primary.value)*num(r.info.conversion||1)+(r.secondary.disabled?0:num(r.secondary.value));return Math.round((r.mode.value==='count'?q-scope(r):r.mode.value==='increase'?q:-q)*1000)/1000;}
function batchVisible(){return Boolean(opts.show_batch)||['Expired stock','Damaged stock'].includes($('saReason').value);}
function update(r){
 const selected=Boolean(r.product.value),ready=Boolean(r.info),showLot=batchVisible();
 $('saBatchHeading').hidden=!showLot;r.lotArea.hidden=!showLot;r.priceCell.colSpan=showLot?8:7;
 r.mode.disabled=!ready;r.primary.disabled=!ready;r.secondary.disabled=!ready||!r.info.secondary;r.secondary.hidden=!ready||!r.info.secondary;
 const canPick=ready&&showLot&&r.mode.value!=='increase';r.choice.disabled=!canPick;if(!canPick)r.choice.value='auto';
 const d=delta(r),b=scope(r),unit=r.info?.secondary||r.info?.primary||'',stock=v=>fmt(v)+' '+unit;
 r.current.textContent=ready?stock(b):'—';r.change.textContent=d===null?'—':(d>0?'+':'')+stock(d);r.change.classList.toggle('text-danger',d!==null&&d<0);r.change.classList.toggle('text-success',d!==null&&d>0);r.after.textContent=ready?stock(d===null?b:b+d):'—';
 const needsPrice=ready&&d!==null&&d>0;r.price.hidden=!needsPrice;r.expiry.closest('.col').hidden=!r.info?.track_expiry;
 for(const f of r.price.querySelectorAll('input')){f.disabled=!needsPrice||(f===r.expiry&&!r.info?.track_expiry);f.required=!f.disabled;f.closest('.field')?.classList.toggle('is-required',f.required);}
 r.primary.placeholder=r.info?.primary||'Qty';r.secondary.placeholder=r.info?.secondary||'Qty';r.primary.setAttribute('aria-label',r.info?.primary||'Primary quantity');r.secondary.setAttribute('aria-label',r.info?.secondary||'Secondary quantity');
 r.cost.placeholder=r.info?'Cost / '+r.info.primary:'Cost';r.mrp.placeholder=r.info?'MRP / '+r.info.primary:'MRP';r.rateHint.textContent=r.info?'Cost excl. GST; selling rates per '+r.info.primary+' ('+(r.info.tax_type===1?'incl. GST':'excl. GST')+')':'';
 r.remove.hidden=!selected;[r.mode,r.choice].forEach(f=>f._globalSelect?.refresh());
}
function clearRowPanels(r){[r.product,r.mode,r.choice].forEach(f=>{const g=f._globalSelect;if(g){g.close(false);g.panel.remove();}});}
function removeRow(r){r.seq++;clearRowPanels(r);rows=rows.filter(x=>x!==r);r.el.remove();r.price.remove();}
function ensureBlank(){const empty=rows.filter(r=>!r.product.value);if(rows.filter(r=>r.product.value).length>=50){empty.forEach(removeRow);return;}const keep=empty[empty.length-1];empty.filter(r=>r!==keep).forEach(removeRow);if(!keep)addRow();else if(rows[rows.length-1]!==keep){rows=rows.filter(r=>r!==keep);rows.push(keep);$('saRows').append(keep.el,keep.price);}}
function addRow(){const el=document.createElement('tr'),price=document.createElement('tr');price.hidden=true;
 const col=(label,content)=>`<div class="col"><div class="field mb-0"><label>${label}</label>${content}</div></div>`;
 const decimal=(cls,places,placeholder='')=>`<input type="text" inputmode="decimal" class="form-control ${cls}" data-validation="decimal" data-decimal-places="${places}" data-regex="^[0-9]{1,10}(?:[.][0-9]{1,${places}})?$" placeholder="${placeholder}" autocomplete="off" aria-label="${placeholder||cls}">`;
 el.innerHTML=`<td><select class="form-select form-select-sm sa-p" data-global-select data-placeholder="Select Product" aria-label="Product"><option value="">Select Product</option>${(opts.products||[]).map(p=>`<option value="${esc(p.ref)}">${esc(p.product_code+' · '+p.product_name)}</option>`).join('')}</select></td>
 <td><select class="form-select form-select-sm sa-mode" data-global-select aria-label="Adjustment type"><option value="count">Physical Count</option><option value="increase">Increase</option><option value="decrease">Decrease</option></select></td>
 <td class="sa-lot-area"><select class="form-select form-select-sm sa-lot" data-global-select aria-label="Batch"><option value="auto">Auto</option></select></td>
 <td><div class="input-group input-group-sm flex-nowrap">${decimal('sa-a',3,'Qty')}${decimal('sa-s',3,'Qty')}</div></td>
 <td><strong class="sa-current">—</strong></td><td><strong class="sa-change">—</strong></td><td><strong class="sa-after">—</strong></td><td class="text-end"><button type="button" class="table-icon-action delete sa-remove" title="Remove product" aria-label="Remove product" hidden><i data-lucide="trash-2"></i></button></td>`;
 price.className='sa-price';price.innerHTML=`<td colspan="8"><div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3">${col('Confirmed cost',decimal('sa-cost',4,'Cost'))}${col('MRP',decimal('sa-mrp',2,'MRP'))}${col('Expiry','<input class="form-control sa-expiry" type="date">')}${(opts.sales_types||[]).map(t=>col(esc(t.seller_type_name),`<input class="form-control sa-rate" data-type="${esc(t.id)}" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" data-regex="^[0-9]{1,10}(?:[.][0-9]{1,2})?$" autocomplete="off">`)).join('')}</div><div class="text-muted small sa-ratehint mt-2"></div></td>`;
 const q=s=>el.querySelector(s),pq=s=>price.querySelector(s),r={el,product:q('.sa-p'),mode:q('.sa-mode'),choice:q('.sa-lot'),lotArea:q('.sa-lot-area'),primary:q('.sa-a'),secondary:q('.sa-s'),current:q('.sa-current'),change:q('.sa-change'),after:q('.sa-after'),remove:q('.sa-remove'),price,priceCell:pq('td'),cost:pq('.sa-cost'),mrp:pq('.sa-mrp'),expiry:pq('.sa-expiry'),rateHint:pq('.sa-ratehint'),info:null,seq:0};
 rows.push(r);$('saRows').append(el,price);[r.product,r.mode,r.choice].forEach(f=>GlobalSelect.init(f));Validation.init(el);Validation.init(price);if(window.lucide)lucide.createIcons();
 r.product.addEventListener('change',()=>{if(!r.product.value){removeRow(r);ensureBlank();return;}loadStock(r);ensureBlank();});[r.mode,r.choice].forEach(e=>e.addEventListener('change',()=>update(r)));[r.primary,r.secondary].forEach(e=>e.addEventListener('input',()=>update(r)));r.remove.onclick=()=>{if(saving)return;removeRow(r);ensureBlank();};update(r);
}
async function loadStock(r){const seq=++r.seq,ref=r.product.value;r.info=null;r.primary.value=r.secondary.value='';r.choice.innerHTML='<option value="auto">Auto</option>';r.cost.value=r.mrp.value=r.expiry.value='';r.price.querySelectorAll('.sa-rate').forEach(f=>f.value='');update(r);if(!ref)return;try{const result=await api('stock',{product_ref:ref});if(seq!==r.seq)return;r.info=result.data;r.choice.innerHTML='<option value="auto">Auto</option>'+r.info.lots.map(l=>`<option value="${esc(l.ref)}">${esc(l.batch_no+' · '+fmt(l.stock_qty)+(l.expiry_date?' · '+l.expiry_date:''))}</option>`).join('');update(r);}catch(e){if(seq===r.seq)message(e.message,true);}}
function initHistory(){
const safeExport=v=>typeof v==='string'&&/^[\s]*[=+@-]|^[\t\r\n]/.test(v)?"'"+v:v;
const exportOptions={columns:[0,1,2,3,4,5],orthogonal:'export',format:{body:(data)=>safeExport(data)}};
const renderText=(data,type)=>type==='display'?esc(data):String(data??'');
const buttons=[['copyHtml5','Copy'],['csvHtml5','CSV'],['excelHtml5','Excel'],['pdfHtml5','PDF'],['print','Print']].map(([extend,text],i)=>({extend,text,title:'Stock Adjustments',exportOptions:extend==='print'?{...exportOptions,format:{body:data=>esc(data)}}:exportOptions,action:function(...args){if(!allowed(i+5))return;const fn=jQuery.fn.dataTable.ext.buttons[extend].action;return fn.apply(this,args);}}));
table=AppDataTable.init('#saHistory',{serverSide:false,searching:true,appSearch:false,pageLength:10,autoWidth:false,order:[],data:[],buttons,columns:[
{data:'number',render:renderText},{data:'adjustment_date',render:renderText},{data:'reason',render:renderText},{data:'products',className:'text-end',render:renderText},{data:'actor',render:renderText},
{data:'status',render:(v,t)=>t==='display'?`<span class="badge ${Number(v)?'success':'danger'}">${Number(v)?'Posted':'Cancelled'}</span>`:Number(v)?'Posted':'Cancelled'},
{data:null,orderable:false,searchable:false,render:(r,t)=>t==='display'?`<div class="table-action-icons"><button type="button" class="table-icon-action view" data-view="${esc(r.ref)}" title="View" aria-label="View"><i data-lucide="eye"></i></button>${Number(r.status)&&allowed(14)?`<button type="button" class="table-icon-action delete" data-cancel="${esc(r.ref)}" title="Cancel" aria-label="Cancel"><i data-lucide="x-circle"></i></button>`:''}</div>`:''}],drawCallback:()=>{if(window.lucide)lucide.createIcons();}});
if(table){AppDataTable.applyExportPermissions(table,opts.actions||[]);AppDataTable.hideLoader(table);}
}
async function loadHistory(){const seq=++historySeq;if(table)AppDataTable.showLoader(table);try{const from=$('saFrom').value,to=$('saTo').value;if(from&&to&&from>to)throw Error('From Date must not be after To Date.');const result=await api('list',{from,to});if(seq!==historySeq)return;history=result.data.rows||[];if(table)table.clear().rows.add(history).draw(false);}catch(e){if(seq===historySeq)message(e.message,true);}finally{if(seq===historySeq&&table)AppDataTable.hideLoader(table);}}
async function view(r){try{const d=(await api('detail',{ref:r.ref})).data;$('saDetailTitle').textContent=d.number+' · '+(Number(d.status)?'Posted':'Cancelled');$('saDetailMeta').textContent=[d.date,d.reason,d.actor,d.remarks].filter(Boolean).join(' · ');$('saDetailRows').innerHTML=d.items.map(i=>`<tr><td>${esc(i.product_name)}</td><td>${esc(i.batch_no||'Legacy')}</td><td>${fmt(i.stock_before)} ${esc(i.stock_unit)}</td><td>${fmt(i.qty_change)}</td><td>${fmt(i.stock_after)}</td></tr>`).join('');$('saDetail').hidden=false;$('saDetail').scrollIntoView({block:'nearest'});}catch(e){message(e.message,true);}}
$('saNew').onclick=()=>{if(!$('saEntry').hidden)return;token=uid();rows.forEach(clearRowPanels);rows=[];$('saRows').innerHTML='';$('saRemarks').value='';Validation.clearForm($('saForm'));$('saEntry').hidden=false;addRow();};$('saClose').onclick=()=>{if(!saving)$('saEntry').hidden=true;};$('saReason').onchange=()=>{$('saRemarks').required=$('saReason').value==='Other';$('saRemarks').closest('.field').classList.toggle('is-required',$('saRemarks').required);rows.forEach(update);};$('saDetailClose').onclick=()=>$('saDetail').hidden=true;$('saPrint').onclick=()=>{if(!allowed(9))return;const ids=['saPageHead','saStatus','saEntry','saHistoryCard','saDetailActions'],states=ids.map(id=>$(id).hidden);ids.forEach(id=>$(id).hidden=true);try{window.print();}finally{ids.forEach((id,i)=>$(id).hidden=states[i]);}};$('saHistory').addEventListener('click',async e=>{const v=e.target.closest('[data-view]'),c=e.target.closest('[data-cancel]');if(v){const r=history.find(r=>r.ref===v.dataset.view);if(r)view(r);}if(c&&allowed(14)&&confirm('Reverse this posted adjustment?')){c.disabled=true;try{await post('cancel',{ref:c.dataset.cancel});message('Adjustment reversed.');await loadHistory();}catch(err){message(err.message,true);c.disabled=false;}}});
$('saForm').addEventListener('submit',async event=>{event.preventDefault();if(saving||!allowed(2)||!allowed(11))return;try{if(!Validation.validateForm($('saForm')))return;const activeRows=rows.filter(r=>r.product.value);if(!activeRows.length)throw Error('Select a product.');const items=activeRows.map(r=>{if(!r.info||!r.product.value)throw Error('Select product and wait for stock.');if(!entered(r)){r.primary.focus();throw Error('Enter quantity for every selected product.');}if([r.primary,r.secondary].some(f=>!f.disabled&&!Validation.validateField(f)))throw Error('Invalid quantity.');if(delta(r)===0||scope(r)+delta(r)<0)throw Error('Invalid adjustment quantity.');return {product_ref:r.product.value,snapshot:r.info.snapshot,mode:r.mode.value,batch_ref:r.choice.value,primary:r.primary.value,secondary:r.secondary.disabled?'':r.secondary.value,cost:r.cost.value,mrp:r.mrp.value,expiry:r.expiry.value,prices:Object.fromEntries([...r.price.querySelectorAll('.sa-rate')].map(f=>[f.dataset.type,f.value]))};});if(new Set(items.map(i=>i.product_ref)).size!==items.length)throw Error('Use one row per product in an adjustment.');const zeroCount=activeRows.some(r=>r.mode.value==='count'&&scope(r)+delta(r)===0);if(!confirm(zeroCount?'One or more physical counts will reduce the selected stock to zero. Confirm posting these adjustments?':'Post these stock adjustments?'))return;saving=true;$('saPost').disabled=true;const result=await post('post',{request_token:token,reason:$('saReason').value,remarks:$('saRemarks').value,items});message(result.data.number+' posted.');$('saEntry').hidden=true;await loadHistory();}catch(e){message(e.message,true);}finally{saving=false;$('saPost').disabled=false;}});
$('saSearch').addEventListener('input',()=>{clearTimeout(searchTimer);searchTimer=setTimeout(()=>{if(table)table.search($('saSearch').value).draw();},250);});
['saFrom','saTo'].forEach(id=>$(id).addEventListener('change',loadHistory));
(async()=>{if(!App.requireAuth())return;try{opts=(await api('options')).data;$('saDate').value=opts.date;$('saNew').hidden=!(allowed(2)&&allowed(11));initHistory();$('saPrint').hidden=!allowed(9);await loadHistory();}catch(e){message(e.message,true);}})();})();

</script>
</body>
</html>
