<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sponsors and donations managed from the event. They stay Fundraising
 * contributions (one set of records), and the event points at its
 * fundraising event. Packages and pledges belong to the fundraising event,
 * so they also work for project drives that have no event.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignUlid('fundraising_event_id')->nullable()->unique()->constrained('fundraising_events')->nullOnDelete();
        });

        Schema::create('sponsorship_packages', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('fundraising_event_id')->constrained('fundraising_events')->cascadeOnDelete();
            $table->string('name');                   // Gold, Silver
            $table->bigInteger('amount_cents');
            $table->json('benefits');                 // ["Logo on the banner", "Table for 10"]
            $table->timestamps();

            $table->unique(['fundraising_event_id', 'name']);
        });

        // A sponsor's promise: a package or an agreed amount. Payments are contributions that point at it.
        Schema::create('sponsorship_pledges', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('fundraising_event_id')->constrained('fundraising_events')->restrictOnDelete();
            $table->foreignUlid('supporter_id')->constrained('supporters')->restrictOnDelete();
            $table->foreignUlid('package_id')->nullable()->constrained('sponsorship_packages')->nullOnDelete();
            $table->bigInteger('amount_cents');
            $table->date('agreed_on');
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();
        });

        // Each promised benefit, ticked when it has been given.
        Schema::create('pledge_benefits', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('pledge_id')->constrained('sponsorship_pledges')->cascadeOnDelete();
            $table->string('description');
            $table->timestamp('delivered_at')->nullable();
            $table->foreignId('delivered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('contributions', function (Blueprint $table) {
            $table->foreignUlid('pledge_id')->nullable()->constrained('sponsorship_pledges')->restrictOnDelete();
            // Hidden from the public boards and reports, never from the treasurer.
            $table->boolean('anonymous')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('contributions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('pledge_id');
            $table->dropColumn('anonymous');
        });
        Schema::dropIfExists('pledge_benefits');
        Schema::dropIfExists('sponsorship_pledges');
        Schema::dropIfExists('sponsorship_packages');
        Schema::table('events', fn (Blueprint $table) => $table->dropConstrainedForeignId('fundraising_event_id'));
    }
};
