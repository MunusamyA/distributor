<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Branch Form';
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
        <h1 id="title">
            Add Branch
        </h1>

        <p>
            Configure the branch, plan and branch administrator.
        </p>
    </div>

    <a
        class="btn btn-outline-secondary"
        href="branch-list.php"
    >
        <i data-lucide="list"></i>
        Branch List
    </a>

</div>


<div class="card">

<form id="form" novalidate>

    <div class="card-header">

        <div>
            <h2>
                Branch Details
            </h2>

            <p>
                Configure the branch, plan and branch administrator.
            </p>
        </div>

    </div>


    <div class="card-body">

        <div
            class="row row-cols-1 row-cols-md-2 g-3"
        >

            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="companySelect"
                    >
                        Business
                    </label>

                    <select
                        class="form-select"
                        id="companySelect"
                        name="company_id"
                        required
                    >
                        <option value="">
                            Select Business
                        </option>
                    </select>
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="planSelect"
                    >
                        Plan
                    </label>

                    <select
                        class="form-select"
                        id="planSelect"
                        name="plan_role_id"
                        required
                    >
                        <option value="">
                            Select Plan
                        </option>
                    </select>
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
                        for="branchName"
                    >
                        Branch Name
                    </label>

                    <input
                        class="form-control"
                        id="branchName"
                        name="branch_name"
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
                        for="branchCode"
                    >
                        Branch Code
                    </label>

                    <input
                        class="form-control"
                        id="branchCode"
                        name="branch_code"
                        type="text"
                        maxlength="100"
                        required
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label
                        class="form-label"
                        for="branchStatus"
                    >
                        Status
                    </label>

                    <select
                        class="form-select"
                        id="branchStatus"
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


        <div
            class="border-top pt-3 mt-3"
            id="adminFields"
        >

            <div class="mb-3">
                <h3 class="h6 mb-1">
                    Branch Admin
                </h3>

                <p class="text-body-secondary small mb-0">
                    Create the branch administrator while adding a new branch.
                </p>
            </div>


            <div
                class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
            >

                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="adminName"
                        >
                            Admin Name
                        </label>

                        <input
                            class="form-control"
                            id="adminName"
                            name="admin_name"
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
                            for="adminUsername"
                        >
                            Username
                        </label>

                        <input
                            class="form-control"
                            id="adminUsername"
                            name="username"
                            type="text"
                            maxlength="100"
                            autocomplete="username"
                            required
                        >
                    </div>
                </div>


                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="adminEmail"
                        >
                            Admin Email
                        </label>

                        <input
                            class="form-control"
                            id="adminEmail"
                            name="admin_email"
                            type="text"
                            inputmode="email"
                            maxlength="190"
                            data-validation="email"
                        >
                    </div>
                </div>

            </div>


            <div
                class="row row-cols-1 row-cols-md-2 g-3 mt-1"
            >

                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="adminMobile"
                        >
                            Admin Mobile
                        </label>

                        <input
                            class="form-control"
                            id="adminMobile"
                            name="admin_mobile"
                            type="text"
                            inputmode="numeric"
                            maxlength="10"
                            data-validation="mobile"
                        >
                    </div>
                </div>


                <div class="col">
                    <div class="field">
                        <label
                            class="form-label"
                            for="adminPassword"
                        >
                            Password
                        </label>

                        <div class="password-wrap">

                            <input
                                class="form-control"
                                id="adminPassword"
                                name="password"
                                type="password"
                                autocomplete="new-password"
                                data-validation="password"
                                required
                            >

                            <button
                                class="password-toggle"
                                type="button"
                                data-password-toggle="adminPassword"
                                aria-label="Show password"
                            ></button>

                        </div>
                    </div>
                </div>

            </div>

        </div>

    </div>


    <div class="card-footer">

        <div class="d-flex flex-wrap justify-content-end gap-2">

            <a
                class="btn btn-outline-secondary"
                href="branch-list.php"
            >
                Cancel
            </a>

            <button
                class="btn btn-primary"
                id="save"
                type="submit"
            >
                <i data-lucide="save"></i>
                Save Branch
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
            "form"
        );

    var id =
        Number(
            new URLSearchParams(
                location.search
            ).get("id") || 0
        );

    var user =
        App.getUser();


    var companySelect =
        GlobalSelect.init(
            "#companySelect",
            {
                placeholder:
                    "Select Business"
            }
        );


    var planSelect =
        GlobalSelect.init(
            "#planSelect",
            {
                placeholder:
                    "Select Plan"
            }
        );


    var statusSelect =
        GlobalSelect.init(
            "#branchStatus",
            {
                placeholder:
                    "Select Status"
            }
        );


    async function loadOptions() {

        var businesses =
            await App.api(
                "api/businesses.php"
            );


        companySelect.setOptions(
            (businesses.data.businesses || [])
                .filter(
                    function (item) {
                        return (
                            Number(
                                item.status
                            ) === 1
                        );
                    }
                )
                .map(
                    function (item) {
                        return {
                            value:
                                String(
                                    item.id
                                ),

                            text:
                                item.company_name
                        };
                    }
                ),
            ""
        );


        var roles =
            await App.api(
                "api/roles.php"
            );


        planSelect.setOptions(
            (roles.data.roles || [])
                .filter(
                    function (item) {
                        return (
                            Number(
                                item.role_type
                            ) === 1 &&
                            Number(
                                item.status
                            ) === 1
                        );
                    }
                )
                .map(
                    function (item) {
                        return {
                            value:
                                String(
                                    item.id
                                ),

                            text:
                                item.role_name
                        };
                    }
                ),
            ""
        );

    }


    async function load() {

        try {

            await loadOptions();


            statusSelect.selectValue(
                "1"
            );


            if (id) {

                document
                    .getElementById(
                        "title"
                    )
                    .textContent =
                        "Edit Branch";


                var admin =
                    document.getElementById(
                        "adminFields"
                    );


                admin.hidden =
                    true;


                Array.prototype
                    .forEach.call(
                        admin.querySelectorAll(
                            "input,select,button"
                        ),
                        function (control) {
                            control.disabled =
                                true;
                        }
                    );


                var result =
                    await App.api(
                        "api/branches.php?id=" +
                        id
                    );


                var item =
                    result.data.branch;


                companySelect.selectValue(
                    String(
                        item.company_id
                    )
                );


                planSelect.selectValue(
                    String(
                        item.role_id
                    )
                );


                form.branch_name.value =
                    item.branch_name;

                form.branch_code.value =
                    item.branch_code;


                statusSelect.selectValue(
                    String(
                        Number(
                            item.status
                        ) === 0
                            ? 0
                            : 1
                    )
                );


                if (
                    Number(
                        user.role_type
                    ) !== 2
                ) {

                    form.company_id.disabled =
                        true;

                    form.plan_role_id.disabled =
                        true;

                    form.status.disabled =
                        true;


                    companySelect.refresh();
                    planSelect.refresh();
                    statusSelect.refresh();

                }

            } else if (
                Number(
                    user.role_type
                ) !== 2
            ) {

                throw new Error(
                    "Only Platform users can create branches."
                );

            }

        } catch (error) {

            App.showError(
                error,
                "Unable to load branch form."
            );

        }

    }


    form.addEventListener(
        "submit",
        async function (event) {

            event.preventDefault();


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


            var data = {

                id:
                    id || undefined,

                company_id:
                    Number(
                        form.company_id.value
                    ),

                plan_role_id:
                    Number(
                        form.plan_role_id.value
                    ),

                branch_name:
                    form.branch_name
                        .value
                        .trim(),

                branch_code:
                    form.branch_code
                        .value
                        .trim(),

                status:
                    Number(
                        form.status.value
                    )

            };


            if (!id) {

                data.admin_name =
                    form.admin_name
                        .value
                        .trim();

                data.username =
                    form.username
                        .value
                        .trim();

                data.admin_email =
                    form.admin_email
                        .value
                        .trim();

                data.admin_mobile =
                    form.admin_mobile
                        .value
                        .trim();

                data.password =
                    form.password.value;

            }


            var button =
                document.getElementById(
                    "save"
                );


            button.disabled =
                true;


            try {

                var result =
                    await App.api(
                        "api/branches.php",
                        {
                            method:
                                id
                                    ? "PUT"
                                    : "POST",

                            body:
                                data
                        }
                    );


                showToast(
                    result.message,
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
                            "branch-list.php";
                    },
                    650
                );

            } catch (error) {

                Validation.applyErrors(
                    form,
                    error.errors || {}
                );


                App.showError(
                    error,
                    "Unable to save branch."
                );


                button.disabled =
                    false;

            }

        }
    );


    load();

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
