<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Phase 3 of the books (docs/design/accounts-plan.md): bank statements and
 * matching them to the books, the monthly reconciliation, cash counts,
 * approval of large payments, and closing months.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A month gets a row the first time it is closed; reopening keeps the row, and activitylog keeps the history.
        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->date('month')->unique();                  // the first day of the month
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reopen_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('cash_counts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->date('counted_on');
            $table->bigInteger('counted_cents');
            $table->bigInteger('book_cents');
            $table->bigInteger('difference_cents');           // counted less book: + over, - short
            $table->string('witness');
            $table->string('note')->nullable();
            $table->foreignId('counted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ledger_account_id', 'counted_on']);
        });

        Schema::create('bank_statements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('file_name');
            $table->date('first_on')->nullable();
            $table->date('last_on')->nullable();
            $table->unsignedInteger('lines_added')->default(0);
            $table->unsignedInteger('lines_already_in')->default(0);
            $table->unsignedInteger('lines_before_books')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bank_matches', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->string('kind');                           // auto | manual | opening | cancelled
            $table->foreignId('matched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('bank_statement_id')->constrained('bank_statements')->restrictOnDelete();
            $table->foreignUlid('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->date('line_on');
            $table->string('description');
            $table->string('reference')->nullable();
            $table->bigInteger('amount_cents');               // + into the bank, - out of it
            $table->bigInteger('balance_cents')->nullable();  // the statement's running balance, when it has one
            $table->string('fingerprint', 64);                // so a statement uploaded twice adds nothing
            $table->foreignUlid('bank_match_id')->nullable()->constrained('bank_matches')->nullOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['ledger_account_id', 'line_on']);
            $table->index(['ledger_account_id', 'fingerprint']);
        });

        // The books' side of a match: bank lines of journal entries, which are never changed, so they are linked here.
        Schema::create('bank_match_lines', function (Blueprint $table) {
            $table->foreignUlid('bank_match_id')->constrained('bank_matches')->cascadeOnDelete();
            $table->foreignUlid('journal_line_id')->unique()->constrained('journal_lines')->restrictOnDelete();
            $table->primary(['bank_match_id', 'journal_line_id']);
        });

        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->date('month');
            $table->bigInteger('statement_balance_cents');
            $table->bigInteger('book_balance_cents');
            $table->bigInteger('not_presented_cents');       // money out in the books, not yet on the statement
            $table->bigInteger('not_credited_cents');        // money in in the books, not yet on the statement
            $table->json('items');                           // what made up the two, as it stood
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ledger_account_id', 'month']);
        });

        Schema::create('payment_approvals', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->json('payload');                          // the payment form as sent, less the file
            $table->bigInteger('amount_cents');
            $table->date('entered_on');
            $table->string('counterparty');
            $table->string('description');
            $table->string('evidence_path')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('decision')->nullable();           // approved | rejected | withdrawn
            $table->string('reason')->nullable();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries')->restrictOnDelete();
            $table->timestamps();
        });

        // A deposit on the statement that nobody can explain yet is not income until it is: it waits here.
        $position = (int) DB::table('ledger_accounts')->where('code', 'held-for-others')->value('position');
        DB::table('ledger_accounts')->insertOrIgnore([
            'id' => (string) Str::ulid(),
            'code' => 'to-identify',
            'name' => 'Deposits to identify',
            'group' => 'we_owe',
            'active' => true,
            'position' => $position,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_approvals');
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('bank_match_lines');
        Schema::dropIfExists('bank_statement_lines');
        Schema::dropIfExists('bank_matches');
        Schema::dropIfExists('bank_statements');
        Schema::dropIfExists('cash_counts');
        Schema::dropIfExists('accounting_periods');
        DB::table('ledger_accounts')->where('code', 'to-identify')->delete();
    }
};
