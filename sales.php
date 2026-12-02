<?php
/**
 * Distributor ERP - Standalone Sales Billing UI.
 * Uses existing project theme, token authentication, GlobalSelect, and Sales API.
 * PHP and inline JS are in this single page; styles stay in sales-billing.css.
 */
declare(strict_types=1);
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Sales Billing';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="theme-color" content="<?= web_h(app_theme_color()) ?>">
    <title><?= web_h($pageTitle) ?> · <?= web_h(app_name()) ?></title>
    <link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?>
    <script src="assets/js/runtime.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.all.min.js" defer></script>
    <link rel="stylesheet" href="assets/css/style.css">
    <?php // Version the page stylesheet to avoid stale cached modal styles. ?>
    <link rel="stylesheet" href="assets/css/sales-billing.css?v=<?= (int) (is_file(__DIR__ . '/assets/css/sales-billing.css') ? filemtime(__DIR__ . '/assets/css/sales-billing.css') : time()) ?>">

    <style>
        /* Sales customer quick-create: same theme, no new global CSS dependency. */
        /* Keep the existing 3-second toasts visible above modal dialogs. */
        body.sales-billing-standalone #global-toaster{z-index:2147483010}
        .sales-customer-modal[hidden]{display:none!important}
        .sales-customer-modal{position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.64);padding:12px;display:flex;align-items:center;justify-content:center}
        .sales-customer-window>form{display:flex;flex-direction:column;min-height:0;flex:1}
        .sales-customer-window{width:min(940px,100%);max-height:calc(100dvh - 24px);background:var(--ui-surface,#fff);color:var(--ui-text,#172334);border-radius:12px;box-shadow:0 24px 65px rgba(12,24,45,.26);display:flex;flex-direction:column;overflow:hidden;border:1px solid var(--ui-border,#d8e1eb)}
        .sales-customer-modal-head,.sales-customer-modal-foot{display:flex;align-items:center;justify-content:space-between;gap:12px;padding:14px 18px;border-bottom:1px solid var(--ui-border,#d8e1eb)}
        .sales-customer-modal-head h2{margin:0;font-size:19px;font-weight:700}
        .sales-customer-modal-head p{margin:3px 0 0;font-size:12px;color:var(--ui-muted,#66758a)}
        .sales-customer-modal-foot{border-bottom:0;border-top:1px solid var(--ui-border,#d8e1eb);justify-content:flex-end}
        .sales-customer-modal-body{padding:16px 18px;overflow:auto;overscroll-behavior:contain;min-height:0}
        .sales-customer-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px 14px}
        .sales-customer-group{display:flex;flex-direction:column;gap:5px;min-width:0}
        .sales-customer-group.wide{grid-column:span 2}
        .sales-customer-group.full{grid-column:1/-1}
        .sales-customer-group label{font-weight:600;font-size:12px;color:var(--ui-text,#172334)}
        .sales-customer-group input,.sales-customer-group select,.sales-customer-group textarea{width:100%;min-width:0;min-height:38px;padding:8px 10px;border:1px solid var(--ui-border,#d8e1eb);border-radius:7px;background:var(--ui-surface,#fff);color:var(--ui-text,#172334);font:inherit;font-size:13px;box-sizing:border-box}
        .sales-customer-group textarea{min-height:62px;resize:vertical}
        .sales-customer-group input:focus,.sales-customer-group select:focus,.sales-customer-group textarea:focus{border-color:var(--ui-primary,#2563eb);outline:2px solid rgba(37,99,235,.12)}
        .sales-customer-group input.is-invalid,.sales-customer-group select.is-invalid{border-color:#dc2626}
        .sales-customer-section{grid-column:1/-1;font-size:13px;font-weight:700;border-bottom:1px solid var(--ui-border,#d8e1eb);padding:4px 0 7px;margin-top:3px}
        .sales-customer-required{color:#dc2626}
        .sales-customer-modal .global-select{width:100%}
        .sales-customer-modal .global-select-control{min-height:38px}
        .sales-customer-modal .global-select-input{font-size:13px}
        .sales-customer-modal-foot button,.sales-customer-modal-close{cursor:pointer}
        .sales-customer-modal-foot button{min-width:120px}
        .sales-credit-days-notice{grid-column:1/-1;padding:10px 12px;margin:4px 0 0;border-radius:7px;border:1px solid #fecaca;background:#fff4f3;color:#991b1b;font-size:13px;line-height:1.5}
        .sales-credit-days-notice.is-checking{border-color:#cbd5e1;background:#f8fafc;color:#475569}
         .sales-credit-days-notice button{margin-left:12px;padding:5px 10px;cursor:pointer;border:1px solid currentColor;border-radius:6px;background:transparent;color:inherit;font:inherit;font-weight:700}
        .sales-credit-days-notice button:disabled{opacity:.6;cursor:not-allowed}
        /* Existing cart product can be replaced by searching in the same row. */
        #itemRows tr.sales-row-edit-active > td{background:rgba(37,99,235,.045)}
        #itemRows tr.sales-row-edit-active > td:first-child{box-shadow:inset 3px 0 0 var(--ui-primary,#2563eb)}
        .sales-inline-product-edit{display:block;max-width:100%;padding:0;border:0;background:transparent;color:inherit;text-align:left;font:inherit;font-weight:700;cursor:pointer}
        .sales-inline-product-edit:hover,.sales-inline-product-edit:focus-visible{color:var(--ui-primary,#2563eb);text-decoration:underline;outline-offset:3px}
        /* Inline product replacement stays inside the existing Sales cart cell. */
        .sales-product-replacement{display:flex;align-items:center;gap:5px;min-width:0}
        .sales-product-replacement .global-select{min-width:0;flex:1;width:100%}
        .sales-product-replacement .global-select-control{min-height:34px}
        .sales-product-replacement .global-select-input{font-size:12px}
        .sales-product-replacement-cancel{flex:0 0 auto;border:1px solid var(--ui-border,#d8e1eb);background:var(--ui-surface,#fff);color:var(--ui-text,#172334);border-radius:5px;min-width:28px;min-height:32px;cursor:pointer}
        .sales-product-replacement-cancel:hover{color:#b91c1c;border-color:#b91c1c}
        /* GST column visibility is visual only. Hidden inputs remain mounted so their
           inclusive/exclusive selection and every calculation stay exactly the same. */
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden col.sales-col-gst,
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden thead th:nth-child(7),
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden tbody td:nth-child(7){display:none!important}
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden{min-width:1000px}
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden .sales-col-product{width:25%}
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden .sales-col-batch{width:10%}
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden .sales-col-qty{width:21%}
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden .sales-col-rate{width:12%}
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden .sales-col-discount{width:14%}
        body.sales-billing-standalone #itemsTable.sales-gst-column-hidden .sales-col-amount{width:11%}
        /* Read-only margin column; retain existing GST column index and print privacy. */
        #itemsTable .sales-margin-cell{font-variant-numeric:tabular-nums;white-space:nowrap;text-align:right;font-weight:650}
        #itemsTable .sales-margin-cell[data-margin-state="profit"]{color:var(--success,#15803d)}
        #itemsTable .sales-margin-cell[data-margin-state="loss"]{color:var(--danger,#b91c1c)}
        #itemsTable .sales-margin-cell[data-margin-state="zero"]{color:var(--ui-muted,#64748b)}
        #itemsTable:not(.sales-margin-visible) .sales-margin-column{display:none!important}
        @media screen{
            body.sales-billing-standalone #itemsTable.sales-margin-visible{min-width:1300px}
            body.sales-billing-standalone #itemsTable.sales-margin-visible .sales-col-margin{width:7%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible .sales-col-product{width:15%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible .sales-col-qty{width:16%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible .sales-col-discount{width:11%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible .sales-col-gst{width:16%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible.sales-gst-column-hidden{min-width:1100px}
            body.sales-billing-standalone #itemsTable.sales-margin-visible.sales-gst-column-hidden .sales-col-product{width:21%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible.sales-gst-column-hidden .sales-col-qty{width:19%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible.sales-gst-column-hidden .sales-col-rate{width:11%}
            body.sales-billing-standalone #itemsTable.sales-margin-visible.sales-gst-column-hidden .sales-col-discount{width:14%}
        }
        @media print{#itemsTable .sales-margin-column{display:none!important}}
        /* Stock / scheme / purchase information below each product name. */
        .sales-product-insights{font-size:9px;line-height:1.45;color:var(--ui-muted,#64748b);margin-top:4px;display:flex;flex-wrap:wrap;gap:2px 8px;min-width:0}
        .sales-product-insights span{display:inline-block;max-width:100%;overflow-wrap:anywhere}
        .sales-product-insights .insight-stock{color:var(--ui-primary,#2563eb);font-weight:650}
        .sales-product-insights .insight-stock.is-empty{color:#b91c1c}
        .sales-product-insights .insight-promo{color:#15803d;font-weight:650}
        .sales-product-insights .insight-mrp{color:#a16207;font-weight:700}
        .sales-product-insights .insight-hint{font-weight:400;color:var(--ui-muted,#64748b)}
        @media print{.sales-product-insights{display:none!important}}
        .sales-customer-modal-close{border:0;background:transparent;font-size:26px;line-height:1;color:var(--ui-muted,#64748b)}
        @media(max-width:720px){.sales-customer-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.sales-customer-group.wide{grid-column:1/-1}}
        @media(max-width:480px){.sales-customer-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}.sales-customer-group.wide{grid-column:1/-1}.sales-customer-modal-body{padding:12px}.sales-customer-modal-head,.sales-customer-modal-foot{padding:11px 12px}.sales-customer-modal-foot button{min-width:0;flex:1}}
        /* Responsive billing workspace: desktop keeps every permitted input visible.
           Mobile uses a single document scroll and optional row controls. */
        .sales-row-options,.sales-optional-toggle,.sales-detail-label{display:none}
        @media screen {
          body.sales-billing-standalone .sales-header-panel,
          body.sales-billing-standalone .sales-table-panel,
          body.sales-billing-standalone .sales-panel{border:0;box-shadow:none}
          body.sales-billing-standalone .sales-topbar,
          body.sales-billing-standalone .sales-actions:not([hidden]){box-shadow:none;border-width:1px}
          body.sales-billing-standalone .sales-header-grid{gap:8px 12px;align-items:start}
          body.sales-billing-standalone .sales-field{min-width:0;gap:4px}
          body.sales-billing-standalone .sales-header-panel{padding:10px 12px;margin-bottom:8px}
          #customerInfo:empty,#salesPromotionStatus:empty{display:none}
          #customerInfo{min-height:0;font-size:11px;line-height:1.35;overflow-wrap:anywhere}
          #productStatus{display:none}
          .sales-optional-content{min-width:0;width:100%}
          .sales-optional-content label{display:block;margin-bottom:4px}
          .sales-row-options,.sales-optional-toggle{align-items:center;justify-content:center;gap:5px;border:0;background:transparent;color:var(--primary);border-radius:6px;cursor:pointer;min-height:32px;min-width:32px;font:inherit;font-size:11px;font-weight:650;padding:5px}
          .sales-row-options svg,.sales-optional-toggle svg{width:17px;height:17px;flex:none}
          .sales-row-options[aria-expanded=true],.sales-optional-toggle[aria-expanded=true],.sales-row-options:hover,.sales-optional-toggle:hover{background:var(--ui-brand-soft)}
          .sales-row-options:focus-visible,.sales-optional-toggle:focus-visible{outline:2px solid var(--primary)}
          body.sales-billing-standalone #itemsTable th,body.sales-billing-standalone #itemsTable td{border:0;border-bottom:1px solid var(--ui-border);box-shadow:none;min-width:0}
          body.sales-billing-standalone #itemsTable #itemRows tr>td{height:auto;min-height:0;padding:5px 6px;vertical-align:middle}
          #itemsTable .sales-product-title{font-size:13px;line-height:1.35;white-space:normal;overflow-wrap:anywhere;text-overflow:clip}
          #itemsTable .sales-product-meta{display:none;white-space:normal;overflow-wrap:anywhere;font-size:10px}
          #itemsTable .sales-product-insights{margin-top:2px;font-size:10px}
          #itemsTable tr:not(.sales-row-expanded) .sales-product-insights span:not(.insight-stock){display:none}
          #itemsTable tr.sales-row-expanded .sales-product-meta{display:block}
          #itemsTable tr:not(.sales-row-expanded) [data-qty-hint]{display:none!important}
          body.sales-billing-standalone #itemsTable #itemRows .sales-table-input,
          body.sales-billing-standalone #itemsTable #itemRows .sales-input-group,
          body.sales-billing-standalone #itemsTable #itemRows .sales-gst-group,
          body.sales-billing-standalone #itemsTable #itemRows .global-select-input{border-color:transparent!important;background:var(--ui-surface-2);border-radius:5px;box-shadow:none!important}
          body.sales-billing-standalone #itemsTable #itemRows .sales-table-input:focus,
          body.sales-billing-standalone #itemsTable #itemRows .sales-input-group:focus-within,
          body.sales-billing-standalone #itemsTable #itemRows .global-select-input:focus{outline:1px solid var(--primary);outline-offset:-1px}
          #itemsTable .sales-remove-row{border:0;background:transparent;min-width:28px;min-height:32px;font-size:17px}
          #itemsTable .sales-row-options{display:inline-flex}
          body.sales-billing-standalone .sales-coupon-panel{margin:0;padding:5px 10px;display:flex;flex-wrap:wrap;align-items:center;gap:6px 10px}
          .sales-coupon-panel .sales-optional-content{display:flex;align-items:center;gap:8px;width:auto;max-width:100%}
          .sales-coupon-panel .sales-optional-content label{margin:0;white-space:nowrap;font-size:12px;font-weight:650}
          .sales-coupon-panel #salesPromotionStatus{font-size:11px;color:var(--ui-muted);flex:1 1 180px;overflow-wrap:anywhere}
          .sales-muted-mini{display:none}
          body.sales-billing-standalone .sales-credit-note{line-height:1.4;overflow-wrap:anywhere}
          body.sales-billing-standalone .sales-address-input{min-height:36px;height:36px;padding:7px 9px}
        }
        @media screen and (min-width: 901px){
          body.sales-billing-standalone .sales-header-grid{grid-template-columns:minmax(0,1.6fr) repeat(3,minmax(0,1fr)) minmax(0,.85fr) minmax(0,1.5fr)}
          body.sales-billing-standalone .sales-address-field{grid-column:auto}
          body.sales-billing-standalone .sales-table-scroll{overflow-x:auto;overflow-y:visible}
          body.sales-billing-standalone #itemsTable,
          body.sales-billing-standalone #itemsTable.sales-margin-visible,
          body.sales-billing-standalone #itemsTable.sales-gst-column-hidden,
          body.sales-billing-standalone #itemsTable.sales-margin-visible.sales-gst-column-hidden{display:table;width:100%;min-width:970px;table-layout:fixed}
          body.sales-billing-standalone #itemsTable col.sales-col-index{width:3%}
          body.sales-billing-standalone #itemsTable col.sales-col-product{width:20%}
          body.sales-billing-standalone #itemsTable col.sales-col-batch{width:11%}
          body.sales-billing-standalone #itemsTable col.sales-col-qty{width:15%}
          body.sales-billing-standalone #itemsTable col.sales-col-rate{width:10%}
          body.sales-billing-standalone #itemsTable col.sales-col-discount{width:10%}
          body.sales-billing-standalone #itemsTable col.sales-col-gst{width:15%}
          body.sales-billing-standalone #itemsTable col.sales-col-amount{width:9%}
          body.sales-billing-standalone #itemsTable col.sales-col-margin{width:6%}
          body.sales-billing-standalone #itemsTable col.sales-col-action{width:7%}
          body.sales-billing-standalone #itemsTable.sales-margin-visible col.sales-col-product{width:14%}
          body.sales-billing-standalone #itemsTable th{padding:7px 5px;font-size:12px;white-space:normal;line-height:1.3}
          body.sales-billing-standalone #itemsTable .sales-qty-hint{display:none}
          body.sales-billing-standalone #itemsTable .sales-row-action{white-space:nowrap;text-align:center}
          #itemsTable .sales-row-options{vertical-align:middle;min-width:26px;padding:3px}
          #itemsTable .sales-remove-row{vertical-align:middle}
          body.sales-billing-standalone #itemsTable .sales-quick-add-row td:not(:nth-child(2)){color:var(--ui-muted);font-size:11px}
          body.sales-billing-standalone .sales-address-field .sales-optional-content label{margin:0 0 3px}
          body.sales-billing-standalone #itemsTable .sales-quick-add-row .sales-placeholder{visibility:hidden}
          body.sales-billing-standalone .sales-bottom-grid{grid-template-columns:minmax(0,1.2fr) minmax(0,1fr)}
        }
        @media screen and (max-width:900px){
          /* Never trap the cart between a fixed header and fixed footer. */
          html,body.sales-billing-standalone{height:auto;min-height:100%;overflow:visible}
          body.sales-billing-standalone .sales-page{height:auto;min-height:100dvh;display:flex;overflow:visible}
          body.sales-billing-standalone .sales-main:not([hidden]){flex:1 0 auto;min-height:0;overflow:visible;scrollbar-gutter:auto;padding:8px}
          body.sales-billing-standalone .sales-topbar{position:static;display:grid;grid-template-columns:minmax(0,1fr);gap:7px;padding:8px;min-height:0}
          body.sales-billing-standalone .sales-topbar-left{display:grid;grid-template-columns:minmax(0,1fr);width:100%;gap:7px}
          body.sales-billing-standalone .sales-title{font-size:20px;margin:0;line-height:1.2}
          body.sales-billing-standalone .sales-doc-tabs{display:grid;grid-template-columns:repeat(6,minmax(0,1fr));width:100%;max-width:none;gap:0;overflow:hidden}
          body.sales-billing-standalone .sales-doc-tab{grid-column:span 2;min-width:0;min-height:35px;height:auto;padding:6px 3px;font-size:12px;white-space:normal;line-height:1.2}
          body.sales-billing-standalone .sales-doc-tab:nth-last-child(-n+2){grid-column:span 3}
          body.sales-billing-standalone .sales-topbar-right{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));width:100%;gap:5px;margin:0;align-items:stretch}
          body.sales-billing-standalone .sales-header-metadata{grid-column:1/-1;margin:0;padding:2px 0;border:0;justify-content:space-between}
          body.sales-billing-standalone .sales-header-meta-field{flex-direction:row;align-items:center;gap:5px;flex-wrap:wrap}
          body.sales-billing-standalone #invoiceNoView{max-width:none;overflow-wrap:anywhere;white-space:normal;font-size:11px}
          body.sales-billing-standalone .sales-topbar-right :is(.sales-badge-btn,.sales-drafts-trigger,.sales-exit-btn){display:inline-flex;align-items:center;justify-content:center;width:100%;min-width:0;min-height:34px;height:auto;padding:5px 3px;font-size:12px;gap:4px;white-space:normal;text-align:center}
          body.sales-billing-standalone .sales-header-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
          body.sales-billing-standalone .sales-customer-field,body.sales-billing-standalone .sales-address-field{grid-column:1/-1}
          body.sales-billing-standalone .sales-header-panel{padding:10px;margin-bottom:8px}
          body.sales-billing-standalone .sales-header-panel .sales-field>input,
          body.sales-billing-standalone .sales-header-panel .sales-field .global-select-input{height:40px!important;min-height:40px!important;font-size:14px!important;padding:6px 9px!important}
          body.sales-billing-standalone .sales-header-panel .sales-field label{font-size:12px;line-height:1.25}
          .sales-optional-toggle{display:inline-flex;align-self:flex-start;min-height:32px;font-size:12px}
          .sales-optional-toggle[aria-expanded=false]+.sales-optional-content{display:none}
          .sales-coupon-panel .sales-optional-content{flex-wrap:wrap}
          body.sales-billing-standalone .sales-table-scroll{overflow:visible;min-height:0}
          body.sales-billing-standalone #itemsTable,
          body.sales-billing-standalone #itemsTable.sales-margin-visible,
          body.sales-billing-standalone #itemsTable.sales-gst-column-hidden,
          body.sales-billing-standalone #itemsTable.sales-margin-visible.sales-gst-column-hidden{display:block;width:100%;min-width:0;table-layout:auto}
          #itemsTable colgroup,#itemsTable thead{display:none}
          #itemsTable tbody{display:block;width:100%}
          body.sales-billing-standalone #itemsTable tr{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:5px 8px;align-items:start;height:auto;min-width:0;padding:8px}
          body.sales-billing-standalone #itemsTable #itemRows tr{height:auto;margin:0 0 4px;padding:9px;border-bottom:1px solid var(--ui-border);border-radius:4px}
          body.sales-billing-standalone #itemsTable #itemRows tr>td{display:block;height:auto;min-height:0;min-width:0;padding:0;border:0;box-shadow:none;white-space:normal}
          body.sales-billing-standalone #itemsTable #itemRows tr.sales-row-edit-active>td{background:transparent;box-shadow:none}
          body.sales-billing-standalone #itemsTable #itemRows tr.sales-row-edit-active{background:var(--ui-brand-soft)}
          body.sales-billing-standalone #itemsTable #itemRows tr>td:nth-child(1),
          body.sales-billing-standalone #itemsTable #itemRows tr>td:nth-child(3),
          body.sales-billing-standalone #itemsTable #itemRows tr>td:nth-child(6),
          body.sales-billing-standalone #itemsTable #itemRows tr>td:nth-child(7){display:none}
          #itemsTable #itemRows td:nth-child(2){grid-area:1/1/2/4}
          #itemsTable #itemRows td:nth-child(10){grid-area:1/4;display:flex;justify-content:flex-end;align-items:center;gap:2px}
          #itemsTable #itemRows td:nth-child(4){grid-area:2/1/3/3}
          #itemsTable #itemRows td:nth-child(5){grid-area:2/3/3/5}
          #itemsTable #itemRows td:nth-child(8){grid-area:3/1/4/3;text-align:left!important}
          #itemsTable #itemRows td:nth-child(9){grid-area:3/3/4/5}
          #itemsTable:not(.sales-margin-visible) #itemRows td:nth-child(8){grid-column:1/-1}
          body.sales-billing-standalone #itemsTable #itemRows tr.sales-row-expanded>td:nth-child(3){display:block;grid-area:4/1/5/5}
          body.sales-billing-standalone #itemsTable #itemRows tr.sales-row-expanded>td:nth-child(6){display:block;grid-area:5/1/6/3}
          body.sales-billing-standalone #itemsTable:not(.sales-gst-column-hidden) #itemRows tr.sales-row-expanded>td:nth-child(7){display:block;grid-area:5/3/6/5}
          body.sales-billing-standalone #itemsTable.sales-gst-column-hidden #itemRows tr.sales-row-expanded>td:nth-child(6){grid-column:1/-1}
          #itemsTable .sales-detail-label,#itemRows td[data-mobile-label]::before{display:block;font-size:11px;font-weight:650;color:var(--ui-muted);margin-bottom:3px;text-align:left}
          #itemRows td[data-mobile-label]::before{content:attr(data-mobile-label)}
          #itemRows td.sales-margin-cell::before{text-align:right}
          body.sales-billing-standalone #itemsTable #itemRows{--sales-row-select-height:40px}
          body.sales-billing-standalone #itemsTable #itemRows .sales-table-input,
          body.sales-billing-standalone #itemsTable #itemRows .sales-input-group input,
          body.sales-billing-standalone #itemsTable #itemRows .global-select-input{font-size:14px!important}
          body.sales-billing-standalone #itemsTable #itemRows .sales-gst-group .global-select-input{font-size:11px!important}
          body.sales-billing-standalone #itemsTable #itemRows tr>td.sales-row-action{display:flex;justify-content:flex-end;align-items:center;gap:2px}
          #itemsTable .sales-row-options,#itemsTable .sales-remove-row{min-width:30px;min-height:36px;padding:3px}
          body.sales-billing-standalone #itemsTable .sales-quick-add-row td:not(:nth-child(2)){display:none!important}
          body.sales-billing-standalone #itemsTable .sales-quick-add-row td:nth-child(2){grid-area:1/1/2/-1;padding:0;border:0}
          #itemsTable .sales-quick-add-row .global-select-input{font-size:14px;min-height:40px}
          body.sales-billing-standalone .sales-bottom-grid{grid-template-columns:minmax(0,1fr);gap:8px}
          body.sales-billing-standalone .sales-payment-heading{flex-wrap:wrap;gap:6px;padding:8px 10px}
          body.sales-billing-standalone .sales-payment-mode-buttons{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));width:100%;gap:5px}
          body.sales-billing-standalone .sales-mode-btn{padding:5px 3px;min-height:34px;font-size:12px}
          body.sales-billing-standalone .sales-payment-table-scroll{padding:0 10px;overflow:visible}
          body.sales-billing-standalone .sales-payment-table{display:block;min-width:0;width:100%}
          .sales-payment-table thead{display:none}
          .sales-payment-table tbody{display:block}
          .sales-payment-table tr[data-payment]{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:6px;padding:6px 0;border-bottom:1px solid var(--ui-border)}
          .sales-payment-table tr[data-payment]>td{display:block;min-width:0;padding:2px 0;border:0}
          .sales-payment-table tr[data-payment]>td:nth-child(1){grid-area:1/1}
          .sales-payment-table tr[data-payment]>td:nth-child(5){grid-area:1/2;text-align:right}
          .sales-payment-table tr[data-payment]>td:nth-child(2){grid-area:2/1/3/2}
          .sales-payment-table tr[data-payment]>td:nth-child(3){grid-area:2/2/3/3}
          .sales-payment-table tr[data-payment]>td:nth-child(4){grid-area:3/1/4/3}
          .sales-payment-table tr[data-payment]>td:nth-child(4):has(.sales-payment-na){display:none}
          .sales-payment-table tr[data-payment]>td:nth-child(2)::before{content:'Account';display:block;color:var(--ui-muted);font-size:11px}
          .sales-payment-table tr[data-payment]>td:nth-child(3)::before{content:'Amount';display:block;color:var(--ui-muted);font-size:11px}
          body.sales-billing-standalone .sales-payment-extras{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px 8px;padding:8px 10px}
          body.sales-billing-standalone .sales-extra-field{grid-template-columns:minmax(0,1fr);grid-template-rows:auto minmax(40px,auto);align-items:start;gap:4px}
          /* No separate mobile bill summary or duplicated sticky metrics. Keep only
             the two essential payable figures in normal document flow for review. */
          body.sales-billing-standalone .sales-summary-panel .sales-panel-heading,
          body.sales-billing-standalone .sales-summary-panel .sales-summary-divider,
          body.sales-billing-standalone .sales-summary-panel .sales-summary-row:not(.sales-grand-row):not(.sales-balance-row){display:none}
          body.sales-billing-standalone .sales-summary-panel .sales-summary-rows{padding:3px 9px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:7px}
          body.sales-billing-standalone .sales-summary-panel .sales-summary-row{display:flex;flex-direction:column;align-items:flex-start;gap:2px;margin:0;padding:6px;font-size:11px}
          body.sales-billing-standalone .sales-summary-panel .sales-summary-row output{font-size:15px;overflow-wrap:anywhere;max-width:100%}
          body.sales-billing-standalone .sales-actions:not([hidden]){position:static;display:block;min-height:0;padding:8px;box-shadow:none}
          body.sales-billing-standalone .sales-footer-readonly{display:none}
          body.sales-billing-standalone .sales-actions .sales-footer-buttons{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;width:100%;margin:0}
          body.sales-billing-standalone .sales-actions .sales-action-btn{width:100%;min-width:0;min-height:40px;padding:6px 4px;font-size:12px;line-height:1.25;white-space:normal;text-align:center}
          body.sales-billing-standalone .sales-actions #savePrint{grid-column:1/-1}
        }
        @media screen and (min-width:600px) and (max-width:900px){
          body.sales-billing-standalone .sales-doc-tabs{grid-template-columns:repeat(5,minmax(0,1fr))}
          body.sales-billing-standalone .sales-doc-tab,body.sales-billing-standalone .sales-doc-tab:nth-last-child(-n+2){grid-column:auto}
          body.sales-billing-standalone .sales-topbar-right{grid-template-columns:minmax(0,2fr) repeat(3,minmax(0,1fr))}
          body.sales-billing-standalone .sales-header-metadata{grid-column:auto;justify-content:flex-start;gap:6px}
          body.sales-billing-standalone .sales-header-grid{grid-template-columns:repeat(4,minmax(0,1fr))}
        }
        /* Two equal-width input fields per mobile row. Desktop remains unchanged. */
        @media screen and (max-width:900px){
          body.sales-billing-standalone .sales-header-grid{grid-template-columns:repeat(2,minmax(0,1fr))}
          body.sales-billing-standalone .sales-header-grid .sales-field,
          body.sales-billing-standalone .sales-customer-grid .sales-customer-group,
          body.sales-billing-standalone .sales-extra-field,
          body.sales-billing-standalone .sales-payment-table tr[data-payment]>td{min-width:0;max-width:100%}
          body.sales-billing-standalone .sales-customer-grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:9px 8px;align-items:start}
          body.sales-billing-standalone .sales-customer-grid .wide,
          body.sales-billing-standalone .sales-customer-grid .full{grid-column:1/-1}
          body.sales-billing-standalone .sales-customer-grid .sales-customer-group label{font-size:11px;line-height:1.3;min-height:15px;overflow-wrap:anywhere}
          body.sales-billing-standalone .sales-customer-grid .sales-customer-group input:not([type=hidden]),
          body.sales-billing-standalone .sales-customer-grid .sales-customer-group select:not(.global-select-native){height:40px;min-height:40px;padding:6px 8px;font-size:13px}
          body.sales-billing-standalone .sales-payment-table tr[data-payment]>td:nth-child(2)::before,
          body.sales-billing-standalone .sales-payment-table tr[data-payment]>td:nth-child(3)::before{margin-bottom:4px;font-weight:650;line-height:1.25}
          body.sales-billing-standalone .sales-payment-panel .sales-extra-field>label,
          body.sales-billing-standalone .sales-payment-panel .sales-round-label{font-size:11px;min-height:15px;line-height:1.25;overflow-wrap:anywhere}
          body.sales-billing-standalone .sales-payment-panel .sales-extra-field>input,
          body.sales-billing-standalone .sales-payment-panel .sales-extra-field>.sales-input-group,
          body.sales-billing-standalone .sales-payment-panel .sales-payment-table input:not([type=hidden]),
          body.sales-billing-standalone .sales-payment-panel .sales-payment-table .global-select-input,
          body.sales-billing-standalone .sales-payment-panel .sales-round-controls .sales-round-btn{height:40px!important;min-height:40px!important;font-size:13px!important;min-width:0;box-sizing:border-box}
          body.sales-billing-standalone .sales-payment-panel .sales-overall-group{display:flex;padding:0;overflow:visible}
          body.sales-billing-standalone .sales-payment-panel .sales-overall-group .global-select{flex:1 1 55%;min-width:0;width:55%}
          body.sales-billing-standalone .sales-payment-panel .sales-overall-group input#overallValue{flex:1 1 45%;min-width:0;width:45%;padding:0 4px;font-size:12px}
          body.sales-billing-standalone .sales-payment-panel .sales-overall-group .global-select-input{padding:0 4px!important;font-size:11px!important;min-width:0}
          body.sales-billing-standalone .sales-payment-panel .sales-round-controls{height:40px;min-width:0;gap:4px}
          body.sales-billing-standalone .sales-payment-panel .sales-round-controls .sales-round-btn{flex:1 1 auto;white-space:normal;padding:4px;font-size:11px!important}
          body.sales-billing-standalone .sales-payment-panel .sales-round-controls output{flex:0 1 auto;min-width:0;overflow-wrap:anywhere;font-size:11px}
          body.sales-billing-standalone .sales-payment-reference-fields{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:8px}
          body.sales-billing-standalone .sales-payment-reference-fields>input:only-child{grid-column:1/-1}
          body.sales-billing-standalone .sales-payment-reference-fields .sales-cheque-date{width:100%;max-width:100%;margin:0}
          body.sales-billing-standalone #lineDispatchPayment .sales-dispatch-payment-grid{grid-template-columns:repeat(2,minmax(0,1fr))!important;gap:8px!important}
          body.sales-billing-standalone #lineDispatchPayment .sales-dispatch-payment-grid>label{min-width:0;overflow-wrap:anywhere}
          body.sales-billing-standalone #lineDispatchPayment .sales-dispatch-payment-grid>div{grid-column:1/-1;display:grid!important;grid-template-columns:repeat(2,minmax(0,1fr))}
          body.sales-billing-standalone #lineDispatchPayment .sales-dispatch-payment-grid :is(input,select){min-width:0;max-width:100%;height:40px;font-size:13px}
        }
        @media print{.sales-detail-label,.sales-row-options,.sales-optional-toggle{display:none!important}}
    
        /* Visibility only: retain physical cells so existing indexed stock and pricing handlers still work. */
        body.sales-billing-standalone #itemsTable.sales-batch-column-hidden col.sales-col-batch,
        body.sales-billing-standalone #itemsTable.sales-batch-column-hidden thead th:nth-child(3),
        body.sales-billing-standalone #itemsTable.sales-batch-column-hidden #itemRows tr>td:nth-child(3){display:none!important}
        @media screen and (min-width:901px){
            body.sales-billing-standalone #itemsTable.sales-batch-column-hidden{min-width:860px}
            body.sales-billing-standalone #itemsTable.sales-batch-column-hidden col.sales-col-product{width:28%}
            body.sales-billing-standalone #itemsTable.sales-batch-column-hidden.sales-margin-visible col.sales-col-product{width:22%}
            body.sales-billing-standalone #itemsTable.sales-batch-column-hidden.sales-gst-column-hidden col.sales-col-product{width:31%}
            body.sales-billing-standalone #itemsTable.sales-batch-column-hidden.sales-margin-visible.sales-gst-column-hidden col.sales-col-product{width:25%}
        }
        @media screen and (max-width:900px){
            body.sales-billing-standalone #itemsTable.sales-batch-column-hidden #itemRows tr.sales-row-expanded>td:nth-child(6){grid-row:4}
            body.sales-billing-standalone #itemsTable.sales-batch-column-hidden:not(.sales-gst-column-hidden) #itemRows tr.sales-row-expanded>td:nth-child(7){grid-row:4}
        }
</style>
</head>
<body class="sales-billing-standalone">
<div class="sales-page" id="salesPage">
    <header class="sales-topbar" data-print-status="UNSAVED PREVIEW - NOT AN INVOICE">
        <div class="sales-topbar-left">
            <h1 class="sales-title">Sales Billing</h1>
            <nav class="sales-doc-tabs" aria-label="Sales document type">
                <button type="button" class="sales-doc-tab" data-document="1">Quotation</button>
                <button type="button" class="sales-doc-tab" data-document="2">Proforma</button>
                <button type="button" class="sales-doc-tab" data-document="3">Sales Bill</button>
                <button type="button" class="sales-doc-tab is-active" data-document="4" aria-pressed="true">Final Invoice</button>
                <button type="button" class="sales-doc-tab" data-document="5">Line Sale</button>
            </nav>
        </div>
        <div class="sales-topbar-right">
            <!-- Only server-assigned / saved read-only metadata belongs in the header. -->
            <div class="sales-header-metadata" aria-label="Current document information">
                <div class="sales-header-meta-field">
                    <span>Document No.</span>
                    <output id="invoiceNoView" aria-live="polite">Assigned on save</output>
                </div>
                <span id="salesReadOnlyStatus" class="sales-document-state">Not saved</span>
            </div>
            <a id="openSalesReturns" href="sales-return.php" class="sales-badge-btn" hidden title="Sales Return against a posted invoice">Sales Return</a>
            <button type="button" id="openDrafts" class="sales-drafts-trigger" hidden aria-haspopup="dialog" aria-controls="salesDraftsDialog">Drafts <span id="draftCount">0</span></button>
            <button type="button" id="salesExitButton" class="sales-exit-btn" title="Exit Sales Billing and return to previous page" aria-label="Exit Sales Billing">&#10005; Exit</button>
        </div>
    </header>

    <!-- Optional invoice settlement within Line Sale: posts ONLY a Customer Receipt.
         It never re-saves dispatched invoice items or deducts stock again. -->
    <section id="lineDispatchPayment" hidden aria-label="Collect against dispatched invoice"
      style="margin:10px 12px;border:1px solid var(--ui-border,#d7e0e9);border-radius:9px;background:var(--ui-surface,#fff);padding:12px">
      <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-bottom:10px">
        <strong style="font-size:14px">Payment Against Dispatched Invoice</strong>
        <small style="color:var(--ui-muted,#64748b)">Collect on an existing Final Invoice without another sale or stock deduction</small>
      </div>
      <div class="sales-dispatch-payment-grid" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(155px,1fr));gap:9px;align-items:end">
        <label style="font-size:12px;font-weight:650">Select Dispatched Invoice <span style="color:#c22">*</span><select id="ldInvoice" class="form-select" style="width:100%;margin-top:4px"><option value="">Select dispatched invoice</option></select></label>
        <label style="font-size:12px;font-weight:650">Received Amount (₹)<input id="ldAmount" class="form-control" inputmode="decimal" placeholder="0.00" style="width:100%;margin-top:4px"></label>
        <label style="font-size:12px;font-weight:650">Payment Mode<select id="ldMode" class="form-select" style="width:100%;margin-top:4px"><option value="1">Cash</option><option value="2">UPI</option><option value="3">Bank</option><option value="4">Cheque</option></select></label>
        <label style="font-size:12px;font-weight:650">Cash / Bank Account <span style="color:#c22">*</span><select id="ldAccount" class="form-select" style="width:100%;margin-top:4px"><option value="">Select account</option></select></label>
        <label style="font-size:12px;font-weight:650">Reference / UTR<input id="ldReference" class="form-control" placeholder="Required for non-cash" style="width:100%;margin-top:4px"></label>
        <label id="ldChequeArea" style="font-size:12px;font-weight:650" hidden>Cheque Date<input id="ldChequeDate" type="date" class="form-control" style="width:100%;margin-top:4px"></label>
        <div style="display:flex;gap:8px;align-items:end"><button id="ldSave" type="button" class="btn btn-primary" disabled>Receive Payment</button><button id="ldRefresh" type="button" class="btn btn-outline-secondary">Refresh</button></div>
      </div>
      <div id="ldBalance" style="font-size:12px;color:var(--ui-muted,#64748b);margin-top:8px">Select a dispatched invoice to see customer and current balance.</div>
    </section>

    <div id="salesAccessStatus" class="sales-table-status" role="status">Loading Sales permissions…</div>
    <main class="sales-main" id="salesMain" hidden>
        <section class="sales-header-panel" aria-label="Invoice information">
            <div class="sales-header-grid">
                <div class="sales-field sales-customer-field">
                    <label for="customerSearch">Customer <span class="sales-required">*</span></label>
                    <select id="customerSearch" data-global-select data-placeholder="Search customer / mobile" required>
                        <option value="">Search customer / mobile</option>
                    </select>
                    <div id="customerInfo" class="sales-field-note" aria-live="polite"></div>
                </div>
                <div class="sales-field sales-employee-field" id="salesEmployeeField" hidden>
                    <label for="salesEmployee">Sales Employee</label>
                    <select id="salesEmployee" data-global-select data-placeholder="Select employee" aria-label="Sales employee">
                        <option value="">Logged-in Admin</option>
                    </select>
                </div>
                <div class="sales-field sales-line-field">
                    <label for="lineSearch">Line</label>
                    <select id="lineSearch" data-global-select data-placeholder="All Lines" aria-label="Select distribution line">
                        <option value="">All Lines</option>
                    </select>
                </div>
                <div class="sales-field">
                    <label for="salesType">Sales Type</label>
                    <select id="salesType" data-global-select data-placeholder="Sales Type"><option value="">Sales Type</option></select>
                </div>
                <div class="sales-field">
                    <label for="invoiceDate">Date <span class="sales-required">*</span></label>
                    <input id="invoiceDate" type="date" value="<?= web_h(date('Y-m-d')) ?>">
                </div>
                <div class="sales-field sales-address-field">
                    <button type="button" class="sales-optional-toggle" aria-expanded="false" aria-controls="salesAddressOptions"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/><circle cx="8" cy="7" r="2" fill="var(--ui-surface)"/><circle cx="15" cy="12" r="2" fill="var(--ui-surface)"/><circle cx="10" cy="17" r="2" fill="var(--ui-surface)"/></svg> Address</button>
                    <div id="salesAddressOptions" class="sales-optional-content">
                        <label for="customerAddress">Customer Address</label>
                        <textarea id="customerAddress" class="sales-address-input" rows="2" maxlength="500" placeholder="Billing address"></textarea>
                    </div>
                </div>
                <div id="salesCreditDaysNotice" class="sales-credit-days-notice" role="status" aria-live="polite" hidden><span id="salesCreditDaysMessage"></span><button id="recheckCreditDays" type="button">Recheck</button></div>
                <!-- Retained for existing JS save/load bindings; not an editable form control. -->
                <input type="hidden" id="invoiceNo" value="Assigned on save">
            </div>
        </section>

        <section class="sales-table-panel" aria-label="Sales products">
            <div class="sales-table-scroll">
                <table class="sales-table" id="itemsTable">
                    <colgroup>
                        <col class="sales-col-index"><col class="sales-col-product"><col class="sales-col-batch">
                        <col class="sales-col-qty"><col class="sales-col-rate"><col class="sales-col-discount">
                        <col class="sales-col-gst"><col class="sales-col-amount"><col class="sales-col-margin sales-margin-column"><col class="sales-col-action">
                    </colgroup>
                    <thead><tr>
                        <th scope="col">#</th><th scope="col">Product</th><th scope="col">Batch</th>
                        <th scope="col">Qty <span class="sales-qty-hint">(Primary / Secondary)</span></th>
                        <th scope="col" title="Rate per Primary Unit">Rate (₹) <span class="sales-qty-hint">(Primary)</span></th><th scope="col">Discount</th><th scope="col">GST (%)</th>
                        <th scope="col" class="sales-align-right">Amount (₹)</th><th scope="col" class="sales-margin-column sales-align-right" title="Actual gross profit margin on net sales, using allocated batch cost; excludes GST">Margin</th><th scope="col">Action</th>
                    </tr></thead>
                    <tbody id="itemRows"></tbody>
                    <tbody><tr class="sales-quick-add-row">
                        <td class="sales-row-index" id="nextRowNumber">1</td>
                        <td>
                            <select id="productSearch" data-global-select data-placeholder="Search product (F2)…" aria-label="Find product">
                                <option value="">Search product (F2)…</option>
                            </select>
                        </td>
                        <td></td><td></td><td></td><td></td><td></td>
                        <td class="sales-align-right sales-amount"></td><td class="sales-margin-column sales-placeholder sales-align-right"></td><td></td>
                    </tr></tbody>
                </table>
            </div>
            <div class="sales-header-panel sales-coupon-panel">
                <button type="button" class="sales-optional-toggle" aria-expanded="false" aria-controls="salesCouponOptions"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/><circle cx="8" cy="7" r="2" fill="var(--ui-surface)"/><circle cx="15" cy="12" r="2" fill="var(--ui-surface)"/><circle cx="10" cy="17" r="2" fill="var(--ui-surface)"/></svg> Coupon</button>
                <div id="salesCouponOptions" class="sales-optional-content">
                    <label for="salesCouponCode">Coupon Code</label>
                    <input id="salesCouponCode" type="text" class="sales-table-input" style="max-width:180px;" maxlength="60" placeholder="Optional coupon" autocomplete="off">
                </div>
                <span id="salesPromotionStatus" aria-live="polite"></span>
                <button id="salesRecheckStock" type="button" class="sales-action-btn" hidden>Recheck stock / prices</button>
                <style>#salesPricingDebug[hidden],#salesPricingDebugPanel[hidden]{display:none!important}</style>
                <button id="salesPricingDebug" type="button" class="sales-action-btn" hidden>Debug pricing</button>
                <section id="salesPricingDebugPanel" hidden style="flex:1 1 100%;min-width:0;padding:8px;border:1px solid var(--ui-border);border-radius:6px">
                    <div style="display:flex;justify-content:space-between;gap:8px;align-items:center"><strong>Sales pricing diagnostic (read-only)</strong><button id="salesPricingDebugCopy" type="button" class="sales-action-btn">Copy result</button></div>
                    <pre id="salesPricingDebugOutput" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:360px;overflow:auto;font-size:12px;margin:8px 0 0"></pre>
                </section>
            </div>
            <div id="productStatus" class="sales-table-status" aria-live="polite">Search a product to start.</div>
        </section>

        <div class="sales-bottom-grid">
            <section class="sales-panel sales-payment-panel" aria-label="Payment Amount">
                <div class="sales-panel-heading sales-payment-heading">
                    <h2>Payment Amount</h2>
                    <div class="sales-payment-mode-buttons">
                        <button type="button" data-add-mode="1" class="sales-mode-btn sales-mode-cash">Cash</button>
                        <button type="button" data-add-mode="2" class="sales-mode-btn sales-mode-upi">UPI</button>
                        <button type="button" data-add-mode="3" class="sales-mode-btn sales-mode-bank">Bank</button>
                        <button type="button" data-add-mode="4" class="sales-mode-btn sales-mode-cheque">Cheque</button>
                    </div>
                </div>
                <div class="sales-payment-table-scroll">
                    <table class="sales-payment-table">
                        <thead><tr><th>Mode</th><th>Account</th><th>Amount</th><th>Reference / Cheque</th><th></th></tr></thead>
                        <tbody id="paymentRows"><tr><td colspan="5" class="sales-empty-payments">No payments added.</td></tr></tbody>
                    </table>
                </div>
                <div class="sales-payment-extras">
                    <div class="sales-extra-field"><label for="creditApplied">Customer Credit Used <span class="sales-muted-mini">(return / advance)</span></label><input id="creditApplied" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" value="0.00" disabled></div>
                    <div class="sales-extra-field"><label for="promotionDiscount">Auto scheme (₹)</label><input id="promotionDiscount" type="text" value="0.00" readonly aria-label="Automatically calculated scheme discount"></div>
                    <div class="sales-extra-field"><label for="overallValue">Overall Discount</label>
                        <div class="sales-input-group sales-overall-group"><select id="overallType" data-global-select data-placeholder="Discount Type" aria-label="Overall discount type"><option value="1">Percentage</option><option value="2">Fixed</option></select><input id="overallValue" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" value="0.00" aria-label="Overall discount value"></div>
                    </div>
                    <div class="sales-extra-field sales-round-field"><span class="sales-round-label">Round Off (₹)</span>
                        <div class="sales-round-controls" role="group" aria-label="Round total to rupee">
                            <button type="button" id="roundToggle" class="sales-round-btn" aria-pressed="false" title="Enable rounding">Round Off</button>
                            <output id="roundAdjustment" title="Round-off adjustment">₹0.00</output>
                        </div>
                    </div>
                </div>
                <div class="sales-credit-note" id="creditNote">Checking available customer credit…</div>
                <!-- Payment/settlement totals appear read-only in the sticky footer. -->
            </section>

            <section class="sales-panel sales-summary-panel" aria-label="Bill Summary">
                <div class="sales-panel-heading"><h2>Bill Summary</h2></div>
                <div class="sales-summary-rows">
                    <div class="sales-summary-row"><span>Subtotal (₹)</span><output id="subtotal">₹0.00</output></div>
                    <div class="sales-summary-row"><span>Product Discount (₹)</span><output id="productDiscountTotal">₹0.00</output></div>
                    <div class="sales-summary-row"><span>scheme Discount (₹)</span><output id="promotionTotal">₹0.00</output></div>
                    <div class="sales-summary-row"><span>Overall Discount (₹)</span><output id="overallDiscountTotal">₹0.00</output></div>
                    <div class="sales-summary-divider"></div>
                    <div class="sales-summary-row"><span>Taxable Amount (₹)</span><output id="taxableTotal">₹0.00</output></div>
                    <div class="sales-summary-row"><span>GST Total (₹)</span><output id="gstTotal">₹0.00</output></div>
                    <div class="sales-summary-row sales-grand-row"><span>Grand Total (₹)</span><output id="grandTotal">₹0.00</output></div>
                    <div class="sales-summary-row"><span>Paid Amount (₹)</span><output id="paidTotal">₹0.00</output></div>
                    <div class="sales-summary-row"><span>Return Credit Used (₹)</span><output id="creditUsedTotal">₹0.00</output></div>
                    <div class="sales-summary-row sales-balance-row" id="balanceRow"><span id="balanceLabel">Balance Amount (₹)</span><output id="balanceTotal">₹0.00</output></div>
                </div>
            </section>
        </div>
        <div class="sales-feedback" id="salesFeedback" role="status" aria-live="polite" hidden></div>
    </main>
    <footer class="sales-actions" id="salesFooter" aria-label="Sales billing totals and actions" hidden>
        <!-- Calculated values only: editable inputs stay in the billing workspace. -->
        <div class="sales-footer-readonly" aria-label="Live invoice totals" aria-live="off">
            <div class="sales-footer-metric"><span>Grand Total</span><output id="footerGrandTotal">₹0.00</output></div>
            <div class="sales-footer-metric"><span>Payment Total</span><output id="paymentTotal">₹0.00</output></div>
            <div class="sales-footer-metric"><span>Total Settlement</span><output id="totalSettlement">₹0.00</output></div>
            <div class="sales-footer-metric sales-footer-balance"><span id="footerBalanceLabel">Balance</span><output id="footerBalanceTotal">₹0.00</output></div>
        </div>
        <div class="sales-footer-buttons">
            <button type="button" id="saveDraft" class="sales-action-btn">▤ &nbsp; Save Draft</button>
            <button type="button" id="postOnly" class="sales-action-btn">✓ &nbsp; Post Only</button>
            <button type="button" id="savePrint" class="sales-action-btn sales-action-primary">▣ &nbsp; Post &amp; Print</button>
            <button type="button" id="printSaved" class="sales-action-btn" hidden title="Print saved document using FPDF">&#128424; &nbsp; Print</button>
            <button type="button" id="salesProfitButton" class="sales-action-btn" hidden title="View current bill profit estimate">₹ &nbsp; Profit</button>
            <button type="button" id="cancelSale" class="sales-action-btn">⊗ &nbsp; Cancel</button>
        </div>
        <span class="sales-preview-warning">Post requires verified stock, tax settings and Sales permissions</span>
    </footer>
    <!-- Drafts overlay uses explicit display toggling and does not depend on showModal() or Bootstrap. -->
    <div class="sales-local-drafts-overlay" id="salesDraftsDialog" role="dialog" aria-modal="true" aria-labelledby="salesDraftsHeading" aria-hidden="true" tabindex="-1"
         style="display:none;position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,.62);align-items:center;justify-content:center;padding:12px;">
        <div class="sales-drafts-window" role="document"
             style="display:flex;flex-direction:column;width:min(820px,100%);height:min(560px,calc(100dvh - 24px));max-height:calc(100dvh - 24px);min-height:180px;overflow:hidden;margin:auto;background:var(--ui-surface,#fff);border:1px solid var(--ui-border,#dce4ee);border-radius:10px;box-shadow:0 22px 50px rgba(15,23,42,.25);">
            <header class="sales-drafts-heading">
                <div><h2 id="salesDraftsHeading">Local Sales Drafts <span id="draftModalCount">(0)</span></h2>
                    <p>Saved only on this browser for your signed-in user and branch. No stock or payment is posted.</p></div>
                <button type="button" id="closeDrafts" class="sales-drafts-close" aria-label="Close draft list">×</button>
            </header>
            <div class="sales-drafts-toolbar">
                <span>Open a draft to continue editing, or expand it to manage product lines.</span>
                <button type="button" id="clearDrafts" class="sales-drafts-danger" disabled>Clear All Drafts</button>
            </div>
            <div class="sales-drafts-list" id="draftsList"></div>
        </div>
    </div>
<style>
#quickProductDialog { width:min(1200px,96vw); max-width:96vw; height:min(850px,94dvh); max-height:94dvh; padding:0; border:1px solid var(--ui-border); border-radius:12px; color:var(--ui-text); background:var(--ui-surface); overflow:hidden; }
#quickProductDialog[open]{display:flex;flex-direction:column;}
#quickProductDialog::backdrop { background:rgba(15,23,42,.55); }
#quickProductDialog .quick-product-head{display:flex;align-items:center;justify-content:space-between;gap:8px;padding:10px 16px;border-bottom:1px solid var(--ui-border);flex:0 0 auto;}
#quickProductDialog .quick-product-status{padding:10px 16px;flex:0 0 auto;}
#quickProductFrame{display:block;width:100%;flex:1 1 auto;min-height:0;border:0;background:var(--ui-surface);}
#quickProductFrame[hidden],#quickProductRetry[hidden],#quickProductStatus[hidden]{display:none!important;}
@media(max-width:600px){#quickProductDialog{width:100%;max-width:100%;height:96dvh;max-height:96dvh;border-radius:10px;}#quickProductDialog .quick-product-head{padding:8px 12px;}}
</style>
<dialog id="quickProductDialog" aria-labelledby="quickProductTitle">
    <div class="quick-product-head"><strong id="quickProductTitle">Quick Add Product</strong><button type="button" id="quickProductClose" class="btn btn-outline-secondary btn-sm" aria-label="Close">×</button></div>
    <div class="quick-product-status" id="quickProductStatus" role="status" aria-live="polite"><span id="quickProductMessage">Loading Product Master…</span> <button type="button" id="quickProductRetry" class="btn btn-outline-primary btn-sm" hidden>Retry</button></div>
    <iframe id="quickProductFrame" title="Product creation form" hidden></iframe>
</dialog>


    <!-- Live profitability preview: reuses the existing Sales customer modal layout. -->
    <div class="sales-customer-modal" id="salesProfitModal" role="dialog" aria-modal="true" aria-labelledby="salesProfitTitle" aria-hidden="true" hidden>
      <div class="sales-customer-window" role="document">
        <header class="sales-customer-modal-head">
          <div><h2 id="salesProfitTitle">Sales Profit Preview</h2><p>Gross profit excludes output GST. Before posting, acquisition cost may be estimated.</p></div>
          <button type="button" class="sales-customer-modal-close" id="salesProfitClose" aria-label="Close profit">&times;</button>
        </header>
        <div class="sales-customer-modal-body">
          <div id="salesProfitMessage" class="muted mb-3" role="status">Select products to calculate the estimate.</div>
          <div class="row row-cols-2 row-cols-md-4 g-2 mb-3">
            <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Sales Excl. GST</div><div class="kpi-value" id="spSales">—</div></div></div></div>
            <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Estimated Cost</div><div class="kpi-value" id="spCost">—</div></div></div></div>
            <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Gross Profit</div><div class="kpi-value" id="spProfit">—</div></div></div></div>
            <div class="col"><div class="card h-100"><div class="card-body"><div class="kpi-label">Margin</div><div class="kpi-value" id="spMargin">—</div></div></div></div>
          </div>
          <div class="table-scroll"><table class="data-table" style="width:100%"><thead><tr><th>Product</th><th>Brand</th><th class="text-end">Sales Excl. GST</th><th class="text-end">Estimated Cost</th><th class="text-end">Profit</th><th>Cost Source</th></tr></thead><tbody id="salesProfitRows"><tr><td colspan="6">No products added.</td></tr></tbody></table></div>
          <p class="small text-secondary mt-2">Live preview is not a posted accounting report. Scheme cashback, complimentary stock, and later returns can change final gross profit. Missing or unverified cost is never treated as zero.</p>
        </div>
        <footer class="sales-customer-modal-foot">
          <a class="sales-action-btn" id="salesBrandReportLink" href="brand-wise-report.php" hidden>Brand-wise Report</a>
          <button type="button" class="sales-action-btn sales-action-primary" id="salesProfitDone">Close</button>
        </footer>
      </div>
    </div>
    <!-- Global Select "Add new Customer" opens this full-details modal. No separate quick-add button. -->
    <div class="sales-customer-modal" id="salesCustomerModal" role="dialog" aria-modal="true" aria-labelledby="salesCustomerModalTitle" aria-hidden="true" hidden>
      <div class="sales-customer-window" role="document">
        <header class="sales-customer-modal-head">
          <div><h2 id="salesCustomerModalTitle">Add Customer</h2><p>Complete Customer Master details without leaving Sales Billing.</p></div>
          <button type="button" id="closeSalesCustomerModal" class="sales-customer-modal-close" aria-label="Close Add Customer">&times;</button>
        </header>
        <form id="salesCustomerCreateForm" novalidate autocomplete="off">
          <div class="sales-customer-modal-body">
            <div class="sales-customer-grid">
              <div class="sales-customer-section">Customer &amp; Pricing</div>
              <div class="sales-customer-group wide"><label for="newCustomerName">Customer Name <span class="sales-customer-required">*</span></label><input id="newCustomerName" name="customer_name" maxlength="150" required placeholder="Customer / shop name"></div>
              <div class="sales-customer-group"><label for="newCustomerMobile">Mobile Number <span class="sales-customer-required">*</span></label><input id="newCustomerMobile" name="mobile" type="tel" inputmode="numeric" maxlength="10" required placeholder="10-digit mobile"></div>
              <div class="sales-customer-group"><label for="newCustomerType">Sales Type <span class="sales-customer-required">*</span></label><select id="newCustomerType" name="sales_type_id" data-global-select data-placeholder="Select Sales Type" required><option value="">Select Sales Type</option></select></div>
              <div class="sales-customer-group"><label for="newCustomerLine">Distribution Line <span class="sales-customer-required">*</span></label><select id="newCustomerLine" name="line_id" data-global-select data-placeholder="Select Distribution Line" required><option value="">Select Distribution Line</option></select></div>
              <div class="sales-customer-group"><label for="newCustomerEmail">Email</label><input id="newCustomerEmail" name="email" type="email" maxlength="150" placeholder="Optional email"></div>
              <div class="sales-customer-group"><label for="newCustomerGstin">GSTIN</label><input id="newCustomerGstin" name="gstin" maxlength="15" placeholder="Optional 15-character GSTIN" style="text-transform:uppercase"></div>
              <div class="sales-customer-section">Billing Address</div>
              <div class="sales-customer-group wide"><label for="newCustomerAddress1">Address Line 1</label><input id="newCustomerAddress1" name="address_line1" maxlength="255" placeholder="Door no., street, area"></div>
              <div class="sales-customer-group"><label for="newCustomerAddress2">Address Line 2</label><input id="newCustomerAddress2" name="address_line2" maxlength="255" placeholder="Landmark / locality"></div>
              <div class="sales-customer-group"><label for="newCustomerCity">City</label><input id="newCustomerCity" name="city" maxlength="100" placeholder="City / town"></div>
              <div class="sales-customer-group"><label for="newCustomerState">State / UT <span class="sales-customer-required">*</span></label><select id="newCustomerState" required><option value="">Select State / UT</option></select><input type="hidden" id="newCustomerStateCode" name="state_code"><input type="hidden" id="newCustomerStateName" name="state_name"></div>
              <div class="sales-customer-group"><label for="newCustomerPin">Pincode</label><input id="newCustomerPin" name="pincode" inputmode="numeric" maxlength="6" placeholder="6-digit pincode"></div>
              <div class="sales-customer-section">Credit &amp; Opening Balance</div>
              <div class="sales-customer-group"><label for="newCustomerCreditRestriction">Credit Restriction</label><select id="newCustomerCreditRestriction" name="credit_restriction"><option value="1" selected>Yes</option><option value="0">No</option></select></div>
              <div class="sales-customer-group"><label for="newCustomerCreditLimit">Credit Limit (₹)</label><input id="newCustomerCreditLimit" name="credit_limit" type="number" min="0" step="0.01" value="0"></div>
              <div class="sales-customer-group"><label for="newCustomerCreditDays">Credit Days</label><input id="newCustomerCreditDays" name="credit_days" type="number" min="0" max="3650" step="1" value="0"></div>
              <div class="sales-customer-group"><label for="newCustomerOpeningBalance">Opening Balance (₹)</label><input id="newCustomerOpeningBalance" name="opening_balance" type="number" min="0" step="0.01" value="0"></div>
              <div class="sales-customer-group"><label for="newCustomerOpeningType">Opening Balance Type</label><select id="newCustomerOpeningType" name="opening_balance_type"><option value="1">Receivable</option><option value="2">Advance</option></select></div>
              <input type="hidden" name="status" value="1">
            </div>
          </div>
          <footer class="sales-customer-modal-foot">
            <button type="button" class="sales-action-btn" id="cancelSalesCustomerModal">Cancel</button>
            <button type="submit" class="sales-action-btn sales-action-primary" id="saveSalesCustomer">Save &amp; Select Customer</button>
          </footer>
        </form>
      </div>
    </div>
</div>
<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/global-select.js"></script>
<script src="assets/js/validation.js"></script>
<script>
(function () {
    'use strict';
    const $ = id => document.getElementById(id);
    const pageQuery = new URLSearchParams(window.location.search);
    const pricingDebugMode = pageQuery.get('pricing_debug') === '1';
    const editingRef = pageQuery.get('ref') || '';
    const fromDispatch = !!editingRef && pageQuery.get('return_to') === 'dispatch';
    const dispatchReturnUrl = () => {
        const q=new URLSearchParams();
        for(const [key,source] of [['from','dispatch_from'],['to','dispatch_to'],['line','dispatch_line']]){
            const v=pageQuery.get(source);if(v)q.set(key,v);
        }
        return 'sales-dispatch.php'+(q.toString()?'?'+q.toString():'');
    };
    const generatingExisting = pageQuery.get('generate') === '1';
    const requestedDocType = Number(pageQuery.get('document_type'));
    const hasRequestedDocType = pageQuery.has('document_type');
    let editRights = null;
    let previousAllocated = 0;
    let originalCreditApplied = 0;
    let originalPaymentTotal = 0;
    // New posted invoices automatically suggest available customer credit.
    // Any manual change to the credit field takes precedence.
    let autoApplyCustomerCredit = true;
    const state = {
        documentType: hasRequestedDocType && [1,2,3,4,5].includes(requestedDocType) ? requestedDocType : 4, taxMode: 1, roundingEnabled: false, selectedCustomer: null, quantityMode:'on', gstColumnMode:'on',
        salesTypes: [], customers: [], products: [], accounts: [], businessLines: [], canChooseLine:false, canQuickAddLine:false, canChooseEmployee:false, salesEmployees:[], currentEmployeeRef:'',activeLineId:null,replaceProductLineId:null,lineCreationPending:false,
        lines: [], payments: [], creditAvailable: 0, creditVerified: false,
        overdueStatus:null,overdueVerified:false,overdueLoading:false,overdueError:'',overdueRequestId:0,
        productMatches: [], customerMatches: [], nextLineId: 1, nextPaymentId: 1, invoiceRef: null, localDraftId: null, saving: false, permissions: null,
        batchOptionsByProduct: {}, batchLoadPending: {}, insightCache:new Map(), insightPending:new Map(), editMode:false, editRef:'', editLoaded:false,
        overallDiscountTouched: false, overallDiscountOwnerRef: null, discountRequestSerial: 0,
        canCreateCustomer:false,customerOptions:null,customerSaving:false,customerModalFocus:null
    };
    const docCaps = {1:'quotation',2:'proforma',3:'sales_bill',4:'final_invoice',5:'line_sale'};
    const paymentCaps = {1:'cash',2:'upi',3:'bank',4:'cheque'};
    const can = name => Boolean(state.permissions && state.permissions[name]);
    function requireUI(name) {
        if (can(name)) return true;
        feedback('Your role does not allow: ' + name.replaceAll('_',' '), 'warning');
        return false;
    }
    function refreshRights() {
        const allowedDocTypes = Object.keys(docCaps).map(Number).filter(t => can(docCaps[t]));
        document.querySelectorAll('[data-document]').forEach(button => {
            button.hidden = !can(docCaps[Number(button.dataset.document)]);
        });
        if (!state.editMode && !allowedDocTypes.includes(state.documentType)) {
            state.documentType = allowedDocTypes.includes(4) ? 4 : (allowedDocTypes[0] || 0);
        }
        document.querySelectorAll('[data-document]').forEach(button => {
            const active = Number(button.dataset.document) === state.documentType;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-pressed', String(active));
        });
        $('invoiceDate').readOnly = !can('date_edit') && !state.editMode;
        $('salesType').closest('.sales-field').hidden = !can('sales_type_edit') && !state.editMode;
        $('openSalesReturns').hidden = state.editMode || !can('return');
        $('productSearch').closest('tr').hidden = !can('add_product') && !state.editMode;
        document.querySelectorAll('[data-add-mode]').forEach(button => {
            button.hidden = !can('receive_payment') || !can(paymentCaps[Number(button.dataset.addMode)]);
        });
        const discountAllowed = can('apply_discount');
        $('creditApplied').closest('.sales-extra-field').hidden = !can('customer_credit') || !can('allocate_payment');
        $('promotionDiscount').closest('.sales-extra-field').hidden = !discountAllowed || !can('promotion_discount');
        $('promotionDiscount').readOnly = true;
        $('overallValue').closest('.sales-extra-field').hidden = !discountAllowed || !can('overall_discount');
        $('overallValue').readOnly = !discountAllowed || !can('overall_discount');
        $('roundToggle').closest('.sales-extra-field').hidden = !can('round_off');
        if (!can('round_off')) {
            state.roundingEnabled = false;
            $('roundToggle').textContent = 'Round Off';
        }
        $('saveDraft').hidden = state.editMode || !can('save_draft') || !allowedDocTypes.length;
        $('openDrafts').hidden = state.editMode || !can('save_draft') || !allowedDocTypes.length;
        updateDraftCount();
        const posting = state.documentType >= 4;
        const mayFinalize=state.editMode ? Boolean(editRights?.edit) : (posting ? can('post') : can('save_draft'));
        $('postOnly').hidden=!mayFinalize;
        $('savePrint').hidden=!mayFinalize || !can('print');
        $('printSaved').hidden = !(can('print') && (state.invoiceRef || state.editRef));
        $('postOnly').textContent=posting?'✓   Post Only':'✓   Generate';
        $('savePrint').textContent=posting?'▣   Post & Print':'▣   Generate & Print';
        $('postOnly').disabled=Boolean(state.saving || (state.editMode && !state.editLoaded) || $('postOnly').dataset.posted);
        $('savePrint').disabled=Boolean(state.saving || (state.editMode && !state.editLoaded) || $('savePrint').dataset.posted);
        $('saveDraft').disabled=state.editMode || !allowedDocTypes.length || Boolean($('saveDraft').dataset.posted);
        if (!can('customer_credit') && !state.editMode) {
            state.creditAvailable = 0;
            state.creditVerified = false;
            $('creditApplied').value = '0.00';
        }
        renderItems();
        renderPayments();
        updateCustomerStatus();
        recalculate();
        syncCreditDaysGate();
    }
    async function loadSalesPermissions() {
        try {
            const result = await App.api('api/sales.php?action=permissions');
            const rights = result?.data?.permissions;
            if (!rights || typeof rights !== 'object' || !rights.view) throw new Error('No Sales View permission.');
            state.permissions = rights;
            state.quantityMode = result?.data?.quantity_mode === 'off' ? 'off' : 'on';
            // This setting never changes taxMode, rate snapshots or the invoice payload.
            state.gstColumnMode = result?.data?.gst_column_mode === 'off' ? 'off' : 'on';
            $('itemsTable').classList.toggle('sales-gst-column-hidden', state.gstColumnMode === 'off');
            state.showBatchColumn = result?.data?.show_batch_column !== 'off';
            $('itemsTable').classList.toggle('sales-batch-column-hidden', !state.showBatchColumn);
            refreshRights();
            initializeSalesProfitAccess();
            $('salesMain').hidden = false;
            $('salesFooter').hidden = false;
            $('salesAccessStatus').hidden = true;
            return true;
        } catch(error) {
            state.permissions = null;
            $('salesMain').hidden = true;
            $('salesFooter').hidden = true;
            const notice = $('salesAccessStatus');
            notice.hidden = false;
            notice.textContent = 'Sales access is unavailable: ' + error.message + '. Ask the administrator to grant this role the Sales Billing permissions.';
            return false;
        }
    }
    const modeNames = {1:'Cash', 2:'UPI', 3:'Bank', 4:'Cheque'};
    const rupees = value => '₹' + (Number(value) || 0).toLocaleString('en-IN', {minimumFractionDigits:2,maximumFractionDigits:2});
    const round2 = v => Math.round((Number(v) + Number.EPSILON) * 100) / 100;
    const number = v => { const n = parseFloat(v); return Number.isFinite(n) ? n : 0; };
    const validNonnegative = v => Math.max(0, number(v));
    const esc = value => String(value == null ? '' : value).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    const params = (term, length=30) => '?datatable=1&start=0&length='+length+'&search%5Bvalue%5D='+encodeURIComponent(term || '');
    let productRequestSerial = 0, customerRequestSerial = 0;
    const lookup = { customer: new Map(), product: new Map() };
    const gs = {};
    const globalFor = id => $(id)._globalSelect;
    function cleanupSelects(container) {
        container.querySelectorAll('select[data-global-select]').forEach(el=>{
            if(el._globalSelect){
                el._globalSelect.panel.remove();
                el._globalSelect=null;
            }
        });
    }
    function selectOptions(id, entries, selected='') {
        const widget=globalFor(id);
        if (widget) widget.setOptions(entries, selected);
        else {const el=$(id);el.replaceChildren(new Option('', ''));entries.forEach(x=>el.add(new Option(x.text,x.value)));el.value=selected;}
    }
    function selectValue(id, value) {
        const el=$(id);el.value=value == null ? '' : String(value);
        if(globalFor(id)) globalFor(id).refresh();
    }
    function searchField(id, url, kind, labeler) {
        const element=$(id);const widget=globalFor(id);
        if(!widget) return;
        let searchTimer;
        widget.input.addEventListener('focus',()=>{
            // Refresh from server even when the master contains more rows than one API page.
            if(!element.value) searchMaster(id,url,kind,'',labeler);
        });
        widget.input.addEventListener('input',()=>{
            const term=widget.input.value;
            if(id==='productSearch')verifiedProductSearch=null;
            clearTimeout(searchTimer);
            searchTimer=setTimeout(()=>searchMaster(id,url,kind,term,labeler),230);
        });
    }
    async function searchMaster(id,url,kind,term,labeler) {
        const seq=kind==='customer'?++customerRequestSerial:++productRequestSerial;
        if(id==='productSearch')verifiedProductSearch=null;
        try{
            const lineFilter = kind === 'customer' && $('lineSearch').value
                ? '&line_id=' + encodeURIComponent($('lineSearch').value) : '';
            const separator=url.includes('?')?'&':'?';
            const records=(await rowsFrom(url+params(term,65).replace(/^\?/,separator)+lineFilter)).filter(x=>Number(x.status)===1);
            if(seq !== (kind==='customer'?customerRequestSerial:productRequestSerial)) return;
            // Retain cached records so a selected item is not lost when searching.
            const map=lookup[kind];
            const options=records.map(x=>{const ref=String(x.ref||x.id);map.set(ref,x);return {value:ref,text:labeler(x)};});
            const widget=globalFor(id);
            const chosen=$(id).value;
            // Keep the currently selected item available when reloading options.
            if(chosen && !options.some(option=>option.value===chosen)) {
                const source=kind==='customer'?state.selectedCustomer:null;
                // Preserve selected customers (including a Walk-in account) after
                // reloading a Line's paginated customer results.
                if(source && String(source.ref)===chosen &&
                    (!lineFilter || Number(source.line_id)===Number($('lineSearch').value))){
                    map.set(chosen,source);
                    options.unshift({value:chosen,text:labeler(source)});
                }
            }
            if(id==='productSearch'&&records.length===0)verifiedProductSearch=String(term||'').trim();
            selectOptions(id,options,chosen);
            if(widget && document.activeElement===widget.input){widget.input.value=term;widget.open(term);}
            if(kind==='product')$('productStatus').textContent='Select a product from GlobalSelect. More matches: type a narrower name/code.';
        }catch(e){feedback('Master lookup: '+e.message,'error');}
    }
    // Use the global three-second toaster for all Sales notifications.
    // Keep the existing hidden feedback element for legacy selectors only.
    function feedback(message, kind='info') {
        const type = kind === 'error' ? 'danger' :
            (kind === 'success' ? 'success' : kind === 'warning' ? 'warning' : 'info');
        if (typeof window.showToast === 'function') {
            window.showToast(String(message), {type:type,duration:3});
        } else if (kind === 'error' && window.App && typeof App.showError === 'function') {
            App.showError(new Error(String(message)));
        }
        const el = $('salesFeedback');
        if (el) {el.textContent='';el.dataset.kind='';el.hidden=true;}
    }
    async function rowsFrom(url) {
        if (!window.App || typeof App.api !== 'function') throw new Error('Project API client is not loaded.');
        const result = await App.api(url);
        // Existing json_success() wraps datatable under result.data.
        const records = result?.data?.datatable?.data;
        if (!Array.isArray(records)) throw new Error('Unexpected master API response: '+url);
        return records;
    }
    async function loadMasters() {
        try {
            const [types, accounts] = await Promise.all([
                rowsFrom('api/sales-types.php'+params('',200)).catch(e=>{feedback('Sales types: '+e.message,'warning');return [];}),
                rowsFrom('api/accounts.php'+params('',200)).catch(e=>{feedback('Accounts: '+e.message,'warning');return [];})
            ]);
            state.salesTypes=types.filter(t=>Number(t.status)===1);
            state.accounts=accounts.filter(a=>Number(a.status)===1);
            const dropdown=$('salesType');
            const previousType=String(dropdown.value||'');
            const choices=state.salesTypes.map(t=>({value:String(t.id),text:t.seller_type_name}));
            // A branch having exactly one active Sales Type can preview its prices
            // immediately, even before a customer has been chosen. The selected
            // customer's explicit Sales Type continues to override this preview.
            const customerType=state.selectedCustomer ? String(state.selectedCustomer.sales_type_id||'') : '';
            const preferredType=customerType || (choices.some(t=>t.value===previousType)
                ? previousType : (!state.selectedCustomer && choices.length===1 ? choices[0].value : ''));
            selectOptions('salesType',choices,preferredType);
            refreshRates();
            renderPayments();
        } catch(e){feedback(e.message,'error');}
    }
    async function loadBusinessLines() {
        try {
            // Sales endpoint exposes active lines in the logged-in branch with Sales View permission.
            const result = await App.api('api/sales.php?action=lines');
            const records = result?.data?.lines;
            if (!Array.isArray(records)) throw new Error('Invalid Line Master response.');
            state.businessLines = records;
            state.canChooseLine=Boolean(result?.data?.can_choose_line);
            state.canQuickAddLine=Boolean(result?.data?.can_quick_add_line);
            ['lineSearch','newCustomerLine'].forEach(id=>{
                const widget=globalFor(id);
                if(widget && widget.isOpen)widget.render(widget.input.value);
            });
            const previous = $('lineSearch').value;
            const values = records.map(line => ({
                value: String(line.id),
                text: line.line_name + (line.line_code ? ' · ' + line.line_code : '')
            }));
            values.unshift({value:'',text:'All Lines'});
            const preferred=previous || (records.length===1 ? String(records[0].id) : '');
            selectOptions('lineSearch', values, preferred);
            if (!state.canChooseLine && records.length===1) {
                $('lineSearch').disabled=true;
            } else {
                $('lineSearch').disabled=!state.canChooseLine && !state.editMode;
            }
            if (state.selectedCustomer && state.selectedCustomer.line_id) {
                selectValue('lineSearch', String(state.selectedCustomer.line_id));
            }
            if (!editingRef && $('lineSearch').value) {
                searchMaster('customerSearch','api/sales.php?action=pos_customers','customer','', c =>
                    `${c.customer_name} · ${c.mobile || c.customer_code || ''}`);
            }
        } catch(error) {
            feedback('Line Master: ' + error.message, 'warning');
        }
    }
    async function loadSalesEmployees() {
        try {
            const response=await App.api('api/sales.php?action=pos_employees');
            const data=response?.data||{};
            state.salesEmployees=Array.isArray(data.employees)?data.employees:[];
            state.canChooseEmployee=Boolean(data.can_choose_employee);
            state.currentEmployeeRef=String(data.current_employee_ref||'');
            $('salesEmployeeField').hidden=!state.canChooseEmployee;
            const previous=$('salesEmployee').value;
            const options=state.salesEmployees.map(e=>({value:e.ref,text:e.name}));
            selectOptions('salesEmployee',options,
                options.some(e=>e.value===previous)?previous:state.currentEmployeeRef);
            $('salesEmployee').disabled=!state.canChooseEmployee;
        } catch(error) {
            feedback('Employee list: '+error.message,'error');
            $('salesEmployeeField').hidden=true;
            state.canChooseEmployee=false;
        }
    }
    function changeSalesEmployee() {
        if(!state.canChooseEmployee)return;
        if(state.editMode)state.salespersonChanged=true;
        const selected=state.salesEmployees.find(e=>e.ref===$('salesEmployee').value);
        if(!selected)return;
        const lineId=Number(selected.line_id)||0;
        // Selecting a line-assigned employee defaults the filter to their line.
        // Admin may still switch to All Lines to search the whole branch.
        if(lineId>0 && state.businessLines.some(l=>Number(l.id)===lineId)){
            selectValue('lineSearch',String(lineId));
            changeLineSelection();
        }
    }
    function changeLineSelection() {
        if (!state.canChooseLine && state.businessLines.length>1 && !state.editMode) {
            feedback('You do not have permission to choose a Sales line.', 'warning');
            return;
        }
        const selectedLine = Number($('lineSearch').value) || 0;
        if (state.selectedCustomer && selectedLine && Number(state.selectedCustomer.line_id) !== selectedLine) {
            // Route through the normal customer switch so inherited discounts,
            // pending async lookups and credit cannot leak across accounts.
            selectValue('customerSearch', '');
            updateCustomerSelection();
        }
        // Line is a strict filter for Customer Master search/results.
        searchMaster('customerSearch','api/sales.php?action=pos_customers','customer','', c =>
            `${c.customer_name} · ${c.mobile || c.customer_code || ''}`);
    }

    function creditAmountBlock(){
        const st=state.overdueStatus;
        if(state.editMode || !state.overdueVerified || !st?.credit_limit_applies || state.documentType<3)return null;
        const totals=getTotals();
        const invoiceDue=Math.max(0,state.documentType===3?totals.grand:totals.balance);
        // A Sales Bill reserves full value; a posted invoice reserves only
        // its balance after newly-entered Cash/UPI/Bank/Credit settlements.
        const projected=Number(st.credit_used||0)+invoiceDue;
        return invoiceDue>.005 && projected>Number(st.credit_limit||0)+.005
            ? {invoiceDue,projected,excess:projected-Number(st.credit_limit||0)} : null;
    }
    function creditDaysGateActive(){
        return !state.editMode && state.documentType>=3 && !!state.selectedCustomer &&
            (state.overdueLoading || !state.overdueVerified || !!state.overdueStatus?.blocked || !!creditAmountBlock());
    }
    function syncCreditDaysGate(){
        const gate=creditDaysGateActive();
        const notice=$('salesCreditDaysNotice');
        const customer=state.selectedCustomer;
        const blocked=!!state.overdueStatus?.blocked;
        const amountBlock=creditAmountBlock();
        $('recheckCreditDays').disabled=state.overdueLoading;
        notice.hidden=!customer || state.editMode || state.documentType<3 || (!gate && !blocked);
        notice.classList.toggle('is-checking',!blocked && !amountBlock);
        if(!notice.hidden){
            if(blocked){
                const st=state.overdueStatus;
                $('salesCreditDaysMessage').textContent=`Billing blocked: ${st.overdue_invoice_count} overdue unpaid invoice(s), ${rupees(st.overdue_amount)} remaining. Oldest: ${st.oldest_invoice_no||'Invoice'} due ${st.oldest_due_date}. Credit days: ${st.credit_days}. Credit limit: ${st.credit_limit_applies?rupees(st.credit_limit):'Not set'}; used: ${rupees(st.credit_used)}. Receive and allocate overdue payments before creating a new Sales bill.`;
            }else if(amountBlock){
                const st=state.overdueStatus;
                $('salesCreditDaysMessage').textContent=`Billing blocked: Credit limit ${rupees(st.credit_limit)}; used ${rupees(st.credit_used)}; available ${rupees(st.credit_available)}. This bill needs ${rupees(amountBlock.invoiceDue)} credit, exceeding the limit by ${rupees(amountBlock.excess)}. Reduce the bill or collect and allocate payment. Credit days: ${st.credit_days}.`;
            }else if(state.overdueError){
                $('salesCreditDaysMessage').textContent='Customer credit days could not be verified. Billing is disabled until the check succeeds.';
            }else $('salesCreditDaysMessage').textContent='Checking customer credit days before billing…';
        }
        // Apply the credit gate without overriding permission/posted-state flags.
        const baseDisabled=Boolean(state.saving || $('postOnly').dataset.posted);
        const mayPost=state.documentType>=4 ? can('post') : can('save_draft');
        if(!state.editMode){
            const pricingPending=batchPreviewRequired()&&!verifiedBatchPreview()?.batch_preview_key;
            $('postOnly').disabled=gate || pricingPending || baseDisabled || !mayPost;
            $('savePrint').disabled=gate || pricingPending || baseDisabled || !mayPost || !can('print');
            $('saveDraft').disabled=gate || state.saving || Boolean($('saveDraft').dataset.posted) || !can('save_draft');
        }
    }
    async function loadCustomerCreditDays(customer){
        const serial=++state.overdueRequestId;
        state.overdueStatus=null;
        state.overdueVerified=false;
        state.overdueError='';
        state.overdueLoading=!!customer;
        syncCreditDaysGate();
        if(!customer)return;
        try{
            const result=await App.api('api/sales.php?action=credit_days_status&customer_ref='+encodeURIComponent(customer.ref));
            if(serial!==state.overdueRequestId || state.selectedCustomer!==customer)return;
            state.overdueStatus=result?.data||null;
            state.overdueVerified=!!state.overdueStatus;
            state.overdueLoading=false;
            if(!state.overdueVerified)throw new Error('Invalid credit status response.');
            updateCustomerStatus();
            syncCreditDaysGate();
            if(state.overdueStatus.blocked && !state.editMode && state.documentType>=3){
                feedback('Customer billing blocked: '+rupees(state.overdueStatus.overdue_amount)+' overdue. Clear overdue invoice payments first.','error');
            }
        }catch(error){
            if(serial!==state.overdueRequestId || state.selectedCustomer!==customer)return;
            state.overdueError=error.message||'Unknown error';
            state.overdueVerified=false;
            state.overdueLoading=false;
            syncCreditDaysGate();
            feedback('Credit days check failed: '+state.overdueError,'error');
        }
    }
    function updateCustomerStatus() {
        const c=state.selectedCustomer;
        const status=state.overdueVerified ? state.overdueStatus : null;
        const creditDetails=status
            ? (Number(status.credit_restriction ?? 1) === 0
                ? ' · Credit Restriction: No · Used: '+rupees(status.credit_used)
                : ' · Credit Days: '+status.credit_days+' · Credit Limit: '+(status.credit_limit_applies ? rupees(status.credit_limit) : 'Not set')+
                  (status.credit_limit_applies ? ' · Used: '+rupees(status.credit_used)+' · Available: '+rupees(status.credit_available) : ''))
            : '';
        $('customerInfo').textContent=c ? creditDetails.replace(/^ · /,'') : '';
        const walkin=Boolean(c && String(c.customer_code||'').startsWith('WALKIN-L'));
        $('creditApplied').disabled=walkin || !can('customer_credit') || !can('allocate_payment') || !state.creditVerified || !state.creditAvailable;
        $('creditNote').textContent=state.creditVerified
            ? `Available credit: ${rupees(state.creditAvailable)} · Return credit: ${rupees(state.returnCreditAvailable||0)}`
            : 'Checking available credit…';
    }
    function addressFromCustomer(customer) {
        if (!customer) return '';
        return [customer.address_line1, customer.address_line2, customer.city,
                customer.state_name, customer.pincode].filter(Boolean).join(', ');
    }
    // Reuse only the last SAVED discounts for this customer. Unposted drafts,
    // other customers and permission-restricted fields are never consulted.
    function customerDiscountAllowed(c){
        return Boolean(c && c.ref && !String(c.customer_code||'').startsWith('WALKIN-L') &&
            can('apply_discount') && !state.editMode);
    }
    async function loadOverallCustomerDiscount(customer, serial){
        if(!customerDiscountAllowed(customer) || !can('overall_discount') || state.overallDiscountTouched) return;
        try {
            const res=await App.api('api/sales.php?action=discount_defaults&customer_ref='+encodeURIComponent(customer.ref));
            if(state.discountRequestSerial!==serial || state.selectedCustomer!==customer ||
                state.overallDiscountTouched || state.editMode) return;
            const last=res?.data?.overall;
            if(last && [1,2].includes(Number(last.type)) && Number.isFinite(Number(last.value)) && Number(last.value)>=0){
                selectValue('overallType',String(Number(last.type)));
                $('overallValue').value=Number(last.value).toFixed(2);
                recalculate();
            }
        }catch(e){ feedback('Previous overall discount unavailable: '+e.message,'warning'); }
    }
    async function loadCustomerProductDiscount(line,customer,serial){
        if(!customerDiscountAllowed(customer) || !can('product_discount') || !line || line.discountTouched) return;
        const lineId=line.localId;
        const productRef=String(line.product?.ref||'');
        if(!productRef)return;
        try {
            const url='api/sales.php?action=discount_defaults&customer_ref='+encodeURIComponent(customer.ref)+
                '&product_ref='+encodeURIComponent(productRef);
            const res=await App.api(url);
            if(state.discountRequestSerial!==serial || state.selectedCustomer!==customer ||
                state.editMode || line.discountTouched || !state.lines.some(x=>x===line && x.localId===lineId) ||
                String(line.product?.ref||'')!==productRef) return;
            const last=res?.data?.product;
            if(last && [1,2].includes(Number(last.type)) && Number.isFinite(Number(last.value)) && Number(last.value)>=0){
                line.discountType=Number(last.type);
                line.discountValue=Number(Number(last.value).toFixed(2));
                // Update only the discount cells: don't interrupt rate/quantity typing.
                const row=document.querySelector('#itemRows tr[data-line="'+lineId+'"]');
                const valueInput=row?.querySelector('[data-field="discountValue"]');
                if(valueInput)valueInput.value=String(line.discountValue);
                const typeSelect=row?.querySelector('select[data-field="discountType"]');
                if(typeSelect){typeSelect.value=String(line.discountType);typeSelect._globalSelect?.refresh();}
                recalculate();
            }
        }catch(e){feedback('Previous product discount unavailable: '+e.message,'warning');}
    }
    function updateCustomerSelection() {
        const c=lookup.customer.get($('customerSearch').value) || null;
        const priorRef=String(state.selectedCustomer?.ref||'');
        state.selectedCustomer=c;
        const changedCustomer=priorRef!==String(c?.ref||'');
        if(changedCustomer){state.insightCache.clear();state.insightPending.clear();}
        const discountSerial=++state.discountRequestSerial;
        if(changedCustomer && !state.editMode){
            // A manual discount entered for the PREVIOUS customer must not leak
            // to another account. Pre-customer manual entries remain untouched.
            if(state.overallDiscountOwnerRef && state.overallDiscountOwnerRef===priorRef){
                state.overallDiscountTouched=false;state.overallDiscountOwnerRef=null;
            }
            if(!state.overallDiscountTouched){selectValue('overallType','1');$('overallValue').value='0.00';}
            for(const line of state.lines){
                if(line.discountOwnerRef && line.discountOwnerRef===priorRef){
                    line.discountTouched=false;line.discountOwnerRef=null;
                }
                if(!line.discountTouched){line.discountType=1;line.discountValue=0;}
            }
            renderItems();
        }
        $('customerAddress').value=addressFromCustomer(c);
        if(c && c.line_id) selectValue('lineSearch', String(c.line_id));
        // If customer changes, its previous owner's credit must never follow to the new customer.
        if(state.editMode){originalCreditApplied=0;state.editCreditBase=0;}
        else autoApplyCustomerCredit = true;
        // This is a Customer Master relationship, never a customer-state or GSTIN lookup.
        selectValue('salesType',c ? String(c.sales_type_id||'') : '');
        state.creditVerified=false;state.creditAvailable=0;state.returnCreditAvailable=0;$('creditApplied').value='0.00';
        updateCustomerStatus();refreshRates();recalculate();
        loadCustomerCreditDays(c);
        if(c && can('customer_credit') && !String(c.customer_code||'').startsWith('WALKIN-L'))loadCredit(c);
        if(customerDiscountAllowed(c)){
            loadOverallCustomerDiscount(c,discountSerial);
            state.lines.forEach(line=>loadCustomerProductDiscount(line,c,discountSerial));
        }
    }
    async function loadCredit(customer) {
        try {
            const response = await App.api('api/sales.php?action=credit&customer_ref=' + encodeURIComponent(customer.ref));
            if (state.selectedCustomer !== customer) return;
            state.creditAvailable = validNonnegative(response.data.available_credit) + (state.editMode ? validNonnegative(state.editCreditBase) : 0);
            state.returnCreditAvailable = validNonnegative(response.data.available_return_credit);
            state.creditVerified = true;
            updateCustomerStatus();
            recalculate();
        } catch (e) {
            if (state.selectedCustomer !== customer) return;
            state.creditVerified = false;
            state.returnCreditAvailable = 0;
            updateCustomerStatus();
            feedback('Return credit could not be verified: ' + e.message, 'warning');
        }
    }
    let quickProductAccess=false,quickProductBranch=0,quickProductEpoch=0,quickProductBusy=false,quickProductSaved=null,quickProductName='';
    let verifiedProductSearch=null;
    async function loadSalesQuickProductPermission(){
        try{const d=(await App.api('api/products.php?options=1')).data||{};
            quickProductAccess=hasAction(d.allowed_actions,2);quickProductBranch=Number(d.branch_id)||0;
            const widget=globalFor('productSearch');if(widget?.isOpen)widget.open(widget.input.value);
        }catch(_){quickProductAccess=false;}
    }
    function canQuickProduct(query){
        return quickProductAccess&&quickProductBranch>0&&can('add_product')&&!state.editMode&&!state.saving&&!$('savePrint').dataset.posted&&!$('quickProductDialog').open
            &&verifiedProductSearch!==null&&verifiedProductSearch===String(query||'').trim();
    }
    function quickProductStatus(message,retry=false){$('quickProductMessage').textContent=message;$('quickProductStatus').hidden=!message;$('quickProductRetry').hidden=!retry;}
    function quickProductLock(value){quickProductBusy=value;$('quickProductClose').disabled=value;}
    async function loadQuickProduct(){
        const epoch=++quickProductEpoch,dialog=$('quickProductDialog'),frame=$('quickProductFrame');
        quickProductStatus('Loading Product Master…');frame.hidden=true;
        try{const response=await fetch(new URL('product-form.php?purchase_quick_add=1',location.href),{credentials:'same-origin',redirect:'error',cache:'no-store'});
            if(!response.ok)throw new Error('Product Master HTTP '+response.status);
            const html=await response.text();if(!html.includes('name="distributor-product-quick-add" content="1"'))throw new Error('Install the latest Purchase Quick Add Product update first.');
            if(epoch!==quickProductEpoch||!dialog.open)return;frame.srcdoc=html;frame.hidden=false;
        }catch(e){if(epoch===quickProductEpoch&&dialog.open)quickProductStatus(e.message||'Product Master unavailable.',true);}
    }
    async function refreshQuickProduct(){
        if(quickProductBusy||!quickProductSaved)return;quickProductLock(true);quickProductStatus('Product saved. Refreshing Sales Entry…');
        const epoch=quickProductEpoch,saved=quickProductSaved;
        try{const access=(await App.api('api/products.php?options=1')).data||{};
            if(Number(access.branch_id)!==quickProductBranch)throw new Error('Active branch changed. Reopen Sales Entry.');
            const code=String(saved.product_code||'').trim();if(!code)throw new Error('Saved product code missing.');
            const records=await rowsFrom('api/products.php'+params(code,65));
            if(epoch!==quickProductEpoch||!$('quickProductDialog').open)return;
            const product=records.find(x=>Number(x.status)===1&&String(x.product_code||'').toLowerCase()===code.toLowerCase());
            if(!product)throw new Error('Saved product not visible in this branch.');
            if($('savePrint').dataset.posted||state.saving||state.editMode)throw new Error('Sales Entry is no longer editable.');
            ++productRequestSerial;lookup.product.set(String(product.ref||product.id),product);
            globalFor('productSearch').addOption({value:String(product.ref||product.id),text:product.product_name+' · '+product.product_code},false);
            quickProductLock(false);$('quickProductDialog').close();addProduct(product);
            feedback('Product created. Stock is zero until a purchase or valid opening stock is recorded.','success');
        }catch(e){if(epoch===quickProductEpoch&&$('quickProductDialog').open){quickProductLock(false);quickProductStatus((e.message||'Refresh failed.')+' Product already saved; retry refresh, not creation.',true);}}
    }
    function initSalesQuickProduct(){
        const dialog=$('quickProductDialog'),frame=$('quickProductFrame');
        $('productSearch').addEventListener('global-select:create',event=>{
            const query=String(event.detail?.query||'').trim();if(!canQuickProduct(query))return;
            quickProductName=query;quickProductSaved=null;dialog.showModal();loadQuickProduct();
        });
        $('quickProductClose').addEventListener('click',()=>{if(!quickProductBusy)dialog.close();});
        $('quickProductRetry').addEventListener('click',()=>quickProductSaved?refreshQuickProduct():loadQuickProduct());
        dialog.addEventListener('cancel',event=>{if(quickProductBusy)event.preventDefault();});
        dialog.addEventListener('close',()=>{++quickProductEpoch;quickProductSaved=null;quickProductName='';quickProductLock(false);frame.hidden=true;frame.removeAttribute('srcdoc');frame.src='about:blank';});
        window.addEventListener('message',event=>{
            const msg=event.data;if(!dialog.open||event.origin!==location.origin||event.source!==frame.contentWindow||msg?.channel!=='distributor:quick-product')return;
            if(msg.type==='ready'){
                if(Number(msg.branch_id)!==quickProductBranch){frame.hidden=true;quickProductStatus('Active branch changed. Reopen Sales Entry.');return;}
                quickProductStatus('');frame.contentWindow.postMessage({channel:'distributor:quick-product',type:'prefill',name:quickProductName,branch_id:quickProductBranch},location.origin);
            }else if(msg.type==='error'){quickProductLock(false);quickProductStatus(String(msg.message||'Product Master unavailable.'),true);}
            else if(msg.type==='busy'&&!quickProductSaved)quickProductLock(msg.busy===true);
            else if(msg.type==='cancel'&&!quickProductBusy)dialog.close();
            else if(msg.type==='saved'&&!quickProductSaved){quickProductSaved={product_code:String(msg.product_code||''),ref:String(msg.ref||'')};quickProductLock(false);frame.hidden=true;refreshQuickProduct();}
        });
    }
    function selectProductFromGlobal() {
        const key=$('productSearch').value;
        const p=lookup.product.get(key);
        if(!p)return;
        addProduct(p);
    }
    // A customer's Sales Type is authoritative even when the master dropdown
    // is hidden for cashiers or its options have not finished loading.
    function selectedPricingType(){
        if(!state.selectedCustomer?.ref)return 0;
        const own=Number(state.selectedCustomer.sales_type_id||0);
        const chosen=Number($('salesType').value||0);
        const id=(can('sales_type_edit')||state.editMode)&&chosen>0?chosen:own;
        return Number.isSafeInteger(id)&&id>0?id:0;
    }
    function hasPricingContext(){return selectedPricingType()>0;}
    function awaitingSalesType(){return !state.selectedCustomer?.ref?'Select customer first':'Select Sales Type';}
    // Never seed an automatic Sales line with an unverified Product Master rate.
    // product_insights and the full allocation preview resolve the authoritative rate.
    function refreshRates(){
        if (state.editMode) return; // Posted/historical edits must keep their rate.
        state.lines.forEach(l=>{if(l.autoRate)l.rate=0;});
        renderItems();
        recalculate();
    }
    async function loadBatchesForProduct(p, force=false) {
        if (!p || !Number(p.track_batch) || !p.ref || (!can('batch_edit') && !state.editMode)) return;
        const key=String(p.ref);
        if (!force && state.batchOptionsByProduct[key]) return;
        if (state.batchLoadPending[key]) return state.batchLoadPending[key];
        const request=(async () => {
            try {
                const response=await App.api('api/sales.php?action='+(state.editMode?'edit_batches':'batches')+'&product_ref='+encodeURIComponent(key));
                const rows=response?.data?.batches;
                if (!Array.isArray(rows)) throw new Error('Invalid batch lookup response.');
                state.batchOptionsByProduct[key]=rows;
                // Bind old saved drafts by their original batch number, if uniquely found.
                state.lines.forEach(line => {
                    if (line.product.ref!==key || line.batchRef || !line.batch) return;
                    const found=rows.filter(b=>b.batch_no===line.batch);
                    if(found.length===1) line.batchRef=found[0].ref;
                    else {
                        line.batch=''; // Never silently post an unavailable legacy batch.
                        feedback('An old saved batch is unavailable. Select a current batch or Auto (FEFO).','warning');
                    }
                });
                renderItems();
            } catch(error) {
                feedback('Batch lookup failed for '+p.product_name+': '+error.message,'warning');
            } finally {
                delete state.batchLoadPending[key];
            }
        })();
        state.batchLoadPending[key]=request;
        return request;
    }
    function batchDropdown(line) {
        const p=line.product;
        if(!Number(p.track_batch)) return '<span class="sales-placeholder">Auto (purchase stock)</span>';
        if(!can('batch_edit') && !state.editMode) return '<span class="sales-placeholder">Auto (FEFO)</span>';
        const rows=state.batchOptionsByProduct[String(p.ref)];
        if(!rows) return '<select class="sales-table-input" disabled aria-label="Loading batches"><option>Loading batches…</option></select>';
        const selected=line.batchRef || '';
        let html='<select class="sales-table-input sales-batch-select" data-field="batchRef" data-global-select data-placeholder="Auto (FEFO)" aria-label="Select stock batch">';
        html+='<option value="">Auto (FEFO)</option>';
        for(const b of rows){
            const amount=number(b.stock_qty).toLocaleString('en-IN',{maximumFractionDigits:3});
            const unit=p.secondary_unit_symbol||p.secondary_unit_name||p.primary_unit_symbol||p.primary_unit_name||'qty';
            const label=String(b.batch_no)+' · '+amount+' '+unit+(b.expiry_date?' · Exp '+b.expiry_date:'');
            html+='<option value="'+esc(b.ref)+'"'+(selected===b.ref?' selected':'')+'>'+esc(label)+'</option>';
        }
        if(selected && !rows.some(b=>b.ref===selected)){
            html+='<option selected disabled value="'+esc(selected)+'">Previous batch unavailable — select another</option>';
        }
        return html+'</select>';
    }
    // Customer GlobalSelect "Add" uses the full existing Customer Master API.
    // No create permission is inferred from Sales permissions: Customer Master
    // must grant Create; POST validates the same right server-side.
    function hasAction(actions, id){
        if(Array.isArray(actions)) return actions.some(a=>Number(a)===id || Number(a?.id||a?.action_id)===id);
        if(actions && typeof actions==='object') return Boolean(actions[id] || actions[String(id)] || actions.create && id===2);
        return false;
    }
    async function loadCustomerCreatePermission(){
        state.canCreateCustomer=false;
        state.customerOptions=null;
        try {
            const response=await App.api('api/customers.php?options=1');
            const payload=response?.data||{};
            state.customerOptions=payload;
            state.canCreateCustomer=hasAction(payload.allowed_actions,2);
        } catch(_) {
            // Customer List View may be restricted; Sales customer search is
            // independent and remains available without Customer Master access.
        }
        const widget=globalFor('customerSearch');
        if(widget && widget.isOpen) widget.render(widget.input.value);
    }
    const customerGstStates = [
        ['01','Jammu and Kashmir'],['02','Himachal Pradesh'],['03','Punjab'],['04','Chandigarh'],
        ['05','Uttarakhand'],['06','Haryana'],['07','Delhi'],['08','Rajasthan'],['09','Uttar Pradesh'],
        ['10','Bihar'],['11','Sikkim'],['12','Arunachal Pradesh'],['13','Nagaland'],['14','Manipur'],
        ['15','Mizoram'],['16','Tripura'],['17','Meghalaya'],['18','Assam'],['19','West Bengal'],
        ['20','Jharkhand'],['21','Odisha'],['22','Chhattisgarh'],['23','Madhya Pradesh'],
        ['24','Gujarat'],['26','Dadra and Nagar Haveli and Daman and Diu'],['27','Maharashtra'],
        ['29','Karnataka'],['30','Goa'],['31','Lakshadweep'],['32','Kerala'],['33','Tamil Nadu'],
        ['34','Puducherry'],['35','Andaman and Nicobar Islands'],['36','Telangana'],
        ['37','Andhra Pradesh'],['38','Ladakh'],['97','Other Territory'],['99','Other Country']
    ];
    function updateNewCustomerState(){
        const selected=$('newCustomerState').selectedOptions[0];
        $('newCustomerStateCode').value=$('newCustomerState').value;
        $('newCustomerStateName').value=selected?.dataset?.name||'';
    }
    function initCustomerModal(){
        const stateSelector=$('newCustomerState');
        customerGstStates.forEach(([code,name])=>{
            const option=new Option(name+' ('+code+')',code);option.dataset.name=name;
            stateSelector.add(option);
        });
        stateSelector.addEventListener('change',updateNewCustomerState);
        ['newCustomerType','newCustomerLine'].forEach(id=>{
            const el=$(id);
            GlobalSelect.init(el,{
                placeholder:el.dataset.placeholder||'Select',
                ...(id==='newCustomerLine'?{
                    allowCreate:()=>state.canQuickAddLine&&!state.lineCreationPending&&!state.customerSaving&&!state.editMode,
                    createLabel:value=>'+ Add new Distribution Line "'+value+'"'
                }:{})
            });
            if(el._globalSelect){el._globalSelect.panel.style.zIndex='2147483005';}
        });
    }
    // Same inline GlobalSelect Quick Add as Customer Master: the typed name is
    // saved directly, without showing a second Line modal / SweetAlert.
    // Permission and branch validation are enforced by api/lines.php.
    async function quickCreateDistributionLine(prefill, source){
        if(!state.canQuickAddLine || state.editMode){
            feedback('Line Master Create permission is required.','warning');
            return;
        }
        if(state.lineCreationPending)return;
        const name=String(prefill||'').trim();
        if(!name || name.length>120){
            feedback('Enter a Distribution Line name (maximum 120 characters).','warning');
            return;
        }
        const existing=state.businessLines.find(line=>
            String(line.line_name||'').trim().toLocaleLowerCase()===name.toLocaleLowerCase());
        if(existing){
            const id=String(existing.id);
            if(source==='modal')selectValue('newCustomerLine',id);
            else {selectValue('lineSearch',id);changeLineSelection();}
            feedback('Existing Distribution Line selected.','info');
            return;
        }
        state.lineCreationPending=true;
        try{
            const response=await App.api('api/lines.php',{
                method:'POST',body:{line_name:name,sort_order:0,status:1}
            });
            const id=Number(response?.data?.record?.id||0);
            if(id<=0)throw new Error('Line saved but its ID was not returned.');
            await loadBusinessLines();
            if(!state.businessLines.some(line=>Number(line.id)===id))
                throw new Error('Line created, but this login is not authorized to select it.');
            if(source==='modal'){
                const choices=state.businessLines.map(line=>({
                    value:String(line.id),text:line.line_name+(line.line_code?' · '+line.line_code:'')
                }));
                modalChoices('newCustomerLine',choices,String(id));
            } else {
                selectValue('lineSearch',String(id));
                changeLineSelection();
            }
            feedback('Distribution Line "'+name+'" created and selected.','success');
        }catch(error){
            feedback('Distribution Line not saved: '+error.message,'error');
        }finally{
            state.lineCreationPending=false;
        }
    }
    function modalChoices(id,items,selected){
        const widget=globalFor(id);
        if(widget)widget.setOptions(items,selected||'');
    }
    function openCustomerModal(prefill){
        if(!state.canCreateCustomer){feedback('Customer Master Create permission is required.','warning');return;}
        const form=$('salesCustomerCreateForm');
        form.reset();
        form.querySelectorAll('.is-invalid').forEach(x=>x.classList.remove('is-invalid'));
        const text=String(prefill||'').trim();
        if(/^[6-9][0-9]{9}$/.test(text))$('newCustomerMobile').value=text;
        else $('newCustomerName').value=text.slice(0,150);
        const types=(state.customerOptions?.sales_types||[]).map(x=>({value:String(x.id),text:x.seller_type_name}));
        const typeChoices=types.length?types:state.salesTypes.map(x=>({value:String(x.id),text:x.seller_type_name}));
        const chosenType=$('salesType').value||state.selectedCustomer?.sales_type_id|| (typeChoices.length===1?typeChoices[0].value:'');
        modalChoices('newCustomerType',typeChoices,String(chosenType));
        const authorizedIds=new Set(state.businessLines.map(x=>String(x.id)));
        const lines=state.businessLines
            .filter(x=>authorizedIds.has(String(x.id)))
            .map(x=>({value:String(x.id),text:x.line_name+(x.line_code?' · '+x.line_code:'')}));
        const selectedLine=$('lineSearch').value || (lines.length===1?lines[0].value:'');
        modalChoices('newCustomerLine',lines,String(selectedLine));
        const initialState=String(state.customerOptions?.branch?.state_code||'');
        stateSelectorValue(initialState);
        state.customerModalFocus=document.activeElement;
        state.customerModalPreviousOverflow=document.body.style.overflow;
        const modal=$('salesCustomerModal');
        modal.hidden=false;modal.setAttribute('aria-hidden','false');
        document.body.style.overflow='hidden';
        // GlobalSelect moved its panel to document.body, above the modal.
        requestAnimationFrame(()=>$(/^[6-9][0-9]{9}$/.test(text)?'newCustomerName':'newCustomerMobile').focus());
    }
    function stateSelectorValue(code){
        const control=$('newCustomerState');
        const valid=customerGstStates.some(x=>x[0]===String(code));
        control.value=valid?String(code):'';
        updateNewCustomerState();
    }
    function closeCustomerModal(restoreFocus=true){
        if(state.customerSaving)return;
        const modal=$('salesCustomerModal');
        modal.hidden=true;modal.setAttribute('aria-hidden','true');
        document.body.style.overflow=state.customerModalPreviousOverflow||'';
        ['newCustomerType','newCustomerLine'].forEach(id=>globalFor(id)?.close(false));
        if(restoreFocus && state.customerModalFocus?.isConnected)state.customerModalFocus.focus();
    }
    function validateNewCustomer(form){
        const name=String(form.elements.customer_name.value||'').trim();
        const mobile=String(form.elements.mobile.value||'').trim();
        const line=String(form.elements.line_id.value||'');
        const type=String(form.elements.sales_type_id.value||'');
        const stateCode=String(form.elements.state_code.value||'');
        const checks=[
            [!name,'newCustomerName','Enter Customer Name.'],
            [!/^[6-9][0-9]{9}$/.test(mobile),'newCustomerMobile','Enter a valid 10-digit mobile number.'],
            [!type,'newCustomerType','Select Sales Type.'],
            [!line,'newCustomerLine','Select Distribution Line.'],
            [!stateCode,'newCustomerState','Select State / UT.'],
            [Boolean(form.elements.gstin.value.trim()) && !/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/.test(form.elements.gstin.value.trim().toUpperCase()),'newCustomerGstin','Enter a valid GSTIN.'],
            [Boolean(form.elements.gstin.value.trim()) && form.elements.gstin.value.trim().slice(0,2)!==stateCode,'newCustomerGstin','GSTIN state code must match State / UT.']
        ];
        const failed=checks.find(x=>x[0]);
        if(failed){const w=globalFor(failed[1]);if(w)w.focus();else $(failed[1]).focus();feedback(failed[2],'warning');return false;}
        return true;
    }
    async function saveNewSalesCustomer(event){
        event.preventDefault();
        const form=$('salesCustomerCreateForm');
        if(state.customerSaving || !state.canCreateCustomer)return;
        form.querySelectorAll('.is-invalid').forEach(x=>x.classList.remove('is-invalid'));
        if(!validateNewCustomer(form))return;
        const payload=Object.fromEntries(new FormData(form).entries());
        payload.gstin=String(payload.gstin||'').trim().toUpperCase();
        const button=$('saveSalesCustomer');
        button.disabled=true;state.customerSaving=true;
        try {
            const response=await App.api('api/customers.php',{method:'POST',body:payload});
            const customer=response?.data?.customer;
            if(!customer?.ref)throw new Error('Customer was saved but could not be selected. Search for the new customer.');
            // A new customer is selected only within the employee's authorized
            // branch and line; the API independently checks both permissions.
            const line=String(customer.line_id||'');
            if(line && $('lineSearch').value!==line)selectValue('lineSearch',line);
            const ref=String(customer.ref);
            lookup.customer.set(ref,customer);
            const choices=Array.from($('customerSearch').options)
                .filter(option=>option.value && option.value!==ref)
                .map(option=>({value:option.value,text:option.textContent}));
            choices.unshift({value:ref,text:customer.customer_name+' · '+(customer.mobile||customer.customer_code||'')});
            selectOptions('customerSearch',choices,ref);
            state.customerSaving=false;
            closeCustomerModal(false);
            updateCustomerSelection();
            feedback('Customer created and selected successfully.','success');
            if(can('add_product'))globalFor('productSearch')?.focus();
        } catch(error){
            const errs=error?.errors||{};
            Object.entries(errs).forEach(([key])=>{
                const field=Array.from(form.elements).find(x=>x.name===key);
                if(field)field.classList.add('is-invalid');
            });
            feedback('Customer not saved: '+(Object.values(errs)[0]||error.message),'error');
        } finally {state.customerSaving=false;button.disabled=false;}
    }
    function focusSelectedProductRow(localId, field=''){
        const row=Array.from($('itemRows').querySelectorAll('tr[data-line]'))
            .find(element=>Number(element.dataset.line)===Number(localId));
        if(!row)return;
        const editable=key=>row.querySelector('[data-field="'+key+'"]:not([readonly]):not([disabled])');
        const line=state.lines.find(entry=>Number(entry.localId)===Number(localId));
        // On a zero-priced product, let a cashier with Rate Override access
        // type a rate immediately; otherwise start with Primary/Secondary Qty.
        const first=field && editable(field) ||
            (line && Number(line.rate)<=0 ? editable('rate') : null) ||
            editable('primaryQty') || editable('secondaryQty') || editable('rate');
        if(!first){feedback('You do not have permission to edit this product row.','warning');return;}
        state.activeLineId=Number(localId);
        $('itemRows').querySelectorAll('tr[data-line]').forEach(tr=>{
            tr.classList.toggle('sales-row-edit-active',tr===row);
        });
        first.focus({preventScroll:true});
        if(typeof first.select==='function')first.select();
        row.scrollIntoView({block:'nearest',inline:'nearest'});
    }

    function cancelProductReplacement(){
        if(state.replaceProductLineId===null)return;
        state.replaceProductLineId=null;
        renderItems();
    }
    function openProductReplacement(localId){
        if(!requireUI('add_product'))return;
        if(state.saving || (state.editMode && !editRights?.edit)){
            feedback('This invoice cannot be edited at present.','warning');
            return;
        }
        if(!state.lines.some(line=>Number(line.localId)===Number(localId)))return;
        state.activeLineId=Number(localId);
        state.replaceProductLineId=Number(localId);
        renderItems();
        const picker=globalFor('replaceProductSearch');
        if(picker){
            picker.focus();
            // Fetch current products; typing refreshes the results as usual.
            searchMaster('replaceProductSearch','api/products.php','product','',
                p=>`${p.product_name} · ${p.product_code} · ${p.base_unit_name || p.primary_unit_name || ''}`);
        }
    }
    function replaceCartProduct(localId,p){
        if(!requireUI('add_product'))return;
        const line=state.lines.find(x=>Number(x.localId)===Number(localId));
        if(!line || !p)return;
        // Prevent hidden duplicates and never alter another cart row implicitly.
        if(state.lines.some(x=>x!==line && Number(x.product.id)===Number(p.id))){
            feedback('This product is already in another row. Edit its quantity there.','warning');
            return;
        }
        if(Number(line.product.id)===Number(p.id)){
            cancelProductReplacement();
            return;
        }
        // A different product may have a different unit conversion / batch / GST
        // and price. Start with safe defaults rather than carrying old values.
        line.product=p;
        line.insightProductRef=p.ref;
        line.mrpChoiceKey=null;
        line.batch='';
        line.batchRef='';
        line.primaryQty=1;
        line.secondaryQty=0;
        line.quantityMode=state.quantityMode;
        line.rate=0;
        line.autoRate=true;
        line.saleTaxType=Number(p.sale_tax_type)===1?1:2;
        line.discountType=1;
        line.discountValue=0;
        line.discountTouched=false;
        delete line.discountOwnerRef;
        state.insightCache.delete(insightKey(line));state.insightPending.delete(insightKey(line));
        state.replaceProductLineId=null;
        state.activeLineId=Number(localId);
        renderItems();
        recalculate();
        loadBatchesForProduct(p);
        // The initial rate is intentionally pending until the stock quote returns.
        const customer=state.selectedCustomer;
        if(customerDiscountAllowed(customer))loadCustomerProductDiscount(line,customer,state.discountRequestSerial);
        requestAnimationFrame(()=>focusSelectedProductRow(localId));
    }
    function bindProductReplacementPicker(){
        const el=$('replaceProductSearch');
        if(!el)return;
        GlobalSelect.init(el,{placeholder:'Search replacement product...'});
        el.addEventListener('change',()=>{
            const product=lookup.product.get(el.value);
            if(product)replaceCartProduct(state.replaceProductLineId,product);
        });
        searchField('replaceProductSearch','api/products.php','product',
            p=>`${p.product_name} · ${p.product_code} · ${p.base_unit_name || p.primary_unit_name || ''}`);
    }

    function addProduct(p) {
        if (!requireUI('add_product')) return;
        // Picking the same product and same preferred batch updates a single UI line.
        const existing=state.lines.find(x=>(String(x.product.product_code||'')!==''&&String(x.product.product_code)===String(p.product_code)) && !x.batch.trim());
        let selectedLineId=existing ? existing.localId : 0;
        if(existing){if(p.secondary_unit_name||p.secondary_unit_symbol)existing.secondaryQty+=1;else existing.primaryQty+=1;feedback('Existing product quantity updated, not duplicated.');}
        else {
            const taxType=Number(p.sale_tax_type)===1?1:2;
            const resolvedRate=0;
            const line={localId:state.nextLineId++,product:p,insightProductRef:p.ref,mrpChoiceKey:null,batch:'',batchRef:'',primaryQty:1,secondaryQty:0,quantityMode:state.quantityMode,rate:resolvedRate,autoRate:true,saleTaxType:taxType,discountType:1,discountValue:0,discountTouched:false};
            state.insightCache.delete(insightKey(line));state.insightPending.delete(insightKey(line));
            state.lines.push(line);
            selectedLineId=line.localId;
            // Do not warn about a zero rate before the asynchronous stock quote.
            const customer=state.selectedCustomer;
            if(customerDiscountAllowed(customer))loadCustomerProductDiscount(line,customer,state.discountRequestSerial);
        }
        selectValue('productSearch','');
        renderItems();recalculate();loadBatchesForProduct(p);
        // GlobalSelect focuses its own search input AFTER it dispatches change.
        // Defer focus to the next frame so the selected cart row wins.
        requestAnimationFrame(()=>focusSelectedProductRow(selectedLineId));
    }
    function changeDoc(type){
        if (!requireUI(docCaps[type] || 'document_type')) return;
        state.documentType=type;
        refreshRights(); // refresh document-specific Post/Print permissions and labels
        syncCreditDaysGate();
        recalculate();
    }
    function toggleGST(){
        if (!requireUI('gst_toggle')) return;
        state.taxMode=state.taxMode?0:1;
        // GST mode changes tax only, not the customer's entered selling rate.
        // Changing Sales Type remains the only automatic pricing trigger.
        document.querySelector('.sales-topbar').dataset.taxMode = state.taxMode ? 'GST' : 'NON-GST';
        feedback('Billing mode: ' + (state.taxMode ? 'GST' : 'NON-GST') + '.');
        // Update GST cell controls in place (do not redraw rows or lose rate/quantity input focus).
        document.querySelectorAll('#itemRows tr[data-line]').forEach(row=>{
            const line=state.lines.find(item=>item.localId===Number(row.dataset.line));
            const rateField=row.querySelector('.sales-gst-rate');
            if(rateField)rateField.value=(state.taxMode && line ? number(line.product.gst_rate).toFixed(2) : '0.00')+'%';
            const rateInput=row.querySelector('[data-field="rate"]');
            if(rateInput && line?.autoRate)rateInput.value=line.rate>0?line.rate.toFixed(2):'';
            const taxSelect=row.querySelector('.sales-tax-type-select');
            if(taxSelect){
                taxSelect.disabled=!state.taxMode || !can('gst_toggle');
                if(taxSelect._globalSelect)taxSelect._globalSelect.refresh();
            }
        });
        recalculate();
    }
    function inputCell(field,value,kind='decimal',extra=''){
        const numeric=kind==='decimal' ? 'inputmode="decimal" data-validation="decimal" data-decimal-places="'+(['primaryQty','secondaryQty'].includes(field)?'3':'2')+'"' : '';
        return `<input class="sales-table-input" type="text" ${numeric} data-field="${field}" value="${esc(value)}" ${extra}>`;
    }
    // OFF only changes the meaning when BOTH P and S are entered.
    // P-only and S-only retain their existing product conversion.
    function effectivePieces(line){
        const p=validNonnegative(line.primaryQty), s=validNonnegative(line.secondaryQty);
        const conversion=number(line.product.secondary_conversion)||1;
        const mode=line.quantityMode||state.quantityMode;
        const qty=(mode==='off' && p>0 && s>0)?p*s:p*conversion+s;
        return Math.round((qty+Number.EPSILON)*1000)/1000;
    }
    function quantityModeTitle(line){
        const mode=line.quantityMode||state.quantityMode;
        return mode==='off'
            ? 'OFF: both filled = Primary × Secondary; primary alone = Primary × conversion; secondary alone = Secondary'
            : 'ON: (Primary × conversion) + Secondary';
    }
    // Product insights include a read-only first eligible purchase price; posting still revalidates all allocations.
    function offerDescription(offer){
        const type=String(offer.type||'').replaceAll('_',' ');
        const buy=number(offer.buy_qty);
        const qty=buy>0?'Buy '+buy+' · ':'';
        const val=number(offer.discount_value),pct=number(offer.discount_percent);
        const discount=pct>0?pct+'% off':val>0?rupees(val)+' off':'';
        return qty+type+(discount?' · '+discount:'')+(offer.coupon_required?' · coupon required':'');
    }
    function insightMarkup(info){
        if(!info)return '<span class="insight-hint">Checking stock, offers &amp; last purchase…</span>';
        const pieces=Number(info.stock_qty||0);
        const fmt=pieces.toLocaleString('en-IN',{maximumFractionDigits:3});
        const unit=esc(info.stock_unit||'units');
        let html='<span class="insight-stock'+(pieces<=0?' is-empty':'')+'" title="Branch available stock; validated again when posting">Stock '+esc(fmt)+' '+unit+'</span>';
        const offers=Array.isArray(info.offers)?info.offers:[];
        if(offers.length){
            const descriptions=offers.map(offerDescription);
            html+=' <span class="insight-promo" title="'+esc(descriptions.join(' | '))+'">🎁 '+esc(descriptions[0])+(offers.length>1?' (+'+(offers.length-1)+' offers)':'')+'</span>';
        }else html+=' <span class="insight-hint">No active offer</span>';
        const purchase=info.purchase;
        if(purchase){
            const formatted=/^\d{4}-\d{2}-\d{2}$/.test(purchase.date)
                ?purchase.date.slice(8)+'-'+purchase.date.slice(5,7)+'-'+purchase.date.slice(0,4):purchase.date;
            html+=' <span title="'+esc('Latest posted purchase '+purchase.number+(state.showBatchColumn!==false&&purchase.batch?' · Batch '+purchase.batch:''))+'">Last Buy '+esc(formatted)+'</span>';
            if(number(purchase.mrp)>0){
                html+=' <span class="'+(purchase.mrp_changed?'insight-mrp':'')+'" title="Latest purchase MRP; approval is required and batch must match before using it as a Sales rate">MRP '+esc(rupees(purchase.mrp)+(purchase.mrp_unit_label?' / '+purchase.mrp_unit_label:'')+(purchase.mrp_unit_legacy?' (unit assumed)':''))+(purchase.mrp_changed?' (was '+esc(rupees(purchase.previous_mrp))+')':'')+'</span>';
            }
        } else html+=' <span class="insight-hint">No posted purchase</span>';
        return html;
    }
    // Queue approvals when the cashier adds multiple products quickly; never stack popups.
    let priceQuestionQueue=Promise.resolve();
    function askToUseLatestMrp(line, insight){
        if(Number(line.product?.track_batch)===1 || insight?.has_purchase_prices || insight?.has_purchase_history)return; // Purchase-lot pricing is authoritative, even without physical batch tracking.
        const purchase=insight?.purchase;
        if(!hasPricingContext() || !purchase?.mrp_changed || state.editMode || !line || !state.lines.includes(line))return;
        const promptKey=String(purchase.purchase_key)+'|'+String(purchase.mrp);
        if(line.mrpChoiceKey===promptKey)return;
        if(!can('rate_edit')){line.mrpChoiceKey=promptKey;return;} // Show notice, keep current rate.
        const rate=number(purchase.rate_from_mrp);
        if(rate<=0){
            line.mrpChoiceKey=promptKey;
            feedback('New MRP detected for '+line.product.product_name+'. MRP unit is not configured for safe conversion; enter a Sales rate manually.','warning');
            return;
        }
        if(state.taxMode && Number(line.saleTaxType)!==1 && !can('gst_toggle')){
            line.mrpChoiceKey=promptKey;
            feedback('New MRP detected for '+line.product.product_name+'. GST Inclusive pricing permission is needed to use MRP as the billing rate.','warning');
            return;
        }
        // For batch-tracked products, the MRP belongs to the NEW PURCHASE batch.
        // Never apply that MRP to older stock selected manually or by Auto/FEFO.
        let latestBatch=null;
        if(Number(insight.track_batch)===1){
            const choices=state.batchOptionsByProduct[String(line.product.ref)];
            if(!Array.isArray(choices))return; // Recheck after loadBatchesForProduct redraws.
            latestBatch=choices.find(b=>b.batch_no===purchase.batch && number(b.stock_qty)>0 &&
                (!Number(insight.track_expiry) || (b.expiry_date && b.expiry_date >= $('invoiceDate').value)));
            if(!latestBatch)return; // Out-of-stock/expired new batch may not be billed.
            if(line.batch && line.batch!==latestBatch.batch_no)return; // Keep chosen old batch and its pricing.
            if(!can('batch_edit'))return; // Cannot force a batch without permission.
        }
        line.mrpChoiceKey=promptKey;
        const productRef=String(line.product.ref);
        priceQuestionQueue=priceQuestionQueue.then(async()=>{
            if(!state.lines.includes(line) || state.editMode || line.product.ref!==productRef)return;
            const name=String(line.product.product_name||'Product');
            const batchSuffix=latestBatch ? ' Approving will also select the new batch '+latestBatch.batch_no+'.' : '';
            const detail='Latest purchase MRP: '+rupees(purchase.mrp)+' (previous '+rupees(purchase.previous_mrp)+'). Use '+rupees(rate)+' as the new rate per Primary Unit for this row?'+batchSuffix;
            let accepted=false;
            if(window.Swal && typeof Swal.fire==='function'){
                const result=await Swal.fire({icon:'question',title:'New purchase MRP detected',
                    text:name+' — '+detail,showCancelButton:true,confirmButtonText:'Use new MRP',
                    cancelButtonText:'Keep current rate',reverseButtons:true,focusCancel:true});
                accepted=Boolean(result.isConfirmed);
            }else accepted=window.confirm(name+'\n'+detail+'\n\nOK = Use new MRP; Cancel = Keep current Sales rate.');
            if(!accepted || !state.lines.includes(line) || state.editMode || line.product.ref!==productRef)return;
            if(latestBatch){
                if(line.batch && line.batch!==latestBatch.batch_no)return;
                // Recheck the live selection if another handler changed the batch.
                const batchNow=(state.batchOptionsByProduct[productRef]||[]).find(b=>b.ref===latestBatch.ref && number(b.stock_qty)>0);
                if(!batchNow)return;
                line.batch=latestBatch.batch_no;
                line.batchRef=latestBatch.ref;
            }
            line.rate=round2(rate);line.autoRate=false;
            // MRP includes tax. Inclusive prevents adding GST a second time.
            if(state.taxMode)line.saleTaxType=1;
            renderItems();
            feedback('New MRP applied only to this Sales row'+(latestBatch?' and its matching batch':'')+'. Product Master unchanged.','success');
        }).catch(error=>feedback('MRP confirmation could not open: '+error.message,'warning'));
    }
    function insightKey(line){
        return JSON.stringify([String(line.product?.ref||''),String($('invoiceDate').value||''),selectedPricingType(),String(line.batchRef||''),String(state.selectedCustomer?.ref||'')]);
    }
    function needsPurchaseQuote(line){
        return line.autoRate!==false && !line.itemRef && hasPricingContext();
    }
    // Never display the Product Master as a confirmed rate while checking stock.
    // Once a full quantity preview arrives it is still authoritative (all lots).
    function syncInitialPurchaseRate(line){
        if(line.autoRate===false || line.itemRef)return;
        if(!needsPurchaseQuote(line)){line.rate=0;return;}
        const info=state.insightCache.get(insightKey(line));
        line.rate=info?.rate_quote && info.rate_quote.source!=='missing' ? number(info.rate_quote.rate) : 0;
    }
    function loadProductInsights(line){
        if(!line?.product?.ref || !state.permissions?.view)return;
        const key=insightKey(line);
        const holder=document.querySelector('#itemRows [data-insight="'+line.localId+'"]');
        if(holder)holder.innerHTML=insightMarkup(state.insightCache.get(key));
        if(!/^\d{4}-\d{2}-\d{2}$/.test($('invoiceDate').value))return;
        const cached=state.insightCache.get(key);
        if(cached){
            if(!state.editMode)askToUseLatestMrp(line,cached);
            return;
        }
        if(state.insightPending.has(key))return;
        const url='api/sales.php?action=product_insights&product_ref='+encodeURIComponent(line.product.ref)
            +'&date='+encodeURIComponent($('invoiceDate').value)
            +'&sales_type_id='+encodeURIComponent(String(selectedPricingType()))
            +(state.selectedCustomer?.ref?'&customer_ref='+encodeURIComponent(state.selectedCustomer.ref):'')
            +(line.batchRef?'&batch_ref='+encodeURIComponent(line.batchRef):'');
        const request=App.api(url).then(response=>{
            const data=response?.data;
            if(!data || !Object.prototype.hasOwnProperty.call(data,'stock_qty'))throw new Error('Product details were not returned.');
            // Ignore requests invalidated by a stock recheck or a new invoice.
            if(state.insightPending.get(key)!==request)return;
            state.insightCache.set(key,data);
            state.lines.filter(l=>insightKey(l)===key).forEach(l=>{
                delete l.rateQuoteErrorKey;
                const element=document.querySelector('#itemRows [data-insight="'+l.localId+'"]');
                if(element)element.innerHTML=insightMarkup(data);
                if(!state.editMode)askToUseLatestMrp(l,data);
            });
            if(state.lines.some(l=>insightKey(l)===key))recalculate();
        }).catch(e=>{
            if(state.insightPending.get(key)!==request || insightKey(line)!==key)return;
            const element=document.querySelector('#itemRows [data-insight="'+line.localId+'"]');
            if(element)element.textContent='Stock / purchase details unavailable';
            state.lines.filter(l=>insightKey(l)===key).forEach(l=>l.rateQuoteErrorKey=key);
            recalculate();
            // The full quantity preview is still independently authoritative.
        }).finally(()=>{if(state.insightPending.get(key)===request)state.insightPending.delete(key);});
        state.insightPending.set(key,request);
    }

    const expandedSalesRows = new Set();
    function renderItems(){
        const liveRowIds=new Set(state.lines.map(line=>Number(line.localId)));
        for(const id of expandedSalesRows)if(!liveRowIds.has(id))expandedSalesRows.delete(id);
        if(state.replaceProductLineId!==null && !state.lines.some(x=>Number(x.localId)===Number(state.replaceProductLineId)))
            state.replaceProductLineId=null;
        // Batch loading can redraw the cart asynchronously. Preserve the field
        // being edited rather than dropping the cashier's cursor.
        const active=document.activeElement;
        const activeRow=active?.closest?.('#itemRows tr[data-line]');
        const editing=activeRow && active?.dataset?.field
            ? {lineId:activeRow.dataset.line,field:active.dataset.field,
               start:typeof active.selectionStart==='number'?active.selectionStart:null,
               end:typeof active.selectionEnd==='number'?active.selectionEnd:null}
            : null;
        cleanupSelects($('itemRows'));
        $('itemRows').innerHTML=state.lines.map((line,index)=>{
            const p=line.product;const unit=p.base_unit_symbol||p.base_unit_name||p.primary_unit_symbol||p.primary_unit_name||'Primary';
            const second=p.secondary_unit_symbol||p.secondary_unit_name||'Secondary';
            const conversion=number(p.secondary_conversion)||1;
            const primaryLabel=esc(unit);
            const expanded=expandedSalesRows.has(Number(line.localId));
            const secondaryRate=conversion>0 ? (number(line.rate)/conversion).toFixed(4) : '0.0000';
            return `<tr data-line="${line.localId}" class="${Number(state.activeLineId)===Number(line.localId)?'sales-row-edit-active':''}${expanded?' sales-row-expanded':''}">
                <td class="sales-row-index">${index+1}</td>
                <td title="${esc(p.product_name)} · ${esc(p.product_code)} · 1 ${esc(unit)} = ${esc(conversion)} ${esc(second)}">
                    ${Number(state.replaceProductLineId)===Number(line.localId) && state.replaceProductLineId!==null ?
                        `<div class="sales-product-replacement"><select id="replaceProductSearch" data-global-select data-placeholder="Search replacement product..." aria-label="Replace this row product"><option value="">Search another product...</option></select><button type="button" class="sales-product-replacement-cancel" data-cancel-product-replace title="Cancel product replacement" aria-label="Cancel product replacement">×</button></div>` :
                        `<button type="button" class="sales-product-title sales-inline-product-edit" data-edit-product="${line.localId}" title="Click to select a different product in this row">${esc(p.product_name)}</button>`}
                    <div class="sales-product-meta">${esc(p.product_code)}${p.hsn_code?' · HSN '+esc(p.hsn_code):''} · 1 ${esc(unit)} = ${esc(conversion)} ${esc(second)}</div><div class="sales-product-insights" data-insight="${line.localId}" aria-label="Stock, schemes and latest purchase">${insightMarkup(state.insightCache.get(insightKey(line)))}</div></td>
                <td><span class="sales-detail-label">Batch</span>${batchDropdown(line)}</td>
                <td data-mobile-label="Qty (Primary / Secondary)"><div class="sales-input-group sales-qty-group" title="${esc(quantityModeTitle(line))}">
                    ${inputCell('primaryQty',line.primaryQty,'decimal','aria-label="Primary quantity" '+(!can('quantity_edit')?'readonly':''))}
                    ${inputCell('secondaryQty',line.secondaryQty,'decimal','aria-label="Secondary quantity" '+(!can('quantity_edit')?'readonly':''))}</div>
                    <small data-qty-hint="${line.localId}" style="display:block;text-align:right;white-space:nowrap;font-size:11px;opacity:.78">= ${esc(String(effectivePieces(line)))} ${esc(second)}</small></td>
                <td data-mobile-label="Rate (₹)" title="Saved Sales Type or allocated batch selling rate; product GST follows ${line.saleTaxType===1?'inclusive':'exclusive'} tax treatment. Primary: ₹${esc(line.rate.toFixed(2))} / ${primaryLabel}${p.secondary_unit_id ? ' · Secondary: ₹'+esc(secondaryRate)+' / '+esc(second) : ''}">${inputCell('rate',line.autoRate!==false && !line.itemRef && !(line.rate>0)?'':line.rate.toFixed(2),'decimal','aria-label="Rate per primary unit ('+primaryLabel+')" '+(!can('rate_edit') || (!line.itemRef&&!hasPricingContext())?'readonly':''))}</td>
                <td><span class="sales-detail-label">Discount</span><div class="sales-input-group sales-discount-group">${inputCell('discountValue',line.discountValue,'decimal','aria-label="Discount value" '+(!(can('apply_discount')&&can('product_discount'))?'readonly':''))}
                    ${can('apply_discount')&&can('product_discount') ? `<select data-field="discountType" data-global-select data-placeholder="Type" aria-label="Discount type"><option value="1" ${line.discountType===1?'selected':''}>%</option><option value="2" ${line.discountType===2?'selected':''}>Fixed</option></select>` : '<span class="sales-placeholder">%</span>'}</div></td>
                <td><span class="sales-detail-label">GST / Tax Type</span><div class="sales-input-group sales-gst-group" title="GST percentage and inclusive/exclusive pricing">
                    <input type="text" class="sales-gst-rate" value="${state.taxMode?esc(number(p.gst_rate).toFixed(2)+'%'):'0.00%'}" readonly aria-label="GST rate (from HSN Master)" title="GST rate from Product/HSN Master">
                    <select class="sales-tax-type-select" data-field="saleTaxType" data-global-select data-placeholder="Tax Type" aria-label="GST inclusive or exclusive pricing" ${(!state.taxMode||!can('gst_toggle'))?'disabled':''}>
                        <option value="2" ${Number(line.saleTaxType)===2?'selected':''}>Exclusive</option>
                        <option value="1" ${Number(line.saleTaxType)===1?'selected':''}>Inclusive</option>
                    </select>
                </div></td>
                <td data-mobile-label="Amount" class="sales-align-right sales-amount" data-line-total="${line.localId}">₹0.00</td>
                <td data-mobile-label="Margin" class="sales-margin-column sales-margin-cell" data-line-margin="${line.localId}">—</td>
                <td class="sales-row-action"><button type="button" class="sales-row-options" data-row-options="${line.localId}" aria-expanded="${expanded?'true':'false'}" aria-label="Product options for item ${index+1}" title="Product details"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/><circle cx="8" cy="7" r="2" fill="var(--ui-surface)"/><circle cx="15" cy="12" r="2" fill="var(--ui-surface)"/><circle cx="10" cy="17" r="2" fill="var(--ui-surface)"/></svg></button>${can('remove_product') ? `<button type="button" class="sales-remove-row" data-remove-line="${line.localId}" aria-label="Remove item ${index+1}">🗑</button>` : ''}</td>
            </tr>`;
        }).join('');
        document.querySelectorAll('#itemRows select[data-global-select]').forEach(el=>{
            if(el.id!=='replaceProductSearch')GlobalSelect.init(el,{placeholder:el.dataset.placeholder||'Type'});
        });
        bindProductReplacementPicker();
        if(window.Validation) Validation.init($('itemRows'));
        $('nextRowNumber').textContent=String(state.lines.length+1);
        $('productStatus').textContent=state.lines.length ? `${state.lines.length} product(s) · Qty ${state.quantityMode.toUpperCase()}: ${state.quantityMode==='off'?'P × S if both entered':'P × conversion + S'}` : 'Search a product to start.';
        // Critical: async Batch/GlobalSelect refresh redraws <tr> and resets its
        // markup to ₹0.00. Recalculate immediately after EVERY item render.
        recalculate();
        // Resolve read-only information asynchronously; do not redraw input fields.
        state.lines.forEach(loadProductInsights);
        if(editing){
            const lineRow=Array.from($('itemRows').querySelectorAll('tr[data-line]'))
                .find(row=>row.dataset.line===editing.lineId);
            const restored=Array.from(lineRow?.querySelectorAll('[data-field]')||[])
                .find(field=>field.dataset.field===editing.field && !field.disabled);
            if(restored){
                restored.focus({preventScroll:true});
                if(editing.start!==null && typeof restored.setSelectionRange==='function')
                    restored.setSelectionRange(editing.start,editing.end);
            }
        }
    }
    function discountAmount(gross,type,value){return round2(Math.min(gross, type===1?gross*validNonnegative(value)/100:validNonnegative(value)));}
    let lastProfitPreview=null,lastProfitPayload=null;
    let promotionPreview=null, promotionPreviewKey='', promotionRequestKey='', promotionFailedKey='', promotionTimer=null, promotionSeq=0;
    function promoPayload() {
        // Product/Category/Brand/All Products promotions can be previewed as
        // soon as an item is entered. Sales Type-scoped offers still require
        // a selected customer; the API enforces this independently.
        if (!state.lines.length || !$('invoiceDate').value || state.lines.some(l=>effectivePieces(l)<=0)) return null;
        if(!hasPricingContext() && state.lines.some(l=>l.autoRate!==false && !l.itemRef))return null;
        const customerRef = state.selectedCustomer?.ref || '';
        return {
            action:'promotion_preview',
            ...(customerRef ? {customer_ref:customerRef} : {}),
            document_date:$('invoiceDate').value,document_type:state.documentType,
            ...(customerRef && selectedPricingType()>0 ? {sales_type_ref:String(selectedPricingType())} : {}),
            tax_mode:state.taxMode,round_off_enabled:state.roundingEnabled?1:0,
            coupon_code:$('salesCouponCode').value.trim(),promotion_discount:'0',
            overall_discount_type:Number($('overallType').value),
            overall_discount_value:$('overallValue').value||'0',
            quantity_mode:state.quantityMode,
            ...(state.editMode && state.editRef ? {edit_ref:state.editRef} : {}),
            items:state.lines.map(l=>({product_ref:l.product.ref,
                ...(l.itemRef?{item_ref:l.itemRef}:{}),batch_pricing:l.autoRate===false?'manual':'auto',
                ...(l.batchRef?{batch_ref:l.batchRef}:{}),batch:l.batch||'',
                primary_qty:l.primaryQty,secondary_qty:l.secondaryQty,rate:l.rate,
                sale_tax_type:l.saleTaxType,discount_type:l.discountType,discount_value:l.discountValue}))
        };
    }
    // Opt-in diagnosis only. The normal App.api flow and invoice posting are unchanged.
    async function salesDebugRequest(url, body){
        const target=new URL(url,window.location.href);
        if(target.origin!==window.location.origin)throw new Error('Invalid diagnostic endpoint');
        target.searchParams.set('_pricing_debug_nonce',String(Date.now()));
        const headers={Authorization:'Bearer '+App.getToken(),Accept:'application/json'};
        const opts={method:body?'POST':'GET',headers,cache:'no-store',credentials:'same-origin',redirect:'error'};
        if(body){headers['Content-Type']='application/json';opts.body=JSON.stringify(body);}
        const response=await fetch(target,opts);
        let data;try{data=await response.json();}catch(e){data={success:false,message:'Non-JSON response; check server routing / PHP logs.'};}
        return {http_status:response.status,revision:response.headers.get('X-Sales-Pricing-Revision')||null,success:data.success===true,message:data.message||'',data:data.data||null};
    }
    async function runSalesPricingDebug(){
        const button=$('salesPricingDebug'),panel=$('salesPricingDebugPanel'),output=$('salesPricingDebugOutput');
        panel.hidden=false;button.disabled=true;output.textContent='Running read-only pricing checks…';
        const report={frontend_revision:'legacy-stock-compatible-debug-20261202',endpoint:new URL('api/sales.php',location.href).origin+new URL('api/sales.php',location.href).pathname,sales_type_id:selectedPricingType(),invoice_date:$('invoiceDate').value,quantity_mode:state.quantityMode,lines:[]};
        try{
            if(!state.lines.length||!hasPricingContext())throw new Error('Select customer, product and Sales Type first.');
            for(const line of state.lines){
                const qty=effectivePieces(line), base='api/sales.php?product_ref='+encodeURIComponent(line.product.ref)+'&date='+encodeURIComponent($('invoiceDate').value)+'&sales_type_id='+encodeURIComponent(String(selectedPricingType()))+(state.selectedCustomer?.ref?'&customer_ref='+encodeURIComponent(state.selectedCustomer.ref):'')+(line.batchRef?'&batch_ref='+encodeURIComponent(line.batchRef):'');
                const item={product:line.product.product_name||line.product.name||'Product',requested_stock_qty:qty};
                report.lines.push(item);
                try{
                    const q=await salesDebugRequest(base+'&action=product_insights');
                    item.initial_quote={http_status:q.http_status,revision:q.revision,success:q.success,message:q.message,stock_qty:q.data?.stock_qty??null,rate_quote:q.data?.rate_quote??null};
                    const trace=await salesDebugRequest(base+'&action=pricing_debug&stock_qty='+encodeURIComponent(String(qty||0.001)));
                    item.allocation_trace={http_status:trace.http_status,revision:trace.revision,success:trace.success,message:trace.message,trace:trace.data};
                }catch(e){item.error=e.message;}
            }
            const payload=promoPayload();
            if(payload){
                const r=await salesDebugRequest('api/sales.php',payload);
                report.quantity_preview={http_status:r.http_status,revision:r.revision,success:r.success,message:r.message,allocation_checked:r.data?.allocation_checked??null,items:(r.data?.items||[]).map(x=>({source_index:x.source_index,rate:x.rate,rate_source:x.rate_source,stock_qty:x.stock_qty,allocations:x.allocations}))};
            }else report.quantity_preview={message:'Enter a positive quantity on all rows.'};
        }catch(e){report.error=e.message;}
        finally{output.textContent=JSON.stringify(report,null,2);console.info('Sales pricing diagnostic',report);button.disabled=false;}
    }
    function schedulePromotionPreview(){
        const payload=promoPayload();
        const key=payload?JSON.stringify(payload):'';
        if(!payload){
            // An older, still-running preview must not restore stale discounts.
            ++promotionSeq;lastProfitPreview=null;lastProfitPayload=null;
            clearTimeout(promotionTimer);
            promotionPreview=null;promotionPreviewKey='';promotionRequestKey='';promotionFailedKey='';
            $('promotionDiscount').value='0.00';$('salesRecheckStock').hidden=!state.lines.length;$('salesRecheckStock').disabled=false;
            $('salesPromotionStatus').textContent=state.lines.length
                ? (!hasPricingContext()?awaitingSalesType()+' to verify purchase prices.':!$('invoiceDate').value?'Select a Sales Date to check promotions.':'Enter quantity to verify allocation and totals.')
                : '';
            return;
        }
        if(key===promotionPreviewKey || key===promotionRequestKey || key===promotionFailedKey)return;
        $('salesRecheckStock').hidden=false;$('salesRecheckStock').disabled=true;
        promotionPreview=null;promotionPreviewKey='';promotionFailedKey='';promotionRequestKey=key;
        $('promotionDiscount').value='0.00';
        const seq=++promotionSeq;
        clearTimeout(promotionTimer);
        $('salesPromotionStatus').textContent='Checking stock, batch prices and eligible promotions…';
        promotionTimer=setTimeout(async()=>{
            try{
                const response=await App.api('api/sales.php',{method:'POST',body:payload});
                if(seq!==promotionSeq)return;
                promotionPreview=response.data||{};promotionPreviewKey=key;promotionFailedKey='';
                lastProfitPreview=promotionPreview;lastProfitPayload=payload;
                $('promotionDiscount').value=Number(promotionPreview.promotion_discount||0).toFixed(2);
                const offers=promotionPreview.offers||[];
                const rewards=promotionPreview.gifts||[];
                const rewardCount=rewards.length;
                const labels=offers.map(a=>a.promotion_type.replaceAll('_',' '));
                const customerPending=!state.selectedCustomer?.ref;
                const notice=promotionPreview.tax_preview_deferred
                    ? ' · GST totals will be verified after selecting a customer.' : '';
                $('salesPromotionStatus').textContent=(offers.length?
                    'Offers: '+labels.join(' · ')+(rewardCount?' · Free: '+rewards.map(g=>g.product_name+' × '+g.quantity+' '+g.unit_basis).join(', '):'')+
                    (Number(promotionPreview.cashback_credit)>0?' · Cashback ₹'+Number(promotionPreview.cashback_credit).toFixed(2):''):
                    '')+
                    (customerPending?' Sales Type offers will be checked after selecting a customer.':'')+notice+(promotionPreview.allocation_checked?' · Stock and allocated batch rates verified.':'');
                recalculate();
            }catch(error){
                if(seq!==promotionSeq)return;
                promotionPreview=null;promotionPreviewKey='';promotionFailedKey=key;lastProfitPreview=null;lastProfitPayload=null;
                $('salesPromotionStatus').textContent='Stock / pricing check: '+(error.message||'Unable to verify.');
                recalculate();
            }finally{if(seq===promotionSeq){promotionRequestKey='';$('salesRecheckStock').disabled=false;}}
        },260);
    }
    function verifiedBatchPreview(){
        const payload=promoPayload();
        return payload && promotionPreview && promotionPreviewKey===JSON.stringify(payload) ? promotionPreview : null;
    }
    function batchPreviewRequired(){
        return Boolean(state.selectedCustomer?.ref) && state.lines.some(l=>!l.itemRef && (state.documentType>=4 || Number(l.product.track_batch)===1 || l.autoRate!==false));
    }
    function currentBatchPreviewKey(){
        if(!hasPricingContext())throw new Error(awaitingSalesType()+'.');
        const preview=verifiedBatchPreview();
        if(batchPreviewRequired()&&!preview&&promotionFailedKey){promotionFailedKey='';schedulePromotionPreview();}
        if(batchPreviewRequired() && (!preview || !preview.batch_preview_key))
            throw new Error('Review the batch price calculation first. '+($('salesPromotionStatus').textContent||'Pricing preview is not ready.'));
        return preview?.batch_preview_key || '';
    }
    function getTotals() {
        const details=state.lines.map(line=>{
            const p=line.product, conversion=number(p.secondary_conversion)||1;
            const qty=(line.quantityMode||state.quantityMode)==='on'
                ? validNonnegative(line.primaryQty)+validNonnegative(line.secondaryQty)/conversion
                : effectivePieces(line)/conversion;
            const gross=round2(qty*validNonnegative(line.rate));
            const discount=discountAmount(gross,line.discountType,line.discountValue);
            return {line,gross,discount,base:round2(gross-discount),promo:0,overall:0,taxable:0,tax:0,total:0};
        });
        const preview=verifiedBatchPreview();
        const authoritative=Boolean(preview && !preview.tax_preview_deferred);
        if(preview){
            details.forEach((x,i)=>{const rows=(preview.items||[]).filter(r=>Number(r.source_index)===i);x.batchRows=rows;
                for(const f of ['gross','discount','base'])x[f]=round2(rows.reduce((sum,r)=>sum+number(r[f]),0));});
        }
        const subtotal=round2(details.reduce((a,x)=>a+x.gross,0));
        const productDiscount=round2(details.reduce((a,x)=>a+x.discount,0));
        const discountable=round2(subtotal-productDiscount);
        if(preview){details.forEach((x,i)=>{x.promo=round2(Math.min(x.base,(preview.items||[]).filter(r=>Number(r.source_index)===i).reduce((sum,r)=>sum+number(r.promotion_discount),0)));});}
        const promo=round2(details.reduce((a,x)=>a+x.promo,0));
        const remaining=round2(discountable-promo);
        const overall=discountAmount(remaining,Number($('overallType').value),$('overallValue').value);
        const eligible=remaining;let assigned=0;
        details.forEach((x,i)=>{
            const val=i===details.length-1?round2(overall-assigned):eligible>0?round2(overall*Math.max(0,x.base-x.promo)/eligible):0;
            x.overall=Math.max(0,val);assigned+=x.overall;
        });
        let taxable=0,tax=0,itemGrand=0;
        details.forEach(x=>{
            const net=Math.max(0,round2(x.base-x.promo-x.overall));
            const rate=state.taxMode?Math.max(0,number(x.line.product.gst_rate)):0;
            const inclusive=Number(x.line.saleTaxType)===1;
            x.taxable=state.taxMode&&inclusive?round2(net/(1+rate/100)):net;
            // In inclusive mode the customer-entered net already includes GST.
            // Residual tax keeps the displayed total exactly equal to that net.
            x.tax=state.taxMode?(inclusive?round2(net-x.taxable):round2(x.taxable*rate/100)):0;
            x.total=round2(x.taxable+x.tax);
            if(authoritative){const rows=x.batchRows||[];x.overall=round2(rows.reduce((sum,r)=>sum+number(r.overall),0));x.taxable=round2(rows.reduce((sum,r)=>sum+number(r.taxable),0));x.tax=round2(rows.reduce((sum,r)=>sum+number(r.tax),0));x.total=round2(rows.reduce((sum,r)=>sum+number(r.line_total),0));}
            taxable+=x.taxable;tax+=x.tax;itemGrand+=x.total;
        });
        const rawGrand=round2(itemGrand);
        const round=state.roundingEnabled ? round2(Math.round(rawGrand)-rawGrand) : 0;
        const grand=Math.max(0,round2(rawGrand+round));
        const paid=round2(state.payments.reduce((sum,x)=>sum+validNonnegative(x.amount),0));
        // Only new Final Invoices / Line Sales can auto-consume return or advance
        // credit. Recalculate when quantities, discounts or payments change.
        // Never spend credit on quotations, proformas, sales bills or drafts.
        if (!state.editMode && autoApplyCustomerCredit) {
            const customerIsWalkIn = state.selectedCustomer && String(state.selectedCustomer.customer_code||'').startsWith('WALKIN-L');
            const eligible = state.documentType >= 4 && state.creditVerified && !customerIsWalkIn &&
                can('customer_credit') && can('allocate_payment');
            const usable = eligible ? round2(Math.min(state.creditAvailable, Math.max(0, round2(grand - paid)))) : 0;
            $('creditApplied').value = usable.toFixed(2);
        }
        const credit=state.creditVerified?Math.min(Math.max(0,state.creditAvailable),validNonnegative($('creditApplied').value),grand):0;
        const previousApplied=state.editMode?round2(Math.min(previousAllocated,grand)):0;
        const balance=round2(grand-paid-credit-previousApplied);
        return {details,subtotal,productDiscount,promo,overall,taxable:round2(taxable),tax:round2(tax),round,grand,paid,credit,previousApplied,balance};
    }
    // The on-screen preview caps excessive discounts for display, while the API
    // rejects them. Reject invalid values *before* submitting with a precise
    // line-specific message instead of saving a different amount than shown.
    function validateSaleCalculations(){
        for(let i=0;i<state.lines.length;i++){
            const l=state.lines[i], p=l.product;
            const primary=number(l.primaryQty), secondary=number(l.secondaryQty);
            const conversion=number(p.secondary_conversion)||1;
            if(primary<0 || secondary<0 || primary+secondary<=0)
                throw new Error('Product '+(i+1)+': enter a quantity greater than zero.');
            if(secondary>0 && !p.secondary_unit_id)
                throw new Error('Product '+(i+1)+': secondary unit is not configured.');
            if(secondary>0 && !(number(p.secondary_conversion)>0))
                throw new Error('Product '+(i+1)+': invalid secondary unit conversion.');
            const preview=verifiedBatchPreview();const rows=preview?(preview.items||[]).filter(r=>Number(r.source_index)===i):[];
            if(!rows.length&&(!Number.isFinite(Number(l.rate)) || number(l.rate)<=0))
                throw new Error('Product '+(i+1)+': selling rate must be greater than zero.');
            const gross=rows.length?round2(rows.reduce((sum,r)=>sum+number(r.gross),0)):round2(((l.quantityMode||state.quantityMode)==='on'
                ? primary+secondary/conversion : effectivePieces(l)/conversion)*number(l.rate));
            const discount=number(l.discountValue);
            if(!Number.isFinite(discount)||discount<0)
                throw new Error('Product '+(i+1)+': enter a valid discount.');
            if(l.discountType===1 && discount>100)
                throw new Error('Product '+(i+1)+': discount cannot exceed 100%.');
            if(l.discountType===2 && discount>gross+.00001)
                throw new Error('Product '+(i+1)+': fixed discount exceeds its ₹'+gross.toFixed(2)+' amount.');
        }
        const overall=number($('overallValue').value);
        if(!Number.isFinite(overall)||overall<0)
            throw new Error('Enter a valid overall discount.');
        if(Number($('overallType').value)===1 && overall>100)
            throw new Error('Overall discount cannot exceed 100%.');
        if(Number($('overallType').value)===2){
            const t=getTotals();
            const eligible=round2(t.subtotal-t.productDiscount-t.promo);
            if(overall>eligible+.00001)
                throw new Error('Overall discount exceeds eligible amount ₹'+eligible.toFixed(2)+'.');
        }
    }
    function syncReadOnlyHeader() {
        // Keep the old hidden invoiceNo element as the single source for existing
        // save / local draft / reset code; show it as output, never as an input.
        $('invoiceNoView').textContent = $('invoiceNo').value || 'Assigned on save';
        const posted = Boolean($('savePrint').dataset.posted);
        const local = Boolean(state.localDraftId) && !posted;
        const label = posted ? 'Posted' : (local ? 'Local Draft' : 'Not saved');
        const badge = $('salesReadOnlyStatus');
        badge.textContent = label;
        badge.dataset.status = posted ? 'posted' : (local ? 'draft' : 'pending');
    }
    function recalculate(){
        state.lines.forEach(syncInitialPurchaseRate);
        const v=getTotals();
        v.details.forEach(x=>{
            const el=document.querySelector(`[data-line-total="${x.line.localId}"]`);
            if(el)el.textContent=rupees(x.total);
            const tr=document.querySelector(`[data-line="${x.line.localId}"]`), rateInput=tr?.querySelector('[data-field="rate"]');
            if(rateInput){
                rateInput.readOnly=!can('rate_edit') || (!x.line.itemRef&&!hasPricingContext());
                let hint=tr.querySelector('.batch-price-preview');
                if(!hint){hint=document.createElement('small');hint.className='batch-price-preview';hint.style.cssText='display:block;font-size:11px;line-height:1.35;white-space:pre-line;overflow-wrap:anywhere;color:var(--ui-muted,#64748b);margin-top:3px';rateInput.parentElement.appendChild(hint);}
                const allRows=x.batchRows||[], rows=allRows.filter(r=>Number(r.batch_price_group)>0);
                let allocation=tr.querySelector('.sales-live-allocation');
                if(!allocation){allocation=document.createElement('small');allocation.className='sales-live-allocation';allocation.style.cssText='display:block;font-size:11px;line-height:1.45;white-space:pre-line;overflow-wrap:anywhere;color:var(--ui-muted,#64748b);margin-top:3px';tr.cells[2].appendChild(allocation);}
                const moves=allRows.flatMap(r=>r.allocations||[]);
                const baseUnit=x.line.product.secondary_unit_symbol||x.line.product.secondary_unit_name||x.line.product.base_unit_symbol||x.line.product.primary_unit_symbol||x.line.product.base_unit_name||x.line.product.primary_unit_name||'units';
                const formatQty=n=>Number(n).toLocaleString('en-IN',{maximumFractionDigits:3});
                const quote=needsPurchaseQuote(x.line)?state.insightCache.get(insightKey(x.line))?.rate_quote:null;
                allocation.textContent=moves.length?moves.map(m=>m.batch_no+': '+formatQty(m.qty)+' / '+formatQty(m.available)+' '+baseUnit).join('\n'):(quote?quote.batch_no+': '+formatQty(quote.available)+' '+baseUnit+' available':(state.selectedCustomer?.ref&&!x.line.itemRef?'Awaiting stock verification':''));
                if(moves.length)allocation.title='Selected quantity / usable quantity before this allocation';
                if(rows.length){const unit=baseUnit;
                    const rateUnit=x.line.product.base_unit_symbol||x.line.product.primary_unit_symbol||x.line.product.base_unit_name||x.line.product.primary_unit_name||'primary unit';
                    hint.textContent=rows.map(r=>formatQty(r.stock_qty)+' '+unit+' @ '+rupees(r.rate)+' / '+rateUnit+' = '+rupees(r.line_total??r.gross)+' · '+(r.rate_source==='purchase'?'Purchase price':r.rate_source==='mixed'?'Purchase + legacy stock':r.rate_source==='legacy_master'?'Legacy stock · Product Master rate':'Saved rate')).join('\n');
                    if(rows.length>1&&el){el.title='Separate saved price lines: '+rows.map(r=>rupees(r.line_total??r.gross)).join(' + ');}
                    if(x.line.autoRate){const display=Number(rows[0].rate).toFixed(2);if(rateInput.value!==display)rateInput.value=display;rateInput.title=rows.length>1?'Multiple rates — see price groups below':'Allocated stock selling rate';}
                }else{
                    const pending=needsPurchaseQuote(x.line),info=pending?state.insightCache.get(insightKey(x.line)):null;
                    const rateUnit=x.line.product.base_unit_symbol||x.line.product.primary_unit_symbol||x.line.product.base_unit_name||x.line.product.primary_unit_name||'primary unit';
                    hint.textContent=x.line.autoRate!==false&&!x.line.itemRef&&!hasPricingContext()?awaitingSalesType():quote?.source==='missing'?(quote.message||'Purchase selling price missing. Review original purchase.'):
                        allRows.length===1?(allRows[0].rate_source==='purchase'?'Purchase price':(allRows[0].rate_source==='legacy_master'||quote?.source==='legacy_master')?'Legacy stock · Product Master rate':'Sales rate'):
                        quote?(quote.source==='purchase'?'Purchase price':'Legacy stock · Product Master rate')+' / '+rateUnit:
                        pending?(info?'No eligible stock for this date / batch':x.line.rateQuoteErrorKey===insightKey(x.line)?'Purchase price check failed · Recheck stock / prices':'Checking purchase price…'):'';
                    if(x.line.autoRate){
                        const confirmed=quote?.source==='missing'?0:allRows.length===1?number(allRows[0].rate):number(x.line.rate);
                        const display=!x.line.itemRef&&(!hasPricingContext()||confirmed<=0)?'':confirmed.toFixed(2);if(rateInput.value!==display)rateInput.value=display;
                        rateInput.title=hint.textContent||'Waiting for verified selling rate';
                    }
                }
                let reset=tr.querySelector('[data-auto-price]');
                if(!reset){reset=document.createElement('button');reset.type='button';reset.dataset.autoPrice=String(x.line.localId);reset.className='sales-action-btn';reset.style.cssText='font-size:10px;padding:2px 5px;min-height:0;margin-top:3px';reset.textContent='Restore Auto';hint.after(reset);}
                reset.hidden=x.line.autoRate!==false||state.editMode||!can('rate_edit');
            }

            const hint=document.querySelector(`[data-qty-hint="${x.line.localId}"]`);
            if(hint){
                const unit=x.line.product.secondary_unit_symbol||x.line.product.secondary_unit_name||'units';
                hint.textContent='= '+effectivePieces(x.line).toLocaleString('en-IN',{maximumFractionDigits:3})+' '+unit;
            }
        });
        for(const [id,value] of Object.entries({subtotal:v.subtotal,productDiscountTotal:v.productDiscount,promotionTotal:v.promo,
            overallDiscountTotal:v.overall,taxableTotal:v.taxable,gstTotal:v.tax,grandTotal:v.grand,paidTotal:v.paid+(state.editMode?Math.min(originalPaymentTotal,v.previousApplied):0),
            creditUsedTotal:v.credit+(state.editMode?Math.max(0,v.previousApplied-originalPaymentTotal):0),paymentTotal:v.paid,totalSettlement:v.paid+v.credit+v.previousApplied,
            footerGrandTotal:v.grand,footerBalanceTotal:Math.abs(v.balance),balanceTotal:Math.abs(v.balance)}))$(id).textContent=rupees(value);
        $('roundAdjustment').textContent=(v.round>0?'+':v.round<0?'−':'')+rupees(Math.abs(v.round));
        $('balanceLabel').textContent=v.balance<0?'Excess / Advance (₹)':'Balance Amount (₹)';
        $('balanceRow').classList.toggle('sales-excess',v.balance<0);
        $('footerBalanceLabel').textContent = v.balance < 0 ? 'Excess / Advance' : 'Balance';
        $('footerBalanceLabel').closest('.sales-footer-metric').classList.toggle('sales-excess',v.balance<0);
        syncReadOnlyHeader();
        syncCreditDaysGate();
        schedulePromotionPreview();
        paintSalesMargins();
    }
    function accountOptions(mode,current) {
        const want=mode===1?1:2;
        const accounts=state.accounts.filter(a=>Number(a.account_type)===want);
        return '<option value="">Select account</option>'+accounts.map(a=>`<option value="${esc(a.ref)}" ${current===a.ref?'selected':''}>${esc(a.account_name)}</option>`).join('');
    }
    function renderPayments(){
        cleanupSelects($('paymentRows'));
        $('paymentRows').innerHTML=state.payments.length ? state.payments.map(pay=>`<tr data-payment="${pay.localId}">
            <td class="sales-pay-mode">${modeNames[pay.mode]}</td>
            <td><select data-pay-field="accountRef" data-global-select data-placeholder="Select Account" aria-label="Payment account">${accountOptions(pay.mode,pay.accountRef)}</select></td>
            <td><input type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" data-pay-field="amount" value="${esc(pay.amount)}" aria-label="Payment amount"></td>
            <td>${pay.mode===1?'<span class="sales-payment-na">—</span>':`<div class="sales-payment-reference-fields"><input type="text" data-pay-field="reference" placeholder="${pay.mode===4?'Cheque No':'Reference / UTR'}" value="${esc(pay.reference)}">${pay.mode===4?`<input class="sales-cheque-date" type="date" aria-label="Cheque date" data-pay-field="chequeDate" value="${esc(pay.chequeDate||'')}">`:''}</div>`}</td>
            <td><button type="button" class="sales-remove-row" data-remove-payment="${pay.localId}" aria-label="Remove payment">🗑</button></td>
        </tr>`).join('') : '<tr><td colspan="5" class="sales-empty-payments">No payments added.</td></tr>';
        document.querySelectorAll('#paymentRows select[data-global-select]').forEach(el=>GlobalSelect.init(el,{placeholder:'Select Account'}));
        if(window.Validation)Validation.init($('paymentRows'));
        recalculate();
    }
    function addPayment(mode){
        if (!can('receive_payment') || !requireUI(paymentCaps[mode] || 'payment_method')) return;
        // One row per payment method. Clicking it again focuses the existing row,
        // without clearing the entered amount or creating duplicate Cash rows.
        let payment=state.payments.find(p=>p.mode===mode);
        if(!payment){
            const defaultAccount=state.accounts.find(a=>Number(a.account_type)===(mode===1?1:2));
            payment={localId:state.nextPaymentId++,mode,accountRef:defaultAccount?defaultAccount.ref:'',amount:0,reference:'',chequeDate:''};
            state.payments.push(payment);
            renderPayments();
        }
        const amountInput=document.querySelector(`[data-payment="${payment.localId}"] [data-pay-field="amount"]`);
        if(amountInput){amountInput.focus();amountInput.select();}
    }
    // Local draft storage is scoped by the actual authenticated user and branch.
    // Drafts never contain the bearer token and never call api/sales.php to save.
    const draftNamespace = 'sales_local_drafts_v1';
    function draftStorageKey() {
        const user = window.App && typeof App.getUser === 'function' ? App.getUser() : null;
        const userId = Number(user && user.id);
        const branchId = Number(user && user.branch_id);
        const companyId = Number(user && user.company_id) || 0;
        if (!Number.isSafeInteger(userId) || userId <= 0 || !Number.isSafeInteger(branchId) || branchId <= 0) {
            throw new Error('A signed-in user and active branch are required for local drafts.');
        }
        const root = window.AppRuntime && typeof AppRuntime.key === 'function' ? AppRuntime.key(draftNamespace) : draftNamespace;
        return `${root}:company:${companyId}:branch:${branchId}:user:${userId}`;
    }
    function readLocalDrafts() {
        const raw = localStorage.getItem(draftStorageKey());
        if (!raw) return [];
        let list;
        try { list = JSON.parse(raw); }
        catch (error) { throw new Error('Local draft storage is damaged. Export or back up the browser data before clearing it.'); }
        if (!Array.isArray(list)) throw new Error('Unexpected local draft format.');
        return list.filter(d => d && typeof d === 'object' && typeof d.id === 'string' && Array.isArray(d.lines));
    }
    function writeLocalDrafts(drafts) {
        try {
            if (drafts.length) localStorage.setItem(draftStorageKey(), JSON.stringify(drafts));
            else localStorage.removeItem(draftStorageKey());
        } catch (error) {
            throw new Error('Unable to store draft in this browser. Check storage permissions and available space.');
        }
        updateDraftCount();
    }
    function updateDraftCount() {
        const badge = $('draftCount');
        if (!badge) return;
        try { badge.textContent = String(readLocalDrafts().length); }
        catch (error) { badge.textContent = '!'; }
    }
    function newLocalDraftId() {
        if (window.crypto && typeof crypto.randomUUID === 'function') return crypto.randomUUID();
        return 'draft-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12);
    }
    function draftProductSnapshot(p) {
        // Retain only display/calculation fields and the encrypted master reference.
        const allowed = ['ref','id','product_name','product_code','hsn_code','base_unit_symbol','base_unit_name',
            'primary_unit_symbol','primary_unit_name','secondary_unit_symbol','secondary_unit_name',
            'secondary_conversion','primary_unit_id','secondary_unit_id','pricing_unit_id',
            'track_batch','gst_rate','sale_tax_type','purchase_price','purchase_tax_type',
            'base_selling_price','sale_price','sale_prices','sales_prices'];
        const data = {};
        for (const key of allowed) if (p[key] !== undefined) data[key] = p[key];
        return data;
    }
    function captureLocalDraft(existingId) {
        const currentCustomer = state.selectedCustomer;
        return {
            id: existingId || newLocalDraftId(), version: 1,
            createdAt: null, updatedAt: new Date().toISOString(),
            documentType: state.documentType, date: $('invoiceDate').value,
            taxMode: state.taxMode, quantityMode:state.quantityMode,
            roundingEnabled: state.roundingEnabled,
            customer: currentCustomer ? {
                ref: currentCustomer.ref, customer_name: currentCustomer.customer_name,
                mobile: currentCustomer.mobile || '', customer_code: currentCustomer.customer_code || '',
                sales_type_id: currentCustomer.sales_type_id || null,
                line_id: currentCustomer.line_id || null,
                address_line1:currentCustomer.address_line1||'',address_line2:currentCustomer.address_line2||'',
                city:currentCustomer.city||'',state_name:currentCustomer.state_name||'',pincode:currentCustomer.pincode||''
            } : null,
            salesType: $('salesType').value,
            customerAddress: $('customerAddress').value,
            lineId: $('lineSearch').value,
            salespersonRef: $('salesEmployee').value || state.currentEmployeeRef,
            promotionDiscount: $('promotionDiscount').value,
            overallType: $('overallType').value,
            overallValue: $('overallValue').value,
            creditApplied: $('creditApplied').value,
            lines: state.lines.map(l => ({
                localId: l.localId, product: draftProductSnapshot(l.product), batch: l.batch || '', batchRef: l.batchRef || '',
                primaryQty: l.primaryQty, secondaryQty: l.secondaryQty, quantityMode:l.quantityMode||state.quantityMode, rate: l.rate,
                autoRate:Boolean(l.autoRate), saleTaxType:l.saleTaxType,
                discountType: l.discountType, discountValue: l.discountValue
            })),
            payments: state.payments.map(p => ({
                localId: p.localId, mode: p.mode, accountRef: p.accountRef,
                amount: p.amount, reference: p.reference, chequeDate: p.chequeDate
            })),
            previewTotal: getTotals().grand
        };
    }
    function saveLocalDraft(printAfter = false) {
        if (!requireUI('save_draft') || !requireUI(docCaps[state.documentType] || 'document_type')) return false;
        if (state.saving || $('saveDraft').dataset.posted) return false;
        if (!state.lines.length && !state.selectedCustomer && !state.payments.length) {
            feedback('Select a customer or add at least one product before saving a draft.', 'warning');
            return false;
        }
        try {
            const drafts = readLocalDrafts();
            if (drafts.length >= 100 && !state.localDraftId) throw new Error('Maximum 100 local drafts. Delete unused drafts first.');
            const record = captureLocalDraft(state.localDraftId);
            const index = drafts.findIndex(d => d.id === record.id);
            if (index >= 0) record.createdAt = drafts[index].createdAt || record.updatedAt;
            else record.createdAt = record.updatedAt;
            if (index >= 0) drafts.splice(index, 1);
            drafts.unshift(record);
            writeLocalDrafts(drafts);
            state.localDraftId = record.id;
            $('invoiceNo').value = 'Local Draft';
            document.querySelector('.sales-topbar').dataset.printStatus = 'LOCAL DRAFT - NOT POSTED';
            syncReadOnlyHeader();
            feedback(`Draft saved locally (${record.lines.length} product line(s)). Nothing posted to server.`, 'success');
            if (printAfter) feedback('Local drafts cannot be printed as invoices. Issue or post the document first.','warning');
            return true;
        } catch (error) {
            feedback('Draft was not saved: ' + error.message, 'error');
            return false;
        }
    }
    function removeLocalDraftById(id) {
        const drafts = readLocalDrafts();
        const index = drafts.findIndex(d => d.id === id);
        if (index === -1) return false;
        drafts.splice(index, 1);
        writeLocalDrafts(drafts);
        if (state.localDraftId === id) state.localDraftId = null;
        return true;
    }
    const draftDocNames = {1:'Quotation',2:'Proforma',3:'Sales Bill',4:'Final Invoice',5:'Line Sale'};
    function renderLocalDrafts() {
        let drafts;
        try { drafts = readLocalDrafts(); }
        catch (error) {
            $('draftsList').textContent = error.message;
            $('clearDrafts').disabled = true;
            return;
        }
        $('draftModalCount').textContent = `(${drafts.length})`;
        $('clearDrafts').disabled = !drafts.length || !can('save_draft');
        $('draftsList').innerHTML = drafts.length ? drafts.map(d => {
            const lines = d.lines.slice(0,150);
            const timestamp = new Date(d.updatedAt || d.createdAt);
            const when = Number.isFinite(timestamp.getTime()) ? timestamp.toLocaleString('en-IN') : 'Unknown date';
            const title = esc(d.customer && d.customer.customer_name ? d.customer.customer_name : 'Customer not selected');
            return `<article class="sales-draft-card" data-local-draft="${esc(d.id)}">
                <div class="sales-draft-topline">
                    <div class="sales-draft-summary"><strong>${esc(draftDocNames[d.documentType] || 'Sales Draft')} — ${title}</strong>
                        <small>${when} · ${lines.length} product line(s) · ${d.previewTotal === null ? 'Reopen to recalculate' : rupees(d.previewTotal || 0)}</small></div>
                    <div class="sales-draft-buttons">
                        <button type="button" data-draft-open="${esc(d.id)}">Open</button>
                        <button type="button" data-draft-expand="${esc(d.id)}" aria-expanded="false">Lines</button>
                        <button type="button" data-draft-delete="${esc(d.id)}" class="sales-drafts-danger">Delete</button>
                    </div>
                </div>
                <div class="sales-draft-lines" hidden>${lines.length ? lines.map((line, idx) =>
                    `<div class="sales-draft-line" data-draft-line="${esc(String(line.localId))}">
                        <span>${idx+1}. ${esc(line.product && line.product.product_name || 'Product')} · P: ${esc(line.primaryQty)} / S: ${esc(line.secondaryQty)}${line.batch?' · Batch: '+esc(line.batch):''}</span>
                        <button type="button" data-draft-remove-line="${esc(d.id)}" data-line-id="${esc(String(line.localId))}" class="sales-drafts-danger">Remove line</button>
                    </div>`).join('') : '<p class="sales-draft-empty-lines">No product lines saved.</p>'}</div>
            </article>`;
        }).join('') : '<p class="sales-drafts-empty">No local drafts saved yet. Use Save Draft while billing.</p>';
        updateDraftCount();
    }
    function openDraftModal() {
        if (!requireUI('save_draft')) return;
        const overlay = $('salesDraftsDialog');
        if (overlay.dataset.visible === '1') return;
        try {
            renderLocalDrafts();
            // Move to document.body so parent stacking contexts never bury the modal.
            if (overlay.parentNode !== document.body) document.body.appendChild(overlay);
            overlay.style.setProperty('display', 'flex', 'important');
            overlay.dataset.visible = '1';
            overlay.setAttribute('aria-hidden', 'false');
            document.body.classList.add('sales-drafts-open');
            $('closeDrafts').focus();
        } catch (error) {
            closeDraftModal();
            console.error('[Sales Drafts] Modal open failed:', error);
            feedback('Cannot open Drafts: ' + error.message, 'error');
        }
    }
    function closeDraftModal() {
        const overlay = $('salesDraftsDialog');
        const wasVisible = overlay.dataset.visible === '1';
        overlay.style.setProperty('display', 'none', 'important');
        delete overlay.dataset.visible;
        overlay.setAttribute('aria-hidden', 'true');
        document.body.classList.remove('sales-drafts-open');
        if (wasVisible && !$('openDrafts').hidden) $('openDrafts').focus();
    }
    function verifyDraftPermissions(d) {
        if (!can(docCaps[d.documentType])) throw new Error('Your role cannot open this document type.');
        if (!d.taxMode && !can('gst_toggle')) throw new Error('Your role cannot use non-GST documents.');
        if (d.roundingEnabled && !can('round_off')) throw new Error('Your role cannot use Round Off.');
        if (number(d.overallValue)>0 && !(can('apply_discount') && can('overall_discount'))) throw new Error('Overall Discount permission is required.');

        if (number(d.creditApplied)>0 && !(can('customer_credit') && can('allocate_payment'))) throw new Error('Customer Credit permission is required.');
        if ((d.lines || []).some(l => number(l.discountValue)>0) && !(can('apply_discount') && can('product_discount'))) throw new Error('Product Discount permission is required.');
        if ((d.payments || []).some(p => number(p.amount)>0 && !(can('receive_payment') && can(paymentCaps[p.mode])))) throw new Error('Payment mode permission is required.');
    }
    function restoreLocalDraft(id) {
        if(state.editMode)return feedback('Close invoice editing before loading a local draft.','warning');
        if (!requireUI('save_draft')) return;
        try {
            const d = readLocalDrafts().find(x => x.id === id);
            if (!d) throw new Error('This draft is no longer available.');
            verifyDraftPermissions(d);
            if ((state.lines.length || state.selectedCustomer || state.payments.length) &&
                state.localDraftId !== id && !confirm('Replace the current billing form with this saved draft? Unsaved changes will be lost.')) return;
            state.localDraftId = id;
            // Preserve a draft's explicit credit selection; otherwise prefill the
            // current available credit after the customer balance is verified.
            autoApplyCustomerCredit = validNonnegative(d.creditApplied) <= 0;
            state.invoiceRef = null; // Local drafts never contain server Sales references.
            state.documentType = Number(d.documentType);
            state.taxMode = Number(d.taxMode) ? 1 : 0;
            state.roundingEnabled = Boolean(d.roundingEnabled);
            state.quantityMode = d.quantityMode === 'off' ? 'off' : (d.quantityMode === 'on' ? 'on' : state.quantityMode);
            $('invoiceDate').value = d.date || $('invoiceDate').value;
            $('invoiceNo').value = 'Local Draft';
            state.selectedCustomer = d.customer || null;
            if (d.customer && d.customer.ref) {
                lookup.customer.set(d.customer.ref, d.customer);
                const customerSelect = $('customerSearch');
                const options = Array.from(customerSelect.options).filter(opt => opt.value && opt.value !== d.customer.ref)
                    .map(opt => ({value:opt.value,text:opt.textContent}));
                options.unshift({value:d.customer.ref,text:`${d.customer.customer_name} · ${d.customer.mobile || d.customer.customer_code || ''}`});
                selectOptions('customerSearch', options, d.customer.ref);
            } else selectValue('customerSearch', '');
            selectValue('lineSearch', String(d.lineId || d.customer?.line_id || ''));
            if(d.salespersonRef)selectValue('salesEmployee',String(d.salespersonRef));
            selectValue('salesType', d.salesType || '');
            $('customerAddress').value=d.customerAddress||addressFromCustomer(d.customer);
            $('promotionDiscount').value = '0.00';
            selectValue('overallType', d.overallType || '1');
            $('overallValue').value = d.overallValue || '0.00';
            state.overallDiscountTouched = true;state.overallDiscountOwnerRef=d.customer?.ref||null; ++state.discountRequestSerial;
            $('creditApplied').value = d.creditApplied || '0.00';
            state.creditVerified = false; state.creditAvailable = 0;
            state.lines = (d.lines || []).slice(0,150).filter(l => l.product && l.product.ref).map(l => ({
                localId: Number(l.localId) || 1, product: l.product, batch: String(l.batch || ''), batchRef: String(l.batchRef || ''),
                primaryQty: validNonnegative(l.primaryQty), secondaryQty: validNonnegative(l.secondaryQty), quantityMode:l.quantityMode||state.quantityMode,
                rate: validNonnegative(l.rate), autoRate:l.autoRate===true, // recompute automatic batch prices on restore
                saleTaxType:Number(l.saleTaxType??l.product.sale_tax_type)===1?1:2, discountType: Number(l.discountType)===2?2:1,
                discountValue: validNonnegative(l.discountValue), discountTouched:true, discountOwnerRef:d.customer?.ref||null
            }));
            state.payments = Array.isArray(d.payments) ? d.payments.slice(0,4).filter(p => modeNames[p.mode]).map(p => ({
                localId:Number(p.localId)||1,mode:Number(p.mode),accountRef:String(p.accountRef||''),
                amount:validNonnegative(p.amount),reference:String(p.reference||''),chequeDate:String(p.chequeDate||'')
            })) : [];
            state.nextLineId = Math.max(1, ...state.lines.map(l => l.localId+1));
            state.nextPaymentId = Math.max(1, ...state.payments.map(p => p.localId+1));
            delete $('saveDraft').dataset.posted;delete $('postOnly').dataset.posted;delete $('savePrint').dataset.posted;
            document.querySelector('.sales-topbar').dataset.printStatus = 'LOCAL DRAFT - NOT POSTED';
            document.querySelector('.sales-topbar').dataset.taxMode = state.taxMode ? 'GST' : 'NON-GST';
            $('roundToggle').textContent = state.roundingEnabled ? 'Unround' : 'Round Off';
            $('roundToggle').classList.toggle('is-active', state.roundingEnabled);
            $('roundToggle').setAttribute('aria-pressed', String(state.roundingEnabled));
            refreshRights();
            state.lines.forEach(l => loadBatchesForProduct(l.product));
            if (state.selectedCustomer && can('customer_credit')) loadCredit(state.selectedCustomer);
            closeDraftModal();
            feedback('Local draft loaded. Check current prices, batches and stock before posting.', 'success');
        } catch(error) { feedback('Cannot load draft: ' + error.message, 'error'); }
    }
    function handleDraftListClick(event) {
        const button = event.target.closest('button');
        if (!button) return;
        const card = button.closest('[data-local-draft]');
        if (!card) return;
        const id = card.dataset.localDraft;
        if (button.hasAttribute('data-draft-open')) return restoreLocalDraft(id);
        if (button.hasAttribute('data-draft-expand')) {
            const section = card.querySelector('.sales-draft-lines');
            section.hidden = !section.hidden;
            button.setAttribute('aria-expanded', String(!section.hidden));
            return;
        }
        if (button.hasAttribute('data-draft-delete')) {
            if (!confirm('Delete this saved local draft? This cannot be undone.')) return;
            try { removeLocalDraftById(id);renderLocalDrafts();feedback('Local draft deleted.', 'success'); }
            catch(error) { feedback('Delete failed: '+error.message, 'error'); }
            return;
        }
        if (button.hasAttribute('data-draft-remove-line')) {
            if (!can('remove_product')) return feedback('Your role cannot remove product lines.', 'warning');
            if (!confirm('Remove this product line from the saved draft?')) return;
            try {
                const drafts = readLocalDrafts();
                const draft = drafts.find(d => d.id === id);
                if (!draft) throw new Error('Draft not found.');
                const lineId = button.dataset.lineId;
                draft.lines = draft.lines.filter(l => String(l.localId) !== lineId);
                draft.updatedAt = new Date().toISOString();
                if (state.localDraftId === id) {
                    state.lines = state.lines.filter(l => String(l.localId) !== lineId);
                    renderItems();recalculate();
                    draft.previewTotal = getTotals().grand;
                } else draft.previewTotal = null; // avoids displaying a stale amount after editing a stored line
                writeLocalDrafts(drafts);
                renderLocalDrafts();
                feedback('Product line removed from local draft.', 'success');
            } catch(error) { feedback('Cannot remove line: '+error.message, 'error'); }
        }
    }
    // Edit uses the same Sales Billing controls, not a second editor page.
    async function loadSalesForEdit() {
        if (!editingRef) return;
        // The API validates this encrypted invoice ref, branch, and Sales List Edit rights.
        const response=await App.api('api/sales.php?action=sales_edit_load&ref='+encodeURIComponent(editingRef));
        const source=response?.data||{}, invoice=source.invoice||{};
        if(!source.permissions?.edit) throw new Error('Sales List Edit permission is required.');
        if(![0,1,2].includes(Number(invoice.status)))throw new Error('This invoice cannot be edited.');
        if(!(source.items||[]).filter(x=>Number(x.is_free_item||0)!==1).length)throw new Error('Sales invoice contains no editable items.');
        if(!invoice.customer_ref || !(source.items||[]).filter(x=>Number(x.is_free_item||0)!==1).every(x=>x.product?.ref))throw new Error('Encrypted Sales data is incomplete.');
        editRights=source.permissions;state.editMode=true;state.editRef=editingRef;
        state.originalSalespersonRef=invoice.salesperson_ref||'';
        state.salespersonChanged=false;
        state.overallDiscountTouched=true; ++state.discountRequestSerial;
        previousAllocated=number(invoice.allocated_amount);
        state.invoiceRef=editingRef;state.documentType=Number(invoice.document_type);
        if(generatingExisting && hasRequestedDocType){
            if(![1,2,3,4,5].includes(requestedDocType))throw new Error('Invalid selected document type.');
            if(!can(docCaps[requestedDocType]))throw new Error('Your role cannot generate the selected document type.');
            state.documentType=requestedDocType; // Same invoice ID, new type is saved only after confirmation.
        }
        state.taxMode=Number(invoice.tax_mode);
        state.roundingEnabled=Math.abs(number(invoice.round_off))>0.001;
        const customer={ref:invoice.customer_ref,customer_name:invoice.customer_name||'',
            mobile:invoice.mobile||'',customer_code:invoice.customer_code||'',line_id:invoice.line_id,
            sales_type_id:invoice.sales_type_id};
        state.selectedCustomer=customer;lookup.customer.set(customer.ref,customer);
        selectOptions('customerSearch',[{value:customer.ref,text:customer.customer_name+' · '+customer.mobile}],customer.ref);
        selectValue('lineSearch',String(invoice.line_id||''));
        if(invoice.salesperson_ref){
            const found=state.salesEmployees.find(e=>e.ref===invoice.salesperson_ref);
            if(found)selectValue('salesEmployee',invoice.salesperson_ref);
            else if(state.canChooseEmployee)feedback('Previously assigned employee is not available for selection; the existing value will be retained.','warning');
        }
        selectValue('salesType',String(invoice.sales_type_id||''));
        $('invoiceNo').value=invoice.document_no||'';
        $('invoiceDate').value=invoice.document_date||'';
        $('customerAddress').value=invoice.customer_address||'';
        $('overallType').value=String(invoice.overall_discount_type||1);
        $('overallValue').value=String(invoice.overall_discount_value||0);
        $('promotionDiscount').value='0.00';
        $('salesCouponCode').value=invoice.coupon_code||'';
        originalPaymentTotal=number(invoice.receipt_amount);
        autoApplyCustomerCredit = false; // Preserve already settled credit during edits.
        originalCreditApplied=number(invoice.credit_applied);
        state.editCreditBase=originalCreditApplied;
        state.creditVerified=originalCreditApplied>0;
        state.creditAvailable=originalCreditApplied;
        // Already-posted settlements belong to Customer Payments. They are
        // preserved/rebalanced automatically by api/sales.php, not reposted here.
        const hasPostedSettlement=previousAllocated>0.009;
        if(hasPostedSettlement){
            $('creditApplied').value='0.00';
            state.editCreditBase=0;
            state.creditVerified=false;
            state.creditAvailable=0;
            state.payments=[];
        }else{
            $('creditApplied').value='0.00';
            state.payments=[];
        }
        const firstPaidItem=(source.items||[]).find(item=>Number(item.is_free_item||0)!==1);
        if(firstPaidItem)state.quantityMode=Number(firstPaidItem.quantity_mode)===0?'off':'on';
        state.lines=(source.items||[]).filter(item=>Number(item.is_free_item||0)!==1).map(item=>{
            const product={...item.product,ref:item.product_ref,
                gst_rate:Number(item.product.gst_rate??item.gst_rate??0),
                sale_tax_type:Number(item.product.sale_tax_type??item.sale_tax_type??2)};
            lookup.product.set(product.ref,product);
            return {localId:state.nextLineId++,itemRef:item.ref,product,
                batch:item.batch_no||'',batchRef:item.batch_ref||'',
                primaryQty:Number(item.input_primary_qty??item.primary_qty??0),secondaryQty:Number(item.input_secondary_qty??item.secondary_qty??0),
                quantityMode:Number(item.quantity_mode)===0?'off':'on',
                rate:Number(item.rate||0),autoRate:false,batchPriceGroup:Number(item.batch_price_group||0),saleTaxType:Number(item.sale_tax_type)===1?1:2,discountType:Number(item.discount_type||1),
                discountValue:Number(item.discount_value||0),discountTouched:true};
        });
        $('roundToggle').setAttribute('aria-pressed',String(state.roundingEnabled));
        $('roundToggle').textContent=state.roundingEnabled?'Round On':'Round Off';
        document.querySelector('.sales-topbar').dataset.taxMode=state.taxMode?'GST':'NON-GST';
        // All the editable Sales Billing controls remain usable in Edit.
        // The API validates Customer / Line / Sales Type and performs atomic
        // stock, receipt and ledger corrections before committing changes.
        $('creditNote').textContent=hasPostedSettlement?'Previously settled ₹'+previousAllocated.toFixed(2)+' is preserved automatically. Excess is released to the ORIGINAL source; use Customer Payments to record new receipts/refunds. Do not enter another payment here.':'You can add a new payment for an invoice with no existing settlements.';
        renderPayments();
        $('saveDraft').hidden=true;$('openDrafts').hidden=true;
        $('cancelSale').textContent='Back to Sales List';
        document.title=(generatingExisting?'Generate Sales Document':'Edit Sales')+' · '+(invoice.document_no||'Invoice');
        const oldHeader=document.querySelector('.sales-topbar h1');if(oldHeader)oldHeader.textContent=generatingExisting?'Generate Sales Document':'Edit Sales';
        state.editLoaded=true;
        refreshRights();
        const paidLabel=document.querySelector('#paidTotal')?.parentElement?.querySelector('span');
        if(paidLabel)paidLabel.textContent='Payment Total (₹)';
        $('creditApplied').disabled = hasPostedSettlement || !can('customer_credit') || !can('allocate_payment');
        if(!hasPostedSettlement && can('customer_credit') && invoice.customer_ref && !String(invoice.customer_code||'').startsWith('WALKIN-L')) loadCredit(customer);
        state.lines.forEach(line=>loadBatchesForProduct(line.product));
        feedback((generatingExisting?'Preparing '+({1:'Quotation',2:'Proforma',3:'Sales Bill',4:'Final Invoice',5:'Line Sale'}[state.documentType]||'Sales')+' from ':'Editing ')+(invoice.document_no||'Sales')+'. This updates the SAME record after save; stock and payment corrections require confirmation.','success');
    }
    function editPayload(intent='post') {
        if(!state.editMode || !state.editLoaded || !editRights?.edit) throw new Error('Sales edit access is unavailable.');
        if(!state.selectedCustomer?.ref) throw new Error('Select a customer.');
        if(!state.lines.length) throw new Error('At least one product is required.');
        const batchPreviewKey=currentBatchPreviewKey();
        validateSaleCalculations();
        const payments=state.payments.filter(p=>validNonnegative(p.amount)>0).map(p=>({
            mode:p.mode,account_ref:p.accountRef,amount:Number(p.amount).toFixed(2),
            reference:p.reference||'',cheque_date:p.chequeDate||''
        }));
        for(const p of payments){
            if(!p.account_ref)throw new Error('Choose an account for every payment.');
            if(!can('receive_payment') || !can(paymentCaps[p.mode])) throw new Error('Payment method is not permitted.');
        }
        if(state.documentType < 4 && (payments.length || validNonnegative($('creditApplied').value)>0))
            throw new Error('Quotation, Proforma and Sales Bill must have no payments or credits. Remove them before updating.');
        if(state.documentType >= 4 && String(state.selectedCustomer.customer_code||'').startsWith('WALKIN-L')){
            const paid=round2(payments.reduce((sum,p)=>sum+number(p.amount),0));
            if((previousAllocated<=0.009 && Math.abs(paid-getTotals().grand)>.009) || validNonnegative($('creditApplied').value)>0)
                throw new Error('Walk-in sales require full payment and cannot use credit.');
        }
        return {action:'edit_sale',ref:state.editRef,confirm_correction:'CORRECT',batch_preview_key:batchPreviewKey,
            document_intent:intent,customer_address:$('customerAddress').value,
            document_type:state.documentType,document_date:$('invoiceDate').value,
            customer_ref:state.selectedCustomer.ref,
            line_id:$('lineSearch').value||state.selectedCustomer.line_id||undefined,
            ...(state.canChooseEmployee && state.salespersonChanged && $('salesEmployee').value
               ? {salesperson_ref:$('salesEmployee').value} : {}),
            sales_type_ref:String(selectedPricingType()||''),
            tax_mode:state.taxMode,quantity_mode:state.quantityMode,
            overall_discount_type:Number($('overallType').value),
            overall_discount_value:$('overallValue').value||'0',
            promotion_discount:'0',coupon_code:$('salesCouponCode').value.trim(),round_off_enabled:state.roundingEnabled?1:0,
            credit_applied:$('creditApplied').value||'0',
            payments,
            items:state.lines.map(l=>({...(l.itemRef?{item_ref:l.itemRef}:{}),
                product_ref:l.product.ref,batch:l.batch||'',batch_pricing:l.autoRate===false?'manual':'auto',
                ...(l.batchRef?{batch_ref:l.batchRef}:{}),
                primary_qty:l.primaryQty,secondary_qty:l.secondaryQty,rate:l.rate,
                sale_tax_type:l.saleTaxType,discount_type:l.discountType,discount_value:l.discountValue}))};
    }
    // The invoice itself is FPDF-only: never render an HTML/CSS print page.
    function salesFpdfPrint(ref, anchor = null) {
    if (!ref) {
        feedback('Save or issue the Sales document before printing.', 'warning');
        return false;
    }
    if (!String(window.App?.getToken?.() || '')) {
        feedback('Your login has expired. Please sign in again.', 'warning');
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
            <button type="button" role="menuitem" data-paper="A5" data-orientation="P" style="display:block;width:100%;text-align:left;background:transparent;color:inherit;border:0;border-radius:5px;padding:9px 10px;cursor:pointer;">A5 · Portrait</button>`;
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
                feedback('Your login has expired, or no saved Sales document was selected.', 'warning');
                return;
            }
            // Submit directly to the FPDF endpoint. No HTML print preview or modal.
            // The token stays in the POST body and is never added to the URL.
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
    function openSalesPrintOptions(ref, anchor = null) {
        if (!can('print')) {feedback('Sales Print permission is required.','error');return;}
        salesFpdfPrint(ref, anchor || $('printSaved'));
    }
    async function updateSale(printAfter=false) {
        if(state.saving)return;
        let payload;
        try{payload=editPayload(state.documentType>=4?'post':'issue');}catch(error){return feedback(error.message,'error');}
        const warning='Correct this Sales document?\n\nStock, GST and totals will be recalculated. Existing cash/bank receipts will NOT be reversed. Excess receipt payments become unapplied customer advance, and unused return credits go back to their original sources. Linked returns and unsupported customer changes will be blocked.';
        if(!window.confirm(warning))return;
        state.saving=true;$('postOnly').disabled=true;$('savePrint').disabled=true;
        try {
            const response=await App.api('api/sales.php',{method:'POST',body:payload});
            if(typeof showToast==='function')showToast(response.message||'Sales updated.',{type:'success',duration:3});
            if(printAfter)openSalesPrintOptions(state.editRef, $('savePrint'));
            else window.location.href=fromDispatch?dispatchReturnUrl():'sales-view.php?ref='+encodeURIComponent(state.editRef);
        }catch(e){feedback('Sales update failed: '+e.message,'error');if(/batch stock or rates changed/i.test(e.message||'')){promotionPreview=null;promotionPreviewKey='';promotionFailedKey='';promotionRequestKey='';recalculate();}}
        finally{state.saving=false;$('postOnly').disabled=false;$('savePrint').disabled=false;}
    }
    function salePayload(posting,issue=false) {
        if (!requireUI(docCaps[state.documentType] || 'document_type')) throw new Error('Document not permitted.');
        if (!requireUI(posting ? 'post' : 'save_draft')) throw new Error('Saving is not permitted.');
        if (state.taxMode===0 && !requireUI('gst_toggle')) throw new Error('Non-GST is not permitted.');
        if (state.roundingEnabled && !requireUI('round_off')) throw new Error('Rounding is not permitted.');
        if (validNonnegative($('overallValue').value)>0 && !(can('apply_discount') && can('overall_discount'))) throw new Error('Overall discount not permitted.');

        if (validNonnegative($('creditApplied').value)>0 && !(can('customer_credit') && can('allocate_payment'))) throw new Error('Customer credit not permitted.');
        if (state.lines.some(l=>validNonnegative(l.discountValue)>0) && !(can('apply_discount') && can('product_discount'))) throw new Error('Product discount not permitted.');
        if(!state.selectedCustomer)throw new Error('Select a customer.');
        if(!state.lines.length)throw new Error('Add at least one product.');
        const batchPreviewKey=currentBatchPreviewKey();
        validateSaleCalculations();
        if(posting && state.documentType<4)throw new Error('Only Final Invoice and Line Sale can be posted.');
        if(state.lines.some(l=>l.batchRef && !can('batch_edit')))throw new Error('Batch selection permission is required.');

        const payments=posting?state.payments.filter(p=>validNonnegative(p.amount)>0).map(p=>({
            mode:p.mode,account_ref:p.accountRef,amount:Number(p.amount).toFixed(2),
            reference:p.reference||'',cheque_date:p.chequeDate||''
        })):[];
        for(const p of payments){if(!p.account_ref)throw new Error('Select an account for each payment mode.');if(!can('receive_payment') || !can(paymentCaps[p.mode]))throw new Error('Payment method not permitted.');}
        return {
            action:posting?'post':(issue?'issue':'save'),batch_preview_key:batchPreviewKey,
            ...(state.invoiceRef?{ref:state.invoiceRef}:{}),
            document_type:state.documentType,
            document_date:$('invoiceDate').value,
            customer_address:$('customerAddress').value,
            customer_ref:state.selectedCustomer.ref,
            line_id:$('lineSearch').value || state.selectedCustomer.line_id || undefined,
            ...(state.canChooseEmployee && $('salesEmployee').value
                ? {salesperson_ref:$('salesEmployee').value} : {}),
            sales_type_ref:selectedPricingType()?String(selectedPricingType()):undefined,
            tax_mode:state.taxMode,quantity_mode:state.quantityMode,
            overall_discount_type:Number($('overallType').value),
            overall_discount_value:$('overallValue').value||'0',
            promotion_discount:'0',coupon_code:$('salesCouponCode').value.trim(),
            round_off_enabled:state.roundingEnabled?1:0,
            credit_applied:posting?($('creditApplied').value||'0'):'0',
            items:state.lines.map(l=>({
                product_ref:l.product.ref, batch:l.batch||'',batch_pricing:l.autoRate===false?'manual':'auto', ...(l.batchRef?{batch_ref:l.batchRef}:{}),
                primary_qty:l.primaryQty, secondary_qty:l.secondaryQty,
                rate:l.rate,sale_tax_type:l.saleTaxType,discount_type:l.discountType,discount_value:l.discountValue
            })),
            payments
        };
    }
    async function saveSale(posting,printAfter) {
        if(state.editMode){await updateSale(printAfter);return;}
        // Non-stock documents are ISSUED in the database, not local-only drafts.
        const issue=!posting;
        printAfter = Boolean(printAfter && can('print'));
        if(state.saving)return;
        if(creditDaysGateActive()){
            const amountBlock=creditAmountBlock();
            feedback(state.overdueStatus?.blocked
                ? 'Billing blocked: clear '+rupees(state.overdueStatus.overdue_amount)+' overdue customer invoices before creating a bill.'
                : amountBlock ? 'Billing blocked: credit limit '+rupees(state.overdueStatus.credit_limit)+' exceeded by '+rupees(amountBlock.excess)+'. Reduce credit or collect payment.'
                : 'Verify customer credit amount and days before billing.','error');
            return;
        }
        try {
            if(!window.App || typeof App.api!=='function')throw new Error('Project API client unavailable.');
            if(!posting && state.payments.some(x=>validNonnegative(x.amount)>0)){
                if(!confirm('Drafts do not record payments. Save document only?'))return;
            }
            const data=salePayload(posting,issue);
            state.saving=true;
            $('saveDraft').disabled=true;$('postOnly').disabled=true;$('savePrint').disabled=true;
            const response=await App.api('api/sales.php',{method:'POST',body:data});
            state.invoiceRef=response.data.ref;
            $('openSalesReturns').href = 'sales-return.php?invoice_ref=' + encodeURIComponent(state.invoiceRef);
            $('invoiceNo').value=response.data.document_no;
            document.querySelector('.sales-topbar').dataset.printStatus = posting?'POSTED SALES DOCUMENT':'ISSUED SALES DOCUMENT';
            if (state.localDraftId) {
                const savedDraftId = state.localDraftId;
                state.localDraftId = null;
                try { removeLocalDraftById(savedDraftId); }
                catch (localError) { feedback('Invoice posted, but could not remove the local draft: '+localError.message, 'warning'); }
            }
            feedback(response.message||'Saved successfully.','success');
            if(issue){
                document.querySelector('.sales-preview-warning').textContent='ISSUED DOCUMENT — NO STOCK POSTING';
            }
            if(posting){
                // Posted documents are immutable, and never submitted a second time.
                $('saveDraft').dataset.posted='1';$('postOnly').dataset.posted='1';$('savePrint').dataset.posted='1';
                $('saveDraft').disabled=true;$('postOnly').disabled=true;$('savePrint').disabled=true;
                syncReadOnlyHeader();
                $('printSaved').hidden = !can('print');
                if(printAfter)openSalesPrintOptions(state.invoiceRef, $('savePrint'));
            }else{
                $('saveDraft').dataset.posted='1';$('postOnly').dataset.posted='1';$('savePrint').dataset.posted='1';
                syncReadOnlyHeader();
                $('printSaved').hidden = !can('print');
                if(printAfter)openSalesPrintOptions(state.invoiceRef, $('savePrint'));
            }
        }catch(e){feedback('Sales not saved: '+e.message,'error');if(/batch stock or rates changed/i.test(e.message||'')){promotionPreview=null;promotionPreviewKey='';promotionFailedKey='';promotionRequestKey='';recalculate();}}
        finally{state.saving=false;if(!$('saveDraft').dataset.posted){$('saveDraft').disabled=false;$('postOnly').disabled=false;$('savePrint').disabled=false;}syncCreditDaysGate();}
    }
    // Profit changes immediately on a rate edit, then server preview replaces the
    // pending estimate. Never reuse costs when customer, product, quantity, batch,
    // document date or other allocation inputs change. Never use this for posting.
    let salesMarginAllowed=false;
    function profitRateKey(payload){
        return JSON.stringify({...payload,items:payload.items.map(({rate,batch_pricing,...rest})=>rest)});
    }
    function pendingRateProfit(payload,previous,old){
        if(!payload||!previous||!old||profitRateKey(payload)!==profitRateKey(old)||payload.edit_ref)return null;
        if(payload.items.some((r,i)=>r.batch_pricing==='auto'&&(old.items[i].batch_pricing!=='auto'||Number(r.rate)!==Number(old.items[i].rate))))return null;
        const rows=payload.items.map((item,i)=>{
            const oldRows=(previous.items||[]).filter(r=>Number(r.source_index)===i),line=state.lines[i];
            if(!oldRows.length||!line)return null;
            const qty=effectivePieces(line),conv=number(line.product.secondary_conversion)||1;
            const gross=item.batch_pricing==='manual'?round2(qty/conv*number(item.rate)):round2(oldRows.reduce((a,r)=>a+number(r.gross),0));
            const discount=discountAmount(gross,line.discountType,line.discountValue),base=round2(gross-discount);
            const known=oldRows.every(r=>r.profit_detail?.cost!=null),cost=known?round2(oldRows.reduce((a,r)=>a+number(r.profit_detail.cost),0)):null;
            const promo=round2(Math.min(base,oldRows.reduce((a,r)=>a+number(r.promotion_discount),0)));
            return {source_index:i,base,promo,allocations:oldRows.flatMap(r=>r.allocations||[]),profit_detail:{cost,estimated:true,cost_source:'Previous allocation; rate change pending verification'}};
        });
        if(rows.some(r=>!r))return null;
        const eligible=round2(rows.reduce((a,r)=>a+r.base-r.promo,0));
        const overall=discountAmount(eligible,Number(payload.overall_discount_type),payload.overall_discount_value);let assigned=0;
        rows.forEach((r,i)=>{
            const line=state.lines[i],share=i===rows.length-1?round2(overall-assigned):eligible>0?round2(overall*(r.base-r.promo)/eligible):0;assigned+=share;
            const net=Math.max(0,round2(r.base-r.promo-share)),gst=payload.tax_mode?Math.max(0,number(line.product.gst_rate)):0;
            r.taxable=round2(net/(Number(line.saleTaxType)===1?1+gst/100:1));
            r.profit_detail.net=r.taxable;r.profit_detail.profit=r.profit_detail.cost===null?null:round2(r.taxable-r.profit_detail.cost);
        });
        return {items:rows,gift_cost:previous.gift_cost,gift_estimated:true,rate_pending:true};
    }
    function currentProfitPreview(){return verifiedBatchPreview()||pendingRateProfit(promoPayload(),lastProfitPreview,lastProfitPayload);}
    function profitNet(r){return number(r.profit_detail?.net??r.taxable);}
    function paintSalesMargins(){
        if(!salesMarginAllowed)return;
        const preview=currentProfitPreview();
        document.querySelectorAll('#itemRows [data-line-margin]').forEach(el=>{
            const index=state.lines.findIndex(l=>String(l.localId)===el.dataset.lineMargin);
            const rows=(preview?.items||[]).filter(r=>Number(r.source_index)===index);
            const known=rows.length>0&&rows.every(r=>r.profit_detail?.cost!=null);
            const estimated=Boolean(preview?.rate_pending||rows.some(r=>r.profit_detail?.estimated));
            const net=rows.reduce((sum,r)=>sum+profitNet(r),0),cost=rows.reduce((sum,r)=>sum+number(r.profit_detail?.cost),0);
            const profit=round2(net-cost),margin=known&&net>0?profit/net*100:null;
            el.textContent=margin===null?'—':(estimated?'~':'')+margin.toFixed(2)+'%';
            el.title=known?(estimated?'Estimated / pending verification. ':'')+'Actual markup: '+(cost>0?(profit/cost*100).toFixed(2)+'%':'—')+' · Gross profit: '+rupees(profit)+' · '+[...new Set(rows.map(r=>r.profit_detail?.cost_source).filter(Boolean))].join('; '):'Awaiting allocation or purchase cost unavailable';
            el.dataset.marginState=margin===null?'':profit>0?'profit':profit<0?'loss':'zero';
        });
        if(!$('salesProfitModal').hidden)paintLiveProfit(preview);
    }
    function paintLiveProfit(preview){
        const rows=preview?.items||[];const total=rows.reduce((sum,r)=>sum+profitNet(r),0);
        const known=rows.length&&rows.every(r=>r.profit_detail?.cost!=null)&&preview.gift_cost!=null;
        const estimated=Boolean(preview?.rate_pending||preview?.gift_estimated||rows.some(r=>r.profit_detail?.estimated));
        const cost=known?round2(rows.reduce((sum,r)=>sum+number(r.profit_detail.cost),0)+number(preview.gift_cost)):null;
        const profit=known?round2(total-cost):null;
        $('spSales').textContent=preview?salesProfitMoney(total):'—';$('spCost').textContent=salesProfitMoney(cost);$('spProfit').textContent=salesProfitMoney(profit);
        $('spMargin').textContent=known&&total>0?(estimated?'~':'')+(profit/total*100).toFixed(2)+'%':'—';
        $('salesProfitMessage').textContent=!preview?'Waiting for stock and pricing verification…':!known?'Some acquisition costs are unavailable; total profit and margin are withheld.':preview.rate_pending?'Live estimate while verifying the new selling rate, promotions and stock.':estimated?'~ Estimated profit: some costs or allocation are not verified. Excludes statutory GST.':'Allocated batch cost; includes verified promotional free stock. Excludes statutory GST.';
        $('salesProfitRows').innerHTML=rows.map(r=>{const l=state.lines[Number(r.source_index)],d=r.profit_detail||{},b=(r.allocations||[]).map(a=>a.batch_no+' × '+a.qty).join(', ');return '<tr><td>'+esc(l?.product.product_name||'Product')+(state.showBatchColumn!==false&&b?'<br><small>'+esc(b)+'</small>':'')+'</td><td>'+esc(l?.product.brand_name||'—')+'</td><td class="text-end">'+esc(salesProfitMoney(profitNet(r)))+'</td><td class="text-end">'+esc(salesProfitMoney(d.cost))+'</td><td class="text-end">'+esc(salesProfitMoney(d.profit))+'</td><td>'+esc(d.cost!=null?(d.estimated?'Estimate: ':'')+(d.cost_source||'Allocated purchase cost'):'Unverified')+'</td></tr>';}).join('')||'<tr><td colspan="6">No verified allocation.</td></tr>';
        if(preview?.gift_cost>0)$('salesProfitRows').insertAdjacentHTML('beforeend','<tr><td colspan="3">Promotional free stock</td><td class="text-end">'+esc(salesProfitMoney(preview.gift_cost))+'</td><td class="text-end">'+esc(salesProfitMoney(-preview.gift_cost))+'</td><td>'+ (preview.gift_estimated?'Estimated cost':'Allocated purchase cost')+'</td></tr>');
    }
    async function initializeSalesProfitAccess(){
        try {
            const result=await App.api('api/sales.php?action=profit_access');
            if(result?.data?.allowed){
                $('salesProfitButton').hidden=false;
                $('salesBrandReportLink').hidden=!result.data.brand_report;
                salesMarginAllowed=true;
                $('itemsTable').classList.add('sales-margin-visible');
                paintSalesMargins();
            }
        } catch(error){ $('salesProfitButton').hidden=true; }
    }
    const salesProfitMoney=value=>value===null||value===undefined||!Number.isFinite(Number(value))
        ? '—' : (Number(value)<0?'-₹':'₹')+Math.abs(Number(value)).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
    function openSalesProfit(){
        const dialog=$('salesProfitModal');
        if(!salesMarginAllowed)return;
        dialog.hidden=false;dialog.setAttribute('aria-hidden','false');
        paintLiveProfit(currentProfitPreview());
    }
    function closeSalesProfit(){const d=$('salesProfitModal');d.hidden=true;d.setAttribute('aria-hidden','true');$('salesProfitButton').focus();}
    function installEvents(){
        $('salesProfitButton').addEventListener('click',openSalesProfit);
        $('salesProfitClose').addEventListener('click',closeSalesProfit);
        $('salesProfitDone').addEventListener('click',closeSalesProfit);
        $('salesProfitModal').addEventListener('click',e=>{if(e.target===$('salesProfitModal'))closeSalesProfit();});
        $('salesProfitModal').addEventListener('keydown',e=>{if(e.key==='Escape'){e.stopPropagation();closeSalesProfit();}});

        document.querySelectorAll('[data-document]').forEach(b=>b.addEventListener('click',()=>changeDoc(Number(b.dataset.document))));
        $('openSalesReturns').addEventListener('click', event => {
            if (state.lines.length && !$('savePrint').dataset.posted && !confirm('Open Sales Return? Unsaved changes on this Sales form will not be saved.')) event.preventDefault();
        });
        $('salesExitButton').addEventListener('click', () => {
            const hasWork = state.lines.length > 0 || state.payments.some(p => validNonnegative(p.amount) > 0);
            if (hasWork && !confirm('Exit Sales Billing? Unsaved changes on this form will be lost. Previously saved local drafts are kept.')) return;

            // Exit closes only the Sales Billing page; it never signs out the user.
            // Return to the referring page within this application when it is safe.
            // Direct visits or visits from Login fall back to Sales List, NOT Logout.
            const here = new URL(window.location.href);
            const appDir = here.pathname.slice(0, here.pathname.lastIndexOf('/') + 1);
            let destination = new URL('sales-list.php', here).href;
            try {
                if (document.referrer) {
                    const previous = new URL(document.referrer);
                    const page = previous.pathname.split('/').pop().toLowerCase();
                    const isAuthPage = /^(login|logout|signin|sign-in|register|forgot-password|reset-password)\.(php|html?)$/.test(page) ||
                        /^(login|logout)$/i.test(previous.searchParams.get('action') || '');
                    const isSameSalesPage = previous.pathname === here.pathname;
                    if (previous.origin === here.origin && previous.pathname.startsWith(appDir) &&
                            !isAuthPage && !isSameSalesPage) {
                        destination = previous.href;
                    }
                }
            } catch (_) { /* Keep the Sales List fallback. */ }
            window.location.replace(fromDispatch?dispatchReturnUrl():destination);
        });
        document.addEventListener('keydown',e=>{
            if(e.ctrlKey&&e.shiftKey&&e.key.toLowerCase()==='u'){e.preventDefault();toggleGST();}
            if(e.key==='F2'){e.preventDefault();if(globalFor('productSearch'))globalFor('productSearch').focus();}
            if(e.key==='Escape'){if(globalFor('customerSearch'))globalFor('customerSearch').close(true);if(globalFor('productSearch'))globalFor('productSearch').close(true);}
        });
        $('lineSearch').addEventListener('global-select:create',event=>{
            quickCreateDistributionLine(event.detail?.query||'','main');
        });
        $('newCustomerLine').addEventListener('global-select:create',event=>{
            quickCreateDistributionLine(event.detail?.query||'','modal');
        });
        $('lineSearch').addEventListener('change', changeLineSelection);
        $('salesEmployee').addEventListener('change',changeSalesEmployee);
        $('customerSearch').addEventListener('change',updateCustomerSelection);
        $('customerSearch').addEventListener('global-select:create',event=>{
            openCustomerModal(event.detail?.query||'');
        });
        $('salesCustomerCreateForm').addEventListener('submit',saveNewSalesCustomer);
        $('closeSalesCustomerModal').addEventListener('click',closeCustomerModal);
        $('cancelSalesCustomerModal').addEventListener('click',closeCustomerModal);
        $('salesCustomerModal').addEventListener('click',event=>{
            if(event.target===$('salesCustomerModal'))closeCustomerModal();
        });
        $('salesCustomerModal').addEventListener('keydown',event=>{
            if(event.key==='Escape'){event.preventDefault();event.stopPropagation();closeCustomerModal();}
            if(event.key!=='Tab')return;
            const controls=Array.from($('salesCustomerModal').querySelectorAll('button:not(:disabled),input:not(:disabled):not([type="hidden"]),select:not(:disabled),textarea:not(:disabled)'))
                .filter(x=>x.getClientRects().length && getComputedStyle(x).visibility!=='hidden');
            if(!controls.length)return;
            const first=controls[0],last=controls[controls.length-1];
            if(event.shiftKey&&document.activeElement===first){event.preventDefault();last.focus();}
            else if(!event.shiftKey&&document.activeElement===last){event.preventDefault();first.focus();}
        });
        document.querySelectorAll('.sales-optional-toggle').forEach(button=>{
            button.addEventListener('click',()=>button.setAttribute('aria-expanded',String(button.getAttribute('aria-expanded')!=='true')));
        });
        $('productSearch').addEventListener('change',selectProductFromGlobal);
        searchField('customerSearch','api/sales.php?action=pos_customers','customer',c=>`${c.customer_name} · ${c.mobile || c.customer_code || ''}`);
        searchField('productSearch','api/products.php','product',p=>`${p.product_name} · ${p.product_code} · ${p.base_unit_name || p.primary_unit_name || ''}`);
        $('salesType').addEventListener('change',()=>{refreshRates();paintSalesMargins();});
        $('salesType').addEventListener('change',()=>state.lines.forEach(loadProductInsights));
        $('itemsTable').addEventListener('keydown',event=>{
            if(event.key==='Escape' && event.target.closest('.sales-product-replacement')){
                event.preventDefault();event.stopPropagation();cancelProductReplacement();
            }
        });
        if(pricingDebugMode){
            $('salesPricingDebug').hidden=false;
            $('salesPricingDebug').addEventListener('click',runSalesPricingDebug);
            $('salesPricingDebugCopy').addEventListener('click',async()=>{try{await navigator.clipboard.writeText($('salesPricingDebugOutput').textContent);$('salesPricingDebugCopy').textContent='Copied';}catch(e){feedback('Select and copy the diagnostic text manually.','warning');}});
        }
        $('salesRecheckStock').addEventListener('click',()=>{if(state.saving||$('postOnly').dataset.posted)return;state.insightCache.clear();state.insightPending.clear();state.lines.forEach(l=>delete l.rateQuoteErrorKey);++promotionSeq;clearTimeout(promotionTimer);lastProfitPreview=null;lastProfitPayload=null;promotionPreview=null;promotionPreviewKey='';promotionFailedKey='';promotionRequestKey='';recalculate();state.lines.forEach(loadProductInsights);});
        $('itemsTable').addEventListener('click',event=>{
            const auto=event.target.closest('[data-auto-price]');if(auto){const line=state.lines.find(l=>l.localId===Number(auto.dataset.autoPrice));if(line&&!state.editMode&&can('rate_edit')){line.autoRate=true;line.rate=0;recalculate();}return;}
            const options=event.target.closest('[data-row-options]');
            if(options){
                const id=Number(options.dataset.rowOptions);
                const row=options.closest('tr[data-line]');
                if(!row)return;
                const open=!expandedSalesRows.has(id);
                if(open)expandedSalesRows.add(id);else expandedSalesRows.delete(id);
                row.classList.toggle('sales-row-expanded',open);
                options.setAttribute('aria-expanded',String(open));
                return;
            }
            const product=event.target.closest('[data-edit-product]');
            if(product){
                event.preventDefault();
                openProductReplacement(Number(product.dataset.editProduct));
                return;
            }
            if(event.target.closest('[data-cancel-product-replace]')){
                event.preventDefault();
                cancelProductReplacement();
                return;
            }
            const row=event.target.closest('#itemRows tr[data-line]');
            if(row && event.target.matches('input[data-field]')){
                state.activeLineId=Number(row.dataset.line);
                $('itemRows').querySelectorAll('tr[data-line]').forEach(tr=>{
                    tr.classList.toggle('sales-row-edit-active',tr===row);
                });
            }
        });
        $('itemsTable').addEventListener('input',e=>{
            const field=e.target.dataset.field;if(!field)return;
            const tr=e.target.closest('[data-line]');if(!tr)return;
            const line=state.lines.find(x=>x.localId===Number(tr.dataset.line));if(!line)return;
            const cap = {primaryQty:'quantity_edit',secondaryQty:'quantity_edit',rate:'rate_edit',discountValue:'product_discount'}[field];
            if (cap && !can(cap)) return;
            if(field==='rate' && !line.itemRef && !hasPricingContext())return;
            line[field]=validNonnegative(e.target.value);
            if(field==='rate')line.autoRate=false; // explicit override is never auto-repriced
            if(field==='discountValue'){line.discountTouched=true;line.discountOwnerRef=state.selectedCustomer?.ref||null;}
            recalculate();
        });
        $('itemsTable').addEventListener('change',e=>{
            if(e.target.dataset.field==='batchRef'){
                if(!can('batch_edit')) return;
                const tr=e.target.closest('[data-line]');
                const line=tr&&state.lines.find(x=>x.localId===Number(tr.dataset.line));
                if(!line)return;
                const selected=String(e.target.value||'');
                const choices=state.batchOptionsByProduct[String(line.product.ref)]||[];
                const batch=choices.find(b=>b.ref===selected);
                line.batchRef=batch?batch.ref:'';
                line.batch=batch?batch.batch_no:'';
                recalculate();loadProductInsights(line);
                const detail=state.insightCache.get(insightKey(line));
                if(detail)askToUseLatestMrp(line,detail);
                return;
            }
            if(e.target.dataset.field==='saleTaxType'){
                if(!state.taxMode || !can('gst_toggle'))return;
                const tr=e.target.closest('[data-line]');
                const line=tr&&state.lines.find(x=>x.localId===Number(tr.dataset.line));
                if(line){
                    // Switching Inclusive/Exclusive never changes the Rate input;
                    // the same entered rate is either tax-inclusive or tax-exclusive.
                    line.saleTaxType=Number(e.target.value)===1?1:2;
                    recalculate();
                }
                return;
            }
            if(e.target.dataset.field==='discountType' && can('apply_discount') && can('product_discount')){
                const tr=e.target.closest('[data-line]');const line=state.lines.find(x=>x.localId===Number(tr.dataset.line));
                if(line){line.discountType=Number(e.target.value);line.discountTouched=true;line.discountOwnerRef=state.selectedCustomer?.ref||null;}recalculate();
            }
        });
        $('itemsTable').addEventListener('click',e=>{
            const btn=e.target.closest('[data-remove-line]');if(!btn || !requireUI('remove_product'))return;
            state.lines=state.lines.filter(x=>x.localId!==Number(btn.dataset.removeLine));renderItems();recalculate();
        });
        document.querySelectorAll('[data-add-mode]').forEach(b=>b.addEventListener('click',()=>addPayment(Number(b.dataset.addMode))));
        $('paymentRows').addEventListener('input',e=>{
            const field=e.target.dataset.payField;if(!field)return;
            const tr=e.target.closest('[data-payment]');if(!tr)return;
            const pay=state.payments.find(x=>x.localId===Number(tr.dataset.payment));if(!pay)return;
            pay[field]=field==='amount'?validNonnegative(e.target.value):e.target.value;recalculate();
        });
        $('paymentRows').addEventListener('change',e=>{
            if(e.target.dataset.payField==='accountRef'){
                const tr=e.target.closest('[data-payment]');const pay=state.payments.find(x=>x.localId===Number(tr.dataset.payment));if(pay)pay.accountRef=e.target.value;
            }
        });
        $('paymentRows').addEventListener('click',e=>{
            const btn=e.target.closest('[data-remove-payment]');if(!btn)return;
            state.payments=state.payments.filter(x=>x.localId!==Number(btn.dataset.removePayment));renderPayments();
        });
        ['overallType','overallValue'].forEach(id=>{
            const mark=()=>{state.overallDiscountTouched=true;state.overallDiscountOwnerRef=state.selectedCustomer?.ref||null;recalculate();};
            $(id).addEventListener('input',mark);
            $(id).addEventListener('change',mark);
        });
        ['salesCouponCode','invoiceDate'].forEach(id=>$(id).addEventListener('input',recalculate));
        $('invoiceDate').addEventListener('change',()=>state.lines.forEach(loadProductInsights));
        $('creditApplied').addEventListener('input',()=>{autoApplyCustomerCredit=false;recalculate();});
        const setRounding=enabled=>{
            state.roundingEnabled=enabled;
            const toggle=$('roundToggle');
            toggle.classList.toggle('is-active',enabled);
            toggle.setAttribute('aria-pressed',enabled?'true':'false');
            toggle.textContent=enabled?'Unround':'Round Off';
            toggle.title=enabled?'Restore exact two-decimal total':'Round final payable amount to nearest rupee';
            recalculate();
        };
        $('roundToggle').addEventListener('click',()=>{if(can('round_off'))setRounding(!state.roundingEnabled);});
        $('openDrafts').addEventListener('click',openDraftModal);
        $('closeDrafts').addEventListener('click',closeDraftModal);
        const draftsDialog = $('salesDraftsDialog');
        // Click outside the content window to close; don't close on inner clicks.
        draftsDialog.addEventListener('click', e => {
            if (e.target === draftsDialog) closeDraftModal();
        });
        document.addEventListener('keydown', e => {
            if (draftsDialog.dataset.visible !== '1') return;
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                closeDraftModal();
            } else if (e.key === 'Tab') {
                const visible = Array.from(draftsDialog.querySelectorAll('button:not(:disabled), [href], input:not(:disabled), select:not(:disabled), [tabindex]:not([tabindex="-1"])'))
                    .filter(el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden');
                if (!visible.length) { e.preventDefault(); return; }
                const first = visible[0], last = visible[visible.length - 1];
                if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
                else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
            }
        }, true);
        $('draftsList').addEventListener('click',handleDraftListClick);
        $('clearDrafts').addEventListener('click',()=>{
            if(!requireUI('save_draft'))return;
            try {
                const drafts=readLocalDrafts();
                if(!drafts.length)return;
                if(!confirm(`Permanently clear ALL ${drafts.length} local sales drafts for this user/branch?`))return;
                writeLocalDrafts([]);
                state.localDraftId=null;
                renderLocalDrafts();
                feedback('All local drafts cleared. The current form remains open, but is no longer saved.', 'success');
            } catch(error) { feedback('Clear all failed: '+error.message,'error'); }
        });
        $('recheckCreditDays').addEventListener('click',()=>{if(state.selectedCustomer)loadCustomerCreditDays(state.selectedCustomer);});
        $('saveDraft').addEventListener('click',()=>{if(!state.editMode)saveLocalDraft(false);});
        $('postOnly').addEventListener('click',()=>saveSale(state.documentType>=4,false));
        $('savePrint').addEventListener('click',()=>saveSale(state.documentType>=4,can('print')));
        $('printSaved').addEventListener('click',event=>openSalesPrintOptions(state.invoiceRef||state.editRef,event.currentTarget));
        $('cancelSale').addEventListener('click',()=>{
            if(state.editMode){window.location.href=fromDispatch?dispatchReturnUrl():'sales-list.php';return;}
            if(!confirm('Clear the current unsaved billing form?'))return;
            state.lines=[];state.insightCache.clear();state.insightPending.clear();state.payments=[];state.selectedCustomer=null;state.creditAvailable=0;state.returnCreditAvailable=0;state.creditVerified=false;autoApplyCustomerCredit=true;state.invoiceRef=null;state.localDraftId=null;
            state.overallDiscountTouched=false;state.overallDiscountOwnerRef=null;++state.discountRequestSerial;
            delete document.querySelector('.sales-topbar').dataset.printStatus;
            delete $('saveDraft').dataset.posted;delete $('postOnly').dataset.posted;delete $('savePrint').dataset.posted;$('saveDraft').disabled=false;$('postOnly').disabled=false;$('savePrint').disabled=false;$('invoiceNo').value='Assigned on save';$('printSaved').hidden=true;
            selectValue('customerSearch','');selectValue('lineSearch','');selectValue('salesType','');
            if(state.currentEmployeeRef)selectValue('salesEmployee',state.currentEmployeeRef);
            $('promotionDiscount').value='0.00';$('salesCouponCode').value='';$('overallType').value='1';$('overallValue').value='0.00';$('creditApplied').value='0.00';setRounding(false);
            loadCustomerCreditDays(null);
            updateCustomerStatus();refreshRights();feedback('Unsaved form cleared.');
        });
    }
    ['customerSearch','lineSearch','salesEmployee','productSearch','salesType','overallType'].forEach(id=>{
        const options={placeholder:$(id).getAttribute('data-placeholder')||'Type'};
        if(id==='customerSearch'){
            options.allowCreate=()=>state.canCreateCustomer && !state.customerSaving && !state.editMode;
            options.createLabel=value=>'+ Add New Customer "'+value+'"';
        }
        if(id==='productSearch'){
            options.allowCreate=()=>canQuickProduct(globalFor(id)?.input.value);
            options.createLabel=value=>'+ Add Product "'+value+'"';
        }
        if(id==='lineSearch'){
            options.allowCreate=()=>state.canQuickAddLine && !state.lineCreationPending && !state.editMode;
            options.createLabel=value=>'+ Add new Distribution Line "'+value+'"';
        }
        GlobalSelect.init($(id),options);
    });
    initCustomerModal();
    initSalesQuickProduct();
    if(window.Validation)Validation.init(document);
    document.querySelector('.sales-topbar').dataset.taxMode = state.taxMode ? 'GST' : 'NON-GST';
    installEvents();updateCustomerStatus();renderItems();recalculate();
    // Fail closed: don't reveal or enable billing actions before role rights load.
    if(window.App && App.requireAuth()) {
        loadSalesPermissions().then(allowed => {
            if (!allowed) return;
            if (hasRequestedDocType && (![1,2,3,4,5].includes(requestedDocType) || !can(docCaps[requestedDocType]))) {
                feedback('The selected Sales document type is invalid or is not permitted for your role.', 'error');
                $('salesMain').hidden = true;
                $('salesFooter').hidden = true;
                return;
            }
            Promise.allSettled([
                loadMasters(),
                loadBusinessLines(),
                loadSalesEmployees(),
                loadCustomerCreatePermission(),
                loadSalesQuickProductPermission(),
                ...(!editingRef ? [
                   searchMaster('customerSearch','api/sales.php?action=pos_customers','customer','',c=>`${c.customer_name} · ${c.mobile || c.customer_code || ''}`),
                   searchMaster('productSearch','api/products.php','product','',p=>`${p.product_name} · ${p.product_code} · ${p.base_unit_name || p.primary_unit_name || ''}`)
                ] : [])
            ]).then(async()=>{
                if(!editingRef)return;
                try{await loadSalesForEdit();}
                catch(error){
                    App.showError(error,'Unable to open Sales for editing.');
                    $('salesMain').hidden=true;$('salesFooter').hidden=true;
                    $('salesAccessStatus').hidden=false;
                    $('salesAccessStatus').textContent=error.message||'Editing unavailable.';
                }
            });
        });
    } else {
        $('salesAccessStatus').textContent = 'Sign in to access Sales Billing.';
    }
})();
</script>
<script>
/* Line Sale dispatched-invoice selector: separate posted receipt, NOT a new sale. */
(function(){'use strict';
const $=id=>document.getElementById(id), box=$('lineDispatchPayment');if(!box)return;
let invoices=[],accounts=[],busy=false,ready=false;
const money=n=>'₹'+Number(n||0).toLocaleString('en-IN',{minimumFractionDigits:2,maximumFractionDigits:2});
const esc=s=>String(s??'').replace(/[&<>"']/g,m=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
const msg=(t,type='success')=>{if(typeof showToast==='function')showToast(t,{type,duration:3});else if(type==='error')alert(t);};
function chosen(){return invoices.find(x=>x.ref===$('ldInvoice').value);}
function update(){const inv=chosen();$('ldSave').disabled=busy||!inv||Number(inv.balance)<=0;$('ldBalance').textContent=inv?inv.customer_name+' · '+inv.document_no+' · Invoice '+money(inv.grand_total)+' · Already paid '+money(inv.paid)+' · Balance '+money(inv.balance):'Choose a dispatched Final Invoice to receive its balance.';}
function populateAccounts(){const typ=Number($('ldMode').value)===1?1:2;const old=$('ldAccount').value;const list=accounts.filter(a=>Number(a.account_type)===typ);$('ldAccount').innerHTML='<option value="">Select account</option>'+list.map(a=>'<option value="'+esc(a.ref)+'">'+esc(a.account_name)+'</option>').join('');if(list.some(a=>a.ref===old))$('ldAccount').value=old;else if(list.length===1)$('ldAccount').value=list[0].ref;$('ldChequeArea').hidden=Number($('ldMode').value)!==4;}
async function load(){if(busy)return;try{const [history,payment]=await Promise.all([App.api('api/sales.php?action=dispatch_invoices&only_due=1'),App.api('api/customer-payments.php?options=1')]);const d=history.data||{};if(d.limited)msg('Dispatched list limited to 500: use Dispatch page filters to locate older invoices.','error');invoices=d.rows||[];accounts=payment.data?.options?.accounts||[];const old=$('ldInvoice').value;$('ldInvoice').innerHTML='<option value="">Select dispatched invoice</option>'+invoices.map(x=>'<option value="'+esc(x.ref)+'">'+esc(x.document_no+' · '+x.customer_name+' · Due '+money(x.balance))+'</option>').join('');if(invoices.some(x=>x.ref===old))$('ldInvoice').value=old;populateAccounts();ready=true;update();}catch(e){msg(e.message||'Unable to load dispatched invoices.','error');}}
function sync(){const active=[...document.querySelectorAll('.sales-doc-tab[data-document="5"]')].some(b=>b.classList.contains('is-active'));box.hidden=!active;if(active&&!ready)load();}
async function receive(){const x=chosen();if(busy||!x)return;const amount=$('ldAmount').value.trim(),mode=Number($('ldMode').value),account=$('ldAccount').value,ref=$('ldReference').value.trim();if(!/^[0-9]+(?:\.[0-9]{1,2})?$/.test(amount)||Number(amount)<=0||Number(amount)>Number(x.balance)+.005)return msg('Enter an amount within the dispatched invoice outstanding.','error');if(!account)return msg('Select a payment account.','error');if(mode!==1&&!ref)return msg('Reference/UTR is required for non-cash payments.','error');if(mode===4&&!$('ldChequeDate').value)return msg('Choose Cheque Date.','error');if(!confirm('Record '+money(amount)+' received from '+x.customer_name+' for '+x.document_no+'?'))return;
 busy=true;update();try{const date=new Date(),d=date.getFullYear()+'-'+String(date.getMonth()+1).padStart(2,'0')+'-'+String(date.getDate()).padStart(2,'0');const body={customer_ref:x.customer_ref,payment_date:d,payment_for:3,invoice_ref:x.ref,settlement_discount_type:0,settlement_discount_value:0,payments:[{payment_mode:mode,account_ref:account,amount,reference_no:ref,cheque_date:$('ldChequeDate').value}]};const saved=(await App.api('api/customer-payments.php',{method:'POST',body})).data||{};msg('Receipt '+(saved.receipt_no||'')+' saved. Evening Collection will show the new balance.');$('ldAmount').value='';$('ldReference').value='';$('ldChequeDate').value='';await load();}catch(e){msg(e.message||'Payment failed.','error');}finally{busy=false;update();}}
$('ldInvoice').addEventListener('change',update);$('ldMode').addEventListener('change',populateAccounts);$('ldSave').addEventListener('click',receive);$('ldRefresh').addEventListener('click',load);
for(const b of document.querySelectorAll('.sales-doc-tab'))b.addEventListener('click',()=>setTimeout(sync,0));
// Edit/new invoice mode may set the active document asynchronously after load.
const nav=document.querySelector('.sales-doc-tabs');if(nav)new MutationObserver(sync).observe(nav,{subtree:true,attributes:true,attributeFilter:['class']});
setTimeout(sync,200);
})();
</script>
</body>
</html>1
