@foreach (['link_speed_mbps' => __('Physical link speed'), 'purchased_mbps' => __('Purchased bandwidth')] as $field => $label)
    @php($rate = $circuit->$field)
    <div><strong>{{ $label }}</strong> {{ $rate ? ($rate >= 1000 ? ($rate / 1000).' Gbps' : $rate.' Mbps') : '—' }}</div>
@endforeach
