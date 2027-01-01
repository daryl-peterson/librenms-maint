<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        $schema = Schema::connection('maint');
        $schema->create('maint_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160)->unique();
            $table->text('phones')->nullable();
            $table->text('website')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
        $schema->create('maint_circuits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('provider_id')->constrained('maint_providers')->restrictOnDelete();
            $table->string('reference', 160);
            $table->unique(['provider_id', 'reference']);
            // Devices live on the separate LibreNMS connection.
            $table->unsignedBigInteger('device_id')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->dropIfExists('maint_circuits');
        $schema->dropIfExists('maint_providers');
    }
};
