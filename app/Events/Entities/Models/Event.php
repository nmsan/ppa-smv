<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\EventStatus;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Something the association holds and sells tickets for: a dinner dance, a
 * reunion, a match. Kept small on purpose: tickets come first, and planning,
 * budget and expenses will hang off the event later.
 *
 * @property string $id
 * @property string $name
 * @property ?string $venue
 * @property CarbonImmutable $starts_at
 * @property ?string $description
 * @property EventStatus $status
 * @property ?CarbonImmutable $sales_close_at
 * @property ?int $capacity
 * @property ?string $artwork_path
 */
class Event extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'sales_close_at' => 'immutable_datetime',
            'status' => EventStatus::class,
            'capacity' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $event): void {
            $event->name = trim((string) preg_replace('/\s+/', ' ', (string) $event->name));
            if ($event->name === '') {
                throw EventsException::needsName();
            }
        });
    }

    public static function plan(
        string $name,
        DateTimeInterface $startsAt,
        ?string $venue,
        ?string $description,
        ?DateTimeInterface $salesCloseAt,
        ?int $capacity,
        User $createdBy,
    ): self {
        $event = new self(['status' => EventStatus::Draft, 'created_by' => $createdBy->id]);
        $event->describe($name, $startsAt, $venue, $description, $salesCloseAt, $capacity);

        return $event;
    }

    /** The details anyone managing the event may change. Capacity never drops below the people already sold. */
    public function describe(
        string $name,
        DateTimeInterface $startsAt,
        ?string $venue,
        ?string $description,
        ?DateTimeInterface $salesCloseAt,
        ?int $capacity,
    ): void {
        if ($capacity !== null && $this->exists && $capacity < ($sold = $this->peopleSold())) {
            throw EventsException::capacityBelowSold($sold);
        }

        $blank = fn (?string $v) => $v === null || trim($v) === '' ? null : trim($v);
        $this->fill([
            'name' => $name,
            'starts_at' => $startsAt,
            'venue' => $blank($venue),
            'description' => $blank($description),
            'sales_close_at' => $salesCloseAt,
            'capacity' => $capacity,
        ]);
    }

    public function openSales(): void
    {
        if ($this->status === EventStatus::OnSale) {
            throw EventsException::alreadyOnSale();
        }
        if (! $this->ticketTypes()->where('on_sale', true)->exists()) {
            throw EventsException::needsTicketTypeToOpen();
        }
        $this->status = EventStatus::OnSale;
    }

    public function closeSales(): void
    {
        if ($this->status !== EventStatus::OnSale) {
            throw EventsException::notOnSale();
        }
        $this->status = EventStatus::Closed;
    }

    /** Selling is allowed only while on sale and before the closing time, if there is one. */
    public function ensureSelling(DateTimeInterface $now): void
    {
        if ($this->status !== EventStatus::OnSale) {
            throw EventsException::notOnSale();
        }
        if ($this->sales_close_at !== null && $this->sales_close_at->lessThan($now)) {
            throw EventsException::salesClosedOn($this->sales_close_at->format('j M Y, g.i a'));
        }
    }

    /**
     * People are let in only from the start of the event's day until noon the
     * next day, so a ticket cannot be used early and a dance that runs past
     * midnight still has its gate. A draft event never opens.
     */
    public function gateIsOpen(DateTimeInterface $now): bool
    {
        return $this->status !== EventStatus::Draft
            && $now >= $this->gateOpensAt()
            && $now < $this->gateClosesAt();
    }

    public function ensureGateOpen(DateTimeInterface $now): void
    {
        if ($this->status === EventStatus::Draft) {
            throw EventsException::eventNotFound();
        }
        if ($now < $this->gateOpensAt()) {
            throw EventsException::gateNotOpenYet($this->gateOpensAt()->format('l j F'));
        }
        if ($now >= $this->gateClosesAt()) {
            throw EventsException::gateClosed();
        }
    }

    public function gateOpensAt(): CarbonImmutable
    {
        return $this->starts_at->startOfDay();
    }

    public function gateClosesAt(): CarbonImmutable
    {
        return $this->starts_at->startOfDay()->addDay()->setTime(12, 0);
    }

    /** Puts new artwork on the tickets (null for the plain design). Returns the file it replaces, to delete. */
    public function useArtwork(?string $path): ?string
    {
        $old = $this->artwork_path;
        $this->artwork_path = $path;

        return $old === $path ? null : $old;
    }

    /** People holding a ticket that has not been cancelled. */
    public function peopleSold(): int
    {
        return Ticket::query()->where('event_id', $this->id)->valid()->count();
    }

    /** Null when the event has no capacity. */
    public function placesLeft(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->peopleSold());
    }

    /** Called inside the sale's transaction, after the event row is locked. */
    public function nextTicketNumber(): int
    {
        return (int) Ticket::query()->where('event_id', $this->id)->max('number') + 1;
    }

    /** @return HasMany<TicketType, $this> */
    public function ticketTypes(): HasMany
    {
        return $this->hasMany(TicketType::class)->orderBy('position');
    }

    /** @return HasMany<TicketSale, $this> */
    public function sales(): HasMany
    {
        return $this->hasMany(TicketSale::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function admins(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'event_admins')->withTimestamps();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
