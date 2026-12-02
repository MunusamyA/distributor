<?php

require_once __DIR__ . '/include/web-config.php';

$pageTitle = 'Sales Type Master';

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



    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">

    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.4.2/css/buttons.dataTables.min.css">



    <link rel="stylesheet" href="assets/css/style.css">

    <script src="https://unpkg.com/lucide@0.468.0/dist/umd/lucide.min.js" defer></script>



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

<script src="assets/js/validation.js"></script>



<div class="page-head">

    <div><h1>Sales Type Master</h1><p>Manage branch-wise sales types and product pricing.</p></div>

    <button class="btn btn-primary" id="addButton" type="button" hidden><i data-lucide="plus"></i>Add Sales Type</button>

</div>



<div class="row row-cols-2 row-cols-md-4 g-3 mb-3">

<div class="col">
    <div class="card h-100">
        <div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="kpi-icon blue"><i data-lucide="layers-3"></i></span><div><div class="kpi-label">Total</div><div class="kpi-value" id="kpiTotal">0</div></div>
            </div>
        </div>
    </div>
</div>

<div class="col">
    <div class="card h-100">
        <div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="kpi-icon green"><i data-lucide="circle-check-big"></i></span><div><div class="kpi-label">Active</div><div class="kpi-value" id="kpiActive">0</div></div>
            </div>
        </div>
    </div>
</div>

<div class="col">
    <div class="card h-100">
        <div class="card-body">
            <div class="d-flex align-items-center gap-3">
                <span class="kpi-icon orange"><i data-lucide="circle-off"></i></span><div><div class="kpi-label">Inactive</div><div class="kpi-value" id="kpiInactive">0</div></div>
            </div>
        </div>
    </div>
</div>

</div>

<div class="card table-card">

    <div class="card-header d-block">

        <div class="row row-cols-1 row-cols-md-2 g-3 align-items-end">

            <div class="col"><div class="field mb-0"><label>Search</label><input class="form-control" id="searchInput" type="search" placeholder="Search..."></div></div>

            <div class="col"><div class="field mb-0"><label>Status</label><select class="form-select" id="statusFilter"
 data-global-select
 data-placeholder="All Status"><option value="">All Status</option><option value="1">Active</option><option value="0">Inactive</option></select></div></div>

        </div>

    </div>

    <div class="table-scroll"><table id="masterTable" class="display data-table"><thead><tr><th>Code</th><th>Sales Type Name</th><th>Markup Type</th><th>Markup Value</th><th>Profit GST (%)</th><th>Sort Order</th><th>Status</th><th>Actions</th></tr></thead></table></div>

</div>



<?php require __DIR__ . '/modals/sales-type-modal.php'; ?>



<script>

(function () {

    "use strict";



    function initPage() {

(function($){

"use strict";

var actions=[],timer=null,form=document.querySelector("#salesTypeModal [data-master-form]");

var modalEl=document.getElementById("salesTypeModal"),modal=new bootstrap.Modal(modalEl),mode="create";

var title=modalEl.querySelector("[data-modal-title]"),save=modalEl.querySelector("[data-save-button]");

// The API requires the configurable profit markup GST percentage (not statutory GST).
if (!form.elements.namedItem("profit_gst_percent")) {
    var profitCol=document.createElement("div");
    profitCol.className="col";
    profitCol.innerHTML='<div class="field"><label class="required" for="salesMasterProfitGst">Profit GST (%)</label><input class="form-control" id="salesMasterProfitGst" name="profit_gst_percent" type="text" inputmode="decimal" value="5.00" required data-validation="decimal" data-decimal-places="2" data-required-message="Profit GST is required."><small class="text-muted">Pricing component on markup, not statutory GST.</small></div>';
    var sortCol=form.elements.namedItem("sort_order").closest(".col");
    sortCol.parentNode.insertBefore(profitCol,sortCol);
}

function has(id){return actions.map(Number).indexOf(Number(id))!==-1;}

function esc(v){return $("<div>").text(v==null?"":String(v)).html();}

function refreshIcons(){if(window.lucide)window.lucide.createIcons();}

function setSummary(s){s=s||{};$("#kpiTotal").text(Number(s.total_count||0));$("#kpiActive").text(Number(s.active_count||0));$("#kpiInactive").text(Number(s.inactive_count||0));}

var table=AppDataTable.init("#masterTable",{

    serverSide:true,searching:true,appSearch:false,pageLength:10,scrollX:false,autoWidth:false,order:[],

    buttons:[

        {extend:"copyHtml5",text:"Copy",title:"Sales Type Master",action:AppDataTable.serverSideExportAction},

        {extend:"csvHtml5",text:"CSV",title:"Sales Type Master",action:AppDataTable.serverSideExportAction},

        {extend:"excelHtml5",text:"Excel",title:"Sales Type Master",action:AppDataTable.serverSideExportAction},

        {extend:"pdfHtml5",text:"PDF",title:"Sales Type Master",action:AppDataTable.serverSideExportAction},

        {extend:"print",text:"Print",title:"Sales Type Master",action:AppDataTable.serverSideExportAction}

    ],

    ajax:function(data,cb){

        var p=new URLSearchParams();p.set("datatable","1");p.set("draw",data.draw);p.set("start",data.start);p.set("length",data.length);

        p.set("search[value]",data.search.value||"");p.set("status",$("#statusFilter").val()||"");

        App.api("api/sales-types.php?"+p.toString()).then(function(r){

            var d=r.data||{};actions=(d.allowed_actions||[]).map(Number);AppDataTable.applyExportPermissions(table,actions);setSummary(d.summary);

            $("#addButton").prop("hidden",!has(2));cb(d.datatable||{draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]});

            setTimeout(refreshIcons,0);

        }).catch(function(e){App.showError(e,"Unable to load records.");cb({draw:data.draw,recordsTotal:0,recordsFiltered:0,data:[]});});

    },

    columns:[{data:"sales_type_code",render:function(v){return esc(v);}},

{data:"seller_type_name",render:function(v){return esc(v);}},
{data:"markup_type",render:function(v){return Number(v)===2?"Fixed Amount":"Percentage (%)";}},
{data:"markup_value",render:function(v,type){return type==="display"?Number(v||0).toFixed(2):Number(v||0);}},
{data:"profit_gst_percent",render:function(v,type){return type==="display"?Number(v||0).toFixed(2):Number(v||0);}},

{data:"sort_order",render:function(v){return esc(v);}},

{data:"status",render:function(v){return Number(v)===1?'<span class="badge success">Active</span>':'<span class="badge danger">Inactive</span>';}},

{data:null,orderable:false,searchable:false,render:function(row){

        var out='<div class="table-action-icons">';

        out+='<button type="button" class="table-icon-action view" data-act="view" data-id="'+row.id+'" title="View"><i data-lucide="eye"></i></button>';

        if(has(3))out+='<button type="button" class="table-icon-action edit" data-act="edit" data-id="'+row.id+'" title="Edit"><i data-lucide="pencil"></i></button>';

        if(Number(row.status)===1&&has(28))out+='<button type="button" class="table-icon-action danger" data-act="off" data-id="'+row.id+'" title="Deactivate"><i data-lucide="circle-off"></i></button>';

        if(Number(row.status)===0&&has(27))out+='<button type="button" class="table-icon-action success" data-act="on" data-id="'+row.id+'" title="Activate"><i data-lucide="circle-check-big"></i></button>';

        return out+'</div>';

    }}]

});

$("#searchInput").on("input",function(){clearTimeout(timer);var v=this.value;timer=setTimeout(function(){table.search(v).draw();},250);});

$("#statusFilter").on("change",function(){table.ajax.reload();});

$("#addButton").on("click",async function(){

    mode="create";form.reset();form.id.value="";save.hidden=false;form.querySelectorAll("input,select").forEach(function(x){x.disabled=false;});

    title.textContent="Add Sales Type";try{var r=await App.api("api/sales-types.php?options=1");actions=(r.data.allowed_actions||actions).map(Number);form.sales_type_code.value=r.data.next_code||"";modal.show();}catch(e){App.showError(e,"Unable to prepare form.");}

});

$("#masterTable").on("click","[data-act]",async function(){

    var btn=this,id=Number(btn.dataset.id||0),act=btn.dataset.act;if(!id)return;

    if(act==="on"||act==="off"){

        var status=act==="on"?1:0;

        try{await App.api("api/sales-types.php",{method:"PATCH",body:{id:id,status:status}});showToast(status?"Activated.":"Deactivated.",{type:"success",duration:2});table.ajax.reload(null,false);}catch(e){App.showError(e,"Unable to update status.");}return;

    }

    try{

        var r=(await App.api("api/sales-types.php?id="+id)).data.record||{};form.id.value=String(r.id||"");form.sales_type_code.value=r.sales_type_code||"";form.seller_type_name.value=r.seller_type_name||"";form.markup_type.value=String(Number(r.markup_type)===2?2:1);form.markup_value.value=Number(r.markup_value||0).toFixed(2);form.profit_gst_percent.value=Number(r.profit_gst_percent??5).toFixed(2);form.status.value=String(Number(r.status)===0?0:1);form.sort_order.value=String(Number(r.sort_order||0));

        var view=act==="view";mode=view?"view":"edit";title.textContent=(view?"View ":"Edit ")+"Sales Type";

        save.hidden=view;form.querySelectorAll("input,select").forEach(function(x){x.disabled=view;});modal.show();

    }catch(e){App.showError(e,"Unable to load record.");}

});

form.addEventListener("submit",async function(ev){

    ev.preventDefault();if(mode==="view")return;Validation.clearForm(form);if(!Validation.validateForm(form))return;

    var profitRaw=form.profit_gst_percent.value.trim();
    if(!/^\d{1,3}(?:\.\d{1,2})?$/.test(profitRaw)||Number(profitRaw)>100){Validation.applyErrors(form,{profit_gst_percent:"Profit GST must be between 0 and 100 percent."});return;}
    var body={id:Number(form.id.value||0),seller_type_name:form.seller_type_name.value.trim(),markup_type:Number(form.markup_type.value),markup_value:form.markup_value.value.trim(),profit_gst_percent:profitRaw,status:Number(form.status.value||1),sort_order:Number(form.sort_order.value||0)};

    save.disabled=true;try{var r=await App.api("api/sales-types.php",{method:body.id?"PUT":"POST",body:body});showToast(r.message||"Saved.",{type:"success",duration:2});modal.hide();table.ajax.reload(null,false);}

    catch(e){Validation.applyErrors(form,e.errors||{});App.showError(e,"Unable to save record.");}finally{save.disabled=false;}

});

modalEl.addEventListener("hidden.bs.modal",function(){form.querySelectorAll("input,select").forEach(function(x){x.disabled=false;});save.hidden=false;Validation.clearForm(form);});

refreshIcons();

})(jQuery);

    }



    if (document.readyState === "loading") {

        document.addEventListener("DOMContentLoaded", initPage, { once: true });

    } else {

        initPage();

    }

})();

</script>



</section>

<?php require __DIR__ . '/include/footer.php'; ?>

</main>

</div>

<script>if(window.lucide){window.lucide.createIcons();}</script>

</body>

</html>
