<?php

require_once __DIR__ . '/include/web-config.php';



$pageTitle = 'Customer View';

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





            <div class="page-head">



                <div>



                    <h1>

                        Customer View

                    </h1>



                    <p>

                        View customer profile, address and credit details.

                    </p>



                </div>





                <div class="buttons">



                    <a

                        class="btn btn-outline-secondary"

                        href="customer-list.php"

                    >

                        <i data-lucide="list"></i>

                        Customer List

                    </a>





                    <a

                        class="btn btn-primary"

                        id="editLink"

                        href="#"

                        hidden

                    >

                        <i data-lucide="pencil"></i>

                        Edit Customer

                    </a>



                </div>



            </div>





            <div class="card">



                <div class="card-header">



                    <div>



                        <h2 id="customerTitle">

                            Customer

                        </h2>



                        <p id="customerCode">

                            —

                        </p>



                    </div>



                    <span

                        id="customerStatus"

                        class="badge"

                    >

                        —

                    </span>



                </div>





                <div class="card-body">



                    <div

                        id="basicDetails"

                        class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"

                    ></div>



                </div>





                <div class="card-header" id="addressHeader">



                    <div>

                        <h2>

                            Address

                        </h2>



                        <p>

                            Customer billing location.

                        </p>

                    </div>



                </div>





                <div class="card-body" id="addressBody">



                    <div

                        id="addressDetails"

                        class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3"

                    ></div>



                </div>





                <div class="card-header">



                    <div>

                        <h2>

                            Credit & Opening Balance

                        </h2>



                        <p>

                            Customer balance and credit terms.

                        </p>

                    </div>



                </div>





                <div class="card-body">



                    <div

                        id="creditDetails"

                        class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3"

                    ></div>



                </div>



            </div>



        </section>



        <?php require __DIR__ . '/include/footer.php'; ?>



    </main>



</div>





<script>

(function () {

    "use strict";



    var ref =

        new URLSearchParams(

            window.location.search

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





    function hasValue(value) {

        return !(
            value == null ||
            String(value).trim() === ""
        );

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
                            hasValue(value)
                                ? value
                                : "-"
                        ) +
                    '</div>' +
                '</div>' +
            '</div>'
        );

    }


    function optionalItem(
        label,
        value
    ) {

        if (!hasValue(value)) {
            return "";
        }

        return item(
            label,
            value
        );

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





    (async function () {



        if (!ref) {



            App.showError(

                null,

                "Customer reference is required."

            );



            return;

        }





        try {



            var response =

                await App.api(

                    "api/customers.php?ref=" +

                    encodeURIComponent(ref)

                );





            var payload =

                response.data || {};



            var customer =

                payload.customer || {};



            var actions =

                (

                    payload.allowed_actions || []

                )

                    .map(Number);





            document

                .getElementById(

                    "customerTitle"

                )

                .textContent =

                    customer.customer_name

                    || "Customer";





            document

                .getElementById(

                    "customerCode"

                )

                .textContent =

                    customer.customer_code

                    || "";





            var status =

                document.getElementById(

                    "customerStatus"

                );





            if (

                Number(

                    customer.status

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

                    "customer-form.php?ref=" +

                    encodeURIComponent(

                        ref

                    );



                edit.hidden =

                    false;



            }





            document

                .getElementById(

                    "basicDetails"

                )

                .innerHTML =



                    item(

                        "Customer Code",

                        customer.customer_code

                    ) +



                    item(

                        "Customer Name",

                        customer.customer_name

                    ) +



                    item(

                        "Mobile",

                        customer.mobile

                    ) +



                    optionalItem(

                        "Email",

                        customer.email

                    ) +



                    item(

                        "Sales Type",

                        customer.sales_type_name

                    ) +



                    item(

                        "Line",

                        customer.line_name

                    ) +



                    optionalItem(

                        "GSTIN",

                        customer.gstin

                    );





            var addressHtml =

                    optionalItem(

                        "Address Line 1",

                        customer.address_line1

                    ) +

                    optionalItem(

                        "Address Line 2",

                        customer.address_line2

                    ) +

                    optionalItem(

                        "City",

                        customer.city

                    ) +

                    optionalItem(

                        "State",

                        customer.state_name

                    ) +

                    optionalItem(

                        "State Code",

                        customer.state_code

                    ) +

                    optionalItem(

                        "Pincode",

                        customer.pincode

                    );


            document
                .getElementById(
                    "addressDetails"
                )
                .innerHTML =
                    addressHtml;


            document
                .getElementById(
                    "addressHeader"
                )
                .hidden =
                    addressHtml === "";


            document
                .getElementById(
                    "addressBody"
                )
                .hidden =
                    addressHtml === "";


            document

                .getElementById(

                    "creditDetails"

                )

                .innerHTML =



                    item(

                        "Opening Balance",

                        money(

                            customer.opening_balance

                        )

                    ) +



                    (
                        Number(
                            customer.opening_balance || 0
                        ) > 0

                            ? item(

                                "Balance Type",

                                Number(
                                    customer.opening_balance_type
                                ) === 2
                                    ? "Advance (Cr)"
                                    : "Receivable (Dr)"

                            )

                            : ""
                    ) +



                    item("Credit Restriction", Number(customer.credit_restriction ?? 1) === 0 ? "No" : "Yes") +

                    item(

                        "Credit Limit",

                        money(

                            customer.credit_limit

                        )

                    ) +



                    item(

                        "Credit Days",

                        String(

                            Number(

                                customer.credit_days

                                || 0

                            )

                        )

                    );





            if (window.lucide) {

                window.lucide.createIcons();

            }



        } catch (error) {



            App.showError(

                error,

                "Unable to load Customer."

            );



        }



    })();



})();

</script>



</body>

</html>
