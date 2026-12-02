<div class="modal fade" id="salesTypeModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" data-modal-title>Sales Type</h5>
                    <p class="mb-0" data-modal-subtitle>Manage sales type.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form data-master-form novalidate>
                <input type="hidden" name="id">
                <div class="modal-body">
                    <div class="row row-cols-1 row-cols-md-2 g-3">
                        <div class="col">
                            <div class="field">
                                <label>Sales Type Code</label>
                                <input class="form-control" name="sales_type_code" type="text" readonly>
                            </div>
                        </div>
                        <div class="col">
                            <div class="field">
                                <label class="required">Sales Type Name</label>
                                <input class="form-control" name="seller_type_name" type="text" maxlength="120" required>
                            </div>
                        </div>
                        <div class="col">
                            <div class="field">
                                <label class="required" for="salesMasterMarkupType">Markup Type</label>
                                <select class="form-select" name="markup_type" id="salesMasterMarkupType" required
                                        data-placeholder="Select Markup Type"
                                        data-required-message="Markup Type is required.">
                                    <option value="1">Percentage (%)</option>
                                    <option value="2">Fixed Amount</option>
                                </select>
                            </div>
                        </div>
                        <div class="col">
                            <div class="field">
                                <label class="required" for="salesMasterMarkupValue">Markup Value</label>
                                <input class="form-control" name="markup_value" id="salesMasterMarkupValue"
                                       type="text" inputmode="decimal" value="0.00" required
                                       data-validation="decimal" data-decimal-places="2"
                                       data-required-message="Markup Value is required."
                                       data-decimal-message="Enter a valid Markup Value (up to 2 decimals).">
                            </div>
                        </div>
                        <div class="col"><div class="field"><label>Sort Order</label><input class="form-control" name="sort_order" type="number" min="0" step="1" value="0"></div></div>
                        <div class="col">
                            <div class="field">
                                <label class="required">Status</label>
                                <select class="form-select" name="status" required>
                                    <option value="1">Active</option>
                                    <option value="0">Inactive</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn gray" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary" data-save-button>Save</button>
                </div>
            </form>
        </div>
    </div>
</div>
