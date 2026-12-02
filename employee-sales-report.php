<?php
/**
 * Employee Sales Report — existing Distributor ERP report design.
 * Reuses the existing app layout, GlobalSelect and AppDataTable.
 * Data / branch-line permissions are enforced in api/employee-sales-report.php.
 * No new helper, function.php changes or database changes.
 */
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Employee Sales Report';
$kpiCards = [
    ['key'=>'invoices', 'label'=>'Sales Bills',    'icon'=>'receipt',     'color'=>'blue',   'type'=>'count'],
    ['key'=>'gross',    'label'=>'Sales Amount',   'icon'=>'wallet',      'color'=>'teal',   'type'=>'money'],
    ['key'=>'refunds',  'label'=>'Sales Returns',  'icon'=>'rotate-ccw',  'color'=>'orange', 'type'=>'money'],
    ['key'=>'net',      'label'=>'Net Sales',      'icon'=>'trending-up', 'color'=>'green',  'type'=>'money'],
];
?>
<!doctype html>
<html lang="en">
<head>
 <meta charset="utf-8">
 <meta name="viewport" content="width=device-width,initial-scale=1">
 <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
 <title><?php echo web_h($pageTitle); ?> · <?php echo web_h(app_name()); ?></title>
 <link rel="icon" type="image/png" sizes="32x32" href="/distributor/assets/images/favicon.ico?v=1">
 <link rel="shortcut icon" href="/distributor/assets/images/favicon.ico?v=1">
 <link rel="manifest" href="manifest.webmanifest?v=4">
 <?php render_frontend_config_script(); ?>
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
    <div>
     <h1><?php echo web_h($pageTitle); ?></h1>
     <p>Employee-wise Sales, Returns and customer visit coverage by selected date and distribution line.</p>
    </div>
   </div>

   <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3" id="reportKpis" aria-live="polite">
    <?php foreach ($kpiCards as $kpi): ?>
    <div class="col"><div class="card h-100"><div class="card-body">
     <div class="d-flex align-items-center gap-3">
      <span class="kpi-icon <?php echo web_h($kpi['color']); ?>" aria-hidden="true"><i data-lucide="<?php echo web_h($kpi['icon']); ?>"></i></span>
      <div style="min-width:0;flex:1">
       <div class="kpi-label"><?php echo web_h($kpi['label']); ?></div>
       <div class="kpi-value esr-stat-value" data-kpi-key="<?php echo web_h($kpi['key']); ?>" data-kpi-format="<?php echo web_h($kpi['type']); ?>">—</div>
      </div>
     </div>
    </div></div></div>
    <?php endforeach; ?>
   </div>


   <div class="card table-card mb-3">
    <div class="card-header d-block">
     <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-3 align-items-end">
      <div class="col"><div class="field mb-0"><label for="esrSearch">Search</label>
       <input id="esrSearch" type="search" autocomplete="off" class="form-control" placeholder="Invoice, customer, employee…"></div></div>
      <div class="col"><div class="field mb-0"><label for="esrFrom">From Date</label>
       <input id="esrFrom" type="date" class="form-control" value="<?php echo date('Y-m-d'); ?>"></div></div>
      <div class="col"><div class="field mb-0"><label for="esrTo">To Date</label>
       <input id="esrTo" type="date" class="form-control" value="<?php echo date('Y-m-d'); ?>"></div></div>
      <div class="col"><div class="field mb-0"><label for="esrLine">Distribution Line</label>
       <select id="esrLine" class="form-select" data-global-select data-placeholder="All Lines"><option value="">All Lines</option></select>
      </div></div>
      <div class="col"><div class="field mb-0"><label for="esrEmployee">Employee</label>
       <select id="esrEmployee" class="form-select" data-global-select data-placeholder="All Employees"><option value="">All Employees</option></select>
      </div></div>
      <div class="col"><div class="field mb-0"><label for="esrCustomer">Customer</label>
       <select id="esrCustomer" class="form-select" data-global-select data-placeholder="All Customers"><option value="">All Customers</option></select>
      </div></div>
     </div>
     <div class="form-check mt-3">
      <input type="checkbox" class="form-check-input" id="esrVisitsOnlyPending">
      <label for="esrVisitsOnlyPending" class="form-check-label">Show only customers with pending visits</label>
     </div>
     <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
      <div class="small text-secondary"><span id="esrCountDescription">Loading report…</span><span id="esrNote" class="ms-2"></span></div>
      <button type="button" class="btn btn-outline-secondary btn-sm" id="esrRefresh"><i data-lucide="refresh-cw"></i> Refresh</button>
     </div>
    </div>
   </div>

   <div class="card table-card mb-3">
    <div class="card-header"><div><h2>Employee &amp; Line Summary</h2><p>Totals are based on sales recorded by each employee and the original sales line.</p></div></div>
    <div class="table-scroll"><table class="display data-table" id="esrSummaryTable" style="width:100%">
     <thead><tr><th>Employee</th><th>Distribution Line</th><th>Sales Bills</th><th>Return Bills</th><th>Sales Amount</th><th>Returns</th><th>Net Sales</th></tr></thead>
     <tbody id="esrSummaryBody"><tr><td colspan="7">Loading…</td></tr></tbody>
    </table></div>
   </div>

   <div class="card table-card mb-3">
    <div class="card-header"><div><h2>Customer &amp; Line Summary</h2><p>Customer-wise totals across the selected employees and distribution lines.</p></div></div>
    <div class="table-scroll"><table class="display data-table" id="esrCustomerSummaryTable" style="width:100%">
     <thead><tr><th>Customer</th><th>Distribution Line</th><th>Sales Bills</th><th>Return Bills</th><th>Sales Amount</th><th>Returns</th><th>Net Sales</th></tr></thead>
     <tbody id="esrCustomerSummaryBody"><tr><td colspan="7">Loading…</td></tr></tbody>
    </table></div>
   </div>

   <div class="card table-card mb-3" id="esrVisitSection">
    <div class="card-header"><div>
     <h2>Customer Visit Status — Day-wise</h2>
     <p>Shows active customers by employee and distribution line. A customer counts as <strong>Visited</strong> only when a posted Sales bill exists for that date; otherwise, <strong>Pending Visit</strong> (or Upcoming for future dates). No manual marking or payment balances are involved.</p>
    </div></div>
    <div class="row row-cols-1 row-cols-sm-3 g-3 p-3" id="esrVisitKpis" aria-live="polite">
     <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Expected Visits</div><div id="esrPlannedVisits" class="kpi-value">—</div></div></div></div>
     <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Visited</div><div id="esrVisited" class="kpi-value">—</div></div></div></div>
     <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Pending Visits</div><div id="esrPendingVisits" class="kpi-value">—</div></div></div></div>
    </div>
    <div class="table-scroll"><table class="display data-table" id="esrVisitTable" style="width:100%">
     <thead><tr><th>Date</th><th>Customer</th><th>Mobile</th><th>Distribution Line</th><th>Employee</th><th>Status</th><th>Sale Bills</th></tr></thead>
    </table></div>
   </div>

   <div class="card table-card mb-3">
    <div class="card-header"><div><h2>Sales / Return Details</h2><p>Invoice and return records within the selected date range.</p></div></div>
    <div class="table-scroll"><table class="display data-table" id="esrTable" style="width:100%">
     <thead><tr><th>Date</th><th>Type</th><th>Document No.</th><th>Customer</th><th>Line</th><th>Employee</th><th>Sales Amount</th><th>Returns</th><th>Net Sales</th></tr></thead>
    </table></div>
   </div>
  </section>
  <?php require __DIR__ . '/include/footer.php'; ?>
 </main>
</div>
<script>
(function($) {
    'use strict';
    var endpoint = 'api/employee-sales-report.php';
    var allowedActions = [];
    var report = {rows:[], grouped:[], summary:{}, visit_rows:[], visit_summary:{}};
    var detailTable = null;
    var visitTable = null;
    var searchTimer = null;
    var pendingRequest = 0;
    var $id = function(id) { return $('#' + id); };
    var lineSelect = GlobalSelect.init('#esrLine', {placeholder:'All Lines'});
    var employeeSelect = GlobalSelect.init('#esrEmployee', {placeholder:'All Employees'});
    var customerSelect = GlobalSelect.init('#esrCustomer', {placeholder:'All Customers'});

    function escapeHtml(value) { return $('<div>').text(value == null ? '' : String(value)).html(); }
    function money(value) {
        var n = Number(value || 0);
        return (n < 0 ? '-₹' : '₹') + Math.abs(n).toLocaleString('en-IN', {minimumFractionDigits:2,maximumFractionDigits:2});
    }
    function count(value) { return Number(value || 0).toLocaleString('en-IN'); }
    function iconify() { if(window.lucide && typeof window.lucide.createIcons==='function') window.lucide.createIcons(); }
    // All report notifications use the ERP's existing three-second global toaster.
    // Suppress silent authentication redirects: App.api handles those itself.
    function reportToast(message, type) {
        if (typeof window.showToast === 'function') {
            window.showToast(String(message), {type:type||'info',duration:3});
        } else if (window.App && typeof App.showError === 'function' && type === 'danger') {
            App.showError(new Error(String(message)));
        }
    }
    function showError(error) {
        if (error && error.silent) return;
        reportToast(error && error.message ? error.message : 'Unable to load Employee Sales Report.', 'danger');
    }
    function clearError() {}
    function validateDates() {
        var from = $id('esrFrom').val(), to = $id('esrTo').val();
        if (!from || !to) throw new Error('Select From Date and To Date.');
        if (from > to) throw new Error('From Date must be on or before To Date.');
        return {from:from,to:to};
    }
    function exportSafe(value) {
        var v = String(value == null ? '' : value);
        return /^[\s]*[=+@\-]/.test(v) ? "'"+v : v;
    }
    function updateKpis(rows) {
        var s = {invoices:0,returns:0,gross:0,refunds:0,net:0};
        rows.forEach(function(r) {
            if (r.kind === 'Sale') s.invoices += 1;
            else if (r.kind === 'Return') s.returns += 1;
            s.gross += Number(r.sale_amount||0);
            s.refunds += Number(r.return_amount||0);
        });
        s.net = s.gross - s.refunds;
        $id('reportKpis').find('.esr-stat-value').each(function() {
            var key = this.dataset.kpiKey;
            this.textContent = this.dataset.kpiFormat === 'count' ? count(s[key]) : money(s[key]);
        });
    }
    function createSummaryGroups(rows) {
        var result = new Map();
        rows.forEach(function(r) {
            var key = String(r.employee_name||'')+'\u0000'+String(r.line_name||'');
            if (!result.has(key)) result.set(key,{employee_name:r.employee_name||'—',line_name:r.line_name||'—',invoices:0,returns:0,gross:0,refunds:0,net:0});
            var g = result.get(key);
            if (r.kind === 'Sale') g.invoices += 1;
            if (r.kind === 'Return') g.returns += 1;
            g.gross += Number(r.sale_amount||0);
            g.refunds += Number(r.return_amount||0);
            g.net = g.gross-g.refunds;
        });
        return Array.from(result.values());
    }
    function createCustomerGroups(rows) {
        var groups = new Map();
        rows.forEach(function(r) {
            var key = String(r.customer_id||r.customer_name||'')+'\u0000'+String(r.line_name||'');
            if (!groups.has(key)) groups.set(key, {
                customer_name:r.customer_name||'—',line_name:r.line_name||'—',
                invoices:0,returns:0,gross:0,refunds:0,net:0
            });
            var g=groups.get(key);
            if (r.kind==='Sale') g.invoices++;
            if (r.kind==='Return') g.returns++;
            g.gross+=Number(r.sale_amount||0);
            g.refunds+=Number(r.return_amount||0);
            g.net=g.gross-g.refunds;
        });
        return Array.from(groups.values());
    }
    function updateCustomerSummary(groups) {
        var body=$id('esrCustomerSummaryBody').empty();
        if (!groups.length) {
            body.append($('<tr>').append($('<td>').attr('colspan',7).text('No matching records.')));
            return;
        }
        groups.forEach(function(g) {
            var row=$('<tr>');
            [g.customer_name||'—',g.line_name||'—',count(g.invoices),count(g.returns),
             money(g.gross),money(g.refunds),money(g.net)].forEach(function(v,i) {
                row.append($('<td>').toggleClass('text-end',i>=2).text(v));
            });
            body.append(row);
        });
    }
    function updateSummary(groups) {
        var body = $id('esrSummaryBody').empty();
        if (!groups.length) { body.append($('<tr>').append($('<td>').attr('colspan',7).text('No matching records.'))); return; }
        groups.forEach(function(g) {
            var row = $('<tr>');
            [g.employee_name||'—',g.line_name||'—',count(g.invoices),count(g.returns),money(g.gross),money(g.refunds),money(g.net)].forEach(function(value,i) {
                row.append($('<td>').toggleClass('text-end',i>=2).text(value));
            });
            body.append(row);
        });
    }
    function visitRowsForSearch(term) {
        var rows=Array.isArray(report.visit_rows)?report.visit_rows:[];
        if ($id('esrVisitsOnlyPending').prop('checked')) rows=rows.filter(function(r){return r.status==='Pending Visit';});
        if(!term) return rows;
        return rows.filter(function(r) {
            return ['visit_date','customer_name','customer_code','mobile','line_name','employee_name','status'].some(function(k) {
                return String(r[k]||'').toLocaleLowerCase().includes(term);
            });
        });
    }
    function updateVisits(rows) {
        var expected=rows.length,visited=0,pending=0;
        rows.forEach(function(r) {
            if (r.status==='Pending Visit') pending++;
            else if (String(r.status).indexOf('Visited')===0) visited++;
        });
        $id('esrPlannedVisits').text(count(expected));
        $id('esrVisited').text(count(visited));
        $id('esrPendingVisits').text(count(pending));
        if(visitTable){visitTable.clear();visitTable.rows.add(rows);visitTable.draw();}
    }
    function showRows() {
        var term = String($id('esrSearch').val()||'').trim().toLocaleLowerCase();
        var filtered = term ? report.rows.filter(function(r) {
            return ['event_date','kind','reference','customer_name','line_name','employee_name'].some(function(k) {
                return String(r[k]||'').toLocaleLowerCase().includes(term);
            });
        }) : report.rows;
        updateKpis(filtered);
        updateSummary(term ? createSummaryGroups(filtered) : (report.grouped||[]));
        updateCustomerSummary(createCustomerGroups(filtered));
        updateVisits(visitRowsForSearch(term));
        if (detailTable) {
            detailTable.clear();
            detailTable.rows.add(filtered);
            detailTable.draw();
        }
        $id('esrCountDescription').text(count(filtered.length)+' matching records');
        $id('esrNote').text(term ? '(search filters summary too)' : '');
        iconify();
    }
    function updatePermissions(actions) {
        allowedActions = (actions||[]).map(Number);
        if(detailTable && window.AppDataTable) AppDataTable.applyExportPermissions(detailTable,allowedActions);
        if(visitTable && window.AppDataTable) AppDataTable.applyExportPermissions(visitTable,allowedActions);
    }
    function makeButton(type,label,requiredId) {
        return {
            extend:type, text:label, title:'Employee Sales Report',
            filename:'employee-sales-report',
            exportOptions:{columns:':visible',format:{body:function(data,row,col) {
                return exportSafe($('<div>').html(String(data||'')).text());
            }}},
            action:function(e,dt,button,config) {
                if (allowedActions.indexOf(requiredId)===-1) { reportToast('You do not have permission for this export.', 'warning'); return; }
                var name = type==='print' ? 'print' : type;
                var original=$.fn.dataTable.ext.buttons[name];
                if(original && typeof original.action==='function') { original.action.call(this,e,dt,button,config); reportToast(label+' started.', 'success'); }
            }
        };
    }
    function initializeTable() {
        if (!window.AppDataTable || !window.AppDataTable.init) { showError(new Error('Report table component is unavailable.')); return; }
        var columns = [
            {data:'event_date'},
            {data:'kind',render:function(v,type) { return type==='display' ? '<span class="badge primary">'+escapeHtml(v)+'</span>' : (v||''); }},
            {data:'reference'},
            {data:'customer_name'},
            {data:'line_name'},
            {data:'employee_name'},
            {data:'sale_amount',className:'text-end',render:function(v,type) {return type==='display'?escapeHtml(money(v)):Number(v||0).toFixed(2);}},
            {data:'return_amount',className:'text-end',render:function(v,type) {return type==='display'?escapeHtml(money(v)):Number(v||0).toFixed(2);}},
            {data:'net_amount',className:'text-end',render:function(v,type) {return type==='display'?escapeHtml(money(v)):Number(v||0).toFixed(2);}}
        ];
        detailTable = AppDataTable.init('#esrTable',{
            data:[],columns:columns,serverSide:false,processing:false,searching:true,
            ordering:true,order:[[0,'desc']],appSearch:false,pageLength:25,autoWidth:false,
            buttons:[
                makeButton('copyHtml5','Copy',5),
                makeButton('csvHtml5','CSV',6),
                makeButton('excelHtml5','Excel',7),
                makeButton('pdfHtml5','PDF',8),
                makeButton('print','Print',9)
            ],
            drawCallback:iconify
        });
        if(detailTable) AppDataTable.applyExportPermissions(detailTable,allowedActions);
        var visitColumns=[
            {data:'visit_date'},
            {data:'customer_name'},
            {data:'mobile'},
            {data:'line_name'},
            {data:'employee_name'},
            {data:'status',render:function(v,type){
                if(type!=='display')return v;
                var badge=String(v).indexOf('Visited')===0?'success':(v==='Upcoming'?'secondary':'warning');
                return '<span class="badge '+badge+'">'+escapeHtml(v)+'</span>';
            }},
            {data:'bill_count',className:'text-end'}
        ];
        visitTable=AppDataTable.init('#esrVisitTable',{
            data:[],columns:visitColumns,serverSide:false,processing:false,searching:true,
            ordering:true,order:[[0,'desc'],[3,'asc']],appSearch:false,pageLength:25,autoWidth:false,
            buttons:[
                makeButton('copyHtml5','Copy',5),
                makeButton('csvHtml5','CSV',6),
                makeButton('excelHtml5','Excel',7),
                makeButton('pdfHtml5','PDF',8),
                makeButton('print','Print',9)
            ],drawCallback:iconify
        });
        if(visitTable) AppDataTable.applyExportPermissions(visitTable,allowedActions);
    }
    function reload(notifyOnSuccess) {
        var date;
        try { date=validateDates(); } catch(err) { showError(err); return; }
        var p=new URLSearchParams(date);
        if ($id('esrLine').val()) p.set('line_id',$id('esrLine').val());
        if ($id('esrEmployee').val()) p.set('employee_ref',$id('esrEmployee').val());
        if ($id('esrCustomer').val()) p.set('customer_ref',$id('esrCustomer').val());
        var request=++pendingRequest;
        $id('esrRefresh').prop('disabled',true);
        $id('esrCountDescription').text('Loading report…');
        App.api(endpoint+'?'+p.toString()).then(function(res) {
            if(request!==pendingRequest) return;
            report=res.data||{rows:[],grouped:[],summary:{}};
            report.rows=Array.isArray(report.rows)?report.rows:[];
            report.visit_rows=Array.isArray(report.visit_rows)?report.visit_rows:[];
            clearError();
            showRows();
            if (notifyOnSuccess === true) reportToast('Employee Sales Report refreshed.', 'success');
        }).catch(function(err) {
            if(request!==pendingRequest) return;
            report={rows:[],grouped:[],summary:{},visit_rows:[],visit_summary:{}};
            showRows();
            $id('esrCountDescription').text('Unable to load report');
            showError(err);
        }).finally(function() { if(request===pendingRequest) $id('esrRefresh').prop('disabled',false); });
    }
    function initialize() {
        iconify();
        if (window.App && typeof App.requireAuth === 'function' && !App.requireAuth()) return;
        App.api(endpoint+'?options=1').then(function(res) {
            var data=res.data||{};
            var lines=data.lines||[];
            lineSelect.setOptions(lines.map(function(l){return {value:String(l.id),text:l.line_name};}),
                data.staff_only && lines.length===1 ? String(lines[0].id) : '');
            employeeSelect.setOptions((data.employees||[]).map(function(u){
                return {value:u.ref,text:u.name+(u.username?' · '+u.username:'')};
            }),'');
            customerSelect.setOptions((data.customers||[]).map(function(c){
                return {value:c.ref,text:c.customer_name+(c.customer_code?' · '+c.customer_code:'')};
            }),'');
            if(data.staff_only) {
                $id('esrEmployee').prop('disabled',true);
                employeeSelect.options.placeholder='My Sales Only';
                employeeSelect.refresh();
                $id('esrLine').prop('disabled',true);
                lineSelect.options.placeholder='My Assigned Line';
                lineSelect.refresh();
            }
            updatePermissions(data.allowed_actions||[]);
            initializeTable();
            clearError();
            reload();
        }).catch(function(e){showError(e);$id('esrCountDescription').text('Unable to load report options');});
    }
    $id('esrFrom,#esrTo,#esrLine,#esrEmployee,#esrCustomer').on('change',function(){reload(false);});
    $id('esrVisitsOnlyPending').on('change',function(){showRows();});
    $id('esrSearch').on('input',function() {clearTimeout(searchTimer);searchTimer=setTimeout(showRows,250);});
    $id('esrRefresh').on('click',function(){reload(true);iconify();});
    $(initialize);
})(jQuery);
</script>
</body>
</html>
