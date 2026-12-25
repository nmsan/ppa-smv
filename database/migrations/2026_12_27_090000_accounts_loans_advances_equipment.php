<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts phase 4: who lent us money, what suppliers were paid in advance
 * or agreed to be paid, and the equipment the association owns. Each keeps
 * only who and what; the amounts are the journal lines that name it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loans', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('lender');
            $table->foreignUlid('supporter_id')->nullable()->constrained('supporters')->nullOnDelete();
            $table->foreignUlid('fund_id')->nullable()->constrained('funds')->restrictOnDelete();   // what it was lent for; forgiveness becomes a donation to it
            $table->date('received_on');
            $table->bigInteger('in_opening_cents')->default(0);  // still owed when the books were opened, so already in the opening balance
            $table->string('terms')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('supplier_advances', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('supplier');
            $table->string('description');
            $table->foreignUlid('fund_id')->nullable()->constrained('funds')->restrictOnDelete();
            $table->bigInteger('agreed_cents')->nullable();      // the commitment: a memo for the committee, not a debt
            $table->date('agreed_on')->nullable();
            $table->bigInteger('in_opening_cents')->default(0);
            $table->string('evidence_path')->nullable();          // the agreement or quotation
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('equipment_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('description')->nullable();
            $table->string('serial_number')->nullable();
            $table->date('acquired_on')->nullable();
            $table->bigInteger('cost_cents')->nullable();
            $table->boolean('on_books')->default(false);         // on the balance sheet, rather than spent when bought
            $table->bigInteger('in_opening_cents')->default(0);
            $table->string('holder')->nullable();
            $table->string('location')->nullable();
            $table->date('disposed_on')->nullable();
            $table->string('disposal_note')->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // A payment above the limit may be for an advance, a loan repayment or equipment, not only the Pay form.
        Schema::table('payment_approvals', function (Blueprint $table) {
            $table->string('purpose')->nullable()->after('payload');   // null: the Pay form; advance | loan | equipment
            $table->string('purpose_id')->nullable()->after('purpose');
        });
    }

    public function down(): void
    {
        Schema::table('payment_approvals', function (Blueprint $table) {
            $table->dropColumn(['purpose', 'purpose_id']);
        });
        Schema::dropIfExists('equipment_items');
        Schema::dropIfExists('supplier_advances');
        Schema::dropIfExists('loans');
    }
};
