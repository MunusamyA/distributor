<div class="modal fade" id="lineModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title" data-modal-title>Line</h5>
                    <p class="mb-0" data-modal-subtitle>Manage line.</p>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form data-master-form novalidate>
                <input type="hidden" name="id">
                <div class="modal-body">
                    <div class="row row-cols-1 row-cols-md-2 g-3">
                        <div class="col">
                            <div class="field">
                                <label>Line Code</label>
                                <input class="form-control" name="line_code" type="text" readonly>
                            </div>
                        </div>
                        <div class="col">
                            <div class="field">
                                <label class="required">Line Name</label>
                                <input class="form-control" name="line_name" type="text" maxlength="120" required>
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
