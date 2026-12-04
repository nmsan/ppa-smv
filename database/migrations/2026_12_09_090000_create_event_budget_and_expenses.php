<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An event's budget (what it expects to bring in and spend) and the money it
 * actually spends. Expenses are entered by the people running the event and
 * verified by the treasurer (BR-010). A mistake is voided with a reason, never
 * edited or deleted, so the history stays (BR-008).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_budget_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('kind');                       // income | expense
            $table->string('category');                   // IncomeCategory or ExpenseCategory
            $table->string('description')->nullable();
            $table->bigInteger('estimated_cents');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'kind']);
        });

        Schema::create('event_expenses', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->restrictOnDelete();
            $table->string('category');
            $table->string('payee');
            $table->string('description')->nullable();
            $table->bigInteger('amount_cents');
            $table->date('spent_on');
            $table->string('receipt_path')->nullable();  // on the private disk; downloaded through the app
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'voided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_expenses');
        Schema::dropIfExists('event_budget_lines');
    }
};
