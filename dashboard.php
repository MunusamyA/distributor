<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Live Dashboard';
?>
<!doctype html>
<html lang="en">
<head>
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
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>

</head>
<body>
<div class="app-shell">
<?php require __DIR__ . '/include/sidebar.php'; ?>
<main class="main-stage">
<?php require __DIR__ . '/include/topbar.php'; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script><script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script><script src="assets/js/layout.js"></script>

<div class="page-head d-flex flex-wrap justify-content-between align-items-end gap-3">
 <div><h1>Business Dashboard</h1><p class="mb-0" id="dashboardScope">Live sales, collections, stock and customer analytics</p></div>
 <div class="d-flex flex-column flex-sm-row align-items-stretch align-items-sm-end flex-wrap gap-2" id="dashboardFilters">
  <div class="field"><label class="form-label" for="periodFilter">Period</label>
   <select id="periodFilter" class="form-select form-select-sm"><option value="today">Today</option><option value="yesterday">Yesterday</option><option value="week">This Week</option><option value="month" selected>This Month</option><option value="fy">Financial Year</option><option value="custom">Custom</option></select></div>
  <div class="d-none flex-wrap align-items-end gap-2" id="dateRange">
   <div class="field"><label class="form-label" for="fromFilter">From</label><input class="form-control form-control-sm" type="date" id="fromFilter"></div>
   <div class="field"><label class="form-label" for="toFilter">To</label><input class="form-control form-control-sm" type="date" id="toFilter"></div>
  </div>
  <button type="button" id="refreshDashboard" class="btn btn-outline-secondary btn-sm"><i data-lucide="refresh-cw"></i> Refresh</button>
 </div>
</div>
<div id="dashError" class="alert alert-danger d-none" role="alert"></div>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2"><div class="small text-secondary" id="periodLabel">Loading live data...</div><div class="small text-secondary" id="lastUpdated"></div></div>

<div id="tenantDashboard">
 <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3" id="mainKpis">
  <div class="col"><div class="card h-100"><div class="card-body d-flex align-items-start justify-content-between gap-3"><div><div class="kpi-label">Net Sales</div><div class="kpi-value text-break" id="kNetSales">—</div><div class="muted" id="kGrowth">Posted sales less returns</div></div><span class="kpi-icon green"><i data-lucide="trending-up"></i></span></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body d-flex align-items-start justify-content-between gap-3"><div><div class="kpi-label">Customer Collections</div><div class="kpi-value text-break" id="kCollections">—</div><div class="muted">Posted receipts, all payment methods</div></div><span class="kpi-icon blue"><i data-lucide="wallet-cards"></i></span></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body d-flex align-items-start justify-content-between gap-3"><div><div class="kpi-label">Customer Receivables</div><div class="kpi-value text-break" id="kReceivables">—</div><div class="muted" id="kDebtors">All-time customer ledger</div></div><span class="kpi-icon orange"><i data-lucide="clock-3"></i></span></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body d-flex align-items-start justify-content-between gap-3"><div><div class="kpi-label">Purchase Amount</div><div class="kpi-value text-break" id="kPurchases">—</div><div class="muted" id="kPurchasesCount">Posted purchases</div></div><span class="kpi-icon teal"><i data-lucide="shopping-cart"></i></span></div></div></div>
 </div>
 <div class="row row-cols-2 row-cols-lg-3 row-cols-xxl-6 g-3 mb-3" id="secondaryKpis">
  <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Gross Invoice Sales</div><div class="kpi-value text-break" id="kGross">—</div><div class="small text-secondary" id="kInvoices">0 invoices</div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Sales Returns</div><div class="kpi-value text-break" id="kReturns">—</div><div class="small text-secondary">Posted returns</div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Operating Expenses</div><div class="kpi-value text-break" id="kExpenses">—</div><div class="small text-secondary">Posted expenses</div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Open Purchase Payable</div><div class="kpi-value text-break" id="kPayable">—</div><div class="small text-secondary">Unsettled posted purchases</div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Active Customers</div><div class="kpi-value text-break" id="kCustomers">—</div><div class="small text-secondary" id="kNewCustomers">0 new in period</div></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Stock Alerts</div><div class="kpi-value text-break" id="kStock">—</div><div class="small text-secondary" id="kOutStock">0 out of stock</div></div></div></div>
 </div>
 <div class="card mb-3"><div class="card-header d-flex justify-content-between align-items-center"><div><h2>Quick Actions</h2><p class="mb-0">Shortcuts available for your role</p></div></div><div class="card-body"><div class="d-flex flex-wrap gap-2" id="quickLinks"><span class="text-secondary">Loading permissions...</span></div></div></div>
 <div class="row row-cols-1 row-cols-xl-2 g-3 mb-3">
  <div class="col"><div class="card h-100 dashboard-chart"><div class="card-header"><div><h2>Net Sales Trend</h2><p class="mb-0" id="trendTitle">Posted invoice value less Sales Returns</p></div></div><div class="card-body"><canvas id="salesChart"></canvas></div></div></div>
  <div class="col"><div class="card h-100 dashboard-chart"><div class="card-header"><div><h2>Collections by Payment Mode</h2><p class="mb-0">Posted customer receipts; no credit counted as money</p></div></div><div class="card-body"><canvas id="paymentChart"></canvas></div><div class="card-footer"><span class="small text-secondary" id="paymentNote"></span></div></div></div>
 </div>
 <div class="row row-cols-1 row-cols-xl-2 g-3 mb-3">
  <div class="col"><div class="card table-card h-100"><div class="card-header d-flex justify-content-between align-items-center"><div><h2>Recent Posted Invoices</h2><p class="mb-0">Latest Final and Line Sale invoices</p></div><a class="btn btn-outline-secondary btn-sm" href="sales-list.php">View All</a></div><div class="table-scroll"><table class="data-table"><thead><tr><th>Invoice / Date</th><th>Customer</th><th class="text-end text-nowrap">Amount</th></tr></thead><tbody id="recentRows"></tbody></table></div></div></div>
  <div class="col"><div class="card table-card h-100"><div class="card-header"><div><h2>Top Selling Products</h2><p class="mb-0">Posted item revenue, before returns</p></div></div><div class="table-scroll"><table class="data-table"><thead><tr><th>Product</th><th class="text-end text-nowrap">Base Qty</th><th class="text-end text-nowrap">Sales</th></tr></thead><tbody id="topProductRows"></tbody></table></div></div></div>
 </div>
 <div class="row row-cols-1 row-cols-xl-2 g-3 mb-3">
  <div class="col"><div class="card table-card h-100"><div class="card-header d-flex justify-content-between align-items-center"><div><h2>Live Stock Alerts</h2><p class="mb-0">Batch-expiry-aware available quantities</p></div><span class="badge warning">Attention</span></div><div class="table-scroll"><table class="data-table"><thead><tr><th>Product</th><th>Available</th><th>Reorder</th></tr></thead><tbody id="stockRows"></tbody></table></div></div></div>
  <div class="col"><div class="card table-card h-100"><div class="card-header"><div><h2>Largest Customer Receivables</h2><p class="mb-0">Current all-time balances (not limited to selected period)</p></div></div><div class="table-scroll"><table class="data-table"><thead><tr><th>Customer</th><th class="text-end text-nowrap">Outstanding</th></tr></thead><tbody id="debtorRows"></tbody></table></div></div></div>
 </div>
 <div class="row row-cols-1 row-cols-xl-2 g-3 mb-3">
  <div class="col"><div class="card h-100"><div class="card-header"><div><h2>Staff Sales Contribution</h2><p class="mb-0">Assigned salesman, otherwise invoice creator; no invented targets</p></div></div><div class="card-body" id="staffRows"></div></div></div>
  <div class="col"><div class="card h-100"><div class="card-header"><div><h2>Business Insights</h2><p class="mb-0">Additional live information</p></div></div><div class="card-body" id="insightRows"></div></div></div>
 </div>
 <p class="small text-secondary mt-2">Accounting basis: posted documents only. Net Sales = posted Final/Line Sales minus posted Sales Returns for the selected period. Customer Collections = posted receipts, without counting allocations twice. Customer Receivables and Stock Alerts are current live balances, not historical as-of-period snapshots. Purchase Payable is for outstanding posted purchases only. Figures exclude unposted records.</p>
</div>

<div id="platformDashboard" class="d-none">
 <div class="row row-cols-2 row-cols-xl-4 g-3 mb-3" id="platformKpis"></div>
 <div class="card"><div class="card-header"><h2>Recent Platform Activity</h2></div><div class="table-scroll"><table class="data-table"><thead><tr><th>Time</th><th>User</th><th>Area</th><th>Action</th></tr></thead><tbody id="platformActivity"></tbody></table></div></div>
 <p class="small text-secondary mt-3">Platform administration has no selected tenant branch, so customer finance and stock are not combined across unrelated branches.</p>
</div>
</section>
<?php require __DIR__ . '/include/footer.php'; ?>
</main></div><script src="assets/js/appearance.js"></script>
<script>
(function(window,document){'use strict';
 var salesChart=null,paymentChart=null,loading=false;
 var el=function(id){return document.getElementById(id);};
 function txt(id,value){if(el(id))el(id).textContent=value==null?'—':String(value);}
 function htmlSafe(value){return String(value==null?'':value).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;').replace(/'/g,'&#39;');}
 function money(v){var n=Number(v||0);return '₹'+(Number.isFinite(n)?n:0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});}
 function compactMoney(v){var n=Number(v||0);if(Math.abs(n)>=10000000)return '₹'+(n/10000000).toFixed(2)+' Cr';if(Math.abs(n)>=100000)return '₹'+(n/100000).toFixed(2)+' L';return money(n);}
 function qty(v){return Number(v||0).toLocaleString('en-IN',{maximumFractionDigits:3});}
 function emptyRows(cols,label){return '<tr><td colspan="'+cols+'" class="text-center text-secondary py-4">'+htmlSafe(label||'No records for this period.')+'</td></tr>';}
 function dateLabel(s){if(!s)return '';var x=s.split('-');return x.length===3?x[2]+'-'+x[1]+'-'+x[0]:s;}
 function drawChart(canvas,chart,next){if(chart)chart.destroy();if(!window.Chart||!canvas)return null;return new Chart(canvas,next);}
 function stockUnit(r,value){var q=Number(value||0),conv=Number(r.conversion||0),base=r.base_unit||'Base',sec=r.secondary_unit||'';
  if(sec&&conv>0){var primary=Math.floor((q+0.000001)/conv),rem=Math.max(0,q-primary*conv);return (primary>0?qty(primary)+' '+base+' + ':'')+qty(rem)+' '+sec;}
  return qty(q)+' '+base;
 }
 function showError(message){var e=el('dashError');e.textContent=String(message||'Unable to load dashboard');e.classList.remove('d-none');}
 function hideError(){el('dashError').classList.add('d-none');}
 function refreshIcons(){if(window.lucide)window.lucide.createIcons();}
 function renderPlatform(d){el('tenantDashboard').classList.add('d-none');el('platformDashboard').classList.remove('d-none');el('dashboardFilters').classList.add('d-none');
  var s=d.summary||{},cards=[['Businesses',s.businesses,'building-2'],['Branches',s.branches,'git-branch'],['Employees',s.employees,'users'],['Active Roles',s.roles,'shield-check']];
  el('platformKpis').innerHTML=cards.map(function(c){return '<div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">'+htmlSafe(c[0])+'</div><div class="kpi-value text-break">'+qty(c[1])+'</div></div></div></div>';}).join('');
  el('platformActivity').innerHTML=(d.recent||[]).map(function(r){return '<tr><td>'+htmlSafe(r.created_at)+'</td><td>'+htmlSafe(r.user_name)+'</td><td>'+htmlSafe(r.menu_name)+'</td><td>'+htmlSafe(r.action_name)+'</td></tr>';}).join('')||emptyRows(4);
  txt('dashboardScope','Platform Administration');txt('periodLabel','Live platform overview');refreshIcons();
 }
 function renderTenant(d){el('tenantDashboard').classList.remove('d-none');el('platformDashboard').classList.add('d-none');el('dashboardFilters').classList.remove('d-none');var s=d.summary||{},charts=d.charts||{};
  txt('dashboardScope',(d.scope&&d.scope.branch_name||'Branch')+' · Live distributor overview');
  txt('periodLabel','Selected period: '+dateLabel(d.from)+' to '+dateLabel(d.to));
  txt('kNetSales',compactMoney(s.net_sales));txt('kCollections',compactMoney(s.collections));txt('kReceivables',compactMoney(s.receivables));
  txt('kPurchases',compactMoney(s.purchase_amount));txt('kPurchasesCount',qty(s.purchase_count)+' purchases posted');
  var growth=s.growth_percent;txt('kGrowth',growth===null||growth===undefined?'No comparable previous-period sales':(growth>0?'+':'')+growth+'% versus preceding '+(new Date(d.to+'T00:00:00')-new Date(d.from+'T00:00:00')>=86400000?'equal-length period':'day'));
  txt('kDebtors',qty(s.receivable_customers)+' customers with debit balances');txt('kGross',compactMoney(s.gross_sales));txt('kInvoices',qty(s.invoice_count)+' posted invoices · Avg '+money(s.average_invoice));
  txt('kReturns',compactMoney(s.returns));txt('kExpenses',compactMoney(s.expense_amount));txt('kPayable',compactMoney(s.purchase_payable));
  txt('kCustomers',qty(s.active_customers));txt('kNewCustomers',qty(s.new_customers)+' new in selected period');
  txt('kStock',qty(s.low_stock_count));txt('kOutStock',qty(s.out_of_stock)+' out of stock');
  var links=d.quick_links||[];
  el('quickLinks').innerHTML=links.length?links.map(function(x){return '<a class="btn btn-outline-secondary btn-sm" href="'+encodeURI(x.path)+'"><i data-lucide="'+htmlSafe(x.icon)+'"></i>'+htmlSafe(x.label)+'</a>';}).join(''):'<span class="small text-secondary">No quick actions granted for this role.</span>';
  var trend=charts.sales||[];
  salesChart=drawChart(el('salesChart'),salesChart,{type:'line',data:{labels:trend.map(function(r){return dateLabel(r.date).slice(0,5);}),datasets:[{label:'Net sales',data:trend.map(function(r){return Number(r.sales||0);}),borderColor:getComputedStyle(document.documentElement).getPropertyValue('--primary').trim()||'#2563eb',tension:.28,fill:false,pointRadius:3,borderWidth:2}]},options:{responsive:true,maintainAspectRatio:false,interaction:{intersect:false,mode:'index'},plugins:{legend:{display:false},tooltip:{callbacks:{label:function(c){return 'Net Sales '+money(c.parsed.y);}}}},scales:{y:{beginAtZero:false,ticks:{callback:function(n){return n>=100000?'₹'+(n/100000).toFixed(1)+'L':'₹'+n;}}}}}});
  var pay=charts.payments||[];var pColors=['#2563eb','#16a34a','#d97706','#8b5cf6','#64748b'];
  paymentChart=drawChart(el('paymentChart'),paymentChart,{type:'doughnut',data:{labels:pay.map(function(r){return r.name;}),datasets:[{data:pay.map(function(r){return Number(r.value);}),backgroundColor:pColors.slice(0,pay.length),borderWidth:0}]},options:{responsive:true,maintainAspectRatio:false,cutout:'66%',plugins:{legend:{position:'bottom'},tooltip:{callbacks:{label:function(c){return c.label+': '+money(c.parsed);}}}}}});
  txt('paymentNote','Receipts: '+money(s.collections)+' · Customer refunds: '+money(s.refunds)+' · Cashback credit: '+money(s.cashback));
  var invoices=d.recent_invoices||[];
  el('recentRows').innerHTML=invoices.map(function(r){return '<tr><td><a href="sales-view.php?ref='+encodeURIComponent(r.ref)+'"><strong>'+htmlSafe(r.document_no)+'</strong></a><div class="small text-secondary">'+htmlSafe(dateLabel(r.document_date))+'</div></td><td>'+htmlSafe(r.customer_name)+'</td><td class="text-end text-nowrap">'+money(r.grand_total)+'</td></tr>';}).join('')||emptyRows(3);
  var top=d.top_products||[];
  el('topProductRows').innerHTML=top.map(function(r){return '<tr><td><a href="product-view.php?ref='+encodeURIComponent(r.ref)+'">'+htmlSafe(r.name)+'</a></td><td class="text-end text-nowrap">'+qty(r.base_qty)+'</td><td class="text-end text-nowrap">'+money(r.sales_amount)+'</td></tr>';}).join('')||emptyRows(3);
  var low=d.stock_alerts||[];
  el('stockRows').innerHTML=low.map(function(r){return '<tr><td><a href="product-view.php?ref='+encodeURIComponent(r.ref)+'">'+htmlSafe(r.name)+'</a><div class="small text-secondary">'+htmlSafe(r.code)+'</div></td><td><span class="badge '+(Number(r.available)<.0005?'danger':'warning')+'">'+htmlSafe(stockUnit(r,r.available))+'</span></td><td>'+htmlSafe(stockUnit(r,r.reorder))+'</td></tr>';}).join('')||emptyRows(3,'No low-stock products.');
  el('debtorRows').innerHTML=(d.top_debtors||[]).map(function(r){return '<tr><td>'+htmlSafe(r.name)+'</td><td class="text-end text-nowrap">'+money(r.amount)+'</td></tr>';}).join('')||emptyRows(2,'No customer receivables.');
  var people=d.staff_sales||[],max=Math.max.apply(null,people.map(function(r){return Number(r.amount);}).concat([1]));
  el('staffRows').innerHTML=people.map(function(r){var pc=Math.max(0,Math.min(100,Number(r.amount)/max*100));return '<div class="mb-3"><div class="d-flex justify-content-between flex-wrap gap-2 mb-1"><strong>'+htmlSafe(r.name)+'</strong><span class="small text-secondary">'+qty(r.invoices)+' bills · '+money(r.amount)+'</span></div><progress class="w-100" value="'+pc.toFixed(2)+'" max="100" aria-label="Relative sales contribution">'+pc.toFixed(2)+'%</progress></div>';}).join('')||'<div class="text-center text-secondary py-4">No posted sales for this period.</div>';
  var insight=[['Average Invoice',money(s.average_invoice)],['New Customers',qty(s.new_customers)],['Total Products',qty(s.products)],['Customer Advances',money(s.customer_advance)],['Open Purchases',qty(s.open_purchases)],['Refunds / Cashback',money(s.refunds)+' / '+money(s.cashback)]];
  el('insightRows').innerHTML=insight.map(function(item){return '<div class="d-flex align-items-center justify-content-between gap-3 py-2 border-bottom"><span class="small text-secondary">'+htmlSafe(item[0])+'</span><strong class="text-end">'+htmlSafe(item[1])+'</strong></div>';}).join('');
  txt('trendTitle','Last '+trend.length+' day(s) within selected period, posted invoices less returns');refreshIcons();
 }
 async function load(){if(loading)return;loading=true;hideError();el('refreshDashboard').disabled=true;txt('lastUpdated','Updating...');
  var period=el('periodFilter').value;var p=new URLSearchParams();p.set('period',period);
  if(period==='custom'){if(!el('fromFilter').value||!el('toFilter').value){loading=false;el('refreshDashboard').disabled=false;showError('Select From and To dates first.');return;}p.set('from',el('fromFilter').value);p.set('to',el('toFilter').value);}
  try{var r=await App.api('api/dashboard.php?'+p.toString());var data=r.data||{};if(data.mode==='platform')renderPlatform(data);else renderTenant(data);txt('lastUpdated','Updated '+(data.generated_at||'just now'));}
  catch(e){showError(e&&e.message||'Unable to retrieve live dashboard data.');txt('lastUpdated','Refresh failed');}
  finally{loading=false;el('refreshDashboard').disabled=false;refreshIcons();}
 }
 function start(){var now=new Date();el('toFilter').value=now.getFullYear()+'-'+String(now.getMonth()+1).padStart(2,'0')+'-'+String(now.getDate()).padStart(2,'0');var first=new Date(now.getFullYear(),now.getMonth(),1);el('fromFilter').value=first.getFullYear()+'-'+String(first.getMonth()+1).padStart(2,'0')+'-'+String(first.getDate()).padStart(2,'0');
  el('periodFilter').addEventListener('change',function(){el('dateRange').classList.toggle('d-none',this.value!=='custom');el('dateRange').classList.toggle('d-flex',this.value==='custom');if(this.value!=='custom')load();});
  el('refreshDashboard').addEventListener('click',load);el('fromFilter').addEventListener('change',function(){if(el('periodFilter').value==='custom')load();});el('toFilter').addEventListener('change',function(){if(el('periodFilter').value==='custom')load();});
  load();window.setInterval(function(){if(!document.hidden)load();},120000);refreshIcons();
 }
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',start,{once:true});else start();
})(window,document);
</script>
</body></html>
