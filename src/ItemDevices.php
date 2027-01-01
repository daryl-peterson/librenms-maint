<?php

namespace DRP\Maint;

use App\Models\Device;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

/**
 * Utility class for handling maintenance item devices.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class ItemDevices {
    public static function visibleNames(Collection $rows): Collection {
        $ids = $rows->pluck('device_id')->filter()->unique();
        return $ids->isEmpty() ? collect() : Device::whereKey($ids->all())->get()
            ->filter(fn(Device $device) => Gate::allows('view', $device))
            ->pluck('hostname', 'device_id');
    }
}
