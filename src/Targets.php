<?php

namespace DRP\Maint;

use App\Models\{Device, DeviceGroup, Location};
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class Targets
{
    public static function keys(object $item): array
    {
        $keys = json_decode($item->targets ?? '[]', true);
        if ($item->device_id) {
            $keys[] = (string) $item->device_id;
        }

        return array_values(array_unique($keys));
    }

    // Use the same prefixed identifiers as LibreNMS's native maintenance picker.
    public static function resolve(array $keys, bool $strict = true): array
    {
        $sets = ['devices' => [], 'deviceGroups' => [], 'locations' => []];
        $names = $devices = [];
        $complete = true;
        foreach (array_unique($keys) as $key) {
            [$model, $relation, $field, $id] = match (substr($key, 0, 1)) {
                'g' => [DeviceGroup::class, 'deviceGroups', 'name', substr($key, 1)],
                'l' => [Location::class, 'locations', 'location', substr($key, 1)],
                default => [Device::class, 'devices', 'hostname', $key],
            };
            $target = $model::find($id);
            if (! $target || Gate::denies('view', $target)) {
                $complete = false;
                continue;
            }
            $sets[$relation][] = (int) $id;
            $names[$key] = $target->$field;
            $members = $model === Device::class ? collect([$target]) : $target->devices;
            if ($members->isEmpty()) {
                $complete = false;
            }
            foreach ($members as $device) {
                if (Gate::allows('view', $device)) {
                    $devices[$device->device_id] = $device->hostname;
                } else {
                    $complete = false;
                }
            }
        }
        if ($strict && ! $complete) {
            throw ValidationException::withMessages(['targets' => __('Choose accessible targets with visible devices.')]);
        }

        return compact('sets', 'names', 'devices', 'complete');
    }
}
