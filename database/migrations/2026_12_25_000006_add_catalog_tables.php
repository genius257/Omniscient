<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * M4 catalog: saved views, cast and crew, the stream details the media info table shows, and indexes for
 * library filters and sorts. Existing items are flagged for a details re-read so the next sync fills the new
 * columns and people.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_id')->constrained()->cascadeOnDelete();
            $table->string('item_type', 10);
            $table->string('name', 100);
            $table->text('query');
            $table->timestamps();

            $table->unique(['user_id', 'library_id', 'item_type', 'name']);
        });

        Schema::create('media_item_people', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);
            $table->string('name');
            $table->string('role')->nullable();
            $table->string('thumb', 500)->nullable();
            $table->unsignedSmallInteger('position')->default(0);

            $table->index('media_item_id');
            $table->index(['kind', 'name']);
        });

        Schema::table('media_streams', function (Blueprint $table) {
            $table->string('title')->nullable();
            $table->string('extended_display_title')->nullable();
            $table->string('language', 50)->nullable();
            $table->string('profile', 50)->nullable();
            $table->unsignedInteger('bitrate')->nullable();
            $table->decimal('frame_rate', 6, 3)->nullable();
            $table->boolean('is_forced')->default(false);
            $table->boolean('is_hearing_impaired')->default(false);
        });

        Schema::table('media_items', function (Blueprint $table) {
            $table->index(['library_id', 'type', 'year']);
            $table->index(['library_id', 'type', 'plex_added_at']);
        });

        // Covering indexes for filter counts: the facet queries read only these columns.
        Schema::table('media_versions', function (Blueprint $table) {
            $table->index(['media_item_id', 'video_resolution', 'hdr', 'video_codec', 'audio_channels', 'container', 'bitrate', 'audio_codec'], 'media_versions_facets_index');
        });

        Schema::table('media_streams', function (Blueprint $table) {
            $table->index(['media_version_id', 'stream_type', 'codec', 'language_code', 'is_external', 'language'], 'media_streams_facets_index');
        });

        Schema::table('media_item_tags', function (Blueprint $table) {
            $table->index(['media_item_id', 'kind', 'value'], 'media_item_tags_facets_index');
        });

        DB::table('media_items')
            ->whereIn('type', ['movie', 'show', 'episode', 'artist', 'album'])
            ->update(['needs_details' => true]);
    }

    public function down(): void
    {
        Schema::table('media_item_tags', function (Blueprint $table) {
            $table->dropIndex('media_item_tags_facets_index');
        });

        Schema::table('media_streams', function (Blueprint $table) {
            $table->dropIndex('media_streams_facets_index');
        });

        Schema::table('media_versions', function (Blueprint $table) {
            $table->dropIndex('media_versions_facets_index');
        });

        Schema::table('media_items', function (Blueprint $table) {
            $table->dropIndex(['library_id', 'type', 'year']);
            $table->dropIndex(['library_id', 'type', 'plex_added_at']);
        });

        Schema::table('media_streams', function (Blueprint $table) {
            $table->dropColumn(['title', 'extended_display_title', 'language', 'profile', 'bitrate', 'frame_rate', 'is_forced', 'is_hearing_impaired']);
        });

        Schema::dropIfExists('media_item_people');
        Schema::dropIfExists('saved_views');
    }
};
