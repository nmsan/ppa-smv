<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The timetable for the day of an event, and the files that belong to it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_schedule_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('starts_at', 5);                      // "18:30", on the day of the event
            $table->string('ends_at', 5)->nullable();
            $table->string('title');
            $table->text('notes')->nullable();
            $table->foreignUlid('lead_id')->nullable()->constrained('event_committee_members')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'starts_at']);
        });

        Schema::create('event_documents', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('title');
            $table->string('kind');                              // DocumentKind
            $table->string('path');                              // on the private disk
            $table->string('original_name');
            $table->string('mime_type');
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'kind']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_documents');
        Schema::dropIfExists('event_schedule_items');
    }
};
