@unless ($power)
    <div class="form-group">
        <label for="circuit-port">{{ __('LibreNMS interface') }}</label>
        <select id="circuit-port" name="port_id" class="form-control" aria-describedby="port-hint">
            <option value="">{{ __('Unassigned') }}</option>
            @if ($selectedPort && $portLabel)
                <option selected value="{{ $selectedPort }}">{{ $portLabel }}</option>
            @endif
        </select>
        <small id="port-hint" class="help-block" role="status">{{ __('Select a device to load interfaces.') }}</small>
    </div>
    <div class="row">
        <div class="form-group col-sm-6">
            <label for="circuit_type">{{ __('Circuit type') }}</label>
            <input class="form-control" id="circuit_type" name="circuit_type" list="circuit-types" maxlength="80" value="{{ old('circuit_type', $row->circuit_type ?? '') }}">
            <datalist id="circuit-types">
                @foreach (['Fiber','Ethernet','Wireless','Broadband','Cable','DSL','Satellite','Cellular','MPLS'] as $choice)
                    <option value="{{ $choice }}"></option>
                @endforeach
            </datalist>
        </div>
        <div class="form-group col-sm-6">
            <label for="circuit_role">{{ __('Circuit role') }}</label>
            <select class="form-control" name="circuit_role" id="circuit_role">
                <option value="">{{ __('Not specified') }}</option>
                @foreach (['Primary','Backup','Redundant'] as $role)
                    <option value="{{ $role }}" @selected(old('circuit_role', $row->circuit_role ?? '') === $role)>{{ __($role) }}</option>
                @endforeach
            </select>
        </div>
    </div>
    @push('scripts')
    <script>
        $(function () {
            const device = document.getElementById('directory-device');
            const port = document.getElementById('circuit-port');
            const hint = document.getElementById('port-hint');
            const assigned = device.value;
            const saved = port.value;
            let generation = 0;
            async function refresh() {
                const token = ++generation;
                const id = device.value;
                port.disabled = true;
                port.length = 1;
                hint.textContent = @js(__('Select a device to load interfaces.'));
                if (!id) return;
                hint.textContent = @js(__('Loading interfaces…'));
                try {
                    const url = new URL(@js(route('maint.ports')));
                    url.searchParams.set('device', id);
                    const response = await fetch(url, {headers:{Accept:'application/json'}});
                    if (!response.ok) throw new Error();
                    const options = await response.json();
                    if (generation !== token) return;
                    options.forEach(item => port.add(new Option(item.name, item.id)));
                    if (id === assigned && saved) port.value = saved;
                    hint.textContent = options.length ? '' : @js(__('No available interfaces on this device.'));
                    port.disabled = false;
                } catch {
                    if (generation === token) hint.textContent = @js(__('Unable to load interfaces. Reselect the device to retry.'));
                }
            }
            $(device).on('change', refresh);
            refresh();
        });
    </script>
    @endpush
@endunless
<div class="row">
    @foreach (['account_number' => $power ? __('Meter account number') : __('Account number'), 'contract_expires' => __('Contract expiration'), 'service_address' => __('Service address'), 'provider_ticket' => __('Provider ticket number')] as $field => $caption)
        <div class="form-group col-sm-6">
            <label for="{{ $field }}">{{ $caption }}</label>
            <input class="form-control" type="{{ $field === 'contract_expires' ? 'date' : 'text' }}" name="{{ $field }}" id="{{ $field }}" maxlength="{{ $field === 'service_address' ? 255 : 100 }}" value="{{ old($field, $row->$field ?? '') }}">
        </div>
    @endforeach
</div>
