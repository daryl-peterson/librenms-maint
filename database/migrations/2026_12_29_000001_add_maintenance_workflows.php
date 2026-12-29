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
            $table->unsignedBigInteger('parent_id')->nullable()->index();
            $table->unsignedBigInteger('schedule_id')->nullable()->index();
            $table->text('targets')->nullable();
            $table->text('draft')->nullable();
        });
        $schema->create('maint_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('message');
            $table->unsignedInteger('minutes');
            $table->text('tasks')->nullable();
            $table->text('draft');
        });
        $schema->create('maint_audit', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('item_id')->nullable()->index();
            $table->string('actor');
            $table->string('action');
            $table->text('details')->nullable();
            $table->dateTime('created_at');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->dropIfExists('maint_audit');
        $schema->dropIfExists('maint_templates');
        $schema->table('maint_items', fn (Blueprint $table) => $table->dropColumn(['parent_id', 'schedule_id', 'targets', 'draft']));
    }
};
