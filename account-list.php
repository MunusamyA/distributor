<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Account List';

$headStyles = [
    'https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css',
    'https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css'
];

$headScripts = [
    'https://code.jquery.com/jquery-3.7.1.min.js',
    'https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js',
    'https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js',
    'https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js',
    'https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js',
    'https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js'
];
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

    <?php foreach ($headStyles as $styleUrl): ?>
        <link rel="stylesheet" href="<?php echo htmlspecialchars($styleUrl, ENT_QUOTES, 'UTF-8'); ?>">
    <?php endforeach; ?>

    <link rel="stylesheet" href="assets/css/style.css">

    <script
        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"
        defer
    ></script>

    <?php foreach ($headScripts as $scriptUrl): ?>
        <script src="<?php echo htmlspecialchars($scriptUrl, ENT_QUOTES, 'UTF-8'); ?>"></script>
    <?php endforeach; ?>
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
<script src="assets/js/datatable.js"></script>


<div class="page-head">

    <div>
        <h1>
            Account List
        </h1>

        <p>
            Manage branch cash and bank accounts.
        </p>
    </div>

    <a
        class="btn btn-primary"
        id="addButton"
        href="account-form.php"
        hidden
    >
        <i data-lucide="plus"></i>
        Add Account
    </a>

</div>


<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">

    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon blue">
                        <i data-lucide="wallet-cards"></i>
                    </span>
                    <div>
                        <div class="kpi-label">
                            Total Accounts
                        </div>
                        <div
                            class="kpi-value"
                            id="kpiTotal"
                        >
                            0
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon green">
                        <i data-lucide="banknote"></i>
                    </span>
                    <div>
                        <div class="kpi-label">
                            Cash
                        </div>
                        <div
                            class="kpi-value"
                            id="kpiCash"
                        >
                            0
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon teal">
                        <i data-lucide="landmark"></i>
                    </span>
                    <div>
                        <div class="kpi-label">
                            Bank
                        </div>
                        <div
                            class="kpi-value"
                            id="kpiBank"
                        >
                            0
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon orange">
                        <i data-lucide="indian-rupee"></i>
                    </span>
                    <div>
                        <div class="kpi-label">
                            Opening Balance
                        </div>
                        <div
                            class="kpi-value"
                            id="kpiOpening"
                        >
                            ₹0.00
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>


<div class="card table-card">

    <div class="card-header d-block">

        <div
            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3 align-items-end"
        >

            <div class="col">
                <div class="field mb-0">
                    <label
                        class="form-label"
                        for="searchInput"
                    >
                        Search
                    </label>

                    <input
                        class="form-control"
                        id="searchInput"
                        type="text"
                        autocomplete="off"
                        placeholder="Code, account, bank..."
                    >
                </div>
            </div>


            <div class="col">
                <div class="field mb-0">
                    <label
                        class="form-label"
                        for="typeFilter"
                    >
                        Account Type
                    </label>

                    <select
                        class="form-select"
                        id="typeFilter"
                    >
                        <option value="">
                            All Types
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


            <div class="col">
                <div class="field mb-0">
                    <label
                        class="form-label"
                        for="statusFilter"
                    >
                        Status
                    </label>

                    <select
                        class="form-select"
                        id="statusFilter"
                    >
                        <option value="">
                            All Status
                        </option>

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


    <div class="table-scroll">

        <table
            id="accountTable"
            class="display data-table"
            style="width:100%"
        >

            <thead>
            <tr>
                <th>Code</th>
                <th>Account Name</th>
                <th>Type</th>
                <th>Bank / Type</th>
                <th>Account No</th>
                <th>Opening</th>
                <th>Status</th>
                <th>Actions</th>
            </tr>
            </thead>

        </table>

    </div>

</div>


<script>
(function ($) {
    "use strict";

    if (
        !window.AppDataTable ||
        !AppDataTable.ensureAvailable()
    ) {
        return;
    }

    var actions =
        [];

    var timer =
        null;

    var typeSelect =
        GlobalSelect.init(
            "#typeFilter",
            {
                placeholder:
                    "All Types"
            }
        );

    var statusSelect =
        GlobalSelect.init(
            "#statusFilter",
            {
                placeholder:
                    "All Status"
            }
        );


    function has(id) {

        return (
            actions
                .map(Number)
                .indexOf(
                    Number(id)
                ) !== -1
        );

    }


    function esc(value) {

        return $("<div>")
            .text(
                value == null
                    ? ""
                    : String(value)
            )
            .html();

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


    var table =
        AppDataTable.init(
            "#accountTable",
            {
                serverSide:
                    true,

                searching:
                    true,

                appSearch:
                    false,

                pageLength:
                    10,

                scrollX:
                    false,

                autoWidth:
                    false,

                order:
                    [],

                buttons: [
                    {
                        extend:
                            "copyHtml5",

                        text:
                            "Copy",

                        title:
                            "Account List",

                        action:
                            AppDataTable
                                .serverSideExportAction
                    },
                    {
                        extend:
                            "csvHtml5",

                        text:
                            "CSV",

                        title:
                            "Account List",

                        action:
                            AppDataTable
                                .serverSideExportAction
                    },
                    {
                        extend:
                            "excelHtml5",

                        text:
                            "Excel",

                        title:
                            "Account List",

                        action:
                            AppDataTable
                                .serverSideExportAction
                    },
                    {
                        extend:
                            "pdfHtml5",

                        text:
                            "PDF",

                        title:
                            "Account List",

                        action:
                            AppDataTable
                                .serverSideExportAction
                    },
                    {
                        extend:
                            "print",

                        text:
                            "Print",

                        title:
                            "Account List",

                        action:
                            AppDataTable
                                .serverSideExportAction
                    }
                ],

                ajax:
                    function (
                        data,
                        callback
                    ) {

                        var params =
                            new URLSearchParams();


                        params.set(
                            "datatable",
                            "1"
                        );

                        params.set(
                            "draw",
                            data.draw
                        );

                        params.set(
                            "start",
                            data.start
                        );

                        params.set(
                            "length",
                            data.length
                        );

                        params.set(
                            "search[value]",
                            data.search.value || ""
                        );

                        params.set(
                            "account_type",
                            document
                                .getElementById(
                                    "typeFilter"
                                )
                                .value || ""
                        );

                        params.set(
                            "status",
                            document
                                .getElementById(
                                    "statusFilter"
                                )
                                .value || ""
                        );


                        App.api(
                            "api/accounts.php?" +
                            params.toString()
                        )
                        .then(
                            function (result) {

                                var payload =
                                    result.data || {};

                                var summary =
                                    payload.summary || {};


                                actions =
                                    (
                                        payload
                                            .allowed_actions ||
                                        []
                                    )
                                    .map(Number);


                                AppDataTable
                                    .applyExportPermissions(
                                        table,
                                        actions
                                    );


                                document
                                    .getElementById(
                                        "addButton"
                                    )
                                    .hidden =
                                        !has(2);


                                document
                                    .getElementById(
                                        "kpiTotal"
                                    )
                                    .textContent =
                                        Number(
                                            summary
                                                .total_accounts ||
                                            0
                                        )
                                        .toLocaleString(
                                            "en-IN"
                                        );


                                document
                                    .getElementById(
                                        "kpiCash"
                                    )
                                    .textContent =
                                        Number(
                                            summary
                                                .cash_accounts ||
                                            0
                                        )
                                        .toLocaleString(
                                            "en-IN"
                                        );


                                document
                                    .getElementById(
                                        "kpiBank"
                                    )
                                    .textContent =
                                        Number(
                                            summary
                                                .bank_accounts ||
                                            0
                                        )
                                        .toLocaleString(
                                            "en-IN"
                                        );


                                document
                                    .getElementById(
                                        "kpiOpening"
                                    )
                                    .textContent =
                                        money(
                                            summary
                                                .opening_balance
                                        );


                                callback(
                                    payload.datatable ||
                                    {
                                        draw:
                                            data.draw,

                                        recordsTotal:
                                            0,

                                        recordsFiltered:
                                            0,

                                        data:
                                            []
                                    }
                                );


                                setTimeout(
                                    function () {

                                        if (
                                            window.lucide
                                        ) {

                                            window
                                                .lucide
                                                .createIcons();

                                        }

                                    },
                                    0
                                );

                            }
                        )
                        .catch(
                            function (error) {

                                App.showError(
                                    error,
                                    "Unable to load accounts."
                                );


                                callback(
                                    {
                                        draw:
                                            data.draw,

                                        recordsTotal:
                                            0,

                                        recordsFiltered:
                                            0,

                                        data:
                                            []
                                    }
                                );

                            }
                        );

                    },

                columns: [
                    {
                        data:
                            "account_code",

                        render:
                            esc
                    },
                    {
                        data:
                            "account_name",

                        render:
                            esc
                    },
                    {
                        data:
                            "account_type",

                        render:
                            function (value) {

                                return (
                                    Number(value) === 1
                                )
                                    ? "Cash"
                                    : "Bank";

                            }
                    },
                    {
                        data:
                            null,

                        render:
                            function (row) {

                                if (
                                    Number(
                                        row.account_type
                                    ) === 1
                                ) {
                                    return "-";
                                }


                                var type =
                                    {
                                        1:
                                            "Current",

                                        2:
                                            "Savings",

                                        3:
                                            "Other"
                                    }
                                    [
                                        Number(
                                            row
                                                .bank_account_type
                                        )
                                    ]
                                    || "Bank";


                                return esc(
                                    (
                                        row.bank_name ||
                                        ""
                                    ) +
                                    " · " +
                                    type
                                );

                            }
                    },
                    {
                        data:
                            "account_number",

                        render:
                            function (value) {
                                return esc(
                                    value || "-"
                                );
                            }
                    },
                    {
                        data:
                            "opening_balance",

                        render:
                            money
                    },
                    {
                        data:
                            "status",

                        render:
                            function (value) {

                                return (
                                    Number(value) === 1
                                )
                                    ? '<span class="badge success">Active</span>'
                                    : '<span class="badge danger">Inactive</span>';

                            }
                    },
                    {
                        data:
                            null,

                        orderable:
                            false,

                        searchable:
                            false,

                        render:
                            function (row) {

                                var html =
                                    '<div class="table-action-icons">' +
                                    '<a class="table-icon-action view" ' +
                                    'href="account-view.php?ref=' +
                                    encodeURIComponent(
                                        row.ref
                                    ) +
                                    '" title="View" aria-label="View">' +
                                    '<i data-lucide="eye"></i>' +
                                    '</a>';


                                if (has(3)) {

                                    html +=
                                        '<a class="table-icon-action edit" ' +
                                        'href="account-form.php?ref=' +
                                        encodeURIComponent(
                                            row.ref
                                        ) +
                                        '" title="Edit" aria-label="Edit">' +
                                        '<i data-lucide="pencil"></i>' +
                                        '</a>';

                                }


                                if (
                                    Number(
                                        row.status
                                    ) === 1 &&
                                    has(28)
                                ) {

                                    html +=
                                        '<button class="table-icon-action danger" ' +
                                        'type="button" data-status="0" data-ref="' +
                                        esc(
                                            row.ref
                                        ) +
                                        '" title="Deactivate" aria-label="Deactivate">' +
                                        '<i data-lucide="circle-off"></i>' +
                                        '</button>';

                                }


                                if (
                                    Number(
                                        row.status
                                    ) === 0 &&
                                    has(27)
                                ) {

                                    html +=
                                        '<button class="table-icon-action success" ' +
                                        'type="button" data-status="1" data-ref="' +
                                        esc(
                                            row.ref
                                        ) +
                                        '" title="Activate" aria-label="Activate">' +
                                        '<i data-lucide="circle-check-big"></i>' +
                                        '</button>';

                                }


                                return (
                                    html +
                                    '</div>'
                                );

                            }
                    }
                ],

                drawCallback:
                    function () {

                        if (
                            window.lucide
                        ) {

                            window.lucide
                                .createIcons();

                        }

                    }
            }
        );


    document
        .getElementById(
            "searchInput"
        )
        .addEventListener(
            "input",
            function () {

                var value =
                    this.value;


                clearTimeout(
                    timer
                );


                timer =
                    setTimeout(
                        function () {

                            table
                                .search(
                                    value.trim()
                                )
                                .draw();

                        },
                        250
                    );

            }
        );


    [
        "typeFilter",
        "statusFilter"
    ]
    .forEach(
        function (id) {

            document
                .getElementById(
                    id
                )
                .addEventListener(
                    "change",
                    function () {

                        table.ajax
                            .reload(
                                null,
                                true
                            );

                    }
                );

        }
    );


    document
        .getElementById(
            "accountTable"
        )
        .addEventListener(
            "click",
            async function (event) {

                var button =
                    event.target
                        .closest(
                            "[data-status]"
                        );


                if (!button) {
                    return;
                }


                try {

                    await App.api(
                        "api/accounts.php",
                        {
                            method:
                                "PATCH",

                            body: {
                                ref:
                                    button.dataset
                                        .ref,

                                status:
                                    Number(
                                        button.dataset
                                            .status
                                    )
                            }
                        }
                    );


                    showToast(
                        "Account status updated.",
                        {
                            type:
                                "success",

                            duration:
                                2
                        }
                    );


                    table.ajax
                        .reload(
                            null,
                            false
                        );

                } catch (error) {

                    App.showError(
                        error,
                        "Unable to update status."
                    );

                }

            }
        );

})(window.jQuery);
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
