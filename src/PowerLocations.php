<?php

namespace DRP\Maint;

use App\Models\Location;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;

final class PowerLocations
{
    public static function visible(?array $ids = null): Collection
    {
        if ($ids === []) {
            return collect();
        }

        return Location::query()->when($ids !== null, fn ($q) => $q->whereKey($ids))
            ->orderBy('location')->get()->filter(fn (Location $location) => Gate::allows('view', $location))
            ->pluck('location', 'id');
    }

    public static function attach(Collection $meters): void
    {
        $locations = self::visible($meters->pluck('location_id')->filter()->unique()->values()->all());
        foreach ($meters as $meter) {
            $meter->location_name = $locations->get($meter->location_id ?? 0);
        }
    }
}
