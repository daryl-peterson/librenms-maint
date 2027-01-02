<fieldset class="form-group" id="provider-phones">
    <legend>{{ __('Phone numbers') }}</legend>
    <p class="help-block">{{ __('Select the primary number to show on lists.') }}</p>
    <div data-phone-list>
        @foreach (old('phone_rows', \DRP\Maint\ProviderPhone::rows($row->phones ?? null)) as $index => $phone)
            <div class="maint-phone-row">
                <label>{{ __('Label') }}
                    <input class="form-control" name="phone_rows[{{ $index }}][label]" placeholder="{{ __('NOC or Billing') }}" value="{{ $phone['label'] ?? '' }}">
                </label>
                <label>{{ __('Phone number') }}
                    <input class="form-control" type="tel" name="phone_rows[{{ $index }}][number]" placeholder="800-555-0100" value="{{ $phone['number'] ?? '' }}">
                </label>
                <label><input type="radio" name="primary_phone" value="{{ $index }}" @checked((string) old('primary_phone', '0') === (string) $index)> {{ __('Primary') }}</label>
                <button type="button" class="btn btn-default" data-remove title="{{ __('Remove phone') }}" aria-label="{{ __('Remove phone') }}"><i class="fa fa-trash" aria-hidden="true"></i></button>
            </div>
        @endforeach
    </div>
    <button type="button" class="btn btn-default btn-sm" data-add><i class="fa fa-plus" aria-hidden="true"></i> {{ __('Add phone') }}</button>
</fieldset>
<style>
    .maint-phone-row { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,2fr) auto auto; gap:10px; align-items:end; margin-bottom:12px }
    .maint-phone-row label { margin:0 }
    .maint-phone-row input { font-weight:normal; margin-top:5px }
    @media(max-width:540px) {
        .maint-phone-row { grid-template-columns:minmax(0,1fr) auto auto }
        .maint-phone-row label:nth-child(-n+2) { grid-column:1/-1 }
    }
</style>
@push('scripts')
<script>
(() => {
    const phones = document.getElementById('provider-phones');
    const list = phones.querySelector('[data-phone-list]');
    let next = Math.max(...Array.from(list.querySelectorAll('[type=radio]'), el => Number(el.value))) + 1;
    phones.querySelector('[data-add]').addEventListener('click', () => {
        const row = list.firstElementChild.cloneNode(true);
        row.querySelectorAll('input').forEach(input => {
            if (input.type === 'radio') {
                input.checked = input.defaultChecked = false;
                input.value = next;
                return;
            }
            input.name = input.name.replace(/\[\d+\]/, '[' + next + ']');
            input.value = input.defaultValue = '';
        });
        next++;
        list.append(row);
        row.querySelector('input').focus();
    });
    list.addEventListener('click', event => {
        const button = event.target.closest('[data-remove]');
        if (!button) return;
        const row = button.closest('.maint-phone-row');
        const neighbor = row.nextElementSibling || row.previousElementSibling;
        if (neighbor) row.remove();
        else row.querySelectorAll('input:not([type=radio])').forEach(input => input.value = '');
        if (!list.querySelector(':checked')) list.querySelector('[type=radio]').checked = true;
        (neighbor || row).querySelector('input').focus();
    });
})();
</script>
@endpush
