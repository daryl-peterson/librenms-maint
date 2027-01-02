<?php

namespace DRP\Maint;

use App\Models\Port;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class CircuitPorts
{
    public static function choices(int $deviceId): Collection
    {
        return Port::where('device_id', $deviceId)->where('deleted', 0)->get()
            ->filter(fn ($port) => Gate::allows('view', $port))
            ->mapWithKeys(fn ($port) => [$port->port_id => self::label($port)])
            ->sort(SORT_NATURAL | SORT_FLAG_CASE);
    }

    public static function attach(Collection $records, Collection $devices): void
    {
        $ids = $records->pluck('port_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }
        $ports = Port::whereKey($ids->all())->where('deleted', 0)->get()->keyBy('port_id');
        foreach ($records as $record) {
            $port = $ports->get($record->port_id);
            if ($port && $devices->has($record->device_id) && (int) $record->device_id === (int) $port->device_id
                && Gate::allows('view', $port)) {
                $record->interface_name = self::label($port);
            }
        }
    }

    public static function label(Port $port): string
    {
        $name = $port->ifName ?: ($port->ifDescr ?: '#' . $port->port_id);
        return $port->ifAlias ? "$name · $port->ifAlias" : $name;
    }
}
