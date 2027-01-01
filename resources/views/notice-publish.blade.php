<dialog id="maint-review" aria-labelledby="maint-review-title" class="panel panel-default"
        style="margin:auto;width:900px;max-width:95vw;max-height:95vh;padding:16px">
    <h2 class="h4" id="maint-review-title">{{ __('Review customer update') }}</h2>
    <iframe sandbox title="{{ __('Private customer preview') }}" style="width:100%;height:55vh;border:0"></iframe>
    <p class="help-block">{{ __('Confirmation saves this notice and publishes the update immediately, even for scheduled work. Enabled notification rules may send email.') }}</p>
    <button type="button" class="btn btn-default" autofocus title="{{ __('Back to editing') }}"><i class="fa fa-pencil" aria-hidden="true"></i> {{ __('Back to editing') }}</button>
    <button type="submit" class="btn btn-primary" form="maint-editor" name="publish_token" disabled title="{{ __('Confirm and publish') }}"><i class="fa fa-bullhorn" aria-hidden="true"></i> {{ __('Confirm and publish') }}</button>
</dialog>
@push('scripts')
<script>
(() => {
    const editor = document.getElementById('maint-editor');
    const preview = document.getElementById('maint-preview');
    const review = document.getElementById('maint-review');
    const frame = review.querySelector('iframe');
    const confirm = review.querySelector('[name="publish_token"]');
    const error = document.getElementById('maint-preview-error');
    const message = document.getElementById('body-editor');
    review.querySelector('[type="button"]').onclick = () => review.close();
    review.addEventListener('close', () => {
        if (review.open) return; // Ignore a delayed close event after reopening.
        confirm.disabled = true;
        confirm.value = '';
        frame.removeAttribute('srcdoc');
    });
    const status = editor.querySelector('#status-editor');
    const options = editor.querySelector('#maint-closing');
    const privateButton = editor.querySelector('#maint-private');
    const save = editor.querySelector('#maint-save');
    const heading = review.querySelector('h2');
    const hint = review.querySelector('p');
    const defaults = [heading.textContent, hint.textContent, confirm.innerHTML, confirm.title, preview.textContent];
    const closing = () => options && status.value === 'completed';
    function syncActions() {
        const complete = closing();
        if (!options) return;
        options.hidden = options.disabled = !complete;
        document.getElementById('maint-save-help').hidden = complete;
        privateButton.hidden = !complete;
        save.hidden = save.disabled = complete;
        preview.classList.toggle('btn-primary', !complete);
        preview.classList.toggle('btn-success', complete);
        preview.textContent = complete ? @js(__('Save, Publish & Close')) : defaults[4];
        error.hidden = true;
        if (!complete) options.querySelectorAll('[type="checkbox"]').forEach(box => box.checked = false);
    }
    status.addEventListener('change', syncActions);
    syncActions();
    privateButton?.addEventListener('click', () => requestReview(true));
    preview.addEventListener('click', () => requestReview(false));
    async function requestReview(privateClose) {
        error.hidden = true;
        if (!editor.reportValidity()) return;
        const complete = closing();
        if (privateClose && !complete) return;
        if (!privateClose && !message.value.trim()) {
            error.textContent = @js(__('Enter a customer message before publishing.'));
            error.hidden = false;
            message.focus();
            return;
        }
        if (options) options.querySelector('[name="close_private"]').value = privateClose ? '1' : '0';
        const data = new FormData(editor);
        data.delete('_method');
        preview.disabled = true;
        if (privateButton) privateButton.disabled = true;
        const failed = @js(__('Could not load the preview. Check your session and try again.'));
        try {
            const response = await fetch(preview.dataset.url, {
                method: 'POST', body: data, headers: {Accept: 'application/json'}
            });
            if (response.status === 422) {
                const validation = await response.json();
                error.textContent = Object.values(validation.errors).flat().join(' ');
                error.hidden = false;
                return;
            }
            const token = response.headers.get('X-Maint-Preview');
            if (!response.ok || !token) throw new Error(failed);
            const html = await response.text();
            if (complete !== closing()) return;
            frame.hidden = privateClose;
            if (!privateClose) frame.srcdoc = html;
            heading.textContent = complete ? @js(__('Close maintenance notice?')) : defaults[0];
            hint.textContent = privateClose
                ? @js(__('Save the notice and move it to History. The customer message will be ignored and no customer email will be sent. Previously published notices will show as completed.'))
                : complete ? @js(__('Publish this final message and move the notice to History. Enabled completion emails may be sent.')) : defaults[1];
            confirm.classList.toggle('btn-success', !!complete);
            confirm.classList.toggle('btn-primary', !complete);
            if (complete) {
                confirm.textContent = privateClose ? @js(__('Confirm close without publishing')) : @js(__('Confirm, publish and close'));
                confirm.title = confirm.textContent;
            } else {
                confirm.innerHTML = defaults[2];
                confirm.title = defaults[3];
            }
            confirm.value = token;
            confirm.disabled = false;
            review.showModal();
        } catch {
            error.textContent = failed;
            error.hidden = false;
        } finally {
            preview.disabled = false;
            if (privateButton) privateButton.disabled = false;
        }
    }
})();
</script>
@endpush
