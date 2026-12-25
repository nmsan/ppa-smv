<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts phase 5: a financial year is closed once every month in it is
 * closed, and signed off by the finance reviewer. Each fund's result for the
 * year is kept as it stood when the year was closed, for the yearly accounts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('financial_years', function (Blueprint $table) {
            $table->unsignedSmallInteger('start_year')->primary();   // the year it starts in, as entry numbers use
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('signed_off_at')->nullable();
            $table->foreignId('signed_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('results')->nullable();                     // fund id => the year's surplus (deficit negative), in cents
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('financial_years');
    }
};
