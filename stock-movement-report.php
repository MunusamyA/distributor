<?php
/** Standalone report page using the original Customer Master UI conventions. */
require_once __DIR__ . '/include/web-config.php';
$reportSlug = 'stock-movement-report';
$pageTitle = 'Stock Movement Report';
$kpiCards = [
  ['key'=>'records', 'label'=>'Movement Records', 'icon'=>'list', 'color'=>'blue', 'type'=>'count'],
  ['key'=>'quantity_in', 'label'=>'Stock In (Base Qty)', 'icon'=>'package-plus', 'color'=>'green', 'type'=>'qty'],
  ['key'=>'quantity_out', 'label'=>'Stock Out (Base Qty)', 'icon'=>'package-minus', 'color'=>'orange', 'type'=>'qty'],
  ['key'=>'net_quantity', 'label'=>'Net Movement', 'icon'=>'boxes', 'color'=>'teal', 'type'=>'qty']
];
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

   <div class="page-head">
    <div><h1><?php echo web_h($pageTitle); ?></h1>
     <p>Live transactions and summaries for your permitted branch.</p>
    </div>

   </div>

   <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3" id="reportKpis" aria-live="polite">
    <?php foreach ($kpiCards as $kpi): ?>
    <div class="col"><div class="card h-100"><div class="card-body">
     <div class="d-flex align-items-center gap-3">
      <span class="kpi-icon <?php echo web_h($kpi['color']); ?>" aria-hidden="true"><i data-lucide="<?php echo web_h($kpi['icon']); ?>"></i></span>
      <div style="min-width:0;flex:1">
       <div class="kpi-label"><?php echo web_h($kpi['label']); ?></div>
       <div class="kpi-value rp-stat-value" data-kpi-key="<?php echo web_h($kpi['key']); ?>" data-kpi-format="<?php echo web_h($kpi['type']); ?>">—</div>
      </div>
     </div>
    </div></div></div>
    <?php endforeach; ?>
   </div>

   <div class="alert alert-danger mb-3" id="rpError" role="alert" hidden></div>

   <div class="card table-card mb-3">
    <div class="card-header d-block">
     <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 align-items-end">
      <div class="col"><div class="field mb-0"><label for="rpSearch">Search</label><input id="rpSearch" type="search" autocomplete="off" class="form-control" placeholder="Document, product, party…"></div></div>
      <div class="col"><div class="field mb-0"><label for="rpFrom">From Date</label><input id="rpFrom" type="date" class="form-control"></div></div>
      <div class="col"><div class="field mb-0"><label for="rpTo">To Date</label><input id="rpTo" type="date" class="form-control"></div></div>
      <?php if (in_array($reportSlug, ['gst-report','hsn-report'], true)): ?>
      <div class="col"><div class="field mb-0"><label for="rpTax">GST / Non-GST (Ctrl+Shift+U)</label><select id="rpTax" class="form-select" data-global-select data-placeholder="All Transactions"><option value="all">All Transactions</option><option value="gst">GST</option><option value="nongst">Non-GST</option></select></div></div>
      <?php endif; ?>
      <?php if (in_array($reportSlug, ['stock-movement-report','product-wise-report'], true)): ?>
      <div class="col"><div class="field mb-0"><label for="rpProduct">Product</label><select id="rpProduct" class="form-select" data-global-select data-placeholder="All Products"><option value="">All Products</option></select></div></div>
      <?php endif; ?>
      <?php if ($reportSlug === 'account-report'): ?>
      <div class="col"><div class="field mb-0"><label for="rpAccount">Account</label><select id="rpAccount" class="form-select" data-global-select data-placeholder="All Accounts"><option value="">All Accounts</option></select></div></div>
      <?php endif; ?>
     </div>
     <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
      <div class="small text-secondary"><span id="rpCountDescription">Loading report…</span><span id="rpNote" class="ms-2"></span></div>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="rpRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
     </div>
    </div>
    <div class="table-scroll"><table id="rpTable" class="display data-table" style="width:100%"><thead><tr id="rpTableHead"></tr></thead></table></div>
   </div>
   <div class="card table-card mb-3">
    <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
     <div><h2>Stock Reconciliation</h2><p>Current stock against all recorded movements. Product filter applies; date filters do not.</p></div>
     <button type="button" id="reconLoad" class="btn btn-outline-secondary btn-sm"><i data-lucide="refresh-cw"></i> Check Stock</button>
    </div>
    <div class="card-body"><div id="reconSummary" role="status">Select Check Stock to verify current balances.</div></div>
    <div class="table-scroll"><table id="reconTable" class="display data-table" style="width:100%"><thead><tr><th>Product</th><th>Batch / Source</th><th>Unit</th><th>Ledger Qty</th><th>Stored Qty</th><th>Difference</th><th>Status</th></tr></thead></table></div>
   </div>
   <?php if (in_array($reportSlug, ['hsn-report','product-wise-report'], true)): ?>
   <div class="card table-card mb-3">
    <div class="card-header"><div><h2><?php echo $reportSlug === 'hsn-report' ? 'HSN / GST Rate Breakdown' : 'Product Breakdown'; ?></h2><p>Grouped values use the current report filters.</p></div></div>
    <div class="table-scroll"><table id="rpBreakdown" class="display data-table" style="width:100%"><thead id="rpBreakdownHead"></thead><tbody id="rpBreakdownBody"></tbody></table></div>
   </div>
   <?php endif; ?>
  </section>
  <?php require __DIR__ . '/include/footer.php'; ?>
 </main>
</div>
<script>window.DISTRIBUTOR_REPORT = <?php echo json_encode(['slug'=>$reportSlug,'title'=>$pageTitle], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT); ?>;</script>
<script>
(function ($) {
    'use strict';
    var config = window.DISTRIBUTOR_REPORT;
    if (!config) return;
    var url = 'api/reports.php?report=' + encodeURIComponent(config.slug);
    var fields = {}, permitted = [], table = null, searchTimer = null;
    // Reuse the same GlobalSelect widget as Customer List; no new JS files.
    var taxSelect = $('#rpTax').length ? GlobalSelect.init('#rpTax', {placeholder:'All Transactions'}) : null;
    var productSelect = $('#rpProduct').length ? GlobalSelect.init('#rpProduct', {placeholder:'All Products'}) : null;
    var accountSelect = $('#rpAccount').length ? GlobalSelect.init('#rpAccount', {placeholder:'All Accounts'}) : null;
    var $id = function (id) { return $('#' + id); };
    function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
    function iconify() { if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons(); }
    function money(value) {
        var n = Number(value);
        if (value == null || !Number.isFinite(n)) return '—';
        return (n < 0 ? '-₹' : '₹') + Math.abs(n).toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2});
    }
    function amount(value) {
        var n = Number(value);
        return value == null || !Number.isFinite(n) ? '—' : n.toLocaleString('en-IN', {maximumFractionDigits:3});
    }
    function showError(error) {
        $id('rpError').text((error && (error.message || (error.responseJSON && error.responseJSON.message))) || 'Unable to load report.').prop('hidden',false);
    }
    function clearError() { $id('rpError').prop('hidden',true).text(''); }
    function filters() {
        var q = new URLSearchParams();
        q.set('date_from', $id('rpFrom').val() || '');
        q.set('date_to', $id('rpTo').val() || '');
        q.set('tax_mode', $id('rpTax').val() || 'all');
        q.set('product_id', $id('rpProduct').val() || '0');
        q.set('account_id', $id('rpAccount').val() || '0');
        q.set('q', $id('rpSearch').val() || '');
        return q;
    }
    function updatePermissions(actions) {
        permitted = (actions || []).map(Number);
        if (table && window.AppDataTable) AppDataTable.applyExportPermissions(table, permitted);
    }
    function updateKpis(summary, count) {
        summary = summary || {};
        var values = Object.assign({records:Number(count || 0)},summary);
        if (summary.money_in != null && summary.money_out != null) values.net_cash = Number(summary.money_in)-Number(summary.money_out);
        if (summary.cgst != null && summary.sgst != null) values.combined_cgst_sgst = Number(summary.cgst)+Number(summary.sgst);
        if (summary.quantity_in != null && summary.quantity_out != null) values.net_quantity = Number(summary.quantity_in)-Number(summary.quantity_out);
        $('#reportKpis .rp-stat-value').each(function () {
            var key = this.dataset.kpiKey, fmt = this.dataset.kpiFormat, v = values[key];
            if (config.slug === 'stock-movement-report' && ['quantity_in','quantity_out','net_quantity'].indexOf(key) !== -1 && !$id('rpProduct').val()) {
                this.textContent = 'Select product';
                return;
            }
            this.textContent = fmt === 'count' ? amount(v) : fmt === 'qty' ? amount(v) : money(v);
        });
    }
    function populateOptions(data) {
        fields = data.fields || {};
        $id('rpNote').text(data.note || '');
        if (productSelect) productSelect.setOptions((data.products || []).map(function(p) {
            return {value:String(p.id),text:p.product_name};
        }), '');
        if (accountSelect) accountSelect.setOptions((data.accounts || []).map(function(a) {
            return {value:String(a.id),text:a.account_name};
        }), '');
        Object.keys(fields).forEach(function(k) { $id('rpTableHead').append($('<th>').text(fields[k])); });
        updatePermissions(data.allowed_actions || []);
    }
    function breakdown(rows) {
        if (!$id('rpBreakdown').length) return;
        var isHSN = config.slug === 'hsn-report';
        var keys = isHSN ? ['hsn','gst_rate','direction','documents','quantity','taxable','cgst','sgst','igst'] : ['product','transactions','net_sales_qty','sales_value','net_purchase_value'];
        var names = isHSN ? ['HSN','GST %','Direction','Rows','Base Qty','Taxable','CGST','SGST','IGST'] : ['Product','Entries','Net Sold Qty','Net Sales','Net Purchases'];
        var $head = $id('rpBreakdownHead').empty().append($('<tr>'));
        names.forEach(function(n) { $head.find('tr').append($('<th>').text(n)); });
        var $body = $id('rpBreakdownBody').empty();
        (rows || []).forEach(function(r) {
            var $row = $('<tr>');
            keys.forEach(function(k) {
                var v = r[k];
                var numeric = ['taxable','cgst','sgst','igst','sales_value','net_purchase_value'].indexOf(k) >= 0;
                $row.append($('<td>').toggleClass('text-end',numeric).text(v == null ? '—' : (numeric ? money(v) : String(v))));
            });
            $body.append($row);
        });
        if (!rows || !rows.length) $body.append($('<tr>').append($('<td>').attr('colspan',keys.length).text('No matching records.')));
    }
    function columns() {
        var monetary = /^(taxable|cgst|sgst|igst|gross|returned|settled|balance|money_in|money_out|sales|sales_returns|purchases|purchase_returns|collections|supplier_paid|customer_refunds|purchase_value|purchase_return_value|gross_profit|cost|profit)$/;
        var numeric = /^(quantity|quantity_in|quantity_out)$/;
        return Object.keys(fields).map(function (key) {
            return {
                data:key, defaultContent:'—', orderable:false, searchable:false,
                className: monetary.test(key) || numeric.test(key) ? 'text-end' : '',
                render:function(v,type) {
                    if (type !== 'display') return v == null ? '' : v;
                    if (v == null || v === '') return '—';
                    if (key==='balance' && config.slug==='stock-movement-report') return esc(amount(v));
                    if (monetary.test(key)) return esc(money(v));
                    if (numeric.test(key)) return esc(amount(v));
                    if (['kind','tax_label','direction'].indexOf(key) !== -1) return '<span class="badge primary">' + esc(v) + '</span>';
                    return esc(v);
                }
            };
        });
    }
    function reload() { if (table) table.ajax.reload(null,true); }
    // Export via the existing authenticated report API, but render the actions
    // inside AppDataTable's ordinary export toolbar (same as Customer List).
    function downloadReport(format) {
        var required = {csv:6, excel:7, pdf:8, print:9};
        if (permitted.indexOf(required[format]) === -1) return;
        var q = filters();
        if (q.get('date_from') && q.get('date_to') && q.get('date_from') > q.get('date_to')) {
            showError(new Error('From Date must be on or before To Date.'));
            return;
        }
        q.set('format',format);
        var popup = ['print','pdf'].indexOf(format) !== -1 ? window.open('','_blank') : null;
        if (['print','pdf'].indexOf(format) !== -1 && !popup) {
            showError(new Error('Allow pop-ups for Print / PDF.'));
            return;
        }
        clearError();
        App.api(url+'&'+q.toString(),{responseType:'blob'}).then(function(blob){
            var href=URL.createObjectURL(blob);
            if (popup) popup.location.replace(href);
            else {
                var a=document.createElement('a');
                a.href=href;
                a.download=config.slug+'_'+new Date().toISOString().slice(0,10)+'.csv';
                document.body.appendChild(a);a.click();a.remove();
            }
            window.setTimeout(function(){URL.revokeObjectURL(href);},120000);
        }).catch(function(e){if(popup)popup.close();showError(e);});
    }
    function setupTable() {
        if (!window.AppDataTable || !window.AppDataTable.init) { showError(new Error('DataTable component could not be loaded.')); return; }
        table = AppDataTable.init('#rpTable', {
            serverSide:true, processing:true, searching:false, ordering:false, appSearch:false,
            pageLength:10, autoWidth:false, scrollX:false, columns:columns(),
            buttons: [
                {extend:'copyHtml5',text:'Copy',title:config.title,
                    exportOptions:{modifier:{page:'current'}}},
                {extend:'csvHtml5',text:'CSV',title:config.title,
                    action:function(){downloadReport('csv');}},
                {extend:'excelHtml5',text:'Excel',title:config.title,
                    action:function(){downloadReport('excel');}},
                {extend:'pdfHtml5',text:'PDF',title:config.title,
                    action:function(){downloadReport('pdf');}},
                {extend:'print',text:'Print',title:config.title,
                    action:function(){downloadReport('print');}}
            ],
            ajax:function(req, callback) {
                var qs = filters();
                if (qs.get('date_from') && qs.get('date_to') && qs.get('date_from') > qs.get('date_to')) {
                    showError(new Error('From Date must be on or before To Date.'));
                    callback({draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});
                    return;
                }
                qs.set('page', Math.floor(req.start/Math.max(1,req.length)) + 1);
                qs.set('page_size', req.length);
                App.api(url + '&' + qs.toString()).then(function(res) {
                    var data = res.data || {};
                    clearError();
                    updatePermissions(data.allowed_actions || []);
                    updateKpis(data.summary || {}, data.total || 0);
                    breakdown(data.breakdown || []);
                    $id('rpCountDescription').text(Number(data.total || 0).toLocaleString('en-IN') + ' matching records');
                    callback({draw:req.draw,recordsTotal:Number(data.total || 0),recordsFiltered:Number(data.total || 0),data:data.rows || []});
                    window.setTimeout(iconify,0);
                }).catch(function(e) {
                    showError(e);
                    callback({draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});
                    $id('rpCountDescription').text('Unable to load report');
                });
            },
            drawCallback:iconify
        });
    }
    var reconTable=null,reconSeq=0;
    function loadReconciliation(){
        var seq=++reconSeq, pid=$id('rpProduct').val()||'0';
        $id('reconSummary').text('Checking current stock…');
        if(reconTable)reconTable.clear().draw();
        App.api(url+'&reconciliation=1&product_id='+encodeURIComponent(pid)).then(function(res){
            if(seq!==reconSeq)return;
            var data=res.data||{}, summary=data.summary||{};
            if(!reconTable){
                reconTable=AppDataTable.init('#reconTable',{serverSide:false,processing:false,searching:true,appSearch:false,pageLength:10,ordering:false,autoWidth:false,data:[],buttons:[],columns:['product','batch','unit','journal_qty','stored_qty','difference','status'].map(function(key){return {data:key,defaultContent:'—',render:function(v,type){if(type!=='display')return v==null?'':v;return esc(v==null?'—':v);}};})});
            }
            reconTable.clear().rows.add(data.rows||[]).draw();
            $id('reconSummary').text((summary.issues||0)+' issues · '+(summary.matched||0)+' matched batches · '+(summary.journal_only||0)+' journal-only balances (no separate stored quantity).');
        }).catch(function(e){if(seq===reconSeq)$id('reconSummary').text(e.message||'Unable to check stock.');});
    }
    $id('reconLoad').on('click',loadReconciliation);
    $id('rpProduct').on('change',function(){if(reconTable)loadReconciliation();else{++reconSeq;$id('reconSummary').text('Select Check Stock to verify current balances.');}});
    function initialize() {
        iconify();
        App.api(url + '&options=1').then(function(res) {
            populateOptions(res.data || {});
            setupTable();
            iconify();
        }).catch(function(e) {showError(e);$id('rpCountDescription').text('Unable to load report options');});
    }
    $('#rpFrom,#rpTo,#rpTax,#rpProduct,#rpAccount').on('change',reload);
    $('#rpSearch').on('input',function() { window.clearTimeout(searchTimer);searchTimer=window.setTimeout(reload,300); });
    $('#rpRefresh').on('click',function(){reload();iconify();});
    $(document).on('keydown',function(e){
        if (['gst-report','hsn-report'].indexOf(config.slug) < 0) return;
        if (e.ctrlKey && e.shiftKey && String(e.key).toLowerCase() === 'u') {
            e.preventDefault();
            var mode = $id('rpTax').val() || 'all';
            var next = mode === 'gst' ? 'nongst' : 'gst';
            if (taxSelect) taxSelect.selectValue(next);
        }
    });
    $(initialize);
})(jQuery);
</script>
</body>
</html>
