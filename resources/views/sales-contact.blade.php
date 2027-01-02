@if ($provider->sales_name || $provider->sales_phone || $provider->sales_email)
    <div style="margin:10px 0;overflow-wrap:anywhere">
        <strong>{{ __('Sales representative') }}</strong>
        @if ($provider->sales_name)<div>{{ $provider->sales_name }}</div>@endif
        @if ($provider->sales_phone)
            @php($salesUri = \DRP\Maint\ProviderPhone::uri($provider->sales_phone))
            <div>
                @if ($salesUri)
                    <a class="maint-phone" href="{{ $salesUri }}">{{ $provider->sales_phone }}</a>
                @else
                    {{ $provider->sales_phone }}
                @endif
            </div>
        @endif
        @if ($provider->sales_email)<div><a href="mailto:{{ $provider->sales_email }}">{{ $provider->sales_email }}</a></div>@endif
    </div>
@endif
