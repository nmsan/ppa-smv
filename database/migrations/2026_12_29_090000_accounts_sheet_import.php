<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts phase 6: bringing in the spreadsheet. Each import of a checked
 * mapping file is kept, with the file's fingerprint so the same file is
 * never brought in twice, and the finance reviewer signs it off as they do
 * the opening position. Its entries remember which import made them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_imports', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('file_name');
            $table->char('file_hash', 64)->unique();
            $table->unsignedInteger('entry_count');
            $table->date('first_date');
            $table->date('last_date');
            $table->foreignId('imported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('journal_entries', function (Blueprint $table) {
            $table->foreignUlid('import_id')->nullable()->after('reverses_id')->constrained('ledger_imports')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('import_id');
        });
        Schema::dropIfExists('ledger_imports');
    }
};
