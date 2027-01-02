@foreach (['location_name' => __('Location'), 'circuit_type' => __('Circuit type'), 'circuit_role' => __('Circuit role'), 'interface_name' => __('LibreNMS interface'), 'account_number' => __('Account number'), 'service_address' => __('Service address'), 'contract_expires' => __('Contract expiration'), 'provider_ticket' => __('Provider ticket number')] as $key => $caption)
    @if (filled($record->$key ?? null))
        <div style="overflow-wrap:anywhere"><strong>{{ $caption }}</strong> <span>{{ $record->$key }}</span></div>
    @endif
@endforeach
