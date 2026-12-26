<?php

namespace DRP\Maint;

use App\Models\Device;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class ItemDevices
{
    public static function visibleNames(Collection $rows): Collection
    {
        $ids = $rows->pluck('device_id')->filter()->unique();
        return $ids->isEmpty() ? collect() : Device::whereKey($ids->all())->get()
            ->filter(fn (Device $device) => Gate::allows('view', $device))
            ->pluck('hostname', 'device_id');
    }
}
