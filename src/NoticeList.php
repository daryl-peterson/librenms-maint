<?php

namespace DRP\Maint;

use Illuminate\Support\Collection;

/**
 * Notice list helper for filtering and publication status.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class NoticeList {
    public const PUBLICATION = ['internal' => 'Internal', 'draft' => 'Draft changes', 'published' => 'Published'];

    /**
     * Get the publication status of a maintenance item.
     *
     * @param object $item
     * @return string
     *
     * @since 0.0.1
     */
    public static function publication(object $item): string {
        if (!$item->latest) {
            return 'internal';
        }
        foreach (['title', 'service', 'area', 'starts_at', 'ends_at'] as $key) {
            if ((string) $item->$key !== (string) $item->latest->$key) {
                return 'draft';
            }
        }
        $draft = json_decode($item->draft ?? '{}', true);
        foreach (['status', 'body', 'impact', 'restoration_at'] as $key) {
            if (is_array($draft) && array_key_exists($key, $draft)) {
                $saved = (string) $item->latest->$key;
                if ($key === 'restoration_at') {
                    $saved = str_replace(' ', 'T', substr($saved, 0, 16));
                }
                if ((string) $draft[$key] !== $saved) {
                    return 'draft';
                }
            }
        }

        return 'published';
    }

    /**
     * Filter maintenance items based on query parameters.
     *
     * @param Collection $rows
     * @param Collection $devices
     * @param Collection $technicians
     * @return array
     *
     * @since 0.0.1
     */
    public static function filter(Collection $rows, Collection $devices, Collection $technicians): array {
        $filters = [];
        foreach (['search', 'device', 'technician', 'status', 'publication', 'from', 'until'] as $key) {
            $filters[$key] = is_string(request()->query($key)) ? trim(request()->query($key)) : '';
        }
        $filters = ViewPreferences::filters(request(), 'notices', $filters);
        $counts = ['scheduled' => 0, 'working' => 0, 'overdue' => 0, 'unpublished' => 0];
        $matches = collect();
        foreach ($rows as $item) {
            $item->state = Planning::status($item);
            $item->publication = self::publication($item);
            $team = Planning::team($item);
            $targets = implode(' ', [$devices->get($item->device_id ?? '') ?? $item->device_label, ...array_values($item->targetsList ?? [])]);
            $text = implode(' ', [
                '#' . $item->id,
                $item->title,
                $item->message,
                $item->service,
                $item->area,
                $targets,
                $technicians->only($team)->implode(' ')
            ]);
            if (($filters['search'] !== '' && mb_stripos($text, $filters['search']) === false)
                || ($filters['device'] !== '' && mb_stripos($targets, $filters['device']) === false)
                || ($filters['technician'] !== '' && ($filters['technician'] === 'none'
                    ? $item->technician_id : !in_array((int) $filters['technician'], $team, true)))
                || ($filters['status'] !== '' && $filters['status'] !== $item->state)
                || ($filters['publication'] !== '' && $filters['publication'] !== $item->publication)
                || ($filters['from'] && (!$item->ends_at || substr($item->ends_at, 0, 10) < $filters['from']))
                || ($filters['until'] && (!$item->starts_at || substr($item->starts_at, 0, 10) > $filters['until']))
            ) {
                continue;
            }
            $matches->push($item);
            $counts[match ($item->state) {
                'scheduled', 'overdue' => $item->state,
                default => 'working',
            }]++;
            if ($item->publication !== 'published') {
                $counts['unpublished']++;
            }
        }

        return compact('filters', 'counts', 'matches');
    }
}
