<?php
require_once __DIR__ . '/include/web-config.php';
$pageTitle = 'Expense List';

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
    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>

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
        <h1>Expense List</h1>
        <p>Manage branch expenses, GST and posting status.</p>
    </div>

    <a
        class="btn btn-primary"
        id="addButton"
        href="expense-form.php"
        hidden
    >
        <i data-lucide="plus"></i>
        Add Expense
    </a>
</div>

<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">

    <div class="col">
        <div class="card h-100">
            <div class="card-body">
                <div class="d-flex align-items-center gap-3">
                    <span class="kpi-icon blue">
                        <i data-lucide="receipt"></i>
                    </span>
                    <div>
                        <div class="kpi-label">Total</div>
                        <div class="kpi-value" id="kpiTotal">0</div>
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
                        <i data-lucide="circle-check-big"></i>
                    </span>
                    <div>
                        <div class="kpi-label">Posted</div>
                        <div class="kpi-value" id="kpiPosted">0</div>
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
                        <i data-lucide="file-pen-line"></i>
                    </span>
                    <div>
                        <div class="kpi-label">Draft</div>
                        <div class="kpi-value" id="kpiDraft">0</div>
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
                        <i data-lucide="indian-rupee"></i>
                    </span>
                    <div>
                        <div class="kpi-label">Amount</div>
                        <div class="kpi-value" id="kpiAmount">₹0.00</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<div class="card table-card">

    <div class="card-header d-block">
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3 align-items-end">

            <div class="col">
                <div class="field mb-0">
                    <label class="form-label" for="searchInput">Search</label>
                    <input
                        class="form-control"
                        id="searchInput"
                        type="text"
                        autocomplete="off"
                        placeholder="No, payee, invoice..."
                    >
                </div>
            </div>

            <div class="col">
                <div class="field mb-0">
                    <label class="form-label" for="categoryFilter">Category</label>
                    <select class="form-select" id="categoryFilter">
                        <option value="">All Categories</option>
                    </select>
                </div>
            </div>

            <div class="col">
                <div class="field mb-0">
                    <label class="form-label" for="postingFilter">Posting</label>
                    <select class="form-select" id="postingFilter">
                        <option value="">All</option>
                        <option value="0">Draft</option>
                        <option value="1">Posted</option>
                    </select>
                </div>
            </div>

        </div>
    </div>

    <div class="table-scroll">
        <table id="expenseTable" class="display data-table" style="width:100%">
            <thead>
            <tr>
                <th>No</th>
                <th>Date</th>
                <th>Category</th>
                <th>Payee</th>
                <th>Tax</th>
                <th>Total</th>
                <th>Posting</th>
                <th>Actions</th>
            </tr>
            </thead>
        </table>
    </div>

</div>

<script>
(function ($) {
    "use strict";

    if (!window.AppDataTable || !AppDataTable.ensureAvailable()) {
        return;
    }

    var actions = [];
    var timer = null;
    var categoriesLoaded = false;

    var categorySelect =
        GlobalSelect.init(
            "#categoryFilter",
            {
                placeholder: "All Categories"
            }
        );

    var postingSelect =
        GlobalSelect.init(
            "#postingFilter",
            {
                placeholder: "All"
            }
        );

    function has(id) {
        return actions.map(Number).indexOf(Number(id)) !== -1;
    }

    function esc(value) {
        return $("<div>")
            .text(value == null ? "" : String(value))
            .html();
    }

    function money(value) {
        return "₹" + Number(value || 0)
            .toLocaleString(
                "en-IN",
                {
                    minimumFractionDigits: 2,
                    maximumFractionDigits: 2
                }
            );
    }

    var table =
        AppDataTable.init(
            "#expenseTable",
            {
                serverSide: true,
                searching: true,
                appSearch: false,
                pageLength: 10,
                scrollX: false,
                autoWidth: false,
                order: [],

                buttons: [
                    {
                        extend: "copyHtml5",
                        text: "Copy",
                        title: "Expense List",
                        action: AppDataTable.serverSideExportAction
                    },
                    {
                        extend: "csvHtml5",
                        text: "CSV",
                        title: "Expense List",
                        action: AppDataTable.serverSideExportAction
                    },
                    {
                        extend: "excelHtml5",
                        text: "Excel",
                        title: "Expense List",
                        action: AppDataTable.serverSideExportAction
                    },
                    {
                        extend: "pdfHtml5",
                        text: "PDF",
                        title: "Expense List",
                        action: AppDataTable.serverSideExportAction
                    },
                    {
                        extend: "print",
                        text: "Print",
                        title: "Expense List",
                        action: AppDataTable.serverSideExportAction
                    }
                ],

                ajax: function (data, callback) {
                    var params = new URLSearchParams();

                    params.set("datatable", "1");
                    params.set("draw", data.draw);
                    params.set("start", data.start);
                    params.set("length", data.length);
                    params.set("search[value]", data.search.value || "");
                    params.set("category_id", document.getElementById("categoryFilter").value || "");
                    params.set("posting_status", document.getElementById("postingFilter").value || "");

                    App.api(
                        "api/expenses.php?" +
                        params.toString()
                    )
                    .then(function (result) {
                        var payload = result.data || {};
                        var summary = payload.summary || {};

                        actions =
                            (payload.allowed_actions || [])
                                .map(Number);

                        AppDataTable.applyExportPermissions(
                            table,
                            actions
                        );

                        document.getElementById("addButton").hidden =
                            !has(2);

                        document.getElementById("kpiTotal").textContent =
                            Number(summary.total_count || 0)
                                .toLocaleString("en-IN");

                        document.getElementById("kpiPosted").textContent =
                            Number(summary.posted_count || 0)
                                .toLocaleString("en-IN");

                        document.getElementById("kpiDraft").textContent =
                            Number(summary.draft_count || 0)
                                .toLocaleString("en-IN");

                        document.getElementById("kpiAmount").textContent =
                            money(summary.total_amount);

                        if (!categoriesLoaded) {
                            categoriesLoaded = true;

                            categorySelect.setOptions(
                                (payload.categories || [])
                                    .map(function (category) {
                                        return {
                                            value: String(category.id),
                                            text: category.category_name
                                        };
                                    }),
                                ""
                            );
                        }

                        callback(
                            payload.datatable || {
                                draw: data.draw,
                                recordsTotal: 0,
                                recordsFiltered: 0,
                                data: []
                            }
                        );

                        setTimeout(function () {
                            if (window.lucide) {
                                window.lucide.createIcons();
                            }
                        }, 0);
                    })
                    .catch(function (error) {
                        App.showError(
                            error,
                            "Unable to load expenses."
                        );

                        callback({
                            draw: data.draw,
                            recordsTotal: 0,
                            recordsFiltered: 0,
                            data: []
                        });
                    });
                },

                columns: [
                    {
                        data: "expense_no",
                        render: esc
                    },
                    {
                        data: "expense_date",
                        render: esc
                    },
                    {
                        data: "category_name",
                        render: esc
                    },
                    {
                        data: "payee_name",
                        render: esc
                    },
                    {
                        data: "tax_mode",
                        render: function (value) {
                            return Number(value) === 1
                                ? "GST"
                                : "Non-GST";
                        }
                    },
                    {
                        data: "total_amount",
                        render: money
                    },
                    {
                        data: "posting_status",
                        render: function (value) {
                            return Number(value) === 1
                                ? '<span class="badge success">Posted</span>'
                                : '<span class="badge orange">Draft</span>';
                        }
                    },
                    {
                        data: null,
                        orderable: false,
                        searchable: false,
                        render: function (row) {
                            var html =
                                '<div class="table-action-icons">' +
                                '<a class="table-icon-action view" ' +
                                'href="expense-view.php?ref=' +
                                encodeURIComponent(row.ref) +
                                '" title="View" aria-label="View">' +
                                '<i data-lucide="eye"></i>' +
                                '</a>';

                            if (
                                Number(row.posting_status) === 0 &&
                                has(3)
                            ) {
                                html +=
                                    '<a class="table-icon-action edit" ' +
                                    'href="expense-form.php?ref=' +
                                    encodeURIComponent(row.ref) +
                                    '" title="Edit" aria-label="Edit">' +
                                    '<i data-lucide="pencil"></i>' +
                                    '</a>';
                            }

                            return html + '</div>';
                        }
                    }
                ],

                drawCallback: function () {
                    if (window.lucide) {
                        window.lucide.createIcons();
                    }
                }
            }
        );

    document.getElementById("searchInput")
        .addEventListener(
            "input",
            function () {
                var value = this.value;

                clearTimeout(timer);

                timer =
                    setTimeout(function () {
                        table.search(value.trim()).draw();
                    }, 250);
            }
        );

    [
        "categoryFilter",
        "postingFilter"
    ]
    .forEach(function (id) {
        document.getElementById(id)
            .addEventListener(
                "change",
                function () {
                    table.ajax.reload(null, true);
                }
            );
    });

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
