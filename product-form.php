<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Product Form';
$purchaseQuickAdd = isset($_GET['purchase_quick_add']) && $_GET['purchase_quick_add'] === '1';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <?php if ($purchaseQuickAdd): ?>
    <meta name="distributor-product-quick-add" content="1">
    <style>
      body.purchase-quick-product { margin:0; min-height:100vh; }
      body.purchase-quick-product .page-content { padding:12px; min-height:100vh; max-width:none; }
      body.purchase-quick-product #productForm { margin:0; }
      body.purchase-quick-product #productForm > .card { margin-bottom:0!important; }
      body.purchase-quick-product .quick-opening-stock { display:none!important; }
      body.purchase-quick-product .form-card .card-footer { position:sticky; bottom:0; z-index:3; background:var(--ui-surface); }
      @media(max-width:600px){body.purchase-quick-product .page-content{padding:8px;} }
    </style>
    <?php endif; ?>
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
<body<?php if ($purchaseQuickAdd): ?> class="purchase-quick-product"<?php endif; ?>>
<?php if (!$purchaseQuickAdd): ?>
<div class="app-shell">
<?php require __DIR__ . '/include/sidebar.php'; ?>
<main class="main-stage">
<?php require __DIR__ . '/include/topbar.php'; ?>
<?php endif; ?>
<section class="page-content">
<script src="assets/js/toaster.js"></script>
<script src="assets/js/app.js"></script>
<script src="assets/js/theme.js"></script>
<?php if (!$purchaseQuickAdd): ?><script src="assets/js/layout.js"></script><?php endif; ?>
<script src="assets/js/validation.js"></script>
<script src="assets/js/global-select.js"></script>
<script src="assets/js/file-upload.js"></script>
<form id="productForm" novalidate enctype="multipart/form-data">
    <input type="hidden" name="ref" id="productRef">
    <input type="hidden" name="sales_prices_json" id="salesPricesJson" value="[]">
    <input type="hidden" name="product_type" value="2">
    <input type="hidden" name="remove_product_image" id="removeProductImage" value="0">
    <div class="card form-card mb-4">
        <div class="card-header d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h1 class="h5 mb-0" id="pageHeading">Add Product</h1>
            </div>
            <?php if (!$purchaseQuickAdd): ?>
            <a class="btn btn-outline-secondary" href="product-list.php">
                <i data-lucide="list"></i> Product List
            </a>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <section class="pb-4 mb-4 border-bottom">
                <div class="mb-3">
                    <h2 class="h6 mb-0">Product Information</h2>
                </div>
                <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="productName">Product Name</label>
                            <input class="form-control" id="productName" name="product_name" type="text" maxlength="180" required
                                   autocomplete="off" placeholder="Enter product name"
                                   data-required-message="Product Name is required.">
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="brandId">Brand</label>
                            <select class="form-select" id="brandId" name="brand_id" required
                                    data-placeholder="Select Brand"
                                    data-required-message="Brand is required.">
                                <option value="">Select Brand</option>
                            </select>
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="variantId">Variant</label>
                            <select class="form-select" id="variantId" name="variant_id" required
                                    data-placeholder="Select Variant"
                                    data-required-message="Variant is required.">
                                <option value="">Select Variant</option>
                            </select>
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="categoryId">Category</label>
                            <select class="form-select" id="categoryId" name="category_id" required
                                    data-placeholder="Select Category"
                                    data-required-message="Category is required.">
                                <option value="">Select Category</option>
                            </select>
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="hsnId">HSN</label>
                            <select class="form-select" id="hsnId" name="hsn_id" data-placeholder="Select HSN">
                                <option value="">Select HSN</option>
                            </select>
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="barcode">Barcode</label>
                            <input class="form-control" id="barcode" name="barcode" type="text" maxlength="100"
                                   autocomplete="off" placeholder="Scan or enter barcode">
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="productStatus">Status</label>
                            <select class="form-select" id="productStatus" name="status" required>
                                <option value="1">Active</option>
                                <option value="0">Inactive</option>
                            </select>
                        </div>
                    </div>
                </div>
            </section>
            <section class="pb-4 mb-4 border-bottom">
                <div class="mb-3">
                    <h2 class="h6 mb-0">Unit Configuration</h2>
                </div>
                <div class="row row-cols-1 row-cols-md-3 g-3 align-items-end">
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="baseUnitId">Base Unit</label>
                            <select class="form-select" id="baseUnitId" name="base_unit_id" required
                                    data-placeholder="Select Base Unit"
                                    data-required-message="Base Unit is required.">
                                <option value="">Select Base Unit</option>
                            </select>
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="secondaryUnitId">Secondary / Sales Unit</label>
                            <select class="form-select" id="secondaryUnitId" name="secondary_unit_id"
                                    data-placeholder="Select Secondary Unit">
                                <option value="">Select Secondary Unit</option>
                            </select>
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="conversionQty">Conversion Quantity</label>
                            <input class="form-control" id="conversionQty" name="conversion_qty" type="text"
                                   inputmode="decimal" placeholder="Example: 144"
                                   data-validation="decimal" data-decimal-places="3"
                                   data-decimal-message="Enter a valid Conversion Quantity.">
                        </div>
                    </div>
                </div>
                <div class="small text-secondary mt-2" id="conversionDisplay">
                    Select Base Unit and Secondary Unit to configure conversion.
                </div>
            </section>
            <section class="pb-4 mb-4 border-bottom">
                <div class="mb-3">
                    <h2 class="h6 mb-0">Price Details</h2>
                </div>
                <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="mrp">MRP</label>
                            <input class="form-control" id="mrp" name="mrp" type="text" inputmode="decimal" required
                                   placeholder="0.00"
                                   data-validation="decimal" data-decimal-places="2"
                                   data-required-message="MRP is required."
                                   data-decimal-message="Enter a valid MRP.">
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="mrpUnitId">MRP Unit</label>
                            <select class="form-select" id="mrpUnitId" name="mrp_unit_id" required
                                    data-placeholder="Select MRP Unit"
                                    data-required-message="MRP Unit is required.">
                                <option value="">Select MRP Unit</option>
                            </select>
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="alternativeMrp">Alternative MRP</label>
                            <input class="form-control" id="alternativeMrp" type="text" readonly
                                   aria-readonly="true" tabindex="-1"
                                   placeholder="Calculated automatically">
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label required" for="purchaseTaxType">Purchase Tax Type</label>
                            <select class="form-select" id="purchaseTaxType" name="purchase_tax_type" required
                                    data-placeholder="Select Purchase Tax Type"
                                    data-required-message="Purchase Tax Type is required.">
                                <option value="">Select Purchase Tax Type</option>
                                <option value="1">Inclusive</option>
                                <option value="2">Exclusive</option>
                            </select>
                        </div>
                    </div>
                </div>
                    <div class="row g-3 mt-1">
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="field mb-0">
                                <label class="form-label required" for="sellingRateUnit">Purchase Cost / Selling Rate Unit</label>
                                <select class="form-select" id="sellingRateUnit" name="pricing_unit_id" required>
                                    <option value="0">Base Unit</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-12 col-md-6 col-xl-4">
                            <div class="field mb-0">
                                <label class="form-label" for="purchasePrice">Purchase / Opening Cost (per selected Rate Unit)</label>
                                <input class="form-control" id="purchasePrice" name="purchase_price" type="text"
                                       inputmode="decimal" placeholder="0.00" value="0.00"
                                       data-validation="decimal" data-decimal-places="2"
                                       data-decimal-message="Enter a valid non-negative Cost per selected Rate Unit.">
                                <div class="small text-secondary mt-1" id="pricingCostHint">Enter cost per selected Rate Unit.</div>
                            </div>
                        </div>
                    </div>
            </section>
            <section class="pb-4 mb-4 border-bottom">
                <div class="mb-3">
                    <h2 class="h6 mb-0">Sales Type Pricing</h2>
                </div>
                <div class="row row-cols-1 row-cols-md-2 g-3 mb-3">
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="salesTypePicker">Sales Type</label>
                            <select class="form-select" id="salesTypePicker"
                                    data-placeholder="Select or add Sales Type">
                                <option value="">Select or add Sales Type</option>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="table-responsive border rounded">
                    <table class="table align-middle mb-0" id="salesPricingTable" style="min-width:780px">
                        <thead>
                        <tr>
                            <th>Sales Type</th>
                            <th>Markup Type</th>
                            <th>Markup Value</th>
                            <th>Pricing</th>
                            <th id="sellingRateHeading">Selling Rate (₹ / selected Rate Unit)</th>
                            <th>Manage</th>
                        </tr>
                        </thead>
                        <tbody id="salesPricingBody">
                        <tr><td colspan="6" class="text-center text-secondary py-4">No Sales Type pricing added.</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
            <section class="pb-4 mb-4 border-bottom">
                <div class="mb-3">
                    <h2 class="h6 mb-0">Stock Settings</h2>
                </div>
                <div class="row row-cols-1 row-cols-xl-3 g-3 mb-3">
                    <div class="col<?php if ($purchaseQuickAdd): ?> quick-opening-stock<?php endif; ?>">
                        <div class="border rounded p-3 h-100">
                            <h3 class="h6 mb-3">Opening Stock</h3>
                            <div class="row row-cols-1 row-cols-sm-2 g-2">
                                <div class="col">
                                    <div class="field mb-0">
                                        <label class="form-label" for="openingStockBase">
                                            Base Unit <span class="text-secondary" id="openingBaseUnitLabel"></span>
                                        </label>
                                        <input class="form-control" id="openingStockBase" name="opening_stock_base_qty"
                                               type="text" inputmode="decimal" placeholder="0.000"
                                               data-validation="decimal" data-decimal-places="3">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="field mb-0">
                                        <label class="form-label" for="openingStockSecondary">
                                            Secondary Unit <span class="text-secondary" id="openingSecondaryUnitLabel"></span>
                                        </label>
                                        <input class="form-control" id="openingStockSecondary" name="opening_stock_secondary_qty"
                                               type="text" inputmode="decimal" placeholder="0.000"
                                               data-validation="decimal" data-decimal-places="3">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="border rounded p-3 h-100">
                            <h3 class="h6 mb-3">Minimum Stock</h3>
                            <div class="row row-cols-1 row-cols-sm-2 g-2">
                                <div class="col">
                                    <div class="field mb-0">
                                        <label class="form-label" for="minimumStockBase">
                                            Base Unit <span class="text-secondary" id="minimumBaseUnitLabel"></span>
                                        </label>
                                        <input class="form-control" id="minimumStockBase" name="minimum_stock_base_qty"
                                               type="text" inputmode="decimal" placeholder="0.000"
                                               data-validation="decimal" data-decimal-places="3">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="field mb-0">
                                        <label class="form-label" for="minimumStockSecondary">
                                            Secondary Unit <span class="text-secondary" id="minimumSecondaryUnitLabel"></span>
                                        </label>
                                        <input class="form-control" id="minimumStockSecondary" name="minimum_stock_secondary_qty"
                                               type="text" inputmode="decimal" placeholder="0.000"
                                               data-validation="decimal" data-decimal-places="3">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col">
                        <div class="border rounded p-3 h-100">
                            <h3 class="h6 mb-3">Reorder Level</h3>
                            <div class="row row-cols-1 row-cols-sm-2 g-2">
                                <div class="col">
                                    <div class="field mb-0">
                                        <label class="form-label" for="reorderStockBase">
                                            Base Unit <span class="text-secondary" id="reorderBaseUnitLabel"></span>
                                        </label>
                                        <input class="form-control" id="reorderStockBase" name="reorder_base_qty"
                                               type="text" inputmode="decimal" placeholder="0.000"
                                               data-validation="decimal" data-decimal-places="3">
                                    </div>
                                </div>
                                <div class="col">
                                    <div class="field mb-0">
                                        <label class="form-label" for="reorderStockSecondary">
                                            Secondary Unit <span class="text-secondary" id="reorderSecondaryUnitLabel"></span>
                                        </label>
                                        <input class="form-control" id="reorderStockSecondary" name="reorder_secondary_qty"
                                               type="text" inputmode="decimal" placeholder="0.000"
                                               data-validation="decimal" data-decimal-places="3">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row row-cols-1 row-cols-md-2 g-3">
                    <div class="col">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="trackBatch" name="track_batch" value="1">
                            <label class="form-check-label" for="trackBatch">Track Batch</label>
                        </div>
                    </div>
                    <div class="col">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" role="switch"
                                   id="trackExpiry" name="track_expiry" value="1">
                            <label class="form-check-label" for="trackExpiry">Track Expiry</label>
                        </div>
                        <div class="small text-secondary mt-1">Requires batch tracking.</div>
                    </div>
                </div>
                <div class="row mt-3<?php if ($purchaseQuickAdd): ?> quick-opening-stock<?php endif; ?>"><div class="col-12 col-md-4">
                  <label class="form-label" for="openingBatchExpiry">Opening Batch Expiry (when tracking expiry)</label>
                  <input class="form-control" type="date" id="openingBatchExpiry" name="opening_batch_expiry">
                  <div class="small text-secondary">Required for new expiry-tracked opening stock.</div>
                </div></div>
            </section>
            <section class="pb-4 mb-4 border-bottom">
                <div class="mb-3">
                    <h2 class="h6 mb-0">Other Details</h2>
                </div>
                <div class="row row-cols-1 row-cols-lg-2 g-3">
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="productImage">Product Image</label>
                            <input id="productImage" name="product_image" type="file"
                                   accept="image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp">
                        </div>
                    </div>
                    <div class="col">
                        <div class="field mb-0">
                            <label class="form-label" for="description">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="5"
                                      maxlength="1000" placeholder="Optional product description"></textarea>
                        </div>
                    </div>
                </div>
            </section>
            <section>
                <div class="mb-3">
                    <h2 class="h6 mb-0">Product Details</h2>
                </div>
                <div class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3">
                    <div class="col">
                        <div class="small text-secondary mb-1">Product Code</div>
                        <div class="fw-bold text-break" id="summaryCode">Auto generated</div>
                    </div>
                    <div class="col">
                        <div class="small text-secondary mb-1">Product</div>
                        <div class="fw-bold text-break" id="summaryProduct">—</div>
                    </div>
                    <div class="col">
                        <div class="small text-secondary mb-1">Brand / Variant</div>
                        <div class="fw-bold text-break" id="summaryBrandVariant">—</div>
                    </div>
                    <div class="col">
                        <div class="small text-secondary mb-1">HSN / GST</div>
                        <div class="fw-bold text-break" id="summaryTax">—</div>
                    </div>
                    <div class="col">
                        <div class="small text-secondary mb-1">Unit Conversion</div>
                        <div class="fw-bold text-break" id="summaryConversion">—</div>
                    </div>
                    <div class="col">
                        <div class="small text-secondary mb-1">MRP</div>
                        <div class="fw-bold fs-5 text-break" id="summaryMrp">—</div>
                        <div class="small text-secondary mt-1" id="summaryMrpEquivalent"></div>
                    </div>
                    <div class="col">
                        <div class="small text-secondary mb-1">Alternative MRP</div>
                        <div class="fw-bold fs-5 text-break" id="summaryAlternativeMrp">—</div>
                    </div>
                </div>
            </section>
        </div>
        <div class="card-footer d-flex flex-wrap justify-content-end gap-2">
            <?php if ($purchaseQuickAdd): ?>
            <button class="btn btn-outline-secondary" id="quickProductCancel" type="button">Cancel</button>
            <?php else: ?>
            <a class="btn btn-outline-secondary" href="product-list.php">Cancel</a>
            <?php endif; ?>
            <button class="btn btn-primary" id="saveButton" type="submit"<?php if ($purchaseQuickAdd): ?> disabled<?php endif; ?>>
                <i data-lucide="save"></i> Save Product
            </button>
        </div>
    </div>
</form>
<!-- Sales Type Quick Add: saves default markup in Sales Type Master first. -->
<div class="modal fade" id="quickSalesTypeModal" tabindex="-1" aria-labelledby="quickSalesTypeTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <form id="quickSalesTypeForm" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title fs-6" id="quickSalesTypeTitle">Quick Add Sales Type</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="field mb-3">
                        <label class="form-label required" for="quickSalesTypeName">Sales Type Name</label>
                        <input class="form-control" id="quickSalesTypeName" name="seller_type_name" maxlength="120"
                               type="text" required data-required-message="Sales Type Name is required.">
                    </div>
                    <div class="field mb-3">
                        <label class="form-label required" for="quickSalesMarkupType">Markup Type</label>
                        <select class="form-select" id="quickSalesMarkupType" name="markup_type" required
                                data-placeholder="Select Markup Type">
                            <option value="1">Percentage (%)</option>
                            <option value="2">Fixed Amount</option>
                        </select>
                    </div>
                    <div class="field mb-3">
                        <label class="form-label required" for="quickSalesMarkupValue">Markup Value</label>
                        <input class="form-control" id="quickSalesMarkupValue" name="markup_value" type="text"
                               inputmode="decimal" value="0.00" required
                               data-validation="decimal" data-decimal-places="2"
                               data-required-message="Markup Value is required."
                               data-decimal-message="Enter a valid Markup Value (up to 2 decimals).">
                    </div>
                    <div class="field mb-0">
                        <label class="form-label required" for="quickSalesProfitGst">Profit GST (% of Margin)</label>
                        <input class="form-control" id="quickSalesProfitGst" name="profit_gst_percent" type="text"
                               inputmode="decimal" value="0.00" required data-validation="decimal" data-decimal-places="2"
                               data-required-message="Profit GST percentage is required."
                               data-decimal-message="Enter a value from 0 to 100.">
                        <div class="form-text">Separate from product HSN GST.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="saveQuickSalesTypeButton">Save Sales Type</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Unit direct-add modal: opened only from GlobalSelect + Add. -->
<div class="modal fade" id="quickUnitModal" tabindex="-1" aria-labelledby="quickUnitModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-sm modal-dialog-centered">
        <div class="modal-content">
            <form id="quickUnitForm" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title fs-6" id="quickUnitModalTitle">Add Unit</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="field mb-3">
                        <label class="form-label required" for="quickUnitName">Unit Name</label>
                        <input class="form-control" id="quickUnitName" name="unit_name" type="text"
                               maxlength="100" required autocomplete="off"
                               data-required-message="Unit Name is required.">
                    </div>
                    <div class="field mb-0">
                        <label class="form-label required" for="quickUnitSymbol">Unit Symbol</label>
                        <input class="form-control" id="quickUnitSymbol" name="unit_symbol" type="text"
                               maxlength="30" required autocomplete="off"
                               placeholder="Example: B, BOX, PKT"
                               data-required-message="Unit Symbol is required.">
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="saveQuickUnitButton">Save Unit</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php if ($purchaseQuickAdd): ?>
<div class="modal fade" id="quickHsnModal" tabindex="-1" aria-labelledby="quickHsnTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-sm"><div class="modal-content">
  <form id="quickHsnForm" novalidate>
   <div class="modal-header"><h2 class="modal-title fs-6" id="quickHsnTitle">Add HSN</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
   <div class="modal-body">
    <label class="form-label" for="quickHsnCode">HSN Code</label><input class="form-control mb-3" id="quickHsnCode" name="hsn_code" maxlength="8" inputmode="numeric" required>
    <label class="form-label" for="quickHsnDescription">Description</label><input class="form-control mb-3" id="quickHsnDescription" name="description" maxlength="255">
    <label class="form-label" for="quickHsnGst">GST (%)</label><input class="form-control" id="quickHsnGst" name="gst_rate" type="number" min="0" max="100" step="0.01" required>
    <div id="quickHsnError" class="text-danger small mt-2" role="alert"></div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button><button type="submit" id="quickHsnSave" class="btn btn-primary">Save HSN</button></div>
  </form>
 </div></div>
</div>
<?php endif; ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(function (window, document) {
    "use strict";
    var API = "api/products.php";
    var form = document.getElementById("productForm");
    var saveButton = document.getElementById("saveButton");
    var purchaseQuickAdd = <?php echo $purchaseQuickAdd ? 'true' : 'false'; ?>;
    var reference = purchaseQuickAdd ? "" : (new URLSearchParams(window.location.search).get("ref") || "");
    var quickParentOrigin = purchaseQuickAdd ? new URL(document.baseURI).origin : "";
    var quickReady = false, quickSaving = false, quickBranchId = 0;
    function quickNotify(type, extra) {
        if (purchaseQuickAdd && window.parent !== window) window.parent.postMessage(Object.assign({channel:"distributor:quick-product",type:type},extra || {}),quickParentOrigin);
    }
    if (purchaseQuickAdd) {
        // All API permissions still run in the normal authenticated Product Master API.
        window.addEventListener("message",function(event){
            if(event.source!==window.parent || event.origin!==quickParentOrigin || !event.data || event.data.channel!=="distributor:quick-product")return;
            if(event.data.type==="prefill" && hasAction(2) && Number(event.data.branch_id)===quickBranchId && quickBranchId>0 && !quickSaving){
                quickReady=true;saveButton.disabled=false;
                form.product_name.value=String(event.data.name||"").trim().slice(0,180);
                updateAllCalculations();
                form.product_name.focus();
            }
        });
        document.getElementById("quickProductCancel").addEventListener("click",function(){if(!quickSaving)quickNotify("cancel");});
    }
    var optionState = {
        brands: [], variants: [], categories: [], hsn_codes: [], units: [], sales_types: []
    };
    var maps = {brand:{},variant:{},category:{},hsn:{},unit:{}};
    var salesRows = [];
    var allowedActions = [];
    var brandSelect = GlobalSelect.init("#brandId", {
        placeholder:"Select Brand",
        allowCreate:function(){ return hasAction(2); },
        createLabel:"+ Add"
    });
    var variantSelect = GlobalSelect.init("#variantId", {
        placeholder:"Select Variant",
        allowCreate:function(){ return hasAction(2); },
        createLabel:"+ Add"
    });
    var categorySelect = GlobalSelect.init("#categoryId", {
        placeholder:"Select Category",
        allowCreate:function(){ return hasAction(2); },
        createLabel:"+ Add"
    });
    var hsnSelect = GlobalSelect.init("#hsnId", {placeholder:"Select HSN", allowCreate:function(){return purchaseQuickAdd && hasAction(2);},createLabel:"+ Add HSN"});
    var baseUnitSelect = GlobalSelect.init("#baseUnitId", {
        placeholder:"Select Base Unit",
        allowCreate:function(){ return hasAction(2); },
        createLabel:"+ Add"
    });
    var secondaryUnitSelect = GlobalSelect.init("#secondaryUnitId", {
        placeholder:"Select Secondary Unit",
        allowCreate:function(){ return hasAction(2); },
        createLabel:"+ Add"
    });
    var statusSelect = GlobalSelect.init("#productStatus", {
        placeholder:"Select Status"
    });
    var mrpUnitSelect = GlobalSelect.init("#mrpUnitId", {
        placeholder:"Select MRP Unit"
    });
    var purchaseTaxTypeSelect = GlobalSelect.init("#purchaseTaxType", {
        placeholder:"Select Purchase Tax Type"
    });
    var salesTypeSelect = GlobalSelect.init("#salesTypePicker", {
        placeholder:"Select or add Sales Type",
        allowCreate:function(){ return hasAction(2); },
        createLabel:"+ Add"
    });
    var markupTypeInstances = [];
    var quickUnitModal = new bootstrap.Modal(document.getElementById("quickUnitModal"));
    var quickSalesTypeModal = new bootstrap.Modal(document.getElementById("quickSalesTypeModal"));
    var quickSalesMarkupSelect = GlobalSelect.init("#quickSalesMarkupType", {placeholder:"Select Markup Type"});
    var quickUnitTarget = "";
    var productImageUploader = FileUpload.init("#productImage", {
        multiple:false,
        minFiles:0,
        maxFiles:1,
        minSizeMB:0,
        maxSizeMB:5,
        maxImageSizeMB:5,
        allowedTypes:["jpg","jpeg","png","webp"],
        prompt:"Drag and drop Product Image here",
        chooseText:"or click to choose",
        clearText:"Clear",
        removeInput:"#removeProductImage"
    });
    function apiData(response) {
        return response && response.data && typeof response.data === "object" ? response.data : (response || {});
    }
    function hasAction(id) {
        return allowedActions.map(Number).indexOf(Number(id)) !== -1;
    }
    function n(value) {
        var v = Number(value || 0);
        return Number.isFinite(v) ? v : 0;
    }
    function f2(value) { return n(value).toFixed(2); }
    function money(value) {
        return "₹" + n(value).toLocaleString("en-IN", {minimumFractionDigits:2, maximumFractionDigits:2});
    }
    function esc(value) {
        if (window.App && typeof App.escapeHtml === "function") return App.escapeHtml(String(value == null ? "" : value));
        return String(value == null ? "" : value)
            .replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#039;");
    }
    function unitLabel(row) {
        if (!row) return "";
        return row.unit_symbol ? row.unit_symbol : (row.unit_name || "");
    }
    function unitOptionText(row) {
        if (!row) return "";
        return row.unit_symbol ? row.unit_symbol + " - " + row.unit_name : row.unit_name;
    }
    function buildMap(rows, key) {
        var out = {};
        (rows || []).forEach(function (row) { out[String(row[key])] = row; });
        return out;
    }
    function upsertRow(rows, row) {
        var found = false;
        var result = (rows || []).map(function (item) {
            if (Number(item.id) === Number(row.id)) {
                found = true;
                return row;
            }
            return item;
        });
        if (!found) result.push(row);
        return result;
    }
    function sortByText(rows, key) {
        return (rows || []).slice().sort(function (a, b) {
            return String(a[key] || "").localeCompare(String(b[key] || ""), undefined, {sensitivity:"base"});
        });
    }
    async function createDirectMaster(config, query) {
        query = String(query || "").trim();
        if (!query || !hasAction(2)) return;
        var body = new FormData();
        body.set(config.field, query);
        try {
            var response = await App.api(config.endpoint, {method:"POST", body:body});
            var created = apiData(response)[config.responseKey];
            if (!created || !Number(created.id)) throw new Error(config.label + " was created but the API did not return its ID.");
            optionState[config.stateKey] = sortByText(
                upsertRow(optionState[config.stateKey], created),
                config.textKey
            );
            maps[config.mapKey] = buildMap(optionState[config.stateKey], "id");
            setGlobalOptions(config.instance, optionState[config.stateKey], created.id, "id", config.textBuilder);
            updateAllCalculations();
            showToast(response.message || (config.label + " created successfully."), {type:"success", duration:2});
        } catch (error) {
            App.showError(error, "Unable to add " + config.label + ".");
            config.instance.focus();
        }
    }
    function refreshUnitMasterSelects(baseSelected, secondarySelected) {
        maps.unit = buildMap(optionState.units, "id");
        setGlobalOptions(baseUnitSelect, optionState.units, baseSelected || "", "id", unitOptionText);
        setGlobalOptions(secondaryUnitSelect, optionState.units, secondarySelected || "", "id", unitOptionText);
        refreshUnitDependentSelects();
    }
    function setGlobalOptions(instance, rows, selected, valueKey, textBuilder) {
        var selectedValue =
            (selected === undefined || selected === null)
                ? ""
                : String(selected);
        instance.setOptions(
            (rows || []).map(function (row) {
                return {
                    value: row[valueKey],
                    text: textBuilder(row)
                };
            }),
            selectedValue
        );
    }
    function productUnits() {
        var result = [];
        var baseId = String(form.base_unit_id.value || "");
        var secondaryId = String(form.secondary_unit_id.value || "");
        if (baseId && maps.unit[baseId]) {
            result.push(maps.unit[baseId]);
        }
        if (
            secondaryId &&
            secondaryId !== baseId &&
            maps.unit[secondaryId]
        ) {
            result.push(maps.unit[secondaryId]);
        }
        return result;
    }
    function updateStockUnitFields() {
        var base = maps.unit[String(form.base_unit_id.value || "")];
        var secondary = maps.unit[String(form.secondary_unit_id.value || "")];
        var baseText = base ? "(" + unitLabel(base) + ")" : "";
        var secondaryText = secondary ? "(" + unitLabel(secondary) + ")" : "";
        ["opening", "minimum", "reorder"].forEach(function (prefix) {
            var baseLabel = document.getElementById(prefix + "BaseUnitLabel");
            var secondaryLabel = document.getElementById(prefix + "SecondaryUnitLabel");
            if (baseLabel) baseLabel.textContent = baseText;
            if (secondaryLabel) secondaryLabel.textContent = secondaryText;
        });
        [
            document.getElementById("openingStockSecondary"),
            document.getElementById("minimumStockSecondary"),
            document.getElementById("reorderStockSecondary")
        ].forEach(function (input) {
            if (!input) return;
            input.disabled = !secondary;
            if (!secondary) input.value = "";
        });
    }
    function refreshUnitDependentSelects(preserve) {
        preserve = preserve || {};
        var units = productUnits();
        var selectedMrp =
            preserve.mrp_unit_id ||
            form.mrp_unit_id.value ||
            (units.length === 1 ? String(units[0].id) : "");
        setGlobalOptions(
            mrpUnitSelect,
            units,
            selectedMrp,
            "id",
            unitOptionText
        );
        updateStockUnitFields();
        updateAllCalculations();
    }
    function conversionValue() {
        var baseId = Number(form.base_unit_id.value || 0);
        var secondaryId = Number(form.secondary_unit_id.value || 0);
        var qty = n(form.conversion_qty.value);
        if (!baseId || !secondaryId || baseId === secondaryId || qty <= 0) return 0;
        return qty;
    }
    function normalizedSmallPrice(amount, unitId) {
        amount = n(amount);
        unitId = Number(unitId || 0);
        var baseId = Number(form.base_unit_id.value || 0);
        var secondaryId = Number(form.secondary_unit_id.value || 0);
        var conversion = conversionValue();
        if (!secondaryId || !conversion) return unitId === baseId ? amount : 0;
        if (unitId === secondaryId) return amount;
        if (unitId === baseId) return amount / conversion;
        return 0;
    }
    function equivalentPrice(amount, sourceUnitId, targetUnitId) {
        amount = n(amount);
        sourceUnitId = Number(sourceUnitId || 0);
        targetUnitId = Number(targetUnitId || 0);
        if (!amount || !sourceUnitId || !targetUnitId) return 0;
        if (sourceUnitId === targetUnitId) return amount;
        var baseId = Number(form.base_unit_id.value || 0);
        var secondaryId = Number(form.secondary_unit_id.value || 0);
        var conversion = conversionValue();
        if (!secondaryId || !conversion) return 0;
        if (sourceUnitId === secondaryId && targetUnitId === baseId) return amount * conversion;
        if (sourceUnitId === baseId && targetUnitId === secondaryId) return amount / conversion;
        return 0;
    }
    function selectedText(select) {
        if (!select || !select.value) return "";
        var opt = select.options[select.selectedIndex];
        return opt ? opt.textContent.trim() : "";
    }
    function updateConversionDisplay() {
        var base = maps.unit[String(form.base_unit_id.value || "")];
        var secondary = maps.unit[String(form.secondary_unit_id.value || "")];
        var conversion = conversionValue();
        var text = "Select Base Unit and Secondary Unit to configure conversion.";
        if (base && secondary && conversion > 0) {
            text = "1 " + unitLabel(base) + " = " + conversion.toLocaleString("en-IN", {maximumFractionDigits:3}) + " " + unitLabel(secondary);
        } else if (base && !secondary) {
            text = unitLabel(base) + " is the only configured unit for this product.";
        }
        document.getElementById("conversionDisplay").textContent = text;
        document.getElementById("summaryConversion").textContent = base ? (secondary && conversion > 0 ? text : unitLabel(base)) : "—";
    }
    // Keep calculation inputs in the selected price unit. Do not use MRP as cost.
    function pricingNumber(value) {
        var raw = String(value == null ? '' : value).trim();
        if (raw === '') return 0;
        if (!/^(?:\d+(?:\.\d*)?|\.\d+)$/.test(raw)) return NaN;
        var num = Number(raw);
        return Number.isFinite(num) && num >= 0 ? Math.round((num + Number.EPSILON) * 100) / 100 : NaN;
    }
    function pricingCost() {
        var cost = pricingNumber(document.getElementById('purchasePrice').value);
        if (!Number.isFinite(cost)) return NaN;
        var hsn = maps.hsn[String(form.hsn_id.value || "")];
        var gst = Number(hsn && hsn.gst_rate) || 0;
        if (Number(form.purchase_tax_type.value) === 1) cost /= 1 + gst/100;
        // Same selected-unit cost basis and rounding as Purchase Entry.
        return Math.round((cost + Number.EPSILON) * 100) / 100;
    }
    function pricingProfitGst(row) {
        var master = (optionState.sales_types || []).find(function (type) {
            return Number(type.id) === Number(row.sales_type_id);
        });
        // Inactive types may have a saved product price but are not in active options.
        var raw = master ? master.profit_gst_percent : row.profit_gst_percent;
        if (raw === undefined || raw === null || String(raw).trim() === '') return NaN;
        var pct = pricingNumber(raw);
        return pct <= 100 ? pct : NaN;
    }
    function costBasedRate(row) {
        var cost = pricingCost();
        var markup = pricingNumber(row.markup_value);
        var pct = pricingProfitGst(row);
        if (!Number.isFinite(cost) || !Number.isFinite(markup) || !Number.isFinite(pct)) return NaN;
        if (cost === 0) return 0;
        var margin = Number(row.markup_type) === 2 ? markup : cost * markup / 100;
        return Math.round((cost + margin + margin * pct / 100 + Number.EPSILON) * 100) / 100;
    }
    function updatePricingHint(tr, row) {
        var hint = tr.querySelector('.js-rate-detail');
        if (!hint) return;
        var cost = pricingCost();
        var rate = pricingNumber(row.selling_price);
        var pct = pricingProfitGst(row);
        var warning = '';
        if (row.price_mode === 'auto' && !Number.isFinite(pct)) warning = 'Profit GST unavailable. Reload Sales Type settings.';
        else if (!Number.isFinite(cost)) warning = 'Enter a valid purchase cost.';
        else if (row.price_mode === 'auto' && !Number.isFinite(costBasedRate(row))) warning = 'Enter a valid markup.';
        else if (cost <= 0) warning = 'Enter purchase cost to calculate markup and margin.';
        else if (!Number.isFinite(rate) || rate <= 0) warning = 'Enter a positive selling rate.';
        hint.classList.toggle('text-danger', !!warning);
        hint.classList.toggle('text-secondary', !warning);
        hint.textContent = warning || ('Profit ' + money(rate-cost) + ' · Actual markup ' + ((rate-cost)/cost*100).toFixed(2) + '% · Margin ' + ((rate-cost)/rate*100).toFixed(2) + '%');
    }
    function refreshAutoSalesRates() {
        salesRows.forEach(function (row) {
            if (row.price_mode === 'auto') {
                var calculated = costBasedRate(row);
                row.selling_price = Number.isFinite(calculated) ? calculated : 0;
            }
        });
        document.querySelectorAll('#salesPricingBody tr[data-index]').forEach(function (tr) {
            var row = salesRows[Number(tr.dataset.index)];
            var input = tr.querySelector('.js-selling-price');
            if (!row || !input) return;
            if (row.price_mode === 'auto') input.value = Number.isFinite(costBasedRate(row)) ? f2(row.selling_price) : '';
            updatePricingHint(tr, row);
        });
        syncSalesJson();
    }
    function syncSalesJson() {
        document.getElementById("salesPricesJson").value = JSON.stringify(
            salesRows.map(function (row) {
                return {
                    sales_type_id: Number(row.sales_type_id),
                    markup_type: Number(row.markup_type),
                    markup_value: n(row.markup_value),
                    price_mode: row.price_mode === 'manual' ? 'manual' : 'auto',
                    selling_price: n(row.selling_price)
                };
            })
        );
    }
    function destroyMarkupTypeInstances() {
        markupTypeInstances.forEach(function (instance) {
            try {
                if (instance && typeof instance.close === "function") {
                    instance.close(false);
                }
                if (instance && instance.panel && instance.panel.parentNode) {
                    instance.panel.parentNode.removeChild(instance.panel);
                }
            } catch (ignore) {}
        });
        markupTypeInstances = [];
    }
    function initMarkupTypeGlobalSelects() {
        destroyMarkupTypeInstances();
        Array.prototype.forEach.call(
            document.querySelectorAll("#salesPricingBody .js-markup-type"),
            function (select) {
                var instance = GlobalSelect.init(select, {
                    placeholder:"Select Markup Type"
                });
                markupTypeInstances.push(instance);
            }
        );
    }
    function refreshSalesTypePicker(selectedValue) {
        setGlobalOptions(
            salesTypeSelect,
            optionState.sales_types || [],
            selectedValue || "",
            "id",
            function (row) {
                return row.sales_type_name || row.seller_type_name || "Sales Type";
            }
        );
    }
    function addSalesTypeRow(type) {
        if (!type || !Number(type.id)) return false;
        var exists = salesRows.some(function (row) {
            return Number(row.sales_type_id) === Number(type.id);
        });
        if (exists) {
            showToast("Sales Type already added.", {type:"warning", duration:2});
            salesTypeSelect.setNativeValue("", false);
            salesTypeSelect.refresh();
            return false;
        }
        salesRows.push({
            sales_type_id:Number(type.id),
            sales_type_name:
                type.sales_type_name ||
                type.seller_type_name ||
                "Sales Type",
            markup_type:[1,2].includes(Number(type.markup_type))?Number(type.markup_type):1,
            markup_value:type.markup_value !== undefined && type.markup_value !== null?type.markup_value:0,
            price_mode:'auto', selling_price:0, profit_gst_percent:type.profit_gst_percent
        });
        renderSalesPricing();
        refreshAutoSalesRates();
        salesTypeSelect.setNativeValue("", false);
        salesTypeSelect.refresh();
        return true;
    }
    function renderSalesPricing() {
        var body = document.getElementById("salesPricingBody");
        destroyMarkupTypeInstances();
        if (!salesRows.length) {
            body.innerHTML =
                '<tr><td colspan="6" class="text-center text-secondary py-4">No Sales Type pricing added.</td></tr>';
            syncSalesJson();
            return;
        }
        body.innerHTML = salesRows.map(function (row, index) {
            return '<tr data-index="' + index + '">' +
                '<td><strong>' + esc(row.sales_type_name) + '</strong></td>' +
                '<td>' +
                    '<select class="form-select js-markup-type" id="markupType' + index + '">' +
                        '<option value="1"' + (Number(row.markup_type) === 1 ? ' selected' : '') + '>Percentage (%)</option>' +
                        '<option value="2"' + (Number(row.markup_type) === 2 ? ' selected' : '') + '>Fixed Amount</option>' +
                    '</select>' +
                '</td>' +
                '<td><input class="form-control js-markup-value" type="text" inputmode="decimal" value="' +
                    esc(row.markup_value == null ? "0" : row.markup_value) +
                    '" placeholder="0.00"></td>' +
                '<td><select class="form-select js-price-mode" aria-label="Selling Rate mode">' +
                    '<option value="auto"' + (row.price_mode !== 'manual' ? ' selected' : '') + '>Auto</option>' +
                    '<option value="manual"' + (row.price_mode === 'manual' ? ' selected' : '') + '>Manual</option>' +
                    '</select></td>' +
                '<td><input class="form-control js-selling-price" type="text" inputmode="decimal" value="' +
                    esc(f2(row.selling_price)) + '"' + (row.price_mode === 'manual' ? '' : ' readonly') +
                    ' placeholder="0.00" aria-label="Selling Rate per selected Rate Unit">' +
                    '<div class="small mt-1 js-rate-detail text-secondary"></div></td>' +
                '<td><button type="button" class="btn btn-sm btn-outline-danger js-remove-sales-type" data-index="' +
                    index + '"><i data-lucide="trash-2"></i></button></td>' +
                '</tr>';
        }).join("");
        initMarkupTypeGlobalSelects();
        refreshAutoSalesRates();
        if (window.lucide) {
            window.lucide.createIcons();
        }
    }
    function updateSummary() {
        document.getElementById("summaryProduct").textContent = form.product_name.value.trim() || "—";
        var brand = maps.brand[String(form.brand_id.value || "")];
        var variant = maps.variant[String(form.variant_id.value || "")];
        var brandVariant = [];
        if (brand) brandVariant.push(brand.brand_name);
        if (variant) brandVariant.push(variant.variant_name);
        document.getElementById("summaryBrandVariant").textContent =
            brandVariant.length ? brandVariant.join(" / ") : "—";
        var hsn = maps.hsn[String(form.hsn_id.value || "")];
        document.getElementById("summaryTax").textContent =
            hsn ? ((hsn.hsn_code || "") + " / GST " + f2(hsn.gst_rate) + "%") : "—";
        var mrp = n(form.mrp.value);
        var mrpUnit = maps.unit[String(form.mrp_unit_id.value || "")];
        var base = maps.unit[String(form.base_unit_id.value || "")];
        var secondary = maps.unit[String(form.secondary_unit_id.value || "")];
        document.getElementById("summaryMrp").textContent =
            mrp && mrpUnit ? money(mrp) + " / " + unitLabel(mrpUnit) : "—";
        var alternativeText = "";
        if (mrp && mrpUnit && base && secondary && conversionValue() > 0) {
            var alternativeUnit =
                Number(mrpUnit.id) === Number(base.id)
                    ? secondary
                    : base;
            var alternativeValue = equivalentPrice(
                mrp,
                mrpUnit.id,
                alternativeUnit.id
            );
            if (alternativeValue > 0) {
                alternativeText =
                    money(alternativeValue) + " / " + unitLabel(alternativeUnit);
            }
        }
        document.getElementById("alternativeMrp").value = alternativeText;
        document.getElementById("summaryAlternativeMrp").textContent =
            alternativeText || "—";
        document.getElementById("summaryMrpEquivalent").textContent =
            alternativeText ? "Equivalent " + alternativeText : "";
    }
    // Explicit price-unit basis makes imported PCS rates compatible with BOX sales.
    // Keep the existing unit selection unless it has become invalid.
    function updateSellingRateUnitOptions() {
        var select = document.getElementById('sellingRateUnit');
        var previous = String(select.value || '0');
        var secondaryId = Number(form.secondary_unit_id.value || 0);
        var base = maps.unit[String(form.base_unit_id.value || '')];
        var secondary = maps.unit[String(secondaryId)];
        select.innerHTML = '';
        var baseOpt = document.createElement('option');
        baseOpt.value = '0';
        baseOpt.textContent = 'Base Unit' + (base ? ' (' + unitLabel(base) + ')' : '');
        select.appendChild(baseOpt);
        if (secondaryId > 0 && secondary && conversionValue() > 0) {
            var secondaryOpt = document.createElement('option');
            secondaryOpt.value = String(secondaryId);
            secondaryOpt.textContent = 'Secondary Unit (' + unitLabel(secondary) + ')';
            select.appendChild(secondaryOpt);
        }
        select.value = [...select.options].some(function (o) {return o.value === previous;}) ? previous : '0';
    }
    function updatePricingUnitLabels() {
        var id = Number(document.getElementById('sellingRateUnit').value || 0) || Number(form.base_unit_id.value || 0);
        var label = unitLabel(maps.unit[String(id)]) || 'selected Rate Unit';
        document.getElementById('sellingRateHeading').textContent = 'Selling Rate (Excl. GST ₹ / ' + label + ')';
        document.getElementById('pricingCostHint').textContent = 'Enter cost per ' + label + ' using Purchase Tax Type. Effective ex-GST cost: ' + (Number.isFinite(pricingCost()) ? money(pricingCost()) : '—') + '. Selling rates and fixed markup use this unit, excluding GST.';
    }
    function updateAllCalculations() {
        updateSellingRateUnitOptions();
        updateConversionDisplay();
        updateStockUnitFields();
        updateSummary();
        updatePricingUnitLabels();
        refreshAutoSalesRates();
    }
    function populateOptions(options, product) {
        optionState = Object.assign(optionState, options || {});
        maps.brand = buildMap(optionState.brands, "id");
        maps.variant = buildMap(optionState.variants, "id");
        maps.category = buildMap(optionState.categories, "id");
        maps.hsn = buildMap(optionState.hsn_codes, "id");
        maps.unit = buildMap(optionState.units, "id");
        setGlobalOptions(brandSelect, optionState.brands, product.brand_id || "", "id", function (r) { return r.brand_name; });
        setGlobalOptions(variantSelect, optionState.variants, product.variant_id || "", "id", function (r) { return r.variant_name; });
        setGlobalOptions(categorySelect, optionState.categories, product.category_id || "", "id", function (r) { return r.category_name; });
        setGlobalOptions(hsnSelect, optionState.hsn_codes, product.hsn_id || "", "id", function (r) {
            return r.hsn_code + (r.description ? " - " + r.description : "") + " - GST " + f2(r.gst_rate) + "%";
        });
        setGlobalOptions(baseUnitSelect, optionState.units, product.base_unit_id || "", "id", unitOptionText);
        setGlobalOptions(secondaryUnitSelect, optionState.units, product.secondary_unit_id || "", "id", unitOptionText);
        statusSelect.setNativeValue(
            String(Number(product.status) === 0 ? 0 : 1),
            false
        );
        statusSelect.refresh();
        refreshSalesTypePicker("");
    }
    function makeSalesRows(existing) {
        var saved = {};
        (existing || []).forEach(function (row) {
            saved[String(row.sales_type_id)] = row;
        });
        salesRows = (optionState.sales_types || []).map(function (type) {
            var old = saved[String(type.id)] || {};
            return {
                sales_type_id:Number(type.id),
                sales_type_name:
                    type.sales_type_name ||
                    type.seller_type_name ||
                    "Sales Type",
                // Saved product overrides win; otherwise prefill the Sales Type Master defaults.
                markup_type:[1,2].includes(Number(old.markup_type))
                    ? Number(old.markup_type)
                    : ([1,2].includes(Number(type.markup_type)) ? Number(type.markup_type) : 1),
                markup_value:old.markup_value !== undefined && old.markup_value !== null
                    ? old.markup_value
                    : (type.markup_value !== undefined && type.markup_value !== null ? type.markup_value : 0),
                selling_price:n(old.selling_price), price_mode:'auto', profit_gst_percent:type.profit_gst_percent !== undefined ? type.profit_gst_percent : old.profit_gst_percent
            };
        });
        // Preserve any previously saved row whose master is now inactive.
        (existing || []).forEach(function (row) {
            var found = salesRows.some(function (item) {
                return Number(item.sales_type_id) === Number(row.sales_type_id);
            });
            if (!found) {
                salesRows.push({
                    sales_type_id:Number(row.sales_type_id),
                    sales_type_name:
                        row.sales_type_name ||
                        row.seller_type_name ||
                        "Sales Type",
                    markup_type:Number(row.markup_type || 1),
                    markup_value:
                        row.markup_value !== undefined
                            ? row.markup_value
                            : 0,
                    selling_price:n(row.selling_price), price_mode:'auto', profit_gst_percent:row.profit_gst_percent
                });
            }
        });
        // An established price different from the calculated rate is treated
        // as Manual, preserving it on unrelated product edits.
        salesRows.forEach(function (row) {
            var oldPrice = n(row.selling_price);
            var computed = costBasedRate(row);
            row.price_mode = oldPrice > 0 && (!Number.isFinite(computed) || Math.abs(oldPrice - computed) > .009)
                ? 'manual' : 'auto';
            if (row.price_mode === 'auto') row.selling_price = Number.isFinite(computed) ? computed : 0;
        });
        renderSalesPricing();
    }
    function stockSmallValue(product, smallKey, qtyKey, unitKey) {
        var direct = Number(product[smallKey]);
        if (Number.isFinite(direct)) {
            return direct;
        }
        var qty = n(product[qtyKey]);
        var unitId = Number(product[unitKey] || 0);
        var baseId = Number(form.base_unit_id.value || 0);
        var secondaryId = Number(form.secondary_unit_id.value || 0);
        var conversion = conversionValue();
        if (
            secondaryId &&
            conversion > 0 &&
            unitId === baseId
        ) {
            return qty * conversion;
        }
        return qty;
    }
    function splitSmallStock(totalSmall) {
        totalSmall = n(totalSmall);
        var secondaryId = Number(form.secondary_unit_id.value || 0);
        var conversion = conversionValue();
        if (!secondaryId || conversion <= 0) {
            return {base:totalSmall, secondary:0};
        }
        var baseQty = Math.floor((totalSmall + 0.0000001) / conversion);
        var secondaryQty = totalSmall - (baseQty * conversion);
        if (Math.abs(secondaryQty) < 0.0005) {
            secondaryQty = 0;
        }
        return {
            base:baseQty,
            secondary:Number(secondaryQty.toFixed(3))
        };
    }
    function fillStockPair(baseId, secondaryId, totalSmall) {
        var pair = splitSmallStock(totalSmall);
        document.getElementById(baseId).value =
            pair.base ? String(pair.base) : "";
        document.getElementById(secondaryId).value =
            pair.secondary ? String(pair.secondary) : "";
    }
    function fillProduct(product) {
        product = product || {};
        form.ref.value = product.ref || reference || "";
        form.product_name.value = product.product_name || "";
        form.barcode.value = product.barcode || "";
        statusSelect.setNativeValue(
            String(Number(product.status) === 0 ? 0 : 1),
            false
        );
        statusSelect.refresh();
        form.conversion_qty.value =
            product.conversion_qty == null
                ? ""
                : product.conversion_qty;
        form.mrp.value =
            product.mrp == null
                ? ""
                : product.mrp;
        // The Products API requires purchase_tax_type. Keep it visible and
        // prefill the saved value on Edit; new products must choose explicitly.
        purchaseTaxTypeSelect.setNativeValue(
            [1, 2].includes(Number(product.purchase_tax_type))
                ? String(Number(product.purchase_tax_type)) : '', 
            false
        );
        purchaseTaxTypeSelect.refresh();
        form.track_batch.checked = Number(product.track_batch || 0) === 1;
        form.track_expiry.checked = Number(product.track_expiry || 0) === 1;
        form.description.value = product.description || "";
        productImageUploader.setCurrentFile(
            product.product_image
                ? {url:String(product.product_image), name:"Product Image"}
                : null
        );
        document.getElementById("summaryCode").textContent = product.product_code || "Auto generated";
        refreshUnitDependentSelects({
            mrp_unit_id: product.mrp_unit_id || ""
        });
        fillStockPair(
            "openingStockBase",
            "openingStockSecondary",
            stockSmallValue(
                product,
                "opening_stock_small_qty",
                "opening_stock_qty",
                "opening_stock_unit_id"
            )
        );
        fillStockPair(
            "minimumStockBase",
            "minimumStockSecondary",
            stockSmallValue(
                product,
                "minimum_stock_small_qty",
                "minimum_stock_qty",
                "minimum_stock_unit_id"
            )
        );
        fillStockPair(
            "reorderStockBase",
            "reorderStockSecondary",
            stockSmallValue(
                product,
                "reorder_small_qty",
                "reorder_level",
                "reorder_unit_id"
            )
        );
        form.purchase_price.value = f2(product.purchase_price);
        updateSellingRateUnitOptions();
        var selectedRateUnit = Number(product.pricing_unit_id || 0);
        var allowedSecondary = Number(form.secondary_unit_id.value || 0);
        document.getElementById('sellingRateUnit').value = (selectedRateUnit > 0 && selectedRateUnit === allowedSecondary)
            ? String(selectedRateUnit) : '0';
        makeSalesRows(product.sales_prices || []);
        updateAllCalculations();
    }
    function validateExtras() {
        var errors = {};
        var baseId = Number(form.base_unit_id.value || 0);
        var secondaryId = Number(form.secondary_unit_id.value || 0);
        var conversion = conversionValue();
        var mrp = n(form.mrp.value);
        if (![1, 2].includes(Number(form.purchase_tax_type.value))) {
            errors.purchase_tax_type = "Select Inclusive or Exclusive Purchase Tax Type.";
        }
        if (secondaryId) {
            if (secondaryId === baseId) {
                errors.secondary_unit_id = "Secondary Unit must be different from Base Unit.";
            }
            if (conversion <= 0) {
                errors.conversion_qty = "Conversion Quantity must be greater than zero.";
            }
        }
        if (mrp <= 0) {
            errors.mrp = "MRP must be greater than zero.";
        }
        if (!secondaryId) {
            [
                ["openingStockSecondary", "opening_stock_secondary_qty"],
                ["minimumStockSecondary", "minimum_stock_secondary_qty"],
                ["reorderStockSecondary", "reorder_secondary_qty"]
            ].forEach(function (item) {
                var input = document.getElementById(item[0]);
                if (input && n(input.value) > 0) {
                    errors[item[1]] =
                        "Configure a Secondary Unit before entering Secondary stock.";
                }
            });
        }
        if (Object.keys(errors).length) {
            Validation.applyErrors(form, errors);
            return false;
        }
        if (!Number.isFinite(pricingCost())) {
            Validation.applyErrors(form, {purchase_price:'Enter a valid non-negative Purchase / Opening Cost.'});
            return false;
        }
        var rateUnit = Number(document.getElementById("sellingRateUnit").value || 0) || baseId;
        var mrpBase = equivalentPrice(mrp, Number(form.mrp_unit_id.value), rateUnit);
        for (var i = 0; i < salesRows.length; i++) {
            var row = salesRows[i];
            if (![1, 2].includes(Number(row.markup_type))) {
                showToast(
                    "Select a valid Markup Type for " + row.sales_type_name + ".",
                    {type:"danger", duration:3}
                );
                return false;
            }
            if (
                !Number.isFinite(Number(row.markup_value)) ||
                Number(row.markup_value) < 0
            ) {
                showToast(
                    "Enter a valid Markup Value for " + row.sales_type_name + ".",
                    {type:"danger", duration:3}
                );
                return false;
            }
            var rate = row.price_mode === 'auto' ? costBasedRate(row) : Number(row.selling_price);
            if (row.price_mode === 'auto' && !Number.isFinite(pricingProfitGst(row))) {
                showToast('Profit GST is unavailable for ' + row.sales_type_name + '. Reload Sales Type settings.', {type:'danger',duration:4});
                return false;
            }
            if (!Number.isFinite(rate) || rate < 0 || (row.price_mode === 'manual' && rate <= 0) || (pricingCost() > 0 && rate <= 0)) {
                showToast('Enter a valid Selling Rate for ' + row.sales_type_name + '.', {type:'danger',duration:3});
                return false;
            }
            // A legacy saved price above the current MRP is allowed to remain
            // unchanged on Edit; the server checks only changed/new rates.
            if (mrpBase > 0 && rate > mrpBase + .009 && !reference) {
                showToast('Selling Rate exceeds MRP for ' + row.sales_type_name + '.', {type:'danger',duration:3});
                return false;
            }
        }
        return true;
    }
    function updateExpiryState() {
        if (!form.track_batch.checked) {
            form.track_expiry.checked = false;
            form.track_expiry.disabled = true;
        } else {
            form.track_expiry.disabled = false;
        }
    }
    async function load() {
        try {
            var url = reference ? API + "?ref=" + encodeURIComponent(reference) : API + "?options=1";
            var response = await App.api(url);
            var data = apiData(response);
            allowedActions = (data.allowed_actions || []).map(Number);
            var product = data.product || {};
            populateOptions(data.options || {}, product);
            if (!reference) document.getElementById("summaryCode").textContent = data.next_product_code || "Auto generated";
            fillProduct(product);
            if (reference) {
                document.getElementById("pageHeading").textContent = "Edit Product";
                saveButton.innerHTML = '<i data-lucide="save"></i> Update Product';
            }
            saveButton.disabled = !hasAction(reference ? 3 : 2);
            updateExpiryState();
            if (purchaseQuickAdd) {
                // This product must be active and have no opening stock; the purchase posts stock later.
                statusSelect.setNativeValue("1",false); statusSelect.refresh();
                form.status.disabled=true; statusSelect.input.disabled=true;
                document.getElementById("openingStockBase").value="0";
                document.getElementById("openingStockSecondary").value="0";
                document.getElementById("openingBatchExpiry").value="";
                document.getElementById("pageHeading").textContent="New Product";
                quickBranchId=Number(data.branch_id||0);saveButton.disabled=true;
                var canCreate=hasAction(2)&&quickBranchId>0;
                quickNotify(canCreate?"ready":"error",canCreate?{branch_id:quickBranchId}:{message:"Product Create permission or active branch is missing. Install the latest Product API."});
            }
            if (window.lucide) window.lucide.createIcons();
        } catch (error) {
            saveButton.disabled = true;
            quickNotify("error",{message:error.message||"Unable to load Product form."});
            App.showError(error, "Unable to load Product form.");
        }
    }
    ["productName","mrp","conversionQty"].forEach(function (id) {
        document.getElementById(id).addEventListener("input", updateAllCalculations);
    });
    ["brandId","variantId","hsnId","mrpUnitId","productStatus","purchaseTaxType"].forEach(function (id) {
        document.getElementById(id).addEventListener("change", updateAllCalculations);
    });
    document.getElementById("baseUnitId").addEventListener("change", function () { refreshUnitDependentSelects(); });
    document.getElementById("secondaryUnitId").addEventListener("change", function () { refreshUnitDependentSelects(); });
    form.track_batch.addEventListener("change", updateExpiryState);
    // Delegate to the form so the shared validation input sanitizer runs first.
    ['input','change','focusout'].forEach(function (name) {
        form.addEventListener(name, function(event) {
            if (event.target.id === 'purchasePrice') refreshAutoSalesRates();
        });
    });
    document.getElementById('sellingRateUnit').addEventListener('change', function(){
        // Preserve the entered numeric amounts, which are explicitly per selected unit.
        updatePricingUnitLabels();
        refreshAutoSalesRates();
    });
    document.getElementById("salesPricingBody").addEventListener("change", function (event) {
        var rowEl = event.target.closest("tr[data-index]");
        if (!rowEl) return;
        var row = salesRows[Number(rowEl.dataset.index)];
        if (!row) return;
        if (event.target.classList.contains("js-markup-type")) {
            row.markup_type = Number(event.target.value || 1);
            refreshAutoSalesRates();
        }
        if (event.target.classList.contains("js-price-mode")) {
            row.price_mode = event.target.value === 'manual' ? 'manual' : 'auto';
            if (row.price_mode === 'auto') {
                var calculated = costBasedRate(row);
                row.selling_price = Number.isFinite(calculated) ? calculated : 0;
            }
            renderSalesPricing();
        }
    });
    document.getElementById("salesPricingBody").addEventListener("input", function (event) {
        var rowEl = event.target.closest("tr[data-index]");
        if (!rowEl) return;
        var row = salesRows[Number(rowEl.dataset.index)];
        if (!row) return;
        if (event.target.classList.contains("js-markup-value")) {
            row.markup_value = event.target.value;
            refreshAutoSalesRates();
        }
        if (event.target.classList.contains("js-selling-price") && row.price_mode === 'manual') {
            row.selling_price = event.target.value;
            updatePricingHint(rowEl, row);
            syncSalesJson();
        }
    });
    document.getElementById("salesPricingBody").addEventListener("click", function (event) {
        var button = event.target.closest(".js-remove-sales-type");
        if (!button) return;
        var index = Number(button.getAttribute("data-index"));
        if (!Number.isInteger(index) || !salesRows[index]) return;
        salesRows.splice(index, 1);
        renderSalesPricing();
    });
    document.getElementById("salesTypePicker").addEventListener("change", function () {
        var id = Number(this.value || 0);
        if (!id) return;
        var index = salesRows.findIndex(function (row) {
            return Number(row.sales_type_id) === id;
        });
        if (index >= 0) {
            var row = document.querySelector(
                '#salesPricingBody tr[data-index="' + index + '"]'
            );
            if (row && typeof row.scrollIntoView === "function") {
                row.scrollIntoView({
                    behavior:"smooth",
                    block:"nearest"
                });
            }
        }
        salesTypeSelect.setNativeValue("", false);
        salesTypeSelect.refresh();
    });
    document.getElementById("brandId").addEventListener("global-select:create", function (event) {
        createDirectMaster({
            label:"Brand",
            endpoint:"api/brands.php",
            field:"brand_name",
            responseKey:"brand",
            stateKey:"brands",
            mapKey:"brand",
            textKey:"brand_name",
            instance:brandSelect,
            textBuilder:function (row) { return row.brand_name; }
        }, event.detail.query);
    });
    document.getElementById("variantId").addEventListener("global-select:create", function (event) {
        createDirectMaster({
            label:"Variant",
            endpoint:"api/variants.php",
            field:"variant_name",
            responseKey:"variant",
            stateKey:"variants",
            mapKey:"variant",
            textKey:"variant_name",
            instance:variantSelect,
            textBuilder:function (row) { return row.variant_name; }
        }, event.detail.query);
    });
    document.getElementById("categoryId").addEventListener("global-select:create", function (event) {
        createDirectMaster({
            label:"Category",
            endpoint:"api/category.php?from_product=1",
            field:"category_name",
            responseKey:"category",
            stateKey:"categories",
            mapKey:"category",
            textKey:"category_name",
            instance:categorySelect,
            textBuilder:function (row) { return row.category_name; }
        }, event.detail.query);
    });
    document.getElementById("salesTypePicker").addEventListener("global-select:create", function (event) {
        var query = String(event.detail.query || "").trim();
        if (!query || !hasAction(2)) return;

        var quickForm = document.getElementById("quickSalesTypeForm");
        quickForm.reset();
        Validation.clearForm(quickForm);
        document.getElementById("quickSalesTypeName").value = query;
        quickSalesMarkupSelect.setNativeValue("1", false);
        quickSalesMarkupSelect.refresh();
        document.getElementById("quickSalesMarkupValue").value = "0.00";
        document.getElementById("quickSalesProfitGst").value = "0.00";
        quickSalesTypeModal.show();
        document.getElementById("quickSalesMarkupValue").focus();
    });

    document.getElementById("quickSalesTypeForm").addEventListener("submit", async function (event) {
        event.preventDefault();
        var quickForm = event.currentTarget;
        Validation.clearForm(quickForm);
        if (!Validation.validateForm(quickForm)) return;
        var amount = quickForm.markup_value.value.trim();
        if (!/^\d{1,13}(?:\.\d{1,2})?$/.test(amount)) {
            Validation.applyErrors(quickForm, {markup_value:"Enter a non-negative Markup Value with up to 2 decimals."});
            return;
        }

        var profitPct = quickForm.profit_gst_percent.value.trim();
        if (!/^\d{1,3}(?:\.\d{1,2})?$/.test(profitPct) || Number(profitPct) > 100) {
            Validation.applyErrors(quickForm, {profit_gst_percent:"Enter Profit GST between 0 and 100%."});
            return;
        }
        var submit = document.getElementById("saveQuickSalesTypeButton");
        submit.disabled = true;
        try {
            var response = await App.api("api/sales-types.php", {
                method:"POST",
                body:{
                    seller_type_name:quickForm.seller_type_name.value.trim(),
                    markup_type:Number(quickForm.markup_type.value),
                    markup_value:amount,
                    profit_gst_percent:profitPct,
                    status:1,
                    sort_order:0
                }
            });
            var created = apiData(response).record || {};
            if (!Number(created.id)) throw new Error("Sales Type saved, but its ID was not returned.");

            // Read the same master options used when the Product Form first loads.
            var refreshed = await App.api(API + "?options=1");
            var refreshedData = apiData(refreshed);
            optionState.sales_types = (refreshedData.options || {}).sales_types || [];
            if (!optionState.sales_types.some(function(type){return Number(type.id)===Number(created.id);})) {
                optionState.sales_types.push({
                    id:created.id,
                    sales_type_name:created.seller_type_name,
                    markup_type:created.markup_type,
                    markup_value:created.markup_value,
                    profit_gst_percent:created.profit_gst_percent,
                    status:created.status,
                    sort_order:created.sort_order
                });
            }
            refreshSalesTypePicker("");
            makeSalesRows(salesRows);
            quickSalesTypeModal.hide();
            showToast("Sales Type and default markup added.", {type:"success", duration:2});
        } catch (error) {
            App.showError(error, "Unable to add Sales Type.");
        } finally {
            submit.disabled = false;
        }
    });

    function openQuickUnitCreate(target, query) {
        if (!hasAction(2)) return;
        quickUnitTarget = target;
        var unitForm = document.getElementById("quickUnitForm");
        unitForm.reset();
        Validation.clearForm(unitForm);
        document.getElementById("quickUnitName").value = String(query || "").trim();
        document.getElementById("quickUnitModalTitle").textContent =
            target === "base" ? "Add Base Unit" : "Add Secondary Unit";
        quickUnitModal.show();
        window.setTimeout(function () {
            document.getElementById("quickUnitSymbol").focus();
        }, 150);
    }
    document.getElementById("baseUnitId").addEventListener("global-select:create", function (event) {
        openQuickUnitCreate("base", event.detail.query);
    });
    document.getElementById("secondaryUnitId").addEventListener("global-select:create", function (event) {
        openQuickUnitCreate("secondary", event.detail.query);
    });
    document.getElementById("quickUnitForm").addEventListener("submit", async function (event) {
        event.preventDefault();
        var unitForm = event.currentTarget;
        Validation.clearForm(unitForm);
        if (!Validation.validateForm(unitForm)) return;
        var button = document.getElementById("saveQuickUnitButton");
        button.disabled = true;
        try {
            var response = await App.api("api/unit.php?from_product=1", {
                method:"POST",
                body:new FormData(unitForm)
            });
            var created = apiData(response).unit;
            if (!created || !Number(created.id)) throw new Error("Unit was created but the API did not return its ID.");
            optionState.units = sortByText(upsertRow(optionState.units, created), "unit_name");
            var baseSelected = form.base_unit_id.value || "";
            var secondarySelected = form.secondary_unit_id.value || "";
            if (quickUnitTarget === "base") baseSelected = String(created.id);
            if (quickUnitTarget === "secondary") secondarySelected = String(created.id);
            refreshUnitMasterSelects(baseSelected, secondarySelected);
            quickUnitModal.hide();
            quickUnitTarget = "";
            showToast(response.message || "Unit created successfully.", {type:"success",duration:2});
        } catch (error) {
            Validation.applyErrors(unitForm, error.errors || {});
            App.showError(error, "Unable to add Unit.");
        } finally {
            button.disabled = false;
        }
    });
    if (purchaseQuickAdd) {
        var hsnModalEl=document.getElementById("quickHsnModal"), hsnModal=new bootstrap.Modal(hsnModalEl);
        var hsnForm=document.getElementById("quickHsnForm"), hsnSave=document.getElementById("quickHsnSave"), hsnError=document.getElementById("quickHsnError");
        document.getElementById("hsnId").addEventListener("global-select:create",function(event){
            if(!hasAction(2))return;
            hsnForm.reset();hsnError.textContent="";
            var query=String(event.detail.query||"").trim();
            if(/^\d{2,8}$/.test(query))document.getElementById("quickHsnCode").value=query;
            else document.getElementById("quickHsnDescription").value=query.slice(0,255);
            hsnModal.show();
        });
        hsnForm.addEventListener("submit",async function(event){
            event.preventDefault(); if(hsnSave.disabled)return;hsnError.textContent="";
            var code=document.getElementById("quickHsnCode").value.trim(), gst=document.getElementById("quickHsnGst").value;
            if(!/^\d{2,8}$/.test(code)||gst===""||!Number.isFinite(Number(gst))||Number(gst)<0||Number(gst)>100){hsnError.textContent="Enter a valid 2–8 digit HSN code and GST percentage.";return;}
            hsnSave.disabled=true;
            try{
                var body=new FormData(hsnForm);body.set("status","1");
                var res=await App.api("api/hsn.php?from_product=1",{method:"POST",body:body});
                var created=apiData(res).hsn;
                if(!created||!Number(created.id))throw new Error("HSN was saved but its ID was not returned. Reopen the product form to refresh HSN options.");
                optionState.hsn_codes=sortByText(upsertRow(optionState.hsn_codes,created),"hsn_code");
                maps.hsn=buildMap(optionState.hsn_codes,"id");
                setGlobalOptions(hsnSelect,optionState.hsn_codes,created.id,"id",function(r){return r.hsn_code+(r.description?" - "+r.description:"")+" - GST "+f2(r.gst_rate)+"%";});
                updateAllCalculations();hsnModal.hide();
            }catch(error){hsnError.textContent=error.message||"Unable to save HSN.";}
            finally{hsnSave.disabled=false;}
        });
    }
    form.addEventListener("submit", async function (event) {
        event.preventDefault();
        if (purchaseQuickAdd && (!quickReady || quickSaving || saveButton.disabled)) return;
        Validation.clearForm(form);
        if (purchaseQuickAdd && !form.hsn_id.value) {
            Validation.applyErrors(form,{hsn_id:"Select a valid branch HSN for Purchase Entry."});
            return;
        }
        if (!Validation.validateForm(form)) return;
        refreshAutoSalesRates();
        if (!validateExtras()) return;
        saveButton.disabled = true;
        if(purchaseQuickAdd){quickSaving=true;quickNotify("busy",{busy:true});}
        try {
            var body = new FormData(form);
            if(purchaseQuickAdd){
                body.set("opening_stock_base_qty","0");body.set("opening_stock_secondary_qty","0");
                body.set("opening_batch_expiry","");body.set("status","1");body.delete("ref");
                body.set("purchase_quick_add","1");body.set("expected_branch_id",String(quickBranchId));
            }
            if (!form.track_batch.checked) body.set("track_batch", "0");
            if (!form.track_expiry.checked) body.set("track_expiry", "0");
            if (reference) body.set("_method", "PUT");
            var response = await App.api(API, {method:"POST", body:body});
            showToast(response.message || "Product saved successfully.", {type:"success",duration:2});
            if (purchaseQuickAdd) {
                var saved=apiData(response);
                quickNotify("saved",{product_code:String(saved.product_code||""),ref:String(saved.ref||"")});
            } else {
                setTimeout(function () { window.location.href = "product-list.php"; }, 600);
            }
        } catch (error) {
            Validation.applyErrors(form, error.errors || {});
            App.showError(error, "Unable to save Product.");
            saveButton.disabled = false;
            if(purchaseQuickAdd){quickSaving=false;quickNotify("busy",{busy:false});}
        }
    });
    if(purchaseQuickAdd && !App.getToken()) {quickNotify("error",{message:"Your login has expired. Please log in again."});}
    else load();
})(window, document);
</script>
</section>
<?php if (!$purchaseQuickAdd): ?>
<?php require __DIR__ . '/include/footer.php'; ?>
</main>
</div>
<?php endif; ?>
<script src="assets/js/appearance.js"></script>
<script>if(window.lucide){window.lucide.createIcons();}</script>
</body>
</html>
