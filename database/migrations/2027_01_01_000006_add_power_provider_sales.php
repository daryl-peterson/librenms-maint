<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        Schema::connection('maint')->table('maint_power_providers', function (Blueprint $table) {
            $table->string('sales_name', 160)->nullable();
            $table->string('sales_phone', 100)->nullable();
            $table->string('sales_email', 254)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('maint')->table('maint_power_providers', function (Blueprint $table) {
            $table->dropColumn(['sales_name', 'sales_phone', 'sales_email']);
        });
    }
};
