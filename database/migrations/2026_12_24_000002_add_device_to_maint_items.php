<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        Schema::connection('maint')->table('maint_items', function (Blueprint $table) {
            $table->unsignedInteger('device_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('maint')->table('maint_items', function (Blueprint $table) {
            $table->dropColumn('device_id');
        });
    }
};
