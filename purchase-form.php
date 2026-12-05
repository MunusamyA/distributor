<?php



require_once __DIR__ . '/include/web-config.php';



$pageTitle = 'Purchase Entry';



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



    <link rel="stylesheet" href="assets/css/style.css">



    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>




    <style>
        /* Purchase page only: keep controls readable without compressing the table. */
        .purchase-entry-card { min-width: 0; }
        .purchase-items-scroll { width: 100%; max-width: 100%; min-width: 0; overflow: visible; container-type: inline-size; }
        .purchase-items-table { table-layout: fixed; width: 100%; min-width: 0; }
        .purchase-items-scroll.hsn-hidden .purchase-items-table { min-width: 0; }
        .purchase-items-table th { white-space: nowrap; vertical-align: middle; }
        .purchase-items-table th, .purchase-items-table td { padding: 8px !important; }
        .purchase-items-table td { vertical-align: top !important; }
        .purchase-items-table td:last-child { vertical-align: middle !important; }
        .purchase-entry-card [hidden] { display: none !important; }
        .purchase-items-table .form-control, .purchase-items-table .form-select,
        .purchase-items-table .global-select-input { width: 100%; min-width: 0; font-variant-numeric: tabular-nums; }
        .purchase-items-table .form-select { padding-right: 25px !important; background-position: right 8px center !important; }
        .purchase-discount { display: grid; grid-template-columns: 48px minmax(0,1fr); gap: 5px; align-items: start; }
        .purchase-discount .global-select-input { padding-left: 8px !important; padding-right: 5px !important; }
        .purchase-items-table .js-rate, .purchase-items-table .js-mrp,
        .purchase-items-table .js-discount-value { text-align: right; }
        .purchase-entry-card .purchase-overall-discount { display: grid; grid-template-columns: minmax(105px,1fr) 65px minmax(70px,100px) minmax(85px,auto); gap: 6px; align-items: center; margin: 0; }
        .purchase-overall-discount > * { width: auto; min-width: 0; padding: 0; }
        .purchase-entry-card .purchase-overall-discount .form-select { padding-right: 24px !important; }
        .purchase-entry-card #paymentRows .payment-row { display: grid; grid-template-columns: minmax(48px,auto) minmax(135px,1fr) minmax(90px,120px) auto; gap: 6px; margin-left: 0; margin-right: 0; }
        .purchase-entry-card #paymentRows .payment-row > div { width: auto; min-width: 0; padding: 0; margin: 0; }
        .purchase-entry-card #paymentRows .payment-row[data-mode="4"] { grid-template-columns: minmax(48px,auto) minmax(135px,1fr) minmax(90px,120px) auto; }
        .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-no) { grid-column: 2; }
        .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-date) { grid-column: 3; }
        .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:last-child { grid-column: 4; grid-row: 1; }
        @media(max-width: 575px) {
            .purchase-entry-card .purchase-overall-discount { grid-template-columns: 62px minmax(0,1fr) auto; }
            .purchase-overall-discount > div:first-child { grid-column: 1 / -1; }
            .purchase-entry-card #paymentRows .payment-row, .purchase-entry-card #paymentRows .payment-row[data-mode="4"] { grid-template-columns: minmax(0,1fr) minmax(0,1fr) auto; }
            .purchase-entry-card #paymentRows .payment-row > div:first-child { grid-column: 1 / -1; }
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-no) { grid-column: 1; }
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-date) { grid-column: 2; }
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:last-child { grid-column: 3; grid-row: 2; }
            .purchase-entry-card #savePurchase { width: 100%; }
        }

        /* Local input-group layout: shared theme forces 6px radius on all inputs. */
        .purchase-entry-card .purchase-input-group {
            display: grid; grid-template-columns: max-content minmax(0, 1fr);
            gap: 0; align-items: start; width: 100%; min-width: 0;
        }
        .purchase-entry-card .purchase-input-group > .input-group-text {
            display: flex; align-items: center; justify-content: center;
            height: 38px; min-height: 38px; padding: 0 8px;
            font-size: .78rem; font-weight: 600; white-space: nowrap;
            border: 1px solid var(--ui-border-strong);
            color: var(--ui-text-2); background: var(--ui-surface-3);
            border-radius: 6px 0 0 6px !important;
        }
        .purchase-entry-card .purchase-input-group > .form-control {
            width: 100%; min-width: 0; height: 38px; margin: 0;
            border-radius: 0 6px 6px 0 !important;
            border-left-width: 0; padding-left: 8px !important; padding-right: 8px !important;
            position: relative;
        }
        .purchase-entry-card .purchase-input-group > .form-control:focus { z-index: 2; border-left-width: 1px; }
        .purchase-entry-card .purchase-input-group > .validation-error { grid-column: 1 / -1; }
        /* Two editable controls, joined without read-only unit add-ons. */
        .purchase-entry-card .purchase-paired-group {
            display: grid; grid-template-columns: repeat(2,minmax(0,1fr));
            gap: 0; width: 100%; min-width: 0; align-items: start;
        }
        .purchase-entry-card .purchase-paired-group > .purchase-pair-field { min-width: 0; }
        .purchase-entry-card .purchase-paired-group .form-control,
        .purchase-entry-card .purchase-paired-group .form-select {
            width: 100%; min-width: 0; height: 38px; margin: 0;
            position: relative; padding-left: 8px !important;
        }
        .purchase-entry-card .purchase-paired-group .form-control { padding-right: 8px !important; }
        .purchase-entry-card .purchase-paired-group > .purchase-pair-field:first-child > :is(.form-control,.form-select) {
            border-radius: 6px 0 0 6px !important;
        }
        .purchase-entry-card .purchase-paired-group > .purchase-pair-field:last-child > :is(.form-control,.form-select) {
            border-radius: 0 6px 6px 0 !important; border-left-width: 0;
        }
        .purchase-entry-card .purchase-paired-group > .purchase-pair-field:last-child > :is(.form-control,.form-select):focus {
            border-left-width: 1px;
        }
        .purchase-entry-card .purchase-paired-group :is(.form-control,.form-select):focus { z-index: 2; }
        .purchase-entry-card .purchase-paired-group.is-single { grid-template-columns: minmax(0,1fr); }
        .purchase-entry-card .purchase-paired-group.is-single > .purchase-pair-field:first-child > .form-control {
            border-radius: 6px !important;
        }
        .purchase-entry-card .purchase-hsn-group { grid-template-columns: minmax(0,1.3fr) minmax(0,1fr); }
        .purchase-entry-card .purchase-credit-group { max-width: 280px; }
        .purchase-entry-card .purchase-discount { display: grid; grid-template-columns: 48px minmax(0,1fr); gap: 0; align-items: start; }
        .purchase-entry-card .purchase-discount > div { min-width: 0; }
        .purchase-entry-card .purchase-discount .global-select-input,
        .purchase-entry-card .purchase-discount select:not(.global-select-native) { border-radius: 6px 0 0 6px !important; }
        .purchase-entry-card .purchase-discount .js-discount-value { border-radius: 0 6px 6px 0 !important; border-left-width: 0; padding-left: 8px !important; padding-right: 8px !important; }
        .purchase-entry-card .purchase-discount .js-discount-value:focus { border-left-width: 1px; position: relative; z-index: 2; }
        .purchase-entry-card .purchase-discount .global-select-input { text-align: center; }
        .purchase-entry-card .purchase-overall-discount { grid-template-columns: minmax(95px,1fr) minmax(115px,165px) minmax(80px,auto); }
        .purchase-entry-card .purchase-overall-discount .purchase-discount { width: 100%; }
        .purchase-entry-card .global-select-native { width: 1px !important; height: 1px !important; }
        @media(max-width: 575px) {
            .purchase-entry-card .purchase-overall-discount { grid-template-columns: minmax(0,1fr) auto; }
            .purchase-entry-card .purchase-overall-discount > div:first-child { grid-column: 1 / -1; }
            .purchase-entry-card .purchase-credit-group { max-width: none; }
        }

        /* Settlement panel: shared columns for labels, controls and all monetary totals. */
        .purchase-entry-card .purchase-settlement-body { padding: 16px; }
        .purchase-entry-card .purchase-payment-panel,
        .purchase-entry-card .purchase-summary-panel { min-width: 0; }
        .purchase-entry-card .purchase-payment-heading { margin: 0 0 12px; line-height: 1.5; }
        .purchase-entry-card .purchase-credit-row {
            display: grid; grid-template-columns: max-content minmax(0, 260px);
            align-items: center; gap: 12px; margin-bottom: 14px;
        }
        .purchase-entry-card .purchase-credit-available { line-height: 1.5; }
        .purchase-entry-card .purchase-credit-control { min-width: 0; }
        .purchase-entry-card .purchase-credit-group { max-width: none; align-items: center; }
        .purchase-entry-card .purchase-payment-methods { display: flex; flex-wrap: wrap; gap: 8px; margin-bottom: 12px; }
        .purchase-entry-card .purchase-payment-methods .btn { min-height: 34px; min-width: 66px; }
        .purchase-entry-card .purchase-payment-totals {
            display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 8px 12px;
            margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--ui-border-strong);
        }
        .purchase-entry-card .purchase-payment-totals > span { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px; }
        .purchase-entry-card .purchase-summary-row {
            display: grid; grid-template-columns: minmax(0,1fr) minmax(100px,165px) var(--purchase-amount-width);
            align-items: center; column-gap: 12px; min-height: 36px; padding: 3px 0; margin: 0;
        }
        /* A fixed shared amount track keeps each row's right edge aligned, irrespective of controls. */
        .purchase-entry-card .purchase-summary-panel { --purchase-amount-width: 124px; }
        .purchase-entry-card .purchase-summary-row > :first-child { grid-column: 1; min-width: 0; }
        .purchase-entry-card .purchase-summary-row > :last-child { grid-column: 3; text-align: right; font-variant-numeric: tabular-nums; min-width: 0; overflow-wrap: anywhere; }
        .purchase-entry-card .purchase-summary-discount > .purchase-discount,
        .purchase-entry-card .purchase-round-control { grid-column: 2; min-width: 0; width: 100%; }
        .purchase-entry-card .purchase-round-control { display: flex; justify-content: flex-end; }
        .purchase-entry-card .purchase-summary-discount .purchase-overall-pair { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .purchase-entry-card .purchase-summary-discount .purchase-overall-pair .form-control { width: 100%; min-width: 0; height: 38px; margin: 0; padding-inline: 5px !important; text-align: right; }
        .purchase-entry-card #roundToggle { min-width: 92px; min-height: 34px; white-space: nowrap; }
        .purchase-entry-card .purchase-summary-grand { padding: 6px 0; min-height: 42px; }
        .purchase-entry-card .purchase-summary-grand > :first-child { grid-column: 1 / 3; }
        .purchase-entry-card .purchase-summary-panel hr { margin: 8px 0 !important; }
        .purchase-entry-card #paymentRows .payment-row,
        .purchase-entry-card #paymentRows .payment-row[data-mode="4"] {
            grid-template-columns: 60px minmax(0,1fr) minmax(88px,120px) 38px;
            align-items: start; gap: 8px;
        }
        .purchase-entry-card #paymentRows .payment-row > div:first-child { grid-column: 1; grid-row: 1; min-height: 38px; }
        .purchase-entry-card #paymentRows .payment-row > div:has(.js-pay-account) { grid-column: 2; grid-row: 1; }
        .purchase-entry-card #paymentRows .payment-row > div:has(.js-pay-amount) { grid-column: 3; grid-row: 1; }
        .purchase-entry-card #paymentRows .payment-row > div:last-child { grid-column: 4; grid-row: 1; }
        .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-no) { grid-column: 2; grid-row: 2; }
        .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-date) { grid-column: 3 / 5; grid-row: 2; }
        .purchase-entry-card #paymentRows .payment-row :is(.global-select-input,.form-control,.form-select,.js-pay-remove) { height: 38px; min-width: 0; width: 100%; }
        @media (min-width: 1200px) {
            .purchase-entry-card .purchase-summary-panel { border-left: 1px solid var(--ui-border-strong); }
        }
        @media (max-width: 1199px) {
            .purchase-entry-card .purchase-summary-panel { border-top: 1px solid var(--ui-border-strong); padding-top: 12px; }
        }
        @media (max-width: 575px) {
            .purchase-entry-card .purchase-credit-row { grid-template-columns: minmax(0,1fr); gap: 8px; }
            .purchase-entry-card .purchase-payment-totals { grid-template-columns: minmax(0,1fr); }
            .purchase-entry-card .purchase-payment-totals > span { justify-content: space-between; }
            .purchase-entry-card .purchase-summary-row { grid-template-columns: minmax(0,1fr) minmax(90px,115px); column-gap: 8px; }
            .purchase-entry-card .purchase-summary-row > :last-child { grid-column: 2; }
            .purchase-entry-card .purchase-summary-discount > :first-child,
            .purchase-entry-card .purchase-summary-round > :first-child { grid-column: 1 / -1; }
            .purchase-entry-card .purchase-summary-discount > .purchase-discount,
            .purchase-entry-card .purchase-round-control { grid-column: 1; grid-row: 2; }
            .purchase-entry-card .purchase-summary-discount > :last-child,
            .purchase-entry-card .purchase-summary-round > :last-child { grid-row: 2; }
            .purchase-entry-card .purchase-round-control { justify-content: flex-start; }
            .purchase-entry-card .purchase-summary-grand > :first-child { grid-column: 1; }
            .purchase-entry-card #paymentRows .payment-row,
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] { grid-template-columns: minmax(0,1fr) minmax(80px,105px) 38px; }
            .purchase-entry-card #paymentRows .payment-row > div:first-child { grid-column: 1 / 3; grid-row: 1; min-height: 30px; }
            .purchase-entry-card #paymentRows .payment-row > div:has(.js-pay-account) { grid-column: 1; grid-row: 2; }
            .purchase-entry-card #paymentRows .payment-row > div:has(.js-pay-amount) { grid-column: 2 / 4; grid-row: 2; }
            .purchase-entry-card #paymentRows .payment-row > div:last-child { grid-column: 3; grid-row: 1; }
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-no) { grid-column: 1; grid-row: 3; }
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-date) { grid-column: 2 / 4; grid-row: 3; }
        }

        /* Compact, genuine table layout; never replace product rows with cards. */
        .purchase-items-scroll { container-type: normal; overflow: visible; }
        .purchase-entry-card .purchase-items-table { table-layout: fixed; width: 100%; min-width: 0; }
        .purchase-entry-card .purchase-items-table :is(th,td) {
            padding: 5px 3px !important; min-width: 0;
        }
        .purchase-entry-card .purchase-items-table th {
            white-space: normal; overflow-wrap: anywhere; font-size: .78rem; line-height: 1.25;
        }
        .purchase-entry-card .purchase-items-table :is(.form-control,.form-select,.global-select-input) {
            box-sizing: border-box; width: 100%; min-width: 0; max-width: 100%;
            height: 34px; min-height: 34px !important; font-size: .75rem !important;
            padding-left: 5px !important; padding-right: 5px !important;
        }
        .purchase-entry-card .purchase-items-table select.form-select {
            padding-right: 17px !important; background-position: right 3px center !important;
            background-size: 10px 8px !important; text-overflow: ellipsis;
        }
        .purchase-entry-card .purchase-items-table .purchase-hsn-group {
            grid-template-columns: minmax(0,1fr) 64px;
        }
        .purchase-entry-card .purchase-items-table .purchase-discount {
            grid-template-columns: minmax(0,32%) minmax(0,1fr);
        }
        .purchase-entry-card .purchase-items-table .purchase-discount .global-select-input {
            padding-left: 2px !important; padding-right: 2px !important;
        }
        .purchase-entry-card .purchase-items-table .global-select,
        .purchase-entry-card .purchase-items-table .global-select-control { width: 100%; min-width: 0; }
        .purchase-entry-card .purchase-items-table .global-select-native { width: 1px !important; height: 1px !important; min-height: 0 !important; }
        .purchase-entry-card .purchase-items-table .js-product { text-overflow: ellipsis; }

        .purchase-entry-card .purchase-items-table .js-remove {
            display: inline-flex; justify-content: center; align-items: center;
            width: 30px; max-width: 100%; height: 30px; min-height: 30px !important;
            padding: 2px !important; gap: 0;
        }
        .purchase-entry-card .purchase-items-table .js-remove svg { width: 14px; height: 14px; flex-shrink: 0; }
        .purchase-entry-card .purchase-items-table .js-expiry { padding-inline: 2px !important; }
        .purchase-entry-card .purchase-items-table .js-expiry::-webkit-datetime-edit { padding: 0; }
        @media (max-width: 1199px) {
            .purchase-entry-card .purchase-items-table :is(th,td) { padding: 4px 2px !important; }
            .purchase-entry-card .purchase-items-table :is(.form-control,.form-select,.global-select-input) { font-size: .70rem !important; padding-left: 3px !important; }
        }
        /* Payment section: actual internal padding and a gap between payment rows. */
        .purchase-entry-card .purchase-settlement-body { padding: 20px 24px !important; }
        .purchase-entry-card .purchase-payment-panel { padding: 12px 20px 12px 12px !important; }
        .purchase-entry-card .purchase-summary-panel { padding: 12px 12px 12px 20px !important; }
        .purchase-entry-card #paymentRows { display: grid; gap: 10px; }
        .purchase-entry-card #paymentRows .payment-row { margin: 0 !important; padding: 4px 0; row-gap: 10px; }
        .purchase-entry-card .purchase-payment-methods { margin-bottom: 16px; }
        .purchase-entry-card .purchase-payment-totals { margin-top: 18px; padding-top: 14px; }
        @media(max-width: 1199px) {
            .purchase-entry-card .purchase-payment-panel,
            .purchase-entry-card .purchase-summary-panel { padding: 12px !important; }
        }
        @media(max-width: 575px) {
            .purchase-entry-card .purchase-settlement-body { padding: 14px 12px !important; }
        }

        /* Responsive purchase items: retain the compact desktop table, but never
           squeeze ten columns into a narrow viewport or introduce horizontal scroll. */
        .purchase-entry-card .purchase-items-scroll { container: purchase-items / inline-size; }
        @container purchase-items (max-width: 999px) {
            .purchase-entry-card .purchase-items-table .purchase-hsn-group {
                grid-template-columns: minmax(0,1fr) 86px;
            }
            .purchase-entry-card .purchase-items-table,
            .purchase-entry-card .purchase-items-table tbody { display: block; width: 100%; min-width: 0; }
            .purchase-entry-card .purchase-items-table colgroup,
            .purchase-entry-card .purchase-items-table thead { display: none; }
            .purchase-entry-card .purchase-items-table .purchase-item-row {
                display: grid; grid-template-columns: repeat(2,minmax(0,1fr));
                gap: 12px; padding: 14px; margin: 0; min-width: 0;
                border-bottom: 1px solid var(--ui-border-strong);
                background: var(--ui-surface-2);
            }
            .purchase-entry-card .purchase-items-table .purchase-item-row > td {
                display: block; width: auto; min-width: 0; max-width: 100%;
                padding: 0 !important; border: 0; box-shadow: none; background: transparent;
                text-align: left !important; white-space: normal !important;
            }
            .purchase-entry-card .purchase-items-table .purchase-item-row > td::before {
                content: attr(data-label); display: block; margin: 0 0 5px;
                color: var(--ui-text-2); font-size: .78rem; font-weight: 600;
                line-height: 1.3; overflow-wrap: normal;
            }
            .purchase-entry-card .purchase-items-table td[data-label="Product"],
            .purchase-entry-card .purchase-items-table .purchase-hsn-tax-cell { grid-column: 1 / -1; }
            .purchase-entry-card .purchase-items-table td[data-label="Expiry"]:has(.js-expiry[hidden]) { display: none; }
            .purchase-entry-card .purchase-items-table :is(.form-control,.form-select,.global-select-input) {
                height: 44px; min-height: 44px !important; font-size: .875rem !important;
                padding-left: 10px !important; padding-right: 10px !important;
            }
            .purchase-entry-card .purchase-items-table select.form-select {
                padding-right: 28px !important; background-position: right 10px center !important;
                background-size: 12px 10px !important;
            }
            .purchase-entry-card .purchase-items-table .global-select-native { height: 1px !important; min-height: 0 !important; }
            .purchase-entry-card .purchase-items-table .purchase-discount { grid-template-columns: 55px minmax(0,1fr); }
            .purchase-entry-card .purchase-items-table td[data-label="Action"] { text-align: right !important; align-self: end; }
            .purchase-entry-card .purchase-items-table .js-remove { width: 44px; height: 44px; min-height: 44px !important; }
        }
        @container purchase-items (max-width: 520px) {
            .purchase-entry-card .purchase-items-table .purchase-item-row { padding: 12px; gap: 12px 10px; }
            .purchase-entry-card .purchase-items-table td[data-label="Qty"],
            .purchase-entry-card .purchase-items-table td[data-label="Free Qty"],
            .purchase-entry-card .purchase-items-table td[data-label="Expiry"] { grid-column: 1 / -1; }
            .purchase-entry-card .purchase-items-table :is(.form-control,.form-select,.global-select-input) { font-size: 16px !important; }
            .purchase-entry-card .purchase-items-table td[data-label="Discount"] { grid-column: 1 / -1; }
            .purchase-entry-card .purchase-items-table .js-expiry { padding-inline: 10px !important; }
        }
        @media (max-width: 760px) {
            .purchase-entry-card .purchase-settlement-body { padding: 12px !important; }
            .purchase-entry-card .purchase-settlement-layout { margin: 0; row-gap: 16px; }
            .purchase-entry-card .purchase-payment-panel,
            .purchase-entry-card .purchase-summary-panel { padding: 8px 0 !important; width: 100%; max-width: 100%; }
            .purchase-entry-card .purchase-credit-row { grid-template-columns: minmax(0,1fr); gap: 8px; }
            .purchase-entry-card .purchase-payment-methods { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 8px; }
            .purchase-entry-card .purchase-payment-methods .btn { width: 100%; min-width: 0; min-height: 44px !important; }
            .purchase-entry-card #paymentRows .payment-row,
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] { grid-template-columns: minmax(0,1fr) minmax(0,1fr) 44px; gap: 8px; }
            .purchase-entry-card #paymentRows .payment-row > div:first-child { grid-column: 1 / 3; grid-row: 1; }
            .purchase-entry-card #paymentRows .payment-row > div:last-child { grid-column: 3; grid-row: 1; }
            .purchase-entry-card #paymentRows .payment-row > div:has(.js-pay-account) { grid-column: 1 / -1; grid-row: 2; }
            .purchase-entry-card #paymentRows .payment-row > div:has(.js-pay-amount) { grid-column: 1 / -1; grid-row: 3; }
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-no) { grid-column: 1 / -1; grid-row: 4; }
            .purchase-entry-card #paymentRows .payment-row[data-mode="4"] > div:has(.js-cheque-date) { grid-column: 1 / -1; grid-row: 5; }
            .purchase-entry-card #paymentRows .payment-row :is(.global-select-input,.form-control,.form-select,.js-pay-remove),
            .purchase-entry-card .purchase-credit-group > :is(.input-group-text,.form-control) { min-height: 44px !important; height: 44px; }
            .purchase-entry-card .purchase-summary-row { grid-template-columns: minmax(0,1fr) minmax(90px,115px); column-gap: 8px; }
            .purchase-entry-card .purchase-summary-row > :last-child { grid-column: 2; }
            .purchase-entry-card .purchase-summary-discount > :first-child,
            .purchase-entry-card .purchase-summary-round > :first-child { grid-column: 1 / -1; }
            .purchase-entry-card .purchase-summary-discount > .purchase-discount,
            .purchase-entry-card .purchase-round-control { grid-column: 1; grid-row: 2; }
            .purchase-entry-card .purchase-summary-discount > :last-child,
            .purchase-entry-card .purchase-summary-round > :last-child { grid-row: 2; }
            .purchase-entry-card .purchase-summary-grand > :first-child { grid-column: 1; }
            .purchase-entry-card #savePurchase { width: 100%; min-height: 44px !important; }
        }
        /* Amount pair remains visible in both HSN modes. */
        .purchase-entry-card .purchase-amount-entry .form-control { text-align: right; }
        .purchase-entry-card .purchase-amount-entry .purchase-pair-field { min-width: 0; }
        .purchase-entry-card .purchase-amount-note { display:block; color:var(--ui-text-2); font-size:.7rem; overflow-wrap:anywhere; }
        @container purchase-items (max-width: 999px) {
            .purchase-entry-card .purchase-items-table td.purchase-amount-entry { grid-column: 1 / -1; }
        }
    
        .purchase-credit-available { display:flex; align-items:center; gap:6px; flex-wrap:wrap; }
        #openSupplierCredit { min-width:32px; height:32px; padding:4px 8px; font-size:20px; line-height:1; }
        #supplierCreditDialog { width:min(520px,calc(100% - 24px)); max-height:calc(100dvh - 32px); overflow:auto; padding:0; border:1px solid var(--ui-border); border-radius:12px; background:var(--ui-surface); color:var(--ui-text); margin:auto; }
        #supplierCreditDialog::backdrop { background:var(--ui-overlay); }
        #supplierCreditDialog [hidden] { display:none!important; }
        .sc-head,.sc-body,.sc-foot { padding:16px; }
        .sc-head { display:flex; align-items:center; justify-content:space-between; border-bottom:1px solid var(--ui-border); }
        .sc-body { display:grid; gap:12px; }
        .sc-field { display:grid; gap:6px; min-width:0; }
        .sc-foot { display:flex; justify-content:flex-end; flex-wrap:wrap; gap:8px; border-top:1px solid var(--ui-border); }
        .sc-history { display:grid; gap:8px; }
        .sc-history-item { border:1px solid var(--ui-border); border-radius:8px; padding:10px; overflow-wrap:anywhere; display:grid; gap:4px; }
        .sc-history-item button { justify-self:start; }
        .sc-history-actions { display:flex; flex-wrap:wrap; gap:8px; margin-top:4px; }
        #scMessage { color:var(--danger); overflow-wrap:anywhere; }


        #sellingRateDialog { width:min(1120px,calc(100% - 24px)); max-height:calc(100dvh - 32px); overflow:auto; padding:0; border:1px solid var(--ui-border); border-radius:12px; background:var(--ui-surface); color:var(--ui-text); margin:auto; }
        #sellingRateDialog::backdrop { background:var(--ui-overlay); }
        #sellingRateDialog .sc-body { gap:8px; }
        #srList { display:grid; gap:8px; }
        .sr-list-header,.sr-list-item { display:grid; grid-template-columns:minmax(100px,1.15fr) minmax(110px,1fr) minmax(75px,.8fr) minmax(65px,.65fr) minmax(85px,.8fr) minmax(230px,1.7fr); align-items:center; gap:8px; }
        .sr-list-header { font-weight:600; padding-bottom:6px; border-bottom:1px solid var(--ui-border); }
        .sr-list-item { padding:3px 0; overflow-wrap:anywhere; }
        .sr-list-item label { min-width:0; margin:0; }
        .sr-list-item input { min-width:0; width:100%; text-align:right; }
        .sr-list-item input[aria-invalid="true"] { border-color:var(--danger,#dc2626)!important; }
        #srMessage { color:var(--danger); overflow-wrap:anywhere; }
        .sr-field { min-width:0; }
        .sr-field small { display:none; }
        .sr-field .sr-rate-equivalent { display:block; margin-top:3px; font-size:.72rem; color:var(--ui-text-muted,inherit); overflow-wrap:anywhere; }
        .sr-rate-pair { display:flex; align-items:stretch; gap:0; }
        .sr-rate-part { flex:1 1 0; min-width:0; display:grid; align-content:start; gap:3px; }
        .sr-rate-part + .sr-rate-part input { border-top-left-radius:0; border-bottom-left-radius:0; margin-left:-1px; width:calc(100% + 1px); }
        .sr-rate-part:has(+ .sr-rate-part) input { border-top-right-radius:0; border-bottom-right-radius:0; }
        .sr-rate-part input:focus { position:relative; z-index:1; }
        .sr-field .sr-unit-caption { display:block; font-size:.72rem; color:var(--ui-text-muted,inherit); text-align:center; overflow-wrap:anywhere; }
        #srUnit { color:var(--ui-text-muted,inherit); }
        #srMessage:empty, .sr-item-note:empty { display:none; }
        @media(max-width:860px) { .sr-list-item .sr-rate-field { grid-column:1/-1; } }

        .sr-field .sr-rate-equivalent[hidden] { display:none!important; }
        .sr-field select { width:100%; min-width:0; }
        .sr-price-input[readonly] { background:var(--ui-surface-muted,rgba(128,128,128,.08)); }
        .sr-item-note { grid-column:1/-1; font-size:12px; color:var(--danger,#dc2626); }
        @media(max-width:860px) { .sr-list-header { display:none; } .sr-list-item { grid-template-columns:minmax(0,1fr) minmax(0,1fr); border:1px solid var(--ui-border); border-radius:8px; padding:10px; } .sr-list-item > strong { grid-column:1/-1; } .sr-field small { display:block; margin-bottom:4px; } #sellingRateDialog .sc-body { padding:12px; } }
        .purchase-entry-card .purchase-items-table [hidden] { display:none!important; }
        .purchase-entry-card .purchase-items-table col[hidden] { display:none!important; }
        .purchase-entry-card .purchase-price-actions { display:flex; flex-wrap:wrap; justify-content:center; gap:3px; }
        .purchase-entry-card .purchase-price-actions .js-selling-modal { display:inline-flex; align-items:center; justify-content:center; width:30px; height:30px; padding:2px; min-height:30px!important; }
        .purchase-entry-card .purchase-price-actions .js-selling-modal svg { width:14px; height:14px; }
        .purchase-entry-card .purchase-selling-name { display:block; font-size:.68rem; text-align:center; color:var(--ui-text-2); white-space:nowrap; margin-top:2px; }
        .purchase-entry-card .purchase-expiry-inline { display:grid; gap:3px; margin-top:5px; }
        .purchase-entry-card .purchase-expiry-inline label { font-size:.72rem; color:var(--ui-text-2); margin:0; }
        .purchase-entry-card .purchase-items-table .js-selling-rate { text-align:right; }
        .purchase-entry-card .purchase-items-table .purchase-price-actions { align-items:center; }
        .purchase-entry-card .purchase-items-table .purchase-amount-entry input[readonly] { cursor:default; }
        /* Column widths follow visible fields. */
        @container purchase-items (max-width: 999px) {
            .purchase-entry-card .purchase-items-table td.purchase-selling-cell { grid-column:auto; }
            .purchase-entry-card .purchase-price-actions { justify-content:flex-end; gap:8px; }
            .purchase-entry-card .purchase-price-actions .js-selling-modal { width:44px; height:44px; min-height:44px!important; }
        }
        .purchase-entry-card .purchase-price-pair input { text-align:right; }
        .purchase-entry-card .purchase-price-pair .purchase-unit-caption { display:block; text-align:center; font-size:.68rem; color:var(--ui-text-2); margin-top:2px; overflow-wrap:anywhere; line-height:1.15; }
        .purchase-entry-card .purchase-price-pair .purchase-unit-caption:empty { display:none; }
        @container purchase-items (max-width: 520px) {
            .purchase-entry-card .purchase-items-table td[data-label="MRP"],
            .purchase-entry-card .purchase-items-table td[data-label="Rate"] { grid-column:1/-1; }
        }
</style>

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



            <script src="assets/js/validation.js"></script>







            <div class="card purchase-entry-card">



                <div class="card-header d-flex justify-content-between align-items-center gap-2 flex-wrap">



                    <h2 class="m-0" id="formTitle">Purchase Entry</h2>



                    <a href="purchase-list.php" class="btn btn-outline-secondary btn-sm">



                        <i data-lucide="list"></i> Purchase List



                    </a>



                </div>







                <div class="card-body">



                    <div class="row g-3">



                        <div class="col-12 col-md-6 col-xl-2 field">



                            <label>Purchase No.</label>



                            <input id="purchaseNo" class="form-control" readonly>



                        </div>



                        <div class="col-12 col-md-6 col-xl-2 field">



                            <label class="required">Purchase Date</label>



                            <input id="purchaseDate" type="date" class="form-control" required>



                        </div>



                        <div class="col-12 col-md-6 col-xl-4 field">



                            <label class="required">Supplier</label>



                            <select id="supplierRef" class="form-select" data-placeholder="Select Supplier" data-global-select required>



                                <option value="">Select Supplier</option>



                            </select>



                        </div>



                        <div class="col-12 col-md-6 col-xl-2 field">



                            <label class="required">Invoice No.</label>



                            <input id="invoiceNo" class="form-control" maxlength="100" autocomplete="off" placeholder="Invoice No." required>



                        </div>



                        <div class="col-12 col-md-6 col-xl-2 field">



                            <label class="required">Invoice Date</label>



                            <input id="invoiceDate" type="date" class="form-control" required>



                        </div>



                    </div>



                </div>







                <div class="border-top purchase-items-scroll" id="purchaseItemsScroll" role="region" aria-label="Purchase items">



                    <table class="table align-middle mb-0 purchase-items-table">



                        <colgroup>
                            <col data-purchase-column="product" data-weight="24">
                            <col data-purchase-column="hsn" data-weight="17" id="purchaseHsnTaxColumnCol">
                            <col data-purchase-column="qty" data-weight="13">
                            <col data-purchase-column="free" data-weight="13">
                            <col data-purchase-column="expiry" data-weight="11" id="purchaseExpiryCol">
                            <col data-purchase-column="mrp" data-weight="14">
                            <col data-purchase-column="rate" data-weight="15">
                            <col data-purchase-column="discount" data-weight="14">
                            <col data-purchase-column="amount" data-weight="19" id="purchaseAmountEntryCol">
                            <col data-purchase-column="selling" data-weight="12" id="purchaseSellingCol" hidden>
                            <col data-purchase-column="action" data-weight="9" id="purchaseActionCol">
                        </colgroup>



                        <thead>



                        <tr>



                            <th data-purchase-column="product">Product</th>



                            <th data-purchase-column="hsn" id="purchaseHsnTaxColumnHeader">HSN / Tax Type</th>



                            <th data-purchase-column="qty">Qty</th>



                            <th data-purchase-column="free">Free Qty</th>



                            <th data-purchase-column="expiry" id="purchaseExpiryHeader">Expiry</th>



                            <th data-purchase-column="mrp">MRP</th>



                            <th data-purchase-column="rate" title="Enter either unit rate; the other is calculated automatically">Rate</th>



                            <th data-purchase-column="discount">Discount</th>



                            <th data-purchase-column="amount" id="purchaseAmountEntryHeader" title="Line amount after item discount (before overall discount)">Amount (Excl. / Incl.)</th>
                            



                            <th data-purchase-column="selling" id="purchaseSellingHeader" hidden>Selling Rate</th>
                            <th data-purchase-column="action" class="text-center">Action</th>



                        </tr>



                        </thead>



                        <tbody id="itemRows"></tbody>



                    </table>



                </div>







                <div class="card-body border-top purchase-settlement-body">



                    <div class="row g-4 purchase-settlement-layout">



                        <div class="col-12 col-xl-7 purchase-payment-panel">



                            <div class="fw-bold purchase-payment-heading">Payment</div>







                            <div id="createSettlement">



                                <div class="purchase-credit-row">



                                    <div class="purchase-credit-available">



                                        <span>Available Credit: <strong id="availableCredit">₹0.00</strong></span>
                                        <button id="openSupplierCredit" type="button" class="btn btn-outline-success" title="Add / view supplier credit" aria-label="Add or view supplier credit">+</button>



                                    </div>



                                    <div class="purchase-credit-control">



                                        <div class="purchase-input-group purchase-credit-group">



                                            <label class="input-group-text" for="creditAmount">Use Credit</label>



                                            <input id="creditAmount" type="text" inputmode="decimal" class="form-control"



                                                   data-validation="decimal" data-decimal-places="2" value="0">



                                        </div>



                                    </div>



                                </div>







                                <div class="purchase-payment-methods">



                                    <button type="button" class="btn btn-outline-success btn-sm js-payment-mode" data-mode="1">Cash</button>



                                    <button type="button" class="btn btn-outline-primary btn-sm js-payment-mode" data-mode="2">UPI</button>



                                    <button type="button" class="btn btn-outline-info btn-sm js-payment-mode" data-mode="3">Bank</button>



                                    <button type="button" class="btn btn-outline-warning btn-sm js-payment-mode" data-mode="4">Cheque</button>



                                </div>







                                <div id="paymentRows"></div>







                                <div class="purchase-payment-totals">



                                    <span>Paid: <strong id="paidTotal">₹0.00</strong></span>



                                    <span>Credit: <strong id="creditUsedTotal">₹0.00</strong></span>



                                    <span>Balance: <strong id="balanceTotal">₹0.00</strong></span>



                                </div>



                            </div>







                            <div id="editSettlement" class="border rounded p-3" hidden>



                                <div class="d-flex gap-4 flex-wrap mb-2">



                                    <span>Already Paid: <strong id="existingPaid">₹0.00</strong></span>



                                    <span>Settlement Discount: <strong id="existingDiscount">₹0.00</strong></span>



                                    <span>Credit Used: <strong id="existingCredit">₹0.00</strong></span>



                                    <span>Live Balance: <strong id="existingBalance">₹0.00</strong></span>



                                </div>



                                <small class="text-muted">



                                    Active settlement exists for this Purchase.



                                    Purchase Edit will not change the payment, settlement discount or credit.



                                    The revised Grand Total cannot be lower than the already settled amount.



                                </small>



                            </div>







                            <div id="editNoSettlement" class="border rounded p-3" hidden>



                                <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">



                                    <span class="fw-semibold">No Existing Settlement</span>



                                    <span>



                                        Outstanding:



                                        <strong id="noSettlementBalance">₹0.00</strong>



                                    </span>



                                </div>



                                <small class="text-muted">



                                    The previous Supplier Payment has been deleted or no active settlement exists.



                                    You can edit this Purchase normally.



                                </small>



                            </div>



                        </div>







                        <div class="col-12 col-xl-5 purchase-summary-panel">



                            <div class="purchase-summary-row">



                                <span>Sub Total</span><strong id="subTotal">₹0.00</strong>



                            </div>



                            <div class="purchase-summary-row">



                                <span>Item Discount</span><strong id="discountTotal">₹0.00</strong>



                            </div>



                            <div class="purchase-summary-row purchase-summary-discount">



                                <div class="purchase-summary-label"><span>Overall Discount</span></div>



                                <div class="purchase-discount purchase-paired-group purchase-overall-pair" role="group" aria-label="Overall Discount">
                                    <div class="purchase-pair-field"><input id="overallDiscountFixed" type="text" inputmode="decimal" class="form-control form-control-sm" data-validation="decimal" data-decimal-places="4" value="0" placeholder="Fixed" aria-label="Fixed overall discount in rupees"><small class="purchase-unit-caption">₹</small><input type="hidden" id="overallDiscountType" value="1"><input type="hidden" id="overallDiscountValue" value="0"></div>
                                    <div class="purchase-pair-field"><input id="overallDiscountPercent" type="text" inputmode="decimal" class="form-control form-control-sm" data-validation="decimal" data-decimal-places="4" value="0" placeholder="%" aria-label="Overall discount percentage"><small class="purchase-unit-caption">%</small></div>
                                </div>

                                <div class="purchase-summary-amount"><strong id="overallDiscountAmount">₹0.00</strong></div>



                            </div>



                            <div class="purchase-summary-row">



                                <span>GST</span><strong id="gstTotal">₹0.00</strong>



                            </div>



                            <div class="purchase-summary-row purchase-summary-round">



                                <span>Round Off</span>



                                <div class="purchase-round-control"><button id="roundToggle" type="button" class="btn btn-outline-secondary btn-sm">Round Off</button></div>
                                <strong id="roundOffAmount">₹0.00</strong>



                            </div>



                            <hr class="my-2">



                            <div class="purchase-summary-row purchase-summary-grand">



                                <strong>GRAND TOTAL</strong>



                                <strong id="grandTotal" class="fs-5">₹0.00</strong>



                            </div>



                        </div>



                    </div>



                </div>







                <div class="card-footer d-flex justify-content-end">



                    <button id="savePurchase" type="button" class="btn btn-primary">



                        <i data-lucide="save"></i> SAVE PURCHASE



                    </button>



                </div>



            </div>



        </section>



        <?php require __DIR__ . '/include/footer.php'; ?>



    </main>



</div>







<dialog id="supplierCreditDialog" aria-labelledby="scTitle">
    <div class="sc-head"><strong id="scTitle">Add Supplier Credit</strong><button id="scClose" type="button" class="btn btn-outline-secondary" aria-label="Close">×</button></div>
    <div class="sc-body">
        <div id="scSupplier" class="fw-bold"></div>
        <div>Available Credit: <strong id="scBalance">₹0.00</strong></div>
        <form id="scForm" class="sc-body" style="padding:0">
            <div class="sc-field"><label for="scAmount">Credit Amount (₹) *</label><input id="scAmount" class="form-control" type="text" inputmode="decimal" placeholder="Enter amount" required maxlength="15"></div>
            <div class="sc-field"><label for="scRemarks">Remarks *</label><textarea id="scRemarks" class="form-control" rows="3" maxlength="500" placeholder="Incentive, achievement amount, etc." required></textarea></div>
            <div class="sc-foot" style="padding:12px 0 0"><button type="button" id="scCancelEdit" class="btn btn-outline-secondary" hidden>Cancel Edit</button><button type="submit" id="scSave" class="btn btn-primary" disabled>Save Credit</button></div>
        </form>
        <div id="scMessage" role="status" aria-live="polite"></div>
        <strong>Recent Additional Credits</strong><div id="scHistory" class="sc-history"></div>
    </div>
    <div class="sc-foot"><button type="button" id="scDone" class="btn btn-outline-secondary">Close</button></div>
</dialog>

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

<dialog id="sellingRateDialog" aria-labelledby="srTitle">
    <div class="sc-head"><strong id="srTitle">Sales Type Pricing</strong><button id="srClose" type="button" class="btn btn-outline-secondary" aria-label="Close">×</button></div>
    <div class="sc-body">
        <strong id="srProduct"></strong><div id="srUnit" class="small"></div>
        <div id="srCost" class="small"></div>
        <div class="sr-list-header"><span>Sales Type</span><span>Markup Type</span><span>Markup Value</span><span>Profit GST %</span><span>Pricing</span><span id="srRateHeading">Selling Rate (₹)</span></div>
        <div id="srList"></div>
        <div id="srMessage" role="status" aria-live="polite"></div>
    </div>
    <div class="sc-foot"><button id="srCancel" type="button" class="btn btn-outline-secondary">Cancel</button><button id="srApply" type="button" class="btn btn-primary">Apply Pricing</button></div>
</dialog>
<script>



(function () {



    "use strict";







    var products = [];



    var suppliers = [];



    var accounts = [];



    var hsns = [];



    var productByRef = {};



    var productByCode = {};



    var supplierByRef = {};



    var supplierByCode = {};



    var hsnByRef = {};



    var hsnByCode = {};



    var rowCounter = 0;



    var supplierSelect = null;







    var branchContext = {};



    var editRef = new URLSearchParams(window.location.search).get("ref") || "";



    var editMode = editRef !== "";



    var existingSettlement = {paid:0, discount:0, credit:0};



    // Visibility only. HSN and tax values remain in the DOM and save payload.
    var purchaseHsnTaxColumnVisible = true;
    var purchaseExpiryColumnVisible = true;
    var canEditSellingRates = false;
    var canCreateProducts = false;
    var quickProductDialog=document.getElementById("quickProductDialog"), quickProductFrame=document.getElementById("quickProductFrame");
    var quickProductClose=document.getElementById("quickProductClose"), quickProductStatus=document.getElementById("quickProductStatus"), quickProductMessage=document.getElementById("quickProductMessage"), quickProductRetry=document.getElementById("quickProductRetry");
    var quickProductRow=null, quickProductName="", quickProductBusy=false, quickProductSaved=null, quickProductEpoch=0;
    function qpStatus(message,retry){quickProductMessage.textContent=message;quickProductStatus.hidden=!message;quickProductRetry.hidden=!retry;}
    function qpBusy(value){quickProductBusy=value;quickProductClose.disabled=value;}
    function qpClose(){if(!quickProductBusy)quickProductDialog.close();}
    quickProductClose.addEventListener("click",qpClose);
    quickProductDialog.addEventListener("cancel",function(event){if(quickProductBusy)event.preventDefault();});
    quickProductDialog.addEventListener("close",function(){quickProductEpoch++;quickProductRow=null;quickProductSaved=null;quickProductName="";qpBusy(false);quickProductFrame.hidden=true;quickProductFrame.removeAttribute("srcdoc");quickProductFrame.src="about:blank";});
    async function qpLoad(){
        var epoch=++quickProductEpoch; qpStatus("Loading Product Master…",false);quickProductFrame.hidden=true;
        try{
            // Reuse the trusted same-origin form. A srcdoc frame isolates all form IDs,
            // master modals and Global Select panels without relaxing server framing headers.
            var url=new URL("product-form.php?purchase_quick_add=1",window.location.href);
            var response=await fetch(url.href,{credentials:"same-origin",redirect:"error",cache:"no-store"});
            if(!response.ok)throw new Error("Unable to load Product Master (HTTP "+response.status+").");
            var html=await response.text();
            if(!html.includes('name="distributor-product-quick-add" content="1"'))throw new Error("Install the updated product-form.php before using Quick Add.");
            if(epoch!==quickProductEpoch||!quickProductDialog.open)return;
            quickProductFrame.srcdoc=html;quickProductFrame.hidden=false;
        }catch(error){if(epoch===quickProductEpoch&&quickProductDialog.open)qpStatus(error.message||"Unable to load Product Master.",true);}
    }
    function qpOpen(row,query){
        if(!canCreateProducts||!row.isConnected||quickProductDialog.open)return;
        quickProductRow=row;quickProductName=String(query||"").trim();quickProductSaved=null;
        if(!quickProductName)return;
        quickProductDialog.showModal();qpLoad();
    }
    async function qpRefreshSaved(){
        if(!quickProductSaved||quickProductBusy)return;
        qpBusy(true);qpStatus("Product saved. Refreshing Purchase Entry…",false);
        var epoch=quickProductEpoch, saved=quickProductSaved, target=quickProductRow;
        try{
            // Do not reload the form or replace encrypted refs already in unsaved rows.
            var response=await App.api("api/purchases.php?options=1"), data=response.data||{};
            if(epoch!==quickProductEpoch||!quickProductDialog.open)return;
            if(Number((data.branch||{}).branch_id)!==Number(branchContext.branch_id))throw new Error("Active branch changed. Reopen Purchase Entry in the correct branch.");
            var code=String(saved.product_code||"").trim().toLowerCase();
            var fresh=(data.products||[]).find(p=>String(p.product_code||"").trim().toLowerCase()===code);
            if(!code||!fresh)throw new Error("Product was saved but is not in the active purchase product list. Check its status and branch.");
            // Newly created HSNs must be available before selectProduct reads the defaults.
            (data.hsns||[]).forEach(function(h){
                var key=String(h.hsn_code||"").trim().toLowerCase();
                if(hsnByCode[key])return;
                hsns.push(h);hsnByCode[key]=h;hsnByRef[h.ref]=h;
                document.querySelectorAll("#itemRows .js-hsn").forEach(function(el){el.add(new Option(h.hsn_code+" - "+Number(h.gst_rate||0)+"%",h.ref));});
            });
            var existing=productByCode[code];
            if(existing){fresh=Object.assign({},fresh,{ref:existing.ref});products=products.map(p=>p.ref===existing.ref?fresh:p);}
            else products.push(fresh);
            productByRef[fresh.ref]=fresh;productByCode[code]=fresh;
            document.querySelectorAll("#itemRows .purchase-item-row").forEach(function(row){
                if(row._productSelect)row._productSelect.addOption({value:fresh.ref,text:productLabel(fresh)},false);
            });
            qpBusy(false);quickProductDialog.close();
            if(target&&target.isConnected&&target._productSelect){
                // Dispatch exactly one normal product change; existing handler fills units, HSN, MRP and pricing.
                target._productSelect.selectValue(fresh.ref,false);
            }
            toast("Product created and added to Purchase Entry.","success");
        }catch(error){if(epoch===quickProductEpoch&&quickProductDialog.open){qpBusy(false);qpStatus((error.message||"Unable to refresh product list.")+" The product is already saved; retry refresh instead of creating it again.",true);}}
    }
    quickProductRetry.addEventListener("click",function(){if(quickProductSaved)qpRefreshSaved();else qpLoad();});
    window.addEventListener("message",function(event){
        if(!quickProductDialog.open||event.origin!==window.location.origin||event.source!==quickProductFrame.contentWindow||!event.data||event.data.channel!=="distributor:quick-product")return;
        var msg=event.data;
        if(msg.type==="ready"){
            if(Number(msg.branch_id)!==Number(branchContext.branch_id)){quickProductFrame.hidden=true;qpStatus("Active branch changed. Reopen Purchase Entry in the correct branch.",false);return;}
            qpStatus("",false);quickProductFrame.contentWindow.postMessage({channel:"distributor:quick-product",type:"prefill",name:quickProductName,branch_id:Number(branchContext.branch_id)},window.location.origin);
        }
        else if(msg.type==="error"){qpBusy(false);qpStatus(String(msg.message||"Unable to load Product Master."),true);}
        else if(msg.type==="busy"&&!quickProductSaved)qpBusy(msg.busy===true);
        else if(msg.type==="cancel")qpClose();
        else if(msg.type==="saved"&&!quickProductSaved){quickProductSaved={product_code:String(msg.product_code||""),ref:String(msg.ref||"")};qpBusy(false);quickProductFrame.hidden=true;qpRefreshSaved();}
    });
    var srDialog = document.getElementById("sellingRateDialog");
    var srRow = null;
    function srRates(row) {
        var p = productByRef[row.dataset.productRef];
        return p && Array.isArray(p.selling_rates) ? p.selling_rates : [];
    }
    function srIsSecondary(p) {
        return !!p && Number(p.secondary_unit_id)>0 && num(p.conversion)>0 &&
            Number(p.pricing_unit_id)===Number(p.secondary_unit_id);
    }
    function srUnit(p) {
        return p ? (srIsSecondary(p) ? p.secondary_unit : p.primary_unit) || "unit" : "unit";
    }
    function srRateLabel(p) { return "Selling Rate (₹ / "+srUnit(p)+")"; }
    // Display only: never round-trip this equivalent into the saved pricing unit.
    function srEquivalent(p,raw) {
        if(!p || Number(p.secondary_unit_id)<=0 || num(p.conversion)<=0 || !p.secondary_unit || !p.primary_unit || !srValid(raw))return "";
        var secondary=srIsSecondary(p), rate=Number(raw), conv=num(p.conversion);
        var converted=secondary?rate*conv:rate/conv;
        if(!Number.isFinite(converted))return "";
        return "Equivalent ₹"+converted.toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:4})+" / "+(secondary?p.primary_unit:p.secondary_unit);
    }
    // Convert an equivalent-unit edit into the existing two-decimal saved rate.
    // The second field is never persisted as an independent selling price.
    function srOtherRate(p,raw) {
        if(!purchaseHasSecondary(p) || !srValid(raw))return "";
        var rate=Number(raw),conv=num(p.conversion);
        return (srIsSecondary(p)?rate*conv:rate/conv).toFixed(4);
    }
    function srFromOther(p,raw) {
        if(!purchaseHasSecondary(p) || !/^\d+(?:\.\d{1,4})?$/.test(String(raw).trim()) || Number(raw)<=0)return "";
        var rate=Number(raw),conv=num(p.conversion);
        var value=srIsSecondary(p)?rate/conv:rate*conv;
        if(!Number.isFinite(value))return "";
        var result=round2(value).toFixed(2);
        return srValid(result)?result:"";
    }
    function srDescribeBoth(p,value,places) {
        var v=Number(value)||0, conv=num(p.conversion), dual=purchaseHasSecondary(p), small=srIsSecondary(p);
        function fmt(n,d) {return "₹"+n.toLocaleString("en-IN",{minimumFractionDigits:2,maximumFractionDigits:d});}
        if(!dual)return fmt(v,places)+" / "+srUnit(p);
        return fmt(small?v*conv:v,places)+" / "+(p.primary_unit||"Primary")+" · "+fmt(small?v:v/conv,places)+" / "+(p.secondary_unit||"Secondary");
    }
    function srFormula(cost,type,markup,gst) { return round2(cost+(Number(type)===2?num(markup):cost*num(markup)/100)*(1+num(gst)/100)); }
    function srCost(row) { return row._batchEffectiveCost || 0; }
    function srCap(row) {
        var p=productByRef[row.dataset.productRef]; if(!p)return 0;
        var cap=num(row.querySelector(".js-mrp").value), primary=Number(p.primary_unit_id), secondary=Number(p.secondary_unit_id), conv=num(p.conversion);
        var pu=Number(p.pricing_unit_id)||primary, mu=Number(row.querySelector(".js-mrp-unit").value)||primary;
        if(conv>0 && pu!==mu) {if(pu===secondary&&mu===primary)cap/=conv;else if(pu===primary&&mu===secondary)cap*=conv;}
        return cap/(1+Math.max(0,calculateLine(row).gstRate)/100);
    }
    // One MRP quoted in either unit. The most recently edited input owns
    // the persisted value/unit; the other is a converted display, not a second MRP.
    function purchaseHasSecondary(p) {
        return !!p && Number(p.secondary_unit_id)>0 && num(p.conversion)>0;
    }
    function purchasePairField(row,selector,label,visible) {
        var input=row.querySelector(selector);
        syncQtyGroup(input,label,visible);
        input.closest('.purchase-pair-field').querySelector('.purchase-unit-caption').textContent=label;
    }
    function configurePurchasePricePairs(row,p) {
        var primary=p?(p.primary_unit||'Primary'):'';
        var secondary=purchaseHasSecondary(p)?(p.secondary_unit||'Secondary'):'';
        purchasePairField(row,'.js-mrp-primary',primary||'MRP',true);
        purchasePairField(row,'.js-mrp-secondary',secondary||'Secondary MRP',!!secondary);
        purchasePairField(row,'.js-rate',primary||'Rate',true);
        purchasePairField(row,'.js-rate-secondary',secondary||'Secondary Rate',!!secondary);
        if(!secondary) {
            row.querySelector('.js-mrp-secondary').value='';
            row.querySelector('.js-rate-secondary').value='';
        }
    }
    function setPurchaseMrpUnit(row,p,unit) {
        configurePurchasePricePairs(row,p);
        var el=row.querySelector('.js-mrp-unit');
        if(!p){el.value='';return;}
        var primary=Number(p.primary_unit_id),secondary=Number(p.secondary_unit_id);
        var chosen=Number(unit)||Number(p.mrp_unit_id)||primary;
        el.value=String(purchaseHasSecondary(p)&&chosen===secondary?secondary:primary);
        syncPurchaseMrpPair(row);
    }
    function syncPurchaseMrpPair(row,keep) {
        var p=productByRef[row.dataset.productRef];if(!p)return;
        var stored=row.querySelector('.js-mrp').value;
        var small=purchaseHasSecondary(p)&&Number(row.querySelector('.js-mrp-unit').value)===Number(p.secondary_unit_id);
        var value=num(stored),conv=num(p.conversion);
        var primary=row.querySelector('.js-mrp-primary'), secondary=row.querySelector('.js-mrp-secondary');
        if(primary!==keep)primary.value=stored===''?'':(small?value*conv:value).toFixed(2);
        if(secondary!==keep)secondary.value=stored===''||!purchaseHasSecondary(p)?'':(small?value:value/conv).toFixed(2);
        primary.title='MRP per '+(p.primary_unit||'primary')+(small?' (converted)':' (saved unit)');
        secondary.title='MRP per '+(p.secondary_unit||'secondary')+(small?' (saved unit)':' (converted)');
    }
    // Match the shared decimal sanitizer before calculating (the shared input
    // handler runs later). Pasted comma-separated amounts work as well.
    function purchasePairDecimal(input,places) {
        var text=String(input.value||'').replace(/[^0-9.-]/g,'');
        var negative=text.charAt(0)==='-'; text=text.replace(/-/g,'');
        var dot=text.indexOf('.');
        var whole=(dot<0?text:text.slice(0,dot)).replace(/\D/g,'');
        var fraction=dot<0?'':text.slice(dot+1).replace(/\D/g,'').slice(0,places);
        var raw=(negative?'-':'')+whole+(dot<0?'':'.'+fraction);
        if(input.value!==raw)input.value=raw;
        return raw;
    }
    function updatePurchaseMrpPair(row,input) {
        var p=productByRef[row.dataset.productRef];if(!p)return;
        var small=input.classList.contains('js-mrp-secondary');
        if(small&&!purchaseHasSecondary(p))return;
        var raw=purchasePairDecimal(input,2);
        row.querySelector('.js-mrp-unit').value=String(small?p.secondary_unit_id:p.primary_unit_id);
        row.querySelector('.js-mrp').value=raw===''?'':round2(num(raw)).toFixed(2);
        syncPurchaseMrpPair(row,input);
    }
    function syncPurchaseRatePair(row,keep) {
        var p=productByRef[row.dataset.productRef];
        var primary=row.querySelector('.js-rate'),secondary=row.querySelector('.js-rate-secondary');
        if(secondary===keep)return;
        secondary.value=purchaseHasSecondary(p)&&primary.value.trim()!==''?(num(primary.value)/num(p.conversion)).toFixed(4):'';
    }
    function updatePurchaseSecondaryRate(row,input) {
        var p=productByRef[row.dataset.productRef];if(!purchaseHasSecondary(p))return;
        var raw=purchasePairDecimal(input,4);
        row.querySelector('.js-rate').value=raw===''?'':(num(raw)*num(p.conversion)).toFixed(4);
    }
    // The existing API stores one discount mode/value. The other input is a
    // calculated equivalent, never a second discount. Preserve the edited mode.
    function setPurchaseDiscount(row,type,value) {
        row.querySelector('.js-discount-type').value=Number(type)===2?'2':'1';
        row.querySelector('.js-discount-value').value=value==null?'0':String(value);
        syncPurchaseDiscountPair(row);
    }
    function syncPurchaseDiscountPair(row,line,keep) {
        var fixed=row.querySelector('.js-discount-fixed'),percent=row.querySelector('.js-discount-percent');
        var type=Number(row.querySelector('.js-discount-type').value)===2?2:1;
        var raw=row.querySelector('.js-discount-value').value;
        var value=num(raw);
        line=line||calculateLine(row);
        var gross=line.gross;
        var valid=value>=0&&(type===1?value<=100:round2(value)<=gross);
        var source=type===2?fixed:percent,mirror=type===2?percent:fixed;
        if(source!==keep)source.value=raw;
        if(mirror!==keep) {
            if(!valid) mirror.value='';
            else if(type===1) mirror.value=line.discount.toFixed(2);
            else mirror.value=gross>0?(line.discount/gross*100).toFixed(4):(value===0?'0':'');
        }
    }
    function updatePurchaseDiscountPair(row,input) {
        var raw=purchasePairDecimal(input,4);
        row.querySelector('.js-discount-type').value=input.classList.contains('js-discount-fixed')?'2':'1';
        row.querySelector('.js-discount-value').value=raw;
    }

    function setPurchaseOverallDiscount(type,value) {
        document.getElementById('overallDiscountType').value=Number(type)===2?'2':'1';
        document.getElementById('overallDiscountValue').value=value==null?'0':String(value);
        // Edit hydration uses the same hidden canonical fields as the save payload.
        document.getElementById('overallDiscountFixed').value=Number(type)===2?String(value==null?0:value):'';
        document.getElementById('overallDiscountPercent').value=Number(type)===2?'':String(value==null?0:value);
    }
    function syncPurchaseOverallDiscountPair(base,amount,keep) {
        var type=Number(document.getElementById('overallDiscountType').value)===2?2:1;
        var raw=document.getElementById('overallDiscountValue').value, value=num(raw);
        var fixed=document.getElementById('overallDiscountFixed'), percent=document.getElementById('overallDiscountPercent');
        var source=type===2?fixed:percent, mirror=type===2?percent:fixed;
        var valid=value>=0&&(type===1?value<=100:round2(value)<=base);
        if(source!==keep)source.value=raw;
        if(mirror!==keep) {
            if(!valid)mirror.value='';
            else if(type===1)mirror.value=amount.toFixed(2);
            else mirror.value=base>0?(amount/base*100).toFixed(4):(value===0?'0':'');
        }
    }
    function updatePurchaseOverallDiscountPair(input) {
        var raw=purchasePairDecimal(input,4);
        document.getElementById('overallDiscountType').value=input.id==='overallDiscountFixed'?'2':'1';
        document.getElementById('overallDiscountValue').value=raw;
        calculateTotals();
    }

    function srState(row,entry) {
        var change=(row._sellingChanges||{})[entry.sales_type_id];
        if(change) return Object.assign({},change);
        var saved=(row._savedBatchPrices||{})[entry.sales_type_id];
        return {mode:saved?"manual":"auto",markup_type:Number(entry.markup_type),markup_value:num(entry.markup_value),profit_gst_percent:num(entry.profit_gst_percent),rate:Number(saved?saved.rate:entry.rate).toFixed(2)};
    }
    function srValue(row,entry) {
        var state=srState(row,entry), cost=srCost(row);
        if(state.mode==="auto") {if(cost<=0)return "";var v=srFormula(cost,state.markup_type,state.markup_value,state.profit_gst_percent);return v>0?Number(v).toFixed(2):"";}
        return Number(state.rate).toFixed(2);
    }
    function srUpdateLayout() {
        var rows=Array.from(document.querySelectorAll("#itemRows .purchase-item-row"));
        var single=rows.some(r=>srRates(r).length===1), multiple=rows.some(r=>srRates(r).length>0);
        document.getElementById("purchaseSellingCol").hidden=!single;
        var header=document.getElementById("purchaseSellingHeader");
        header.hidden=!single;
        header.textContent="Selling Rate (₹)";
        header.title="Selling rate excluding GST, per Product Master Pricing Unit";
        document.getElementById("purchaseItemsScroll").classList.toggle("has-multiple-prices",multiple);
        rows.forEach(function(r){
            var rates=srRates(r), input=r.querySelector(".js-selling-rate"), name=r.querySelector(".purchase-selling-name");
            var cell=r.querySelector(".purchase-selling-cell"), p=productByRef[r.dataset.productRef];
            cell.hidden=!single;
            cell.dataset.label=rates.length===1?"Selling Rate (₹ / "+srUnit(p)+")":"Selling Rate";
            input.hidden=rates.length!==1; name.hidden=rates.length!==1;
            input.disabled=!canEditSellingRates || rates.length!==1;
            r.querySelector(".js-selling-modal").hidden=rates.length===0;
            if(rates.length===1){
                if(document.activeElement!==input) input.value=srValue(r,rates[0]);
                var unit=srUnit(p);
                var equivalent=srEquivalent(p,input.value);
                name.textContent=unit;
                input.dataset.rateDetail=rates[0].name+(equivalent?" · "+equivalent:"");
                input.placeholder="₹ / "+unit;
                input.setAttribute("aria-label",srRateLabel(p));
                input.title=srRateLabel(p)+" · "+input.dataset.rateDetail+" · Clear to restore Auto";
            }else{input.value="";name.textContent="";input.title="";delete input.dataset.rateDetail;input.placeholder="Sell Rate";input.setAttribute("aria-label","Selling Rate");}
        });
        syncPurchaseColumnWidths();
    }
    function srInitialize(row) {
        row._sellingChanges={};
        row._savedBatchPrices={};
        srUpdateLayout();
    }
    function srSetChanges(row,changes) {
        row._sellingChanges=Object.assign({},changes);
        srUpdateLayout();
    }
    function srValid(raw) {return /^\d+(?:\.\d{1,2})?$/.test(String(raw).trim()) && Number(raw)>0 && Number(raw)<=9999999999999.99;}
    function srValidMarkup(raw) {return /^\d+(?:\.\d{1,2})?$/.test(String(raw).trim()) && Number(raw)<=9999999999999.99;}
    function srValidProfit(raw) {return /^\d+(?:\.\d{1,2})?$/.test(String(raw).trim()) && Number(raw)<=100;}
    function srShowList() {
        var list=document.getElementById("srList"), cost=srCost(srRow), cap=srCap(srRow), p=productByRef[srRow.dataset.productRef];
        var dual=purchaseHasSecondary(p), small=srIsSecondary(p);
        document.getElementById("srRateHeading").textContent="Selling Rate (₹)";
        list.replaceChildren();
        srRates(srRow).forEach(function(entry,index){
            var state=srState(srRow,entry), div=document.createElement("div");div.className="sr-list-item";
            var name=document.createElement("strong");name.textContent=entry.name;div.append(name);
            function field(title,control) {var wrap=document.createElement("div"),label=document.createElement("small");wrap.className="sr-field";label.textContent=title;control.setAttribute("aria-label",entry.name+" "+title);wrap.append(label,control);div.append(wrap);return control;}
            function select(options,value,title) {var el=document.createElement("select");el.className="form-control";options.forEach(function(opt){el.add(new Option(opt[1],opt[0]));});el.value=String(value);el.disabled=!canEditSellingRates;return field(title,el);}
            function input(value,title,readonly) {var el=document.createElement("input");el.className="form-control";el.type="text";el.inputMode="decimal";el.maxLength=16;el.value=value;el.readOnly=readonly;el.disabled=!canEditSellingRates;return field(title,el);}
            var type=select([[1,"Percentage (%)"],[2,"Fixed (₹)"]],state.markup_type,"Markup Type");
            var markup=input(Number(state.markup_value).toFixed(2),"Markup Value",false);
            var profit=input(Number(state.profit_gst_percent).toFixed(2),"Profit GST (%)",false);
            var mode=select([["auto","Auto"],["manual","Manual"]],state.mode,"Pricing");
            // A direct price edit is a temporary manual override, even in Auto mode.
            var rate=input(srValue(srRow,entry),srRateLabel(p),false);rate.classList.add("sr-price-input");
            rate.placeholder="₹ / "+srUnit(p);
            var rateWrap=rate.parentNode;rateWrap.classList.add("sr-rate-field");
            var pair=document.createElement("div");pair.className="sr-rate-pair";rateWrap.append(pair);
            var other=null, editingOther=false;
            function part(control,unit,isSaved) {
                var cell=document.createElement("div"), caption=document.createElement("small");
                cell.className="sr-rate-part";caption.className="sr-unit-caption";
                caption.textContent=unit;
                control.setAttribute("aria-label",entry.name+" selling rate per "+unit);
                control.title="Selling rate per "+unit;control.placeholder="₹ / "+unit;
                cell.append(control,caption);pair.append(cell);
            }
            if(dual){
                other=document.createElement("input");other.className="form-control sr-price-input";
                other.type="text";other.inputMode="decimal";other.maxLength=20;other.disabled=!canEditSellingRates;
                part(small?other:rate,p.primary_unit||"Primary",!small);
                part(small?rate:other,p.secondary_unit||"Secondary",small);
            }else part(rate,srUnit(p),true);
            var note=document.createElement("small");note.className="sr-item-note";div.append(note);
            var touched=false;
            function refresh(recalculate) {
                var validMarkup=srValidMarkup(markup.value), validProfit=srValidProfit(profit.value);
                markup.setAttribute("aria-invalid",String(!validMarkup));
                profit.setAttribute("aria-invalid",String(!validProfit));
                if(recalculate && mode.value==="auto"){
                    rate.value=cost>0 && validMarkup && validProfit ? srFormula(cost,type.value,markup.value,profit.value).toFixed(2) : "";
                }
                if(other&&!editingOther)other.value=srOtherRate(p,rate.value);
                var validRate=srValid(rate.value), over=cap>0&&num(rate.value)>round2(cap)+0.001;
                rate.setAttribute("aria-invalid",String(!validRate||over));
                if(other)other.setAttribute("aria-invalid",String(!validRate||over));
                note.textContent=!validMarkup?"Enter a nonnegative markup (up to 2 decimals).":!validProfit?"Profit GST must be between 0 and 100%.":mode.value==="auto" && cost<=0?"Enter purchase quantity and cost first.":!validRate?"Enter a positive selling rate.":over?"Above MRP limit: "+srDescribeBoth(p,cap,4)+".":"";
            }
            function marginChanged(){touched=true;mode.value="auto";refresh(true);}
            type.addEventListener("change",marginChanged);
            markup.addEventListener("input",marginChanged);
            profit.addEventListener("input",marginChanged);
            mode.addEventListener("change",()=>{touched=true;refresh(true);});
            rate.addEventListener("input",()=>{touched=true;mode.value="manual";refresh(false);});
            if(other){
                other.addEventListener("input",function(){
                    touched=true;mode.value="manual";editingOther=true;
                    rate.value=srFromOther(p,other.value);
                    refresh(false);editingOther=false;
                });
                other.addEventListener("blur",function(){
                    // Show the exact equivalent of the rounded persisted rate.
                    if(srValid(rate.value))refresh(false);
                });
            }
            div._srRead=function(){return {entry:entry,touched:touched,mode:mode.value,markup_type:Number(type.value),markup_value:markup.value.trim(),profit_gst_percent:profit.value.trim(),rate:rate.value.trim()};};
            refresh(true);list.append(div);
        });
    }
    function srOpen(row) {
        var p=productByRef[row.dataset.productRef];
        if(!p||!srRates(row).length)return;
        calculateTotals();srRow=row;
        document.getElementById("srProduct").textContent=productLabel(p);
        document.getElementById("srUnit").textContent=(purchaseHasSecondary(p)?"1 "+(p.primary_unit||"Primary")+" = "+num(p.conversion)+" "+(p.secondary_unit||"Secondary")+" · ":"")+"Pricing / fixed markup unit: "+srUnit(p)+(canEditSellingRates?"":" · Product Edit permission required");
        document.getElementById("srCost").textContent="Effective purchase cost: "+srDescribeBoth(p,srCost(row),4);
        document.getElementById("srApply").disabled=!canEditSellingRates;
        document.getElementById("srMessage").textContent="";
        srShowList();srDialog.showModal();
    }
    document.getElementById("srApply").addEventListener("click",function(){
        if(!srRow||!canEditSellingRates)return;
        var changes=Object.assign({},srRow._sellingChanges||{}), cap=srCap(srRow);
        var rows=Array.from(document.querySelectorAll("#srList .sr-list-item"));
        for(var div of rows){
            var d=div._srRead(); // Apply validates every displayed Sales Type, including untouched Auto rates.
            var message="";
            if(!srValidMarkup(d.markup_value))message="Enter a valid nonnegative markup (up to 2 decimals).";
            else if(!srValidProfit(d.profit_gst_percent))message="Profit GST must be between 0 and 100% (up to 2 decimals).";
            else if(d.mode==="auto" && srCost(srRow)<=0)message="Enter a positive purchase cost first.";
            else if(!srValid(d.rate))message="Enter a positive selling rate (up to 2 decimals).";
            else if(cap>0 && Number(d.rate)>round2(cap)+0.001)message="Selling rate exceeds purchase MRP.";
            if(message){document.getElementById("srMessage").textContent=d.entry.name+": "+message;return;}
            changes[d.entry.sales_type_id]={mode:d.mode,markup_type:d.markup_type,markup_value:Number(d.markup_value).toFixed(2),profit_gst_percent:Number(d.profit_gst_percent).toFixed(2),rate:Number(d.rate).toFixed(2)};
        }
        srSetChanges(srRow,changes);srDialog.close();
    });
    ["srClose","srCancel"].forEach(id=>document.getElementById(id).addEventListener("click",()=>srDialog.close()));
    srDialog.addEventListener("close",()=>{if(!srDialog.open)srRow=null;});

    // Local column order only: never modify form values, settings or the save payload.
    var purchaseDefaultColumnOrder = ["product","hsn","qty","free","expiry","mrp","rate","discount","amount","selling","action"];
    var purchaseColumnOrder = purchaseDefaultColumnOrder.slice();
    var purchaseColumnStorageKey = "";
    function purchaseValidColumnOrder(value) {
        return Array.isArray(value) && value.length === purchaseDefaultColumnOrder.length &&
            value[0] === "product" && value[value.length - 1] === "action" &&
            purchaseDefaultColumnOrder.every(function(key) { return value.indexOf(key) !== -1; });
    }
    function purchaseApplyColumnOrder(parent) {
        var nodes = Array.from(parent.children);
        if (nodes.length !== purchaseDefaultColumnOrder.length) return;
        var byKey = new Map(nodes.map(function(node) { return [node.dataset.purchaseColumn, node]; }));
        if (!purchaseDefaultColumnOrder.every(function(key) { return byKey.has(key); })) return;
        purchaseColumnOrder.forEach(function(key, index) {
            var node = byKey.get(key);
            // Move original elements rather than cloning or rerendering live inputs.
            if (parent.children[index] !== node) parent.insertBefore(node, parent.children[index] || null);
        });
    }
    function purchaseApplyTableOrder() {
        var table = document.querySelector(".purchase-items-table");
        purchaseApplyColumnOrder(table.querySelector("colgroup"));
        purchaseApplyColumnOrder(table.tHead.rows[0]);
        Array.from(document.getElementById("itemRows").rows).forEach(purchaseApplyColumnOrder);
    }
    function purchaseInitColumnDrag() {
        var user = App.getUser();
        var userId = Number(user.id || user.user_id || 0);
        var branchId = Number(branchContext.branch_id || 0);
        if (userId > 0 && branchId > 0) {
            var namespace = "purchase_column_order_v1_" + userId + "_" + branchId;
            purchaseColumnStorageKey = window.AppRuntime ? AppRuntime.key(namespace) : "distributor_" + namespace;
            try {
                var saved = JSON.parse(localStorage.getItem(purchaseColumnStorageKey) || "null");
                if (purchaseValidColumnOrder(saved)) purchaseColumnOrder = saved.slice();
            } catch (error) { /* Storage unavailable: use the default order. */ }
        }
        var head = document.querySelector(".purchase-items-table thead tr");
        var dragging = null;
        function movable(th) {
            return th && th.parentNode === head && !th.hidden && th.dataset.purchaseColumn !== "product" && th.dataset.purchaseColumn !== "action";
        }
        Array.from(head.children).forEach(function(th) {
            if (th.dataset.purchaseColumn === "product" || th.dataset.purchaseColumn === "action") return;
            th.draggable = true;
            th.style.cursor = "grab";
        });
        head.addEventListener("dragstart", function(event) {
            var th = event.target.closest("th[data-purchase-column]");
            if (!movable(th) || !event.dataTransfer) { event.preventDefault(); return; }
            dragging = th;
            event.dataTransfer.effectAllowed = "move";
            event.dataTransfer.setData("text/plain", th.dataset.purchaseColumn);
        });
        head.addEventListener("dragover", function(event) {
            var th = event.target.closest("th[data-purchase-column]");
            if (!movable(dragging) || !movable(th) || dragging === th) return;
            event.preventDefault();
            event.dataTransfer.dropEffect = "move";
        });
        head.addEventListener("drop", function(event) {
            var th = event.target.closest("th[data-purchase-column]");
            if (!movable(dragging) || !movable(th) || dragging === th) return;
            event.preventDefault();
            var from = purchaseColumnOrder.indexOf(dragging.dataset.purchaseColumn);
            var to = purchaseColumnOrder.indexOf(th.dataset.purchaseColumn);
            var next = purchaseColumnOrder.slice();
            next.splice(to, 0, next.splice(from, 1)[0]);
            dragging = null;
            if (!purchaseValidColumnOrder(next)) return;
            purchaseColumnOrder = next;
            purchaseApplyTableOrder();
            if (purchaseColumnStorageKey) {
                try { localStorage.setItem(purchaseColumnStorageKey, JSON.stringify(next)); }
                catch (error) { /* Reordering still works for this page. */ }
            }
        });
        head.addEventListener("dragend", function() { dragging = null; });
        purchaseApplyTableOrder();
    }

    function syncPurchaseExpiryRow(row) {
        var cell = row.querySelector('.purchase-expiry-cell');
        var inline = row.querySelector('.purchase-expiry-inline');
        var input = row.querySelector('.js-expiry');
        var required = !input.hidden;
        cell.hidden = !purchaseExpiryColumnVisible;
        inline.hidden = purchaseExpiryColumnVisible || !required;
        var target = purchaseExpiryColumnVisible ? cell : inline;
        if (input.parentNode !== target) target.appendChild(input);
    }
    function syncPurchaseExpiryColumn() {
        document.getElementById('purchaseExpiryCol').hidden = !purchaseExpiryColumnVisible;
        document.getElementById('purchaseExpiryHeader').hidden = !purchaseExpiryColumnVisible;
        document.querySelectorAll('#itemRows .purchase-item-row').forEach(syncPurchaseExpiryRow);
    }
    function syncPurchaseColumnWidths() {
        var cols = Array.from(document.querySelectorAll('.purchase-items-table colgroup col'));
        var action = document.getElementById('purchaseActionCol');
        action.dataset.weight = document.getElementById('purchaseItemsScroll').classList.contains('has-multiple-prices') ? '9' : '5';
        var total = cols.reduce((sum,col)=>sum+(col.hidden?0:Number(col.dataset.weight)),0);
        cols.forEach(col=>{col.style.width=col.hidden?'':(100*Number(col.dataset.weight)/total).toFixed(3)+'%';});
    }
    function syncPurchaseHsnTaxColumn() {
        var hide = !purchaseHsnTaxColumnVisible;
        var elements = document.querySelectorAll(
            '#purchaseHsnTaxColumnCol, #purchaseHsnTaxColumnHeader, #itemRows .purchase-hsn-tax-cell'
        );
        elements.forEach(function (el) { el.hidden = hide; });
        // Retain the amount pair in both modes, but keep the existing editing policy.
        document.querySelectorAll('#itemRows .js-amount-excl, #itemRows .js-amount-incl').forEach(function (el) {
            el.readOnly = !hide;
            el.tabIndex = hide ? 0 : -1;
        });
        syncPurchaseExpiryColumn();
        document.getElementById("purchaseItemsScroll").classList.toggle("hsn-hidden", hide);
        srUpdateLayout();
    }

    var roundingEnabled = false;



    var roundOffValue = 0;







    function money(value) {



        return "₹" + Number(value || 0).toLocaleString("en-IN", {minimumFractionDigits:2, maximumFractionDigits:2});



    }







    function num(value) {



        var n = parseFloat(value);



        return isFinite(n) ? n : 0;



    }







    function round2(value) {



        return Math.round((num(value) + Number.EPSILON) * 100) / 100;



    }







    function selectGlobal(instance, element, value) {



        value = value == null ? "" : String(value);







        if (instance && typeof instance.selectValue === "function") {



            instance.selectValue(value);



            return;



        }







        if (instance && typeof instance.setNativeValue === "function") {



            instance.setNativeValue(value, false);



            if (typeof instance.refresh === "function") {



                instance.refresh();



            }



            return;



        }







        if (element) {



            element.value = value;



        }







        if (instance && typeof instance.refresh === "function") {



            instance.refresh();



        }



    }







    function taxForTaxable(taxable, hsn) {



        taxable = round2(taxable);



        var gstRate = num(hsn && hsn.gst_rate);



        if (taxable <= 0 || gstRate <= 0) return 0;







        var supplier = supplierByRef[document.getElementById("supplierRef").value] || {};



        var supplierState = String(supplier.state_code || "").trim();



        var branchState = String(branchContext.state_code || "").trim();



        var interState = supplierState !== "" && branchState !== "" && supplierState !== branchState;







        if (interState) {



            var igstRate = num(hsn && hsn.igst_rate);



            if (igstRate <= 0) igstRate = gstRate;



            return round2(taxable * igstRate / 100);



        }







        var cgstRate = num(hsn && hsn.cgst_rate);



        var sgstRate = num(hsn && hsn.sgst_rate);



        if (cgstRate <= 0 && sgstRate <= 0) {



            cgstRate = gstRate / 2;



            sgstRate = gstRate / 2;



        }



        return round2(round2(taxable * cgstRate / 100) + round2(taxable * sgstRate / 100));



    }







    function today() {



        var d = new Date();



        var y = d.getFullYear();



        var m = String(d.getMonth()+1).padStart(2,"0");



        var day = String(d.getDate()).padStart(2,"0");



        return y + "-" + m + "-" + day;



    }







    function toast(message, type) {



        if (window.showToast) showToast(message, {type:type || "info", duration:3});



    }







    function productLabel(p) {



        var label = p.product_code + " - " + p.product_name;



        if (p.barcode) label += " (" + p.barcode + ")";



        return label;



    }







    function unitName(p, secondary) {



        return secondary ? (p.secondary_unit || "") : (p.primary_unit || "Qty");



    }







    function productOptionsHtml(selectedRef) {



        var html = '<option value="">Select Product</option>';



        products.forEach(function (p) {



            html += '<option value="' + App.escapeHtml(p.ref) + '"' + (p.ref === selectedRef ? ' selected' : '') + '>' +



                App.escapeHtml(productLabel(p)) + '</option>';



        });



        return html;



    }







    function hsnOptionsHtml(selectedRef) {



        var html = '<option value="">HSN</option>';



        hsns.forEach(function (h) {



            var label = h.hsn_code + ' - ' + Number(h.gst_rate || 0) + '%';



            html += '<option value="' + App.escapeHtml(h.ref) + '"' + (h.ref === selectedRef ? ' selected' : '') + '>' +



                App.escapeHtml(label) + '</option>';



        });



        return html;



    }







    function removeGlobalSelect(instance) {



        if (!instance) return;



        try { instance.close(false); } catch (error) {}



        if (instance.panel && instance.panel.parentNode) instance.panel.parentNode.removeChild(instance.panel);



    }







    function syncQtyGroup(input, placeholder, visible) {
        var field = input.closest(".purchase-pair-field");
        input.placeholder = placeholder;
        input.setAttribute("aria-label", placeholder);
        input.title = placeholder;
        input.hidden = !visible;
        if (!field) return;
        field.hidden = !visible;
        var group = field.parentElement;
        group.classList.toggle("is-single", group.lastElementChild.hidden);
    }

    function configureQtyInputs(row, p) {



        var primary = unitName(p, false);



        var secondary = unitName(p, true);



        var q1 = row.querySelector(".js-primary-qty");



        var q2 = row.querySelector(".js-secondary-qty");



        var f1 = row.querySelector(".js-free-primary");



        var f2 = row.querySelector(".js-free-secondary");







        q1.placeholder = primary + " Qty";
        q1.title = q1.placeholder; q1.setAttribute("aria-label", q1.placeholder);



        f1.placeholder = "Free " + primary;
        f1.title = f1.placeholder; f1.setAttribute("aria-label", f1.placeholder);



        q2.placeholder = secondary ? secondary + " Qty" : "";
        q2.title = q2.placeholder; q2.setAttribute("aria-label", q2.placeholder);



        f2.placeholder = secondary ? "Free " + secondary : "";
        f2.title = f2.placeholder; f2.setAttribute("aria-label", f2.placeholder);



        q2.hidden = !secondary;



        f2.hidden = !secondary;
        syncQtyGroup(q1, primary + " Qty", true);
        syncQtyGroup(q2, secondary ? secondary + " Qty" : "Secondary Qty", !!secondary);
        syncQtyGroup(f1, "Free " + primary, true);
        syncQtyGroup(f2, secondary ? "Free " + secondary : "Free Secondary Qty", !!secondary);



        if (!secondary) {



            q2.value = "";



            f2.value = "";



        }







        var expiry = row.querySelector(".js-expiry");



        expiry.hidden = Number(p.track_expiry) !== 1;



        if (expiry.hidden) expiry.value = "";
        syncPurchaseExpiryRow(row);



    }







    function rowTemplate() {



        rowCounter += 1;



        var tr = document.createElement("tr");



        tr.className = "purchase-item-row";



        tr.dataset.rowId = String(rowCounter);



        tr.dataset.productRef = "";



        tr.dataset.itemRef = "";



        tr.innerHTML = '' +



            '<td data-purchase-column="product" data-label="Product"><select class="form-select form-select-sm js-product" data-placeholder="Select Product">' + productOptionsHtml("") + '</select><div class="purchase-expiry-inline" hidden><label>Expiry</label></div></td>' +



            '<td data-purchase-column="hsn" data-label="HSN / Tax Type" class="purchase-hsn-tax-cell"><div class="purchase-paired-group purchase-hsn-group" role="group" aria-label="HSN and Tax Type">' +



                '<div class="purchase-pair-field"><select class="form-select js-hsn" title="HSN" aria-label="HSN">' + hsnOptionsHtml("") + '</select></div>' +



                '<div class="purchase-pair-field"><select class="form-select js-tax-type" title="Tax Type: Inclusive (Incl.) / Exclusive (Excl.)" aria-label="Tax Type: Inclusive or Exclusive"><option value="1" title="Inclusive">Incl.</option><option value="2" title="Exclusive">Excl.</option></select></div>' +



            '</div></td>' +



            '<td data-purchase-column="qty" data-label="Qty"><div class="purchase-paired-group is-single" role="group" aria-label="Quantity">' +



                '<div class="purchase-pair-field"><input class="form-control js-primary-qty" aria-label="Quantity" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="3" placeholder="Qty"></div>' +



                '<div class="purchase-pair-field" hidden><input class="form-control js-secondary-qty" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="3" placeholder="Qty" hidden></div>' +



            '</div></td>' +



            '<td data-purchase-column="free" data-label="Free Qty"><div class="purchase-paired-group is-single" role="group" aria-label="Free quantity">' +



                '<div class="purchase-pair-field"><input class="form-control js-free-primary" aria-label="Free quantity" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="3" placeholder="Free Qty"></div>' +



                '<div class="purchase-pair-field" hidden><input class="form-control js-free-secondary" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="3" placeholder="Free Qty" hidden></div>' +



            '</div></td>' +



            '<td data-purchase-column="expiry" data-label="Expiry" class="purchase-expiry-cell"><input class="form-control form-control-sm js-expiry" type="date" aria-label="Expiry date" hidden></td>' +



            '<td data-purchase-column="mrp" data-label="MRP"><input type="hidden" class="js-mrp" hidden><input type="hidden" class="js-mrp-unit" hidden>' +
            '<div class="purchase-paired-group purchase-price-pair is-single" role="group" aria-label="MRP by unit">' +
                '<div class="purchase-pair-field"><input class="form-control js-mrp-primary" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" placeholder="MRP" aria-label="Primary MRP"><small class="purchase-unit-caption"></small></div>' +
                '<div class="purchase-pair-field" hidden><input class="form-control js-mrp-secondary" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" placeholder="Secondary MRP" hidden><small class="purchase-unit-caption"></small></div>' +
            '</div></td>' +



            '<td data-purchase-column="rate" data-label="Rate"><div class="purchase-paired-group purchase-price-pair is-single" role="group" aria-label="Purchase rate by unit">' +
                '<div class="purchase-pair-field"><input class="form-control js-rate" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="4" placeholder="Rate" aria-label="Primary Rate"><small class="purchase-unit-caption"></small></div>' +
                '<div class="purchase-pair-field" hidden><input class="form-control js-rate-secondary" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="4" placeholder="Secondary Rate" hidden><small class="purchase-unit-caption"></small></div>' +
            '</div></td>' +



            '<td data-purchase-column="discount" data-label="Discount">' +
                '<input type="hidden" class="js-discount-type" value="1" hidden><input type="hidden" class="js-discount-value" value="0" hidden>' +
                '<div class="purchase-paired-group purchase-price-pair" role="group" aria-label="Item discount, fixed amount or percentage">' +
                    '<div class="purchase-pair-field"><input class="form-control js-discount-fixed" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="4" value="0" placeholder="Fixed" aria-label="Fixed item discount in rupees"><small class="purchase-unit-caption">₹</small></div>' +
                    '<div class="purchase-pair-field"><input class="form-control js-discount-percent" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="4" value="0" placeholder="%" aria-label="Item discount percentage"><small class="purchase-unit-caption">%</small></div>' +
                '</div></td>' +


            '<td data-purchase-column="amount" data-label="Amount (after item discount)" class="purchase-amount-entry"><div class="purchase-paired-group" role="group" aria-label="Amount after item discount">' +
                '<div class="purchase-pair-field"><input class="form-control js-amount-excl" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" placeholder="Excl." aria-label="Exclusive amount after item discount"></div>' +
                '<div class="purchase-pair-field"><input class="form-control js-amount-incl" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" placeholder="Incl." aria-label="Inclusive amount after item discount"></div>' +
            '</div><span class="purchase-amount-note" aria-live="polite" hidden></span></td>' +




            '<td data-purchase-column="selling" data-label="Selling Rate" class="purchase-selling-cell" hidden><input class="form-control js-selling-rate" type="text" inputmode="decimal" placeholder="Sell Rate" aria-label="Selling Rate" maxlength="16" hidden><small class="purchase-selling-name" hidden></small></td>' +
            '<td data-purchase-column="action" data-label="Action" class="text-center"><div class="purchase-price-actions"><button type="button" class="btn btn-outline-primary btn-sm js-selling-modal" title="Sales Type Pricing" aria-label="Sales Type Pricing" hidden><i data-lucide="tags"></i></button><button type="button" class="btn btn-outline-danger btn-sm js-remove" title="Delete"><i data-lucide="trash-2"></i></button></div></td>';







        purchaseApplyColumnOrder(tr);
        bindRow(tr);



        return tr;



    }







    function initializeRowSelects(row) {



        row._productSelect = GlobalSelect.init(row.querySelector(".js-product"), {placeholder:"Select Product",allowCreate:function(){return canCreateProducts;},createLabel:"+ Add Product"});
        row.querySelector(".js-product").addEventListener("global-select:create",function(event){qpOpen(row,event.detail.query);});



        if (window.Validation) Validation.init(row);



    }







    function addBlankRow(focus) {



        var body = document.getElementById("itemRows");



        var last = body.lastElementChild;



        if (last && !last.dataset.productRef) {



            if (focus && last._productSelect) last._productSelect.focus();



            return last;



        }







        var row = rowTemplate();



        body.appendChild(row);



        syncPurchaseHsnTaxColumn();



        initializeRowSelects(row);



        if (window.lucide) window.lucide.createIcons();



        if (focus && row._productSelect) row._productSelect.focus();



        return row;



    }







    async function loadSupplierHistory(row, p) {
        var supplier = document.getElementById('supplierRef').value;
        var rate = row.querySelector('.js-rate'), mrp = row.querySelector('.js-mrp');
        var tax = row.querySelector('.js-tax-type'), hsn = row.querySelector('.js-hsn');
        var ticket = row._supplierHistoryTicket = (row._supplierHistoryTicket || 0) + 1;
        if (!supplier || !p || !row.isConnected) return;
        var originalRate=rate.value, originalMrp=mrp.value, originalUnit=row.querySelector('.js-mrp-unit').value;
        var originalTax=tax.value, originalHsn=hsn.value;
        try {
            var result=await App.api('api/purchases.php?supplier_history=1&supplier_ref='+encodeURIComponent(supplier)+'&product_ref='+encodeURIComponent(p.ref));
            if (!row.isConnected || ticket!==row._supplierHistoryTicket || row.dataset.productRef!==p.ref || document.getElementById('supplierRef').value!==supplier) return;
            var last=(result.data||{}).history;
            if (!last) return;
            if (!row._manualSupplierMrp && mrp.value===originalMrp && row.querySelector('.js-mrp-unit').value===originalUnit && Number(last.mrp)>0) {
                mrp.value=Number(last.mrp).toFixed(2);setPurchaseMrpUnit(row,p,last.mrp_unit_id);row._supplierAutoMrp=true;
            }
            if (!row._manualSupplierRate && rate.value===originalRate && originalRate==='' && tax.value===originalTax && hsn.value===originalHsn && Number(tax.value)===Number(p.purchase_tax_type) && last.rate!==null && Number(last.rate)>0) {
                rate.value=Number(last.rate).toFixed(4);rate.title='Last purchase from selected supplier: '+last.purchase_date;row._supplierAutoRate=true;
            }
            syncPurchaseRatePair(row);calculateRow(row);
        } catch (error) {
            if (row.isConnected && ticket===row._supplierHistoryTicket) toast('Supplier history unavailable. Enter rate manually.','warning');
        }
    }
    function refreshSupplierHistory() {
        document.querySelectorAll('#itemRows .purchase-item-row').forEach(function(row){
            var p=productByRef[row.dataset.productRef];if(!p)return;
            row._supplierHistoryTicket=(row._supplierHistoryTicket||0)+1;
            if(row._supplierAutoRate){row.querySelector('.js-rate').value='';row._supplierAutoRate=false;syncPurchaseRatePair(row);}
            if(row._supplierAutoMrp){row.querySelector('.js-mrp').value=Number(p.mrp||0).toFixed(2);setPurchaseMrpUnit(row,p,p.mrp_unit_id);row._supplierAutoMrp=false;}
            // Do not overwrite saved receipt lines or manually entered values.
            if(!row.dataset.itemRef)loadSupplierHistory(row,p);
            calculateRow(row);
        });
    }
    function selectProduct(row, p, interactive) {
        row._supplierHistoryTicket=(row._supplierHistoryTicket||0)+1;
        row._manualSupplierRate=false;row._manualSupplierMrp=false;
        row._supplierAutoRate=false;row._supplierAutoMrp=false;



        row.dataset.productRef = p.ref;
        row._batchEffectiveCost = 0;
        srInitialize(row);
        row.querySelector('td[data-label="Product"]').title = productLabel(p);



        var select = row.querySelector(".js-product");







        selectGlobal(



            row._productSelect,



            select,



            p.ref



        );







        configureQtyInputs(row, p);
        if (interactive !== false) {
            // Clear details from a previously selected product, including expiry.
            [".js-primary-qty", ".js-secondary-qty", ".js-free-primary", ".js-free-secondary", ".js-expiry"].forEach(function (sel) { row.querySelector(sel).value = ""; });
            setPurchaseDiscount(row,1,0);
            clearAmountNote(row);
        }







        // Keep Product Master HSN, tax and unit configuration; only MRP can use the last purchase.



        // User may still change HSN / Tax Type for this purchase line if the supplier invoice differs.



        // Encrypted references may be different for the same HSN in two API
        // responses. Use the stable HSN code from Product Master to resolve
        // the exact option loaded from HSN Master for this Purchase page.
        var productHsnCode = String(p.hsn_code || "").trim().toLowerCase();
        var matchedProductHsn = productHsnCode ? (hsnByCode[productHsnCode] || null) : null;
        var productHsnRef = matchedProductHsn ? String(matchedProductHsn.ref) : "";
        // Only use the raw reference if it actually exists in this dropdown.
        if (!productHsnRef && p.hsn_ref &&
            Array.from(row.querySelector(".js-hsn").options).some(function (option) {
                return option.value === String(p.hsn_ref);
            })) {
            productHsnRef = String(p.hsn_ref);
        }



        var productTaxType = Number(p.purchase_tax_type);



        if (productTaxType !== 1 && productTaxType !== 2) productTaxType = 2;



        row.querySelector(".js-hsn").value = productHsnRef;



        row.querySelector(".js-tax-type").value = String(productTaxType);



        row.querySelector(".js-mrp").value = Number(p.mrp || 0).toFixed(2);
        setPurchaseMrpUnit(row,p,p.mrp_unit_id);



        // Start with Product Master MRP and an empty rate; supplier history is asynchronous.
        var rateInput = row.querySelector('.js-rate');
        rateInput.value = '';
        rateInput.title = 'Supplier purchase rate per ' + (p.primary_unit || 'primary unit');
        if (interactive !== false) loadSupplierHistory(row,p);
        syncPurchaseRatePair(row);
        calculateRow(row);

        if (interactive !== false) {



            addBlankRow(false);



            window.setTimeout(function () { row.querySelector(".js-primary-qty").focus(); }, 0);



        }



    }







    function resetProduct(row) {
        row._supplierHistoryTicket=(row._supplierHistoryTicket||0)+1;
        row._supplierAutoRate=false;row._supplierAutoMrp=false;
        row.querySelector('td[data-label="Product"]').title = "";
        row.querySelector(".js-primary-qty").placeholder = "Qty";
        row.querySelector(".js-free-primary").placeholder = "Free Qty";
        row.querySelector(".js-primary-qty").title = "Qty";
        row.querySelector(".js-free-primary").title = "Free Qty";



        row.dataset.productRef = "";
        setPurchaseMrpUnit(row,null,null);
        row._sellingChanges={};
        row._savedBatchPrices={};
        srUpdateLayout();
        clearAmountNote(row);
        row.dataset.itemRef = "";



        row.querySelectorAll("input").forEach(function (el) {



            if (el.classList.contains("js-discount-value")) return;



            el.value = "";



        });



        row.querySelector(".js-hsn").value = "";



        row.querySelector(".js-tax-type").value = "2";



        setPurchaseDiscount(row,1,0);



        row.querySelector(".js-secondary-qty").hidden = true;



        row.querySelector(".js-free-secondary").hidden = true;
        syncQtyGroup(row.querySelector(".js-primary-qty"), "Qty", true);
        syncQtyGroup(row.querySelector(".js-secondary-qty"), "Secondary Qty", false);
        syncQtyGroup(row.querySelector(".js-free-primary"), "Free Qty", true);
        syncQtyGroup(row.querySelector(".js-free-secondary"), "Free Secondary Qty", false);



        row.querySelector(".js-expiry").hidden = true;
        syncPurchaseExpiryRow(row);



        



        calculateTotals();



    }







    function clearAmountNote(row) {
        var note = row.querySelector(".purchase-amount-note");
        note.textContent = ""; note.hidden = true;
    }
    function amountQuantity(row) {
        var p = productByRef[row.dataset.productRef];
        if (!p) return 0;
        var qty = num(row.querySelector(".js-primary-qty").value);
        if (p.secondary_unit && num(p.conversion) > 0) qty += num(row.querySelector(".js-secondary-qty").value) / num(p.conversion);
        return qty;
    }
    // Both editable amounts are the final LINE amounts after item discount,
    // before the separately apportioned invoice-level discount.
    function amountPair(row, rateOverride) {
        var line = calculateLine(row, rateOverride);
        return {excl:line.taxable, incl:line.total};
    }
    function syncAmountInputs(row, keepInput) {
        if (!row.dataset.productRef) return;
        var pair = amountPair(row);
        var excl = row.querySelector(".js-amount-excl"), incl = row.querySelector(".js-amount-incl");
        if (keepInput !== excl && !excl._purchaseAmountEditing) excl.value = pair.excl.toFixed(2);
        if (keepInput !== incl && !incl._purchaseAmountEditing) incl.value = pair.incl.toFixed(2);
    }
    function updateRateFromAmount(row, input) {
        if (purchaseHsnTaxColumnVisible || !row.dataset.productRef) return;
        clearAmountNote(row);
        var qty = amountQuantity(row);
        if (qty <= 0) {
            var msg = row.querySelector(".purchase-amount-note");
            msg.textContent = "Enter paid quantity first."; msg.hidden = false;
            return;
        }
        var hsn = hsnByRef[row.querySelector(".js-hsn").value];
        if (!hsn) {
            var msg = row.querySelector(".purchase-amount-note");
            msg.textContent = "Valid HSN required."; msg.hidden = false;
            return;
        }
        var amount = round2(Math.max(0,num(input.value)));
        var isIncl = input.classList.contains("js-amount-incl");
        var taxType = Number(row.querySelector(".js-tax-type").value || 2);
        var factor = 1 + num(hsn.gst_rate)/100;
        var dtype = Number(row.querySelector(".js-discount-type").value || 1);
        var dvalue = num(row.querySelector(".js-discount-value").value);
        var rateInput = row.querySelector(".js-rate");
        var note = row.querySelector(".purchase-amount-note");
        if (dvalue < 0 || (dtype === 1 && dvalue >= 100)) {
            note.textContent = "Reverse calculation requires a discount below 100%. Enter Rate for a fully discounted line.";
            note.hidden = false; syncAmountInputs(row, input); return;
        }
        // Existing discount is expressed on the entered rate's tax basis.
        var base = taxType === 1 ? (isIncl ? amount : amount * factor)
                                : (isIncl ? amount / factor : amount);
        var gross = dtype === 2 ? base + dvalue : base / (1 - dvalue/100);
        // Search the monotonic forward function at the existing four-decimal
        // rate precision. This also accounts for cent-rounded discount/GST.
        var key = isIncl ? "incl" : "excl";
        var center = Math.max(0, Math.round(gross / qty * 10000));
        if (!Number.isSafeInteger(center)) {
            note.textContent = "Amount is too large for rate precision."; note.hidden = false; return;
        }
        var best = center, error = Math.abs(amountPair(row,center/10000)[key]-amount);
        var span = Math.max(8,Math.ceil(0.10 / qty * 10000 / (dtype===1?1-dvalue/100:1)));
        var lo = Math.max(0,center-span), hi = Math.min(Number.MAX_SAFE_INTEGER,center+span);
        while (lo <= hi) {
            var mid = lo + Math.floor((hi-lo)/2);
            var actual = amountPair(row,mid/10000)[key];
            var delta = Math.abs(actual-amount);
            if (delta < error-0.0000001 || (Math.abs(delta-error)<0.0000001 && Math.abs(mid-center)<Math.abs(best-center))) {best=mid;error=delta;}
            if (actual < amount) lo=mid+1;
            else if (actual > amount) hi=mid-1;
            else break;
        }
        // Prefer the conventional two-decimal rate when it produces the exact
        // same invoice amount (e.g. 3964.80 instead of 3964.7996).
        var conventional = Math.round(best/100)*100;
        if (Number.isSafeInteger(conventional) && Math.abs(amountPair(row,conventional/10000)[key]-amount)<.005) best=conventional;
        rateInput.value = (best/10000).toFixed(4);
        calculateTotals(input);
        var actual = amountPair(row)[key];
        if (Math.abs(actual-amount) >= .005) {
            note.textContent = "Rounded to ₹"+actual.toFixed(2)+" using invoice rate precision and GST rounding.";
            note.hidden = false;
        }
    }

    function calculateLine(row, rateOverride) {



        var p = productByRef[row.dataset.productRef];



        if (!p) return {gross:0,discount:0,base:0,taxable:0,gst:0,total:0,gstRate:0,taxType:2,hsn:null};







        var primary = num(row.querySelector(".js-primary-qty").value);



        var secondary = num(row.querySelector(".js-secondary-qty").value);



        var conversion = num(p.conversion);



        var equivalent = primary;



        if (p.secondary_unit && conversion > 0) equivalent += secondary / conversion;







        var gross = round2(equivalent * (rateOverride === undefined ? num(row.querySelector(".js-rate").value) : rateOverride));



        var dtype = Number(row.querySelector(".js-discount-type").value || 1);



        var dvalue = num(row.querySelector(".js-discount-value").value);



        var discount = dtype === 1 ? round2(gross * dvalue / 100) : round2(dvalue);



        discount = Math.min(discount, gross);







        var base = round2(Math.max(0, gross - discount));



        var hsn = hsnByRef[row.querySelector(".js-hsn").value] || null;



        var gstRate = num(hsn && hsn.gst_rate);



        var taxType = Number(row.querySelector(".js-tax-type").value || 2); // 1=Inclusive, 2=Exclusive



        var taxable = base;



        var gst = 0;



        var total = base;







        if (taxType === 1 && gstRate > 0) {



            taxable = round2(base / (1 + (gstRate / 100)));



            gst = round2(base - taxable);



            total = base;



        } else {



            taxable = base;



            gst = taxForTaxable(taxable, hsn);



            total = round2(taxable + gst);



        }







        return {gross:gross, discount:discount, base:base, taxable:taxable, gst:gst, total:total, gstRate:gstRate, taxType:taxType, hsn:hsn};



    }







    function calculateRow(row) {



        



        calculateTotals();



    }







    function allDataRows() {



        return Array.prototype.slice.call(document.querySelectorAll("#itemRows .purchase-item-row")).filter(function (row) {



            return !!row.dataset.productRef;



        });



    }







    function existingSettlementTotal() {



        return round2(



            num(existingSettlement.paid) +



            num(existingSettlement.discount) +



            num(existingSettlement.credit)



        );



    }







    function hasExistingSettlement() {



        return existingSettlementTotal() > 0.009;



    }







    function canCreateSettlement() {



        return !editMode || !hasExistingSettlement();



    }







    function currentAvailableCredit() {



        var supplier = supplierByRef[document.getElementById("supplierRef").value];



        return supplier ? num(supplier.available_credit) : 0;



    }







    function currentCredit() {



        if (editMode && hasExistingSettlement()) {



            return num(existingSettlement.credit);



        }







        return num(



            document.getElementById("creditAmount").value



        );



    }







    function currentPaid() {



        if (editMode && hasExistingSettlement()) {



            return num(existingSettlement.paid);



        }







        var total = 0;







        document



            .querySelectorAll(".payment-row .js-pay-amount")



            .forEach(function (el) {



                total += num(el.value);



            });







        return round2(total);



    }







    function calculatePayments() {



        var grand = num(



            document.getElementById("grandTotal").dataset.value



        );







        /*



         * EDIT WITH ACTIVE SETTLEMENT:



         * existing Payment / Settlement Discount / Credit remains untouched.



         */



        if (editMode && hasExistingSettlement()) {



            var paid = num(existingSettlement.paid);



            var discount = num(existingSettlement.discount);



            var credit = num(existingSettlement.credit);







            var settled = round2(



                paid + discount + credit



            );







            document.getElementById("createSettlement").hidden = true;



            document.getElementById("editSettlement").hidden = false;



            document.getElementById("editNoSettlement").hidden = true;







            document.getElementById("existingPaid").textContent =



                money(paid);







            document.getElementById("existingDiscount").textContent =



                money(discount);







            document.getElementById("existingCredit").textContent =



                money(credit);







            document.getElementById("existingBalance").textContent =



                money(



                    Math.max(



                        0,



                        grand - settled



                    )



                );







            return;



        }







        /*



         * CREATE MODE OR EDIT WITH NO ACTIVE SETTLEMENT:



         * show the normal payment controls.



         */



        document.getElementById("createSettlement").hidden = false;



        document.getElementById("editSettlement").hidden = true;



        document.getElementById("editNoSettlement").hidden = true;







        var available = currentAvailableCredit();



        var credit = currentCredit();



        var paid = currentPaid();







        document.getElementById("availableCredit").textContent =



            money(available);







        document.getElementById("paidTotal").textContent =



            money(paid);







        document.getElementById("creditUsedTotal").textContent =



            money(credit);







        document.getElementById("balanceTotal").textContent =



            money(



                Math.max(



                    0,



                    grand - paid - credit



                )



            );



    }















    function calculateTotals(keepAmountInput) {



        var subtotal = 0, itemDiscount = 0, discountBaseTotal = 0;



        var lines = [];







        allDataRows().forEach(function (row) {



            syncPurchaseRatePair(row,document.activeElement);
            syncAmountInputs(row, keepAmountInput);
            var line = calculateLine(row);
            syncPurchaseDiscountPair(row,line,document.activeElement);



            subtotal += line.gross;



            itemDiscount += line.discount;



            discountBaseTotal += line.base;



            lines.push({row:row, line:line});



        });







        subtotal = round2(subtotal);



        itemDiscount = round2(itemDiscount);



        discountBaseTotal = round2(discountBaseTotal);







        var overallType = Number(document.getElementById("overallDiscountType").value || 1);



        var overallValue = num(document.getElementById("overallDiscountValue").value);



        var overallAmount = overallType === 1



            ? round2(discountBaseTotal * Math.min(Math.max(overallValue, 0), 100) / 100)



            : round2(Math.min(Math.max(overallValue, 0), discountBaseTotal));

        syncPurchaseOverallDiscountPair(discountBaseTotal, overallAmount, document.activeElement);







        var eligible = lines.filter(function (entry) { return entry.line.base > 0; });



        var remaining = overallAmount;



        eligible.forEach(function (entry, index) {



            var share = 0;



            if (overallAmount > 0 && discountBaseTotal > 0) {



                share = index === eligible.length - 1



                    ? remaining



                    : round2(overallAmount * entry.line.base / discountBaseTotal);



                share = Math.min(share, entry.line.base, remaining);



                remaining = round2(remaining - share);



            }



            entry.overallShare = share;



        });







        var gst = 0, lineTotal = 0;
        allDataRows().forEach(r=>{r._batchEffectiveCost=0;});



        lines.forEach(function (entry) {



            var adjustedBase = round2(entry.line.base - num(entry.overallShare));



            var taxable = adjustedBase;



            var lineGst = 0;



            var adjustedTotal = adjustedBase;







            if (entry.line.taxType === 1 && entry.line.gstRate > 0) {



                taxable = round2(adjustedBase / (1 + (entry.line.gstRate / 100)));



                lineGst = round2(adjustedBase - taxable);



                adjustedTotal = adjustedBase;



            } else {



                taxable = adjustedBase;



                lineGst = taxForTaxable(taxable, entry.line.hsn);



                adjustedTotal = round2(taxable + lineGst);



            }







            gst = round2(gst + lineGst);



            lineTotal = round2(lineTotal + adjustedTotal);



            
            var row=entry.row, p=productByRef[row.dataset.productRef];
            if(p){
                var conv=num(p.conversion), dual=p.secondary_unit_id!=null&&conv>0;
                var units=(num(row.querySelector(".js-primary-qty").value)+num(row.querySelector(".js-free-primary").value))*(dual?conv:1);
                if(dual)units+=num(row.querySelector(".js-secondary-qty").value)+num(row.querySelector(".js-free-secondary").value);
                row._batchEffectiveCost=units>0?round2(taxable/units*(dual&&!srIsSecondary(p)?conv:1)):0;
            }




        });








        srUpdateLayout();
        var grand = lineTotal;



        roundOffValue = 0;



        if (roundingEnabled) {



            grand = Math.round(lineTotal);



            roundOffValue = round2(grand - lineTotal);



        }







        document.getElementById("subTotal").textContent = money(subtotal);



        document.getElementById("discountTotal").textContent = money(itemDiscount);



        document.getElementById("overallDiscountAmount").textContent = money(overallAmount);



        document.getElementById("gstTotal").textContent = money(gst);



        document.getElementById("roundOffAmount").textContent = money(roundOffValue);



        document.getElementById("roundToggle").textContent = roundingEnabled ? "Unround" : "Round Off";



        document.getElementById("grandTotal").textContent = money(grand);



        document.getElementById("grandTotal").dataset.value = Number(grand).toFixed(2);



        calculatePayments();



    }







    function bindRow(row) {



        var productSelect = row.querySelector(".js-product");



        productSelect.addEventListener("change", function () {



            if (!this.value) {



                resetProduct(row);



                return;



            }



            var p = productByRef[this.value];



            if (!p) {



                toast("Select a valid product from Product Master.", "warning");



                return;



            }



            selectProduct(row, p, true);



        });







        row.querySelectorAll('.js-mrp-primary,.js-mrp-secondary').forEach(function(input){
            input.addEventListener('input',function(){updatePurchaseMrpPair(row,input);});
            input.addEventListener('blur',function(){syncPurchaseMrpPair(row);});
        });
        var primaryRate=row.querySelector('.js-rate');
        primaryRate.addEventListener('input',function(){purchasePairDecimal(primaryRate,4);});
        var secondaryRate=row.querySelector('.js-rate-secondary');
        secondaryRate.addEventListener('input',function(){updatePurchaseSecondaryRate(row,secondaryRate);});
        secondaryRate.addEventListener('blur',function(){syncPurchaseRatePair(row);});
        row.querySelector(".js-selling-modal").addEventListener("click",()=>srOpen(row));
        var sellingInput=row.querySelector(".js-selling-rate");
        sellingInput.addEventListener("input",function(){
            var rates=srRates(row), p=productByRef[row.dataset.productRef];
            if(rates.length!==1||!p)return;
            var equivalent=srEquivalent(p,this.value);
            this.title=srRateLabel(p)+" · "+rates[0].name+(equivalent?" · "+equivalent:"")+" · Clear to restore Auto";
        });
        sellingInput.addEventListener("change",function(){
            var rates=srRates(row);if(!canEditSellingRates||rates.length!==1)return;
            var e=rates[0], raw=this.value.trim();
            if(raw===''){var changes=Object.assign({},row._sellingChanges||{});var state=srState(row,e);changes[e.sales_type_id]=Object.assign({},state,{mode:"auto",rate:0});srSetChanges(row,changes);this.value=srValue(row,e);return;}
            if(!srValid(raw)){this.value=srValue(row,e);toast("Enter a positive selling rate with up to 2 decimals.","warning");return;}
            var changes=Object.assign({},row._sellingChanges||{});if(Number(raw)!==Number(srValue(row,e))){var state=srState(row,e);changes[e.sales_type_id]=Object.assign({},state,{mode:"manual",rate:Number(raw).toFixed(2)});}
            this.value=Number(raw).toFixed(2);srSetChanges(row,changes);
        });
        row.querySelectorAll("input:not([type=hidden]):not(.js-selling-rate)").forEach(function (el) {



            var isAmount = el.classList.contains("js-amount-excl") || el.classList.contains("js-amount-incl");
            var isDiscountPair = el.classList.contains("js-discount-fixed") || el.classList.contains("js-discount-percent");
            if (isAmount) {
                var previousRate = "", previousProduct = "";
                el.addEventListener("focus", function () {
                    if (purchaseHsnTaxColumnVisible || !row.dataset.productRef) return;
                    previousRate = row.querySelector(".js-rate").value;
                    previousProduct = row.dataset.productRef;
                    el._purchaseAmountEditing = true;
                    el.value = "";
                });
                el.addEventListener("blur", function () {
                    if (!el._purchaseAmountEditing) return;
                    el._purchaseAmountEditing = false;
                    if (purchaseHsnTaxColumnVisible || !row.dataset.productRef) return;
                    if (el.value.trim() === "" && previousProduct === row.dataset.productRef) {
                        row.querySelector(".js-rate").value = previousRate;
                        clearAmountNote(row);
                        calculateTotals();
                    } else {
                        if (el.value.trim() !== "") updateRateFromAmount(row, el);
                        syncAmountInputs(row);
                    }
                    checkDuplicateRows(row);
                });
            }
            el.addEventListener("input", function () {
                if(isAmount || el.classList.contains('js-rate') || el.classList.contains('js-rate-secondary')) {row._manualSupplierRate=true;row._supplierAutoRate=false;}
                if(el.classList.contains('js-mrp-primary') || el.classList.contains('js-mrp-secondary')) {row._manualSupplierMrp=true;row._supplierAutoMrp=false;}
                if (isAmount) {
                    if (el.value.trim() !== "") updateRateFromAmount(row, el);
                    return;
                }
                if (isDiscountPair) updatePurchaseDiscountPair(row,el);
                clearAmountNote(row);
                calculateRow(row);
            });
            el.addEventListener("change", function () {
                if (isAmount) {
                    if (el.value.trim() !== "" && !el._purchaseAmountEditing) {
                        updateRateFromAmount(row, el);
                        syncAmountInputs(row);
                    }
                } else {
                    if (isDiscountPair) updatePurchaseDiscountPair(row,el);
                    calculateRow(row);
                }
                checkDuplicateRows(row);
            });



            el.addEventListener("keydown", function (event) {



                if (event.key !== "Enter") return;



                event.preventDefault();



                focusNextInput(row, el);



            });



        });















        row.querySelector(".js-hsn").addEventListener("change", function () {



            calculateRow(row);



            checkDuplicateRows(row);



        });



        row.querySelector(".js-tax-type").addEventListener("change", function () {



            calculateRow(row);



            checkDuplicateRows(row);



        });







        row.querySelector(".js-remove").addEventListener("click", function () {



            var body = document.getElementById("itemRows");



            if (body.children.length === 1) {



                resetProduct(row);



                row.querySelector(".js-product").value = "";



                if (row._productSelect) row._productSelect.refresh();



                return;



            }



            removeGlobalSelect(row._productSelect);







            row.remove();
            srUpdateLayout();



            addBlankRow(false);



            calculateTotals();



        });



    }







    function focusNextInput(row, current) {



        var visible = Array.prototype.slice.call(row.querySelectorAll("input:not([hidden])")).filter(function (el) {



            return !el.disabled && !el.readOnly && el.offsetParent !== null && !el.classList.contains("global-select-input");



        });



        var index = visible.indexOf(current);



        if (index >= 0 && index < visible.length - 1) {



            visible[index+1].focus();



            return;



        }



        checkDuplicateRows(row);



        addBlankRow(true);



    }







    // Keep each selected purchase line separate: the backend creates an internal

    // batch for every tracked receipt row, even if product/rate/expiry match.

    // This deliberately does not alter Product Master identity.

    function checkDuplicateRows(changedRow) {

        return;

    }



    function paymentModeName(mode) {



        return {1:"Cash",2:"UPI",3:"Bank",4:"Cheque"}[mode] || "Payment";



    }







    function accountsForMode(mode) {



        return accounts.filter(function (a) {



            return mode === 1 ? Number(a.type) === 1 : Number(a.type) === 2;



        });



    }







    function paymentButtonClasses(mode) {



        return {



            1:{outline:"btn-outline-success", active:"btn-success"},



            2:{outline:"btn-outline-primary", active:"btn-primary"},



            3:{outline:"btn-outline-info", active:"btn-info"},



            4:{outline:"btn-outline-warning", active:"btn-warning"}



        }[mode] || {outline:"btn-outline-secondary", active:"btn-secondary"};



    }







    function syncPaymentButton(mode) {



        var button = document.querySelector('.js-payment-mode[data-mode="' + mode + '"]');



        if (!button) return;



        var classes = paymentButtonClasses(mode);



        var active = !!document.querySelector('.payment-row[data-mode="' + mode + '"]');



        button.classList.remove(classes.outline, classes.active);



        button.classList.add(active ? classes.active : classes.outline);



    }







    function addPaymentMode(mode) {



        if (!canCreateSettlement()) return;



        var existing = document.querySelector('.payment-row[data-mode="' + mode + '"]');



        if (existing) {



            if (existing._accountSelect) existing._accountSelect.focus();



            return;



        }







        var row = document.createElement("div");



        row.className = "payment-row row g-2 align-items-center mb-2";



        row.dataset.mode = String(mode);







        var accountOptions = '<option value="">Select Account</option>';



        accountsForMode(mode).forEach(function (a) {



            var suffix = mode === 2 && a.upi_id ? " - " + a.upi_id : (a.bank_name ? " - " + a.bank_name : "");



            accountOptions += '<option value="' + App.escapeHtml(a.ref) + '">' + App.escapeHtml(a.name + suffix) + '</option>';



        });







        var chequeFields = mode === 4



            ? '<div class="col-12 col-md-2"><input class="form-control form-control-sm js-cheque-no" placeholder="Cheque No."></div>' +



              '<div class="col-12 col-md-2"><input class="form-control form-control-sm js-cheque-date" type="date" title="Cheque Date"></div>'



            : '';







        row.innerHTML =



            '<div class="col-12 col-md-1 d-flex align-items-center"><span class="fw-semibold text-nowrap">' + paymentModeName(mode) + '</span></div>' +



            '<div class="col-12 col-md-4"><select class="form-select form-select-sm js-pay-account" data-placeholder="Select Account">' + accountOptions + '</select></div>' +



            '<div class="col-12 col-md-2"><input class="form-control form-control-sm js-pay-amount" type="text" inputmode="decimal" data-validation="decimal" data-decimal-places="2" placeholder="Amount"></div>' +



            chequeFields +



            '<div class="col-auto"><button type="button" class="btn btn-outline-danger btn-sm js-pay-remove" title="Delete"><i data-lucide="trash-2"></i></button></div>';







        document.getElementById("paymentRows").appendChild(row);



        row._accountSelect = GlobalSelect.init(row.querySelector(".js-pay-account"), {placeholder:"Select Account"});



        if (window.Validation) Validation.init(row);







        var options = accountsForMode(mode);



        if (mode === 1) {



            var def = options.find(function (a) { return Number(a.default_cash) === 1; });



            if (def) {



                row.querySelector(".js-pay-account").value = def.ref;



                row._accountSelect.refresh();



            }



        }







        var remaining = Math.max(0, num(document.getElementById("grandTotal").dataset.value) - currentCredit() - currentPaid());



        if (remaining > 0) row.querySelector(".js-pay-amount").value = remaining.toFixed(2);







        row.querySelectorAll("input,select").forEach(function (el) {



            el.addEventListener("input", calculatePayments);



            el.addEventListener("change", calculatePayments);



        });



        row.querySelector(".js-pay-remove").addEventListener("click", function () {



            removeGlobalSelect(row._accountSelect);



            row.remove();



            syncPaymentButton(mode);



            calculatePayments();



        });







        syncPaymentButton(mode);



        if (window.lucide) window.lucide.createIcons();



        calculatePayments();



        row.querySelector(".js-pay-amount").focus();



    }







    function updateSupplierCredit(resetValue) {



        if (!canCreateSettlement()) return;



        var available = currentAvailableCredit();



        document.getElementById("availableCredit").textContent = money(available);



        if (resetValue) document.getElementById("creditAmount").value = "0";



        calculatePayments();



    }







    function buildPayload() {



        var supplierRef = document.getElementById("supplierRef").value;



        var invoiceNo = document.getElementById("invoiceNo").value.trim();



        if (!supplierRef) throw new Error("Select Supplier.");



        if (!invoiceNo) throw new Error("Enter Supplier Invoice No.");







        var items = [];



        allDataRows().forEach(function (row) {



            var p = productByRef[row.dataset.productRef];



            var q1 = num(row.querySelector(".js-primary-qty").value);



            var q2 = num(row.querySelector(".js-secondary-qty").value);



            var f1 = num(row.querySelector(".js-free-primary").value);



            var f2 = num(row.querySelector(".js-free-secondary").value);



            if ((q1+q2+f1+f2) <= 0) throw new Error(p.product_name + ": enter Purchase Qty or Free Qty.");







            // Product Master conversion rule: 1 Primary Unit = Conversion × Secondary Unit.



            // Purchase Rate is per Primary Unit. Example: 1 BOX = 12 PCS.



            // Amount equivalent = BOX + (PCS / 12); Stock = (BOX × 12) + PCS.



            if (p.secondary_unit && num(p.conversion) <= 0 && (q2 > 0 || f2 > 0)) {



                throw new Error(p.product_name + ": Primary / Secondary Unit conversion is not configured correctly in Product Master.");



            }



            if (Number(p.track_expiry) === 1 && !row.querySelector(".js-expiry").value) throw new Error(p.product_name + ": enter Expiry.");



            if (num(row.querySelector(".js-mrp").value)<0) throw new Error(p.product_name + ": MRP cannot be negative.");
            var rate = num(row.querySelector(".js-rate").value);



            if ((q1+q2)>0 && rate<=0) throw new Error(p.product_name + ": enter Purchase Rate.");
            var discountType=Number(row.querySelector('.js-discount-type').value);
            var discountValue=num(row.querySelector('.js-discount-value').value);
            if(discountValue<0) throw new Error(p.product_name+": Discount cannot be negative.");
            if(discountType===1&&discountValue>100) throw new Error(p.product_name+": Discount % cannot exceed 100.");
            if(discountType===2&&round2(discountValue)>calculateLine(row).gross) throw new Error(p.product_name+": Discount cannot exceed item amount.");



            if (!row.querySelector(".js-hsn").value) throw new Error(
                purchaseHsnTaxColumnVisible
                    ? p.product_name + ": select HSN."
                    : p.product_name + ": HSN is missing in Product Master. Configure it in Product Master or turn ON Purchase HSN / Tax Type in Settings."
            );

            // Give a clear error before submit, rather than guessing CGST/SGST.
            var selectedHsn = hsnByRef[row.querySelector(".js-hsn").value] || {};
            if (num(selectedHsn.gst_rate) > 0) {
                var branchCode = String(branchContext.state_code || "").trim();
                var supplierCode = String((supplierByRef[supplierRef] || {}).state_code || "").trim();
                var stateCodePattern = /^(0[1-9]|[12][0-9]|3[0-8])$/;
                if (!stateCodePattern.test(branchCode) || !stateCodePattern.test(supplierCode)) {
                    throw new Error("GST purchase requires valid Branch and Supplier State Codes. Update the respective masters.");
                }
            }







            items.push({



                item_ref:row.dataset.itemRef || "",



                product_ref:row.dataset.productRef,
                batch_prices:Object.entries(row._sellingChanges||{}).map(function(pair){return {sales_type_id:Number(pair[0]),mode:pair[1].mode,markup_type:pair[1].markup_type,markup_value:pair[1].markup_value,profit_gst_percent:pair[1].profit_gst_percent,rate:pair[1].rate};}),



                hsn_ref:row.querySelector(".js-hsn").value,



                purchase_tax_type:Number(row.querySelector(".js-tax-type").value || 2),



                primary_qty:q1,



                secondary_qty:q2,



                free_primary_qty:f1,



                free_secondary_qty:f2,



                expiry:row.querySelector(".js-expiry").value,



                mrp:num(row.querySelector(".js-mrp").value),
                mrp_unit_id:Number(row.querySelector(".js-mrp-unit").value),



                purchase_rate:rate,



                discount_type:Number(row.querySelector(".js-discount-type").value),



                discount_value:num(row.querySelector(".js-discount-value").value),
                line_amount_excl:calculateLine(row).taxable,
                line_amount_incl:calculateLine(row).total



            });



        });



        if (!items.length) throw new Error("Enter at least one Product.");







        var payload = {



            purchase_date:document.getElementById("purchaseDate").value,



            supplier_ref:supplierRef,



            supplier_invoice_no:invoiceNo,



            invoice_date:document.getElementById("invoiceDate").value,



            overall_discount_type:Number(document.getElementById("overallDiscountType").value || 1),



            overall_discount_value:num(document.getElementById("overallDiscountValue").value),



            round_off:roundOffValue,



            items:items




        };







        if (editMode) {



            payload.ref = editRef;







            /*



             * An already-settled Purchase never changes its payment here.



             * An unpaid Purchase behaves exactly like normal Purchase Entry.



             */



            if (hasExistingSettlement()) {



                return payload;



            }



        }







        var credit = currentCredit();



        var available = currentAvailableCredit();



        if (credit > available + 0.01) throw new Error("Store Credit cannot exceed Available Credit.");







        var payments = [];



        document.querySelectorAll(".payment-row").forEach(function (row) {



            var amount = num(row.querySelector(".js-pay-amount").value);



            if (amount <= 0) return;



            var account = row.querySelector(".js-pay-account").value;



            if (!account) throw new Error(paymentModeName(Number(row.dataset.mode)) + ": select Account.");



            payments.push({



                mode:Number(row.dataset.mode),



                account_ref:account,



                amount:amount,



                cheque_no:row.querySelector(".js-cheque-no") ? row.querySelector(".js-cheque-no").value.trim() : "",



                cheque_date:row.querySelector(".js-cheque-date") ? row.querySelector(".js-cheque-date").value : ""



            });



        });







        var grand = num(document.getElementById("grandTotal").dataset.value);



        if (currentPaid() + credit > grand + 0.01) throw new Error("Payment + Store Credit cannot exceed Grand Total.");



        payload.credit_amount = credit;



        payload.payments = payments;



        return payload;



    }







    async function savePurchase() {



        var button = document.getElementById("savePurchase");



        try {



            var payload = buildPayload();



            button.disabled = true;



            button.textContent = editMode ? "Updating..." : "Saving...";



            var response = await App.api("api/purchases.php", {method:editMode ? "PUT" : "POST", body:payload});



            toast(response.message || (editMode ? "Purchase updated successfully." : "Purchase saved successfully."), "success");



            var purchase = response.data && response.data.purchase ? response.data.purchase : null;



            window.location.href = purchase && purchase.ref ? "purchase-view.php?ref=" + encodeURIComponent(purchase.ref) : "purchase-list.php";



        } catch (error) {



            var detailedMessage = error && error.message ? error.message : "Unable to save Purchase.";



            if (error && error.errors && typeof error.errors === "object") {



                Object.keys(error.errors).some(function (key) {



                    var value = error.errors[key];



                    if (Array.isArray(value)) value = value.length ? value[0] : "";



                    if (value) {



                        detailedMessage = String(value);



                        return true;



                    }



                    return false;



                });



            }



            toast(detailedMessage, "danger");



            button.disabled = false;



            button.innerHTML = '<i data-lucide="save"></i> ' + (editMode ? "UPDATE PURCHASE" : "SAVE PURCHASE");



            if (window.lucide) window.lucide.createIcons();



        }



    }







    function populatePurchase(p) {



        if (Number(p.status) !== 1) {



            throw new Error("Deleted/Cancelled Purchase cannot be edited.");



        }







        document.getElementById("formTitle").textContent = "Edit Purchase";



        document.getElementById("savePurchase").innerHTML =



            '<i data-lucide="save"></i> UPDATE PURCHASE';







        document.getElementById("purchaseNo").value = p.purchase_no || "";



        document.getElementById("purchaseDate").value =



            p.purchase_date || today();



        document.getElementById("invoiceNo").value =



            p.supplier_invoice_no || "";



        document.getElementById("invoiceDate").value =



            p.invoice_date || today();







        roundingEnabled = Math.abs(num(p.round_off)) > 0.0001;







        setPurchaseOverallDiscount(p.overall_discount_type, p.overall_discount_value);







        /*



         * IMPORTANT:



         * refs are encrypted and can be different between options API and



         * purchase-record API. Match by stable Supplier Code.



         */



        var supplier =



            supplierByCode[



                String(p.supplier_code || "").trim().toLowerCase()



            ] || null;







        if (!supplier) {



            throw new Error(



                "The Supplier used in this Purchase is not available in the current Supplier list."



            );



        }







        selectGlobal(



            supplierSelect,



            document.getElementById("supplierRef"),



            supplier.ref



        );







        document.getElementById("supplierRef").disabled = true;







        document.getElementById("itemRows").innerHTML = "";







        (p.items || []).forEach(function (item) {



            /*



             * Match Product by stable Product Code, not encrypted ref.



             */



            var product =



                productByCode[



                    String(item.product_code || "").trim().toLowerCase()



                ] || null;







            if (!product) {



                throw new Error(



                    "Product " +



                    String(item.product_code || item.product_name || "") +



                    " is not available in the current Product Master."



                );



            }







            var row = rowTemplate();



            document.getElementById("itemRows").appendChild(row);



            syncPurchaseHsnTaxColumn();



            initializeRowSelects(row);







            row.dataset.itemRef = item.item_ref || "";







            /*



             * selectProduct applies current Product Master defaults and current



             * option ref. Then the saved Purchase values are restored below.



             */



            selectProduct(row, product, false);
            row._savedBatchPrices=Object.fromEntries((item.batch_selling_rates||[]).map(x=>[Number(x.sales_type_id),x]));







            /*



             * Match HSN by stable HSN Code, not encrypted ref.



             */



            var savedHsnCode =



                String(item.hsn_code || "").trim().toLowerCase();







            var editHsn =



                savedHsnCode !== ""



                    ? hsnByCode[savedHsnCode] || null



                    : null;







            row.querySelector(".js-hsn").value =



                editHsn



                    ? editHsn.ref



                    : (purchaseHsnTaxColumnVisible ? (product.hsn_ref || "") : "");







            var taxType = Number(



                item.purchase_tax_type ||



                product.purchase_tax_type ||



                2



            );







            if (taxType !== 1 && taxType !== 2) {



                taxType = 2;



            }







            row.querySelector(".js-tax-type").value =



                String(taxType);







            row.querySelector(".js-primary-qty").value =



                Number(item.primary_qty || 0) || "";







            row.querySelector(".js-secondary-qty").value =



                Number(item.secondary_qty || 0) || "";







            row.querySelector(".js-free-primary").value =



                Number(item.free_primary_qty || 0) || "";







            row.querySelector(".js-free-secondary").value =



                Number(item.free_secondary_qty || 0) || "";







            row.querySelector(".js-expiry").value =



                item.expiry_date



                    ? String(item.expiry_date).slice(0, 10)



                    : "";







            row.querySelector(".js-mrp").value =



                Number(item.mrp || 0).toFixed(2);
            setPurchaseMrpUnit(row,product,item.mrp_unit_id);







            row.querySelector(".js-rate").value =



                Number(item.purchase_rate || 0).toFixed(4);
            syncPurchaseRatePair(row);







            setPurchaseDiscount(row,item.discount_type,item.discount_value);







            calculateRow(row);



        });







        addBlankRow(false);







        existingSettlement.paid =



            num(p.paid_total);







        existingSettlement.discount =



            num(p.settlement_discount_total);







        existingSettlement.credit =



            num(p.credit_used);







        /*



         * calculatePayments() decides:



         * - active settlement -> existing settlement summary only



         * - no settlement     -> normal payment controls



         */



        document.getElementById("createSettlement").hidden = true;



        document.getElementById("editSettlement").hidden = true;



        document.getElementById("editNoSettlement").hidden = true;







        document.getElementById("creditAmount").value = "0";



        document.getElementById("paymentRows").innerHTML = "";







        calculateTotals();







        if (window.lucide) {



            window.lucide.createIcons();



        }



    }















    async function init() {



        document.getElementById("purchaseDate").value = today();



        document.getElementById("invoiceDate").value = today();



        try {



            var response = await App.api("api/purchases.php?options=1");



            var data = response.data || {};



            canEditSellingRates = data.can_edit_selling_rates === true;
            canCreateProducts = data.can_create_products === true;
            scActions = Array.isArray(data.allowed_actions) ? data.allowed_actions.map(Number) : [];
            products = data.products || [];



            suppliers = data.suppliers || [];



            accounts = data.accounts || [];



            hsns = data.hsns || [];



            branchContext = data.branch || {};
            purchaseInitColumnDrag();

            purchaseHsnTaxColumnVisible = data.purchase_hsn_tax_column_mode !== 'off';
            purchaseExpiryColumnVisible = data.show_expiry_column !== 'off';
            syncPurchaseHsnTaxColumn();

            document.getElementById("purchaseNo").value = data.next_purchase_no || "";















            productByRef = {};



            productByCode = {};







            products.forEach(function (p) {



                productByRef[p.ref] = p;



                productByCode[



                    String(p.product_code || "").trim().toLowerCase()



                ] = p;



            });







            hsnByRef = {};



            hsnByCode = {};







            hsns.forEach(function (h) {



                hsnByRef[h.ref] = h;



                hsnByCode[



                    String(h.hsn_code || "").trim().toLowerCase()



                ] = h;



            });







            supplierByRef = {};



            supplierByCode = {};







            suppliers.forEach(function (s) {



                supplierByRef[s.ref] = s;



                supplierByCode[



                    String(s.code || "").trim().toLowerCase()



                ] = s;



            });







            var supplierEl = document.getElementById("supplierRef");



            supplierEl.innerHTML = '<option value="">Select Supplier</option>' + suppliers.map(function (s) {



                return '<option value="' + App.escapeHtml(s.ref) + '">' + App.escapeHtml(s.code + " - " + s.name) + '</option>';



            }).join("");



            supplierSelect = GlobalSelect.init(supplierEl, {placeholder:"Select Supplier"});



            supplierSelect.refresh();



            supplierEl.addEventListener("change", function () { scRefreshButton(); updateSupplierCredit(true); refreshSupplierHistory(); calculateTotals(); });







            if (editMode) {



                var editResponse = await App.api("api/purchases.php?ref=" + encodeURIComponent(editRef));



                populatePurchase((editResponse.data || {}).purchase || {});
                scRefreshButton();



            } else {



                addBlankRow(true);



                updateSupplierCredit(true);



            }



        } catch (error) {



            App.showError(error, error.message || "Unable to load Purchase Entry.");



        }



    }







    document.querySelectorAll(".js-payment-mode").forEach(function (button) {



        button.addEventListener("click", function () { addPaymentMode(Number(this.dataset.mode)); });



    });



    document.getElementById("creditAmount").addEventListener("input", calculatePayments);



    ['overallDiscountFixed','overallDiscountPercent'].forEach(function(id){
        var input=document.getElementById(id);
        input.addEventListener('input',function(){updatePurchaseOverallDiscountPair(input);});
        input.addEventListener('blur',function(){calculateTotals();});
    });



    document.getElementById("roundToggle").addEventListener("click", function () {



        roundingEnabled = !roundingEnabled;



        calculateTotals();



    });



    document.getElementById("savePurchase").addEventListener("click", savePurchase);




    var scActions = [];
    var scRef = "";
    var scToken = "";
    var scEditRef = "";
    var scBusy = false;
    var scDialog = document.getElementById("supplierCreditDialog");
    var scForm = document.getElementById("scForm");
    function scNewToken() {
        return Array.from(window.crypto.getRandomValues(new Uint8Array(16)), function (v) { return v.toString(16).padStart(2,"0"); }).join("");
    }
    function scSetBusy(busy) {
        scBusy=busy;
        document.getElementById("scSave").disabled=busy || scActions.indexOf(scEditRef?3:2)<0;
        document.getElementById("scCancelEdit").disabled=busy;
        document.getElementById("scClose").disabled=busy;
        document.getElementById("scDone").disabled=busy;
        document.getElementById("scAmount").disabled=busy;
        document.getElementById("scRemarks").disabled=busy;
        document.querySelectorAll("#scHistory button").forEach(function(b){b.disabled=busy;});
    }
    function scResetEditor() {
        scEditRef=""; scToken=""; scForm.reset();
        document.getElementById("scTitle").textContent="Add Supplier Credit";
        document.getElementById("scSave").textContent="Save Credit";
        document.getElementById("scCancelEdit").hidden=true;
        scForm.hidden=scActions.indexOf(2)<0;
        scSetBusy(scBusy);
    }
    function scEdit(entry) {
        if(scBusy || scActions.indexOf(3)<0 || Number(entry.status)!==1 || num(entry.used_amount)>0 || Number(entry.allocation_count)>0) return;
        scEditRef=entry.ref; scToken="";
        scForm.hidden=false;
        document.getElementById("scTitle").textContent="Edit Supplier Credit – "+entry.credit_no;
        document.getElementById("scAmount").value=num(entry.amount).toFixed(2);
        document.getElementById("scRemarks").value=entry.remarks;
        document.getElementById("scSave").textContent="Update Credit";
        document.getElementById("scCancelEdit").hidden=false;
        document.getElementById("scMessage").textContent="";
        scSetBusy(false);
        document.getElementById("scAmount").focus();
        document.getElementById("scAmount").select();
    }
    function scRefreshButton() {
        var button = document.getElementById("openSupplierCredit");
        // Opening the dialog is harmless; the credit API authorizes every action.
        // Do not leave the button disabled when older purchase options omit actions.
        button.title = document.getElementById("supplierRef").value ? "Add / view supplier credit" : "Select a supplier first";
    }
    function scApply(data) {
        scActions=Array.isArray(data.allowed_actions)?data.allowed_actions.map(Number):[];
        var value=num(data.available_credit);
        if (supplierByRef[scRef]) supplierByRef[scRef].available_credit=value;
        document.getElementById("scBalance").textContent=money(value);
        if (document.getElementById("supplierRef").value===scRef) updateSupplierCredit(false);
        scForm.hidden=scActions.indexOf(scEditRef?3:2)<0;
        var history=document.getElementById("scHistory");
        history.replaceChildren();
        (data.credits||[]).forEach(function (entry) {
            var card=document.createElement("div"); card.className="sc-history-item";
            var title=document.createElement("strong"); title.textContent=entry.credit_no+" · "+money(entry.amount); card.appendChild(title);
            var detail=document.createElement("span"); detail.textContent=entry.credit_date+" · "+entry.remarks; card.appendChild(detail);
            var status=document.createElement("small"); status.textContent=Number(entry.status)===1?"Used: "+money(entry.used_amount)+" · Remaining: "+money(Math.max(0,num(entry.amount)-num(entry.used_amount))):"Cancelled"; card.appendChild(status);
            if (Number(entry.status)===1 && num(entry.used_amount)<=0 && Number(entry.allocation_count||0)===0) {
                var actions=document.createElement("div"); actions.className="sc-history-actions";
                if(scActions.indexOf(3)>=0){
                    var edit=document.createElement("button"); edit.type="button"; edit.className="btn btn-outline-primary btn-sm"; edit.textContent="Edit";
                    edit.addEventListener("click",function(){scEdit(entry);}); actions.appendChild(edit);
                }
                if(scActions.indexOf(4)>=0){
                    var button=document.createElement("button"); button.type="button"; button.className="btn btn-outline-danger btn-sm"; button.textContent="Delete";
                    button.addEventListener("click",function(){scCancel(entry);}); actions.appendChild(button);
                }
                if(actions.childElementCount)card.appendChild(actions);
            }
            history.appendChild(card);
        });
        if (!history.childElementCount) history.textContent="No additional credits recorded.";
    }
    async function scOpen() {
        if (scBusy || scDialog.open) return;
        scRef = document.getElementById("supplierRef").value;
        if (!scRef || !supplierByRef[scRef]) {
            toast("Select a supplier first.", "warning");
            return;
        }
        scActions = [];
        scResetEditor();
        var message = document.getElementById("scMessage");
        message.textContent = "";
        document.getElementById("scSupplier").textContent = supplierByRef[scRef].name;
        document.getElementById("scBalance").textContent = money(currentAvailableCredit());
        document.getElementById("scHistory").textContent = "Loading…";
        scForm.hidden = true;
        try {
            scDialog.showModal();
        } catch (error) {
            App.showError(error, "Unable to open supplier credit dialog. Please use an updated browser.");
            return;
        }
        scSetBusy(true);
        try {
            var response = await App.api("api/supplier-credits.php?supplier_ref=" + encodeURIComponent(scRef));
            scApply(response.data || {});
            if (scActions.indexOf(2) < 0) message.textContent = "You do not have permission to add supplier credit.";
        } catch (error) {
            message.textContent = error.message || "Unable to load supplier credits. Verify the credit API and SQL migration.";
            document.getElementById("scHistory").textContent = "";
        } finally {
            scSetBusy(false);
        }
    }
    async function scCancel(entry) {
        if(scBusy || !window.confirm("Delete "+entry.credit_no+"? Its unused amount will be removed from Available Credit.")) return;
        scSetBusy(true);document.getElementById("scMessage").textContent="";
        try {var response=await App.api("api/supplier-credits.php",{method:"DELETE",body:{supplier_ref:scRef,credit_ref:entry.ref}});scApply(response.data||{});if(scEditRef===entry.ref)scResetEditor();toast(response.message||"Credit deleted.","success");}
        catch(e){document.getElementById("scMessage").textContent=e.message||"Unable to delete credit.";}
        finally{scSetBusy(false);}
    }
    document.getElementById("openSupplierCredit").addEventListener("click",scOpen);
    document.getElementById("scClose").addEventListener("click",function(){if(!scBusy)scDialog.close();});
    document.getElementById("scDone").addEventListener("click",function(){if(!scBusy)scDialog.close();});
    scDialog.addEventListener("cancel",function(e){if(scBusy)e.preventDefault();});
    document.getElementById("scCancelEdit").addEventListener("click",function(){if(!scBusy){scResetEditor();document.getElementById("scMessage").textContent="";}});
    scForm.addEventListener("submit",async function(e){
        e.preventDefault();if(scBusy || scActions.indexOf(scEditRef?3:2)<0)return;
        var amount=document.getElementById("scAmount").value.trim();
        var remarks=document.getElementById("scRemarks").value.trim();
        var msg=document.getElementById("scMessage");msg.textContent="";
        if(!/^\d{1,12}(?:\.\d{1,2})?$/.test(amount)||Number(amount)<=0||!remarks){msg.textContent="Enter a positive amount (up to 2 decimals) and remarks.";return;}
        scSetBusy(true);
        try{
            var editing=!!scEditRef;
            var body={supplier_ref:scRef,amount:amount,remarks:remarks};
            if(editing){body.credit_ref=scEditRef;}else{if(!scToken)scToken=scNewToken();body.request_token=scToken;}
            var response=await App.api("api/supplier-credits.php",{method:editing?"PUT":"POST",body:body});
            scApply(response.data||{});scResetEditor();toast(response.message||(editing?"Credit updated.":"Credit saved."),"success");
            if(!editing)scDialog.close();
        }catch(error){msg.textContent=error.message||"Unable to save credit. Retry the same details to avoid duplicate credit.";}
        finally{scSetBusy(false);}
    });

    document.addEventListener("DOMContentLoaded", init);



    if (window.lucide) window.lucide.createIcons();



})();



</script>



</body>



</html>
