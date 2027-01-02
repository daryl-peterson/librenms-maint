<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @unless ($preview ?? false)<meta http-equiv="refresh" content="60">@endunless
    @php($calendarPage = isset($month) || isset($selectedDay))
    <title>{{ $companyName !== '' ? $companyName . ' · ' : '' }}{{ $calendarPage ? 'Maintenance calendar' : 'Service maintenance' }}</title>
    <style>
        *{box-sizing:border-box}
        body{margin:0;background:{{ $colors['background'] }};color:{{ $colors['text'] }};font:16px/1.55 system-ui,sans-serif}
        main{max-width:840px;margin:auto;padding:clamp(18px,5vw,46px) 20px}
        header{border-top:5px solid {{ $colors['accent'] }};padding:22px 0 4px}
        .brand{display:flex;align-items:center;flex-wrap:wrap;gap:12px 18px;margin-bottom:16px;color:{{ $colors['company'] }};font-size:22px;font-weight:700;overflow-wrap:anywhere}
        .brand img{max-width:min(100%,240px);max-height:80px;object-fit:contain}
        h1,h2,h3,p{margin:0}
        h1{font-size:clamp(28px,5vw,40px);letter-spacing:-.04em}
        h2{font-size:19px;margin:32px 0 10px}
        h3{font-size:21px;line-height:1.3;flex:1 1 240px}
        article{border:1px solid {{ $colors['border'] }};border-radius:12px;padding:clamp(16px,4vw,28px);background:{{ $colors['card'] }};margin-bottom:16px;overflow-wrap:anywhere}
        .heading{display:flex;align-items:center;gap:10px;flex-wrap:wrap}
        .tag{font-size:14px;font-weight:650;border-radius:16px;padding:4px 12px;background:#fff2cf;color:#774600}
        .scheduled{color:#134f90;background:#e7f1ff}
        .completed{color:#076257;background:#dcf5ec}
        small,time,footer,.window{color:{{ $colors['secondary'] }};font-size:14px}
        .window{margin:8px 0 16px}
        .update{border-left:3px solid {{ $colors['timeline'] }};padding-left:14px;margin-top:16px}
        .update{position:relative;margin-left:6px}
        .update::before{content:"";position:absolute;left:-8px;top:6px;width:13px;height:13px;border-radius:50%;background:var(--event,#b87405);box-shadow:0 0 0 3px {{ $colors['card'] }}}
        [data-state=completed]{--event:#008360}
        [data-state=scheduled]{--event:#2769b4}
        [data-state=checking]{--event:#7853ba}
        [data-state=delayed]{--event:#c43827}
        .overdue,.tag.delayed{color:#922912;background:#ffede6}
        .overdue{border-radius:8px;padding:8px 12px;font-weight:600;margin:12px 0}
        .update p{white-space:pre-wrap}
        summary{cursor:pointer;color:{{ $colors['link'] }};font-weight:600;margin-top:18px}
        .tools{display:flex;gap:14px;flex-wrap:wrap;margin-top:16px;font-size:14px}
        a,.tools button{color:{{ $colors['link'] }}}
        .tools button{border:0;background:none;padding:0;cursor:pointer;font:inherit;text-decoration:underline}
        footer{margin-top:26px;border-top:1px solid {{ $colors['border'] }};padding-top:16px}
        .public-nav{display:flex;align-items:center;gap:6px 16px;flex-wrap:wrap}
        .public-nav a,.calendar-controls a{display:inline-flex;align-items:center;justify-content:center;min-height:44px;font-weight:600}
        .calendar-controls{display:flex;align-items:center;justify-content:space-between;margin:12px 0}
        .calendar-controls h2{margin:0;text-align:center;font-size:clamp(17px,4vw,24px)}
        .calendar-controls a,.month-grid a{background:{{ $colors['card'] }};border:1px solid {{ $colors['border'] }};border-radius:9px;text-decoration:none}
        .calendar-controls a{min-width:44px;font-size:26px;line-height:1}
        .month-grid{display:grid;grid-template-columns:repeat(7,minmax(0,1fr));gap:clamp(2px,1vw,8px);text-align:center}
        .month-grid strong{font-size:13px;color:{{ $colors['secondary'] }}}
        .month-grid a{display:flex;flex-direction:column;align-items:center;gap:3px;min-height:clamp(62px,12vw,92px);padding:5px 0;font-weight:600}
        .month-grid a[aria-current],.month-grid a:hover,.calendar-controls a:hover{box-shadow:inset 0 0 0 2px {{ $colors['accent'] }}}
        .month-grid b{background:{{ $colors['accent'] }};color:{{ $colors['card'] }};font-size:13px;line-height:21px;border-radius:12px;min-width:22px;padding:0 4px}
        @media(max-width:480px){main{padding:14px 10px}.public-nav{font-size:14px}.tools>*{min-height:44px;display:inline-flex;align-items:center}}
    </style>
</head>
<body>
<main>
    @if ($preview ?? false)<p class="overdue">Private preview · This update has not been published.</p>@endif
    <header>
        @if ($companyLogo || $companyName !== '')
            <div class="brand">
                @if ($companyLogo)
                    <img src="{{ $companyLogo }}" alt="{{ $companyName !== '' ? '' : 'Company logo' }}">
                @endif
                @if ($companyName !== '')
                    <span>{{ $companyName }}</span>
                @endif
            </div>
        @endif
        <h1>{{ $calendarPage ? 'Maintenance calendar' : 'Service maintenance' }}</h1>
        <small>All times in {{ config('app.timezone') }} @unless ($preview ?? false)· Refreshes every minute @endunless</small>
        @unless ($preview ?? false)
            <nav class="public-nav" aria-label="Maintenance views">
                @if ($calendarPage || ($single ?? false))<a href="{{ route('maint.public') }}">← All maintenance</a>@endif
                @isset($selectedDay)
                    <a href="{{ route('maint.public.calendar', ['month' => $selectedDay->format('Y-m')]) }}">Month view</a>
                @endisset
                @if ($calendarPage)
                    <a href="{{ route('maint.public.calendar', ['day' => now(config('app.timezone'))->toDateString()]) }}">Today</a>
                @else
                    <a href="{{ route('maint.public.calendar') }}">Maintenance calendar</a>
                @endif
            </nav>
        @endunless
    </header>
    @if ($calendarPage)
        @include('maint::public-calendar')
    @elseif (!($single ?? false) && !$groups->has('In progress') && !$groups->has('Scheduled'))
        <article style="margin-top:24px">No active or upcoming maintenance has been posted.</article>
    @endif
    @foreach (isset($month) ? [] : ['In progress', 'Scheduled', 'Completed'] as $section)
        @continue(!$groups->has($section))
        <h2>{{ $section === 'Completed' ? 'Completed in the past 7 days' : $section }}</h2>
        @foreach ($groups[$section] as $events)
            @php($latest = $events->first())
            <article>
                <div class="heading">
                    <h3>{{ $latest->title }}</h3>
                    <span class="tag {{ $latest->completed_at ? 'completed' : $latest->status }}">{{ $latest->completed_at ? 'Completed' : $states[$latest->status] }}</span>
                </div>
                @if (\DRP\Maint\ProgressController::overdue($latest))
                    <p class="overdue">Overdue · The planned finish has passed. Completion has not been confirmed.</p>
                @endif
                @if ($latest->impact)
                    <p><strong>Service impact</strong> · {{ \DRP\Maint\ProgressController::IMPACTS[$latest->impact] }}</p>
                @endif
                @if (!empty($latest->service))<p>Affected service · {{ $latest->service }}</p>@endif
                @if (!empty($latest->area))<p>Affected area · {{ $latest->area }}</p>@endif
                @if (!$latest->completed_at && !empty($latest->restoration_at))<p>Estimated restoration · {{ $latest->restoration_at }}</p>@endif
                <p class="window">Planned window · {{ \Carbon\Carbon::parse($latest->starts_at)->format('M j, Y H:i') }} – {{ \Carbon\Carbon::parse($latest->ends_at)->format('M j, Y H:i') }}</p>
                @if ($latest->completed_at)
                    <strong>Maintenance completed · {{ $latest->completed_at }}</strong>
                @endif
                <div class="update" data-state="{{ $latest->status }}">
                    <time>Latest update · {{ $latest->created_at }} · {{ $states[$latest->status] }}</time>
                    <p>{{ $latest->body }}</p>
                </div>
                @if ($events->count() > 1)
                    <details>
                        <summary>Earlier updates ({{ $events->count() - 1 }})</summary>
                        @foreach ($events->skip(1) as $event)
                            <div class="update" data-state="{{ $event->status }}">
                                <time>{{ $event->created_at }} · {{ $states[$event->status] }} @if ($event->impact) · {{ \DRP\Maint\ProgressController::IMPACTS[$event->impact] }} @endif</time>
                                <p>{{ $event->body }}</p>
                            </div>
                        @endforeach
                    </details>
                @endif
                @unless ($preview ?? false)
                    <div class="tools">
                        @if (!$latest->completed_at)
                            <strong data-start="{{ \Carbon\Carbon::parse($latest->starts_at,config('app.timezone'))->timestamp }}" data-stop="{{ \Carbon\Carbon::parse($latest->ends_at,config('app.timezone'))->timestamp }}"></strong>
                        @endif
                        <a href="{{ route('maint.event', $latest->item_id) }}">View event</a>
                        <a href="{{ route('maint.ics', $latest->item_id) }}">Add to calendar</a>
                        <button type="button" data-copy="{{ route('maint.event', $latest->item_id) }}">Copy link</button>
                    </div>
                @endunless
            </article>
        @endforeach
    @endforeach
    <footer>Last checked · {{ now()->format('M j, Y H:i:s') }}</footer>
</main>
@isset($nonce)
<script nonce="{{ $nonce }}">
function countdown() {
    const now = Date.now()/1000;
    document.querySelectorAll('[data-start]').forEach(el => {
        const before = now < Number(el.dataset.start);
        const seconds = Math.ceil(Number(before ? el.dataset.start : el.dataset.stop) - now);
        el.textContent = seconds <= 0 ? '' : (before ? 'Starts in ' : 'Planned finish in ') +
            Math.floor(seconds/3600)+'h '+Math.floor(seconds%3600/60)+'m '+seconds%60+'s';
    });
}
countdown();
setInterval(countdown,1000);
document.querySelectorAll('[data-copy]').forEach(button => button.onclick = async () => {
    try {
        await navigator.clipboard.writeText(button.dataset.copy);
        button.textContent = 'Copied';
    } catch { window.prompt('Copy link', button.dataset.copy); }
});
</script>
@endisset
</body>
</html>
