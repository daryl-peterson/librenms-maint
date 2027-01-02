<style>
    .maint-settings { container-type:inline-size }
    .maint-settings .recipient { display:none }
    @container (max-width:820px) {
        .maint-settings .panel-body { overflow-wrap:anywhere }
        .maint-settings .label { white-space:normal; line-height:1.4 }
        .maint-settings .form-inline, .maint-settings .settings-buttons { display:grid; grid-template-columns:minmax(0,1fr); gap:8px }
        .maint-settings .form-inline label { margin:0 }
        .maint-settings .form-control {
            width:100%; max-width:100%; min-width:0; min-height:44px; font-size:16px; font-weight:400;
        }
        .maint-settings .form-control + label { margin-top:12px }
        .maint-settings .btn, .maint-settings .form-inline a, .maint-settings > a {
            display:inline-flex; align-items:center; justify-content:center; gap:6px; max-width:100%;
            min-height:44px; min-width:44px; font-size:14px; white-space:normal;
        }
        .maint-settings > a { padding:0 15px }
        .maint-settings summary { padding:12px 0; min-height:44px }
        .maint-settings input[type=checkbox] { width:20px; height:20px; vertical-align:middle; margin-top:0 }
        .maint-settings .checkbox label { padding-left:28px }
        .maint-settings .checkbox input { margin-left:-28px }
        .maint-settings input[type=file] { max-width:100%; min-height:44px }
        .maint-settings input[type=color] { min-width:44px; min-height:44px }
        .maint-settings fieldset { min-width:0 }
        .maint-settings .table-responsive { overflow:visible; border:0 }
        .maint-settings > .table-responsive { width:auto; margin:0 15px }
        .maint-settings :is(table,tbody,tr,td,th) { display:block; width:100% }
        .maint-settings thead { display:none }
        .maint-settings tbody tr {
            border:1px solid #8795a766; border-radius:6px; background:transparent; margin-bottom:12px;
        }
        .maint-settings .table > tbody > tr > :is(td,th) {
            padding:9px 10px; white-space:normal; overflow-wrap:anywhere; border-color:#8795a744;
        }
        .maint-settings tbody tr > :first-child { background:#337ab712; border:0; font-weight:600 }
        .maint-settings td[data-label] { display:grid; grid-template-columns:36% minmax(0,1fr); gap:6px }
        .maint-settings td[data-label]::before { content:attr(data-label); font-size:13px; font-weight:600 }
        .maint-settings .unavailable { display:block; text-align:center; line-height:44px }
        .maint-settings .recipient { display:inline }
        .maint-settings .notification-events tbody tr { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)) }
        .maint-settings .notification-events td:first-child { grid-column:1/-1 }
        .maint-settings .notification-events td + td { padding:0 }
        .maint-settings .notification-events label {
            display:flex; align-items:center; justify-content:center; flex-wrap:wrap;
            min-height:44px; gap:6px; cursor:pointer; margin:0; font-size:13px;
        }
    }
</style>
