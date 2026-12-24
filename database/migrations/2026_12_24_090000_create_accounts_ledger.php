<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * The association's books (docs/design/accounts-plan.md, phase 1): a short
 * fixed chart of accounts, funds, and journal entries kept in double entry.
 * Each line is signed: positive is a debit, negative a credit, and the lines
 * of an entry add up to zero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('code')->unique();                 // stable name used in code: bank, membership-fees...
            $table->string('name');
            $table->string('group')->index();                 // money | owed_to_us | we_owe | funds | income | expenditure
            $table->string('kind')->nullable();               // money only: bank | cash | provider
            $table->string('expense_category')->nullable();   // expenditure only: the Events ExpenseCategory it stands for
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete(); // cash held by a person
            $table->string('details')->nullable();            // e.g. a bank account number; never in code
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('funds', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name')->unique();
            $table->string('kind')->index();                  // general | event | restricted
            $table->foreignUlid('event_id')->nullable()->unique()->constrained('events')->restrictOnDelete();
            $table->string('description')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('journal_sequences', function (Blueprint $table) {
            $table->string('series', 1);                      // R receipts, V payment vouchers, J journals
            $table->unsignedSmallInteger('year');             // the year the financial year starts in
            $table->unsignedInteger('last_number')->default(0);
            $table->primary(['series', 'year']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('number')->unique();
            $table->string('kind')->index();                  // receipt | payment | transfer | fund_transfer | adjustment | opening | reversal
            $table->date('entered_on')->index();
            $table->string('description');
            $table->string('counterparty')->nullable();       // received from / paid to
            $table->string('reference')->nullable();          // slip, transfer or bank reference
            $table->string('cheque_number')->nullable();
            $table->string('paper_receipt_number')->nullable();
            $table->string('evidence_path')->nullable();      // bill or receipt, on the private disk
            $table->string('no_evidence_reason')->nullable();
            $table->foreignUlid('reverses_id')->nullable()->unique()->constrained('journal_entries')->restrictOnDelete();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
            $table->foreignUlid('ledger_account_id')->constrained('ledger_accounts')->restrictOnDelete();
            $table->foreignUlid('fund_id')->nullable()->constrained('funds')->restrictOnDelete();
            $table->bigInteger('amount_cents');               // + debit, - credit
            $table->string('memo')->nullable();
            $table->nullableMorphs('source');                 // the record this line came from, e.g. an event_expense
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->index(['ledger_account_id', 'journal_entry_id']);
            $table->index(['fund_id', 'journal_entry_id']);
        });

        $this->seedChart();

        // The finance reviewer signs off what the treasurer enters. Tests make roles
        // with RoleSeeder; an existing database gets the new one here.
        $roles = config('permission.table_names.roles', 'roles');
        if (Schema::hasTable($roles) && ! DB::table($roles)->where(['name' => 'finance-reviewer', 'guard_name' => 'web'])->exists()) {
            DB::table($roles)->insert(['name' => 'finance-reviewer', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('journal_sequences');
        Schema::dropIfExists('funds');
        Schema::dropIfExists('ledger_accounts');
    }

    /** The chart of accounts from the plan (section 3) and the general fund. */
    private function seedChart(): void
    {
        $now = now();
        $chart = [
            ['bank', 'Bank – ComBank Madampe', 'money', 'bank', null],
            ['cash-treasurer', 'Cash – Treasurer', 'money', 'cash', null],
            ['provider', 'Held by the payment provider', 'money', 'provider', null],
            ['advances-paid', 'Advances paid', 'owed_to_us', null, null],
            ['owed-to-us', 'Money owed to us', 'owed_to_us', null, null],
            ['equipment', 'Equipment', 'owed_to_us', null, null],
            ['loans-received', 'Loans received', 'we_owe', null, null],
            ['bills-owed', 'Bills owed', 'we_owe', null, null],
            ['held-for-others', 'Money held for others', 'we_owe', null, null],
            ['fund-balances', 'Fund balances', 'funds', null, null],
            ['membership-fees', 'Membership fees', 'income', null, null],
            ['donations', 'Donations', 'income', null, null],
            ['sponsorships', 'Sponsorships', 'income', null, null],
            ['sponsorships-in-kind', 'Sponsorships in kind', 'income', null, null],
            ['tickets', 'Tickets', 'income', null, null],
            ['stalls-sales', 'Stalls & sales', 'income', null, null],
            ['interest', 'Interest', 'income', null, null],
            ['other-income', 'Other income', 'income', null, null],
            ['venue', 'Venue', 'expenditure', null, 'venue'],
            ['food', 'Food & drinks', 'expenditure', null, 'food'],
            ['sound-lights', 'Sound & lights', 'expenditure', null, 'sound_lights'],
            ['decorations', 'Decorations', 'expenditure', null, 'decorations'],
            ['printing', 'Printing & stationery', 'expenditure', null, 'printing'],
            ['prizes', 'Prizes, gifts & souvenirs', 'expenditure', null, 'prizes'],
            ['transport', 'Transport', 'expenditure', null, 'transport'],
            ['bank-charges', 'Bank charges', 'expenditure', null, 'other'],
            ['provider-fees', 'Payment provider fees', 'expenditure', null, 'other'],
            ['membership-cards', 'Membership cards', 'expenditure', null, 'printing'],
            ['cash-over-short', 'Cash over/short', 'expenditure', null, 'other'],
            ['other-expenses', 'Other expenses', 'expenditure', null, 'other'],
        ];

        foreach ($chart as $position => [$code, $name, $group, $kind, $category]) {
            DB::table('ledger_accounts')->insert([
                'id' => (string) Str::ulid(),
                'code' => $code,
                'name' => $name,
                'group' => $group,
                'kind' => $kind,
                'expense_category' => $category,
                'active' => true,
                'position' => $position,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('funds')->insert([
            'id' => (string) Str::ulid(),
            'name' => 'General fund',
            'kind' => 'general',
            'description' => 'Fees, bank charges and everything not given for a particular purpose.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
};
