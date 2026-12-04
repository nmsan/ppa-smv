<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\PaymentMethod;
use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\Member;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One buyer's payment for tickets: a ledger line, like a contribution. It is
 * never edited or deleted. A mistake is voided once with a reason, which
 * cancels its tickets, and the right sale is recorded again.
 *
 * @property string $id
 * @property string $event_id
 * @property string $buyer_name
 * @property ?string $buyer_phone
 * @property ?string $buyer_email
 * @property ?string $member_id
 * @property PaymentMethod $payment_method
 * @property ?string $reference
 * @property ?string $note
 * @property int $total_cents
 * @property ?int $sold_by
 * @property ?CarbonImmutable $voided_at
 * @property ?string $void_reason
 * @property ?CarbonImmutable $tickets_sent_at
 * @property CarbonImmutable $created_at
 */
class TicketSale extends Model
{
    use HasUlids, LogsActivity;

    /** What may change after a sale is recorded: voiding it, and noting when its tickets were emailed. */
    private const CHANGEABLE = ['voided_at', 'voided_by', 'void_reason', 'tickets_sent_at', 'updated_at'];

    protected $guarded = [];

    /** @var list<array{TicketType, int}> what was bought, until the tickets are issued */
    private array $lines = [];

    protected function casts(): array
    {
        return [
            'payment_method' => PaymentMethod::class,
            'total_cents' => 'integer',
            'voided_at' => 'immutable_datetime',
            'tickets_sent_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $sale): void {
            if (array_diff(array_keys($sale->getDirty()), self::CHANGEABLE) !== [] || $sale->getOriginal('voided_at') !== null) {
                throw EventsException::salesAreFixed();
            }
        });
        static::deleting(fn () => throw EventsException::salesAreFixed());
    }

    /**
     * The total is worked out from the ticket types' prices; nobody types it.
     * $soldBy is null for a sale paid online.
     *
     * @param  list<array{TicketType, int}>  $lines  each ticket type with the units bought
     */
    public static function record(
        Event $event,
        string $buyerName,
        ?string $phone,
        ?string $email,
        ?Member $member,
        PaymentMethod $method,
        ?string $reference,
        ?string $note,
        array $lines,
        ?User $soldBy,
    ): self {
        $blank = fn (?string $v) => $v === null || trim($v) === '' ? null : trim($v);
        $total = Money::zero();
        foreach ($lines as [$type, $units]) {
            $total = $total->add(Money::fromCents($type->price_cents * $units));
        }

        $sale = new self([
            'event_id' => $event->id,
            'buyer_name' => trim((string) preg_replace('/\s+/', ' ', $buyerName)),
            'buyer_phone' => $blank($phone),
            'buyer_email' => $blank($email),
            'member_id' => $member?->id,
            'payment_method' => $method,
            'reference' => $blank($reference),
            'note' => $blank($note),
            'total_cents' => $total->cents,
            'sold_by' => $soldBy?->id,
        ]);
        $sale->lines = $lines;

        return $sale;
    }

    /**
     * One ticket per person, numbered on from the event's last ticket. A unit's
     * price is shared between its tickets, the odd cents on the first, so the
     * tickets always add up to the sale.
     *
     * @return list<Ticket>
     */
    public function issueTickets(): array
    {
        $number = Event::query()->findOrFail($this->event_id)->nextTicketNumber();
        $tickets = [];

        foreach ($this->lines as [$type, $units]) {
            $share = intdiv($type->price_cents, $type->people);
            $odd = $type->price_cents - $share * $type->people;
            for ($unit = 0; $unit < $units; $unit++) {
                for ($place = 1; $place <= $type->people; $place++) {
                    $ticket = Ticket::issue($this, $type, $number++, $place, Money::fromCents($share + ($place === 1 ? $odd : 0)));
                    $ticket->save();
                    $tickets[] = $ticket;
                }
            }
        }
        $this->lines = [];

        return $tickets;
    }

    /** Voiding cancels every ticket of the sale; the sale stays in the history. */
    public function void(string $reason, User $by): void
    {
        if ($this->isVoided()) {
            throw EventsException::alreadyVoided();
        }
        if (trim($reason) === '') {
            throw EventsException::voidNeedsReason();
        }

        $this->voided_at = CarbonImmutable::now();
        $this->voided_by = $by->id;
        $this->void_reason = trim($reason);
        $this->save();

        foreach ($this->tickets()->valid()->get() as $ticket) {
            $ticket->cancel();
            $ticket->save();
        }
    }

    public function markTicketsSent(): void
    {
        $this->tickets_sent_at = CarbonImmutable::now();
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function total(): Money
    {
        return Money::fromCents($this->total_cents);
    }

    /** Only sales that count: voided ones stay in the history but add nothing. */
    public function scopeCounting(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class, 'sale_id');
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return BelongsTo<User, $this> */
    public function seller(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sold_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logOnlyDirty();
    }
}
