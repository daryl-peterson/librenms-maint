<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        Schema::connection('maint')->table('maint_items', function (Blueprint $table) {
            $table->unsignedTinyInteger('priority')->default(2);
        });
    }

    public function down(): void
    {
        Schema::connection('maint')->table('maint_items', fn (Blueprint $table) => $table->dropColumn('priority'));
    }
};
