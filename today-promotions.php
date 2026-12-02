<?php
/** Today's Promotions - Customer List visual and DataTables pattern.
 * Uses the existing ERP assets, API and independent Today Promotions View permission.
 */
require_once __DIR__ . '/include/web-config.php';
$pageTitle = "Today's Promotions";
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
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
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
                    <h1>Today's Promotions</h1>
                    <p>View all distributor promotion offers by validity, product scope and offer type.</p>
                </div>
                <div class="buttons">
                    <button type="button" class="btn btn-outline-secondary" id="refreshPromotions">
                        <i data-lucide="refresh-cw"></i> Refresh
                    </button>
                    <a href="promotion-form.php" class="btn btn-primary d-none" id="managePromotions" hidden>
                        <i data-lucide="settings-2"></i> Manage Promotions
                    </a>
                </div>
            </div>

            <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3">
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon blue"><i data-lucide="tags"></i></span>
                    <div><div class="kpi-label">Total Promotions</div><div class="kpi-value" id="statTotal">0</div></div>
                </div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon green"><i data-lucide="badge-check"></i></span>
                    <div><div class="kpi-label">Active Today</div><div class="kpi-value" id="statActive">0</div></div>
                </div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon orange"><i data-lucide="timer"></i></span>
                    <div><div class="kpi-label">Ending Today</div><div class="kpi-value" id="statEnding">0</div></div>
                </div></div></div></div>
                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon teal"><i data-lucide="calendar-clock"></i></span>
                    <div><div class="kpi-label">Upcoming</div><div class="kpi-value" id="statUpcoming">0</div></div>
                </div></div></div></div>
            </div>

            <div class="card table-card">
                <div class="card-header d-block">
                    <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 align-items-end">
                        <div class="col"><div class="field mb-0">
                            <label for="searchInput">Search</label>
                            <input id="searchInput" class="form-control" type="search" autocomplete="off" placeholder="Offer, product, category, coupon...">
                        </div></div>
                        <div class="col"><div class="field mb-0">
                            <label for="offerTypeFilter">Offer Type</label>
                            <select id="offerTypeFilter" class="form-select" data-global-select data-placeholder="All Offer Types">
                                <option value="">All Offer Types</option>
                            </select>
                        </div></div>
                        <div class="col"><div class="field mb-0">
                            <label for="scopeFilter">Scope Type</label>
                            <select id="scopeFilter" class="form-select" data-global-select data-placeholder="All Scopes">
                                <option value="">All Scopes</option>
                            </select>
                        </div></div>
                        <div class="col"><div class="field mb-0">
                            <label for="statusFilter">Status</label>
                            <select id="statusFilter" class="form-select" data-global-select data-placeholder="All Status">
                                <option value="all">All Promotions</option>
                                <option value="active" selected>Active Today</option>
                                <option value="ending">Ending Today</option>
                                <option value="upcoming">Upcoming</option>
                                <option value="expired">Expired</option>
                                <option value="inactive">Inactive</option>
                            </select>
                        </div></div>
                    </div>
                </div>
                <div id="promotionLoadError" class="alert alert-danger m-3" role="alert" hidden></div>
                <div class="table-scroll">
                    <table id="todayPromotionsTable" class="display data-table">
                        <thead>
                            <tr>
                                <th>Offer Type</th>
                                <th>Applies To</th>
                                <th>Offer Details</th>
                                <th>Unit</th>
                                <th>Validity</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                    </table>
                </div>
            </div>
            <p class="small text-secondary mt-2" id="promotionAsOf" aria-live="polite"></p>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>

<div class="modal fade" id="promotionDetailsModal" tabindex="-1" aria-labelledby="promotionDetailsTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="promotionDetailsTitle">scheme Details</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="promotionDetailsBody">Loading promotion details...</div>
            <div class="modal-footer">
                <a href="promotion-form.php" class="btn btn-outline-primary d-none" id="promotionModalManage" hidden>Manage Promotions</a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function (window, document) {
    'use strict';
    var API = 'api/promotions.php';
    var rows = [];
    var table = null;
    var allowedActions = [];
    var loading = false;
    var today = '';
    var searchTimer = null;
    var dateFormat = new Intl.DateTimeFormat('en-GB', {
        year: 'numeric', month: '2-digit', day: '2-digit', timeZone: 'Asia/Kolkata'
    });
    function el(id) { return document.getElementById(id); }
    function escapeHtml(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }
    function indiaToday() {
        // Match the ERP's configured India business date, independent of browser locale.
        var p = {};
        dateFormat.formatToParts(new Date()).forEach(function (part) { p[part.type] = part.value; });
        return p.year + '-' + p.month + '-' + p.day;
    }
    function friendlyDate(value) {
        var match = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(value || ''));
        return match ? match[3] + '-' + match[2] + '-' + match[1] : '—';
    }
    function getStatus(item) {
        if (Number(item.status) !== 1) return 'inactive';
        if (String(item.valid_from) > today) return 'upcoming';
        if (String(item.valid_to) < today) return 'expired';
        return 'active';
    }
    function isEnding(item) {
        return getStatus(item) === 'active' && String(item.valid_to) === today;
    }
    function statusLabel(item) {
        var s = getStatus(item);
        return s === 'active' ? (isEnding(item) ? 'Ends Today' : 'Active Today') :
            s === 'upcoming' ? 'Upcoming' : s === 'expired' ? 'Expired' : 'Inactive';
    }
    function statusBadge(item) {
        var s = getStatus(item);
        var cls = s === 'active' ? (isEnding(item) ? 'orange' : 'success') :
            s === 'upcoming' ? 'primary' : s === 'expired' ? 'danger' : 'secondary';
        return '<span class="badge ' + cls + '">' + escapeHtml(statusLabel(item)) + '</span>';
    }
    function textOrDash(value) {
        return value == null || String(value).trim() === '' ? '—' : String(value);
    }
    function actionButton(item) {
        return '<div class="table-action-icons"><button type="button" class="table-icon-action view js-promo-detail" ' +
            'data-ref="' + escapeHtml(item.ref || '') + '" title="View scheme" ' +
            'aria-label="View promotion details"><i data-lucide="eye"></i></button></div>';
    }
    function normalizeRow(item) {
        var bucket = getStatus(item);
        return Object.assign({}, item, {
            _bucket: bucket,
            _ending: isEnding(item),
            _priority: bucket === 'active' ? 0 : bucket === 'upcoming' ? 1 : bucket === 'expired' ? 2 : 3
        });
    }
    function displayValue(value, type) {
        var text = textOrDash(value);
        return type === 'display' ? escapeHtml(text) : text;
    }

    // Same filter layout and native ERP GlobalSelect used on the Customer List.
    var offerFilterSelect = GlobalSelect.init('#offerTypeFilter', {placeholder: 'All Offer Types'});
    var scopeFilterSelect = GlobalSelect.init('#scopeFilter', {placeholder: 'All Scopes'});
    var statusFilterSelect = GlobalSelect.init('#statusFilter', {placeholder: 'All Status'});

    function currentStatus() { return document.getElementById('statusFilter').value || 'all'; }
    function populateOptions() {
        var currentOffer = document.getElementById('offerTypeFilter').value || '';
        var currentScope = document.getElementById('scopeFilter').value || '';
        var offerLabels = {}, scopeLabels = {};
        rows.forEach(function(row) {
            if (row.promotion_type_label) offerLabels[row.promotion_type_label] = true;
            if (row.scope_type_label && row.scope_type_label !== '—') scopeLabels[row.scope_type_label] = true;
        });
        var offers = Object.keys(offerLabels).sort().map(function(value) {return {value: value, text: value};});
        var scopes = Object.keys(scopeLabels).sort().map(function(value) {return {value: value, text: value};});
        offerFilterSelect.setOptions(offers, offerLabels[currentOffer] ? currentOffer : '');
        scopeFilterSelect.setOptions(scopes, scopeLabels[currentScope] ? currentScope : '');
    }

    function initializeTable() {
        if (!window.AppDataTable || !AppDataTable.ensureAvailable()) {
            throw new Error('The ERP DataTables library could not be loaded.');
        }
        table = AppDataTable.init('#todayPromotionsTable', {
            // Existing API supplies all promotion rules, therefore client-side paging is correct.
            // AppDataTable owns pagination, show entries and permission-based exports.
            serverSide: false,
            data: [],
            searching: true,
            appSearch: false, // search field is already in the Customer List-style filter header.
            pageLength: 10,
            scrollX: false,
            autoWidth: false,
            order: [[4, 'asc']],
            buttons: [
                {extend: 'copyHtml5', text: 'Copy', title: "Today's Promotions", exportOptions: {columns: [0,1,2,3,4,5]}},
                {extend: 'csvHtml5', text: 'CSV', title: "Today's Promotions", exportOptions: {columns: [0,1,2,3,4,5]}},
                {extend: 'excelHtml5', text: 'Excel', title: "Today's Promotions", exportOptions: {columns: [0,1,2,3,4,5]}},
                {extend: 'pdfHtml5', text: 'PDF', title: "Today's Promotions", orientation: 'landscape', pageSize: 'A4', exportOptions: {columns: [0,1,2,3,4,5]}},
                {extend: 'print', text: 'Print', title: "Today's Promotions", exportOptions: {columns: [0,1,2,3,4,5]}}
            ],
            columns: [
                {data: 'promotion_type_label', defaultContent: '—', render: displayValue},
                {data: 'applies_to', defaultContent: '—', render: function (value, type, row) {
                    if (type !== 'display') return textOrDash(value) + ' ' + textOrDash(row.scope_type_label);
                    return '<div>' + escapeHtml(textOrDash(value)) + '</div>' +
                        '<div class="small text-secondary">' + escapeHtml(textOrDash(row.scope_type_label)) + '</div>';
                }},
                {data: 'offer_summary', defaultContent: '—', render: displayValue},
                {data: 'unit_rule', defaultContent: '—', render: displayValue},
                {data: 'valid_from', defaultContent: '—', render: function (value, type, row) {
                    if (type === 'sort' || type === 'type') return String(row.valid_to || '');
                    var text = friendlyDate(value) + ' to ' + friendlyDate(row.valid_to);
                    return type === 'display' ? escapeHtml(friendlyDate(value)) +
                        '<div class="small text-secondary">to ' + escapeHtml(friendlyDate(row.valid_to)) + '</div>' : text;
                }},
                {data: null, render: function (value, type, row) {
                    return type === 'display' ? statusBadge(row) : statusLabel(row);
                }},
                {data: null, orderable: false, searchable: false, render: function (value, type, row) {
                    return type === 'display' ? actionButton(row) : '';
                }}
            ],
            language: {
                emptyTable: 'No promotion records found.',
                zeroRecords: 'No promotions match the selected filters.'
            },
            drawCallback: function () {if (window.lucide) window.lucide.createIcons();}
        });
        if (!table) throw new Error('Could not initialize Promotions DataTable.');

        // Filter strictly this DataTable, never any other DataTables within the ERP.
        window.jQuery.fn.dataTable.ext.search.push(function (settings, searchData, index, rowData) {
            if (!settings.nTable || settings.nTable.id !== 'todayPromotionsTable') return true;
            var item = rowData || (settings.aoData[index] && settings.aoData[index]._aData);
            if (!item) return false;
            var status = currentStatus();
            var bucket = item._bucket || getStatus(item);
            if (status === 'ending' && !(bucket === 'active' && (item._ending || isEnding(item)))) return false;
            if (status !== 'all' && status !== 'ending' && bucket !== status) return false;
            var offer = document.getElementById('offerTypeFilter').value;
            if (offer && String(item.promotion_type_label) !== offer) return false;
            var scope = document.getElementById('scopeFilter').value;
            if (scope && String(item.scope_type_label) !== scope) return false;
            return true;
        });
    }

    function updateSummary() {
        var stats = {active: 0, ending: 0, upcoming: 0};
        rows.forEach(function (item) {
            var bucket = getStatus(item);
            if (bucket === 'active') stats.active++;
            if (bucket === 'upcoming') stats.upcoming++;
            if (isEnding(item)) stats.ending++;
        });
        el('statTotal').textContent = rows.length;
        el('statActive').textContent = stats.active;
        el('statEnding').textContent = stats.ending;
        el('statUpcoming').textContent = stats.upcoming;
        el('promotionAsOf').textContent = 'Status as of ' + friendlyDate(today) +
            ' (India time). Active Today means enabled and within the date range. ' +
            'Actual Sales eligibility also depends on selected products, quantities, units and Sales Type.';
    }
    function fmtNum(value) {
        if (value === null || value === '' || typeof value === 'undefined') return '—';
        var n = Number(value);
        return Number.isFinite(n) ? n.toLocaleString('en-IN', {maximumFractionDigits:3}) : String(value);
    }
    function buildDetailRow(label, value) {
        return '<div class="col-md-6 mb-3"><div class="small text-secondary">' + escapeHtml(label) +
            '</div><div class="fw-semibold">' + escapeHtml(textOrDash(value)) + '</div></div>';
    }
    function detailHtml(item) {
        var groups = Array.isArray(item.scopes) ? item.scopes : [];
        var scopes = groups.map(function (g) {
            var names = (g.values || []).map(function (v) { return escapeHtml(v.name || ''); }).join(', ');
            return '<li>' + escapeHtml(g.scope_type === 'ALL_PRODUCTS' ? 'All Products' : g.scope_type.replace(/_/g, ' ')) +
                (names ? ': ' + names : '') + '</li>';
        }).join('');
        var attributes = [
            ['From Date', friendlyDate(item.valid_from)], ['To Date', friendlyDate(item.valid_to)],
            ['Buy Unit', item.buy_unit_basis], ['Reward Unit', item.reward_unit_basis],
            ['Buy Quantity', fmtNum(item.buy_qty)], ['Get Quantity', fmtNum(item.get_qty)],
            ['Minimum Amount', fmtNum(item.min_amount)], ['Fixed Discount (₹)', fmtNum(item.discount_value)],
            ['Percentage Discount (%)', fmtNum(item.discount_percent)], ['Maximum Discount (₹)', fmtNum(item.max_discount)],
            ['scheme Price (₹)', fmtNum(item.promo_price)], ['Reward Quantity', fmtNum(item.reward_qty)],
            ['Cashback/Credit (₹)', fmtNum(item.credit_amount)], ['Coupon', item.coupon_code]
        ].filter(function (pair) { return pair[1] !== '—' && pair[1] !== null && pair[1] !== '' && pair[1] !== 'NONE'; });
        var slabs = Array.isArray(item.slabs) ? item.slabs : [];
        var slabHtml = slabs.length ? '<h3 class="h6 mt-3">Slab Details</h3><div class="table-responsive"><table class="table table-sm"><thead><tr>' +
            '<th>Min Qty</th><th>Max Qty</th><th>Offer Price</th><th>Free Qty</th></tr></thead><tbody>' +
            slabs.map(function (s) {
                return '<tr><td>' + escapeHtml(fmtNum(s.min_qty)) + '</td><td>' + escapeHtml(fmtNum(s.max_qty)) +
                    '</td><td>' + escapeHtml(fmtNum(s.offer_price)) + '</td><td>' + escapeHtml(fmtNum(s.free_qty)) + '</td></tr>';
            }).join('') + '</tbody></table></div>' : '';
        return '<div class="row">' + attributes.map(function (p) { return buildDetailRow(p[0], p[1]); }).join('') + '</div>' +
            (scopes ? '<h3 class="h6">Applies To</h3><ul>' + scopes + '</ul>' : '') + slabHtml;
    }
    async function openDetails(ref) {
        var modalNode = el('promotionDetailsModal');
        if (!window.bootstrap || !window.bootstrap.Modal) {
            App.showError({message:'Details dialog could not be loaded. Refresh the page and try again.'});
            return;
        }
        el('promotionDetailsTitle').textContent = 'scheme Details';
        el('promotionDetailsBody').innerHTML = '<p class="text-secondary">Loading promotion details...</p>';
        window.bootstrap.Modal.getOrCreateInstance(modalNode).show();
        try {
            var response = await App.api(API + '?today_ref=' + encodeURIComponent(ref));
            var data = response.data && response.data.promotion;
            if (!data) throw new Error('scheme details unavailable.');
            el('promotionDetailsTitle').textContent = (function () {
                var matched = rows.find(function (r) { return r.ref === ref; });
                return matched ? textOrDash(matched.promotion_type_label) : 'scheme Details';
            })();
            el('promotionDetailsBody').innerHTML = detailHtml(data);
        } catch (error) {
            el('promotionDetailsBody').textContent = (error && error.message) || 'Unable to load scheme details.';
        }
    }

    async function loadPromotions() {
        if (loading) return;
        loading = true;
        el('refreshPromotions').disabled = true;
        el('promotionLoadError').hidden = true;
        AppDataTable.showLoader(table, 'Loading promotions...');
        try {
            var response = await App.api(API + '?today_list=1');
            if (!response.data || !Array.isArray(response.data.rows)) {
                throw new Error('Unexpected scheme API response.');
            }
            rows = response.data.rows;
            allowedActions = (response.data.allowed_actions || []).map(Number);
            var canManage = response.data.can_manage === true;
            ['managePromotions', 'promotionModalManage'].forEach(function (id) {
                var button = el(id);
                button.hidden = !canManage;
                button.classList.toggle('d-none', !canManage);
            });
            today = indiaToday();
            updateSummary();
            populateOptions();
            table.clear();
            table.rows.add(rows.map(normalizeRow));
            table.page('first').draw();
            AppDataTable.applyExportPermissions(table, allowedActions);
        } catch (error) {
            rows = [];
            el('promotionLoadError').textContent = (error && error.message) || 'Unable to load promotions.';
            el('promotionLoadError').hidden = false;
            ['statTotal','statActive','statEnding','statUpcoming'].forEach(function (id) {el(id).textContent = '—';});
            if (table) table.clear().draw();
        } finally {
            loading = false;
            el('refreshPromotions').disabled = false;
            AppDataTable.hideLoader(table);
        }
    }

    el('refreshPromotions').addEventListener('click', loadPromotions);
    el('searchInput').addEventListener('input', function () {
        window.clearTimeout(searchTimer);
        var value = this.value;
        searchTimer = window.setTimeout(function () {
            if (table) table.search(value).draw();
        }, 250);
    });
    ['offerTypeFilter','scopeFilter','statusFilter'].forEach(function (id) {
        el(id).addEventListener('change', function () {
            if (table) table.page('first').draw();
        });
    });
    document.addEventListener('click', function (event) {
        var button = event.target.closest('.js-promo-detail');
        if (button && button.dataset.ref) openDetails(button.dataset.ref);
    });
    try {
        initializeTable();
        if (window.lucide) window.lucide.createIcons();
        loadPromotions();
    } catch (error) {
        el('promotionLoadError').textContent = error.message || 'Unable to initialize promotion list.';
        el('promotionLoadError').hidden = false;
        el('refreshPromotions').disabled = true;
    }
})(window, document);
</script>
<script src="assets/js/appearance.js"></script>
</body>
</html>
