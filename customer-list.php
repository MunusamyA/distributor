<?php



require_once __DIR__ . '/include/web-config.php';







$pageTitle = 'Customer List';



?>



<!doctype html>



<html lang="en">



<head>



    <meta charset="utf-8">



    <meta name="viewport" content="width=device-width,initial-scale=1">







    <meta



        name="theme-color"



        content="<?php echo web_h(app_theme_color()); ?>"



    >







    <title>



        <?php echo web_h($pageTitle); ?>



        ·



        <?php echo web_h(app_name()); ?>



    </title>







    <link rel="icon"
      type="image/png"
      sizes="32x32"
      href="/distributor/assets/images/favicon.ico?v=1">

<link rel="shortcut icon"
      href="/distributor/assets/images/favicon.ico?v=1"><link rel="manifest"
      href="manifest.webmanifest?v=4"><?php render_frontend_config_script(); ?>







    <script src="assets/js/runtime.js"></script>







    <link



        rel="stylesheet"



        href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css"



    >







    <link



        rel="stylesheet"



        href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css"



    >







    <link



        rel="stylesheet"



        href="assets/css/style.css"



    >







    <script



        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"



        defer



    ></script>







    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>







    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>







    <script src="https://cdn.datatables.net/buttons/2.4.2/js/dataTables.buttons.min.js"></script>







    <script src="https://cdnjs.cloudflare.com/ajax/libs/jszip/3.10.1/jszip.min.js"></script>







    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/pdfmake.min.js"></script>







    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdfmake/0.2.7/vfs_fonts.js"></script>







    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.html5.min.js"></script>







    <script src="https://cdn.datatables.net/buttons/2.4.2/js/buttons.print.min.js"></script>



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



                    <h1>Customer Master</h1>







                    <p>



                        Manage distributor customers, credit terms and GST details.



                    </p>



                </div>







                <a



                    class="btn btn-primary"



                    id="addCustomerButton"



                    href="customer-form.php"



                    hidden



                >



                    <i data-lucide="plus"></i>



                    Add Customer



                </a>







            </div>











            <div class="row row-cols-1 row-cols-sm-2 row-cols-md-4 g-3 mb-3">







                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">







                    <span class="kpi-icon blue">



                        <i data-lucide="users"></i>



                    </span>







                    <div>



                        <div class="kpi-label">



                            Total Customers



                        </div>







                        <div



                            class="kpi-value"



                            id="kpiTotal"



                        >



                            0



                        </div>



                    </div>







                </div></div></div></div>











                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">







                    <span class="kpi-icon green">



                        <i data-lucide="circle-check-big"></i>



                    </span>







                    <div>



                        <div class="kpi-label">



                            Active Customers



                        </div>







                        <div



                            class="kpi-value"



                            id="kpiActive"



                        >



                            0



                        </div>



                    </div>







                </div></div></div></div>











                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">







                    <span class="kpi-icon teal">



                        <i data-lucide="credit-card"></i>



                    </span>







                    <div>



                        <div class="kpi-label">



                            Credit Customers



                        </div>







                        <div



                            class="kpi-value"



                            id="kpiCredit"



                        >



                            0



                        </div>



                    </div>







                </div></div></div></div>











                <div class="col"><div class="card h-100"><div class="card-body"><div class="d-flex align-items-center gap-3">







                    <span class="kpi-icon orange">



                        <i data-lucide="indian-rupee"></i>



                    </span>







                    <div>



                        <div class="kpi-label">



                            Opening Receivable



                        </div>







                        <div



                            class="kpi-value"



                            id="kpiOpening"



                        >



                            ₹0.00



                        </div>



                    </div>







                </div></div></div></div>







            </div>











            <div class="card table-card">







                <div class="card-header d-block">







                    <div



                        class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3 align-items-end"



                    >







                        <div class="col">







                            <div class="field mb-0">







                                <label for="searchInput">



                                    Search



                                </label>







                                <input



                                    id="searchInput"



                                    class="form-control"



                                    type="search"



                                    placeholder="Code, customer, mobile, GSTIN, city..."



                                >







                            </div>







                        </div>











                        <div class="col">







                            <div class="field mb-0">







                                <label for="salesTypeFilter">



                                    Sales Type



                                </label>







                                <select



                                    id="salesTypeFilter"



                                    class="form-select"



                                    data-global-select



                                    data-placeholder="All Sales Types"



                                >



                                    <option value="">



                                        All Sales Types



                                    </option>



                                </select>







                            </div>







                        </div>











                        <div class="col">







                            <div class="field mb-0">







                                <label for="lineFilter">



                                    Line



                                </label>







                                <select



                                    id="lineFilter"



                                    class="form-select"



                                    data-global-select



                                    data-placeholder="All Lines"



                                >



                                    <option value="">



                                        All Lines



                                    </option>



                                </select>







                            </div>







                        </div>











                        <div class="col">







                            <div class="field mb-0">







                                <label for="statusFilter">



                                    Status



                                </label>







                                <select



                                    id="statusFilter"



                                    class="form-select"



                                    data-global-select



                                    data-placeholder="All Status"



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



                        id="customerTable"



                        class="display data-table"



                    >



                        <thead>



                            <tr>



                                <th>Code</th>



                                <th>Customer</th>



                                <th>Mobile</th>



                                <th>Sales Type</th>



                                <th>Line</th>



                                <th>Location</th>



                                <th>Opening</th>
                                <th>Overall Amount</th>
                                <th>Overall Pending Amount</th>



                                <th>Credit Limit</th>



                                <th>Status</th>



                                <th>Actions</th>



                            </tr>



                        </thead>



                    </table>







                </div>







            </div>







        </section>







        <?php require __DIR__ . '/include/footer.php'; ?>







    </main>







</div>











<script>



(function ($) {



    "use strict";







    var allowedActions = [];

    var customerPaymentAllowed = false;



    var searchTimer = null;



    var salesTypesLoaded = false;



    var linesLoaded = false;











    var salesTypeFilterSelect =



        GlobalSelect.init(



            "#salesTypeFilter",



            {



                placeholder:



                    "All Sales Types"



            }



        );











    var lineFilterSelect =



        GlobalSelect.init(



            "#lineFilter",



            {



                placeholder:



                    "All Lines"



            }



        );











    var statusFilterSelect =



        GlobalSelect.init(



            "#statusFilter",



            {



                placeholder:



                    "All Status"



            }



        );











    function hasAction(actionId) {



        return allowedActions



            .map(Number)



            .indexOf(Number(actionId)) !== -1;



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



            Number(value || 0)



                .toLocaleString(



                    "en-IN",



                    {



                        minimumFractionDigits: 2,



                        maximumFractionDigits: 2



                    }



                )



        );



    }











    function openingBalance(row) {



        var amount =



            money(



                row.opening_balance



            );







        return (



            Number(



                row.opening_balance_type



            ) === 2



                ? amount + " Cr"



                : amount + " Dr"



        );



    }











    function refreshIcons() {



        if (window.lucide) {



            window.lucide.createIcons();



        }



    }











    function loadSalesTypes(rows) {







        if (salesTypesLoaded) {



            return;



        }











        salesTypeFilterSelect.setOptions(



            (rows || [])



                .map(



                    function (row) {







                        return {



                            value:



                                row.id,







                            text:



                                row.seller_type_name +



                                (



                                    Number(



                                        row.status



                                    ) === 0



                                        ? " (Inactive)"



                                        : ""



                                )



                        };







                    }



                ),



            ""



        );











        salesTypesLoaded =



            true;







    }







    function loadLines(rows) {







        if (linesLoaded) {



            return;



        }











        lineFilterSelect.setOptions(



            (rows || [])



                .map(



                    function (row) {







                        return {



                            value:



                                row.id,







                            text:



                                row.line_name +



                                (



                                    Number(



                                        row.status



                                    ) === 0



                                        ? " (Inactive)"



                                        : ""



                                )



                        };







                    }



                ),



            ""



        );











        linesLoaded =



            true;







    }







    var table =



        AppDataTable.init(



            "#customerTable",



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



                        title: "Customer Master",



                        action:



                            AppDataTable



                                .serverSideExportAction



                    },







                    {



                        extend: "csvHtml5",



                        text: "CSV",



                        title: "Customer Master",



                        action:



                            AppDataTable



                                .serverSideExportAction



                    },







                    {



                        extend: "excelHtml5",



                        text: "Excel",



                        title: "Customer Master",



                        action:



                            AppDataTable



                                .serverSideExportAction



                    },







                    {



                        extend: "pdfHtml5",



                        text: "PDF",



                        title: "Customer Master",



                        action:



                            AppDataTable



                                .serverSideExportAction



                    },







                    {



                        extend: "print",



                        text: "Print",



                        title: "Customer Master",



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



                            "sales_type_id",



                            $("#salesTypeFilter")



                                .val() || ""



                        );







                        params.set(



                            "line_id",



                            $("#lineFilter")



                                .val() || ""



                        );







                        params.set(



                            "status",



                            $("#statusFilter")



                                .val() || ""



                        );











                        App.api(



                            "api/customers.php?" +



                            params.toString()



                        )



                            .then(



                                function (response) {







                                    var payload =



                                        response.data || {};







                                    var summary =



                                        payload.summary || {};











                                    allowedActions =



                                        (



                                            payload.allowed_actions



                                            || []



                                        )



                                            .map(Number);











                                    AppDataTable



                                        .applyExportPermissions(



                                            table,



                                            allowedActions



                                        );











                                    $("#addCustomerButton")



                                        .prop(



                                            "hidden",



                                            !hasAction(2)



                                        );











                                    $("#kpiTotal")



                                        .text(



                                            Number(



                                                summary.total_customers



                                                || 0



                                            )



                                        );











                                    $("#kpiActive")



                                        .text(



                                            Number(



                                                summary.active_customers



                                                || 0



                                            )



                                        );











                                    $("#kpiCredit")



                                        .text(



                                            Number(



                                                summary.credit_customers



                                                || 0



                                            )



                                        );











                                    $("#kpiOpening")



                                        .text(



                                            money(



                                                summary.opening_receivable



                                            )



                                        );











                                    loadSalesTypes(



                                        payload.sales_types



                                    );











                                    loadLines(



                                        payload.lines



                                    );











                                    callback(



                                        payload.datatable



                                        || {



                                            draw: data.draw,



                                            recordsTotal: 0,



                                            recordsFiltered: 0,



                                            data: []



                                        }



                                    );











                                    setTimeout(



                                        refreshIcons,



                                        0



                                    );







                                }



                            )



                            .catch(



                                function (error) {







                                    App.showError(



                                        error,



                                        "Unable to load customers."



                                    );











                                    callback({



                                        draw: data.draw,



                                        recordsTotal: 0,



                                        recordsFiltered: 0,



                                        data: []



                                    });







                                }



                            );







                    },











                columns: [



                    {



                        data: "customer_code",



                        render: esc



                    },







                    {



                        data: "customer_name",



                        render: esc



                    },







                    {



                        data: "mobile",



                        render: esc



                    },







                    {



                        data: "sales_type_name",



                        render: esc



                    },







                    {



                        data: "line_name",



                        render: esc



                    },







                    {



                        data: null,







                        render:



                            function (row) {







                                return esc(



                                    [



                                        row.city,



                                        row.state_name



                                    ]



                                        .filter(Boolean)



                                        .join(", ")



                                );







                            }



                    },







                    {



                        data: null,







                        render:



                            function (row) {



                                return openingBalance(



                                    row



                                );



                            }



                    },
                    {data:"overall_amount",render:money},
                    {data:null,render:function(row){
                        var amount=money(row.overall_pending_amount);
                        if(Number(row.overall_available_credit||0)>0.005){
                            amount+='<div class="small text-body-secondary">Advance / Credit: '+money(row.overall_available_credit)+'</div>';
                        }
                        return amount;
                    }},







                    {



                        data: "credit_limit",



                        render: money



                    },







                    {



                        data: "status",







                        render:



                            function (value) {







                                return (



                                    Number(value) === 1



                                        ? '<span class="badge success">Active</span>'



                                        : '<span class="badge danger">Inactive</span>'



                                );







                            }



                    },







                    {



                        data: null,







                        orderable: false,







                        searchable: false,







                        render:



                            function (row) {







                                var html =



                                    '<div class="table-action-icons">';











                                html +=



                                    '<a class="table-icon-action view"' +



                                    ' href="customer-view.php?ref=' +



                                    encodeURIComponent(



                                        row.ref



                                    ) +



                                    '" title="View">' +



                                    '<i data-lucide="eye"></i>' +



                                    '</a>';











                                // Customer payment permission is independent of Customer Master edit rights.

                                if (customerPaymentAllowed && Number(row.status) === 1) {

                                    html += '<a class="table-icon-action success" href="customer-payment-form.php?customer_ref=' +

                                        encodeURIComponent(row.ref) + '" title="Receive Customer Payment">' +

                                        '<i data-lucide="wallet-cards"></i></a>';

                                }



                                if (hasAction(3)) {







                                    html +=



                                        '<a class="table-icon-action edit"' +



                                        ' href="customer-form.php?ref=' +



                                        encodeURIComponent(



                                            row.ref



                                        ) +



                                        '" title="Edit">' +



                                        '<i data-lucide="pencil"></i>' +



                                        '</a>';







                                }











                                if (



                                    Number(



                                        row.status



                                    ) === 1 &&



                                    hasAction(28)



                                ) {







                                    html +=



                                        '<button type="button"' +



                                        ' class="table-icon-action danger"' +



                                        ' data-status="0"' +



                                        ' data-ref="' +



                                        esc(row.ref) +



                                        '"' +



                                        ' title="Deactivate">' +



                                        '<i data-lucide="circle-off"></i>' +



                                        '</button>';







                                }











                                if (



                                    Number(



                                        row.status



                                    ) === 0 &&



                                    hasAction(27)



                                ) {







                                    html +=



                                        '<button type="button"' +



                                        ' class="table-icon-action success"' +



                                        ' data-status="1"' +



                                        ' data-ref="' +



                                        esc(row.ref) +



                                        '"' +



                                        ' title="Activate">' +



                                        '<i data-lucide="circle-check-big"></i>' +



                                        '</button>';







                                }











                                html += '</div>';







                                return html;







                            }



                    }



                ]



            }



        );











    $("#searchInput")



        .on(



            "input",



            function () {







                clearTimeout(



                    searchTimer



                );







                var value =



                    this.value;











                searchTimer =



                    setTimeout(



                        function () {



                            table



                                .search(value)



                                .draw();



                        },



                        250



                    );







            }



        );











    $("#salesTypeFilter,#lineFilter,#statusFilter")



        .on(



            "change",



            function () {



                table



                    .ajax



                    .reload();



            }



        );











    $("#customerTable")



        .on(



            "click",



            "[data-status]",



            async function () {







                var button =



                    this;







                try {







                    await App.api(



                        "api/customers.php",



                        {



                            method: "PATCH",







                            body: {



                                ref:



                                    button.dataset.ref,







                                status:



                                    Number(



                                        button.dataset.status



                                    )



                            }



                        }



                    );











                    showToast(



                        "Customer status updated.",



                        {



                            type: "success",



                            duration: 2



                        }



                    );











                    table



                        .ajax



                        .reload(



                            null,



                            false



                        );







                } catch (error) {







                    App.showError(



                        error,



                        "Unable to update customer status."



                    );







                }







            }



        );











    // Never infer Customer Payment permission from Customer Master rights.

    // If the module is unavailable or denied, the icon remains hidden.

    App.api('api/customer-payments.php?options=1').then(function (response) {

        customerPaymentAllowed = (response.data?.allowed_actions || []).map(Number).includes(30);

        if (customerPaymentAllowed) table.ajax.reload(null, false);

    }).catch(function () { customerPaymentAllowed = false; });



    refreshIcons();







})(jQuery);



</script>







</body>



</html>
