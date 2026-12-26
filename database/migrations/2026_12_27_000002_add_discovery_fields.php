<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('category', 32)->nullable();
            $table->text('venue_details')->nullable();
            $table->json('gallery_urls')->nullable();
            // The catalog always asks for published events by start time.
            $table->index(['status', 'starts_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->text('organizer_bio')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['status', 'starts_at']);
            $table->dropColumn(['category', 'venue_details', 'gallery_urls']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('organizer_bio');
        });
    }
};
