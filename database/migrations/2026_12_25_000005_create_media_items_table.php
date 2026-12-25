<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('media_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('library_id')->constrained()->cascadeOnDelete();
            $table->string('rating_key', 20);
            $table->string('type', 10);
            $table->string('parent_rating_key', 20)->nullable();
            $table->string('grandparent_rating_key', 20)->nullable();
            $table->string('guid')->nullable();
            $table->string('merge_key', 120)->nullable();
            $table->string('title', 500);
            $table->string('title_sort', 500)->nullable();
            $table->string('original_title', 500)->nullable();
            $table->string('parent_title', 500)->nullable();
            $table->string('grandparent_title', 500)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->unsignedInteger('index')->nullable();
            $table->unsignedInteger('parent_index')->nullable();
            $table->text('summary')->nullable();
            $table->string('content_rating', 50)->nullable();
            $table->string('studio')->nullable();
            $table->date('originally_available_at')->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->unsignedInteger('leaf_count')->nullable();
            $table->unsignedInteger('child_count')->nullable();
            $table->decimal('audience_rating', 3, 1)->nullable();
            $table->string('thumb')->nullable();
            $table->string('art')->nullable();
            $table->timestamp('plex_added_at')->nullable();
            $table->timestamp('plex_updated_at')->nullable();
            $table->timestamp('details_synced_at')->nullable();
            $table->boolean('needs_details')->default(false);
            $table->unsignedBigInteger('last_seen_run_id')->nullable();
            $table->timestamps();

            $table->unique(['library_id', 'rating_key']);
            $table->index(['library_id', 'type', 'title_sort']);
            $table->index(['library_id', 'parent_rating_key']);
            $table->index(['library_id', 'grandparent_rating_key']);
            $table->index('merge_key');
            $table->index(['library_id', 'needs_details']);
            $table->index(['library_id', 'last_seen_run_id']);
        });

        Schema::create('media_item_external_ids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 10);
            $table->string('value', 100);

            $table->unique(['media_item_id', 'provider']);
            $table->index(['provider', 'value']);
        });

        Schema::create('media_item_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('value');

            $table->index('media_item_id');
            $table->index(['kind', 'value']);
        });

        Schema::create('media_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('plex_media_id')->nullable();
            $table->string('video_resolution', 20)->nullable();
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->string('video_codec', 30)->nullable();
            $table->string('video_profile', 50)->nullable();
            $table->string('video_frame_rate', 20)->nullable();
            $table->string('hdr', 20)->nullable();
            $table->string('audio_codec', 30)->nullable();
            $table->unsignedTinyInteger('audio_channels')->nullable();
            $table->string('audio_profile', 50)->nullable();
            $table->unsignedInteger('bitrate')->nullable();
            $table->string('container', 20)->nullable();
            $table->unsignedInteger('duration')->nullable();

            $table->index('media_item_id');
        });

        Schema::create('media_parts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_version_id')->constrained()->cascadeOnDelete();
            $table->foreignId('media_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('plex_part_id')->nullable();
            $table->text('file')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('container', 20)->nullable();
            $table->unsignedInteger('duration')->nullable();

            $table->index('media_version_id');
            $table->index('media_item_id');
        });

        Schema::create('media_streams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('media_version_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('stream_type');
            $table->string('codec', 30)->nullable();
            $table->string('language_code', 10)->nullable();
            $table->string('language_tag', 20)->nullable();
            $table->unsignedTinyInteger('channels')->nullable();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_external')->default(false);
            $table->string('display_title')->nullable();

            $table->index('media_version_id');
            $table->index(['stream_type', 'language_code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_streams');
        Schema::dropIfExists('media_parts');
        Schema::dropIfExists('media_versions');
        Schema::dropIfExists('media_item_tags');
        Schema::dropIfExists('media_item_external_ids');
        Schema::dropIfExists('media_items');
    }
};
