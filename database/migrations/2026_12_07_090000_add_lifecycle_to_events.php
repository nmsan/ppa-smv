<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An event's life beyond selling tickets: it can be cancelled (with a reason,
 * keeping all its records) or marked as held. Each event also has a category
 * and says who it is for. Existing events keep their status and become public
 * "other" events.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('category')->default('other')->after('description');
            $table->string('visibility')->default('public')->after('category');   // public | members
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamp('held_at')->nullable();
        });

        // Who was told what about an event. One row per person per notice, so a
        // notice is never sent to the same person twice and failures can be followed up.
        Schema::create('event_notices', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('kind');                    // cancelled | rescheduled
            $table->string('batch');                   // what was announced, e.g. the new date and venue
            $table->string('recipient_name');
            $table->string('recipient_email')->nullable();
            $table->string('recipient_phone')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->string('failed_reason')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'kind', 'batch']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_notices');
        Schema::table('events', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelled_by');
            $table->dropColumn(['category', 'visibility', 'cancelled_at', 'cancel_reason', 'held_at']);
        });
    }
};
