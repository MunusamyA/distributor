<?php
/**
 * Distributor ERP Brand-wise Sales Report.
 * Layout follows the existing Product-wise Report (KPI cards + AppDataTable).
 * No cost / profit fields are shown on this report.
 */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Brand-wise Sales Report';
$kpiCards = [
    ['key'=>'brands', 'label'=>'Brands', 'icon'=>'tags', 'color'=>'blue', 'type'=>'count'],
    ['key'=>'invoices', 'label'=>'Invoices', 'icon'=>'receipt-text', 'color'=>'teal', 'type'=>'count'],
    ['key'=>'net_sales', 'label'=>'Net Sales Excl. GST', 'icon'=>'indian-rupee', 'color'=>'orange', 'type'=>'money'],
    ['key'=>'sales_with_gst', 'label'=>'Sales Incl. GST', 'icon'=>'wallet-cards', 'color'=>'green', 'type'=>'money'],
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
                    <p>Live transactions and summaries for your permitted branch.</p>
                </div>
            </div>

            <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3" id="reportKpis" aria-live="polite">
                <?php foreach ($kpiCards as $kpi): ?>
                <div class="col">
                    <div class="card h-100"><div class="card-body">
                        <div class="d-flex align-items-center gap-3">
                            <span class="kpi-icon <?php echo web_h($kpi['color']); ?>" aria-hidden="true">
                                <i data-lucide="<?php echo web_h($kpi['icon']); ?>"></i>
                            </span>
                            <div>
                                <div class="kpi-label"><?php echo web_h($kpi['label']); ?></div>
                                <div class="kpi-value" data-kpi-key="<?php echo web_h($kpi['key']); ?>" data-kpi-format="<?php echo web_h($kpi['type']); ?>">—</div>
                            </div>
                        </div>
                    </div></div>
                </div>
                <?php endforeach; ?>
            </div>

            <div class="alert alert-danger mb-3" id="bwrError" role="alert" hidden></div>

            <div class="card table-card mb-3">
                <div class="card-header d-block">
                    <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 align-items-end">
                        <div class="col"><div class="field mb-0">
                            <label for="bwrSearch">Search</label>
                            <input id="bwrSearch" type="search" autocomplete="off" class="form-control" placeholder="Brand name…">
                        </div></div>
                        <div class="col"><div class="field mb-0">
                            <label for="bwrFrom">From Date</label>
                            <input id="bwrFrom" type="date" class="form-control">
                        </div></div>
                        <div class="col"><div class="field mb-0">
                            <label for="bwrTo">To Date</label>
                            <input id="bwrTo" type="date" class="form-control">
                        </div></div>
                        <div class="col"><div class="field mb-0">
                            <label for="bwrBrand">Brand</label>
                            <select id="bwrBrand" class="form-select" data-global-select data-placeholder="All Brands">
                                <option value="">All Brands</option>
                            </select>
                        </div></div>
                    </div>
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
                        <div class="small text-secondary">
                            <span id="bwrCountDescription">Loading report…</span>
                            <span id="bwrNote" class="ms-2"></span>
                        </div>
                        <button type="button" class="btn btn-outline-secondary btn-sm" id="bwrRefresh">
                            <i data-lucide="refresh-cw"></i> Refresh
                        </button>
                    </div>
                </div>
                <div class="table-scroll">
                    <table id="bwrTable" class="display data-table">
                        <thead><tr id="bwrTableHead"></tr></thead>
                    </table>
                </div>
            </div>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script>
(function ($) {
    'use strict';
    var apiUrl = 'api/brand-wise-report.php';
    var table = null, permitted = [], fields = {}, searchTimer = null, brandSelect = null;
    var $id = function (id) { return $('#' + id); };
    function esc(v) { return $('<div>').text(v == null ? '' : String(v)).html(); }
    function iconify() { if (window.lucide && typeof window.lucide.createIcons === 'function') window.lucide.createIcons(); }
    function money(value) {
        var n = Number(value);
        if (value == null || !Number.isFinite(n)) return '—';
        return (n < 0 ? '-₹' : '₹') + Math.abs(n).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }
    function amount(value) {
        var n = Number(value);
        return value == null || !Number.isFinite(n) ? '—' : n.toLocaleString('en-IN');
    }
    function showError(e) {
        $id('bwrError').text(e && e.message || 'Unable to load Brand-wise Sales Report.').prop('hidden', false);
    }
    function clearError() { $id('bwrError').text('').prop('hidden', true); }
    function dateLocal(d) {
        return new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0,10);
    }
    var now = new Date();
    $id('bwrFrom').val(dateLocal(new Date(now.getFullYear(), now.getMonth(), 1)));
    $id('bwrTo').val(dateLocal(now));

    function filters() {
        var q = new URLSearchParams();
        q.set('date_from', $id('bwrFrom').val() || '');
        q.set('date_to', $id('bwrTo').val() || '');
        q.set('brand_id', $id('bwrBrand').val() || '0');
        q.set('q', $id('bwrSearch').val() || '');
        return q;
    }
    function validDates() {
        var from = $id('bwrFrom').val(), to = $id('bwrTo').val();
        if (!from || !to || from > to) { showError(new Error('Choose a valid date range.')); return false; }
        return true;
    }
    function updatePermissions(actions) {
        permitted = (actions || []).map(Number);
        if (table && window.AppDataTable) AppDataTable.applyExportPermissions(table, permitted);
    }
    function updateKpis(summary) {
        summary = summary || {};
        $('#reportKpis .kpi-value').each(function () {
            var key = this.dataset.kpiKey, value = summary[key];
            this.textContent = this.dataset.kpiFormat === 'count' ? amount(value) : money(value);
        });
    }
    function populateOptions(data) {
        fields = data.fields || {};
        $id('bwrNote').text(data.note || '');
        var names = data.brands || [];
        var options = names.map(function (brand) {
            return '<option value="' + esc(brand.id) + '">' + esc(brand.brand_name) + '</option>';
        });
        $id('bwrBrand').html('<option value="">All Brands</option>' + options.join(''));
        if (window.GlobalSelect) brandSelect = GlobalSelect.init('#bwrBrand', {placeholder:'All Brands'});
        Object.keys(fields).forEach(function (key) { $id('bwrTableHead').append($('<th>').text(fields[key])); });
        updatePermissions(data.allowed_actions || []);
    }
    function columns() {
        var monetary = /^(net_sales|gst|sales_with_gst)$/;
        var numeric = /^(invoices|sales_lines|return_lines)$/;
        return Object.keys(fields).map(function (key) {
            return {
                data:key, defaultContent:'—', orderable:false, searchable:false,
                className:monetary.test(key) || numeric.test(key) ? 'text-end' : '',
                render:function (v,type) {
                    if (type !== 'display') return v == null ? '' : v;
                    if (v == null || v === '') return '—';
                    if (monetary.test(key)) return esc(money(v));
                    if (numeric.test(key)) return esc(amount(v));
                    return esc(v);
                }
            };
        });
    }
    function downloadReport(format) {
        var required = { csv:6, excel:7, pdf:8, print:9 };
        if (permitted.indexOf(required[format]) === -1 || !validDates()) return;
        var q = filters(); q.set('format', format);
        clearError();
        if (format === 'pdf' || format === 'print') {
            // Use the same HTML print layout as the standard ERP reports, but
            // write it into the popup instead of navigating to a blob: URL.
            var popup = window.open('', '_blank');
            if (!popup) { showError(new Error('Allow pop-ups for PDF / Print.')); return; }
            popup.document.write('<!doctype html><title>Preparing Brand-wise Report</title><p>Preparing report…</p>');
            App.api(apiUrl + '?' + q.toString(), { responseType:'blob' }).then(function (blob) {
                return blob.text();
            }).then(function (html) {
                if (format === 'pdf') {
                    popup.addEventListener('load', function(){ popup.focus(); popup.print(); }, {once:true});
                }
                popup.document.open();popup.document.write(html);popup.document.close();
            }).catch(function (e) { popup.close(); showError(e); });
            return;
        }
        App.api(apiUrl + '?' + q.toString(), { responseType:'blob' }).then(function (blob) {
            var href = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = href;
            a.download = 'brand_wise_sales_' + ($id('bwrFrom').val() || 'all') + '_to_' + ($id('bwrTo').val() || 'all') + '.csv';
            document.body.appendChild(a); a.click(); a.remove();
            window.setTimeout(function () { URL.revokeObjectURL(href); }, 120000);
        }).catch(showError);
    }
    function setupTable() {
        if (!window.AppDataTable || !AppDataTable.init) {
            showError(new Error('DataTable component could not be loaded.'));
            return;
        }
        table = AppDataTable.init('#bwrTable', {
            serverSide:true, processing:true, searching:false, ordering:false, appSearch:false,
            pageLength:10, autoWidth:false, scrollX:false, columns:columns(),
            buttons:[
                {extend:'copyHtml5',text:'Copy',title:'Brand-wise Sales Report',exportOptions:{modifier:{page:'current'}}},
                {extend:'csvHtml5',text:'CSV',title:'Brand-wise Sales Report',action:function(){downloadReport('csv');}},
                {extend:'excelHtml5',text:'Excel',title:'Brand-wise Sales Report',action:function(){downloadReport('excel');}},
                {extend:'pdfHtml5',text:'PDF',title:'Brand-wise Sales Report',action:function(){downloadReport('pdf');}},
                {extend:'print',text:'Print',title:'Brand-wise Sales Report',action:function(){downloadReport('print');}}
            ],
            ajax:function (req, callback) {
                if (!validDates()) {
                    callback({draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});
                    return;
                }
                var q = filters();
                q.set('page', Math.floor(req.start / Math.max(1,req.length)) + 1);
                q.set('page_size', req.length);
                App.api(apiUrl + '?' + q.toString()).then(function (response) {
                    var data = response.data || {};
                    clearError();
                    updatePermissions(data.allowed_actions || []);
                    updateKpis(data.summary || {});
                    $id('bwrNote').text(data.note || '');
                    $id('bwrCountDescription').text(amount(data.total || 0) + ' matching brands');
                    callback({draw:req.draw,recordsTotal:Number(data.total || 0),recordsFiltered:Number(data.total || 0),data:data.rows || []});
                    window.setTimeout(iconify, 0);
                }).catch(function (e) {
                    showError(e);
                    $id('bwrCountDescription').text('Unable to load report');
                    callback({draw:req.draw,recordsTotal:0,recordsFiltered:0,data:[]});
                });
            },
            drawCallback:iconify
        });
        AppDataTable.applyExportPermissions(table, permitted);
    }
    function reload() { if (table) table.ajax.reload(null,true); }
    function initialize() {
        iconify();
        App.api(apiUrl + '?options=1').then(function (response) {
            populateOptions(response.data || {});
            setupTable();
            iconify();
        }).catch(function (e) {
            showError(e); $id('bwrCountDescription').text('Unable to load report options');
        });
    }
    $('#bwrFrom,#bwrTo,#bwrBrand').on('change',reload);
    $('#bwrSearch').on('input',function(){ window.clearTimeout(searchTimer);searchTimer=window.setTimeout(reload,300); });
    $('#bwrRefresh').on('click',function(){reload();iconify();});
    $(initialize);
})(jQuery);
</script>
</body>
</html>
