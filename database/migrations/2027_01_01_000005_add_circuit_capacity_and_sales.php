<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_circuits', function (Blueprint $table) {
            $table->unsignedInteger('link_speed_mbps')->nullable();
            $table->unsignedInteger('purchased_mbps')->nullable();
        });
        $schema->table('maint_circuit_providers', function (Blueprint $table) {
            $table->string('sales_name', 160)->nullable();
            $table->string('sales_phone', 100)->nullable();
            $table->string('sales_email', 254)->nullable();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_circuit_providers', fn (Blueprint $table) => $table->dropColumn(['sales_name', 'sales_phone', 'sales_email']));
        $schema->table('maint_circuits', fn (Blueprint $table) => $table->dropColumn(['link_speed_mbps', 'purchased_mbps']));
    }
};
