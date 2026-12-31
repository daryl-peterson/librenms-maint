<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_items', function (Blueprint $table) {
            $table->string('title', 160)->nullable();
            $table->string('service', 160)->nullable();
            $table->string('area', 200)->nullable();
        });
        $schema->table('maint_updates', fn (Blueprint $table) => $table->string('service', 160)->nullable());

        // Never derive a public heading from a private description or a withdrawn update.
        $db = DB::connection('maint');
        $db->table('maint_items')->where('kind', 'notice')->select('id', 'draft')->chunkById(200, function ($items) use ($db) {
            $latest = $db->table('maint_updates')->whereIn('id', $db->table('maint_updates')
                ->whereIn('item_id', $items->pluck('id'))->where('published', true)
                ->groupBy('item_id')->selectRaw('MAX(id)'))->get()->keyBy('item_id');
            foreach ($items as $item) {
                $update = $latest->get($item->id);
                $draft = json_decode($item->draft ?? '{}', true);
                $db->table('maint_items')->where('id', $item->id)->update([
                    'title' => $update->title ?? $draft['title'] ?? "Maintenance #$item->id",
                    'area' => $update->area ?? null,
                ]);
            }
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_updates', fn (Blueprint $table) => $table->dropColumn('service'));
        $schema->table('maint_items', fn (Blueprint $table) => $table->dropColumn(['title', 'service', 'area']));
    }
};
