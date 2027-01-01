<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        $schema = Schema::connection('maint');
        $schema->rename('maint_providers', 'maint_circuit_providers');
        $schema->create('maint_power_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160)->unique();
            $table->text('phones')->nullable();
            $table->text('website')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $schema->create('maint_power_meters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('maint_power_providers')->restrictOnDelete();
            $table->string('reference', 160);
            $table->unique(['provider_id', 'reference']);
            $table->unsignedBigInteger('device_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->dropIfExists('maint_power_meters');
        $schema->dropIfExists('maint_power_providers');
        $schema->rename('maint_circuit_providers', 'maint_providers');
    }
};
