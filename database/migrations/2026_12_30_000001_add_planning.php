<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_items', function (Blueprint $table) {
            $table->unsignedBigInteger('technician_id')->nullable()->index();
            $table->text('supporting')->nullable();
            $table->text('recipients')->nullable();
            $table->boolean('auto_start')->default(false);
        });
        $schema->table('maint_updates', function (Blueprint $table) {
            $table->string('area', 200)->nullable();
            $table->dateTime('restoration_at')->nullable();
        });
        $schema->create('maint_rules', function (Blueprint $table) {
            $table->unsignedInteger('id')->primary();
            $table->text('settings');
        });
        $schema->create('maint_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('token', 64)->unique();
            $table->unsignedBigInteger('item_id')->index();
            $table->unsignedBigInteger('update_id')->nullable();
            $table->string('event', 32);
            $table->string('audience', 12);
            $table->string('recipient');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('due_at')->index();
            $table->dateTime('sent_at')->nullable();
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->dropIfExists('maint_deliveries');
        $schema->dropIfExists('maint_rules');
        $schema->table('maint_items', fn (Blueprint $table) => $table->dropColumn(['technician_id', 'supporting', 'recipients', 'auto_start']));
        $schema->table('maint_updates', fn (Blueprint $table) => $table->dropColumn(['area', 'restoration_at']));
    }
};
