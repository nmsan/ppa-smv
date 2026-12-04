<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\Entities\Money;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A kind of ticket for one event: Member, Couple, Table of 10. The price is for
 * one unit and a unit admits `people` people, each with their own ticket. A new
 * price applies only to new sales; tickets keep the price they were sold at.
 *
 * @property string $id
 * @property string $event_id
 * @property string $name
 * @property int $price_cents
 * @property int $people
 * @property ?int $quantity
 * @property bool $members_only
 * @property bool $on_sale
 * @property ?string $colour
 * @property int $position
 * @property ?string $artwork_path
 */
class TicketType extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'price_cents' => 'integer',
            'people' => 'integer',
            'quantity' => 'integer',
            'members_only' => 'boolean',
            'on_sale' => 'boolean',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $type): void {
            $taken = self::query()
                ->where('event_id', $type->event_id)
                ->whereRaw('lower(name) = ?', [mb_strtolower($type->name)])
                ->when($type->exists, fn ($q) => $q->whereKeyNot($type->getKey()))
                ->exists();
            if ($taken) {
                throw EventsException::ticketTypeExists($type->name);
            }
        });
    }

    public static function define(Event $event, string $name, Money $price, int $people, ?int $quantity, bool $membersOnly, ?string $colour = null): self
    {
        $type = new self([
            'event_id' => $event->id,
            'on_sale' => true,
            'position' => (int) self::query()->where('event_id', $event->id)->max('position') + 1,
        ]);
        $type->revise($name, $price, $people, $quantity, $membersOnly, true, $colour);

        return $type;
    }

    /** Once tickets of this type are sold, the people per unit is fixed and the limit cannot drop below what is sold. */
    public function revise(string $name, Money $price, int $people, ?int $quantity, bool $membersOnly, bool $onSale, ?string $colour = null): void
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));
        if ($name === '') {
            throw EventsException::needsName();
        }
        if ($people < 1) {
            throw EventsException::needsPeople();
        }
        if ($price->cents < 0) {
            throw EventsException::priceCannotBeNegative();
        }
        if ($this->exists) {
            $sold = $this->unitsSold();
            if ($sold > 0 && $people !== $this->people) {
                throw EventsException::peopleFixedOnceSold();
            }
            if ($quantity !== null && $quantity < $sold) {
                throw EventsException::quantityBelowSold($sold);
            }
        }

        $this->fill([
            'name' => $name,
            'price_cents' => $price->cents,
            'people' => $people,
            'quantity' => $quantity,
            'members_only' => $membersOnly,
            'on_sale' => $onSale,
            'colour' => $colour === null || trim($colour) === '' ? null : trim($colour),
        ]);
    }

    /** Artwork for this type only, used instead of the event's. Returns the file it replaces, to delete. */
    public function useArtwork(?string $path): ?string
    {
        $old = $this->artwork_path;
        $this->artwork_path = $path;

        return $old === $path ? null : $old;
    }

    public function price(): Money
    {
        return Money::fromCents($this->price_cents);
    }

    /** Units (couples, tables) sold and not cancelled. */
    public function unitsSold(): int
    {
        return intdiv($this->tickets()->valid()->count(), max(1, $this->people));
    }

    /** Null when there is no limit. */
    public function unitsLeft(): ?int
    {
        return $this->quantity === null ? null : max(0, $this->quantity - $this->unitsSold());
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<Ticket, $this> */
    public function tickets(): HasMany
    {
        return $this->hasMany(Ticket::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
