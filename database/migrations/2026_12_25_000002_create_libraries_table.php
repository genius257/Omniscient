<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('libraries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_server_id')->constrained()->cascadeOnDelete();
            $table->string('key', 50);
            $table->string('uuid', 100)->nullable();
            $table->string('title');
            $table->string('type', 20);
            $table->boolean('sync_enabled')->default(false);
            $table->string('minimum_role', 20)->default('guest');
            $table->timestamps();

            $table->unique(['media_server_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('libraries');
    }
};
