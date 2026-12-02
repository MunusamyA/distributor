<?php
/**
 * Common ERP Footer
 * ---------------------------------------------------------
 * Use this footer on all ERP pages.
 *
 * Includes:
 * - Common application footer
 * - Global AppModal host
 * - Common modal.js
 */

$footerYear = date('Y');

$footerAppName = defined('APP_NAME')
    ? (string) APP_NAME
    : 'ERP';
?>

<footer class="app-footer">

    <div class="app-footer-copy">

        &copy;
        <?= htmlspecialchars(
            $footerYear,
            ENT_QUOTES,
            'UTF-8'
        ); ?>

        <?= htmlspecialchars(
            $footerAppName,
            ENT_QUOTES,
            'UTF-8'
        ); ?>.

        All rights reserved.

    </div>


    <div class="app-footer-meta">
        Powered by Ecommer
    </div>

</footer>



<!-- =========================================================
     GLOBAL APP MODAL HOST

     IMPORTANT:
     Keep this only once on the page.

     HSN / Unit / Sales Type / other small forms
     can all use this same modal host.
     ========================================================= -->

<div
    id="appModalHost"
    class="app-modal-host"
    hidden
    aria-hidden="true"
>

    <div
        id="appModalDialog"
        class="app-modal-dialog"
        role="dialog"
        aria-modal="true"
        tabindex="-1"
    ></div>

</div>



<!-- =========================================================
     GLOBAL MODAL SCRIPT
     ========================================================= -->

<script src="assets/js/modal.js"></script>