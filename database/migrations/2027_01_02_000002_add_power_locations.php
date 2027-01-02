<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        Schema::connection('maint')->table('maint_power_meters', function (Blueprint $table) {
            $table->unsignedBigInteger('location_id')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::connection('maint')->table('maint_power_meters', function (Blueprint $table) {
            $table->dropIndex(['location_id']);
            $table->dropColumn('location_id');
        });
    }
};
