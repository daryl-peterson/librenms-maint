<?php

namespace DRP\Maint;

use Illuminate\Http\Request;

final class ViewPreferences
{
    /** Restore on plain visits only. Explicit links and exports keep their own filters. */
    public static function filters(Request $request, string $page, array $filters): array
    {
        if (!$request->hasSession() || !$request->user() || $request->has('ics')) {
            return $filters;
        }
        $key = 'maint.filters.' . $request->user()->getAuthIdentifier() . '.' . $page;
        if ($request->boolean('clear')) {
            $request->session()->forget($key);
        } elseif ($request->boolean('remember')) {
            $saved = $filters;
            unset($saved['date']);
            $request->session()->put($key, $saved);
        } elseif (!$request->except('mine')) {
            return $request->session()->get($key, $filters);
        }

        return $filters;
    }
}
