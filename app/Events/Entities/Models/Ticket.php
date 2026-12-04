<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One person's way in. The QR code carries a random code that cannot be
 * guessed. It is looked up by a keyed hash and stored encrypted (like a NIC),
 * so the ticket link can be sent again but a copy of the database does not
 * give anyone working tickets.
 *
 * @property string $id
 * @property string $event_id
 * @property string $sale_id
 * @property string $ticket_type_id
 * @property int $number
 * @property string $code
 * @property int $place
 * @property int $price_cents
 * @property ?string $holder_name
 * @property ?CarbonImmutable $cancelled_at
 * @property ?CarbonImmutable $admitted_at
 * @property ?int $admitted_by
 */
class Ticket extends Model
{
    use HasUlids, LogsActivity;

    /** What may change after issue: being cancelled, being admitted, and whose name is on it. */
    private const CHANGEABLE = ['cancelled_at', 'admitted_at', 'admitted_by', 'holder_name', 'updated_at'];

    protected $guarded = [];

    protected $hidden = ['code', 'code_hash'];

    protected function casts(): array
    {
        return [
            'code' => 'encrypted',
            'number' => 'integer',
            'place' => 'integer',
            'price_cents' => 'integer',
            'cancelled_at' => 'immutable_datetime',
            'admitted_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $ticket): void {
            if (array_diff(array_keys($ticket->getDirty()), self::CHANGEABLE) !== []) {
                throw EventsException::ticketsAreFixed();
            }
        });
        static::deleting(fn () => throw EventsException::ticketsAreFixed());
    }

    public static function issue(TicketSale $sale, TicketType $type, int $number, int $place, Money $price): self
    {
        $code = Str::random(32);

        return new self([
            'event_id' => $sale->event_id,
            'sale_id' => $sale->id,
            'ticket_type_id' => $type->id,
            'number' => $number,
            'code' => $code,
            'code_hash' => self::codeHash($code),
            'place' => $place,
            'price_cents' => $price->cents,
        ]);
    }

    public function cancel(): void
    {
        $this->cancelled_at ??= CarbonImmutable::now();
    }

    /**
     * Puts a guest's name on the ticket; null or blank goes back to the buyer's
     * name. A used or cancelled ticket keeps its name, so the record of who came
     * in, or of what was cancelled, stays true.
     */
    public function nameHolder(?string $name): void
    {
        if ($this->isCancelled()) {
            throw EventsException::cancelledTicketKeepsName($this->label());
        }
        if ($this->admitted_at !== null) {
            throw EventsException::usedTicketKeepsName($this->label());
        }

        $name = trim((string) preg_replace('/\s+/', ' ', (string) $name));
        $this->holder_name = $name === '' ? null : $name;
    }

    /** Lets its holder in, once. A second scan is refused with when and by whom, to catch a copied ticket. */
    public function admit(User $by): void
    {
        if ($this->isCancelled()) {
            throw EventsException::ticketCancelled($this->label());
        }
        if ($this->admitted_at !== null) {
            throw EventsException::alreadyAdmitted($this->label(), $this->admitted_at->format('g:i a'), $this->admitter?->name ?? 'someone');
        }

        $this->admitted_at = CarbonImmutable::now();
        $this->admitted_by = $by->id;
    }

    public function isCancelled(): bool
    {
        return $this->cancelled_at !== null;
    }

    /** The number people read out at the gate or on the phone: T-0042. */
    public function label(): string
    {
        return sprintf('T-%04d', $this->number);
    }

    /** Tickets that still let someone in. */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('cancelled_at');
    }

    public function scopeWithCode(Builder $query, string $code): void
    {
        $query->where('code_hash', self::codeHash($code));
    }

    public static function codeHash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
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
    public function admitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admitted_by');
    }

    /** @return BelongsTo<TicketType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(TicketType::class, 'ticket_type_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logExcept(['code', 'code_hash', 'updated_at'])->logOnlyDirty()->dontLogEmptyChanges();
    }
}
