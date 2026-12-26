<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Music details from Plex: per audio stream the sample rate, bit depth, channel layout and loudness
     * analysis (loudness in LUFS, loudness range in LU, ReplayGain-style gains in dB, peaks as a 0-1 level),
     * and per item Plex's `ratingCount` (Last.fm listeners for tracks). Release types, styles and moods are
     * stored as `media_item_tags` kinds, so they need no columns. Music items already in the index are flagged
     * for a details read, so the next sync fills these in (a one-time pass over every track).
     */
    public function up(): void
    {
        Schema::table('media_streams', function (Blueprint $table) {
            $table->unsignedInteger('sampling_rate')->nullable();
            $table->unsignedTinyInteger('bit_depth')->nullable();
            $table->string('audio_channel_layout', 30)->nullable();
            $table->decimal('loudness', 5, 2)->nullable();
            $table->decimal('loudness_range', 5, 2)->nullable();
            $table->decimal('gain', 5, 2)->nullable();
            $table->decimal('album_gain', 5, 2)->nullable();
            $table->decimal('peak', 8, 6)->nullable();
            $table->decimal('album_peak', 8, 6)->nullable();
        });

        Schema::table('media_items', function (Blueprint $table) {
            $table->unsignedInteger('rating_count')->nullable();
        });

        DB::table('media_items')->whereIn('type', ['artist', 'album', 'track'])->update(['needs_details' => true]);
    }

    public function down(): void
    {
        Schema::table('media_items', function (Blueprint $table) {
            $table->dropColumn('rating_count');
        });

        Schema::table('media_streams', function (Blueprint $table) {
            $table->dropColumn(['sampling_rate', 'bit_depth', 'audio_channel_layout', 'loudness', 'loudness_range', 'gain', 'album_gain', 'peak', 'album_peak']);
        });
    }
};
