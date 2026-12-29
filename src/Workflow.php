<?php

namespace DRP\Maint;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class Workflow
{
    public static function authorize(PluginManagerInterface $plugins): void
    {
        Gate::authorize('plugin.admin');
        abort_unless($plugins->pluginEnabled(PluginProvider::NAME), 404);
        abort_unless(MaintenanceDatabase::status() === MaintenanceDatabase::Ready, 503);
    }

    public static function log(?int $id, string $action, string $details = ''): void
    {
        $user = request()->user();
        DB::connection('maint')->table('maint_audit')->insert([
            'item_id' => $id, 'action' => $action, 'details' => $details,
            'actor' => $user ? $user->username . ' (#' . $user->getAuthIdentifier() . ')' : 'System',
            'created_at' => now(),
        ]);
    }

    public static function tasks(?string $text): array
    {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text ?? '')), 'strlen'));
        if (count($lines) > 100 || ($lines && max(array_map('mb_strlen', $lines)) > 4000)) {
            throw ValidationException::withMessages(['tasks' => __('Use up to 100 tasks of at most 4000 characters each.')]);
        }

        return $lines;
    }

    public static function addTasks(int $id, array $tasks): void
    {
        foreach ($tasks as $task) {
            $child = DB::connection('maint')->table('maint_items')->insertGetId([
                'kind' => 'todo', 'parent_id' => $id, 'message' => $task, 'created_at' => now(), 'updated_at' => now(),
            ]);
            self::log($id, 'Added checklist task', "#$child");
        }
    }

    public static function checkClose(int $id, Request $request): void
    {
        if (DB::connection('maint')->table('maint_items')->where('parent_id', $id)->whereNull('completed_at')->exists()
            && ! $request->boolean('close_unfinished')) {
            throw ValidationException::withMessages(['close_unfinished' => __('Finish the outstanding tasks or confirm closing with unfinished tasks.')]);
        }
    }

    public static function attach($notices): void
    {
        if ($notices->isEmpty()) {
            return;
        }
        $tasks = DB::connection('maint')->table('maint_items')->whereIn('parent_id', $notices->pluck('id'))
            ->orderBy('id')->get()->groupBy('parent_id');
        foreach ($notices as $notice) {
            $notice->tasks = $tasks->get($notice->id, collect());
            $notice->remaining = $notice->tasks->whereNull('completed_at')->count();
        }
    }
}
