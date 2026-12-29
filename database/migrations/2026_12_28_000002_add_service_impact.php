<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        Schema::connection('maint')->table('maint_updates', function (Blueprint $table) {
            $table->string('impact', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection('maint')->table('maint_updates', fn (Blueprint $table) => $table->dropColumn('impact'));
    }
};
