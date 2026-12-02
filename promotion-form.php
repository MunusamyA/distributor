<?php

require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'scheme Rules';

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

<link rel="stylesheet" href="assets/css/style.css">



<script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>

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

<script src="assets/js/validation.js"></script>

<script src="assets/js/global-select.js"></script>



<div class="card form-card mb-4">

<form id="promotionForm" novalidate>



    <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">

        <div>

            <h2 id="pageHeading">scheme Rules</h2>

            <p class="mb-0">

                Edit scheme values directly in each row, then Save Changes. Use Delete to remove a rule.

            </p>

        </div>



        <div class="d-flex flex-wrap gap-2 align-items-center">

            <input id="promotionSearch" type="search" class="form-control form-control-sm" style="max-width:235px" placeholder="Search schemes" aria-label="Search schemes">

        </div>

    </div>



    <div class="card-body">



        <section>

            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">

                <div>

                    <h3 class="h6 mb-1">All scheme Rules</h3>

                    <p class="small text-secondary mb-0">

                        Edit existing rules directly, Delete a row, or Add Rule for a new scheme.

                    </p>

                </div>



                <button

                    id="addRuleButton"

                    type="button"

                    class="btn btn-outline-secondary"

                >

                    <i data-lucide="plus"></i>

                    Add Rule

                </button>

            </div>



            <div class="table-responsive border rounded">

                <table class="table align-middle mb-0" id="ruleTable">

                    <thead>

                    <tr>

                        <th style="min-width:155px;">Scope Type</th>

                        <th style="min-width:250px;">Product / Category / Brand</th>

                        <th style="min-width:190px;">Offer Type</th>

                        <th style="min-width:145px;">From Date</th>

                        <th style="min-width:145px;">To Date</th>

                        <th style="min-width:125px;">Status</th>

                        <th style="min-width:420px;">Offer Details</th>

                        <th style="width:70px;">Action</th>

                    </tr>

                    </thead>



                    <tbody id="ruleCards">

                    <tr>

                        <td colspan="8" class="text-center text-secondary py-4">

                            Loading scheme Rules...

                        </td>

                    </tr>

                    </tbody>

                </table>

            </div>

        </section>



    </div>



    <div class="card-footer d-flex flex-wrap justify-content-end gap-2">

        <button type="button" id="discardButton" class="btn btn-outline-secondary">Discard Unsaved Changes</button>



        <button

            id="saveButton"

            class="btn btn-primary"

            type="submit"

        >

            <i data-lucide="save"></i>

            Save Changes

        </button>

    </div>



</form>

</div>



<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>



<script>

(function (window, document) {

    "use strict";



    var API = "api/promotions.php";

    var form = document.getElementById("promotionForm");

    var saveButton = document.getElementById("saveButton");

    var savedRows = [];

    var busy = false;

    var currentFilter = "";



    var allowedActions = [];



    var options = {

        promotion_types: [],

        scope_types: [],

        products: [],

        categories: [],

        subcategories: [],

        brands: [],

        sales_types: [],

        unit_basis: []

    };



    /*

     * key:

     * PRODUCT|encrypted-ref

     * CATEGORY|encrypted-ref

     * etc.

     */

    var ruleState = {};

    var ruleSequence = 0;



    function el(id) {

        return document.getElementById(id);

    }



    function esc(value) {

        return String(value == null ? "" : value)

            .replace(/&/g, "&amp;")

            .replace(/</g, "&lt;")

            .replace(/>/g, "&gt;")

            .replace(/"/g, "&quot;");

    }



    function hasAction(id) {

        return allowedActions.indexOf(Number(id)) !== -1;

    }



    function today() {

        var d = new Date();

        return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');

    }



    function scopeItems(type) {

        if (type === "PRODUCT") return options.products || [];

        if (type === "CATEGORY") return options.categories || [];

        if (type === "SUBCATEGORY") return options.subcategories || [];

        if (type === "BRAND") return options.brands || [];

        if (type === "SALES_TYPE") return options.sales_types || [];

        return [];

    }



    function scopeTypeLabel(type) {

        var found = (options.scope_types || []).find(function (item) {

            return item.value === type;

        });



        return found ? found.label : type;

    }



    function offerTypeLabel(type) {

        var found = (options.promotion_types || []).find(function (item) {

            return item.value === type;

        });



        return found ? found.label : type;

    }



    function nextRuleKey() {

        ruleSequence += 1;

        return "rule_" + ruleSequence;

    }



    function defaultRule(type, ref, text) {

        return {

            key: nextRuleKey(),

            scope_type: type || "PRODUCT",

            scope_ref: ref || "",

            scope_text: text || "",



            promotion_type: "",

            valid_from: today(),

            valid_to: today(),

            status: 1,



            buy_unit_basis: "",

            reward_unit_basis: "",



            buy_qty: "",

            get_qty: "",

            min_amount: "",

            discount_value: "",

            discount_percent: "",

            max_discount: "",

            promo_price: "",

            reward_product_ref: "",

            reward_qty: "",

            credit_amount: "",

            coupon_code: "",



            slabs: []

        };

    }



    // Add Rule: create a new draft in memory; nothing is written until Save Changes.
    function addBlankRule() {
        var rule = defaultRule("PRODUCT", "", "");
        ruleState[rule.key] = rule;

        // Use the existing renderer so scope, offer, dates, status, and details
        // retain the same controls/validation as edited promotion rules.
        renderRuleCards();

        // Bring the newly inserted rule into view when the list is long.
        var row = document.querySelector('#ruleCards tr[data-key="' + rule.key + '"]');
        if (row && typeof row.scrollIntoView === "function") {
            row.scrollIntoView({behavior: "smooth", block: "nearest"});
        }
    }

    function typeOptions(selected) {

        var html =

            '<option value="">Select Offer Type</option>';



        (options.promotion_types || []).forEach(

            function (item) {

                html +=

                    '<option value="' +

                    esc(item.value) +

                    '"' +

                    (

                        String(selected || "") === String(item.value)

                            ? ' selected'

                            : ''

                    ) +

                    '>' +

                    esc(item.label) +

                    '</option>';

            }

        );



        return html;

    }



    function statusOptions(selected) {

        selected = Number(selected == null ? 1 : selected);



        return (

            '<option value="1"' +

                (selected === 1 ? ' selected' : '') +

            '>Active</option>' +

            '<option value="0"' +

                (selected === 0 ? ' selected' : '') +

            '>Inactive</option>'

        );

    }



    function unitOptions(selected) {

        var html =

            '<option value="">Select Unit</option>';



        (options.unit_basis || []).forEach(

            function (item) {

                html +=

                    '<option value="' +

                    esc(item.value) +

                    '"' +

                    (

                        String(selected || "") === String(item.value)

                            ? ' selected'

                            : ''

                    ) +

                    '>' +

                    esc(item.label) +

                    '</option>';

            }

        );



        return html;

    }



    function productOptions(selected) {

        var html =

            '<option value="">Select Product</option>';



        (options.products || []).forEach(

            function (item) {

                html +=

                    '<option value="' +

                    esc(item.ref) +

                    '"' +

                    (

                        String(selected || "") === String(item.ref)

                            ? ' selected'

                            : ''

                    ) +

                    '>' +

                    esc(item.text) +

                    '</option>';

            }

        );



        return html;

    }



    function isQuantityType(type) {

        return [

            "QTY_FIXED_DISCOUNT",

            "QTY_PERCENT_DISCOUNT",

            "BUY_X_GET_Y_SAME",

            "BUY_X_GET_Y_OTHER",

            "BUNDLE_PRICE",

            "SLAB_PRICE",

            "BUY_X_GET_Y_DISCOUNT",

            "NTH_ITEM_DISCOUNT",

            "CHEAPEST_ITEM_FREE",

            "MIX_MATCH_QTY",

            "MIX_MATCH_BOGO",

            "MULTI_BUY_PRICE",

            "FREE_QTY_SLAB"

        ].indexOf(type) !== -1;

    }



    function needsRewardUnit(type) {

        return [

            "BUY_X_GET_Y_SAME",

            "BUY_X_GET_Y_OTHER",

            "MIX_MATCH_BOGO",

            "FREE_QTY_SLAB",

            "FREE_GIFT",

            "INVOICE_FREE_PRODUCT"

        ].indexOf(type) !== -1;

    }



    function field(key, label, value, required) {

        return (

            '<div class="col">' +

                '<div class="field mb-0">' +

                    '<label class="form-label' +

                        (required ? ' required' : '') +

                    '">' +

                        esc(label) +

                    '</label>' +

                    '<input ' +

                        'class="form-control js-rule-input" ' +

                        'data-name="' + esc(key) + '" ' +

                        'type="text" ' +

                        'inputmode="decimal" ' +

                        (required ? 'required ' : '') +

                        'value="' + esc(value == null ? "" : value) + '">' +

                '</div>' +

            '</div>'

        );

    }



    function couponField(value) {

        return (

            '<div class="col">' +

                '<div class="field mb-0">' +

                    '<label class="form-label required">Coupon Code</label>' +

                    '<input ' +

                        'class="form-control js-rule-input" ' +

                        'data-name="coupon_code" ' +

                        'type="text" ' +

                        'maxlength="60" ' +

                        'required ' +

                        'value="' + esc(value || "") + '">' +

                '</div>' +

            '</div>'

        );

    }



    function selectField(name, label, html, required, className) {

        return (

            '<div class="col">' +

                '<div class="field mb-0">' +

                    '<label class="form-label' +

                        (required ? ' required' : '') +

                    '">' +

                        esc(label) +

                    '</label>' +

                    '<select ' +

                        'class="form-select js-rule-select ' +

                            esc(className || "") +

                        '" ' +

                        'data-name="' + esc(name) + '" ' +

                        (required ? 'required ' : '') +

                    '>' +

                        html +

                    '</select>' +

                '</div>' +

            '</div>'

        );

    }



    function renderSlabs(rule, holder) {

        var type = rule.promotion_type;



        var header =

            type === "SLAB_PRICE"

                ? '<th>Qty From</th><th>Qty To</th><th>Offer Price</th><th>Action</th>'

                : (

                    type === "FREE_QTY_SLAB"

                        ? '<th>Buy Qty</th><th>Free Qty</th><th>Action</th>'

                        : '<th>Qty</th><th>Offer Price</th><th>Action</th>'

                );



        holder.innerHTML +=

            '<div class="col-12">' +

                '<div class="table-responsive border rounded">' +

                    '<table class="table align-middle mb-0">' +

                        '<thead><tr>' + header + '</tr></thead>' +

                        '<tbody class="js-slab-body"></tbody>' +

                    '</table>' +

                '</div>' +

                '<button type="button" class="btn btn-sm btn-outline-secondary mt-2 js-add-slab">' +

                    '<i data-lucide="plus"></i> Add Row' +

                '</button>' +

            '</div>';



        var slabBody =

            holder.querySelector(".js-slab-body");



        function draw() {

            slabBody.innerHTML = "";



            if (!rule.slabs.length) {

                rule.slabs.push({

                    min_qty: "",

                    max_qty: "",

                    offer_price: "",

                    free_qty: ""

                });

            }



            rule.slabs.forEach(

                function (slab, index) {

                    var tr =

                        document.createElement("tr");



                    if (type === "SLAB_PRICE") {

                        tr.innerHTML =

                            '<td><input class="form-control js-slab-input" data-index="' + index + '" data-name="min_qty" value="' + esc(slab.min_qty) + '"></td>' +

                            '<td><input class="form-control js-slab-input" data-index="' + index + '" data-name="max_qty" value="' + esc(slab.max_qty) + '"></td>' +

                            '<td><input class="form-control js-slab-input" data-index="' + index + '" data-name="offer_price" value="' + esc(slab.offer_price) + '"></td>' +

                            '<td><button type="button" class="btn btn-sm btn-outline-danger js-remove-slab" data-index="' + index + '"><i data-lucide="trash-2"></i></button></td>';

                    } else if (type === "FREE_QTY_SLAB") {

                        tr.innerHTML =

                            '<td><input class="form-control js-slab-input" data-index="' + index + '" data-name="min_qty" value="' + esc(slab.min_qty) + '"></td>' +

                            '<td><input class="form-control js-slab-input" data-index="' + index + '" data-name="free_qty" value="' + esc(slab.free_qty) + '"></td>' +

                            '<td><button type="button" class="btn btn-sm btn-outline-danger js-remove-slab" data-index="' + index + '"><i data-lucide="trash-2"></i></button></td>';

                    } else {

                        tr.innerHTML =

                            '<td><input class="form-control js-slab-input" data-index="' + index + '" data-name="min_qty" value="' + esc(slab.min_qty) + '"></td>' +

                            '<td><input class="form-control js-slab-input" data-index="' + index + '" data-name="offer_price" value="' + esc(slab.offer_price) + '"></td>' +

                            '<td><button type="button" class="btn btn-sm btn-outline-danger js-remove-slab" data-index="' + index + '"><i data-lucide="trash-2"></i></button></td>';

                    }



                    slabBody.appendChild(tr);

                }

            );



            if (window.lucide) {

                window.lucide.createIcons();

            }

        }



        holder.querySelector(".js-add-slab")

            .addEventListener(

                "click",

                function () {

                    rule.slabs.push({

                        min_qty: "",

                        max_qty: "",

                        offer_price: "",

                        free_qty: ""

                    });



                    draw();

                }

            );



        slabBody.addEventListener(

            "input",

            function (event) {

                var input =

                    event.target.closest(".js-slab-input");



                if (!input) return;



                var index =

                    Number(input.getAttribute("data-index"));



                var name =

                    input.getAttribute("data-name");



                if (!rule.slabs[index]) return;



                rule.slabs[index][name] =

                    input.value;

            }

        );



        slabBody.addEventListener(

            "click",

            function (event) {

                var button =

                    event.target.closest(".js-remove-slab");



                if (!button) return;



                var index =

                    Number(button.getAttribute("data-index"));



                rule.slabs.splice(index,1);



                draw();

            }

        );



        draw();

    }



    function renderOfferDetails(rule, container) {

        var type = rule.promotion_type;



        if (!type) {

            container.innerHTML =

                '<span class="text-secondary small">Select Offer Type</span>';

            return;

        }



        var html =

            '<div class="d-flex flex-wrap align-items-end gap-2">';



        function compactInput(name, label, value, width, required) {

            return (

                '<div style="min-width:' + (width || 100) + 'px;">' +

                    '<label class="form-label small mb-1' +

                        (required ? ' required' : '') +

                    '">' +

                        esc(label) +

                    '</label>' +

                    '<input ' +

                        'class="form-control form-control-sm js-rule-input" ' +

                        'data-name="' + esc(name) + '" ' +

                        'type="text" ' +

                        'inputmode="decimal" ' +

                        (required ? 'required ' : '') +

                        'value="' + esc(value == null ? "" : value) + '">' +

                '</div>'

            );

        }



        function compactSelect(name, label, optionHtml, width, required, extraClass) {

            return (

                '<div style="min-width:' + (width || 135) + 'px;">' +

                    '<label class="form-label small mb-1' +

                        (required ? ' required' : '') +

                    '">' +

                        esc(label) +

                    '</label>' +

                    '<select ' +

                        'class="form-select form-select-sm js-rule-select ' +

                            esc(extraClass || "") +

                        '" ' +

                        'data-name="' + esc(name) + '" ' +

                        (required ? 'required ' : '') +

                    '>' +

                        optionHtml +

                    '</select>' +

                '</div>'

            );

        }



        if (isQuantityType(type)) {

            html += compactSelect(

                "buy_unit_basis",

                "Buy Unit",

                unitOptions(rule.buy_unit_basis),

                145,

                true,

                "js-buy-unit"

            );

        }



        if (needsRewardUnit(type)) {

            html += compactSelect(

                "reward_unit_basis",

                "Free Unit",

                unitOptions(rule.reward_unit_basis),

                145,

                true,

                "js-reward-unit"

            );

        }



        if (type === "FIXED_DISCOUNT") {

            html += compactInput("discount_value","Discount ₹",rule.discount_value,110,true);

        }



        if (type === "PERCENT_DISCOUNT") {

            html += compactInput("discount_percent","Discount %",rule.discount_percent,105,true);

        }



        if (type === "QTY_FIXED_DISCOUNT") {

            html += compactInput("buy_qty","Buy Qty",rule.buy_qty,90,true);

            html += compactInput("discount_value","Discount ₹",rule.discount_value,110,true);

        }



        if (type === "QTY_PERCENT_DISCOUNT") {

            html += compactInput("buy_qty","Buy Qty",rule.buy_qty,90,true);

            html += compactInput("discount_percent","Discount %",rule.discount_percent,105,true);

        }



        if (type === "BUY_X_GET_Y_SAME") {

            html += compactInput("buy_qty","Buy Qty",rule.buy_qty,90,true);

            html += compactInput("get_qty","Free Qty",rule.get_qty,90,true);

        }



        if (type === "BUY_X_GET_Y_OTHER") {

            html += compactInput("buy_qty","Buy Qty",rule.buy_qty,90,true);

            html += compactSelect(

                "reward_product_ref",

                "Free Product",

                productOptions(rule.reward_product_ref),

                210,

                true,

                "js-reward-product"

            );

            html += compactInput("reward_qty","Free Qty",rule.reward_qty,90,true);

        }



        if (type === "BUNDLE_PRICE") {

            html += compactInput("buy_qty","Bundle Qty",rule.buy_qty,95,true);

            html += compactInput("promo_price","Bundle Price",rule.promo_price,115,true);

        }



        if (type === "AMOUNT_FIXED_DISCOUNT") {

            html += compactInput("min_amount","Min Amount",rule.min_amount,115,true);

            html += compactInput("discount_value","Discount ₹",rule.discount_value,110,true);

        }



        if (type === "AMOUNT_PERCENT_DISCOUNT") {

            html += compactInput("min_amount","Min Amount",rule.min_amount,115,true);

            html += compactInput("discount_percent","Discount %",rule.discount_percent,105,true);

        }



        if (type === "BUY_X_GET_Y_DISCOUNT") {

            html += compactInput("buy_qty","Buy Qty",rule.buy_qty,90,true);

            html += compactInput("get_qty","Discount Qty",rule.get_qty,105,true);

            html += compactInput("discount_percent","Discount %",rule.discount_percent,105,true);

        }



        if (type === "NTH_ITEM_DISCOUNT") {

            html += compactInput("buy_qty","Nth Item",rule.buy_qty,90,true);

            html += compactInput("discount_percent","Discount %",rule.discount_percent,105,true);

        }



        if (type === "CHEAPEST_ITEM_FREE") {

            html += compactInput("buy_qty","Qualifying Qty",rule.buy_qty,105,true);

        }



        if (type === "MIX_MATCH_QTY") {

            html += compactInput("buy_qty","Qualifying Qty",rule.buy_qty,105,true);

            html += compactInput("discount_value","Discount ₹",rule.discount_value,110,true);

        }



        if (type === "MIX_MATCH_BOGO") {

            html += compactInput("buy_qty","Buy Qty",rule.buy_qty,90,true);

            html += compactInput("get_qty","Free Qty",rule.get_qty,90,true);

        }



        if (type === "COMBO_FIXED_PRICE") {

            html += compactInput("promo_price","Combo Price",rule.promo_price,115,true);

        }



        if (type === "FREE_GIFT" || type === "INVOICE_FREE_PRODUCT") {

            html += compactInput("min_amount","Min Amount",rule.min_amount,115,true);

            html += compactSelect(

                "reward_product_ref",

                "Free Product",

                productOptions(rule.reward_product_ref),

                210,

                true,

                "js-reward-product"

            );

            html += compactInput("reward_qty","Free Qty",rule.reward_qty,90,true);

        }



        if (type === "CASHBACK_CREDIT") {

            html += compactInput("min_amount","Min Amount",rule.min_amount,115,true);

            html += compactInput("credit_amount","Credit ₹",rule.credit_amount,105,true);

        }



        if (type === "COUPON_FIXED") {

            html +=

                '<div style="min-width:120px;">' +

                    '<label class="form-label small mb-1 required">Coupon</label>' +

                    '<input class="form-control form-control-sm js-rule-input" ' +

                           'data-name="coupon_code" type="text" maxlength="60" required ' +

                           'value="' + esc(rule.coupon_code || "") + '">' +

                '</div>';



            html += compactInput("min_amount","Min Amount",rule.min_amount,115,false);

            html += compactInput("discount_value","Discount ₹",rule.discount_value,110,true);

        }



        if (type === "COUPON_PERCENT") {

            html +=

                '<div style="min-width:120px;">' +

                    '<label class="form-label small mb-1 required">Coupon</label>' +

                    '<input class="form-control form-control-sm js-rule-input" ' +

                           'data-name="coupon_code" type="text" maxlength="60" required ' +

                           'value="' + esc(rule.coupon_code || "") + '">' +

                '</div>';



            html += compactInput("min_amount","Min Amount",rule.min_amount,115,false);

            html += compactInput("discount_percent","Discount %",rule.discount_percent,105,true);

            html += compactInput("max_discount","Max Discount",rule.max_discount,115,false);

        }



        if (type === "PRICE_OVERRIDE") {

            html += compactInput("promo_price","Promo Price",rule.promo_price,115,true);

        }



        if (type === "DISCOUNT_WITH_CAP") {

            html += compactInput("discount_percent","Discount %",rule.discount_percent,105,true);

            html += compactInput("max_discount","Max Discount",rule.max_discount,115,true);

        }



        html += '</div>';



        container.innerHTML = html;



        if (

            type === "SLAB_PRICE" ||

            type === "MULTI_BUY_PRICE" ||

            type === "FREE_QTY_SLAB"

        ) {

            var slabWrap = document.createElement("div");

            slabWrap.className = "mt-2";

            container.appendChild(slabWrap);



            renderSlabs(

                rule,

                slabWrap

            );

        }



        Array.prototype.forEach.call(

            container.querySelectorAll(".js-rule-input"),

            function (input) {

                input.addEventListener(

                    "input",

                    function () {

                        rule[

                            this.getAttribute("data-name")

                        ] = this.value;

                    }

                );

            }

        );



        Array.prototype.forEach.call(

            container.querySelectorAll(".js-rule-select"),

            function (select) {

                if (window.GlobalSelect) {

                    GlobalSelect.init(

                        select,

                        {

                            placeholder:

                                select.options.length

                                    ? select.options[0].textContent

                                    : "Select"

                        }

                    );

                }



                select.addEventListener(

                    "change",

                    function () {

                        rule[

                            this.getAttribute("data-name")

                        ] = this.value;

                    }

                );

            }

        );



        if (window.lucide) {

            window.lucide.createIcons();

        }

    }



    function renderRuleCards() {

        var holder = el("ruleCards");

        var rows = [];

        var indexedSavedKeys = {};

        savedRows.forEach(function (item) {

            var key = "stored:" + item.row_key;

            indexedSavedKeys[key] = true;

            var draft = ruleState[key];

            if (draft) rows.push({kind:"draft", rule:draft});

            else rows.push({kind:"saved", item:item});

        });

        Object.keys(ruleState).forEach(function (key) {

            if (!indexedSavedKeys[key]) rows.push({kind:"draft", rule:ruleState[key]});

        });

        var filter = currentFilter.trim().toLowerCase();

        if (filter) {

            rows = rows.filter(function (entry) {

                if (entry.kind === "draft") {

                    var r = entry.rule;

                    var source = savedRows.find(function(item){return item.row_key === r.persistedKey;});

                    return [r.scope_text, r.scope_type, r.promotion_type, r.coupon_code,

                            source && source.applies_to, source && source.promotion_type_label, source && source.status_label]

                        .some(function (v) {return String(v||"").toLowerCase().includes(filter);});

                }

                var r = entry.item;

                return [r.applies_to,r.promotion_type_label,r.offer_summary,r.status_label,r.validity]

                    .some(function (v) {return String(v||"").toLowerCase().includes(filter);});

            });

        }

        holder.innerHTML = "";

        if (!rows.length) {

            holder.innerHTML = '<tr><td colspan="8" class="text-center text-secondary py-4">No scheme rules found. Click Add Rule to create one.</td></tr>';

            return;

        }



        function scopeTypeOptionHtml(selected) {

            var html = "";



            (options.scope_types || []).forEach(

                function (item) {

                    html +=

                        '<option value="' +

                        esc(item.value) +

                        '"' +

                        (

                            String(selected || "") === String(item.value)

                                ? ' selected'

                                : ''

                        ) +

                        '>' +

                        esc(item.label) +

                        '</option>';

                }

            );



            return html;

        }



        function scopeValueOptionHtml(rule) {

            if (rule.scope_type === "ALL_PRODUCTS") {

                return '<option value="">All Products</option>';

            }



            var html = '<option value="">Select</option>';

            var selectedFromOptions=scopeItems(rule.scope_type).find(function(item){

                return (Number(rule.scope_id)>0 && Number(item.id)===Number(rule.scope_id)) ||

                    String(item.ref)===String(rule.scope_ref);

            });

            if (selectedFromOptions) rule.scope_ref=selectedFromOptions.ref;



            scopeItems(rule.scope_type).forEach(

                function (item) {

                    html +=

                        '<option value="' +

                        esc(item.ref) +

                        '"' +

                        (

                            String(rule.scope_ref || "") === String(item.ref)

                                ? ' selected'

                                : ''

                        ) +

                        '>' +

                        esc(item.text) +

                        '</option>';

                }

            );



            return html;

        }



        rows.forEach(

            function (entry) {

                if (entry.kind === "saved") {

                    var item = entry.item;

                    var trSaved = document.createElement("tr");

                    trSaved.className = "promotion-rule-row";

                    trSaved.innerHTML =

                        '<td class="align-top"><span class="small fw-semibold">'+esc(item.scope_type_label || '—')+'</span></td>'+

                        '<td class="align-top"><span class="small text-secondary">'+esc(item.applies_to || 'All Products')+'</span></td>'+

                        '<td class="align-top">'+esc(item.promotion_type_label || '—')+'</td>'+

                        '<td class="align-top">'+esc(item.valid_from || '—')+'</td>'+

                        '<td class="align-top">'+esc(item.valid_to || '—')+'</td>'+

                        '<td class="align-top"><span class="badge '+(item.status_label==='Active'?'bg-success':item.status_label==='Upcoming'?'bg-info text-dark':item.status_label==='Expired'?'bg-warning text-dark':'bg-secondary')+'">'+esc(item.status_label || '—')+'</span></td>'+

                        '<td class="align-top small">'+esc(item.offer_summary || '—')+'<div class="text-secondary">'+esc(item.unit_rule || '—')+'</div></td>'+

                        '<td class="align-top"><div class="d-flex justify-content-center gap-1">'+

                            (hasAction(4)?'<button type="button" class="btn btn-outline-danger btn-sm js-inline-delete" title="Delete scheme"><i data-lucide="trash-2"></i></button>':'')+

                            '</div></td>';

                    holder.appendChild(trSaved);

                    var deleteButton = trSaved.querySelector('.js-inline-delete');

                    if (deleteButton) deleteButton.addEventListener('click',function(){deletePromotion(item.ref);});

                    return;

                }

                var rule = entry.rule;

                var tr =

                    document.createElement("tr");



                tr.className =

                    "promotion-rule-row";



                tr.setAttribute(

                    "data-key",

                    rule.key

                );



                tr.innerHTML =

                    '<td class="align-top">' +

                        (rule.lockScopes

                            ? '<span class="small text-secondary">'+esc(rule.scope_text || 'Multiple scopes (preserved)')+'</span>'

                            : '<select class="form-select form-select-sm js-scope-type" required>'+scopeTypeOptionHtml(rule.scope_type)+'</select>') +

                    '</td>' +



                    '<td class="align-top">' +

                        (rule.lockScopes

                            ? '<span class="small text-secondary">Existing scopes are retained</span>'

                            : '<select class="form-select form-select-sm js-scope-value" '+(rule.scope_type === "ALL_PRODUCTS"?'disabled ':'')+'required>'+scopeValueOptionHtml(rule)+'</select>') +

                    '</td>' +



                    '<td class="align-top">' +

                        '<select class="form-select form-select-sm js-offer-type" required>' +

                            typeOptions(rule.promotion_type) +

                        '</select>' +

                    '</td>' +



                    '<td class="align-top">' +

                        '<input class="form-control form-control-sm js-valid-from" type="date" required value="' +

                            esc(rule.valid_from) +

                        '">' +

                    '</td>' +



                    '<td class="align-top">' +

                        '<input class="form-control form-control-sm js-valid-to" type="date" required value="' +

                            esc(rule.valid_to) +

                        '">' +

                    '</td>' +



                    '<td class="align-top">' +

                        '<select class="form-select form-select-sm js-status" required>' +

                            statusOptions(rule.status) +

                        '</select>' +

                    '</td>' +



                    '<td class="align-top">' +

                        '<div class="js-offer-details"></div>' +

                    '</td>' +



                    '<td class="align-top text-center">' +

                        '<div class="d-flex justify-content-center gap-1">'+

                        (!rule.persistedRef && hasAction(2)?'<button type="button" class="btn btn-sm btn-outline-danger js-remove-rule" title="Remove Unsaved Rule"><i data-lucide="trash-2"></i></button>':'')+

                        (rule.persistedRef && hasAction(4)?'<button type="button" class="btn btn-sm btn-outline-danger js-delete-draft" title="Delete scheme"><i data-lucide="trash-2"></i></button>':'')+

                        '</div>' +

                    '</td>';



                holder.appendChild(tr);



                var scopeType =

                    tr.querySelector(".js-scope-type");



                var scopeValue =

                    tr.querySelector(".js-scope-value");



                var offerType =

                    tr.querySelector(".js-offer-type");



                var status =

                    tr.querySelector(".js-status");



                var scopeTypeGlobal = null;

                var scopeValueGlobal = null;



                if (window.GlobalSelect) {

                    if (!rule.lockScopes) {

                        scopeTypeGlobal = GlobalSelect.init(scopeType,{placeholder:"Select Scope Type"});

                        if (rule.scope_type !== "ALL_PRODUCTS") {

                            scopeValueGlobal = GlobalSelect.init(scopeValue,{placeholder:"Search and select"});

                        }

                    }

                    GlobalSelect.init(offerType,{placeholder:"Select Offer Type"});

                    GlobalSelect.init(status,{placeholder:"Select Status"});

                }



                if (scopeType) scopeType.addEventListener(

                    "change",

                    function () {

                        rule.scope_type =

                            this.value;



                        rule.scope_ref = "";

                        rule.scope_id = null;

                        rule.scope_text = "";

                        if (rule.persistedRef) {rule.dirty = true;updateSaveButton();}



                        /*

                         * Scope change only changes this row.

                         * It does not create another separate Scope section.

                         */

                        renderRuleCards();

                    }

                );



                if (scopeValue) scopeValue.addEventListener(

                    "change",

                    function () {

                        rule.scope_ref = this.value;



                        var found =

                            scopeItems(rule.scope_type)

                                .find(

                                    function (item) {

                                        return String(item.ref) === String(rule.scope_ref);

                                    }

                                );



                        rule.scope_text = found ? found.text : "";

                        rule.scope_id = found ? Number(found.id) : null;

                    }

                );



                offerType.addEventListener(

                    "change",

                    function () {

                        rule.promotion_type =

                            this.value;



                        rule.buy_unit_basis = "";

                        rule.reward_unit_basis = "";

                        rule.buy_qty = "";

                        rule.get_qty = "";

                        rule.min_amount = "";

                        rule.discount_value = "";

                        rule.discount_percent = "";

                        rule.max_discount = "";

                        rule.promo_price = "";

                        rule.reward_product_ref = "";

                        rule.reward_qty = "";

                        rule.credit_amount = "";

                        rule.coupon_code = "";

                        rule.slabs = [];



                        renderOfferDetails(

                            rule,

                            tr.querySelector(".js-offer-details")

                        );

                    }

                );



                tr.querySelector(".js-valid-from")

                    .addEventListener(

                        "change",

                        function () {

                            rule.valid_from =

                                this.value;

                        }

                    );



                tr.querySelector(".js-valid-to")

                    .addEventListener(

                        "change",

                        function () {

                            rule.valid_to =

                                this.value;

                        }

                    );



                status.addEventListener(

                    "change",

                    function () {

                        rule.status =

                            Number(this.value);

                    }

                );



                var removeUnsaved = tr.querySelector(".js-remove-rule");

                if (removeUnsaved) removeUnsaved.addEventListener("click",function () {

                    delete ruleState[rule.key];

                    renderRuleCards();

                    updateSaveButton();

                });



                var deleteDraftButton = tr.querySelector('.js-delete-draft');

                if (deleteDraftButton) deleteDraftButton.addEventListener('click',function(){deletePromotion(rule.persistedRef);});



                renderOfferDetails(

                    rule,

                    tr.querySelector(".js-offer-details")

                );

            }

        );



        if (window.lucide) {

            window.lucide.createIcons();

        }

    }



    function validateRules() {

        var rules =

            Object.keys(ruleState)

                .map(function (key) {

                    return ruleState[key];

                });



        if (!rules.length) {

            showToast(

                "Select at least one Product / Category / Brand / Sales Type.",

                {

                    type:"danger",

                    duration:4

                }

            );

            return false;

        }



        var usedScopes = {};



        for (var i=0;i<rules.length;i++) {

            var rule=rules[i];



            if (!rule.scope_type) {

                showToast(

                    "Scope Type is required.",

                    {

                        type:"danger",

                        duration:4

                    }

                );

                return false;

            }



            if (

                !rule.lockScopes &&

                rule.scope_type !== "ALL_PRODUCTS" &&

                !rule.scope_ref

            ) {

                showToast(

                    "Select Product / Category / Brand for every scheme Rule.",

                    {

                        type:"danger",

                        duration:4

                    }

                );

                return false;

            }



            var duplicateKey =

                rule.scope_type + "|" +

                (rule.scope_type === "ALL_PRODUCTS" ? "ALL" : (rule.scope_id || rule.scope_ref)) + "|" +

                rule.promotion_type + "|" + rule.valid_from + "|" + rule.valid_to;



            if (usedScopes[duplicateKey]) {

                showToast(

                    "An identical offer for this scope and date range is already being edited.",

                    {

                        type:"warning",

                        duration:4

                    }

                );

                return false;

            }



            usedScopes[duplicateKey] = true;



            if (!rule.promotion_type) {

                showToast(

                    rule.scope_text + ": Offer Type is required.",

                    {

                        type:"danger",

                        duration:4

                    }

                );

                return false;

            }



            if (!rule.valid_from || !rule.valid_to) {

                showToast(

                    rule.scope_text + ": From Date and To Date are required.",

                    {

                        type:"danger",

                        duration:4

                    }

                );

                return false;

            }



            if (rule.valid_from > rule.valid_to) {

                showToast(

                    rule.scope_text + ": To Date cannot be before From Date.",

                    {

                        type:"danger",

                        duration:4

                    }

                );

                return false;

            }

        }



        return true;

    }



    function rulePayload(rule) {

        return {

            scope_type: rule.scope_type,

            scope_ref: rule.scope_ref,



            promotion_type: rule.promotion_type,



            valid_from: rule.valid_from,

            valid_to: rule.valid_to,

            status: Number(rule.status),



            buy_unit_basis: rule.buy_unit_basis,

            reward_unit_basis: rule.reward_unit_basis,



            buy_qty: rule.buy_qty,

            get_qty: rule.get_qty,



            min_amount: rule.min_amount,



            discount_value: rule.discount_value,

            discount_percent: rule.discount_percent,

            max_discount: rule.max_discount,



            promo_price: rule.promo_price,



            reward_product_ref: rule.reward_product_ref,

            reward_qty: rule.reward_qty,



            credit_amount: rule.credit_amount,

            coupon_code: rule.coupon_code,



            slabs: rule.slabs || []

        };

    }



    function pendingRules() {

        return Object.keys(ruleState).map(function (key) {return ruleState[key];})

            .filter(function (rule) {return !rule.persistedRef || rule.dirty === true;});

    }



    function updateSaveButton() {

        var pending = pendingRules();

        saveButton.disabled = busy || !pending.length;

        saveButton.hidden = !hasAction(2) && !hasAction(3);

        el('discardButton').disabled = busy || !pending.length;

        el('addRuleButton').disabled = busy || !hasAction(2);

    }



    function payloadScopes(rule) {

        if (rule.lockScopes) return rule.persistedScopes;

        return [{scope_type:rule.scope_type, values:rule.scope_type==='ALL_PRODUCTS'?[]:[rule.scope_ref]}];

    }



    function restoreNoChanges() {

        ruleState = {};

        savedRows.forEach(function (item) {

            if (hasAction(3) && item.promotion) {

                ruleState['stored:' + item.row_key] = fromExisting(item.promotion, item.row_key);

            }

        });

        renderRuleCards();

        updateSaveButton();

    }



    async function reloadSaved() {

        var response = await App.api(API + '?inline_list=1');

        var rows = (response.data && response.data.rows) || [];

        var validSavedKeys = {};

        savedRows = rows;

        rows.forEach(function (item) {

            var key = 'stored:' + item.row_key;

            validSavedKeys[key] = true;

            if (hasAction(3) && item.promotion) {

                var old = ruleState[key];

                // Preserve unsaved values in other rows after deleting a record.

                if (!old || old.dirty !== true) ruleState[key] = fromExisting(item.promotion, item.row_key);

            }

        });

        Object.keys(ruleState).forEach(function (key) {

            if (key.indexOf('stored:') === 0 && !validSavedKeys[key]) delete ruleState[key];

        });

        renderRuleCards();

        updateSaveButton();

    }



    function fromExisting(promotion, rowKey) {

        var scopes = promotion.scopes || [];

        var total = scopes.reduce(function (count, group) {

            return count + (group.scope_type==='ALL_PRODUCTS' ? 1 : (group.values||[]).length);

        },0);

        var single = null;

        for (var i=0;i<scopes.length && !single;i++) {

            var group = scopes[i];

            if (group.scope_type === 'ALL_PRODUCTS') single = {scope_type:'ALL_PRODUCTS',scope_ref:'',scope_text:'All Products'};

            else if ((group.values||[]).length) single = {scope_type:group.scope_type,scope_ref:group.values[0].ref,scope_id:group.values[0].id,scope_text:group.values[0].name};

        }

        if (!single) single = {scope_type:'PRODUCT',scope_ref:'',scope_text:''};

        var rule = defaultRule(single.scope_type,single.scope_ref,single.scope_text);

        ['promotion_type','valid_from','valid_to','status','buy_unit_basis','reward_unit_basis',

         'buy_qty','get_qty','min_amount','discount_value','discount_percent','max_discount',

         'promo_price','reward_product_ref','reward_qty','credit_amount','coupon_code'].forEach(function(name) {

            if (Object.prototype.hasOwnProperty.call(promotion,name)) rule[name]=promotion[name];

        });

        rule.slabs=(promotion.slabs||[]).map(function (v) {return Object.assign({},v);});

        rule.persistedRef=promotion.ref;

        rule.scope_id=single.scope_id || null;

        rule.persistedKey = rowKey;

        rule.key='stored:'+rowKey;

        if (promotion.reward_product_id) {

            var match=(options.products||[]).find(function(v){return Number(v.id)===Number(promotion.reward_product_id);});

            if (match) rule.reward_product_ref=match.ref;

        }

        rule.lockScopes=total!==1;

        rule.persistedScopes=scopes.map(function(group){

            return {scope_type:group.scope_type,values:(group.values||[]).map(function(x){return x.ref;})};

        });

        if (rule.lockScopes) rule.scope_text = 'Multiple scopes (preserved)';

        return rule;

    }



    async function deletePromotion(ref) {

        if (busy || !hasAction(4)) return;

        if (!window.confirm('Delete this scheme Rule? It will be deactivated and hidden from the active list.')) return;

        busy=true;

        updateSaveButton();

        try {

            var response=await App.api(API,{method:'DELETE',body:{ref:ref}});

            var deleted = savedRows.find(function(item){return item.ref === ref;});

            if (deleted) delete ruleState['stored:'+deleted.row_key];

            await reloadSaved();

            if (typeof showToast==='function') showToast(response.message||'scheme deleted.',{type:'success'});

        } catch(e) {App.showError(e,'Unable to delete scheme Rule.');}

        finally {busy=false;updateSaveButton();}

    }



    async function saveChanges() {

        if (busy) return;

        var pending=pendingRules();

        if (!pending.length) return;

        if (!validateRules()) return;

        // Do not block saving a changed row because a different legacy, unchanged

        // promotion happens to contain old/invalid form values.

        if (window.Validation) {

            var excluded = [];

            form.querySelectorAll('tr[data-key]').forEach(function (tr) {

                var rule = ruleState[tr.getAttribute('data-key')];

                if (rule && rule.persistedRef && rule.dirty !== true) {

                    tr.querySelectorAll('input,select,textarea').forEach(function (input) {

                        if (!input.disabled) {input.disabled = true;excluded.push(input);}

                    });

                }

            });

            var formValid = false;

            try {formValid = Validation.validateForm(form);}

            finally {excluded.forEach(function (input) {input.disabled = false;});}

            if (!formValid) return;

        }

        if (pending.some(function(r){return !!r.persistedRef && !hasAction(3);})) {

            App.showError({message:'Update permission required.'}); return;

        }

        if (pending.some(function(r){return !r.persistedRef && !hasAction(2);})) {

            App.showError({message:'Create permission required.'}); return;

        }

        busy=true;updateSaveButton();

        var saved=0;

        try {

            // A saved promotion is updated under its own ref; never re-created.

            for (var i=0;i<pending.length;i++) {

                var r=pending[i];

                if (!r.persistedRef) continue;

                var data=rulePayload(r);

                data.ref=r.persistedRef;

                data.scopes=payloadScopes(r);

                await App.api(API,{method:'PUT',body:data});

                delete ruleState[r.key];

                saved++;

            }

            var fresh=pending.filter(function(r){return !r.persistedRef;});

            if (fresh.length) {

                await App.api(API,{method:'POST',body:{rules:fresh.map(rulePayload)}});

                fresh.forEach(function(r){delete ruleState[r.key];});

                saved += fresh.length;

            }

            await reloadSaved();

            if (typeof showToast==='function') showToast(saved+' scheme Rule(s) saved successfully.',{type:'success'});

        } catch(e) {

            App.showError(e,saved?('Saved '+saved+' rule(s), but remaining changes failed.'):'Unable to save scheme Rules.');

            try {await reloadSaved();}catch(ignore) {renderRuleCards();}

        } finally {busy=false;updateSaveButton();}

    }



    async function load() {

        try {

            var response=await App.api(API+'?options=1');

            allowedActions=(response.data.allowed_actions||[]).map(Number);

            options=response.data.options||options;

            await reloadSaved();

            if (window.lucide) window.lucide.createIcons();

        } catch(e) {

            saveButton.disabled=true;

            App.showError(e,'Unable to load scheme Rules.');

        }

    }



    el('addRuleButton').addEventListener('click',function(){

        if (busy || !hasAction(2)) return;

        currentFilter='';el('promotionSearch').value='';

        addBlankRule();updateSaveButton();

    });

    el('discardButton').addEventListener('click',restoreNoChanges);

    el('promotionSearch').addEventListener('input',function(){currentFilter=this.value;renderRuleCards();});

    function markChangedInRow(event) {

        var target = event.target;

        if (!target || !target.closest) return;

        var tr = target.closest('tr[data-key]');

        if (!tr) return;

        var rule = ruleState[tr.getAttribute('data-key')];

        if (!rule || !rule.persistedRef || !hasAction(3)) return;

        rule.dirty = true;

        updateSaveButton();

    }

    form.addEventListener('input',function(event){

        if (event.target.matches('.js-rule-input, .js-slab-input, .js-valid-from, .js-valid-to')) markChangedInRow(event);

    });

    form.addEventListener('change',function(event){

        if (event.target.matches('.js-rule-select, .js-scope-type, .js-scope-value, .js-offer-type, .js-valid-from, .js-valid-to, .js-status, .js-slab-input')) markChangedInRow(event);

    });

    form.addEventListener('click',function(event){

        if (event.target.closest('.js-add-slab, .js-remove-slab')) markChangedInRow(event);

    });

    form.addEventListener('submit',function(event){event.preventDefault();saveChanges();});

    load();



})(window, document);

</script>



</section>



<?php require __DIR__ . '/include/footer.php'; ?>

</main>

</div>



<script src="assets/js/appearance.js"></script>

</body>

</html>
