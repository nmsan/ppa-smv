<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Accounts phase 2: money from the rest of the platform.
 *
 * - "To be placed": records made before their entries were posted automatically
 *   are backfilled into it, because nobody wrote down which cash or bank they
 *   went to; the treasurer clears it with transfers.
 * - Handovers: a collector hands cash to the treasurer or banks it. The
 *   collector starts it, the receiver confirms it, and only then is it posted.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('ledger_accounts')->insertOrIgnore([
            'id' => (string) Str::ulid(),
            'code' => 'to-be-placed',
            'name' => 'To be placed',
            'group' => 'money',
            'kind' => 'unplaced',
            'details' => 'Money recorded elsewhere in the platform before it was posted to the books. Move it to where it really is.',
            'active' => true,
            'position' => 3,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('cash_handovers', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('from_account_id')->constrained('ledger_accounts');
            $table->foreignUlid('to_account_id')->constrained('ledger_accounts');
            $table->bigInteger('amount_cents');
            $table->date('handed_on');
            $table->string('note')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('journal_entry_id')->nullable()->constrained('journal_entries');
            $table->timestamps();
            $table->index(['from_account_id', 'confirmed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_handovers');
        DB::table('ledger_accounts')->where('code', 'to-be-placed')->delete();
    }
};
