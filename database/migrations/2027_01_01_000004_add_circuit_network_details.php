<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_circuit_providers', function (Blueprint $table) {
            $table->unsignedInteger('asn')->nullable();
        });
        $schema->table('maint_circuits', function (Blueprint $table) {
            $table->string('interface_ip', 49)->nullable();
            $table->string('gateway', 45)->nullable();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_circuits', fn (Blueprint $table) => $table->dropColumn(['interface_ip', 'gateway']));
        $schema->table('maint_circuit_providers', fn (Blueprint $table) => $table->dropColumn('asn'));
    }
};
