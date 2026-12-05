<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\EventCategory;
use App\Events\Entities\EventStatus;
use App\Events\Entities\EventVisibility;
use App\Events\UseCases\Exceptions\EventsException;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Something the association holds and sells tickets for: a dinner dance, a
 * reunion, a match. Its life: draft → on sale → sales closed → held, or
 * cancelled at any point before it is held. Held and cancelled events keep
 * every record but no longer change (BR-009).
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
 * @property EventCategory $category
 * @property EventVisibility $visibility
 * @property ?CarbonImmutable $cancelled_at
 * @property ?int $cancelled_by
 * @property ?string $cancel_reason
 * @property ?CarbonImmutable $held_at
 * @property ?string $fundraising_event_id
 * @property-read ?FundraisingEvent $fundraisingEvent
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
            'category' => EventCategory::class,
            'visibility' => EventVisibility::class,
            'cancelled_at' => 'immutable_datetime',
            'held_at' => 'immutable_datetime',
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
        $event = new self([
            'status' => EventStatus::Draft,
            'category' => EventCategory::Other,
            'visibility' => EventVisibility::Public,
            'created_by' => $createdBy->id,
        ]);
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
        $this->ensureNotOver();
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

    /** What kind of event it is and who it is for. */
    public function classify(EventCategory $category, EventVisibility $visibility): void
    {
        $this->ensureNotOver();
        $this->category = $category;
        $this->visibility = $visibility;
    }

    public function isMembersOnly(): bool
    {
        return $this->visibility === EventVisibility::Members;
    }

    /** A published event needs a venue and a date still to come (BR-004), and something to sell. */
    public function openSales(DateTimeInterface $now): void
    {
        $this->ensureNotOver();
        if ($this->status === EventStatus::OnSale) {
            throw EventsException::alreadyOnSale();
        }
        if ($this->venue === null) {
            throw EventsException::needsVenueToOpen();
        }
        if ($this->starts_at <= $now) {
            throw EventsException::startedAlready();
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

    /**
     * Stops everything: sales, online orders and the gate. Tickets already
     * sold stay on record until each sale is refunded and voided.
     */
    public function cancel(string $reason, User $by, DateTimeInterface $now): void
    {
        $this->ensureNotOver();
        $reason = trim($reason);
        if ($reason === '') {
            throw EventsException::cancelNeedsReason();
        }

        $this->status = EventStatus::Cancelled;
        $this->cancel_reason = $reason;
        $this->cancelled_by = $by->id;
        $this->cancelled_at = CarbonImmutable::instance($now);
    }

    /** Marks an event that has taken place. Only one that sold tickets, and only once it has started. */
    public function markHeld(DateTimeInterface $now): void
    {
        if ($this->status !== EventStatus::OnSale && $this->status !== EventStatus::Closed) {
            throw EventsException::cannotMarkHeld($this->status->label());
        }
        if ($now < $this->starts_at) {
            throw EventsException::notStartedYet();
        }

        $this->status = EventStatus::Held;
        $this->held_at = CarbonImmutable::instance($now);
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
            && $this->status !== EventStatus::Cancelled
            && $now >= $this->gateOpensAt()
            && $now < $this->gateClosesAt();
    }

    public function ensureGateOpen(DateTimeInterface $now): void
    {
        if ($this->status === EventStatus::Draft) {
            throw EventsException::eventNotFound();
        }
        if ($this->status === EventStatus::Cancelled) {
            throw EventsException::eventCancelled();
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

    /** Held and cancelled events keep their records as they are (BR-009). */
    public function ensureNotOver(): void
    {
        if ($this->status->isOver()) {
            throw EventsException::eventIsOver($this->status->label());
        }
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

    /** @return HasMany<EventCommitteeMember, $this> */
    public function committee(): HasMany
    {
        return $this->hasMany(EventCommitteeMember::class);
    }

    /** Where its sponsorships and donations are recorded: one set of records with Fundraising. */
    public function fundraisingEvent(): BelongsTo
    {
        return $this->belongsTo(FundraisingEvent::class);
    }

    /** @return HasMany<EventBudgetLine, $this> */
    public function budgetLines(): HasMany
    {
        return $this->hasMany(EventBudgetLine::class);
    }

    /** @return HasMany<EventExpense, $this> */
    public function expenses(): HasMany
    {
        return $this->hasMany(EventExpense::class);
    }

    /** @return HasMany<EventScheduleItem, $this> */
    public function scheduleItems(): HasMany
    {
        return $this->hasMany(EventScheduleItem::class);
    }

    /** @return HasMany<EventDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(EventDocument::class);
    }

    /** @return HasMany<EventTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(EventTask::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
