<?php

namespace DRP\Maint;

use Illuminate\Database\Query\Builder;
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

    private function items(): Builder
    {
        Gate::authorize('plugin.admin');
        abort_unless($this->plugins->pluginEnabled(PluginProvider::NAME), 404);
        abort_unless(MaintenanceDatabase::status() === MaintenanceDatabase::Ready, 503);

        return DB::connection('maint')->table('maint_items');
    }

    public function store(Request $request): RedirectResponse
    {
        $items = $this->items();
        $fields = $request->validate([
            'kind' => 'required|string|in:notice,todo',
            'device_id' => 'exclude_unless:kind,todo|nullable|integer|min:1|max:4294967295',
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

        return redirect()->route('plugin.page', ['plugin' => PluginProvider::NAME]);
    }

    public function complete(int $id): RedirectResponse
    {
        $this->items()->where('id', $id)->whereNull('completed_at')
            ->update(['completed_at' => now(), 'updated_at' => now()]);

        return redirect()->route('plugin.page', ['plugin' => PluginProvider::NAME]);
    }
}
