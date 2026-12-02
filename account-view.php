<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Account View';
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


<div class="page-head">

    <div>
        <h1>
            Account View
        </h1>

        <p>
            View account details.
        </p>
    </div>


    <div class="d-flex flex-wrap gap-2">

        <a
            class="btn btn-outline-secondary"
            href="account-list.php"
        >
            <i data-lucide="list"></i>
            Account List
        </a>

        <a
            class="btn btn-primary"
            id="editLink"
            href="#"
            hidden
        >
            <i data-lucide="pencil"></i>
            Edit
        </a>

    </div>

</div>


<div class="card">

    <div class="card-header">

        <div>
            <h2 id="accountTitle">
                Account
            </h2>

            <p id="accountCode">
                —
            </p>
        </div>

        <span
            class="badge"
            id="accountStatus"
        >
            —
        </span>

    </div>


    <div class="card-body">

        <div
            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"
            id="details"
        ></div>

    </div>

</div>


<script>
(function () {
    "use strict";

    var ref =
        new URLSearchParams(
            location.search
        ).get("ref") || "";


    function esc(value) {

        var div =
            document.createElement(
                "div"
            );

        div.textContent =
            value == null
                ? ""
                : String(value);

        return div.innerHTML;

    }


    function item(
        label,
        value
    ) {

        return (
            '<div class="col">' +
                '<div class="border-bottom pb-2 h-100">' +
                    '<div class="text-body-secondary small mb-1">' +
                        esc(label) +
                    '</div>' +
                    '<div class="fw-semibold text-break">' +
                        esc(
                            value == null ||
                            value === ""
                                ? "-"
                                : value
                        ) +
                    '</div>' +
                '</div>' +
            '</div>'
        );

    }


    function money(value) {

        return (
            "₹" +
            Number(
                value || 0
            )
            .toLocaleString(
                "en-IN",
                {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }
            )
        );

    }


    (async function () {

        if (!ref) {

            App.showError(
                null,
                "Account reference is required."
            );

            return;

        }


        try {

            var payload =
                (
                    await App.api(
                        "api/accounts.php?ref=" +
                        encodeURIComponent(
                            ref
                        )
                    )
                )
                .data;


            var account =
                payload.account || {};


            var actions =
                (
                    payload.allowed_actions || []
                )
                .map(Number);


            document
                .getElementById(
                    "accountTitle"
                )
                .textContent =
                    account.account_name ||
                    "Account";


            document
                .getElementById(
                    "accountCode"
                )
                .textContent =
                    account.account_code || "";


            var status =
                document.getElementById(
                    "accountStatus"
                );


            if (
                Number(
                    account.status
                ) === 1
            ) {

                status.className =
                    "badge success";

                status.textContent =
                    "Active";

            } else {

                status.className =
                    "badge danger";

                status.textContent =
                    "Inactive";

            }


            if (
                actions.indexOf(3) !== -1
            ) {

                var edit =
                    document.getElementById(
                        "editLink"
                    );


                edit.href =
                    "account-form.php?ref=" +
                    encodeURIComponent(
                        ref
                    );


                edit.hidden =
                    false;

            }


            var type =
                Number(
                    account.account_type
                ) === 1
                    ? "Cash"
                    : "Bank";


            var html =
                item(
                    "Account Type",
                    type
                );


            if (
                Number(
                    account.account_type
                ) === 2
            ) {

                html +=
                    item(
                        "Bank Name",
                        account.bank_name
                    ) +

                    item(
                        "Account Number",
                        account.account_number
                    ) +

                    item(
                        "IFSC",
                        account.ifsc_code
                    ) +

                    item(
                        "UPI ID",
                        account.upi_id
                    );

            }


            html +=
                item(
                    "Opening Balance",
                    money(
                        account.opening_balance
                    )
                ) +

                item(
                    "Opening Date",
                    account.opening_balance_date
                );


            if (
                Number(
                    account.account_type
                ) === 1
            ) {

                html +=
                    item(
                        "Default Cash",
                        Number(
                            account.is_default_cash
                        ) === 1
                            ? "Yes"
                            : "No"
                    );

            }


            document
                .getElementById(
                    "details"
                )
                .innerHTML =
                    html;


            if (window.lucide) {
                window.lucide.createIcons();
            }

        } catch (error) {

            App.showError(
                error,
                "Unable to load account."
            );

        }

    })();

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
