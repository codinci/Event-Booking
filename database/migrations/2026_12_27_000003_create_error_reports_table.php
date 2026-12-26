<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('error_reports', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64)->unique();
            $table->string('type');
            $table->string('message', 1000);
            $table->string('place');
            $table->unsignedInteger('occurrences');
            $table->string('last_request_id')->nullable();
            $table->dateTime('first_seen_at');
            $table->dateTime('last_seen_at')->index();
            $table->dateTime('resolved_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('error_reports');
    }
};
