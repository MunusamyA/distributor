<?php



require_once __DIR__ . '/include/web-config.php';







$pageTitle = 'Customer Form';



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







    <link



        rel="stylesheet"



        href="assets/css/style.css"



    >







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



                        Add Customer



                    </h1>







                    <p>



                        Maintain customer GST, address, balance and credit terms.



                    </p>







                </div>











                <a



                    class="btn btn-outline-secondary"



                    href="customer-list.php"



                >



                    <i data-lucide="list"></i>



                    Customer List



                </a>







            </div>











            <div class="card form-card">







                <form



                    id="customerForm"



                    novalidate



                >







                    <input



                        type="hidden"



                        name="ref"



                    >











                    <div class="card-header">







                        <div>



                            <h2>



                                Basic Details



                            </h2>







                            <p>



                                Customer identity, pricing type and GST information.



                            </p>



                        </div>







                    </div>











                    <div class="card-body">







                        <div



                            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"



                        >







                            <div class="col">







                                <div class="field">







                                    <label>



                                        Customer Code



                                    </label>







                                    <input



                                        class="form-control"



                                        name="customer_code"



                                        type="text"



                                        readonly



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label class="required">



                                        Customer Name



                                    </label>







                                    <input



                                        class="form-control"



                                        name="customer_name"



                                        type="text"



                                        maxlength="150"



                                        required



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label class="required">



                                        Mobile



                                    </label>







                                    <input



                                        class="form-control"



                                        name="mobile"



                                        type="text"



                                        maxlength="10"



                                        inputmode="numeric"



                                        data-validation="mobile"



                                        required



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label>



                                        Email



                                    </label>







                                    <input



                                        class="form-control"



                                        name="email"



                                        type="text"



                                        maxlength="190"



                                        inputmode="email"



                                        data-validation="email"



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label class="required">



                                        Sales Type



                                    </label>







                                    <select



                                        class="form-select"



                                        name="sales_type_id"



                                        data-global-select



                                        data-placeholder="Select Sales Type"



                                        data-creatable-master="sales-type"



                                        required



                                    >



                                        <option value="">



                                            Select Sales Type



                                        </option>



                                    </select>







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label class="required">



                                        Line



                                    </label>







                                    <select



                                        class="form-select"



                                        name="line_id"



                                        data-global-select



                                        data-placeholder="Select Line"



                                        data-creatable-master="line"



                                        required



                                    >



                                        <option value="">



                                            Select Line



                                        </option>



                                    </select>







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label>



                                        GSTIN



                                    </label>







                                    <input



                                        class="form-control"



                                        name="gstin"



                                        type="text"



                                        maxlength="15"



                                        data-validation="gst"



                                        placeholder="33ABCDE1234F1Z5"



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label class="required">



                                        Status



                                    </label>







                                    <select



                                        class="form-select"



                                        name="status"



                                        data-global-select



                                        data-placeholder="Select Status"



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











                    <div class="card-header">







                        <div>



                            <h2>



                                Address



                            </h2>







                            <p>



                                Billing location and GST state information.



                            </p>



                        </div>







                    </div>











                    <div class="card-body">







                        <div



                            class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"



                        >







                            <div class="col">







                                <div class="field">







                                    <label>



                                        Address Line 1



                                    </label>







                                    <input



                                        class="form-control"



                                        name="address_line1"



                                        type="text"



                                        maxlength="255"



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label>



                                        Address Line 2



                                    </label>







                                    <input



                                        class="form-control"



                                        name="address_line2"



                                        type="text"



                                        maxlength="255"



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label>



                                        City



                                    </label>







                                    <input



                                        class="form-control"



                                        name="city"



                                        type="text"



                                        maxlength="100"



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label>



                                        State



                                    </label>







                                    <select
                                        class="form-select"
                                        name="state_name"
                                        data-placeholder="Select State / UT"
                                        required
                                    ><option value="">Select State / UT</option></select>







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label>



                                        State Code <span class="text-danger">*</span>



                                    </label>







                                    <input



                                        class="form-control"



                                        name="state_code"



                                        type="text"



                                        maxlength="2"
                                        readonly

                                        required



                                        inputmode="numeric"



                                        data-regex="^[0-9]{2}$"



                                        data-regex-message="State Code must contain exactly 2 digits."



                                    >







                                </div>







                            </div>











                            <div class="col">







                                <div class="field">







                                    <label>



                                        Pincode



                                    </label>







                                    <input



                                        class="form-control"



                                        name="pincode"



                                        type="text"



                                        maxlength="6"



                                        inputmode="numeric"



                                        data-validation="pincode"



                                    >







                                </div>







                            </div>







                        </div>







                    </div>











                    <div class="card-header">







                        <div>



                            <h2>



                                Credit & Opening Balance



                            </h2>







                            <p>



                                Opening receivable or advance and customer credit terms.



                            </p>



                        </div>







                    </div>











                    <div class="card-body">







                        <div



                            class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3"



                        >







                            <div class="col">







                                <div class="field">







                                    <label>



                                        Opening Balance



                                    </label>







                                    <input



                                        class="form-control"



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







                                    <label>



                                        Balance Type



                                    </label>







                                    <select



                                        class="form-select"



                                        name="opening_balance_type"



                                        data-global-select



                                        data-placeholder="Select Balance Type"



                                    >



                                        <option value="1">



                                            Receivable (Dr)



                                        </option>







                                        <option value="2">



                                            Advance (Cr)



                                        </option>



                                    </select>







                                </div>







                            </div>











                            <div class="col">
                                <div class="field">
                                    <label for="creditRestriction">Credit Restriction</label>
                                    <select class="form-select" id="creditRestriction" name="credit_restriction">
                                        <option value="1" selected>Yes</option>
                                        <option value="0">No</option>
                                    </select>
                                    <small class="text-body-secondary">No bypasses credit limit and overdue checks only.</small>
                                </div>
                            </div>

                            <div class="col">







                                <div class="field">







                                    <label>



                                        Credit Limit



                                    </label>







                                    <input



                                        class="form-control"



                                        name="credit_limit"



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







                                    <label>



                                        Credit Days



                                    </label>







                                    <input



                                        class="form-control"



                                        name="credit_days"



                                        type="text"



                                        inputmode="numeric"



                                        data-validation="integer"



                                        data-regex="^(?:[0-9]{1,3}|[1-2][0-9]{3}|3[0-5][0-9]{2}|36[0-4][0-9]|3650)$"



                                        data-regex-message="Credit Days must be between 0 and 3650."



                                        value="0"



                                    >







                                </div>







                            </div>







                        </div>







                    </div>











                    <div class="card-footer">







                        <a



                            class="btn btn-outline-secondary"



                            href="customer-list.php"



                        >



                            Cancel



                        </a>







                        <button



                            class="btn btn-primary"



                            id="saveButton"



                            type="submit"



                        >



                            <i data-lucide="save"></i>



                            Save Customer



                        </button>







                    </div>







                </form>







            </div>







        </section>







        <?php require __DIR__ . '/include/footer.php'; ?>







    </main>







</div>











<script>



(function () {



    "use strict";







    var form =



        document.getElementById(



            "customerForm"



        );







    var saveButton =



        document.getElementById(



            "saveButton"



        );







    var pageHeading =



        document.getElementById(



            "pageHeading"



        );







    var ref =



        new URLSearchParams(



            window.location.search



        ).get("ref") || "";











    var salesTypeRows = [];



    var lineRows = [];







    var canCreateSalesType = false;



    var canCreateLine = false;







    var creatingSalesType = false;



    var creatingLine = false;











    // Official GST State/UT codes. Choosing State auto-fills readonly State Code.
    var gstStates = [
        {code:"01", name:"Jammu and Kashmir"},
        {code:"02", name:"Himachal Pradesh"},
        {code:"03", name:"Punjab"},
        {code:"04", name:"Chandigarh"},
        {code:"05", name:"Uttarakhand"},
        {code:"06", name:"Haryana"},
        {code:"07", name:"Delhi"},
        {code:"08", name:"Rajasthan"},
        {code:"09", name:"Uttar Pradesh"},
        {code:"10", name:"Bihar"},
        {code:"11", name:"Sikkim"},
        {code:"12", name:"Arunachal Pradesh"},
        {code:"13", name:"Nagaland"},
        {code:"14", name:"Manipur"},
        {code:"15", name:"Mizoram"},
        {code:"16", name:"Tripura"},
        {code:"17", name:"Meghalaya"},
        {code:"18", name:"Assam"},
        {code:"19", name:"West Bengal"},
        {code:"20", name:"Jharkhand"},
        {code:"21", name:"Odisha"},
        {code:"22", name:"Chhattisgarh"},
        {code:"23", name:"Madhya Pradesh"},
        {code:"24", name:"Gujarat"},
        {code:"26", name:"Dadra and Nagar Haveli and Daman and Diu"},
        {code:"27", name:"Maharashtra"},
        {code:"29", name:"Karnataka"},
        {code:"30", name:"Goa"},
        {code:"31", name:"Lakshadweep"},
        {code:"32", name:"Kerala"},
        {code:"33", name:"Tamil Nadu"},
        {code:"34", name:"Puducherry"},
        {code:"35", name:"Andaman and Nicobar Islands"},
        {code:"36", name:"Telangana"},
        {code:"37", name:"Andhra Pradesh"},
        {code:"38", name:"Ladakh"},
        {code:"97", name:"Other Territory"},
        {code:"99", name:"Other Country"},
    ];
    var stateSelect = GlobalSelect.init(form.state_name, {placeholder:"Select State / UT"});
    stateSelect.setOptions(gstStates.map(function(s){
        return {value:s.name,text:s.name+" ("+s.code+")"};
    }), "");
    function setStateByCode(code) {
        var match=gstStates.find(function(s){return s.code===String(code||'').padStart(2,'0');});
        if (match) {
            stateSelect.selectValue(match.name);
            form.state_code.value=match.code;
        } else {
            // Unknown historical codes are kept visible, never silently replaced.
            stateSelect.selectValue("");
            form.state_code.value=code ? String(code) : "";
        }
    }
    form.state_name.addEventListener('change',function(){
        var chosen=gstStates.find(function(s){return s.name===form.state_name.value;});
        form.state_code.value=chosen ? chosen.code : "";
    });

    var salesTypeSelect =



        GlobalSelect.init(



            form.sales_type_id,



            {



                placeholder:



                    "Select Sales Type",







                allowCreate:



                    function () {



                        return (



                            canCreateSalesType &&



                            !creatingSalesType



                        );



                    },







                createLabel:



                    function (value) {



                        return (



                            '+ Add "' +



                            value +



                            '"'



                        );



                    }



            }



        );











    var lineSelect =



        GlobalSelect.init(



            form.line_id,



            {



                placeholder:



                    "Select Line",







                allowCreate:



                    function () {



                        return (



                            canCreateLine &&



                            !creatingLine



                        );



                    },







                createLabel:



                    function (value) {



                        return (



                            '+ Add new Distribution Line "' +



                            value +



                            '"'



                        );



                    }



            }



        );











    var balanceTypeSelect =



        GlobalSelect.init(



            form.opening_balance_type,



            {



                placeholder:



                    "Select Balance Type"



            }



        );











    var statusSelect =



        GlobalSelect.init(



            form.status,



            {



                placeholder:



                    "Select Status"



            }



        );







    function loadSalesTypes(



        rows,



        selectedId,



        isEdit



    ) {







        salesTypeRows =



            Array.isArray(rows)



                ? rows.slice()



                : [];











        var items =



            (rows || [])



                .filter(



                    function (row) {







                        return (



                            Number(row.status) === 1 ||



                            Number(row.id) ===



                                Number(



                                    selectedId || 0



                                ) ||



                            isEdit



                        );







                    }



                )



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



                                ),







                            disabled:



                                Number(



                                    row.status



                                ) === 0 &&



                                Number(



                                    row.id



                                ) !==



                                Number(



                                    selectedId || 0



                                )



                        };







                    }



                );











        salesTypeSelect.setOptions(



            items,



            selectedId || ""



        );







    }







    function loadLines(



        rows,



        selectedId,



        isEdit



    ) {







        lineRows =



            Array.isArray(rows)



                ? rows.slice()



                : [];











        var items =



            (rows || [])



                .filter(



                    function (row) {







                        return (



                            Number(row.status) === 1 ||



                            Number(row.id) ===



                                Number(



                                    selectedId || 0



                                ) ||



                            isEdit



                        );







                    }



                )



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



                                ),







                            disabled:



                                Number(



                                    row.status



                                ) === 0 &&



                                Number(



                                    row.id



                                ) !==



                                Number(



                                    selectedId || 0



                                )



                        };







                    }



                );











        lineSelect.setOptions(



            items,



            selectedId || ""



        );







    }







    function hasAction(



        actions,



        actionId



    ) {







        return (



            (actions || [])



                .map(Number)



                .indexOf(



                    Number(



                        actionId



                    )



                ) !== -1



        );







    }











    async function loadCreatePermissions() {







        var results =



            await Promise.allSettled(



                [



                    App.api(



                        "api/sales-types.php?options=1"



                    ),







                    App.api(



                        "api/lines.php?options=1"



                    )



                ]



            );











        if (



            results[0].status ===



            "fulfilled"



        ) {







            canCreateSalesType =



                hasAction(



                    results[0].value



                        .data



                        .allowed_actions,



                    2



                );







        }











        if (



            results[1].status ===



            "fulfilled"



        ) {







            canCreateLine =



                hasAction(



                    results[1].value



                        .data



                        .allowed_actions,



                    2



                );







        }











        salesTypeSelect



            .setCreateEnabled(



                canCreateSalesType



            );











        lineSelect



            .setCreateEnabled(



                canCreateLine



            );







    }











    function normalizeText(value) {







        return String(



            value || ""



        )



            .replace(



                /\s+/g,



                " "



            )



            .trim();







    }











    async function createSalesType(



        name



    ) {







        name =



            normalizeText(



                name



            );











        if (



            !name ||



            !canCreateSalesType ||



            creatingSalesType



        ) {



            return;



        }











        creatingSalesType =



            true;











        salesTypeSelect



            .setCreateEnabled(



                false



            );











        try {







            var response =



                await App.api(



                    "api/sales-types.php",



                    {



                        method:



                            "POST",







                        body: {



                            seller_type_name:



                                name,







                            sort_order:



                                0,







                            status:



                                1



                        }



                    }



                );











            var record =



                response.data &&



                response.data.record



                    ? response.data.record



                    : null;











            if (!record) {



                throw new Error(



                    "Sales Type was created but no record was returned."



                );



            }











            salesTypeRows =



                salesTypeRows.filter(



                    function (row) {



                        return (



                            Number(



                                row.id



                            ) !==



                            Number(



                                record.id



                            )



                        );



                    }



                );











            salesTypeRows.push(



                record



            );











            loadSalesTypes(



                salesTypeRows,



                record.id,



                true



            );











            showToast(



                response.message ||



                "Sales Type created.",



                {



                    type:



                        "success",







                    duration:



                        2



                }



            );







        } catch (error) {







            App.showError(



                error,



                "Unable to create Sales Type."



            );







        } finally {







            creatingSalesType =



                false;











            salesTypeSelect



                .setCreateEnabled(



                    canCreateSalesType



                );







        }







    }











    async function createLine(



        name



    ) {







        name =



            normalizeText(



                name



            );











        if (



            !name ||



            !canCreateLine ||



            creatingLine



        ) {



            return;



        }











        creatingLine =



            true;











        lineSelect



            .setCreateEnabled(



                false



            );











        try {







            var response =



                await App.api(



                    "api/lines.php",



                    {



                        method:



                            "POST",







                        body: {



                            line_name:



                                name,







                            sort_order:



                                0,







                            status:



                                1



                        }



                    }



                );











            var record =



                response.data &&



                response.data.record



                    ? response.data.record



                    : null;











            if (!record) {



                throw new Error(



                    "Line was created but no record was returned."



                );



            }











            lineRows =



                lineRows.filter(



                    function (row) {



                        return (



                            Number(



                                row.id



                            ) !==



                            Number(



                                record.id



                            )



                        );



                    }



                );











            lineRows.push(



                record



            );











            loadLines(



                lineRows,



                record.id,



                true



            );











            showToast(



                response.message ||



                "Line created.",



                {



                    type:



                        "success",







                    duration:



                        2



                }



            );







        } catch (error) {







            App.showError(



                error,



                "Unable to create Line."



            );







        } finally {







            creatingLine =



                false;











            lineSelect



                .setCreateEnabled(



                    canCreateLine



                );







        }







    }











    form.sales_type_id



        .addEventListener(



            "global-select:create",



            function (event) {







                createSalesType(



                    event.detail.query



                );







            }



        );











    form.line_id



        .addEventListener(



            "global-select:create",



            function (event) {







                createLine(



                    event.detail.query



                );







            }



        );











    function fillCustomer(



        customer



    ) {







        form.ref.value =



            customer.ref || "";







        [



            "customer_code",



            "customer_name",



            "mobile",



            "email",



            "gstin",



            "address_line1",



            "address_line2",



            "city",



            "state_name",



            "state_code",



            "pincode",



            "opening_balance",



            "credit_limit",



            "credit_days"



        ]



            .forEach(



                function (name) {







                    form[name].value =



                        customer[name] == null



                            ? ""



                            : customer[name];







                }



            );











        form.elements.credit_restriction.value = String(customer.credit_restriction ?? 1);
        setStateByCode(customer.state_code);

        balanceTypeSelect.selectValue(



            String(



                Number(



                    customer.opening_balance_type



                    || 1



                )



            )



        );











        statusSelect.selectValue(



            String(



                Number(



                    customer.status



                ) === 0



                    ? 0



                    : 1



            )



        );







    }



















    (async function () {







        try {







            if (ref) {







                pageHeading.textContent =



                    "Edit Customer";







                saveButton.innerHTML =



                    '<i data-lucide="save"></i> Update Customer';











                var response =



                    await App.api(



                        "api/customers.php?ref=" +



                        encodeURIComponent(ref)



                    );











                var payload =



                    response.data || {};







                var customer =



                    payload.customer || {};











                fillCustomer(



                    customer



                );











                loadSalesTypes(



                    payload.sales_types || [],



                    customer.sales_type_id,



                    true



                );











                loadLines(



                    payload.lines || [],



                    customer.line_id,



                    true



                );







            } else {







                var response =



                    await App.api(



                        "api/customers.php?options=1"



                    );











                var payload =



                    response.data || {};











                form.customer_code.value =



                    payload.next_customer_code || "";











                if (



                    payload.branch &&



                    payload.branch.state_code



                ) {



                    setStateByCode(payload.branch.state_code);



                }











                loadSalesTypes(



                    payload.sales_types || [],



                    null,



                    false



                );











                loadLines(



                    payload.lines || [],



                    null,



                    false



                );











                balanceTypeSelect.selectValue(



                    "1"



                );











                statusSelect.selectValue(



                    "1"



                );







            }











            await loadCreatePermissions();











            if (window.lucide) {



                window.lucide.createIcons();



            }







        } catch (error) {







            saveButton.disabled =



                true;











            App.showError(



                error,



                "Unable to prepare Customer form."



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



                    ).entries()



                );











            saveButton.disabled =



                true;











            try {







                var response =



                    await App.api(



                        "api/customers.php",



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



                    response.message



                    || "Customer saved.",



                    {



                        type: "success",



                        duration: 2



                    }



                );











                setTimeout(



                    function () {



                        window.location.href =



                            "customer-list.php";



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



                    "Unable to save Customer."



                );











                saveButton.disabled =



                    false;







            }







        }



    );







})();



</script>







</body>



</html>
