<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The members organising one event, and the work handed out to them. This
 * committee is separate from the association's committee-member role and
 * from the event's admins: being on it gives no admin portal access.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_committee_members', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignUlid('member_id')->constrained('members')->restrictOnDelete();
            $table->string('responsibility')->nullable();       // "Food", "Sound": free text
            $table->boolean('is_coordinator')->default(false);  // at most one per event
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            // Removing someone keeps the row, so the tasks they did keep their name.
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['event_id', 'member_id']);
        });

        Schema::create('event_tasks', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('title');
            $table->text('details')->nullable();
            $table->foreignUlid('assignee_id')->nullable()->constrained('event_committee_members')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->string('priority')->default('normal');      // low | normal | high
            $table->string('status')->default('to_do');         // to_do | doing | done
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'status']);
            $table->index(['status', 'due_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_tasks');
        Schema::dropIfExists('event_committee_members');
    }
};
