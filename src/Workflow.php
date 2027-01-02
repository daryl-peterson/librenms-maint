<?php

namespace DRP\Maint;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

/**
 * Handle workflow operations for LibreNMS maintenance.
 *
 * @package     librenms-maint
 * @author      Daryl Peterson <daryl.peterson@gmail.com>
 * @copyright   Copyright (c) 2026, Daryl Peterson
 * @license     https://opensource.org MIT License
 * @link        https://github.com/daryl-peterson/
 * @since       0.0.1
 */
final class Workflow {

    /**
     * Generate a revision hash for a maintenance item.
     *
     * @param object $row
     * @param object|null $latest
     * @return string
     *
     * @since 0.0.1
     */
    public static function revision(object $row, ?object $latest = null): string {
        return hash('sha256', serialize([$row, $latest?->id]));
    }

    /**
     * Check if the revision of a maintenance item matches the provided revision.
     *
     * @param Request $request
     * @param object $row
     * @param object|null $latest
     * @return void
     *
     * @throws ValidationException
     *
     * @since 0.0.1
     */
    public static function checkRevision(Request $request, object $row, ?object $latest = null): void {
        if ($request->input('revision') !== self::revision($row, $latest)) {
            throw ValidationException::withMessages([
                'revision' => __('This record has changed. Copy your edits, reload the page and review the latest version before saving.'),
            ]);
        }
    }

    /**
     * Authorize the current user for workflow operations.
     *
     * @param PluginManagerInterface $plugins
     * @return void
     *
     * @throws \Illuminate\Auth\Access\AuthorizationException
     *
     * @since 0.0.1
     */
    public static function authorize(PluginManagerInterface $plugins): void {
        Gate::authorize('plugin.admin');
        abort_unless($plugins->pluginEnabled(PluginProvider::NAME), 404);
        abort_unless(MaintenanceDatabase::status() === MaintenanceDatabase::Ready, 503);
    }

    /**
     * Log an action for a maintenance item.
     *
     * @param int|null $id
     * @param string $action
     * @param string $details
     * @return void
     *
     * @since 0.0.1
     */
    public static function log(?int $id, string $action, string $details = ''): void {
        $user = request()->user();
        DB::connection('maint')->table('maint_audit')->insert([
            'item_id' => $id,
            'action' => $action,
            'details' => $details,
            'actor' => $user ? $user->username . ' (#' . $user->getAuthIdentifier() . ')' : 'System',
            'created_at' => now(),
        ]);
    }

    /**
     * Get the available notice choices for a maintenance item.
     *
     * @param array $linked
     * @param bool $includeOpen
     * @return \Illuminate\Support\Collection
     *
     * @since 0.0.1
     */
    public static function noticeChoices(array $linked, bool $includeOpen = true) {
        return DB::connection('maint')->table('maint_items')->where('kind', 'notice')
            ->where(function ($query) use ($linked, $includeOpen) {
                $query->whereIn('id', $linked);
                if ($includeOpen) {
                    $query->orWhereNull('completed_at');
                }
            })->orderByDesc('starts_at')->orderByDesc('id')
            ->get(['id', 'title', 'completed_at'])->keyBy('id')
            ->each(function ($notice) {
                $notice->label = "#$notice->id · " . \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($notice->title ?? ''), 80);
                if ($notice->completed_at) {
                    $notice->label .= ' (' . __('Closed') . ')';
                }
            });
    }

    /**
     * Change the parent notice for a maintenance item.
     * Called inside the item transaction so a notice cannot close during assignment.
     *
     * @param array $fields
     * @param int|null $previous
     * @return void
     *
     * @throws ValidationException
     *
     * @since 0.0.1
     */
    public static function changeParent(array &$fields, ?int $previous = null): void {
        if (! array_key_exists('parent_id', $fields)) {
            return;
        }
        $next = $fields['parent_id'] ? (int) $fields['parent_id'] : null;
        $fields['parent_id'] = $next;
        if ($next && $next !== $previous && ! DB::connection('maint')->table('maint_items')
            ->where('kind', 'notice')->whereNull('completed_at')->where('id', $next)->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages(['parent_id' => __('Choose an open maintenance notice or Standalone.')]);
        }
    }

    /**
     * Log the change of a parent notice for a maintenance item.
     *
     * @param int $task
     * @param int|null $previous
     * @param int|null $next
     * @return void
     *
     * @since 0.0.1
     */
    public static function logParentChange(int $task, ?int $previous, ?int $next): void {
        if ($previous === $next) {
            return;
        }
        if ($previous) {
            self::log($previous, 'Checklist detach', "#$task");
        }
        if ($next) {
            self::log($next, 'Checklist attach', "#$task");
        }
    }

    /**
     * Parse the tasks from a text input.
     *
     * @param string|null $text
     * @return array
     *
     * @throws ValidationException
     *
     * @since 0.0.1
     */
    public static function tasks(?string $text): array {
        $lines = array_values(array_filter(array_map('trim', preg_split('/\R/u', $text ?? '')), 'strlen'));
        if (count($lines) > 100 || ($lines && max(array_map('mb_strlen', $lines)) > 4000)) {
            throw ValidationException::withMessages(['tasks' => __('Use up to 100 tasks of at most 4000 characters each.')]);
        }

        return $lines;
    }

    /**
     * Add tasks to a maintenance item.
     *
     * @param int $id
     * @param array $tasks
     * @return void
     *
     * @since 0.0.1
     */
    public static function addTasks(int $id, array $tasks): void {
        foreach ($tasks as $task) {
            $asTitle = is_string($task) && mb_strlen($task) <= 160 && !preg_match('/\p{Cc}/u', $task);
            $child = DB::connection('maint')->table('maint_items')->insertGetId([
                'kind' => 'todo',
                'parent_id' => $id,
                'title' => $asTitle ? $task : ($task->title ?? null),
                'message' => $asTitle ? '' : ($task->message ?? $task),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            self::log($id, 'Added checklist task', "#$child");
        }
    }

    /**
     * Check if a maintenance item can be closed.
     *
     * @param int $id
     * @param Request $request
     * @return void
     *
     * @throws ValidationException
     *
     * @since 0.0.1
     */
    public static function checkClose(int $id, Request $request): void {
        if (
            DB::connection('maint')->table('maint_items')->where('parent_id', $id)->whereNull('completed_at')->exists()
            && ! $request->boolean('close_unfinished')
        ) {
            throw ValidationException::withMessages(['close_unfinished' => __('Finish the outstanding tasks or confirm closing with unfinished tasks.')]);
        }
    }

    /**
     * Attach tasks to the given maintenance notices.
     *
     * @param \Illuminate\Support\Collection $notices
     * @return void
     *
     * @since 0.0.1
     */
    public static function attach($notices): void {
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
