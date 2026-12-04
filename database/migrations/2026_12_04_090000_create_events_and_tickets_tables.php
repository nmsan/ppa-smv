<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Events and their tickets. An event has ticket types (Member, Couple, Table
 * of 10); a sale is one buyer's payment and issues one ticket per person.
 * Sales are never edited or deleted: a mistake is voided with a reason, which
 * cancels its tickets. Event admins look after the events they are appointed to.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('venue')->nullable();
            $table->dateTime('starts_at');
            $table->text('description')->nullable();
            $table->string('status')->default('draft')->index();            // draft | on_sale | closed
            $table->dateTime('sales_close_at')->nullable();
            $table->unsignedInteger('capacity')->nullable();                 // people, across every ticket type
            $table->string('artwork_path')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('event_admins', function (Blueprint $table) {
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->primary(['event_id', 'user_id']);
        });

        Schema::create('ticket_types', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('price_cents');                               // for one unit (a couple, a table)
            $table->unsignedSmallInteger('people')->default(1);              // people one unit admits
            $table->unsignedInteger('quantity')->nullable();                 // units that may be sold
            $table->boolean('members_only')->default(false);
            $table->boolean('on_sale')->default(true);
            $table->string('colour')->nullable();
            $table->string('artwork_path')->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();

            $table->unique(['event_id', 'name']);
        });

        Schema::create('ticket_sales', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->restrictOnDelete();
            $table->string('buyer_name');
            $table->string('buyer_phone')->nullable();
            $table->string('buyer_email')->nullable();
            $table->foreignUlid('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->string('payment_method');                                // cash | bank_transfer | other
            $table->string('reference')->nullable();                         // slip or transfer reference
            $table->string('note')->nullable();
            $table->bigInteger('total_cents');
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason')->nullable();
            $table->timestamps();

            $table->index(['event_id', 'voided_at']);
        });

        Schema::create('tickets', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->restrictOnDelete();
            $table->foreignUlid('sale_id')->constrained('ticket_sales')->restrictOnDelete();
            $table->foreignUlid('ticket_type_id')->constrained('ticket_types')->restrictOnDelete();
            $table->unsignedInteger('number');                               // shown as T-0042
            $table->text('code');                                            // encrypted; behind the QR code
            $table->string('code_hash', 64)->unique();
            $table->unsignedSmallInteger('place')->default(1);               // 2 of a couple, 4 of a table
            $table->bigInteger('price_cents');                               // its share of the unit price
            $table->string('holder_name')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('admitted_at')->nullable();
            $table->foreignId('admitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['event_id', 'number']);
            $table->index(['ticket_type_id', 'cancelled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tickets');
        Schema::dropIfExists('ticket_sales');
        Schema::dropIfExists('ticket_types');
        Schema::dropIfExists('event_admins');
        Schema::dropIfExists('events');
    }
};
