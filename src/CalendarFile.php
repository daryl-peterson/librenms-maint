<?php

namespace DRP\Maint;

use Carbon\CarbonImmutable;
use Illuminate\Http\Response;

/**
 * CalendarFile handles the generation and download of iCalendar (.ics) files for maintenance events.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class CalendarFile {
    public static function download(iterable $events): Response {
        $zone = config('app.timezone');
        $utc = fn($value) => CarbonImmutable::parse($value, $zone)->utc()->format('Ymd\THis\Z');
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//LibreNMS Maintenance//EN', 'CALSCALE:GREGORIAN'];
        foreach ($events as $event) {
            $lines[] = 'BEGIN:VEVENT';
            $lines[] = 'UID:' . $event->key . '@' . parse_url(url('/'), PHP_URL_HOST);
            $lines[] = 'DTSTAMP:' . $utc(now());
            $lines[] = 'DTSTART:' . $utc($event->starts_at);
            $lines[] = 'DTEND:' . $utc($event->ends_at);
            $lines[] = 'SUMMARY:' . strtr($event->title, ["\\" => "\\\\", "\r" => '', "\n" => '\n', ',' => '\,', ';' => '\;']);
            $lines[] = 'URL:' . $event->url;
            $lines[] = 'END:VEVENT';
        }
        $lines[] = 'END:VCALENDAR';
        $out = '';
        foreach ($lines as $line) {
            while (strlen($line) > 75) {
                $part = mb_strcut($line, 0, 75, 'UTF-8');
                $out .= $part . "\r\n";
                $line = ' ' . substr($line, strlen($part));
            }
            $out .= $line . "\r\n";
        }

        return new Response($out, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="maintenance.ics"',
            'Cache-Control' => 'private, no-store'
        ]);
    }
}
