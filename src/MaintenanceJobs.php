<?php

namespace DRP\Maint;

use App\Models\{AlertSchedule, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Cache, DB};
use LibreNMS\Enum\MaintenanceBehavior;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;
use LibreNMS\Util\Mail;

/**
 * Utility class for handling maintenance jobs and notifications.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class MaintenanceJobs {
    /**
     * Get the latest update for a maintenance item.
     *
     * @param int $id
     * @return object|null
     *
     * @since 0.0.1
     */
    public static function latest(int $id): ?object {
        return DB::connection('maint')->table('maint_updates')->where('item_id', $id)
            ->where('published', true)->latest('id')->first();
    }

    /**
     * Handle the publication of a maintenance update.
     *
     * @param int $id
     * @param bool $closing
     * @return void
     *
     * @since 0.0.1
     */
    public static function published(int $id, bool $closing = false): void {
        $latest = self::latest($id);
        $item = DB::connection('maint')->table('maint_items')->find($id);
        if ($closing) {
            Planning::removePending($id);
        }
        $event = $closing ? 'completed' : ($latest->status ?? 'update');
        if (! $closing && $latest) {
            $previous = DB::connection('maint')->table('maint_updates')->where('item_id', $id)
                ->where('published', true)->where('id', '<', $latest->id)->latest('id')->first();
            if ($previous && $previous->status === $latest->status) {
                $event = 'update';
            }
        }
        self::queue(
            $item,
            $event === 'checking' ? 'update' : $event,
            $latest,
            $closing ? $item->completed_at : (string) $latest->id
        );
    }

    /**
     * Queue a maintenance notification for delivery.
     *
     * @param object $item
     * @param string $event
     * @param object|null $update
     * @param string $key
     * @param string|null $only
     * @param array|null $rules
     * @return void
     *
     * @since 0.0.1
     */
    public static function queue(object $item, string $event, ?object $update, string $key, ?string $only = null, ?array $rules = null): void {
        $rules ??= AutomationController::settings();
        foreach (['team', 'customer'] as $audience) {
            if (($only && $only !== $audience) || ! in_array($event, $rules[$audience], true)) {
                continue;
            }
            if ($audience === 'customer' && (! $update || in_array($event, ['assigned', 'expiry'], true))) {
                continue;
            }
            $targets = $audience === 'team' ? Planning::team($item) : array_unique(array_merge(
                array_map('strtolower', Planning::addresses($item->recipients)),
                DB::connection('maint')->table('maint_subscribers')->pluck('email')->all()
            ));
            foreach ($targets as $target) {
                if ($audience === 'team' && $target >= Planning::CONTACT_BASE) {
                    continue;
                }
                DB::connection('maint')->table('maint_deliveries')->insertOrIgnore([
                    'token' => hash('sha256', implode('|', [$item->id, $event, $key, $audience, $target])),
                    'item_id' => $item->id,
                    'event' => $event,
                    'audience' => $audience,
                    'recipient' => (string) $target,
                    'update_id' => $update?->id,
                    'due_at' => now(),
                ]);
            }
        }
    }

    /**
     * Run the maintenance job processing.
     *
     * @param PluginManagerInterface $plugins
     * @param callable|null $transport
     * @return void
     *
     * @since 0.0.1
     */
    public static function run(PluginManagerInterface $plugins, ?callable $transport = null): void {
        if (! $plugins->pluginEnabled(PluginProvider::NAME) || MaintenanceDatabase::status() !== MaintenanceDatabase::Ready) {
            return;
        }
        Cache::lock('maint:planning-tick', 600)->get(function () use ($plugins, $transport) {
            $db = DB::connection('maint');
            $rules = AutomationController::settings();
            if (! $rules['team'] && ! $rules['customer'] && ! $rules['start']) {
                return;
            }
            $db->table('maint_items')->where('kind', 'notice')->whereNull('completed_at')
                ->whereNotNull('starts_at')->chunkById(100, function ($rows) use ($rules, $db) {
                    foreach ($rows as $record) {
                        $db->transaction(function () use ($db, $record, $rules) {
                            $item = $db->table('maint_items')->whereNull('completed_at')->lockForUpdate()->find($record->id);
                            if ($item) {
                                self::tick($item, $rules);
                            }
                        });
                    }
                });
            $branding = Branding::display($plugins->getSettings(PluginProvider::NAME));
            $due = $db->table('maint_deliveries')->whereNull('sent_at')->where('attempts', '<', 3)
                ->where('due_at', '<=', now())->orderBy('id')->limit(100)->get();
            foreach ($due as $delivery) {
                $row = $db->table('maint_deliveries')->where('id', $delivery->id);
                try {
                    $mail = self::compose($delivery, $rules, $branding);
                    if (! $mail) {
                        $row->delete();
                        continue;
                    }
                    if (! ($transport ? $transport(...$mail) : Mail::send(...$mail))) {
                        throw new \RuntimeException('Delivery failed');
                    }
                    $row->update(['sent_at' => now(), 'recipient' => '']);
                } catch (\Throwable) {
                    $row->update(['attempts' => $delivery->attempts + 1, 'due_at' => now()->addMinutes(5)]);
                    if ($delivery->attempts >= 2) {
                        Workflow::log($delivery->item_id, 'Mail delivery failed', $delivery->event . ' · ' . $delivery->audience);
                    }
                }
            }
        });
    }

    /**
     * Process the ticking of a maintenance item based on the defined rules.
     *
     * @param object $item
     * @param array $rules
     * @return void
     *
     * @since 0.0.1
     */
    private static function tick(object $item, array $rules): void {
        $latest = self::latest($item->id);
        $now = now(config('app.timezone'))->toDateTimeString();
        if (
            $rules['start'] && $item->auto_start && $latest?->status === 'scheduled'
            && $item->starts_at === $latest->starts_at && $item->ends_at === $latest->ends_at
            && $latest->starts_at <= $now && $now < $latest->ends_at
        ) {
            $fields = (array) $latest;
            unset($fields['id']);
            $fields['status'] = 'working';
            $fields['created_at'] = $now;
            $fields['body'] = $rules['start_message'];
            DB::connection('maint')->table('maint_updates')->insert($fields);
            Workflow::log($item->id, 'Automatically started');
            self::published($item->id);
            $latest = self::latest($item->id);
        }
        foreach (['team' => $item, 'customer' => $latest] as $audience => $window) {
            if (! $window || ! $rules[$audience]) {
                continue;
            }
            $seconds = CarbonImmutable::parse($window->starts_at, config('app.timezone'))->timestamp - now()->timestamp;
            if ($seconds > 0 && $seconds <= 86400 && (! $latest || $latest->status === 'scheduled')) {
                self::queue($item, $seconds <= 3600 ? 'hour' : 'day', $latest, $window->starts_at, $audience, $rules);
            }
            if ($window->ends_at < $now) {
                $key = $window->ends_at;
                $hours = (int) ($rules['repeat_hours'] ?? 0);
                if ($hours > 0) {
                    $elapsed = now()->timestamp - CarbonImmutable::parse($window->ends_at, config('app.timezone'))->timestamp;
                    $period = intdiv($elapsed, $hours * 3600);
                    if ($period > 0) {
                        $key .= ':' . $hours . ':' . $period;
                    }
                }
                self::queue($item, 'overdue', $latest, $key, $audience, $rules);
            }
        }
        if ($item->schedule_id && in_array('expiry', $rules['team'], true)) {
            $schedule = AlertSchedule::find($item->schedule_id);
            if ($schedule && $schedule->behavior !== MaintenanceBehavior::RunAlerts) {
                $start = CarbonImmutable::now('UTC');
                $end = CarbonImmutable::parse($schedule->getRawOriginal('end'), 'UTC');
                if ($schedule->recurring) {
                    $end = $start->setTimeFrom($end);
                    if ($end <= $start) {
                        $end = $end->addDay();
                    }
                }
                if ($end <= $start->addMinutes(15) && NoticeSchedules::covers($schedule, $start, $end)) {
                    self::queue($item, 'expiry', $latest, $end->toIso8601String(), 'team', $rules);
                }
            }
        }
    }

    /**
     * Compose the maintenance notification for delivery.
     *
     * @param object $delivery
     * @param array $rules
     * @param array $brand
     * @return array|null
     *
     * @since 0.0.1
     */
    private static function compose(object $delivery, array $rules, array $brand): ?array {
        $db = DB::connection('maint');
        if (! $db->table('maint_deliveries')->where('id', $delivery->id)->whereNull('sent_at')->exists()) {
            return null;
        }
        $item = $db->table('maint_items')->find($delivery->item_id);
        if (! $item || ! in_array($delivery->event, $rules[$delivery->audience], true)) {
            return null;
        }
        $customer = $delivery->audience === 'customer';
        $update = $delivery->update_id ? $db->table('maint_updates')->where('item_id', $item->id)
            ->where('published', true)->find($delivery->update_id) : null;
        if ($customer) {
            $email = $delivery->recipient;
            if (!$update || (!in_array(strtolower($email), array_map('strtolower', Planning::addresses($item->recipients)), true)
                && !$db->table('maint_subscribers')->where('email', strtolower($email))->exists())) {
                return null;
            }
        } else {
            if (! in_array((int) $delivery->recipient, Planning::team($item), true)) {
                return null;
            }
            $email = User::where('enabled', 1)->whereKey($delivery->recipient)->value('email');
        }
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $window = $customer ? $update : $item;
        if (in_array($delivery->event, ['hour', 'day', 'overdue'], true)) {
            $latest = self::latest($item->id);
            $now = now(config('app.timezone'))->toDateTimeString();
            if (
                $item->completed_at || ($customer && $latest?->id !== $update->id)
                || ($delivery->event === 'overdue' ? $window->ends_at >= $now : $window->starts_at <= $now)
            ) {
                return null;
            }
        }
        $vars = [
            '{company}' => $brand['companyName'] ?: 'Maintenance',
            '{event}' => AutomationController::EVENTS[$delivery->event],
            '{title}' => $customer ? $update->title : ($item->title ?? ucfirst($item->kind) . ' #' . $item->id),
            '{message}' => $customer ? $update->body : $item->message,
            '{start}' => $window->starts_at ?? '',
            '{end}' => $window->ends_at ? $window->ends_at . ' ' . config('app.timezone') : '',
            '{url}' => $customer ? route('maint.event', $item->id) : ($item->kind === 'todo' ? route('maint.items.todo') : route('maint.progress.show', $item->id)),
        ];
        if ($delivery->event === 'completed' && $customer && $update->status !== 'completed') {
            $vars['{message}'] = 'Maintenance completed.';
        }
        $subject = preg_replace('/[\r\n]+/', ' ', strtr($rules['subject'], $vars));
        $logo = $brand['companyLogo'] ? '<img style="max-height:64px;max-width:200px" alt="" src="' . e($brand['companyLogo']) . '"><br>' : '';
        $body = $logo . '<div style="border-top:4px solid ' . e($brand['colors']['accent']) . ';padding:16px"><strong>'
            . e($vars['{company}']) . '</strong><p>' . nl2br(e(strtr($rules['body'], $vars))) . '</p></div>';

        return [$email, $subject, $body, true, false, false];
    }
}
