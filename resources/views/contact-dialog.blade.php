<dialog id="maint-contact" aria-labelledby="maint-contact-title" class="panel panel-default" style="margin:auto;max-width:95%">
    <form class="panel-body" method="post" action="{{ route('maint.items.contact') }}">
        @csrf
        <input type="hidden" name="kind" value="{{ $kind }}">
        <h2 class="h4" id="maint-contact-title">{{ __('Add technician without a login') }}</h2>
        <label for="contact-name">{{ __('Full name') }}</label>
        <input class="form-control" name="name" id="contact-name" required maxlength="150" autofocus>
        <p class="help-block">{{ __('Saves a reusable name in Maintenance only. No account or email reminders.') }}</p>
        <p class="text-danger" role="alert"></p>
        <button type="submit" class="btn btn-primary">{{ __('Add technician') }}</button>
        <button type="button" class="btn btn-default" title="{{ __('Cancel') }}"><i class="fa fa-times" aria-hidden="true"></i> {{ __('Cancel') }}</button>
    </form>
</dialog>
@push('scripts')
<script>
    $(function () {
        const dialog = document.getElementById('maint-contact');
        const form = dialog.querySelector('form');
        const error = form.querySelector('[role="alert"]');
        $('#maint-add-tech').on('click', () => {
            error.textContent = '';
            form.reset();
            dialog.showModal();
        });
        form.querySelector('[type="button"]').onclick = () => dialog.close();
        $(form).on('submit', function (event) {
            event.preventDefault();
            const buttons = $(form).find('button').prop('disabled', true);
            dialog.oncancel = event => event.preventDefault();
            $.post(form.action, $(form).serialize(), null, 'json').done(contact => {
                for (const select of document.querySelectorAll('#tech, #team')) {
                    if (!Array.from(select.options).some(option => option.value === String(contact.id))) {
                        select.add(new Option(contact.label, contact.id));
                    }
                }
                $('#tech').val(contact.id).trigger('change');
                dialog.close();
            }).fail(xhr => {
                error.textContent = xhr.responseJSON?.errors?.name?.[0] || @js(__('Could not save technician. Please try again.'));
            }).always(() => {
                dialog.oncancel = null;
                buttons.prop('disabled', false);
            });
        });
    });
</script>
@endpush
