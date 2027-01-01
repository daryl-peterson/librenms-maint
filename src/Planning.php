<?php

namespace DRP\Maint;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Class for handling planning-related utilities for maintenance items.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class Planning {
    public const PRIORITIES = [1 => 'Low', 2 => 'Normal', 3 => 'High', 4 => 'Urgent'];

    public const PRIORITY_COLORS = [1 => '#526477', 2 => '#22669a', 3 => '#995100', 4 => '#b22436'];

    // LibreNMS user IDs are unsigned INTs. Reserve the next range in our BIGINT for contacts.
    public const CONTACT_BASE = 4294967296;

    /**
     * Retrieve a list of users and contacts with their display labels.
     *
     * @return \Illuminate\Support\Collection
     *
     * @since 0.0.1
     */
    public static function users() {
        $users = User::query()->where('enabled', 1)->get(['user_id', 'username', 'realname']);
        $names = $users->map(fn($user) => trim((string) $user->realname) ?: $user->username);
        $counts = $names->countBy();
        $labels = $users->mapWithKeys(function ($user, $index) use ($names, $counts) {
            $name = $names[$index];

            return [$user->user_id => $counts[$name] > 1 ? "$name ($user->username)" : $name];
        });
        foreach (DB::connection('maint')->table('maint_contacts')->get() as $contact) {
            $labels->put(self::CONTACT_BASE + $contact->id, $contact->name . ' *');
        }

        return $labels->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }

    /**
     * Retrieve the team members associated with a maintenance item.
     *
     * @param object $item
     * @return array
     *
     * @since 0.0.1
     */
    public static function team(object $item): array {
        return array_values(array_unique(array_filter(array_map('intval', [
            $item->technician_id ?? null,
            ...json_decode($item->supporting ?? '[]', true),
        ]))));
    }

    /**
     * Validate and retrieve the fields for a maintenance item from the request.
     *
     * @param Request $request
     * @param bool $notice
     * @return array
     *
     * @throws ValidationException
     *
     * @since 0.0.1
     */
    public static function fields(Request $request, bool $notice): array {
        $rules = ['technician_id' => 'nullable|integer|min:1'];
        if ($notice) {
            $rules += [
                'supporting' => 'array|max:50',
                'supporting.*' => 'integer|distinct|min:1',
                'recipients' => 'nullable|string|max:5000',
                'auto_start' => 'boolean',
            ];
        }
        $data = $request->validate($rules);
        $primary = $data['technician_id'] ?? null;
        $others = array_values(array_diff(array_map('intval', $data['supporting'] ?? []), [(int) $primary]));
        $ids = array_filter([$primary, ...$others]);
        if ($ids && array_diff($ids, self::users()->keys()->all())) {
            throw ValidationException::withMessages(['technician_id' => __('Choose an available technician.')]);
        }
        $fields = ['technician_id' => $primary];
        if ($notice) {
            $emails = self::addresses($data['recipients'] ?? '');
            if (count($emails) > 100 || array_filter($emails, fn($email) => ! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254)) {
                throw ValidationException::withMessages(['recipients' => __('Enter up to 100 valid customer email addresses.')]);
            }
            $fields += [
                'supporting' => json_encode($others),
                'recipients' => implode("\n", $emails),
                'auto_start' => $request->boolean('auto_start'),
            ];
        }

        return $fields;
    }

    /**
     * Parse a list of email addresses into an array of unique addresses.
     *
     * @param string|null $list
     * @return array
     *
     * @since 0.0.1
     */
    public static function addresses(?string $list): array {
        return array_values(array_unique(preg_split('/[\s,;]+/', trim($list ?? ''), -1, PREG_SPLIT_NO_EMPTY)));
    }

    /**
     * Determine the status of a maintenance item.
     *
     * @param object $item
     * @return string
     *
     * @since 0.0.1
     */
    public static function status(object $item): string {
        if ($item->completed_at) {
            return 'completed';
        }
        if (ProgressController::overdue($item)) {
            return 'overdue';
        }

        return $item->latest->status ?? ($item->starts_at <= now(config('app.timezone'))->toDateTimeString() ? 'working' : 'scheduled');
    }

    /**
     * Remove pending deliveries for a maintenance item.
     *
     * @param int $id
     * @param bool $customerOnly
     * @return void
     *
     * @since 0.0.1
     */
    public static function removePending(int $id, bool $customerOnly = false): void {
        DB::connection('maint')->table('maint_deliveries')->where('item_id', $id)->whereNull('sent_at')
            ->when($customerOnly, fn($q) => $q->where('audience', 'customer'))->delete();
    }
}
