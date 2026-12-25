<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_servers', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);
            $table->string('identifier', 100);
            $table->string('name');
            $table->string('base_url', 512);
            $table->text('access_token');
            $table->string('version', 50)->nullable();
            $table->string('platform', 50)->nullable();
            $table->boolean('owned')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['type', 'identifier']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_servers');
    }
};
