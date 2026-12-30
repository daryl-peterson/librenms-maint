@php($tone = \DRP\Maint\Planning::PRIORITY_COLORS[$item->priority] ?? '#526477')
<span style="display:inline-block;background:{{ $tone }};color:white;padding:3px 9px;border-radius:12px;font-size:12px;font-weight:600;line-height:1.35">{{ __(\DRP\Maint\Planning::PRIORITIES[$item->priority] ?? 'Normal') }}</span>
