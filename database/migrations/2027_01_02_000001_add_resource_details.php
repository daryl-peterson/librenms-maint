<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        foreach (['maint_circuits', 'maint_power_meters'] as $name) {
            Schema::connection('maint')->table($name, function (Blueprint $table) use ($name) {
                $table->string('account_number', 100)->nullable();
                $table->string('service_address')->nullable();
                $table->string('provider_ticket', 100)->nullable();
                $table->date('contract_expires')->nullable();
                if ($name === 'maint_circuits') {
                    $table->string('circuit_type', 80)->nullable();
                    $table->string('circuit_role', 32)->nullable();
                    $table->unsignedBigInteger('port_id')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['maint_circuits', 'maint_power_meters'] as $name) {
            Schema::connection('maint')->table($name, function (Blueprint $table) use ($name) {
                $columns = ['account_number', 'service_address', 'provider_ticket', 'contract_expires'];
                if ($name === 'maint_circuits') {
                    array_push($columns, 'circuit_type', 'circuit_role', 'port_id');
                }
                $table->dropColumn($columns);
            });
        }
    }
};
