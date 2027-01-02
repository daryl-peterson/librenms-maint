<style>
    @media (max-width:900px), (pointer:coarse) {
        .maint-phone { display:inline-block; padding:11px 0; min-height:44px; overflow-wrap:anywhere }
    }
    .dark :is(.panel:has(.maint-navigation),.maint-widget) {
        --maint-surface:#2e3338;
        color-scheme:dark;
    }
    .dark :is(.panel:has(.maint-navigation),.maint-widget) :is(.text-muted,.help-block) { color:#b9c7d5 }
    .dark :is(.panel:has(.maint-navigation),.maint-widget) :is(.text-primary,.btn-link,a:not(.btn,[aria-current])) { color:#8ecbff }
    .dark :is(.panel:has(.maint-navigation),.maint-widget) .text-warning { color:#ffcc80 }
    .dark :is(.panel:has(.maint-navigation),.maint-widget) .text-danger { color:#ffa2a2 }
    .dark .maint-month-index button:not([aria-pressed="true"]) { color:inherit }
    .dark .maint-mobile-nav summary span { color:#8ecbff }
    .dark .maint-mobile-nav a[aria-current] { background:#235f93 }
    .dark :is(.maint-mobile-nav a,.maint-mobile-group,.maint-counts > *,.maint-widget li) { border-color:#68798a }
    .dark .maint-counts > * { border-left-color:var(--accent) }
    .dark .maint-counts i { filter:brightness(1.6) }
</style>
