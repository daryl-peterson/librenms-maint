<style>
    .maint-editor-panel { container-type:inline-size }
    @container (max-width:900px) {
        .maint-editor-panel .panel-body { overflow-wrap:anywhere }
        .maint-editor-panel :is(fieldset,.form-group,select) { min-width:0 }
        .maint-editor-panel :is(.form-control,select):not(.select2-hidden-accessible) {
            min-height:44px; max-width:100%; font-size:16px; scroll-margin:90px 0 160px;
        }
        .maint-editor-panel .form-control + label { margin-top:12px }
        .maint-editor-panel .select2-container { max-width:100%; min-width:0 }
        .maint-editor-panel .select2-selection { min-height:44px; height:auto }
        .maint-editor-panel .select2-selection__choice { max-width:100%; white-space:normal; overflow-wrap:anywhere }
        .maint-editor-panel .select2-selection__rendered { white-space:normal; overflow-wrap:anywhere }
        .maint-editor-panel .btn:not([hidden]) {
            display:inline-flex; gap:5px; justify-content:center; align-items:center;
            min-height:44px; min-width:44px; max-width:100%; white-space:normal;
        }
        .maint-editor-panel .pull-right { float:none !important; display:block; margin-bottom:10px }
        .maint-editor-panel summary { min-height:44px; padding:12px 0 }
        .maint-editor-panel .label { white-space:normal }
        .maint-editor-panel .checkbox label { padding-left:28px }
        .maint-editor-panel .checkbox input { width:20px; height:20px; margin:0 0 0 -28px }
        .maint-editor-panel .maint-actions {
            display:flex; flex-wrap:wrap; gap:6px; background:var(--maint-surface,#fff);
            padding:8px 0 max(8px,env(safe-area-inset-bottom)); margin-top:12px; border-top:1px solid #8795a766;
        }
        .maint-editor-panel .maint-actions .btn { flex:1 1 auto; margin-top:0 !important }
        .maint-editor-panel .maint-actions p { flex-basis:100%; margin:0 }
        .maint-editor-panel dialog { overflow:auto }
        .maint-editor-panel .maint-check { display:flex; flex-wrap:wrap; gap:6px; padding:10px; border:1px solid #8795a766; border-radius:6px }
        .maint-check > span { order:-1; flex-basis:100%; font-weight:600 }
        .maint-check > select { flex:1 1 100% }
        .maint-check .btn { flex:auto }
        .maint-progress .panel-body > form { padding:12px 0; border-top:1px solid #8795a766 }
        .maint-progress .panel-body > form > .btn { width:100%; margin-bottom:6px }
        .maint-progress .maint-actions .btn { flex:1 1 140px }
    }
    @media (max-width:991px) and (min-height:560px) {
        @container (max-width:900px) {
            .maint-editor-panel:not(.maint-progress) .maint-actions { position:sticky; bottom:0; z-index:10 }
        }
    }
    @container (max-width:480px) {
        .maint-editor-panel [role="group"] > input[type=date] { flex-basis:100% !important }
        .maint-editor-panel [role="group"] > select { flex:1 }
    }
</style>
