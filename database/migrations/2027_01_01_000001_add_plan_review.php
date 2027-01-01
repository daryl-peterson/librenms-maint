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
            $table->string('review', 16)->nullable();
            $table->unsignedBigInteger('requested_by')->nullable();
        });
        $schema->create('maint_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 254)->unique();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->dropIfExists('maint_subscribers');
        $schema->table('maint_items', fn (Blueprint $table) => $table->dropColumn(['review', 'requested_by']));
    }
};
