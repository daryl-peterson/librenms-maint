<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="60">
    <title>{{ $companyName !== '' ? $companyName . ' · ' : '' }}Service maintenance</title>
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
        .update p{white-space:pre-wrap}
        summary{cursor:pointer;color:{{ $colors['link'] }};font-weight:600;margin-top:18px}
        footer{margin-top:26px;border-top:1px solid {{ $colors['border'] }};padding-top:16px}
    </style>
</head>
<body>
<main>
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
        <h1>Service maintenance</h1>
        <small>All times in {{ config('app.timezone') }} · Refreshes every minute</small>
    </header>
    @if (!$groups->has('In progress') && !$groups->has('Scheduled'))
        <article style="margin-top:24px">No active or upcoming maintenance has been posted.</article>
    @endif
    @foreach (['In progress', 'Scheduled', 'Completed'] as $section)
        @continue(!$groups->has($section))
        <h2>{{ $section === 'Completed' ? 'Completed in the past 7 days' : $section }}</h2>
        @foreach ($groups[$section]->sortBy(fn ($events) => $section === 'Completed' ? $events->first()->completed_at : $events->first()->starts_at, SORT_REGULAR, $section === 'Completed') as $events)
            @php($latest = $events->first())
            <article>
                <div class="heading">
                    <h3>{{ $latest->title }}</h3>
                    <span class="tag {{ $latest->completed_at ? 'completed' : $latest->status }}">{{ $latest->completed_at ? 'Completed' : $states[$latest->status] }}</span>
                </div>
                <p class="window">Planned window · {{ \Carbon\Carbon::parse($latest->starts_at)->format('M j, Y H:i') }} – {{ \Carbon\Carbon::parse($latest->ends_at)->format('M j, Y H:i') }}</p>
                @if ($latest->completed_at)
                    <strong>Maintenance completed · {{ $latest->completed_at }}</strong>
                @endif
                <div class="update">
                    <time>Latest update · {{ $latest->created_at }}</time>
                    <p>{{ $latest->body }}</p>
                </div>
                @if ($events->count() > 1)
                    <details>
                        <summary>Earlier updates ({{ $events->count() - 1 }})</summary>
                        @foreach ($events->skip(1) as $event)
                            <div class="update">
                                <time>{{ $event->created_at }} · {{ $states[$event->status] }}</time>
                                <p>{{ $event->body }}</p>
                            </div>
                        @endforeach
                    </details>
                @endif
            </article>
        @endforeach
    @endforeach
    <footer>Last checked · {{ now()->format('M j, Y H:i:s') }}</footer>
</main>
</body>
</html>
