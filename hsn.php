<?php

require_once __DIR__ . '/include/web-config.php';



$pageTitle = 'HSN Master';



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



    <meta

        name="viewport"

        content="width=device-width,initial-scale=1"

    >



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





    <?php foreach ($headStyles as $styleUrl): ?>

    <link

        rel="stylesheet"

        href="<?php echo web_h($styleUrl); ?>"

    >

    <?php endforeach; ?>





    <link

        rel="stylesheet"

        href="assets/css/style.css"

    >





    <script

        src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js"

        defer

    ></script>





    <?php foreach ($headScripts as $scriptUrl): ?>

    <script src="<?php echo web_h($scriptUrl); ?>"></script>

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

<script src="assets/js/validation.js"></script>





<!-- ================================================================

     PAGE HEADER

     ================================================================ -->

<div class="page-head">



    <div>



        <h1>HSN Master</h1>



        <p>

            Manage HSN codes and their GST percentages.

        </p>



    </div>





    <button

        class="btn btn-primary"

        id="addHsnButton"

        type="button"

        style="display:none"

    >

        <i data-lucide="plus"></i>

        Add HSN

    </button>



</div>





<!-- ================================================================

     SUMMARY

     ================================================================ -->

<div class="kpi-grid">



    <article class="card kpi-card">



        <span class="kpi-icon blue">

            <i data-lucide="receipt-text"></i>

        </span>



        <div>

            <div class="kpi-label">

                Total HSN

            </div>



            <div

                class="kpi-value"

                id="kpiTotal"

            >

                0

            </div>

        </div>



    </article>





    <article class="card kpi-card">



        <span class="kpi-icon green">

            <i data-lucide="circle-check-big"></i>

        </span>



        <div>

            <div class="kpi-label">

                Active HSN

            </div>



            <div

                class="kpi-value"

                id="kpiActive"

            >

                0

            </div>

        </div>



    </article>





    <article class="card kpi-card">



        <span class="kpi-icon orange">

            <i data-lucide="circle-off"></i>

        </span>



        <div>

            <div class="kpi-label">

                Inactive HSN

            </div>



            <div

                class="kpi-value"

                id="kpiInactive"

            >

                0

            </div>

        </div>



    </article>





    <article class="card kpi-card">



        <span class="kpi-icon teal">

            <i data-lucide="percent"></i>

        </span>



        <div>

            <div class="kpi-label">

                GST Slabs

            </div>



            <div

                class="kpi-value"

                id="kpiGstSlabs"

            >

                0

            </div>

        </div>



    </article>



</div>





<!-- ================================================================

     FILTER + TABLE

     ================================================================ -->

<div class="card table-card">



    <div class="card-header filter-toolbar d-block">



        <div

            class="row

                   row-cols-1

                   row-cols-md-2

                   row-cols-xl-3

                   g-3

                   align-items-end"

        >



            <div class="col">



                <div class="field mb-0">



                    <label

                        class="form-label"

                        for="hsnSearch"

                    >

                        Search

                    </label>



                    <input

                        id="hsnSearch"

                        class="form-control"

                        type="search"

                        autocomplete="off"

                        placeholder="HSN code or description..."

                    >



                </div>



            </div>





            <div class="col">



                <div class="field mb-0">



                    <label

                        class="form-label"

                        for="gstRateFilter"

                    >

                        GST Rate

                    </label>



                    <select

                        id="gstRateFilter"

                        class="form-select"

                    >

                        <option value="">

                            All GST Rates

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

                        id="statusFilter"

                        class="form-select"

                    
 data-global-select
 data-placeholder="All Status">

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

            id="hsnTable"

            class="display data-table"

            style="width:100%"

        >



            <thead>



                <tr>

                    <th>HSN Code</th>

                    <th>Description</th>

                    <th>GST %</th>

                    <th>Status</th>

                    <th>Actions</th>

                </tr>



            </thead>



        </table>



    </div>



</div>





<!-- Reusable modal kept in separate folder -->

<?php require __DIR__ . '/modals/hsn-modal.php'; ?>





<script>

document.addEventListener(

    "DOMContentLoaded",

    function () {



        "use strict";





        if (

            !window.jQuery

            || !window.AppDataTable

            || !AppDataTable.ensureAvailable()

        ) {

            return;

        }





        var $ = window.jQuery;



        var allowed = [];



        var searchTimer = null;



        var gstRatesLoaded = false;





        var addButton =

            document.getElementById(

                "addHsnButton"

            );



        var searchField =

            document.getElementById(

                "hsnSearch"

            );



        var gstFilter =

            document.getElementById(

                "gstRateFilter"

            );



        var statusFilter =

            document.getElementById(

                "statusFilter"

            );





        var modalElement =

            document.getElementById(

                "hsnModal"

            );



        var modal =

            bootstrap.Modal.getOrCreateInstance(

                modalElement,

                {

                    backdrop: "static",

                    keyboard: true

                }

            );





        var form =

            document.getElementById(

                "hsnForm"

            );



        var modalTitle =

            document.getElementById(

                "hsnModalTitle"

            );



        var modalSubtitle =

            document.getElementById(

                "hsnModalSubtitle"

            );



        var saveButton =

            document.getElementById(

                "hsnSaveButton"

            );





        var modalMode =

            "add";





        function has(actionId) {



            return (

                allowed

                    .map(Number)

                    .indexOf(

                        Number(actionId)

                    )

                !== -1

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





        function formatRate(value) {



            return Number(

                value || 0

            ).toFixed(2);



        }





        function setSummary(summary) {



            summary =

                summary || {};





            document.getElementById(

                "kpiTotal"

            ).textContent =

                Number(

                    summary.total_hsn || 0

                ).toLocaleString("en-IN");





            document.getElementById(

                "kpiActive"

            ).textContent =

                Number(

                    summary.active_hsn || 0

                ).toLocaleString("en-IN");





            document.getElementById(

                "kpiInactive"

            ).textContent =

                Number(

                    summary.inactive_hsn || 0

                ).toLocaleString("en-IN");





            document.getElementById(

                "kpiGstSlabs"

            ).textContent =

                Number(

                    summary.gst_slabs || 0

                ).toLocaleString("en-IN");



        }





        function fillGstRates(rows) {



            if (gstRatesLoaded) {

                return;

            }





            gstRatesLoaded = true;





            (rows || []).forEach(

                function (rate) {



                    var option =

                        document.createElement(

                            "option"

                        );



                    option.value =

                        Number(rate)

                            .toFixed(2);



                    option.textContent =

                        Number(rate)

                            .toFixed(2)

                        + "%";



                    gstFilter.appendChild(

                        option

                    );



                }

            );



        }





        function resetForm() {



            form.reset();



            form.elements.id.value = "";



            form.elements.gst_rate.value =

                "0.00";



            form.elements.status.value =

                "1";





            if (window.Validation) {

                Validation.clearForm(form);

            }



        }





        function setReadOnly(readOnly) {



            Array.prototype.forEach.call(

                form.querySelectorAll(

                    "input, select, textarea"

                ),

                function (field) {



                    if (

                        field.type === "hidden"

                    ) {

                        return;

                    }



                    field.disabled =

                        Boolean(readOnly);



                }

            );



        }





        function setStatusPermission(

            currentStatus

        ) {



            var status =

                form.elements.status;





            if (modalMode === "view") {



                status.disabled = true;

                return;



            }





            if (modalMode === "add") {



                status.disabled = false;

                return;



            }





            /*

             * Active -> needs Deactivate permission.

             * Inactive -> needs Activate permission.

             */

            status.disabled =

                Number(currentStatus) === 1

                    ? !has(28)

                    : !has(27);



        }





        function fillForm(record) {



            record =

                record || {};





            form.elements.id.value =

                record.id || "";





            form.elements.hsn_code.value =

                record.hsn_code || "";





            form.elements.description.value =

                record.description || "";





            form.elements.gst_rate.value =

                formatRate(

                    record.gst_rate

                );





            form.elements.status.value =

                Number(record.status) === 0

                    ? "0"

                    : "1";





            setStatusPermission(

                record.status

            );



        }





        async function openModal(

            mode,

            id

        ) {



            modalMode =

                mode;





            resetForm();



            setReadOnly(false);



            saveButton.style.display =

                "inline-flex";





            if (mode === "add") {



                modalTitle.textContent =

                    "Add HSN";



                modalSubtitle.textContent =

                    "Create a new HSN code.";



                saveButton.textContent =

                    "Save HSN";



                setStatusPermission(1);



                modal.show();



                return;



            }





            try {



                var result =

                    await App.api(

                        "api/hsn.php?id=" +

                        encodeURIComponent(

                            Number(id)

                        )

                    );





                fillForm(

                    result.data.hsn || {}

                );





                if (mode === "view") {



                    modalTitle.textContent =

                        "View HSN";



                    modalSubtitle.textContent =

                        "HSN details are read-only.";



                    setReadOnly(true);



                    saveButton.style.display =

                        "none";



                } else {



                    modalTitle.textContent =

                        "Edit HSN";



                    modalSubtitle.textContent =

                        "Update HSN details.";



                    saveButton.textContent =

                        "Update HSN";



                }





                modal.show();





            } catch (error) {



                App.showError(

                    error,

                    "Unable to load HSN record."

                );



            }



        }





        async function changeStatus(row) {



            var nextStatus =

                Number(row.status) === 1

                    ? 0

                    : 1;





            try {



                var result =

                    await App.api(

                        "api/hsn.php",

                        {

                            method: "PATCH",



                            body: {

                                id:

                                    Number(

                                        row.id

                                    ),



                                status:

                                    nextStatus

                            }

                        }

                    );





                showToast(

                    result.message,

                    {

                        type: "success",

                        duration: 2

                    }

                );





                table.ajax.reload(

                    null,

                    false

                );





            } catch (error) {



                App.showError(

                    error,

                    "Unable to change HSN status."

                );



            }



        }





        var table =

            AppDataTable.init(

                "#hsnTable",

                {



                    serverSide: true,



                    searching: true,



                    searchDelay: 300,



                    appSearch: false,



                    appLoaderText:

                        "Loading HSN records...",



                    pageLength: 10,



                    lengthMenu: [

                        [10,25,50,100],

                        [10,25,50,100]

                    ],



                    order: [

                        [0, "asc"]

                    ],



                    scrollX: false,



                    autoWidth: false,





                    buttons: [



                        {

                            extend:

                                "copyHtml5",



                            text:

                                "Copy",



                            title:

                                "HSN Master",



                            action:

                                AppDataTable

                                    .serverSideExportAction,



                            exportOptions: {

                                columns:

                                    [0,1,2,3]

                            }

                        },



                        {

                            extend:

                                "csvHtml5",



                            text:

                                "CSV",



                            title:

                                "HSN Master",



                            action:

                                AppDataTable

                                    .serverSideExportAction,



                            exportOptions: {

                                columns:

                                    [0,1,2,3]

                            }

                        },



                        {

                            extend:

                                "excelHtml5",



                            text:

                                "Excel",



                            title:

                                "HSN Master",



                            action:

                                AppDataTable

                                    .serverSideExportAction,



                            exportOptions: {

                                columns:

                                    [0,1,2,3]

                            }

                        },



                        {

                            extend:

                                "pdfHtml5",



                            text:

                                "PDF",



                            title:

                                "HSN Master",



                            action:

                                AppDataTable

                                    .serverSideExportAction,



                            exportOptions: {

                                columns:

                                    [0,1,2,3]

                            }

                        },



                        {

                            extend:

                                "print",



                            text:

                                "Print",



                            title:

                                "HSN Master",



                            action:

                                AppDataTable

                                    .serverSideExportAction,



                            exportOptions: {

                                columns:

                                    [0,1,2,3]

                            }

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





                            if (

                                gstFilter.value !== ""

                            ) {



                                params.set(

                                    "gst_rate",

                                    gstFilter.value

                                );



                            }





                            if (

                                statusFilter.value !== ""

                            ) {



                                params.set(

                                    "status",

                                    statusFilter.value

                                );



                            }





                            if (

                                data.order

                                && data.order[0]

                            ) {



                                params.set(

                                    "order[0][column]",

                                    data.order[0].column

                                );



                                params.set(

                                    "order[0][dir]",

                                    data.order[0].dir

                                );



                            }





                            return App.api(

                                "api/hsn.php?" +

                                params.toString()

                            )

                            .then(

                                function (result) {



                                    allowed =

                                        (

                                            result.data

                                                .allowed_actions

                                            || []

                                        )

                                        .map(Number);





                                    addButton.style.display =

                                        has(2)

                                            ? "inline-flex"

                                            : "none";





                                    AppDataTable

                                        .applyExportPermissions(

                                            table,

                                            allowed

                                        );





                                    fillGstRates(

                                        result.data

                                            .filter_gst_rates

                                        || []

                                    );





                                    setSummary(

                                        result.data.summary

                                    );





                                    callback(

                                        result.data.datatable

                                    );



                                }

                            )

                            .catch(

                                function (error) {



                                    setSummary({});



                                    App.showError(

                                        error,

                                        "Unable to load HSN records."

                                    );





                                    callback({

                                        draw:

                                            data.draw,



                                        recordsTotal:

                                            0,



                                        recordsFiltered:

                                            0,



                                        data:

                                            []

                                    });



                                }

                            );



                        },





                    columns: [



                        {

                            data:

                                "hsn_code",



                            render:

                                function (value) {



                                    return (

                                        '<strong>' +

                                        esc(value) +

                                        '</strong>'

                                    );



                                }

                        },





                        {

                            data:

                                "description",



                            render:

                                function (value) {



                                    return (

                                        esc(value)

                                        || '<span class="muted">—</span>'

                                    );



                                }

                        },





                        {

                            data:

                                "gst_rate",



                            className:

                                "text-end",



                            render:

                                function (value) {



                                    return (

                                        formatRate(value)

                                        + "%"

                                    );



                                }

                        },





                        {

                            data:

                                "status",



                            render:

                                function (value) {



                                    return (

                                        Number(value) === 1



                                            ? '<span class="dt-status active">Active</span>'



                                            : '<span class="dt-status inactive">Inactive</span>'

                                    );



                                }

                        },





                        {

                            data:

                                null,



                            orderable:

                                false,



                            searchable:

                                false,



                            className:

                                "table-action-icons",



                            render:

                                function (

                                    data,

                                    type,

                                    row

                                ) {



                                    var html =

                                        "";





                                    if (has(1)) {



                                        html +=

                                            '<button ' +

                                            'type="button" ' +

                                            'class="table-icon-action view js-hsn-view" ' +

                                            'data-id="' +

                                            Number(row.id) +

                                            '" ' +

                                            'title="View HSN" ' +

                                            'aria-label="View HSN">' +

                                            '<i data-lucide="eye"></i>' +

                                            '</button>';



                                    }





                                    if (has(3)) {



                                        html +=

                                            '<button ' +

                                            'type="button" ' +

                                            'class="table-icon-action edit js-hsn-edit" ' +

                                            'data-id="' +

                                            Number(row.id) +

                                            '" ' +

                                            'title="Edit HSN" ' +

                                            'aria-label="Edit HSN">' +

                                            '<i data-lucide="pencil"></i>' +

                                            '</button>';



                                    }





                                    if (

                                        Number(row.status) === 1

                                        && has(28)

                                    ) {



                                        html +=

                                            '<button ' +

                                            'type="button" ' +

                                            'class="table-icon-action danger js-hsn-status" ' +

                                            'data-id="' +

                                            Number(row.id) +

                                            '" ' +

                                            'data-status="1" ' +

                                            'title="Deactivate HSN" ' +

                                            'aria-label="Deactivate HSN">' +

                                            '<i data-lucide="circle-off"></i>' +

                                            '</button>';



                                    }





                                    if (

                                        Number(row.status) === 0

                                        && has(27)

                                    ) {



                                        html +=

                                            '<button ' +

                                            'type="button" ' +

                                            'class="table-icon-action success js-hsn-status" ' +

                                            'data-id="' +

                                            Number(row.id) +

                                            '" ' +

                                            'data-status="0" ' +

                                            'title="Activate HSN" ' +

                                            'aria-label="Activate HSN">' +

                                            '<i data-lucide="circle-check-big"></i>' +

                                            '</button>';



                                    }





                                    return html;



                                }

                        }



                    ]



                }

            );





        /*

         * AppDataTable creates its own search row.

         * This page uses the Bootstrap filter card above.

         */

        if (

            table

            && table._appControls

            && table._appControls.searchRow

        ) {

            table._appControls

                .searchRow

                .hidden = true;

        }





        searchField.addEventListener(

            "input",

            function () {



                window.clearTimeout(

                    searchTimer

                );





                searchTimer =

                    window.setTimeout(

                        function () {



                            table

                                .search(

                                    searchField.value

                                    || ""

                                )

                                .draw();



                        },

                        300

                    );



            }

        );





        gstFilter.addEventListener(

            "change",

            function () {



                table.ajax.reload();



            }

        );





        statusFilter.addEventListener(

            "change",

            function () {



                table.ajax.reload();



            }

        );





        addButton.addEventListener(

            "click",

            function () {



                openModal(

                    "add",

                    0

                );



            }

        );





        document.addEventListener(

            "click",

            function (event) {



                var viewButton =

                    event.target.closest(

                        ".js-hsn-view"

                    );





                if (viewButton) {



                    openModal(

                        "view",

                        Number(

                            viewButton.dataset.id

                        )

                    );



                    return;

                }





                var editButton =

                    event.target.closest(

                        ".js-hsn-edit"

                    );





                if (editButton) {



                    openModal(

                        "edit",

                        Number(

                            editButton.dataset.id

                        )

                    );



                    return;

                }





                var statusButton =

                    event.target.closest(

                        ".js-hsn-status"

                    );





                if (statusButton) {



                    changeStatus({

                        id:

                            Number(

                                statusButton.dataset.id

                            ),



                        status:

                            Number(

                                statusButton.dataset.status

                            )

                    });



                }



            }

        );





        form.addEventListener(

            "submit",

            async function (event) {



                event.preventDefault();





                if (modalMode === "view") {

                    return;

                }





                if (window.Validation) {



                    Validation.clearForm(

                        form

                    );





                    if (

                        !Validation

                            .validateForm(form)

                    ) {

                        return;

                    }



                }





                var id =

                    Number(

                        form.elements.id.value

                        || 0

                    );





                var body = {



                    id:

                        id || undefined,



                    hsn_code:

                        form.elements

                            .hsn_code

                            .value

                            .trim(),



                    description:

                        form.elements

                            .description

                            .value

                            .trim(),



                    gst_rate:

                        Number(

                            form.elements

                                .gst_rate

                                .value

                            || 0

                        ),



                    status:

                        Number(

                            form.elements

                                .status

                                .value

                        )



                };





                saveButton.disabled =

                    true;





                try {



                    var result =

                        await App.api(

                            "api/hsn.php",

                            {

                                method:

                                    id

                                        ? "PUT"

                                        : "POST",



                                body:

                                    body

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





                    modal.hide();





                    table.ajax.reload(

                        null,

                        false

                    );





                } catch (error) {



                    var applied =

                        false;





                    if (

                        window.Validation

                        && error

                        && error.errors

                    ) {



                        applied =

                            Validation

                                .applyErrors(

                                    form,

                                    error.errors

                                );



                    }





                    if (!applied) {



                        App.showError(

                            error,

                            "Unable to save HSN record."

                        );



                    }





                } finally {



                    saveButton.disabled =

                        false;



                }



            }

        );





        modalElement.addEventListener(

            "hidden.bs.modal",

            function () {



                resetForm();



                setReadOnly(false);



                saveButton.style.display =

                    "inline-flex";



                modalMode =

                    "add";



            }

        );





        if (window.lucide) {

            window.lucide.createIcons();

        }



    }

);

</script>





</section>





<?php require __DIR__ . '/include/footer.php'; ?>





</main>



</div>



</body>



</html>
