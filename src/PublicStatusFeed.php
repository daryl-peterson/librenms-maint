<?php

namespace DRP\Maint;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class PublicStatusFeed
{
    public static function build(Collection $groups, array $branding): array
    {
        $notices = [];
        foreach (['In progress', 'Scheduled', 'Completed'] as $section) {
            foreach ($groups->get($section, []) as $events) {
                $latest = $events->first();
                $status = $latest->completed_at ? 'completed' : $latest->status;
                // Explicitly select public fields. Never serialize database rows or plugin settings.
                $notices[] = [
                    'id' => (int) $latest->item_id,
                    'title' => $latest->title,
                    'service' => $latest->service ?? null,
                    'area' => $latest->area ?? null,
                    'restoration_at' => self::date($latest->restoration_at ?? null),
                    'url' => route('maint.event', $latest->item_id),
                    'calendar_url' => route('maint.ics', $latest->item_id),
                    'impact' => $latest->impact,
                    'overdue' => ProgressController::overdue($latest),
                    'status' => $status,
                    'status_label' => $status === 'completed' ? 'Completed' : ProgressController::LABELS[$status],
                    'starts_at' => self::date($latest->starts_at),
                    'ends_at' => self::date($latest->ends_at),
                    'completed_at' => self::date($latest->completed_at),
                    'updates' => $events->map(fn ($event) => [
                        'status' => $event->status,
                        'impact' => $event->impact,
                        'status_label' => ProgressController::LABELS[$event->status],
                        'message' => $event->body,
                        'created_at' => self::date($event->created_at),
                    ])->values()->all(),
                ];
            }
        }

        return [
            'version' => 1,
            'generated_at' => now(config('app.timezone'))->toIso8601String(),
            'timezone' => config('app.timezone'),
            'branding' => [
                'company_name' => $branding['companyName'],
                'logo' => $branding['companyLogo'],
                'colors' => $branding['colors'],
            ],
            'notices' => $notices,
        ];
    }

    private static function date(?string $value): ?string
    {
        return $value === null ? null : CarbonImmutable::parse($value, config('app.timezone'))->toIso8601String();
    }
}
