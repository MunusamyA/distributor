<?php
require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Employee Form';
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
            <script src="assets/js/file-upload.js"></script>


            <div class="page-head">

                <div>

                    <h1 id="pageHeading">
                        Add Employee
                    </h1>

                    <p>
                        Maintain employee details, role, login account and documents.
                    </p>

                </div>


                <a
                    class="btn btn-outline-secondary"
                    href="employee-list.php"
                >
                    <i data-lucide="list"></i>
                    Employee List
                </a>

            </div>


            <form
                id="employeeForm"
                novalidate
                enctype="multipart/form-data"
            >

                <input
                    id="employeeRef"
                    name="ref"
                    type="hidden"
                >


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Employee Access
                            </h2>

                            <p>
                                Branch, role, employee code and account status.
                            </p>
                        </div>

                    </div>


                    <div class="card-body">

                        <div
                            class="row row-cols-1 row-cols-md-2 row-cols-xl-4 g-3"
                        >

                            <div
                                class="col"
                                id="branchField"
                            >

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="branchSelect"
                                    >
                                        Branch
                                    </label>

                                    <select
                                        class="form-select"
                                        id="branchSelect"
                                        name="branch_id"
                                        data-global-select
                                        data-placeholder="Select Branch"
                                        data-required-message="Please select a branch."
                                        required
                                    >
                                        <option value="">
                                            Select Branch
                                        </option>
                                    </select>

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="roleSelect"
                                    >
                                        Role
                                    </label>

                                    <select
                                        class="form-select"
                                        id="roleSelect"
                                        name="role_id"
                                        data-global-select
                                        data-placeholder="Select Role"
                                        data-required-message="Please select an employee role."
                                        required
                                    >
                                        <option value="">
                                            Select Role
                                        </option>
                                    </select>

                                </div>

                            </div>


                            <div class="col">
                                <div class="field">
                                    <label class="form-label" for="employeeLine">Distribution Line</label>
                                    <select class="form-select" id="employeeLine" name="line_id"
                                        data-global-select data-placeholder="Select Line" required
                                        data-required-message="Please select the employee's Line.">
                                        <option value="">Select Line</option>
                                    </select>
                                </div>
                            </div>

                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeCode"
                                    >
                                        Employee Code
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeCode"
                                        name="employee_code"
                                        type="text"
                                        maxlength="50"
                                        autocomplete="off"
                                        data-required-message="Employee code is required."
                                        required
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeStatus"
                                    >
                                        Status
                                    </label>

                                    <select
                                        class="form-select"
                                        id="employeeStatus"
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

                </div>


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Employee Details
                            </h2>

                            <p>
                                Basic employee identity and contact information.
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
                                        for="employeeName"
                                    >
                                        Employee Name
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeName"
                                        name="name"
                                        type="text"
                                        maxlength="150"
                                        autocomplete="name"
                                        data-required-message="Employee name is required."
                                        required
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeMobile"
                                    >
                                        Mobile
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeMobile"
                                        name="mobile"
                                        type="text"
                                        maxlength="10"
                                        inputmode="numeric"
                                        autocomplete="tel"
                                        data-validation="mobile"
                                        data-mobile-message="Enter a valid 10-digit employee mobile number."
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeEmail"
                                    >
                                        Email
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeEmail"
                                        name="email"
                                        type="text"
                                        maxlength="190"
                                        inputmode="email"
                                        autocomplete="email"
                                        data-validation="email"
                                        data-email-message="Enter a valid employee email address."
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeePan"
                                    >
                                        PAN
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeePan"
                                        name="pan"
                                        type="text"
                                        maxlength="10"
                                        autocomplete="off"
                                        placeholder="ABCDE1234F"
                                        data-validation="pan"
                                        data-pan-message="PAN format must be ABCDE1234F."
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="employeeAadhaar"
                                    >
                                        Aadhaar
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeAadhaar"
                                        name="aadhaar"
                                        type="text"
                                        maxlength="14"
                                        inputmode="numeric"
                                        autocomplete="off"
                                        placeholder="2345 6789 0123"
                                        data-validation="aadhaar"
                                        data-aadhaar-message="Enter a valid 12-digit Aadhaar number."
                                    >

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Login Account
                            </h2>

                            <p>
                                Username and password used by this employee to sign in.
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
                                        for="employeeUsername"
                                    >
                                        Username
                                    </label>

                                    <input
                                        class="form-control"
                                        id="employeeUsername"
                                        name="username"
                                        type="text"
                                        maxlength="100"
                                        autocomplete="username"
                                        data-required-message="Login username is required."
                                        required
                                    >

                                </div>

                            </div>


                            <div class="col">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        id="passwordLabel"
                                        for="employeePassword"
                                    >
                                        Password
                                    </label>

                                    <div class="password-wrap">

                                        <input
                                            class="form-control"
                                            id="employeePassword"
                                            name="password"
                                            type="password"
                                            autocomplete="new-password"
                                            data-validation="password"
                                            data-required-message="Login password is required."
                                            data-password-message="Use at least 8 characters with uppercase, lowercase, number and special character."
                                            required
                                        >

                                        <button
                                            class="password-toggle"
                                            type="button"
                                            data-password-toggle="employeePassword"
                                            aria-label="Show password"
                                        ></button>

                                    </div>

                                    <small
                                        class="text-body-secondary"
                                        id="passwordHelp"
                                    >
                                        Use 8+ characters with uppercase, lowercase, number and special character.
                                    </small>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <div class="card mb-3">

                    <div class="card-header">

                        <div>
                            <h2>
                                Files
                            </h2>

                            <p>
                                Employee images or supporting documents.
                            </p>
                        </div>

                    </div>


                    <div class="card-body">

                        <div class="row g-3">

                            <div class="col-12">

                                <div class="field">

                                    <label
                                        class="form-label"
                                        for="mediaFiles"
                                    >
                                        Upload Files
                                    </label>

                                    <input
                                        id="mediaFiles"
                                        name="media_files[]"
                                        type="file"
                                        multiple
                                        accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime"
                                        data-image-preview
                                    >

                                    <small class="text-body-secondary">
                                        Maximum 10 files. Images up to 10 MB; videos up to 50 MB.
                                    </small>

                                </div>

                            </div>


                            <div
                                class="col-12 d-none"
                                id="existingMediaField"
                            >

                                <div class="field">

                                    <label class="form-label">
                                        Existing Files
                                    </label>

                                    <div
                                        class="d-flex flex-wrap gap-2"
                                        id="existingMedia"
                                    ></div>

                                </div>

                            </div>

                        </div>

                    </div>

                </div>


                <div
                    class="d-flex flex-wrap justify-content-end gap-2 mb-3"
                >

                    <a
                        class="btn btn-outline-secondary"
                        href="employee-list.php"
                    >
                        Cancel
                    </a>

                    <button
                        class="btn btn-primary"
                        id="saveButton"
                        type="submit"
                    >
                        <i data-lucide="save"></i>
                        Save Employee
                    </button>

                </div>

            </form>

        </section>

        <?php require __DIR__ . '/include/footer.php'; ?>

    </main>

</div>


<script>
(function () {
    "use strict";

    var form =
        document.getElementById(
            "employeeForm"
        );

    var saveButton =
        document.getElementById(
            "saveButton"
        );

    var reference =
        new URLSearchParams(
            window.location.search
        ).get("ref") || "";

    var isLoading =
        false;


    var branchSelect =
        GlobalSelect.init(
            "#branchSelect",
            {
                placeholder:
                    "Select Branch"
            }
        );


    var roleSelect =
        GlobalSelect.init(
            "#roleSelect",
            {
                placeholder:
                    "Select Role"
            }
        );


    var employeeLineRows = [];
    var employeeLineBranchId = "";
    var canCreateEmployeeLine = false;
    var creatingEmployeeLine = false;
    var employeeLineSelect = GlobalSelect.init("#employeeLine", {
        placeholder: "Select Line",
        allowCreate: function () {
            return canCreateEmployeeLine && !creatingEmployeeLine && Boolean(employeeLineBranchId);
        },
        createLabel: function (value) {
            return '+ Add new Distribution Line "' + value + '"';
        }
    });

    var statusSelect =
        GlobalSelect.init(
            "#employeeStatus",
            {
                placeholder:
                    "Select Status"
            }
        );


    var uploader =
        FileUpload.init(
            "#mediaFiles",
            {
                multiple:
                    true,

                minFiles:
                    0,

                maxFiles:
                    10,

                minSizeMB:
                    0,

                maxSizeMB:
                    50,

                maxImageSizeMB:
                    10,

                maxVideoSizeMB:
                    50,

                allowedTypes: [
                    "jpg",
                    "jpeg",
                    "png",
                    "webp",
                    "gif",
                    "mp4",
                    "webm",
                    "mov"
                ]
            }
        );


    function optionItems(
        rows,
        valueKey,
        textBuilder
    ) {

        return (rows || [])
            .map(
                function (row) {

                    return {
                        value:
                            String(
                                row[valueKey]
                            ),

                        text:
                            textBuilder(
                                row
                            )
                    };

                }
            );

    }


    async function loadOptions(
        branchId,
        selectedRoleId,
        selectedLineId
    ) {

        var url =
            "api/employees.php?options=1";


        if (branchId) {

            url +=
                "&branch_id=" +
                encodeURIComponent(
                    branchId
                );

        }


        var result =
            await App.api(
                url
            );


        var data =
            result.data || {};


        var selectedBranch =
            branchId ||
            data.selected_branch_id ||
            "";


        branchSelect.setOptions(
            optionItems(
                data.branches,
                "id",
                function (row) {

                    return [
                        row.company_name,
                        row.branch_name
                    ]
                        .filter(Boolean)
                        .join(" — ");

                }
            ),
            selectedBranch
        );


        roleSelect.setOptions(
            optionItems(
                data.roles,
                "id",
                function (row) {
                    return (
                        row.role_name ||
                        "-"
                    );
                }
            ),
            selectedRoleId || ""
        );


        employeeLineRows = Array.isArray(data.lines) ? data.lines.slice() : [];
        employeeLineBranchId = String(selectedBranch || "");
        canCreateEmployeeLine = false;
        employeeLineSelect.setCreateEnabled(false);
        employeeLineSelect.setOptions(
            optionItems(employeeLineRows, "id", function(row) {
                return [row.line_name || "-", row.line_code || ""].filter(Boolean).join(" · ");
            }),
            selectedLineId || ""
        );

        // Line Master CREATE permission comes from the API, not from client role names.
        // A missing VIEW grant silently disables the inline Add option.
        if (employeeLineBranchId) {
            try {
                var linePermissionResult = await App.api(
                    "api/lines.php?options=1&branch_id=" + encodeURIComponent(employeeLineBranchId)
                );
                canCreateEmployeeLine = (linePermissionResult.data.allowed_actions || [])
                    .map(Number).indexOf(2) !== -1;
            } catch (permissionError) {
                canCreateEmployeeLine = false;
            }
        }
        employeeLineSelect.setCreateEnabled(canCreateEmployeeLine);

        var branchField =
            document.getElementById(
                "branchField"
            );


        if (
            Number(
                data.current_user &&
                data.current_user.role_type
                || 0
            ) !== 2
        ) {

            branchField.classList.add(
                "d-none"
            );

        } else {

            branchField.classList.remove(
                "d-none"
            );

        }


        return data;

    }


    function renderExistingMedia(
        files
    ) {

        var field =
            document.getElementById(
                "existingMediaField"
            );

        var target =
            document.getElementById(
                "existingMedia"
            );


        target.innerHTML =
            "";


        if (
            !Array.isArray(files) ||
            files.length === 0
        ) {

            field.classList.add(
                "d-none"
            );

            return;

        }


        field.classList.remove(
            "d-none"
        );


        files.forEach(
            function (file) {

                var url =
                    file.url ||
                    file.path ||
                    "";


                if (!url) {
                    return;
                }


                var link =
                    document.createElement(
                        "a"
                    );


                link.className =
                    "btn btn-sm btn-outline-secondary";

                link.href =
                    url;

                link.target =
                    "_blank";

                link.rel =
                    "noopener";

                link.textContent =
                    file.name ||
                    "View File";


                target.appendChild(
                    link
                );

            }
        );

    }


    function fillEmployee(
        employee
    ) {

        document
            .getElementById(
                "employeeRef"
            )
            .value =
                employee.ref || "";


        form.employee_code.value =
            employee.employee_code || "";

        form.name.value =
            employee.name || "";

        form.email.value =
            employee.email || "";

        form.mobile.value =
            employee.mobile || "";

        form.pan.value =
            employee.pan || "";

        form.aadhaar.value =
            employee.aadhaar || "";

        form.username.value =
            employee.username || "";


        Validation.formatField(
            form.pan
        );

        Validation.formatField(
            form.aadhaar
        );


        statusSelect.selectValue(
            String(
                Number(
                    employee.status
                ) === 0
                    ? 0
                    : 1
            )
        );


        var password =
            document.getElementById(
                "employeePassword"
            );

        var passwordLabel =
            document.getElementById(
                "passwordLabel"
            );

        var passwordHelp =
            document.getElementById(
                "passwordHelp"
            );


        password.required =
            !employee.user_id;


        if (employee.user_id) {

            passwordLabel.textContent =
                "New Password";

            passwordHelp.textContent =
                "Leave blank to keep the current password.";

        } else {

            passwordLabel.textContent =
                "Password";

            passwordHelp.textContent =
                "Password is required because this employee does not have a login account.";

        }


        renderExistingMedia(
            employee.media_files || []
        );

    }


    // Only adds a new line when the user types a name absent from the GlobalSelect options.
    // The Line API independently validates CREATE permission, branch and duplicates.
    async function createEmployeeLine(rawName) {
        var name = String(rawName || "").replace(/\s+/g, " ").trim();
        if (!name || name.length > 120 || !canCreateEmployeeLine || creatingEmployeeLine || !employeeLineBranchId) {
            if (name.length > 120) showToast("Line name must be 120 characters or fewer.", {type:"error", duration:3});
            return;
        }
        var targetBranch = employeeLineBranchId;
        creatingEmployeeLine = true;
        employeeLineSelect.setCreateEnabled(false);
        try {
            var result = await App.api("api/lines.php", {
                method: "POST",
                body: {branch_id: targetBranch, line_name: name, sort_order: 0, status: 1}
            });
            var record = result.data && result.data.record;
            if (!record || !record.id) throw new Error("Line created but no record was returned.");
            // Avoid selecting a newly created line if the administrator changed branch mid-request.
            if (employeeLineBranchId !== targetBranch) return;
            employeeLineRows = employeeLineRows.filter(function(row) {
                return String(row.id) !== String(record.id);
            });
            employeeLineRows.push(record);
            employeeLineRows.sort(function(a, b) {
                return String(a.line_name || "").localeCompare(String(b.line_name || ""));
            });
            employeeLineSelect.setOptions(
                optionItems(employeeLineRows, "id", function(row) {
                    return [row.line_name || "-", row.line_code || ""].filter(Boolean).join(" · ");
                }),
                String(record.id)
            );
            showToast(result.message || "Distribution Line created.", {type:"success", duration:3});
        } catch (error) {
            App.showError(error, "Unable to create Distribution Line.");
        } finally {
            creatingEmployeeLine = false;
            employeeLineSelect.setCreateEnabled(canCreateEmployeeLine);
        }
    }

    form.line_id.addEventListener("global-select:create", function(event) {
        createEmployeeLine(event.detail.query);
    });

    async function load() {

        if (isLoading) {
            return;
        }


        isLoading =
            true;


        try {

            if (reference) {

                document
                    .getElementById(
                        "pageHeading"
                    )
                    .textContent =
                        "Edit Employee";


                var result =
                    await App.api(
                        "api/employees.php?ref=" +
                        encodeURIComponent(
                            reference
                        )
                    );


                var employee =
                    result.data.employee;


                await loadOptions(
                    employee.branch_id,
                    employee.role_id,
                    employee.line_id
                );


                fillEmployee(
                    employee
                );


                if (
                    (result.data.allowed_actions || [])
                        .map(Number)
                        .indexOf(3) === -1
                ) {

                    saveButton.disabled =
                        true;

                }

            } else {

                await loadOptions(
                    "",
                    ""
                );


                statusSelect.selectValue(
                    "1"
                );

            }

        } catch (error) {

            App.showError(
                error,
                "Unable to load employee form."
            );

        } finally {

            isLoading =
                false;

        }

    }


    form.branch_id
        .addEventListener(
            "change",
            async function () {

                if (
                    isLoading ||
                    !form.branch_id.value
                ) {
                    return;
                }


                try {

                    await loadOptions(
                        form.branch_id.value,
                        ""
                    );

                } catch (error) {

                    App.showError(
                        error,
                        "Unable to load roles."
                    );

                }

            }
        );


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
                new FormData(
                    form
                );


            if (reference) {

                data.set(
                    "_method",
                    "PUT"
                );

            }


            saveButton.disabled =
                true;


            try {

                var result =
                    await App.api(
                        "api/employees.php",
                        {
                            method:
                                "POST",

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

                        window.location.href =
                            "employee-list.php";

                    },
                    600
                );

            } catch (error) {

                Validation.applyErrors(
                    form,
                    error.errors || {}
                );


                App.showError(
                    error,
                    "Unable to save employee."
                );


                saveButton.disabled =
                    false;

            }

        }
    );


    load();

})();
</script>


<script>
if (window.lucide) {
    window.lucide.createIcons();
}
</script>

</body>
</html>
