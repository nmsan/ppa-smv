<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\OrderStatus;
use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Tickets someone is buying online. While pending and not expired it holds its
 * places, so nobody else can take them as the buyer pays. The prices are kept
 * as they were when ordered: that is what the buyer is asked to pay.
 *
 * @property string $id
 * @property string $event_id
 * @property string $code
 * @property string $buyer_name
 * @property ?string $buyer_phone
 * @property ?string $buyer_email
 * @property ?string $member_id
 * @property list<array{ticket_type_id: string, quantity: int, price_cents: int, people: int}> $lines
 * @property int $total_cents
 * @property OrderStatus $status
 * @property ?string $payment_reference
 * @property CarbonImmutable $expires_at
 * @property ?CarbonImmutable $paid_at
 * @property ?string $sale_id
 * @property ?CarbonImmutable $refunded_at
 * @property ?int $refunded_by
 * @property ?string $refund_reference
 * @property ?string $refund_note
 */
class TicketOrder extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected $hidden = ['code', 'code_hash'];

    protected function casts(): array
    {
        return [
            'code' => 'encrypted',
            'lines' => 'array',
            'total_cents' => 'integer',
            'status' => OrderStatus::class,
            'expires_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
        ];
    }

    /** @param  list<array{TicketType, int}>  $lines */
    public static function place(Event $event, string $buyerName, ?string $phone, ?string $email, ?Member $member, array $lines, CarbonImmutable $expiresAt): self
    {
        $blank = fn (?string $v) => $v === null || trim($v) === '' ? null : trim($v);
        $code = Str::random(32);
        $kept = [];
        $total = 0;
        foreach ($lines as [$type, $units]) {
            $kept[] = ['ticket_type_id' => $type->id, 'quantity' => $units, 'price_cents' => $type->price_cents, 'people' => $type->people];
            $total += $type->price_cents * $units;
        }

        return new self([
            'event_id' => $event->id,
            'code' => $code,
            'code_hash' => Ticket::codeHash($code),
            'buyer_name' => trim((string) preg_replace('/\s+/', ' ', $buyerName)),
            'buyer_phone' => $blank($phone),
            'buyer_email' => $blank($email),
            'member_id' => $member?->id,
            'lines' => $kept,
            'total_cents' => $total,
            'status' => OrderStatus::Pending,
            'expires_at' => $expiresAt,
        ]);
    }

    public function isPending(): bool
    {
        return $this->status === OrderStatus::Pending;
    }

    /**
     * Still open to a payment: waiting for one, or given up on (cancelled or
     * declined) when the gateway may yet report a payment for the same
     * reference, as when the buyer tries again on the same gateway page.
     */
    public function canTakePayment(): bool
    {
        return in_array($this->status, [OrderStatus::Pending, OrderStatus::Cancelled, OrderStatus::Declined], true);
    }

    public function total(): Money
    {
        return Money::fromCents($this->total_cents);
    }

    public function markPaid(TicketSale $sale): void
    {
        $this->status = OrderStatus::Paid;
        $this->paid_at = CarbonImmutable::now();
        $this->sale_id = $sale->id;
    }

    /** The bank refused the payment, or the buyer gave up ($cancelled). The places are freed. */
    public function markUnpaid(bool $cancelled): void
    {
        $this->status = $cancelled ? OrderStatus::Cancelled : OrderStatus::Declined;
    }

    public function markNeedsRefund(): void
    {
        $this->status = OrderStatus::NeedsRefund;
        $this->paid_at = CarbonImmutable::now();
    }

    /**
     * The money goes back outside the platform, through the gateway or the bank;
     * this records that it did, with the reference to trace it. Only once, and
     * only for a payment that issued no tickets.
     */
    public function markRefunded(User $by, string $reference, ?string $note): void
    {
        if ($this->status !== OrderStatus::NeedsRefund) {
            throw EventsException::notAwaitingRefund();
        }
        if (trim($reference) === '') {
            throw EventsException::refundNeedsReference();
        }

        $this->status = OrderStatus::Refunded;
        $this->refunded_at = CarbonImmutable::now();
        $this->refunded_by = $by->id;
        $this->refund_reference = trim($reference);
        $this->refund_note = $note === null || trim($note) === '' ? null : trim($note);
    }

    /** Orders still holding their places: pending, and not yet expired. */
    public function scopeHolding(Builder $query): void
    {
        $query->where('status', OrderStatus::Pending->value)->where('expires_at', '>', CarbonImmutable::now());
    }

    public function scopeWithCode(Builder $query, string $code): void
    {
        $query->where('code_hash', Ticket::codeHash($code));
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<TicketSale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(TicketSale::class, 'sale_id');
    }

    /** @return BelongsTo<User, $this> */
    public function refunder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'refunded_by');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logExcept(['code', 'code_hash', 'updated_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
