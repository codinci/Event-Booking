<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignId('booking_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            // One row per admission: issuing twice hits this key instead of adding tickets.
            $table->unsignedInteger('sequence');
            // Printed on the ticket for typing in when a QR code can't be scanned.
            $table->string('code', 16)->unique();
            // Scans are looked up by hash. The token itself is only stored encrypted.
            $table->char('token_hash', 64)->unique();
            $table->text('token');
            $table->timestamp('checked_in_at')->nullable();
            $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('invalidated_at')->nullable();
            $table->timestamps();

            $table->unique(['booking_item_id', 'sequence']);
            $table->index(['event_id', 'invalidated_at', 'checked_in_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
    }
};
