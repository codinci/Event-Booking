<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table) {
            // When the money was confirmed. Row timestamps move with SMS and email updates.
            $table->timestamp('paid_at')->nullable();
            // The event's end as advertised when the customer paid. Moving the event
            // earlier afterwards must not release this money sooner.
            $table->dateTime('event_ends_at')->nullable();
            $table->index(['organizer_id', 'status']);
        });

        // Existing payments keep their stored shares; only the new columns are filled in.
        DB::table('payment_attempts')->update([
            'event_ends_at' => DB::raw('(select events.ends_at from events inner join bookings on bookings.event_id = events.id where bookings.id = payment_attempts.booking_id)'),
        ]);
        DB::table('payment_attempts')->whereIn('status', ['succeeded', 'late_success'])
            ->update(['paid_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table) {
            // MySQL needs an index on the foreign key before the composite one can go.
            $table->index('organizer_id');
            $table->dropIndex(['organizer_id', 'status']);
            $table->dropColumn(['paid_at', 'event_ends_at']);
        });
    }
};
