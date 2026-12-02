<!-- =========================================================
     HSN MASTER MODAL
     Reused for Add / Edit / View
     ========================================================= -->
<div
    class="modal fade"
    id="hsnModal"
    tabindex="-1"
    aria-labelledby="hsnModalTitle"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <div>
                    <h5
                        class="modal-title"
                        id="hsnModalTitle"
                    >
                        Add HSN
                    </h5>

                    <p
                        class="mb-0 mt-1 text-body-secondary small"
                        id="hsnModalSubtitle"
                    >
                        Maintain HSN code and GST rate.
                    </p>
                </div>

                <button
                    type="button"
                    class="btn-close"
                    data-bs-dismiss="modal"
                    aria-label="Close"
                ></button>
            </div>

            <form id="hsnForm" novalidate>

                <div class="modal-body">

                    <input
                        type="hidden"
                        name="id"
                        id="hsnId"
                    >

                    <div class="row row-cols-1 row-cols-md-2 g-3">

                        <div class="col">
                            <div class="field">
                                <label
                                    class="form-label"
                                    for="hsnCode"
                                >
                                    HSN Code
                                </label>

                                <input
                                    id="hsnCode"
                                    class="form-control"
                                    name="hsn_code"
                                    type="text"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    maxlength="8"
                                    required
                                    data-regex="^[0-9]{2,8}$"
                                    data-required-message="HSN code is required."
                                    data-regex-message="HSN code must contain 2 to 8 digits."
                                    placeholder="Example: 0910"
                                >
                            </div>
                        </div>

                        <div class="col">
                            <div class="field">
                                <label
                                    class="form-label"
                                    for="gstRate"
                                >
                                    GST %
                                </label>

                                <input
                                    id="gstRate"
                                    class="form-control"
                                    name="gst_rate"
                                    type="number"
                                    inputmode="decimal"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    required
                                    data-validation="decimal"
                                    data-decimal-places="2"
                                    data-required-message="GST percentage is required."
                                    placeholder="Example: 5"
                                >
                            </div>
                        </div>

                        <div class="col">
                            <div class="field">
                                <label
                                    class="form-label"
                                    for="hsnDescription"
                                >
                                    Description
                                </label>

                                <input
                                    id="hsnDescription"
                                    class="form-control"
                                    name="description"
                                    type="text"
                                    maxlength="255"
                                    placeholder="Example: Spices"
                                >
                            </div>
                        </div>

                        <div class="col">
                            <div class="field">
                                <label
                                    class="form-label"
                                    for="hsnStatus"
                                >
                                    Status
                                </label>

                                <select
                                    id="hsnStatus"
                                    class="form-select"
                                    name="status"
                                    required
                                    data-required-message="Status is required."
                                >
                                    <option value="1">Active</option>
                                    <option value="0">Inactive</option>
                                </select>
                            </div>
                        </div>

                    </div>

                </div>

                <div class="modal-footer">

                    <button
                        type="button"
                        class="btn gray"
                        data-bs-dismiss="modal"
                    >
                        Close
                    </button>

                    <button
                        type="submit"
                        class="btn btn-primary"
                        id="hsnSaveButton"
                    >
                        Save HSN
                    </button>

                </div>

            </form>

        </div>
    </div>
</div>
