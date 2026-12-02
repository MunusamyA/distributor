<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Account Form';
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
            Add Account
        </h1>

        <p>
            Maintain branch cash and bank account details.
        </p>
    </div>

    <a
        class="btn btn-outline-secondary"
        href="account-list.php"
    >
        <i data-lucide="list"></i>
        Account List
    </a>

</div>


<div class="card">

<form id="accountForm" novalidate>

    <input
        type="hidden"
        name="ref"
    >


    <div class="card-header">

        <div>
            <h2>
                Account Details
            </h2>

            <p>
                Bank fields appear only for Bank accounts.
            </p>
        </div>

    </div>


    <div class="card-body">

        <div
            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
        >

            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="accountCode"
                    >
                        Account Code
                    </label>

                    <input
                        class="form-control"
                        id="accountCode"
                        name="account_code"
                        type="text"
                        readonly
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="accountName"
                    >
                        Account Name
                    </label>

                    <input
                        class="form-control"
                        id="accountName"
                        name="account_name"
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
                        for="accountType"
                    >
                        Account Type
                    </label>

                    <select
                        class="form-select"
                        id="accountType"
                        name="account_type"
                        required
                    >
                        <option value="">
                            Select Type
                        </option>

                        <option value="1">
                            Cash
                        </option>

                        <option value="2">
                            Bank
                        </option>
                    </select>
                </div>
            </div>

        </div>


        <div
            class="border-top pt-3 mt-3"
            id="bankFields"
            hidden
        >

            <div class="mb-3">
                <h3 class="h6 mb-1">
                    Bank Details
                </h3>

                <p class="text-body-secondary small mb-0">
                    Required only when Account Type is Bank.
                </p>
            </div>


            <div
                class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
            >

                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="bankAccountType"
                        >
                            Bank Account Type
                        </label>

                        <select
                            class="form-select"
                            id="bankAccountType"
                            name="bank_account_type"
                        >
                            <option value="">
                                Select Type
                            </option>

                            <option value="1">
                                Current Account
                            </option>

                            <option value="2">
                                Savings Account
                            </option>

                            <option value="3">
                                Other
                            </option>
                        </select>
                    </div>
                </div>


                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="bankName"
                        >
                            Bank Name
                        </label>

                        <input
                            class="form-control"
                            id="bankName"
                            name="bank_name"
                            type="text"
                            maxlength="150"
                        >
                    </div>
                </div>


                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="accountNumber"
                        >
                            Account Number
                        </label>

                        <input
                            class="form-control"
                            id="accountNumber"
                            name="account_number"
                            type="text"
                            maxlength="100"
                        >
                    </div>
                </div>


                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="ifscCode"
                        >
                            IFSC Code
                        </label>

                        <input
                            class="form-control"
                            id="ifscCode"
                            name="ifsc_code"
                            type="text"
                            maxlength="11"
                            data-regex="^[A-Za-z]{4}0[A-Za-z0-9]{6}$"
                            data-regex-message="Enter a valid IFSC code."
                        >
                    </div>
                </div>


                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="upiId"
                        >
                            UPI ID
                        </label>

                        <input
                            class="form-control"
                            id="upiId"
                            name="upi_id"
                            type="text"
                            maxlength="150"
                        >
                    </div>
                </div>

            </div>

        </div>


        <div
            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3 mt-1"
        >

            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="openingBalance"
                    >
                        Opening Balance
                    </label>

                    <input
                        class="form-control"
                        id="openingBalance"
                        name="opening_balance"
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
                        for="openingBalanceDate"
                    >
                        Opening Balance Date
                    </label>

                    <input
                        class="form-control"
                        id="openingBalanceDate"
                        name="opening_balance_date"
                        type="date"
                    >
                </div>
            </div>


            <div
                class="col"
                id="defaultCashField"
                hidden
            >
                <div class="field">
                    <label
                        class="form-label"
                        for="defaultCash"
                    >
                        Default Cash Account
                    </label>

                    <select
                        class="form-select"
                        id="defaultCash"
                        name="is_default_cash"
                    >
                        <option value="0">
                            No
                        </option>

                        <option value="1">
                            Yes
                        </option>
                    </select>
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="accountStatus"
                    >
                        Status
                    </label>

                    <select
                        class="form-select"
                        id="accountStatus"
                        name="status"
                        required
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

    </div>


    <div class="card-footer">

        <div class="d-flex flex-wrap justify-content-end gap-2">

            <a
                class="btn btn-outline-secondary"
                href="account-list.php"
            >
                Cancel
            </a>

            <button
                class="btn btn-primary"
                id="saveButton"
                type="submit"
            >
                <i data-lucide="save"></i>
                Save Account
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
            "accountForm"
        );

    var ref =
        new URLSearchParams(
            location.search
        ).get("ref") || "";

    var save =
        document.getElementById(
            "saveButton"
        );

    var bank =
        document.getElementById(
            "bankFields"
        );

    var cash =
        document.getElementById(
            "defaultCashField"
        );


    var accountTypeSelect =
        GlobalSelect.init(
            "#accountType",
            {
                placeholder:
                    "Select Type"
            }
        );


    var bankTypeSelect =
        GlobalSelect.init(
            "#bankAccountType",
            {
                placeholder:
                    "Select Type"
            }
        );


    var defaultCashSelect =
        GlobalSelect.init(
            "#defaultCash",
            {
                placeholder:
                    "Select"
            }
        );


    var statusSelect =
        GlobalSelect.init(
            "#accountStatus",
            {
                placeholder:
                    "Select Status"
            }
        );


    function toggle() {

        var type =
            String(
                form.account_type.value ||
                ""
            );

        var isBank =
            type === "2";

        var isCash =
            type === "1";


        bank.hidden =
            !isBank;

        cash.hidden =
            !isCash;


        [
            "bank_account_type",
            "bank_name",
            "account_number"
        ]
        .forEach(
            function (name) {

                form[name].required =
                    isBank;

                form[name].disabled =
                    !isBank;

            }
        );


        form.ifsc_code.disabled =
            !isBank;

        form.upi_id.disabled =
            !isBank;


        if (!isBank) {

            bankTypeSelect.selectValue(
                ""
            );

            form.bank_name.value =
                "";

            form.account_number.value =
                "";

            form.ifsc_code.value =
                "";

            form.upi_id.value =
                "";

        }


        if (!isCash) {

            defaultCashSelect.selectValue(
                "0"
            );

        }


        bankTypeSelect.refresh();
        defaultCashSelect.refresh();


        if (window.Validation) {
            Validation.clearForm(
                form
            );
        }

    }


    function fill(account) {

        form.ref.value =
            account.ref || "";

        form.account_code.value =
            account.account_code || "";

        form.account_name.value =
            account.account_name || "";


        accountTypeSelect.selectValue(
            String(
                account.account_type || ""
            )
        );


        toggle();


        if (
            Number(
                account.account_type
            ) === 2
        ) {

            bankTypeSelect.selectValue(
                account.bank_account_type ==
                null
                    ? ""
                    : String(
                        account
                            .bank_account_type
                    )
            );

            form.bank_name.value =
                account.bank_name || "";

            form.account_number.value =
                account.account_number || "";

            form.ifsc_code.value =
                account.ifsc_code || "";

            form.upi_id.value =
                account.upi_id || "";

        }


        form.opening_balance.value =
            String(
                account.opening_balance ??
                "0"
            );

        form.opening_balance_date.value =
            account.opening_balance_date ||
            "";


        defaultCashSelect.selectValue(
            String(
                Number(
                    account.is_default_cash ||
                    0
                )
            )
        );


        statusSelect.selectValue(
            String(
                Number(
                    account.status
                ) === 0
                    ? 0
                    : 1
            )
        );

    }


    form.account_type
        .addEventListener(
            "change",
            toggle
        );


    form.ifsc_code
        .addEventListener(
            "input",
            function () {

                this.value =
                    this.value
                        .toUpperCase()
                        .replace(
                            /\s+/g,
                            ""
                        );

            }
        );


    (async function () {

        try {

            if (ref) {

                document
                    .getElementById(
                        "pageHeading"
                    )
                    .textContent =
                        "Edit Account";


                save.innerHTML =
                    '<i data-lucide="save"></i>' +
                    'Update Account';


                var result =
                    await App.api(
                        "api/accounts.php?ref=" +
                        encodeURIComponent(
                            ref
                        )
                    );


                fill(
                    result.data.account
                );

            } else {

                var options =
                    await App.api(
                        "api/accounts.php?options=1"
                    );


                form.account_code.value =
                    options.data
                        .next_account_code ||
                    "";


                accountTypeSelect.selectValue(
                    ""
                );

                defaultCashSelect.selectValue(
                    "0"
                );

                statusSelect.selectValue(
                    "1"
                );

            }


            toggle();


            if (window.lucide) {
                window.lucide.createIcons();
            }

        } catch (error) {

            save.disabled =
                true;


            App.showError(
                error,
                "Unable to load account."
            );

        }

    })();


    form.addEventListener(
        "submit",
        async function (event) {

            event.preventDefault();


            Validation.clearForm(
                form
            );


            toggle();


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


            save.disabled =
                true;


            try {

                var response =
                    await App.api(
                        "api/accounts.php",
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
                            "account-list.php";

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
                    "Unable to save account."
                );


                save.disabled =
                    false;

            }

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
