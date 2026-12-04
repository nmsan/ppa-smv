<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tickets bought online. An order holds its places until it expires, while the
 * buyer pays; once the gateway confirms the payment it becomes a ticket sale.
 * Its own code (stored encrypted, found by hash) is the buyer's link to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_orders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('event_id')->constrained('events')->restrictOnDelete();
            $table->text('code');
            $table->string('code_hash', 64)->unique();
            $table->string('buyer_name');
            $table->string('buyer_phone')->nullable();
            $table->string('buyer_email')->nullable();
            $table->foreignUlid('member_id')->nullable()->constrained('members')->nullOnDelete();
            $table->json('lines');                                           // [{ticket_type_id, quantity, price_cents, people}]
            $table->bigInteger('total_cents');
            $table->string('status')->default('pending');                   // pending | paid | declined | cancelled | needs_refund
            $table->string('payment_reference')->nullable()->index();
            $table->timestamp('expires_at');
            $table->timestamp('paid_at')->nullable();
            $table->foreignUlid('sale_id')->nullable()->constrained('ticket_sales')->nullOnDelete();
            $table->timestamps();

            $table->index(['event_id', 'status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_orders');
    }
};
