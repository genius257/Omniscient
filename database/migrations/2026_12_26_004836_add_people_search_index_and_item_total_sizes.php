<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * People search scans every credit of one kind: with the item ID in the index it reads the index only.
     * `total_size` holds the size of an item's files, or of its descendants' files for shows, seasons, artists
     * and albums, filled in by the sync, so every tab can sort by size.
     */
    public function up(): void
    {
        Schema::table('media_item_people', function (Blueprint $table) {
            $table->index(['kind', 'name', 'media_item_id']);
            $table->dropIndex(['kind', 'name']);
        });

        Schema::table('media_items', function (Blueprint $table) {
            $table->unsignedBigInteger('total_size')->nullable();
            $table->index(['library_id', 'type', 'total_size']);
        });
    }

    public function down(): void
    {
        Schema::table('media_items', function (Blueprint $table) {
            $table->dropIndex(['library_id', 'type', 'total_size']);
            $table->dropColumn('total_size');
        });

        Schema::table('media_item_people', function (Blueprint $table) {
            $table->index(['kind', 'name']);
            $table->dropIndex(['kind', 'name', 'media_item_id']);
        });
    }
};
