<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Business Form';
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
            Add Business
        </h1>

        <p>
            Configure the business, main branch, plan and administrator.
        </p>
    </div>

    <a
        class="btn btn-outline-secondary"
        href="business-list.php"
    >
        <i data-lucide="list"></i>
        Business List
    </a>

</div>


<div class="card">

<form id="form" novalidate>

    <div class="card-header">

        <div>
            <h2>
                Business Details
            </h2>

            <p>
                Configure the business, main branch, plan and administrator.
            </p>
        </div>

    </div>


    <div class="card-body">

        <div
            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
        >

            <div class="col">
                <div class="field">
                    <label class="form-label" for="companyName">
                        Business Name
                    </label>

                    <input
                        class="form-control"
                        id="companyName"
                        name="company_name"
                        type="text"
                        maxlength="190"
                        required
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label class="form-label" for="companyCode">
                        Business Code
                    </label>

                    <input
                        class="form-control"
                        id="companyCode"
                        name="company_code"
                        type="text"
                        maxlength="100"
                        required
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label class="form-label" for="companyStatus">
                        Status
                    </label>

                    <select
                        class="form-select"
                        id="companyStatus"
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


            <div class="col">
                <div class="field">
                    <label class="form-label" for="companyEmail">
                        Email
                    </label>

                    <input
                        class="form-control"
                        id="companyEmail"
                        name="company_email"
                        type="text"
                        inputmode="email"
                        maxlength="190"
                        data-validation="email"
                    >
                </div>
            </div>


            <div class="col">
                <div class="field">
                    <label class="form-label" for="companyMobile">
                        Mobile
                    </label>

                    <input
                        class="form-control"
                        id="companyMobile"
                        name="company_mobile"
                        type="text"
                        inputmode="numeric"
                        maxlength="10"
                        data-validation="mobile"
                    >
                </div>
            </div>

        </div>


        <div
            id="creationFields"
            class="mt-3"
        >

            <div class="border-top pt-3 mt-1">

                <div class="mb-3">
                    <h3 class="h6 mb-1">
                        Main Branch and Plan
                    </h3>

                    <p class="text-body-secondary small mb-0">
                        Create the first branch and assign its plan.
                    </p>
                </div>


                <div
                    class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
                >

                    <div class="col">
                        <div class="field">
                            <label class="form-label" for="branchName">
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
                            <label class="form-label" for="branchCode">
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
                            <label class="form-label" for="planSelect">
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

            </div>


            <div class="border-top pt-3 mt-3">

                <div class="mb-3">
                    <h3 class="h6 mb-1">
                        Branch Admin
                    </h3>

                    <p class="text-body-secondary small mb-0">
                        Create the initial administrator for the main branch.
                    </p>
                </div>


                <div
                    class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
                >

                    <div class="col">
                        <div class="field">
                            <label class="form-label" for="adminName">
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
                            <label class="form-label" for="username">
                                Username
                            </label>

                            <input
                                class="form-control"
                                id="username"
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
                            <label class="form-label" for="adminEmail">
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


                    <div class="col">
                        <div class="field">
                            <label class="form-label" for="adminMobile">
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
                            <label class="form-label" for="adminPassword">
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

    </div>


    <div class="card-footer">

        <div class="d-flex flex-wrap justify-content-end gap-2">

            <a
                class="btn btn-outline-secondary"
                href="business-list.php"
            >
                Cancel
            </a>

            <button
                class="btn btn-primary"
                id="save"
                type="submit"
            >
                <i data-lucide="save"></i>
                Save Business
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

    var statusSelect =
        GlobalSelect.init(
            "#companyStatus",
            {
                placeholder:
                    "Select Status"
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


    async function load() {

        try {

            if (id) {

                document
                    .getElementById(
                        "title"
                    )
                    .textContent =
                        "Edit Business";


                var creation =
                    document.getElementById(
                        "creationFields"
                    );


                creation.hidden =
                    true;


                Array.prototype
                    .forEach.call(
                        creation.querySelectorAll(
                            "input,select,button"
                        ),
                        function (control) {
                            control.disabled =
                                true;
                        }
                    );


                var result =
                    await App.api(
                        "api/businesses.php?id=" +
                        id
                    );


                var item =
                    result.data.business;


                form.company_name.value =
                    item.company_name;

                form.company_code.value =
                    item.company_code;

                form.company_email.value =
                    item.email || "";

                form.company_mobile.value =
                    item.mobile || "";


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

                    form.status.disabled =
                        true;

                    statusSelect.refresh();

                }


                return;

            }


            if (
                Number(
                    user.role_type
                ) !== 2
            ) {

                throw new Error(
                    "Only Platform users can create businesses."
                );

            }


            var roles =
                await App.api(
                    "api/roles.php"
                );


            planSelect.setOptions(
                (roles.data.roles || [])
                    .filter(
                        function (role) {

                            return (
                                Number(
                                    role.role_type
                                ) === 1 &&
                                Number(
                                    role.status
                                ) === 1
                            );

                        }
                    )
                    .map(
                        function (role) {

                            return {
                                value:
                                    String(
                                        role.id
                                    ),

                                text:
                                    role.role_name
                            };

                        }
                    ),
                ""
            );


            statusSelect.selectValue(
                "1"
            );

        } catch (error) {

            App.showError(
                error,
                "Unable to load business form."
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


            var data =
                id
                    ? {
                        id:
                            id,

                        company_name:
                            form.company_name
                                .value
                                .trim(),

                        company_code:
                            form.company_code
                                .value
                                .trim(),

                        email:
                            form.company_email
                                .value
                                .trim(),

                        mobile:
                            form.company_mobile
                                .value
                                .trim(),

                        status:
                            Number(
                                form.status.value
                            )
                    }
                    : {
                        company_name:
                            form.company_name
                                .value
                                .trim(),

                        company_code:
                            form.company_code
                                .value
                                .trim(),

                        company_email:
                            form.company_email
                                .value
                                .trim(),

                        company_mobile:
                            form.company_mobile
                                .value
                                .trim(),

                        status:
                            Number(
                                form.status.value
                            ),

                        branch_name:
                            form.branch_name
                                .value
                                .trim(),

                        branch_code:
                            form.branch_code
                                .value
                                .trim(),

                        plan_role_id:
                            Number(
                                form.plan_role_id
                                    .value
                            ),

                        admin_name:
                            form.admin_name
                                .value
                                .trim(),

                        username:
                            form.username
                                .value
                                .trim(),

                        admin_email:
                            form.admin_email
                                .value
                                .trim(),

                        admin_mobile:
                            form.admin_mobile
                                .value
                                .trim(),

                        password:
                            form.password.value
                    };


            var button =
                document.getElementById(
                    "save"
                );


            button.disabled =
                true;


            try {

                var result =
                    await App.api(
                        "api/businesses.php",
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
                            "business-list.php";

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
                    "Unable to save business."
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
