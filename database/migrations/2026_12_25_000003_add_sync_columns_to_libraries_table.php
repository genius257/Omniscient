<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('libraries', function (Blueprint $table) {
            $table->timestamp('last_synced_at')->nullable()->after('minimum_role');
            $table->timestamp('last_full_synced_at')->nullable()->after('last_synced_at');
            $table->json('item_counts')->nullable()->after('last_full_synced_at');
        });
    }

    public function down(): void
    {
        Schema::table('libraries', function (Blueprint $table) {
            $table->dropColumn(['last_synced_at', 'last_full_synced_at', 'item_counts']);
        });
    }
};
