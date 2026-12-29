<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        Schema::connection('maint')->table('maint_items', function (Blueprint $table) {
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
        });

        $db = DB::connection('maint');
        $db->table('maint_items')->where('kind', 'notice')->chunkById(200, function ($items) use ($db) {
            $latest = $db->table('maint_updates')->whereIn('item_id', $items->pluck('id'))
                ->whereNotNull('starts_at')->whereNotNull('ends_at')->groupBy('item_id')->selectRaw('MAX(id)');
            foreach ($db->table('maint_updates')->whereIn('id', $latest)->get() as $update) {
                $db->table('maint_items')->where('id', $update->item_id)
                    ->update(['starts_at' => $update->starts_at, 'ends_at' => $update->ends_at]);
            }
        });
    }

    public function down(): void
    {
        Schema::connection('maint')->table('maint_items', fn (Blueprint $table) => $table->dropColumn(['starts_at', 'ends_at']));
    }
};
