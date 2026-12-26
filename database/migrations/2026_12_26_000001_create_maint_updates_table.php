<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    protected $connection = 'maint';

    public function up(): void
    {
        Schema::connection('maint')->create('maint_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('maint_items')->cascadeOnDelete();
            $table->boolean('published')->default(false);
            $table->string('title', 160)->nullable();
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();
            $table->string('status', 24);
            $table->text('body');
            $table->dateTime('created_at');
            $table->index(['published', 'item_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::connection('maint')->dropIfExists('maint_updates');
    }
};
