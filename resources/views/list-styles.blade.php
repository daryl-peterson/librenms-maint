<style>
    .maint-filter-box { margin-bottom:12px }
    .maint-filter-box summary { cursor:pointer; font-weight:600; padding:12px 0; min-height:44px }
    .maint-filter-box summary .badge[hidden] { display:none }
    .maint-counts, .maint-filters { display:grid; gap:10px; margin-bottom:16px }
    .maint-counts { grid-template-columns:repeat(4,minmax(0,1fr)) }
    .maint-counts > * { padding:9px 13px; border:1px solid #8885; border-radius:5px; border-left:3px solid var(--accent) }
    .maint-counts strong { display:block; font-size:20px }
    .maint-filters { grid-template-columns:repeat(auto-fit,minmax(145px,1fr)); align-items:end }
    .maint-filters label { margin:0; min-width:0 }
    .maint-filters .form-control { margin-top:4px; min-width:0; font-weight:400 }
    @container (max-width:1020px) { .maint-counts { grid-template-columns:repeat(2,minmax(0,1fr)) } }
    .maint-counts > button { text-align:left; color:inherit; background:transparent; overflow-wrap:anywhere }
    .maint-counts > button[aria-pressed="true"] { outline:2px solid var(--accent); outline-offset:-2px }
</style>
