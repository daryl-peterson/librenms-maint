<?php

namespace DRP\Maint;

use Illuminate\Database\Query\Builder;
use Illuminate\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Models\Device;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use LibreNMS\Interfaces\Plugins\PluginManagerInterface;

final class ItemController
{
    public function __construct(private PluginManagerInterface $plugins)
    {
    }

    private function authorize(): void
    {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
    }

    public function index(string $kind): View
    {
        $this->authorize();
        $status = MaintenanceDatabase::status();
        $data = $status === MaintenanceDatabase::Ready ? ActiveItems::load($kind) : [];

        return view('maint::management', $data + [
            'databaseStatus' => $status,
            'kind' => $kind,
            'label' => $kind === 'notice' ? 'Maintenance notices' : 'Open to-dos',
        ]);
    }

    public function history(Request $request): View
    {
        $this->authorize();
        $status = MaintenanceDatabase::status();
        $data = ['databaseStatus' => $status];
        if ($status === MaintenanceDatabase::Ready) {
            $history = DB::connection('maint')->table('maint_items')
                ->whereNotNull('completed_at')
                ->orderByDesc('completed_at')->orderByDesc('id')
                ->simplePaginate(25, ['*'], 'page', max(1, $request->integer('page', 1)));
            $data['history'] = $history;
            $data['devices'] = ItemDevices::visibleNames($history->getCollection());
        }

        return view('maint::history', $data);
    }

    private function items(): Builder
    {
        $this->authorize();
        abort_unless(MaintenanceDatabase::status() === MaintenanceDatabase::Ready, 503);

        return DB::connection('maint')->table('maint_items');
    }

    public function store(Request $request): RedirectResponse
    {
        $items = $this->items();
        $fields = $request->validate([
            'kind' => 'required|string|in:notice,todo',
            'device_id' => 'nullable|integer|min:1|max:4294967295',
            'message' => 'required|string|max:4000',
        ]);
        if (isset($fields['device_id'])) {
            $device = Device::find($fields['device_id']);
            if (! $device || Gate::denies('view', $device)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'device_id' => __('Choose an available device or leave the field blank.'),
                ]);
            }
        }

        $items->insert($fields + ['created_at' => now(), 'updated_at' => now()]);

        return redirect()->route('maint.items.' . $fields['kind']);
    }

    public function complete(int $id): RedirectResponse
    {
        return $this->setCompleted($id, true);
    }

    public function reopen(int $id): RedirectResponse
    {
        return $this->setCompleted($id, false);
    }

    private function setCompleted(int $id, bool $completed): RedirectResponse
    {
        $item = $this->items()->where('id', $id);
        $kind = $item->value('kind');
        abort_unless(in_array($kind, ['notice', 'todo'], true), 404);
        $timestamp = now();
        $item->when($completed,
            fn (Builder $query) => $query->whereNull('completed_at'),
            fn (Builder $query) => $query->whereNotNull('completed_at')
        )->update(['completed_at' => $completed ? $timestamp : null, 'updated_at' => $timestamp]);

        return redirect()->route('maint.items.' . $kind);
    }
}
