<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        $schema = Schema::connection('maint');
        $schema->create('maint_contacts', function (Blueprint $table) {
            $table->increments('id');
            $table->string('name', 150)->unique();
        });
        $schema->table('maint_items', fn (Blueprint $table) => $table->string('device_label')->nullable());
    }

    public function down(): void
    {
        $schema = Schema::connection('maint');
        $schema->table('maint_items', fn (Blueprint $table) => $table->dropColumn('device_label'));
        $schema->dropIfExists('maint_contacts');
    }
};
