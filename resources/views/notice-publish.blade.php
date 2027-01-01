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
        confirm.disabled = true;
        confirm.value = '';
        frame.removeAttribute('srcdoc');
    });
    preview.addEventListener('click', async () => {
        error.hidden = true;
        if (!editor.reportValidity()) return;
        if (!message.value.trim()) {
            error.textContent = @js(__('Enter a customer message before publishing.'));
            error.hidden = false;
            message.focus();
            return;
        }
        const data = new FormData(editor);
        data.delete('_method');
        preview.disabled = true;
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
            frame.srcdoc = await response.text();
            confirm.value = token;
            confirm.disabled = false;
            review.showModal();
        } catch {
            error.textContent = failed;
            error.hidden = false;
        } finally {
            preview.disabled = false;
        }
    });
})();
</script>
@endpush
