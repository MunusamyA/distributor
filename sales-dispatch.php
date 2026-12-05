<?php
declare(strict_types=1);
// Combined dispatch printing stays in this page. Individual invoice rendering
// continues through the existing, unmodified sales-print.php FPDF layout.
if (isset($_GET['print']) && $_GET['print'] === 'combined') {
    $pdfError = static function (string $message, int $status = 422): never {
        while (ob_get_level() > 0) { @ob_end_clean(); }
        http_response_code($status);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: private, no-store, max-age=0');
        exit($message);
    };
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        header('Allow: POST');
        $pdfError('Use Print Selected or Overall Print in Sales Dispatch.', 405);
    }
    $contentLength = (int)($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($contentLength > 7500000) $pdfError('The PDF is too large. Print a smaller selection.', 413);
    $authToken = trim((string)($_POST['auth_token'] ?? ''));
    if (empty($_SERVER['HTTP_AUTHORIZATION']) && $authToken !== '') {
        if (strlen($authToken) > 4096 || !preg_match('/^[A-Za-z0-9._-]+$/D', $authToken)) {
            $pdfError('Invalid sign-in token. Please sign in again.', 401);
        }
        $_SERVER['HTTP_AUTHORIZATION'] = 'Bearer ' . $authToken;
    }
    unset($authToken, $_POST['auth_token']);
    try {
        require_once __DIR__ . '/include/bootstrap.php';
        $user = require_user();
        $branch = (int)($user['branch_id'] ?? 0);
        if ($branch < 1 || (int)($user['role_type'] ?? 0) === 2) {
            $pdfError('Select an active business branch.', 403);
        }
        $pdo = db();
        $permitted = false;
        foreach (['sales.php', 'sales-list.php', 'sales-view.php'] as $menuPath) {
            $stmt = $pdo->prepare('SELECT * FROM menus WHERE menu_path=? AND status=1 LIMIT 1');
            $stmt->execute([$menuPath]);
            $menu = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($menu && in_array(ACTION_PRINT, effective_actions_for_menu($user, $menu), true)) {
                $permitted = true;
                break;
            }
        }
        if (!$permitted) $pdfError('You do not have Sales Print permission.', 403);
        $refsRaw = $_POST['invoice_refs'] ?? null;
        $refs = is_string($refsRaw) && strlen($refsRaw) <= 360000
            ? json_decode($refsRaw, true) : null;
        $count = filter_var($_POST['invoice_count'] ?? null, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 2, 'max_range' => 500]]);
        if (!is_array($refs) || !array_is_list($refs) || $count === false || count($refs) !== $count) {
            $pdfError('Invalid dispatched invoice selection.');
        }
        $ids = [];
        foreach ($refs as $ref) {
            if (!is_string($ref) || strlen($ref) > 700 ||
                !preg_match('~^r1\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$~D', $ref)) {
                $pdfError('Invalid invoice reference.');
            }
            try { $id = (int)decryptReference($ref, 'sales_invoice'); }
            catch (Throwable $e) { $pdfError('Invalid invoice reference.'); }
            if ($id <= 0 || isset($ids[$id])) $pdfError('Duplicate or invalid invoice selection.');
            $ids[$id] = true;
        }
        $ids = array_keys($ids);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM sales_invoices WHERE branch_id=? '
            . 'AND document_type=4 AND status=2 '
            . 'AND (dispatched_at IS NOT NULL OR driver_employee_id IS NOT NULL) '
            . 'AND id IN (' . $placeholders . ')');
        $stmt->execute(array_merge([$branch], $ids));
        if ((int)$stmt->fetchColumn() !== count($ids)) {
            $pdfError('One or more selected invoices are not dispatched in your branch.', 403);
        }
        $encoded = $_POST['pdf_base64'] ?? null;
        if (!is_string($encoded) || strlen($encoded) < 50 || strlen($encoded) > 7200000) {
            $pdfError('Invalid combined PDF request.');
        }
        $pdf = base64_decode($encoded, true);
        unset($encoded, $_POST['pdf_base64']);
        if ($pdf === false || strlen($pdf) > 5 * 1024 * 1024 ||
            !str_starts_with($pdf, '%PDF-') ||
            !str_contains(substr($pdf, -2048), '%%EOF')) {
            $pdfError('Invalid combined PDF content.');
        }
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="dispatched-invoices.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    } catch (Throwable $e) {
        error_log('Sales dispatch print error: ' . $e->getMessage());
        $pdfError('Could not prepare combined invoice print. Please retry.', 500);
    }
}

require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Sales Dispatch & Collection';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="<?php echo web_h(app_theme_color()); ?>">
    <title><?php echo web_h((string)($pageTitle ?? app_name())); ?> · <?php echo web_h(app_name()); ?></title>
    <link rel="icon" type="image/png" sizes="32x32" href="/distributor/assets/images/favicon.ico?v=1">
    <link rel="shortcut icon" href="/distributor/assets/images/favicon.ico?v=1">
    <link rel="manifest" href="manifest.webmanifest?v=4">
    <?php render_frontend_config_script(); ?>
    <script src="assets/js/runtime.js"></script>
    <?php foreach ((isset($headStyles) && is_array($headStyles) ? $headStyles : []) as $styleUrl): ?>
    <link rel="stylesheet" href="<?php echo htmlspecialchars((string)$styleUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endforeach; ?>
    <link rel="stylesheet" href="assets/css/style.css">
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf-lib/1.17.1/pdf-lib.min.js" defer></script>
    <?php foreach ((isset($headScripts) && is_array($headScripts) ? $headScripts : []) as $scriptUrl): ?>
    <script src="<?php echo htmlspecialchars((string)$scriptUrl, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php endforeach; ?>
<style id="dispatch-modal-layout">
/* The shared AppModal controller uses these classes, not Bootstrap's modal markup. */
.sales-dispatch-page #appModalHost.open {
    position: fixed; inset: 0; z-index: var(--z-global-select, 1200);
    display: flex; align-items: center; justify-content: center;
    padding: 16px; background: rgba(15,23,42,.56);
    background: color-mix(in srgb, var(--modal-backdrop-bg,#0f172a) 56%, transparent);
    backdrop-filter: blur(var(--modal-backdrop-blur,2px));
    overflow: auto; overscroll-behavior: contain;
}
body.sales-dispatch-page.modal-open { overflow: hidden !important; }
.sales-dispatch-page #appModalDialog {
    position: relative; display: flex; flex-direction: column;
    width: 100%; max-width: var(--modal-md-width,620px); min-width: 0;
    max-height: calc(100vh - 32px); max-height: calc(100dvh - 32px);
    overflow: hidden; color: var(--ui-text); background: var(--ui-surface);
    border: 1px solid var(--ui-border); border-radius: 12px;
    box-shadow: var(--ui-shadow-lg,0 20px 50px #0003);
}
.sales-dispatch-page #appModalDialog[data-size="lg"] { max-width: var(--modal-lg-width,860px); }
.sales-dispatch-page #appModalDialog[data-size="xl"] { max-width: var(--modal-xl-width,1100px); }
.sales-dispatch-page #appModalDialog > :not([hidden]) {
    display: flex; flex-direction: column; min-height: 0; min-width: 0; overflow: hidden;
}
.sales-dispatch-page #appModalDialog .modal-header { flex: 0 0 auto; display:flex; align-items:center; justify-content:space-between; gap:12px; border-bottom:1px solid var(--ui-border); }
.sales-dispatch-page #appModalDialog .modal-header h2 { font-size: 1.05rem; margin:0; overflow-wrap:anywhere; }
.sales-dispatch-page #appModalDialog .modal-body { flex:1 1 auto; min-height:0; overflow:auto; overscroll-behavior:contain; overflow-wrap:anywhere; }
.sales-dispatch-page #appModalDialog .table-scroll { max-width:100%; overflow-x:auto; }
.sales-dispatch-page #appModalDialog .form-control,
.sales-dispatch-page #appModalDialog .form-select { width:100%; min-width:0; }
.sales-dispatch-page #appModalDialog .row > .col { min-width:0; }
.sales-dispatch-page #appModalDialog .dispatch-modal-actions { display:flex; flex-wrap:wrap; justify-content:flex-end; gap:8px; padding-top:12px; }
.sales-dispatch-page #appModalDialog .dispatch-modal-close { flex:0 0 auto; width:36px; height:36px; display:grid; place-items:center; font-size:22px; line-height:1; padding:0; }
.sales-dispatch-page #appModalDialog .dispatch-modal-actions .btn { white-space:normal; }
@media(max-width:600px) {
    .sales-dispatch-page #appModalHost.open { padding:8px; }
    .sales-dispatch-page #appModalDialog { max-height:calc(100vh - 16px); max-height:calc(100dvh - 16px); }
    .sales-dispatch-page #appModalDialog .modal-body { padding:12px !important; }
    .sales-dispatch-page #appModalDialog .modal-header { padding:10px 12px !important; }
    .sales-dispatch-page #appModalDialog .dispatch-modal-actions > .btn:not([hidden]) { flex:1 1 110px; }
}
</style>
</head>
<body class="sales-dispatch-page">
<div class="app-shell">
    <?php require __DIR__ . '/include/sidebar.php'; ?>
    <main class="main-stage">
        <?php require __DIR__ . '/include/topbar.php'; ?>
        <section class="page-content">
            <script src="assets/js/toaster.js"></script>
            <script src="assets/js/app.js"></script><script src="assets/js/automobile-local-thermal.js"></script>
            <?php $themeJsVersion = @filemtime(__DIR__ . '/assets/js/theme.js') ?: time(); ?>
            <script src="assets/js/theme.js?v=<?php echo (int)$themeJsVersion; ?>"></script>
            <script src="assets/js/layout.js"></script>
            <script src="assets/js/global-select.js"></script>
<div class="page-head"><div><h1>Sales Dispatch &amp; Collection</h1></div><a class="btn btn-outline-secondary" href="sales.php"><i data-lucide="arrow-left"></i> Sales Billing</a></div>
<div class="card mb-3">
 <div class="card-body d-flex align-items-center flex-wrap gap-2" role="tablist" aria-label="Dispatch and collection">
  <button id="tabDispatch" type="button" class="btn btn-primary btn-sm" role="tab" aria-selected="true" aria-controls="dispatchPanel" tabindex="0"><i data-lucide="truck"></i><span>Dispatch Orders</span></button>
  <button id="tabDelivery" type="button" class="btn btn-outline-secondary btn-sm" role="tab" aria-selected="false" aria-controls="deliveryPanel" tabindex="-1"><i data-lucide="clipboard-check"></i><span>Delivery Confirmation</span></button>
  <button id="tabCollection" type="button" class="btn btn-outline-secondary btn-sm" role="tab" aria-selected="false" aria-controls="collectionPanel" tabindex="-1"><i data-lucide="wallet"></i><span>Evening Collection</span></button>
 </div>
</div>
<div id="alertBox" class="alert alert-danger mb-3" role="alert" hidden></div>
<div id="dispatchPanel" role="tabpanel" aria-labelledby="tabDispatch">
 <div class="card mb-3">
  <div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap"><h2>Sales Bills &amp; Dispatch Invoices</h2><strong id="pCount">0</strong></div>
  <div class="card-body">
   <div class="row row-cols-2 row-cols-md-4 g-3">
    <div class="col"><div class="field mb-0"><label for="pFrom">From Date</label><input id="pFrom" type="date" class="form-control"></div></div>
    <div class="col"><div class="field mb-0"><label for="pTo">To Date</label><input id="pTo" type="date" class="form-control"></div></div>
    <div class="col"><div class="field mb-0"><label for="pLine">Line</label><select id="pLine" class="form-select"><option value="">All Lines</option></select></div></div>
    <div class="col"><div class="field mb-0"><label for="pCustomer">Customer</label><select id="pCustomer" class="form-select"><option value="">All Customers</option></select></div></div>
   </div>
   <div class="d-flex align-items-end flex-wrap gap-2 mt-3">
    <div class="field mb-0"><label for="pGenerate">Final Invoice</label><button id="pGenerate" type="button" class="btn btn-primary" disabled><i data-lucide="file-check"></i> Generate Final Invoice</button></div>
    <div class="field mb-0"><label for="rDispatch">Dispatch</label><button id="rDispatch" type="button" class="btn btn-success" disabled><i data-lucide="truck"></i> Dispatch Selected</button></div>
    <div class="field mb-0"><label for="hPaper">Print Paper</label><select id="hPaper" class="form-select"><option value="A4:L">A4 Landscape</option><option value="A4:P">A4 Portrait</option><option value="A5:L">A5 Landscape</option><option value="A5:P">A5 Portrait</option><option value="T58:P">58mm Thermal</option><option value="T80:P">80mm Thermal</option></select></div>
    <button id="hPrintSelected" type="button" class="btn btn-outline-secondary" disabled><i data-lucide="printer"></i> Print Selected</button>
    <button id="hPrintAll" type="button" class="btn btn-primary" disabled><i data-lucide="printer"></i> Overall Print</button>
    <button id="pPrintList" type="button" class="btn btn-outline-secondary" disabled><i data-lucide="list" ></i> Overall List Print</button>
   </div>
  </div>
  <div class="table-scroll"><table class="data-table"><thead><tr>
    <th><input type="checkbox" id="pAll" aria-label="Select all documents at the currently selected stage"></th>
    <th>Document / Status</th><th>Date</th><th>Customer</th><th>Line</th><th class="text-end">Items</th><th class="text-end">Invoice</th><th class="text-end">Paid</th><th class="text-end">Balance</th><th>Stock Availability</th><th>Delivery Status</th><th>Actions</th>
  </tr></thead><tbody id="pendingBody"><tr><td colspan="12" class="text-center">Loading...</td></tr></tbody></table></div>
  <div class="card-body d-flex align-items-center justify-content-between gap-2 flex-wrap"><span id="pSelection" class="text-body-secondary small">0 selected</span><span id="pCaption" class="text-body-secondary small" aria-live="polite">Today's orders</span><strong id="pAmount">₹0.00</strong></div>
 </div>
 <div id="pSuccess" class="alert alert-success mb-3" hidden><strong id="pSuccessText"></strong> <a id="pView" class="btn btn-outline-secondary btn-sm" href="sales-list.php">View Invoice</a></div>

</div>
<div id="deliveryPanel" role="tabpanel" aria-labelledby="tabDelivery" hidden>
 <div class="card mb-3"><div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap"><h2>Delivery Confirmation</h2><strong id="dCount">0</strong></div><div class="card-body">
  <div class="row row-cols-2 row-cols-md-4 g-3">
   <div class="col"><div class="field mb-0"><label for="dLine">Line</label><select id="dLine" class="form-select"><option value="">All Lines</option></select></div></div>
   <div class="col"><div class="field mb-0"><label for="dStatus">Status</label><select id="dStatus" class="form-select"><option value="pending">Pending Confirmation</option><option value="delivered">Delivered</option><option value="failed">Not Delivered / Cancelled</option><option value="">All</option></select></div></div>
   <div class="col"><div class="field mb-0"><label for="dFrom">From Date</label><input type="date" id="dFrom" class="form-control"></div></div>
   <div class="col"><div class="field mb-0"><label for="dTo">To Date</label><input type="date" id="dTo" class="form-control"></div></div>
  </div>
  <div class="d-flex gap-2 flex-wrap mt-3"><button id="dRefresh" type="button" class="btn btn-outline-secondary btn-sm"><i data-lucide="refresh-cw"></i> Refresh</button><button id="dPrint" type="button" class="btn btn-outline-secondary btn-sm" disabled><i data-lucide="printer"></i> List Print</button></div>
 </div><div class="table-scroll"><table class="data-table"><thead><tr><th>Invoice</th><th>Customer</th><th>Line</th><th>Dispatch Date</th><th>Attempt</th><th class="text-end">Amount</th><th>Delivery Status</th><th>Actions</th></tr></thead><tbody id="deliveryBody"><tr><td colspan="8">Loading...</td></tr></tbody></table></div></div>
</div>
<div id="deliveryModal" hidden>
 <div class="modal-header"><h2 id="deliveryModalTitle">Delivery Confirmation</h2><button type="button" class="btn btn-outline-secondary dispatch-modal-close" data-dispatch-close="deliveryCancel" aria-label="Close dialog">&times;</button></div>
 <div class="modal-body p-3"><form id="deliveryForm">
  <div id="deliveryModalInvoice" class="mb-3"></div>
  <div class="field"><label for="deliveryReason">Non-delivery Reason</label><select id="deliveryReason" class="form-select" required><option value="">Select reason</option><option>Shop Closed</option><option>Customer Unavailable</option><option>Customer Requested Another Day</option><option>Vehicle Issue</option><option>Other</option></select></div>
  <div class="field"><label for="deliveryNext">Next Dispatch Date (optional)</label><input type="date" id="deliveryNext" class="form-control"></div>
  <div class="field"><label for="deliveryRemarks">Remarks</label><textarea id="deliveryRemarks" class="form-control" maxlength="500" rows="3"></textarea></div>
  <div class="form-check my-3"><input type="checkbox" class="form-check-input" id="deliveryGoodsReturned" required><label class="form-check-label" for="deliveryGoodsReturned">All goods physically returned to stock; required tax document cancellation/reconciliation addressed.</label></div><p class="small text-body-secondary">This cancels the invoice in ERP, restores its stock and original Sales Bills, and retains its invoice number in history. Generate a new Final Invoice from Dispatch Orders.</p>
  <div id="deliveryFormError" class="text-danger small" role="alert"></div>
  <div class="dispatch-modal-actions"><button type="button" id="deliveryCancel" class="btn btn-outline-secondary">Cancel</button><button type="submit" id="deliverySave" class="btn btn-danger">Save Not Delivered</button></div>
 </form></div>
</div>
<div id="attemptModal" hidden><div class="modal-header"><h2 id="attemptModalTitle">Dispatch Attempt History</h2><button type="button" class="btn btn-outline-secondary dispatch-modal-close" data-modal-close aria-label="Close dialog">&times;</button></div><div class="modal-body p-3"><strong id="attemptTitle"></strong><div id="attemptDetails" class="mt-3"></div><div class="dispatch-modal-actions"><button type="button" id="attemptPrint" class="btn btn-outline-secondary" disabled>Print</button><button type="button" id="attemptClose" class="btn btn-primary" data-modal-close>Close</button></div></div></div>
<div id="stockModal" hidden><div class="modal-header"><h2 id="stockModalTitle">Stock Availability Details</h2><button type="button" class="btn btn-outline-secondary dispatch-modal-close" data-modal-close aria-label="Close dialog">&times;</button></div><div class="modal-body p-3"><strong id="stockTitle"></strong><div id="stockDetails" class="mt-2" aria-live="polite"></div><div class="dispatch-modal-actions"><a id="stockEdit" class="btn btn-outline-primary" target="_self" hidden><i data-lucide="pencil"></i> Edit Sales Bill</a><button type="button" id="stockClose" class="btn btn-primary" data-modal-close>Close</button></div></div></div>
<div id="collectionPanel" role="tabpanel" aria-labelledby="tabCollection" hidden>
 <div class="card mb-3"><div class="card-header"><h2>Evening Collection</h2></div><div class="card-body">
  <div class="row row-cols-2 row-cols-md-4 g-3">
   <div class="col"><div class="field mb-0"><label for="cDate">Collection Date</label><input id="cDate" type="date" class="form-control"></div></div>
   <div class="col"><div class="field mb-0"><label for="cLine">Line</label><select id="cLine" class="form-select"><option value="">All Lines</option></select></div></div>
   <div class="col"><div class="field mb-0"><label for="cPeriod">Delivered From</label><input id="cPeriod" type="date" class="form-control"></div></div>
  </div>
  <div class="d-flex align-items-center gap-2 flex-wrap mt-3"><a class="btn btn-outline-secondary btn-sm" href="customer-payment-list.php">Payment History</a><button id="cPrintList" type="button" class="btn btn-outline-secondary btn-sm" disabled><i data-lucide="printer"></i> Collection List Print</button></div>
  <details class="mt-3"><summary class="small text-body-secondary">Receipt Accounts</summary>
   <div class="row row-cols-1 row-cols-md-3 g-3 mt-1">
    <div class="col"><div class="field mb-0"><label for="cCashAccount">Cash Account</label><select id="cCashAccount" class="form-select"><option value="">Select Cash Account</option></select></div></div>
    <div class="col"><div class="field mb-0"><label for="cUpiAccount">UPI Account</label><select id="cUpiAccount" class="form-select"><option value="">Select Bank Account</option></select></div></div>
    <div class="col"><div class="field mb-0"><label for="cBankAccount">Bank Account</label><select id="cBankAccount" class="form-select"><option value="">Select Bank Account</option></select></div></div>
   </div>
  </details>
 </div></div>
 <div class="card mb-3"><div class="card-header d-flex align-items-center justify-content-between gap-2 flex-wrap"><h2>Customer Collection</h2><button id="cAddCustomer" type="button" class="btn btn-outline-secondary btn-sm"><i data-lucide="plus"></i> Add Customer</button></div>
  <div class="table-scroll"><table class="data-table"><thead><tr><th><input type="checkbox" id="cAll" aria-label="Select all customers"></th><th>Customer</th><th class="text-end">Due</th><th>Cash ₹</th><th>UPI ₹</th><th>Bank ₹</th><th class="text-end">Total</th></tr></thead><tbody id="collectionBody"><tr><td colspan="7" class="text-center">No collected invoices for the selected date and line.</td></tr></tbody></table></div>
  <div class="card-body d-flex align-items-center justify-content-between gap-2 flex-wrap"><strong>Total: <span id="cTotal">₹0.00</span></strong><button id="cSave" class="btn btn-primary" type="button" disabled>Save Bulk Collection</button></div>
 </div>
 <div id="cSuccess" class="alert alert-success" role="status" hidden></div>
</div>
<script>
(function(){'use strict';
const $=id=>document.getElementById(id), esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
const money=v=>'₹'+Number(v||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const today=()=>{const d=new Date();return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0')};
const month=()=>today().slice(0,8)+'01';
let masters={customers:[],lines:[],drivers:[],can_generate:false};let pending=[],pPicked=new Set(),ready=[],rPicked=new Set(),history=[],hPicked=new Set(),hFullCount=0,printAllowed=false,deliveryAllowed=false,reverseAllowed=false;
let deliveryRows=[],dSeq=0,dLoaded=false,dLimited=false,dCanPrint=false,dCanWrite=false,dCanReverse=false,modalRow=null,attemptData=null,attemptSeq=0;
let collectionCanPrint=false,collectionLoaded=false;
let payOptions={customers:[],accounts:[],lines:[]},colInvoices=[],colRows=[],otherRows=[],customerBalances={},busy=false,posted=false;let batchKey='';
let pendingLoadSeq=0,readyLoadSeq=0, historyLoadSeq=0, collectionLoadSeq=0;
let canEditBills=false,stockModalSeq=0;
let pendingTotal=0,readyTotal=0,pendingLimited=false,readyLimited=false;
const dispatchListLoaded={pending:false,ready:false,history:false};
const makeKey=()=>{const a=new Uint8Array(16);crypto.getRandomValues(a);return [...a].map(x=>x.toString(16).padStart(2,'0')).join('');};
function notify(msg,type='success'){if(window.showToast)showToast(msg,{type,duration:3});else if(type==='error')alert(msg);}
const dispatchModalTitles={deliveryModal:'deliveryModalTitle',attemptModal:'attemptModalTitle',stockModal:'stockModalTitle'};
function openDispatchModal(id,options={}){
 const content=$(id);
 if(!window.AppModal || !window.AppModal.open(content,{...options,focusSelector:'.dispatch-modal-close'})){
  notify('Could not open dialog. Refresh the page and try again.','error');return false;
 }
 $('appModalDialog').setAttribute('aria-labelledby',dispatchModalTitles[id]);
 return true;
}
document.addEventListener('click',e=>{const close=e.target.closest('[data-dispatch-close]');if(close){const target=$(close.dataset.dispatchClose);if(target&&!target.disabled)target.click();}});
function alertError(e){$('alertBox').textContent=e?.message||String(e||'Request failed.');$('alertBox').hidden=false;notify($('alertBox').textContent,'error');}
function clearAlert(){$('alertBox').hidden=true;}
function fill(id,items,prompt,value,label,keep=true){const el=$(id),v=keep?el.value:'';el.innerHTML='<option value="">'+esc(prompt)+'</option>'+items.map(x=>'<option value="'+esc(value(x))+'">'+esc(label(x))+'</option>').join('');if(v&&[...el.options].some(x=>x.value===v))el.value=v;}
function billEligible(r){return !r.next_dispatch_date||r.next_dispatch_date<=today();}
function pickCompatible(a,b){return !!a.customer_key&&a.customer_key===b.customer_key&&String(a.line_id)===String(b.line_id)&&!!a.salesperson_key&&a.salesperson_key===b.salesperson_key&&String(a.tax_mode)===String(b.tax_mode)&&String(a.sales_type_id)===String(b.sales_type_id)}
function rebuildPendingCustomers(){const lid=$('pLine').value;fill('pCustomer',masters.customers.filter(x=>!lid||String(x.line_id)===lid),'All customers',x=>x.ref,x=>x.customer_name+' · '+(x.customer_code||''));}
// One tbody for pending Sales Bills, Final Invoices awaiting dispatch and Dispatched Invoices.
// Only one document stage may have checked rows at a time: invoice, dispatch or print.
function updateDispatchCounts(){
 $('pCount').textContent=String(pendingTotal+readyTotal+hFullCount);
 const delivered=history.filter(isDelivered).length;
 const deliveryCounts=hFullCount===history.length?' · '+delivered+' Delivered · '+history.filter(r=>outcome(r)===2).length+' Not Delivered · '+history.filter(r=>outcome(r)===0).length+' Pending':'';
 $('pCaption').textContent=pendingTotal+' Sales Bill(s) · '+readyTotal+' Awaiting · '+hFullCount+' Dispatched'+deliveryCounts
  +(pendingLimited||readyLimited||hFullCount>history.length?' · Narrow filters for more.':'');
}
function updateDispatchSelection(){
 const bills=pending.filter(x=>pPicked.has(x.ref));
 const awaiting=ready.filter(x=>rPicked.has(x.ref));
 const printed=history.filter(x=>hPicked.has(x.ref));
 const stage=awaiting.length?'ready':bills.length?'pending':printed.length?'history':pending.length?'pending':ready.length?'ready':'history';
 const current=stage==='ready'?awaiting:stage==='pending'?bills:printed;
 const all=stage==='ready'?ready:stage==='pending'?pending.filter(billEligible):history;
 $('pAmount').textContent=money(current.reduce((sum,x)=>sum+Number(x.grand_total),0));
 $('pSelection').textContent=current.length
  ? current.length+(stage==='ready'?' Final Invoice(s) selected for dispatch':stage==='pending'?' Sales Bill(s) selected for invoicing':' Dispatched Invoice(s) selected for printing')
  : '0 selected · Check a row, then use the action for its status';
 $('pGenerate').disabled=busy||!bills.length||!!awaiting.length||!!printed.length||!masters.can_generate;
 $('rDispatch').disabled=busy||!awaiting.length||!!bills.length||!!printed.length||!masters.can_generate;
 $('hPrintSelected').disabled=busy||!printAllowed||!printed.length||!!bills.length||!!awaiting.length;
 $('hPrintAll').disabled=busy||!printAllowed||!history.length||hFullCount>500;
 const listComplete=dispatchListComplete();
 $('pPrintList').disabled=busy||!printAllowed||!listComplete||!(pending.length+ready.length+history.length);
 $('pPrintList').title=!listComplete?'Wait for all lists to load, or narrow the filters if results are limited.':'Print all filtered documents as a single summary list';
 document.querySelectorAll('#pendingBody .hDelivery').forEach(btn=>{btn.disabled=busy||!deliveryAllowed||!dispatchListLoaded.history||(btn.dataset.status==='1'&&!reverseAllowed);});
 $('pAll').checked=!!all.length&&current.length===all.length;
 $('pAll').indeterminate=current.length>0&&current.length<all.length;
 $('pAll').title=stage==='ready'?'Select all awaiting dispatch':stage==='pending'?'Select compatible Sales Bills':'Select all filtered dispatched invoices';
}
function pUpdate(){updateDispatchSelection();}
function rUpdate(){updateDispatchSelection();}
function outcome(r){return Number(r.delivery_outcome??(Number(r.dispatch_status)===2?1:0));}
function isDelivered(r){return outcome(r)===1;}
function deliveryLabel(r){return Number(r.invoice_status)===3?'Not Delivered / Cancelled':(['Pending Confirmation','Delivered','Not Delivered'][outcome(r)]||'Unknown');}
function outcomeText(r){return '<strong class="'+(outcome(r)===1?'text-success':outcome(r)===2?'text-danger':'text-body-secondary')+'">'+deliveryLabel(r)+'</strong>';}
function attemptDate(r){return r.attempt_dispatched_at||'Unknown (legacy)';}
function rowActions(r,allowed,canReverse=false){
 const pending=outcome(r)===0&&Number(r.invoice_status)!==3;
 const failed=outcome(r)===2&&Number(r.invoice_status)!==3;
 const ref=esc(r.ref);
 return '<div class="d-flex align-items-center flex-wrap gap-2">'+(pending&&allowed?'<button type="button" class="btn btn-success btn-sm hDelivery" data-status="2" data-ref="'+ref+'">Delivered</button>':'')+((pending||failed)&&allowed&&canReverse?'<button type="button" class="btn btn-outline-danger btn-sm hDelivery" data-status="1" data-ref="'+ref+'">'+(failed?'Restore Sales Bills':'Not Delivered')+'</button>':'')+'<button type="button" class="btn btn-outline-secondary btn-sm hAttempts" data-ref="'+ref+'" title="Dispatch history">History</button></div>';
}
function deliveryCell(r){return '<td>'+outcomeText(r)+'<div class="small text-body-secondary">Attempt '+esc(r.attempt_no)+' · '+esc(attemptDate(r))+'</div>'+rowActions(r,deliveryAllowed,reverseAllowed)+'</td>';}
function stockCell(r){const status=r.stock_status;const cls=status==='available'?'text-success':status==='shortage'?'text-danger':'text-body-secondary';const label=status==='available'?'Available':status==='shortage'?'Not Available':'Check Stock';return '<td><div class="d-flex align-items-center gap-1 flex-wrap"><span class="'+cls+' fw-semibold">'+label+'</span><button type="button" class="btn btn-outline-secondary btn-sm pStock" data-ref="'+esc(r.ref)+'" title="Stock availability details" aria-label="Stock details for '+esc(r.document_no)+'"><i data-lucide="info"></i></button></div></td>';}
function pRender(){
 const invoiceRows=ready.map(r=>'<tr class="'+(rPicked.has(r.ref)?'selected':'')+'"><td><input type="checkbox" class="rCheck" data-ref="'+esc(r.ref)+'" '+(rPicked.has(r.ref)?'checked':'')+' aria-label="Select Final Invoice '+esc(r.document_no)+' for dispatch"></td><td><strong>'+esc(r.document_no)+'</strong><div class="text-body-secondary small">Final Invoice · Awaiting Dispatch</div></td><td>'+esc(r.document_date)+'</td><td>'+esc(r.customer_name)+'</td><td>'+esc(r.line_name||'—')+'</td><td class="text-end">—</td><td class="text-end">'+money(r.grand_total)+'</td><td class="text-end">—</td><td class="text-end">—</td><td>—</td><td>—</td><td><a class="btn btn-outline-secondary btn-sm" href="sales-view.php?ref='+encodeURIComponent(r.ref)+'">View</a></td></tr>');
 const billRows=pending.map(r=>'<tr class="'+(pPicked.has(r.ref)?'selected':'')+'"><td><input type="checkbox" class="pCheck" data-ref="'+esc(r.ref)+'" '+(pPicked.has(r.ref)?'checked':'')+(!billEligible(r)?' disabled':'')+' aria-label="Select Sales Bill '+esc(r.document_no)+' for invoicing"></td><td><strong>'+esc(r.document_no)+'</strong><div class="text-body-secondary small">Sales Bill · '+(r.restored_at?'Restored / Pending':'Pending')+'</div>'+(r.next_dispatch_date?'<div class="small">Next dispatch: '+esc(r.next_dispatch_date)+'</div>':'')+'</td><td>'+esc(r.document_date)+'</td><td>'+esc(r.customer_name)+'</td><td>'+esc(r.line_name||'—')+'</td><td class="text-end">'+esc(r.item_count)+'</td><td class="text-end">'+money(r.grand_total)+'</td><td class="text-end">—</td><td class="text-end">—</td>'+stockCell(r)+'<td>—</td><td>'+(canEditBills?'<a class="btn btn-outline-secondary btn-sm pEdit" href="'+esc(billEditUrl(r.ref))+'" target="_self" title="Edit Sales Bill" aria-label="Edit '+esc(r.document_no)+'"><i data-lucide="pencil"></i></a>':'—')+'</td></tr>');
 const dispatchedRows=history.map(r=>'<tr class="'+(hPicked.has(r.ref)?'selected':'')+'"><td><input type="checkbox" class="hCheck" data-ref="'+esc(r.ref)+'" '+(hPicked.has(r.ref)?'checked':'')+' aria-label="Select dispatched invoice '+esc(r.document_no)+' for printing"></td><td><strong>'+esc(r.document_no)+'</strong><div class="text-body-secondary small">Final Invoice · Dispatched</div></td><td>'+esc(r.document_date)+'</td><td>'+esc(r.customer_name)+'</td><td>'+esc(r.line_name||'—')+'</td><td class="text-end">—</td><td class="text-end">'+money(r.grand_total)+'</td><td class="text-end">'+money(r.paid)+'</td><td class="text-end">'+money(r.balance)+'</td><td>—</td>'+deliveryCell(r)+'<td><div class="d-flex align-items-center gap-2 flex-wrap"><a class="btn btn-outline-secondary btn-sm" href="sales-view.php?ref='+encodeURIComponent(r.ref)+'">View</a><button type="button" data-ref="'+esc(r.ref)+'" class="btn btn-outline-secondary btn-sm hSingle">Print</button></div></td></tr>');
 $('pendingBody').innerHTML=[...invoiceRows,...billRows,...dispatchedRows].join('')||'<tr><td colspan="12" class="text-center text-body-secondary small">No Sales Bills or dispatch invoices found for these filters.</td></tr>';
 updateDispatchCounts();updateDispatchSelection();
 if(window.lucide?.createIcons)window.lucide.createIcons();
}
function rRender(){pRender();}
async function loadPending(){
 const seq=++pendingLoadSeq;dispatchListLoaded.pending=false;clearAlert();pPicked.clear();pUpdate();
 const q=new URLSearchParams({action:'dispatch_orders',from:$('pFrom').value,to:$('pTo').value,line_id:$('pLine').value,customer_ref:$('pCustomer').value});
 try{
  const d=(await App.api('api/sales.php?'+q)).data||{};
  if(seq!==pendingLoadSeq)return;
  canEditBills=!!d.can_edit_bills;pending=d.rows||[];pendingTotal=Number(d.total||0);pendingLimited=!!d.limited;dispatchListLoaded.pending=true;pRender();
 }catch(e){if(seq!==pendingLoadSeq)return;canEditBills=false;pending=[];pendingTotal=0;pendingLimited=false;pRender();alertError(e);}
}
async function generate(){
 if(busy||!pPicked.size)return;
 const items=pending.filter(x=>pPicked.has(x.ref));
 if(!confirm('Generate Final Invoice from '+items.length+' selected Sales Bill(s)?\nAfter generation, select the Final Invoice checkbox AGAIN to dispatch. Stock posts once at Final Invoice generation.'))return;
 busy=true;pUpdate();rUpdate();clearAlert();
 try{
  const preview=await fetchStock(items.map(x=>x.ref));
  if(preview.status!=='available'){showStock(items.map(x=>x.ref),preview);notify('Stock is insufficient for the selected orders. Review stock details.','error');return;}
  const d=(await App.api('api/sales.php',{method:'POST',body:{action:'dispatch_generate',orders:items.map(x=>x.ref)}})).data||{};
  notify('Final Invoice '+d.invoice_no+' generated. Select the invoice again to dispatch.');
  $('pSuccessText').textContent='Final Invoice generated: '+d.invoice_no+' · '+money(d.amount)+' · Awaiting dispatch';
  $('pView').href='sales-view.php?ref='+encodeURIComponent(d.ref||'');$('pSuccess').hidden=false;
  await Promise.all([loadPending(),loadReady(),loadHistory()]);
 }catch(e){alertError(e);if(/insufficient.*stock|batch stock changed/i.test(String(e?.message||e)))showStock(items.map(x=>x.ref));}finally{busy=false;pUpdate();rUpdate();}
}
async function loadReady(){
 const seq=++readyLoadSeq;dispatchListLoaded.ready=false;rPicked.clear();rUpdate();
 // Match the active order date filters for every document stage.
 const q=new URLSearchParams({action:'dispatch_ready',from:$('pFrom').value,to:$('pTo').value,
  line_id:$('pLine').value,customer_ref:$('pCustomer').value});
 try{
  const d=(await App.api('api/sales.php?'+q)).data||{};
  if(seq!==readyLoadSeq)return;
  ready=d.rows||[];readyTotal=Number(d.total||0);readyLimited=!!d.limited;dispatchListLoaded.ready=true;pRender();
  if(d.limited)notify('More than 500 invoices await dispatch. Narrow the Line or Customer filter.','error');
 }catch(e){if(seq!==readyLoadSeq)return;ready=[];readyTotal=0;readyLimited=false;pRender();alertError(e);}
}
async function dispatchSelected(){
 if(busy||!rPicked.size)return;
 const chosen=ready.filter(x=>rPicked.has(x.ref));
 if(!confirm('Confirm dispatch of '+chosen.length+' checked Final Invoice(s)?\nNo new invoice or stock deduction will occur.'))return;
 busy=true;pUpdate();rUpdate();clearAlert();
 try{const d=(await App.api('api/sales.php',{method:'POST',body:{action:'dispatch_confirm',invoices:chosen.map(x=>x.ref)}})).data||{};
  notify(d.count+' Final Invoice(s) dispatched.');
  $('pSuccessText').textContent=d.count+' Final Invoice(s) dispatched · '+money(d.amount);
  $('pSuccess').hidden=false;
  await Promise.all([loadReady(),loadHistory(),loadPending()]);
 }catch(e){alertError(e);}finally{busy=false;pUpdate();rUpdate();}
}
function findDeliveryRow(ref){return [...history,...deliveryRows].find(r=>r.ref===ref);}
function updateDelivery(ref,status){
 if(busy)return;const row=findDeliveryRow(ref);if(!row||Number(row.invoice_status)===3||(status===2?outcome(row)!==0:![0,2].includes(outcome(row))))return;const main=history.includes(row);if(!(main?deliveryAllowed&&dispatchListLoaded.history:dCanWrite&&dLoaded))return;if(status===1&&!(main?reverseAllowed:dCanReverse))return;
 if(status===2){if(confirm('Mark '+row.document_no+' as Delivered?'))saveOutcome(row,2);return;}
 modalRow=row;$('deliveryForm').reset();$('deliveryFormError').textContent='';$('deliveryModalInvoice').textContent=row.document_no+' · '+row.customer_name+' · Attempt '+row.attempt_no;
 $('deliveryNext').min=today();$('deliveryRemarks').required=false;if(outcome(row)===2){$('deliveryReason').value=row.failure_reason||'';$('deliveryRemarks').value=row.remarks||'';$('deliveryNext').value=row.next_dispatch_date>=today()?row.next_dispatch_date:'';$('deliveryRemarks').required=$('deliveryReason').value==='Other';}
 openDispatchModal('deliveryModal',{size:'md',closeOnBackdrop:false,closeOnEscape:false});
}
async function saveOutcome(row,status,extra={}){
 if(busy)return;busy=true;pUpdate();renderOperational();$('deliverySave').disabled=true;$('deliveryCancel').disabled=true;
 try{
  const result=(await App.api('api/sales.php',{method:'POST',body:{action:'dispatch_delivery',ref:row.ref,attempt_no:Number(row.attempt_no),delivery_status:status,...extra}})).data||{};
  if(status===1)AppModal.close();notify(status===2?row.document_no+' marked Delivered.':row.document_no+' cancelled; stock restored. Sales Bills: '+(result.restored_orders||[]).join(', '));
  await refreshOperational();
 }catch(e){if(status===1)$('deliveryFormError').textContent=e?.message||String(e);else alertError(e);}
 finally{busy=false;$('deliverySave').disabled=false;$('deliveryCancel').disabled=false;pRender();renderOperational();}
}
$('deliveryReason').addEventListener('change',()=>{$('deliveryRemarks').required=$('deliveryReason').value==='Other';});
$('deliveryCancel').addEventListener('click',()=>{if(!busy)AppModal.close();});
$('deliveryForm').addEventListener('submit',e=>{e.preventDefault();if(modalRow)saveOutcome(modalRow,1,{failure_reason:$('deliveryReason').value,remarks:$('deliveryRemarks').value,next_dispatch_date:$('deliveryNext').value,goods_returned_confirmed:$('deliveryGoodsReturned').checked});});
function hUpdate(){updateDispatchSelection();}
function hRender(){pRender();}
async function loadHistory(selectRef=''){
 const seq=++historyLoadSeq;dispatchListLoaded.history=false;clearAlert();hPicked.clear();hUpdate();
 const q=new URLSearchParams({action:'dispatch_invoices',from:$('pFrom').value,to:$('pTo').value,
  line_id:$('pLine').value,customer_ref:$('pCustomer').value});
 try{
  const d=(await App.api('api/sales.php?'+q)).data||{};
  if(seq!==historyLoadSeq)return;
  history=d.rows||[];hFullCount=Number(d.total||0);printAllowed=!!d.can_print;deliveryAllowed=!!d.can_update_delivery;reverseAllowed=!!d.can_reverse_delivery;dispatchListLoaded.history=true;
  if(selectRef&&history.some(x=>x.ref===selectRef))hPicked.add(selectRef);
  hRender();
 }catch(e){if(seq!==historyLoadSeq)return;history=[];hFullCount=0;hRender();alertError(e);}
}

// Read-only report using the same authorized, filtered data already displayed.
// Do not print a partial list while a request is pending or an API limit applies.
function dispatchListComplete(){
 return Object.values(dispatchListLoaded).every(Boolean)&&!pendingLimited&&!readyLimited&&
  pendingTotal===pending.length&&readyTotal===ready.length&&hFullCount===history.length;
}
function dispatchListReport(){
 const groups=[{label:'Awaiting Dispatch',rows:ready},{label:'Sales Bill - Pending',rows:pending},{label:'Delivered',rows:history.filter(isDelivered),isHistory:true},{label:'Pending Confirmation',rows:history.filter(r=>outcome(r)===0),isHistory:true},{label:'Not Delivered',rows:history.filter(r=>outcome(r)===2),isHistory:true}];
 const total=(rows,key)=>rows.reduce((sum,r)=>sum+(Number(r[key])||0),0);
 const fmt=v=>Number(v||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
 const label=id=>$(id).selectedOptions[0]?.textContent||'All';
 const date=v=>v?String(v).split('-').reverse().join('-'):'All';
 let sn=0;
 const rows=groups.flatMap(g=>g.rows.map(r=>{
  const isHistory=!!g.isHistory;
  return '<tr><td class="n">'+(++sn)+'</td><td>'+esc(r.document_no)+'</td><td>'+esc(g.rows===pending&&r.restored_at?'Sales Bill - Restored':g.label)+'</td><td>'+esc(isHistory?attemptDate(r):date(r.document_date))+'</td><td>'+esc(r.customer_name)+'</td><td>'+esc(r.line_name||'—')+'</td><td class="n">'+(g.rows===pending?esc(r.item_count??'—'):'—')+'</td><td class="n">'+fmt(r.grand_total)+'</td><td class="n">'+(isHistory?fmt(r.paid):'—')+'</td><td class="n">'+(isHistory?fmt(r.balance):'—')+'</td></tr>';
 })).join('');
 const all=groups.flatMap(g=>g.rows);
 const summary=groups.map(g=>'<tr><td>'+esc(g.label)+'</td><td class="n">'+g.rows.length+'</td><td class="n">'+fmt(total(g.rows,'grand_total'))+'</td></tr>').join('');
 return '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Sales Dispatch - Overall List</title><style>'+
 '@page{size:A4 landscape;margin:12mm}*{box-sizing:border-box}body{font:12px Arial,sans-serif;color:#111;margin:18px}h1{font-size:19px;margin:0 0 8px}h2{font-size:14px;margin:14px 0 6px}.meta{display:flex;flex-wrap:wrap;gap:6px 20px;margin-bottom:12px}.meta span{overflow-wrap:anywhere}table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{border:1px solid #aaa;padding:6px;vertical-align:top;overflow-wrap:anywhere}th{background:#eee;text-align:left}thead{display:table-header-group}tr{break-inside:avoid;page-break-inside:avoid}.n{text-align:right;white-space:normal;font-variant-numeric:tabular-nums}.summary{width:100%;max-width:560px;break-inside:avoid}.note{font-size:11px;margin-top:8px}.actions{display:flex;gap:8px;margin:0 0 12px}button{font:inherit;padding:7px 12px;cursor:pointer}@media print{body{margin:0}.actions{display:none}th{print-color-adjust:exact;-webkit-print-color-adjust:exact}}'+
 '</style></head><body><div class="actions"><button id="printReport" type="button">Print / Save PDF</button><button id="closeReport" type="button">Close</button></div><h1>Sales Dispatch - Overall List</h1><div class="meta"><span><b>From:</b> '+esc(date($("pFrom").value))+'</span><span><b>To:</b> '+esc(date($("pTo").value))+'</span><span><b>Line:</b> '+esc(label('pLine'))+'</span><span><b>Customer:</b> '+esc(label('pCustomer'))+'</span><span><b>Documents:</b> '+all.length+'</span></div>'+
 '<table><colgroup><col style="width:4%"><col style="width:13%"><col style="width:13%"><col style="width:9%"><col style="width:16%"><col style="width:11%"><col style="width:5%"><col style="width:10%"><col style="width:9%"><col style="width:10%"></colgroup><thead><tr><th class="n">S.No</th><th>Document No.</th><th>Status</th><th>Date</th><th>Customer</th><th>Line</th><th class="n">Items</th><th class="n">Amount (₹)</th><th class="n">Paid (₹)</th><th class="n">Balance (₹)</th></tr></thead><tbody>'+rows+'</tbody></table>'+
 '<h2>Stage Summary</h2><table class="summary"><thead><tr><th>Status</th><th class="n">Count</th><th class="n">Amount (₹)</th></tr></thead><tbody>'+summary+'<tr><th>All listed documents</th><th class="n">'+all.length+'</th><th class="n">'+fmt(total(all,'grand_total'))+'</th></tr><tr><td colspan="2">Dispatched settlement total (₹)</td><td class="n">'+fmt(total(history,'paid'))+'</td></tr><tr><td colspan="2">Dispatched balance total (₹)</td><td class="n">'+fmt(total(history,'balance'))+'</td></tr></tbody></table><p class="note">The all-document total includes pending Sales Bills and is not posted sales revenue. Restored Sales Bills carry forward until regenerated; cancelled invoice history is in Delivery Confirmation. Paid represents allocated settlement; it may include credits and discounts. A dash means not shown for that stage.</p></body></html>';
}
function printDispatchList(){
 if(busy||!printAllowed){notify('Print is currently unavailable.','error');return;}
 if(!dispatchListComplete()){notify('Wait for the lists to load or narrow filters to print a complete list.','error');return;}
 if(!(pending.length+ready.length+history.length)){notify('No documents to print.','error');return;}
 const tab=window.open('about:blank','_blank');
 if(!tab){notify('Allow popups to print the dispatch list.','error');return;}
 try{
  const html=dispatchListReport();
  tab.document.open();tab.document.write(html);tab.document.close();
  tab.document.getElementById('printReport').addEventListener('click',()=>tab.print());
  tab.document.getElementById('closeReport').addEventListener('click',()=>tab.close());
  tab.opener=null;
  tab.focus();tab.print();
 }catch(e){tab.close();alertError(e);}
}

function paper(){const [size,orientation]=$('hPaper').value.split(':');return {paper_size:size,paper_orientation:orientation};}
function printSingle(ref){if(!printAllowed){notify('Print permission denied.','error');return;}if(AutoLocalThermal.isThermal(paper().paper_size)){AutoLocalThermal.printSaved(ref,paper().paper_size).then(r=>notify('Thermal print sent to '+r.printer)).catch(alertError);return;}const form=document.createElement('form');form.method='POST';form.action='sales-print.php';form.target='_blank';form.style.display='none';const data={ref,auth_token:String(App.getToken?.()||''),...paper()};for(const [k,v] of Object.entries(data)){const el=document.createElement('input');el.type='hidden';el.name=k;el.value=v;form.append(el);}document.body.append(form);form.submit();form.remove();}
// Merge original Sales PDF pages and POST the combined file back to
// sales-dispatch.php itself, without a separate print PHP file or a blob URL.
async function printMerged(list){
 if(!printAllowed||!list.length)return;
 if(list.length===1){printSingle(list[0].ref);return;}
 const thermalPaper=paper().paper_size;
 if(AutoLocalThermal.isThermal(thermalPaper)){
  if(!confirm('Send '+list.length+' receipts directly to the selected thermal printer?'))return;
  let completed=0;const btns=[$('hPrintSelected'),$('hPrintAll')];btns.forEach(b=>b.disabled=true);
  try{for(const row of list){await AutoLocalThermal.printSaved(row.ref,thermalPaper);completed++;}notify(completed+' receipts sent.');}
  catch(e){notify(completed+' receipts accepted before failure. '+e.message,'error');}finally{hUpdate();}return;
 }
 if(!window.PDFLib){notify('PDF merge library unavailable. Check the internet connection.','error');return;}
 if(hFullCount>500&&list.length===history.length){notify('Narrow the date filters to 500 or fewer dispatched invoices.','error');return;}
 const tab=window.open('about:blank','dispatch_pdf_'+Date.now());
 if(!tab){notify('Allow popups for combined invoice printing.','error');return;}
 tab.document.write('<p>Preparing dispatched invoices…</p>');
 const btns=[$('hPrintSelected'),$('hPrintAll')];btns.forEach(b=>b.disabled=true);
 try{
  const output=await PDFLib.PDFDocument.create();const token=String(App.getToken?.()||'');
  if(!token)throw new Error('Please sign in again.');
  for(let i=0;i<list.length;i++){
   const fd=new FormData();
   for(const [k,v] of Object.entries({ref:list[i].ref,auth_token:token,...paper()}))fd.append(k,v);
   const response=await fetch('sales-print.php',{method:'POST',body:fd,credentials:'same-origin',cache:'no-store'});
   if(!response.ok||!(response.headers.get('content-type')||'').toLowerCase().includes('application/pdf'))
    throw new Error('Print failed for '+list[i].document_no+': '+(await response.text()).slice(0,180));
   const src=await PDFLib.PDFDocument.load(await response.arrayBuffer());
   const pages=await output.copyPages(src,src.getPageIndices());pages.forEach(p=>output.addPage(p));
   if(i%8===0)tab.document.body.textContent='Combining '+(i+1)+' / '+list.length+' invoices…';
  }
  const bytes=await output.save();
  // Default PHP post_max_size is often 8 MB. Keep the PDF well below that.
  if(bytes.length>5*1024*1024)throw new Error('The combined PDF exceeds 5 MB. Narrow the date range and print in smaller batches.');
  let raw='';const chunkSize=32768;
  for(let offset=0;offset<bytes.length;offset+=chunkSize)
   raw+=String.fromCharCode.apply(null,bytes.subarray(offset,offset+chunkSize));
  const pdf64=btoa(raw);
  const form=document.createElement('form');form.method='POST';form.action='sales-dispatch.php?print=combined';
  form.target=tab.name||'dispatch_pdf_window';
  const fields={pdf_base64:pdf64,invoice_count:String(list.length),invoice_refs:JSON.stringify(list.map(x=>x.ref)),auth_token:token};
  for(const [name,value] of Object.entries(fields)){
   const input=document.createElement('input');input.type='hidden';input.name=name;input.value=value;form.append(input);
  }
  document.body.append(form);form.submit();form.remove();
  notify(list.length+' invoices prepared for printing.');
 }catch(e){tab.document.body.textContent=e.message;alertError(e);}finally{hUpdate();}
}
function accountFor(mode){return mode===1?$('cCashAccount').value:mode===2?$('cUpiAccount').value:$('cBankAccount').value;}
function populateAccounts(){const accounts=payOptions.accounts||[];
 for(const [id,type] of [['cCashAccount',1],['cUpiAccount',2],['cBankAccount',2]]){
  const el=$(id),old=el.value,items=accounts.filter(x=>Number(x.account_type)===type);
  el.innerHTML='<option value="">Select Account</option>'+items.map(x=>'<option value="'+esc(x.ref)+'">'+esc(x.account_name)+'</option>').join('');
  el.value=items.some(x=>x.ref===old)?old:(items[0]?.ref||'');
 }
}
function freshAmounts(){return {cash:'',upi:'',bank:''};}
function freshReferences(){return {upi:'',bank:''};}
function rowMoney(r){return ['cash','upi','bank'].reduce((s,k)=>s+(Number(r.amounts[k])||0),0);}
function validAmounts(r){return ['cash','upi','bank'].every(k=>r.amounts[k]===''||/^(?:0|[0-9]+)(?:\.[0-9]{1,2})?$/.test(r.amounts[k]));}
function customerOptions(r){
 const line=$('cLine').value;
 const used=new Set([...colRows,...otherRows].filter(x=>x!==r&&x.customer_key).map(x=>x.customer_key));
 const allowedLines=new Set((masters.lines||[]).map(x=>String(x.id)));
 const customers=(payOptions.customers||[]).filter(x=>allowedLines.has(String(x.line_id))&&(!line||String(x.line_id)===line)&&!used.has(x.customer_key));
 return '<select class="form-select form-select-sm otherCustomer" aria-label="Customer"><option value="">Select Customer</option>'+customers.map(x=>'<option value="'+esc(x.ref)+'"'+(x.ref===r.customer_ref?' selected':'')+'>'+esc(x.customer_name)+' · '+esc(x.customer_code)+'</option>').join('')+'</select>';
}
function againstOptions(r){return '<select class="form-select form-select-sm mt-1 payAgainst" aria-label="Payment Against"><option value="2"'+(r.for===2?' selected':'')+'>Overall (Opening → Oldest Invoice)</option><option value="1"'+(r.for===1?' selected':'')+'>Opening Balance</option><option value="4"'+(r.for===4?' selected':'')+'>Advance</option></select>';}
function amountCell(r,key,label){const amount=r.amounts[key]||'';return '<input class="form-control form-control-sm amountValue" data-mode="'+key+'" inputmode="decimal" aria-label="'+label+' amount" placeholder="0.00" value="'+esc(amount)+'">'+(key==='cash'?'':'<input class="form-control form-control-sm receipt-reference mt-1" data-mode="'+key+'" aria-label="'+label+' reference" placeholder="'+(key==='upi'?'UPI UTR':'Bank reference')+'" maxlength="100" value="'+esc(r.references[key]||'')+'"'+(Number(amount)>0?'':' hidden')+'>');}
function rowDue(r){
 const balance=customerBalances[r.customer_key]||{};
 if(r.for===4)return 0;
 if(r.for===1)return Number(balance.opening_outstanding||0);
 return Number(balance.total_outstanding||0);
}
function renderOneRow(r,i,kind){
 const dispatched=kind==='dispatch';
 const label=dispatched?'<strong>'+esc(r.name)+'</strong><div class="text-body-secondary small mt-1">'+r.invoices.length+' delivered invoice(s) · Overall allocation</div>':customerOptions(r)+againstOptions(r);
 return '<tr data-kind="'+kind+'" data-index="'+i+'"><td><input class="rowSelected" type="checkbox"'+(r.selected?' checked':'')+' aria-label="Select customer"></td><td>'+label+'</td><td class="text-end">'+(r.for===4?'Advance':money(rowDue(r)))+'</td><td>'+amountCell(r,'cash','Cash')+'</td><td>'+amountCell(r,'upi','UPI')+'</td><td>'+amountCell(r,'bank','Bank')+'</td><td class="text-end"><strong class="rowTotal">'+money(rowMoney(r))+'</strong></td></tr>';
}
function collectionTotal(){return [...colRows,...otherRows].filter(r=>r.selected).reduce((s,r)=>s+rowMoney(r),0);}
function refreshCollectionTotals(){const selected=[...colRows,...otherRows].filter(r=>r.selected);
 $('cPrintList').disabled=busy||!collectionLoaded||!collectionCanPrint||![...colRows,...otherRows].some(r=>r.customer_ref);$('cTotal').textContent=money(collectionTotal());$('cSave').disabled=posted||busy||!collectionLoaded||!selected.some(r=>rowMoney(r)>0);
 const all=[...colRows,...otherRows];$('cAll').checked=!!all.length&&selected.length===all.length;$('cAll').indeterminate=selected.length>0&&selected.length<all.length;
}
function renderCollection(){const rows=[...colRows.map((r,i)=>renderOneRow(r,i,'dispatch')),...otherRows.map((r,i)=>renderOneRow(r,i,'other'))];
 $('collectionBody').innerHTML=rows.length?rows.join(''):'<tr><td colspan="7" class="text-center text-body-secondary small">No customers loaded. Use Add Customer to collect another receipt.</td></tr>';
 refreshCollectionTotals();
}
async function loadCollection(){const seq=++collectionLoadSeq;collectionLoaded=false;refreshCollectionTotals();clearAlert();
 const lineId=$('cLine').value||'0';
 const q=new URLSearchParams({action:'dispatch_invoices',from:$('cPeriod').value,to:$('cDate').value,line_id:lineId==='0'?'':lineId,only_due:'1',delivery_filter:'delivered'});
 const b=new URLSearchParams({dispatch_balances:'1',line_id:lineId});
 try{
  const [response,balancesResponse]=await Promise.all([
    App.api('api/sales.php?'+q),App.api('api/customer-payments.php?'+b)
  ]);
  if(seq!==collectionLoadSeq)return;
  const d=response.data||{};
  if(d.limited){notify('More than 500 invoices: narrow collection dates.','error');return;}
  collectionCanPrint=!!d.can_print;customerBalances=balancesResponse.data?.balances||{};
  colInvoices=d.rows||[];
  const groups=new Map();
  for(const inv of colInvoices){
   // Never group by customer_ref: its AES-GCM IV makes a new value on every encryption.
   const key=inv.customer_key;
   if(!key){throw new Error('Customer grouping key is missing. Update api/sales.php and retry.');}
   if(!Object.prototype.hasOwnProperty.call(customerBalances,key)){throw new Error('Customer balance could not be verified. Check that the customer is active and retry.');}
   let customer=groups.get(key);
   if(!customer){
    customer={customer_key:key,name:inv.customer_name,customer_ref:inv.customer_ref,
      invoices:[],for:2,amounts:freshAmounts(),references:freshReferences(),selected:false};
    groups.set(key,customer);
   }
   customer.invoices.push(inv);
  }
  colRows=[...groups.values()];otherRows=[];
  // If the loaded dispatches all belong to one permitted Line, select it automatically.
  // Do not guess a Line when invoices cover several different lines.
  if(!$('cLine').value){
   const lines=[...new Set(colInvoices.map(x=>String(x.line_id||'')).filter(Boolean))];
   if(lines.length===1&&(masters.lines||[]).some(x=>String(x.id)===lines[0]))$('cLine').value=lines[0];
  }
  // A single customer needs no extra checkbox click; entering a payment still controls saving.
  if(colRows.length===1)colRows[0].selected=true;
  collectionLoaded=true;batchKey=makeKey();$('cSuccess').hidden=true;renderCollection();
 }catch(e){if(seq!==collectionLoadSeq)return;alertError(e);}
}
function rowEvent(ev){const tr=ev.target.closest('tr[data-kind]');if(!tr)return;const arr=tr.dataset.kind==='dispatch'?colRows:otherRows;const r=arr[Number(tr.dataset.index)];if(!r)return;const cl=ev.target.classList;
 if(cl.contains('rowSelected'))r.selected=ev.target.checked;
 else if(cl.contains('amountValue')){const key=ev.target.dataset.mode;r.amounts[key]=ev.target.value;const ref=tr.querySelector('.receipt-reference[data-mode="'+key+'"]');if(ref)ref.hidden=!(Number(ev.target.value)>0);tr.querySelector('.rowTotal').textContent=money(rowMoney(r));}
 else if(cl.contains('receipt-reference'))r.references[ev.target.dataset.mode]=ev.target.value;
 else if(cl.contains('otherCustomer')){
  const value=ev.target.value;
  const customer=(payOptions.customers||[]).find(x=>x.ref===value);
  if(customer&&[...colRows,...otherRows].some(x=>x!==r&&x.customer_key===customer.customer_key)){
    notify('This customer already appears in the collection table.','error');
    ev.target.value='';return;
  }
  r.customer_ref=value;r.customer_key=customer?.customer_key||'';r.name=customer?.customer_name||'';
  // Payment uses this customer's own saved line_id in the backend.
  // For an All Lines filter, choose that Line automatically when doing so
  // will not hide another dispatched customer's Line or discard entered amounts.
  if(customer&&$('cLine').value===''&&customer.line_id){
   const assigned=String(customer.line_id);
   const permitted=(masters.lines||[]).some(x=>String(x.id)===assigned);
   const mixedDispatch=colInvoices.some(x=>String(x.line_id)!==assigned);
   const existingAmounts=[...colRows,...otherRows].some(x=>x!==r&&rowMoney(x)>0);
   if(permitted&&!mixedDispatch&&!existingAmounts)$('cLine').value=assigned;
  }
  renderCollection();return;
 }
 else if(cl.contains('payAgainst')){r.for=Number(ev.target.value);renderCollection();return;}
 refreshCollectionTotals();
}
async function saveCollection(){if(posted||busy)return;const selected=[...colRows,...otherRows].filter(x=>x.selected);if(!selected.length)return notify('Select a customer.','error');
 const seen=new Set(),rows=[];for(const r of selected){if(!r.customer_ref||!r.customer_key)return notify('Choose a customer for each selected row.','error');if(seen.has(r.customer_key))return notify('Customer selected more than once.','error');seen.add(r.customer_key);
  if(!validAmounts(r)||rowMoney(r)<=0)return notify('Enter valid Cash, UPI or Bank amounts (up to 2 decimals).','error');
  const payments=[];for(const [key,mode] of [['cash',1],['upi',2],['bank',3]]){
   const amount=Number(r.amounts[key])||0;if(amount<=0)continue;
   const account_ref=accountFor(mode);if(!account_ref)return notify('Choose the '+key.toUpperCase()+' receipt account under Receipt Accounts.','error');
   const reference_no=key==='cash'?'':String(r.references[key]||'').trim();if(key!=='cash'&&!reference_no)return notify('Enter the '+key.toUpperCase()+' reference for '+(r.name||'selected customer')+'.','error');
   payments.push({payment_mode:mode,account_ref,amount:amount.toFixed(2),reference_no});
  }
  // Overall payments are allocated oldest-first; any excess becomes advance.
  if(r.for===1&&rowMoney(r)>rowDue(r)+.005)return notify('Opening Balance collection exceeds the outstanding amount.','error');
  rows.push({customer_ref:r.customer_ref,payment_for:r.for,payments});
 }
 const sum=rows.reduce((s,r)=>s+r.payments.reduce((p,x)=>p+Number(x.amount),0),0);
 if(!confirm('Save '+rows.length+' customer receipt(s) totaling '+money(sum)+'?'))return;
 busy=true;refreshCollectionTotals();clearAlert();try{const d=(await App.api('api/customer-payments.php',{method:'POST',body:{action:'dispatch_bulk_collection',batch_key:batchKey,payment_date:$('cDate').value,rows}})).data||{};
 posted=true;notify('Collection saved.');batchKey=makeKey();posted=false;await Promise.all([loadCollection(),loadHistory()]);$('cSuccess').hidden=false;$('cSuccess').textContent='Collection saved · '+d.count+' receipts · '+money(d.total);
 }catch(e){alertError(e);}finally{busy=false;refreshCollectionTotals();}
}
async function mastersLoad(){const [sales,payment]=await Promise.all([App.api('api/sales.php?action=dispatch_masters'),App.api('api/customer-payments.php?options=1')]);masters=sales.data||masters;payOptions=payment.data?.options||payOptions;populateAccounts();
 for(const id of ['pLine','cLine','dLine'])fill(id,masters.lines||[],'All lines',x=>x.id,x=>x.line_name);
 // A branch user with just one permitted Line need not select it manually.
 if(!$('cLine').value&&(masters.lines||[]).length===1)$('cLine').value=String(masters.lines[0].id);
 for(const id of ['pCustomer'])fill(id,masters.customers||[],'All customers',x=>x.ref,x=>x.customer_name+' · '+(x.customer_code||''));
}
function collectionHasDraft(){return [...colRows,...otherRows].some(r=>rowMoney(r)>0||Object.values(r.references||{}).some(Boolean))||otherRows.length>0;}
const tabMap={tabDispatch:'dispatchPanel',tabDelivery:'deliveryPanel',tabCollection:'collectionPanel'};
function switchTab(id){
 for(const [key,panel] of Object.entries(tabMap)){
  const active=key===id;$(panel).hidden=!active;const btn=$(key);btn.classList.toggle('btn-primary',active);btn.classList.toggle('btn-outline-secondary',!active);btn.setAttribute('aria-selected',String(active));btn.tabIndex=active?0:-1;
 }
 clearAlert();if(id==='tabDelivery')loadOperational();if(id==='tabCollection'&&!collectionHasDraft())loadCollection();
}
const tabIds=Object.keys(tabMap);
for(const id of tabIds){$(id).addEventListener('click',()=>switchTab(id));$(id).addEventListener('keydown',event=>{
 if(!['ArrowLeft','ArrowRight','Home','End'].includes(event.key))return;event.preventDefault();const i=tabIds.indexOf(id);const next=event.key==='Home'?tabIds[0]:event.key==='End'?tabIds[tabIds.length-1]:tabIds[(i+(event.key==='ArrowLeft'?-1:1)+tabIds.length)%tabIds.length];switchTab(next);$(next).focus();
 });}
function renderOperational(){
 $('dCount').textContent=String(deliveryRows.length)+(dLimited?' (limited)':'');
 $('deliveryBody').innerHTML=deliveryRows.map(r=>'<tr><td><strong>'+esc(r.document_no)+'</strong></td><td>'+esc(r.customer_name)+'</td><td>'+esc(r.line_name||'—')+'</td><td>'+esc(attemptDate(r))+'</td><td>'+esc(r.attempt_no)+'</td><td class="text-end">'+money(r.grand_total)+'</td><td>'+outcomeText(r)+(r.failure_reason?'<div class="small">'+esc(r.failure_reason)+'</div>':'')+'</td><td>'+rowActions(r,dLoaded&&dCanWrite&&!busy,dCanReverse)+'</td></tr>').join('')||'<tr><td colspan="8" class="text-center">'+(dLoaded?'No matching deliveries.':'Loading / unavailable')+'</td></tr>';
 $('dPrint').disabled=busy||!dLoaded||!dCanPrint||dLimited||!deliveryRows.length;
}
async function loadOperational(){
 const seq=++dSeq;dLoaded=false;deliveryRows=[];renderOperational();
 const params=new URLSearchParams({action:'dispatch_invoices',delivery_filter:$('dStatus').value,line_id:$('dLine').value,include_cancelled:'1',from:$('dFrom').value,to:$('dTo').value});
 try{const d=(await App.api('api/sales.php?'+params)).data||{};if(seq!==dSeq)return;
  deliveryRows=d.rows||[];dLimited=!!d.limited||Number(d.total)>deliveryRows.length;dLoaded=true;dCanPrint=!!d.can_print;dCanWrite=!!d.can_update_delivery;dCanReverse=!!d.can_reverse_delivery;
  if(d.limited)notify('More than 500 invoices. Narrow the filters.','error');renderOperational();
 }catch(e){if(seq===dSeq)alertError(e);}
}
async function refreshOperational(){await Promise.all([loadPending(),loadReady(),loadHistory(),loadOperational()]);}
for(const id of ['dLine','dStatus','dFrom','dTo'])$(id).addEventListener('change',()=>loadOperational());$('dRefresh').addEventListener('click',()=>loadOperational());
function printTable(title,headers,rows,meta=''){
 const w=window.open('about:blank','_blank');if(!w)return notify('Allow popups to print.','error');
 w.document.write('<!doctype html><html><head><meta charset="utf-8"><title>'+esc(title)+'</title><style>@page{size:A4 landscape;margin:12mm}body{font:12px Arial;color:#111}h1{font-size:20px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #aaa;padding:7px;vertical-align:top;overflow-wrap:anywhere}thead{display:table-header-group}tr{break-inside:avoid}@media print{button{display:none}}</style></head><body><h1>'+esc(title)+'</h1><p>'+esc(meta)+'</p><table><thead><tr>'+headers.map(h=>'<th>'+esc(h)+'</th>').join('')+'</tr></thead><tbody>'+rows.map(r=>'<tr>'+r.map(v=>'<td>'+esc(v??'—')+'</td>').join('')+'</tr>').join('')+'</tbody></table></body></html>');w.document.close();w.focus();w.print();
}
function printOperational(){const rows=deliveryRows;if(busy||!dLoaded||!dCanPrint||dLimited||!rows.length)return;
 printTable('Delivery Confirmation List',['No.','Invoice','Customer','Line','Dispatch Date','Attempt','Status','Reason','Next Dispatch','Amount'],rows.map((r,i)=>[i+1,r.document_no,r.customer_name,r.line_name,attemptDate(r),r.attempt_no,deliveryLabel(r),r.failure_reason||'—',r.next_dispatch_date||'—',money(r.grand_total)]),'Printed '+today()+' · '+rows.length+' invoice records (includes cancelled history) · Listed value '+money(rows.reduce((a,r)=>a+Number(r.grand_total),0)));
}
$('cPrintList').addEventListener('click',()=>{if(busy||!collectionLoaded||!collectionCanPrint)return;const rows=[...colRows,...otherRows].filter(r=>r.customer_ref);if(!rows.length)return;printTable('Evening Collection List',['No.','Customer','Overall Due','Cash (entered)','UPI (entered)','Bank (entered)','Entered Total'],rows.map((r,i)=>[i+1,r.name,money(rowDue(r)),money(Number(r.amounts.cash)||0),money(Number(r.amounts.upi)||0),money(Number(r.amounts.bank)||0),money(rowMoney(r))]),'Collection date '+$('cDate').value+' · Entered amounts are not posted receipts');});
$('dPrint').addEventListener('click',printOperational);
async function showAttempts(ref){
 if(busy)return;const row=findDeliveryRow(ref);if(!row)return;const seq=++attemptSeq;attemptData=null;$('attemptTitle').textContent=row.document_no;$('attemptDetails').textContent='Loading...';$('attemptPrint').disabled=true;
 if(!openDispatchModal('attemptModal',{size:'lg',onClose:()=>{attemptSeq++;attemptData=null;}}))return;
 try{const d=(await App.api('api/sales.php?'+new URLSearchParams({action:'dispatch_attempt_history',ref}))).data||{};if(seq!==attemptSeq)return;attemptData=d;$('attemptTitle').textContent=d.document_no;$('attemptDetails').innerHTML=(d.rows||[]).map(r=>'<div class="card mb-2"><div class="card-body"><strong>'+esc(r.document_no||d.document_no)+' · Attempt '+esc(r.attempt_no)+' · '+esc(['Pending Confirmation','Delivered','Not Delivered'][Number(r.delivery_status)]||'Unknown')+'</strong><div>Dispatched: '+esc(r.dispatched_at||'Unknown (legacy)')+'</div><div>Completed: '+esc(r.completed_at||'—')+'</div>'+(r.failure_reason?'<div>Reason: '+esc(r.failure_reason)+'</div>':'')+(r.remarks?'<div>Remarks: '+esc(r.remarks)+'</div>':'')+(r.next_dispatch_date?'<div>Next Dispatch: '+esc(r.next_dispatch_date)+'</div>':'')+'</div></div>').join('');$('attemptPrint').disabled=!d.can_print||!d.rows?.length;}catch(e){if(seq===attemptSeq)$('attemptDetails').textContent=e?.message||String(e);}
}
$('attemptPrint').addEventListener('click',()=>{if(!attemptData?.can_print)return;printTable('Dispatch History – '+attemptData.document_no,['Invoice','Attempt','Dispatched','Outcome','Completed','Reason','Remarks','Next Dispatch'],attemptData.rows.map(r=>[r.document_no||attemptData.document_no,r.attempt_no,r.dispatched_at||'Unknown (legacy)',['Pending Confirmation','Delivered','Not Delivered'][Number(r.delivery_status)],r.completed_at,r.failure_reason,r.remarks,r.next_dispatch_date]));});
function operationalClick(e){const delivery=e.target.closest('.hDelivery');if(delivery){updateDelivery(delivery.dataset.ref,Number(delivery.dataset.status));return true;}const attempts=e.target.closest('.hAttempts');if(attempts){showAttempts(attempts.dataset.ref);return true;}return false;}
$('deliveryBody').addEventListener('click',operationalClick);
$('pLine').addEventListener('change',()=>{rebuildPendingCustomers();loadPending();loadReady();loadHistory();});
for(const id of ['pCustomer','pFrom','pTo'])$(id).addEventListener('change',()=>{loadPending();loadReady();loadHistory();});
$('pendingBody').addEventListener('change',e=>{
 const el=e.target.closest('.pCheck,.rCheck,.hCheck');if(!el)return;
 if(el.classList.contains('pCheck')){
  const bill=pending.find(x=>x.ref===el.dataset.ref);if(!bill||!billEligible(bill)){el.checked=false;return;}
  if(el.checked){
   const first=pending.find(x=>pPicked.has(x.ref));
   if(first&&!pickCompatible(first,bill)){notify('Choose Sales Bills for the same customer, line, GST mode and salesperson.','error');el.checked=false;return;}
   rPicked.clear();hPicked.clear();pPicked.add(bill.ref);
  }else pPicked.delete(bill.ref);
 }else if(el.classList.contains('rCheck')){
  const inv=ready.find(x=>x.ref===el.dataset.ref);if(!inv)return;
  if(el.checked){
   const first=ready.find(x=>rPicked.has(x.ref));
   if(first&&String(first.line_id)!==String(inv.line_id)){notify('Dispatch invoices for the same Line together.','error');el.checked=false;return;}
   pPicked.clear();hPicked.clear();rPicked.add(inv.ref);
  }else rPicked.delete(inv.ref);
 }else{
  const inv=history.find(x=>x.ref===el.dataset.ref);if(!inv)return;
  if(el.checked){pPicked.clear();rPicked.clear();hPicked.add(inv.ref);}else hPicked.delete(inv.ref);
 }
 pRender();
});
const stockQty=n=>Number(n||0).toLocaleString('en-IN',{maximumFractionDigits:3});
async function fetchStock(refs){return (await App.api('api/sales.php',{method:'POST',body:{action:'dispatch_stock_preview',orders:refs}})).data||{};}
function stockDetailHtml(d,showBatch=true){const rows=d.rows||[];if(!rows.length)return '<p>No saved product items found.</p>';return '<div class="mb-2">Invoice date: <strong>'+esc(d.date)+'</strong> · <strong class="'+(d.status==='available'?'text-success':'text-danger')+'">'+(d.status==='available'?'Available':esc(d.shortage_count)+' item line(s) need attention')+'</strong></div>'+rows.map(r=>'<div class="card mb-2"><div class="card-body p-2"><div class="d-flex justify-content-between gap-2 flex-wrap"><strong>'+esc(r.product_name)+(r.free?' (Free item)':'')+'</strong><span class="small">'+esc(r.bill_no||'')+' · '+esc(r.product_code)+'</span></div><div class="row row-cols-3 g-2 my-1"><div class="col"><small>Required</small><div>'+stockQty(r.required)+' '+esc(r.unit)+'</div></div><div class="col"><small>Available</small><div>'+stockQty(r.available)+' '+esc(r.unit)+'</div></div><div class="col"><small>Shortage</small><div class="'+(r.reason?'text-danger':'text-success')+' fw-semibold">'+stockQty(r.shortage)+' '+esc(r.unit)+'</div></div></div>'+(r.reason?'<div class="text-danger small">'+esc(r.reason)+'</div>':'')+(showBatch&&r.batches?.length?'<div class="table-scroll mt-2"><table class="data-table"><thead><tr><th>Batch</th><th>Expiry</th><th>Current</th><th>On invoice date</th><th>Usable before line</th></tr></thead><tbody>'+r.batches.map(b=>'<tr><td>'+esc(b.name)+(b.reason?'<div class="small text-danger">'+esc(b.reason)+'</div>':'')+'</td><td>'+esc(b.expiry||'—')+'</td><td>'+stockQty(b.current)+'</td><td>'+stockQty(b.as_of)+'</td><td>'+stockQty(b.remaining_before_line)+'</td></tr>').join('')+'</tbody></table></div>':'')+'</div></div>').join('')+'<p class="small text-body-secondary mb-0">Availability is an estimate. Selected orders share stock; final posting checks stock again.</p>';}
async function showStock(refs,preview=null){const seq=++stockModalSeq;const bills=pending.filter(r=>refs.includes(r.ref));$('stockTitle').textContent=bills.map(r=>r.document_no).join(', ')||'Selected Sales Bills';$('stockDetails').textContent='Checking available stock...';const editLink=$('stockEdit');const editRef=canEditBills&&refs.length===1&&bills.length===1?bills[0].ref:'';editLink.hidden=!editRef;if(editRef)editLink.setAttribute('href',billEditUrl(editRef));else editLink.removeAttribute('href');if(!openDispatchModal('stockModal',{size:'lg',onClose:()=>{stockModalSeq++;}}))return;try{const [d,display]=await Promise.all([preview||fetchStock(refs),App.api('api/settings.php?section=display')]);if(seq!==stockModalSeq)return;$('stockDetails').innerHTML=stockDetailHtml(d,display.data?.show_batch_column!=='off');}catch(e){if(seq===stockModalSeq)$('stockDetails').textContent=e?.message||String(e);}}
// Match sales-list.php's native edit link. No modal close or stale-row lookup is
// required to navigate. The Sales Billing editor/API still enforces edit rights.
function billEditUrl(ref){return 'sales.php?ref='+encodeURIComponent(String(ref));}
function protectEditDuringWrite(e){
 if(busy){e.preventDefault();notify('A transaction is being saved. Try Edit again after it finishes.','error');}
}
$('stockEdit').addEventListener('click',protectEditDuringWrite);
$('pendingBody').addEventListener('click',e=>{const edit=e.target.closest('a.pEdit');if(edit){protectEditDuringWrite(e);return;}const stock=e.target.closest('.pStock');if(stock){showStock([stock.dataset.ref]);return;}if(operationalClick(e))return;const el=e.target.closest('.hSingle');if(el)printSingle(el.dataset.ref);});
$('pAll').addEventListener('change',e=>{
 const stage=hPicked.size?'history':rPicked.size?'ready':pPicked.size?'pending':pending.length?'pending':ready.length?'ready':'history';
 pPicked.clear();rPicked.clear();hPicked.clear();
 if(e.target.checked){
  if(stage==='pending'&&pending.length){const eligible=pending.filter(billEligible);const first=eligible[0];if(first)eligible.filter(x=>pickCompatible(first,x)).slice(0,100).forEach(x=>pPicked.add(x.ref));}
  else if(stage==='ready'&&ready.length){const first=ready[0];ready.filter(x=>String(x.line_id)===String(first.line_id)).forEach(x=>rPicked.add(x.ref));}
  else if(stage==='history')history.forEach(x=>hPicked.add(x.ref));
 }
 pRender();
});
$('pGenerate').addEventListener('click',generate);
$('rDispatch').addEventListener('click',dispatchSelected);
$('hPrintSelected').addEventListener('click',()=>printMerged(history.filter(x=>hPicked.has(x.ref))));
$('hPrintAll').addEventListener('click',()=>printMerged(history));
$('pPrintList').addEventListener('click',printDispatchList);
for(const id of ['cLine','cDate','cPeriod'])$(id).addEventListener('focus',()=>{$(id).dataset.previous=$(id).value;});
for(const id of ['cLine','cDate','cPeriod'])$(id).addEventListener('change',()=>{if(collectionHasDraft()&&!confirm('Reload collection and discard current entered amounts?')){$(id).value=$(id).dataset.previous??$(id).value;return;}$(id).dataset.previous=$(id).value;loadCollection();});
$('cAddCustomer').addEventListener('click',()=>{
 if(otherRows.some(r=>!r.customer_ref)){notify('Select a customer in the existing empty row first.','error');return;}
 const used=new Set([...colRows,...otherRows].map(x=>x.customer_key));
 const line=$('cLine').value;
 const eligible=(payOptions.customers||[]).filter(x=>(!line||String(x.line_id)===line)&&!used.has(x.customer_key)&&(masters.lines||[]).some(l=>String(l.id)===String(x.line_id)));
 const customer=eligible.length===1?eligible[0]:null;
 otherRows.push({customer_ref:customer?.ref||'',customer_key:customer?.customer_key||'',name:customer?.customer_name||'',for:2,amounts:freshAmounts(),references:freshReferences(),selected:true});
 if(customer&&!$('cLine').value)$('cLine').value=String(customer.line_id);
 renderCollection();
});
$('cAll').addEventListener('change',e=>{for(const r of [...colRows,...otherRows])r.selected=e.target.checked;renderCollection();});
$('collectionBody').addEventListener('input',rowEvent);$('collectionBody').addEventListener('change',rowEvent);
$('cSave').addEventListener('click',saveCollection);
for(const id of ['pFrom','pTo','cDate'])$(id).value=today();$('cPeriod').value=month();batchKey=makeKey();
mastersLoad().then(()=>Promise.all([loadPending(),loadReady(),loadHistory()])).catch(alertError);
})();

</script>
        </section>
        <?php require __DIR__ . '/include/footer.php'; ?>
    </main>
</div>
<script>if (window.lucide && window.lucide.createIcons) window.lucide.createIcons();</script>
</body>
</html>
