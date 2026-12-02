<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Expense Form';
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

    <script
        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"
        defer
    ></script>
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


<div class="page-head">

    <div>
        <h1 id="pageHeading">
            Add Expense
        </h1>

        <p>
            Create a draft or post an expense.
        </p>
    </div>

    <a
        class="btn btn-outline-secondary"
        href="expense-list.php"
    >
        <i data-lucide="list"></i>
        Expense List
    </a>

</div>


<div class="card">

<form
    id="expenseForm"
    novalidate
>

    <input
        type="hidden"
        name="ref"
    >


    <div class="card-header">

        <div>
            <h2>
                Expense Details
            </h2>

            <p>
                GST is calculated from branch state and payee state.
            </p>
        </div>

    </div>


    <div class="card-body">

        <div
            class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3"
        >

            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="expenseNo"
                    >
                        Expense No
                    </label>

                    <input
                        class="form-control"
                        id="expenseNo"
                        name="expense_no"
                        type="text"
                        readonly
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="expenseDate"
                    >
                        Expense Date
                    </label>

                    <input
                        class="form-control"
                        id="expenseDate"
                        name="expense_date"
                        type="date"
                        required
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="expenseCategory"
                    >
                        Category
                    </label>

                    <select
                        class="form-select"
                        id="expenseCategory"
                        name="expense_category_id"
                        required
                    >
                        <option value="">
                            Select Category
                        </option>
                    </select>
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="payeeName"
                    >
                        Payee Name
                    </label>

                    <input
                        class="form-control"
                        id="payeeName"
                        name="payee_name"
                        type="text"
                        maxlength="150"
                        required
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="invoiceNo"
                    >
                        Invoice No
                    </label>

                    <input
                        class="form-control"
                        id="invoiceNo"
                        name="invoice_no"
                        type="text"
                        maxlength="100"
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="invoiceDate"
                    >
                        Invoice Date
                    </label>

                    <input
                        class="form-control"
                        id="invoiceDate"
                        name="invoice_date"
                        type="date"
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="payeeGstin"
                    >
                        Payee GSTIN
                    </label>

                    <input
                        class="form-control"
                        id="payeeGstin"
                        name="payee_gstin"
                        type="text"
                        maxlength="15"
                        data-validation="gst"
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="payeeStateCode"
                    >
                        Payee State Code
                    </label>

                    <input
                        class="form-control"
                        id="payeeStateCode"
                        name="payee_state_code"
                        type="text"
                        inputmode="numeric"
                        maxlength="2"
                        data-regex="^[0-9]{2}$"
                        data-regex-message="State Code must contain exactly 2 digits."
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="taxMode"
                    >
                        Tax Mode
                    </label>

                    <select
                        class="form-select"
                        id="taxMode"
                        name="tax_mode"
                        required
                    >
                        <option value="0">
                            Non-GST
                        </option>

                        <option value="1">
                            GST
                        </option>
                    </select>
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
                        class="form-control"
                        id="gstRate"
                        name="gst_rate"
                        type="text"
                        inputmode="decimal"
                        data-validation="decimal"
                        data-decimal-places="2"
                        value="0"
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="taxableAmount"
                    >
                        Expense Amount
                    </label>

                    <input
                        class="form-control"
                        id="taxableAmount"
                        name="taxable_amount"
                        type="text"
                        inputmode="decimal"
                        data-validation="decimal"
                        data-decimal-places="2"
                        required
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="expenseStatus"
                    >
                        Status
                    </label>

                    <select
                        class="form-select"
                        id="expenseStatus"
                        name="status"
                    >
                        <option value="1">
                            Active
                        </option>

                        <option value="0">
                            Inactive
                        </option>
                    </select>
                </div>
            </div>

        </div>


        <div class="row g-3 mt-1">

            <div class="col-12">
                <div class="field">
                    <label
                        class="form-label"
                        for="description"
                    >
                        Description
                    </label>

                    <textarea
                        class="form-control"
                        id="description"
                        name="description"
                        rows="3"
                    ></textarea>
                </div>
            </div>

        </div>

    </div>


    <div class="card-footer">

        <div class="d-flex flex-wrap justify-content-end gap-2">

            <a
                class="btn btn-outline-secondary"
                href="expense-list.php"
            >
                Cancel
            </a>

            <button
                class="btn btn-outline-secondary"
                id="draftButton"
                type="button"
            >
                <i data-lucide="save"></i>
                Save Draft
            </button>

            <button
                class="btn btn-primary"
                id="postButton"
                type="button"
            >
                <i data-lucide="check-circle"></i>
                Save & Post
            </button>

        </div>

    </div>

</form>

</div>


<script>
(function () {
    "use strict";

    var form =
        document.getElementById(
            "expenseForm"
        );

    var ref =
        new URLSearchParams(
            location.search
        ).get("ref") || "";

    var saving =
        false;

    var categorySelect =
        GlobalSelect.init(
            "#expenseCategory",
            {
                placeholder:
                    "Select Category"
            }
        );

    var taxModeSelect =
        GlobalSelect.init(
            "#taxMode",
            {
                placeholder:
                    "Select Tax Mode"
            }
        );

    var statusSelect =
        GlobalSelect.init(
            "#expenseStatus",
            {
                placeholder:
                    "Select Status"
            }
        );


    function fillCategories(
        rows,
        selected
    ) {

        categorySelect.setOptions(
            (rows || [])
                .map(
                    function (category) {

                        return {
                            value:
                                String(
                                    category.id
                                ),

                            text:
                                category.category_name +
                                (
                                    Number(
                                        category.status
                                    ) === 0
                                        ? " (Inactive)"
                                        : ""
                                ),

                            disabled:
                                Number(
                                    category.status
                                ) === 0 &&
                                Number(
                                    category.id
                                ) !==
                                Number(
                                    selected || 0
                                )
                        };

                    }
                ),
            selected || ""
        );

    }


    function fill(expense) {

        form.ref.value =
            expense.ref || ref;

        [
            "expense_no",
            "expense_date",
            "payee_name",
            "invoice_no",
            "invoice_date",
            "payee_gstin",
            "payee_state_code",
            "description",
            "gst_rate",
            "taxable_amount"
        ]
        .forEach(
            function (key) {

                form[key].value =
                    expense[key] ?? "";

            }
        );


        categorySelect.selectValue(
            String(
                expense.expense_category_id || ""
            )
        );


        taxModeSelect.selectValue(
            String(
                Number(
                    expense.tax_mode || 0
                )
            )
        );


        statusSelect.selectValue(
            String(
                Number(
                    expense.status
                ) === 0
                    ? 0
                    : 1
            )
        );

    }


    async function save(posting) {

        if (saving) {
            return;
        }


        Validation.clearForm(
            form
        );


        if (
            !Validation.validateForm(
                form
            )
        ) {
            return;
        }


        var body =
            Object.fromEntries(
                new FormData(
                    form
                )
                .entries()
            );


        body.posting_status =
            posting;


        saving =
            true;


        document
            .getElementById(
                "draftButton"
            )
            .disabled =
                true;


        document
            .getElementById(
                "postButton"
            )
            .disabled =
                true;


        try {

            var response =
                await App.api(
                    "api/expenses.php",
                    {
                        method:
                            ref
                                ? "PUT"
                                : "POST",

                        body:
                            body
                    }
                );


            showToast(
                response.message,
                {
                    type:
                        "success",

                    duration:
                        2
                }
            );


            setTimeout(
                function () {

                    location.href =
                        "expense-list.php";

                },
                500
            );

        } catch (error) {

            Validation.applyErrors(
                form,
                error.errors || {}
            );


            App.showError(
                error,
                "Unable to save expense."
            );


            saving =
                false;


            document
                .getElementById(
                    "draftButton"
                )
                .disabled =
                    false;


            document
                .getElementById(
                    "postButton"
                )
                .disabled =
                    false;

        }

    }


    (async function () {

        try {

            var options =
                (
                    await App.api(
                        "api/expenses.php?options=1"
                    )
                )
                .data;


            fillCategories(
                options.categories || [],
                null
            );


            form.expense_no.value =
                options.next_expense_no || "";

            form.expense_date.value =
                options.today || "";


            taxModeSelect.selectValue(
                "0"
            );

            statusSelect.selectValue(
                "1"
            );


            if (ref) {

                var payload =
                    (
                        await App.api(
                            "api/expenses.php?ref=" +
                            encodeURIComponent(
                                ref
                            )
                        )
                    )
                    .data;


                fillCategories(
                    payload.categories || [],
                    payload.expense
                        .expense_category_id
                );


                fill(
                    payload.expense
                );


                document
                    .getElementById(
                        "pageHeading"
                    )
                    .textContent =
                        "Edit Expense Draft";


                if (
                    Number(
                        payload.expense
                            .posting_status
                    ) === 1
                ) {

                    location.href =
                        "expense-view.php?ref=" +
                        encodeURIComponent(
                            ref
                        );

                }

            }

        } catch (error) {

            App.showError(
                error,
                "Unable to prepare expense form."
            );

        }

    })();


    document
        .getElementById(
            "draftButton"
        )
        .addEventListener(
            "click",
            function () {
                save(0);
            }
        );


    document
        .getElementById(
            "postButton"
        )
        .addEventListener(
            "click",
            function () {
                save(1);
            }
        );

})();
</script>

</section>

<?php require __DIR__ . '/include/footer.php'; ?>

</main>

</div>

<script>
if (window.lucide) {
    window.lucide.createIcons();
}
</script>

</body>
</html>
