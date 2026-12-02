<div class="modal fade" id="expenseCategoryModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-md">
        <div class="modal-content">
            <div class="modal-header">
                <div><h5 class="modal-title" data-modal-title>Expense Category</h5><p class="mb-0">Manage reusable expense categories.</p></div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form data-master-form novalidate>
                <input type="hidden" name="id">
                <div class="modal-body">
                    <div class="row row-cols-1 row-cols-md-2 g-3">
                        <div class="col"><div class="field"><label>Category Code</label><input class="form-control" name="category_code" readonly></div></div>
                        <div class="col"><div class="field"><label class="required">Category Name</label><input class="form-control" name="category_name" maxlength="120" required></div></div>
                        <div class="col"><div class="field"><label>Description</label><input class="form-control" name="description" maxlength="255"></div></div>
                        <div class="col"><div class="field"><label class="required">Status</label><select class="form-select" name="status" required><option value="1">Active</option><option value="0">Inactive</option></select></div></div>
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
