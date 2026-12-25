<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\Accounts\Entities\FundKind;
use App\Events\Entities\Models\Event;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Whose money it is. A fund's balance is not cash: it is the share of the
 * association's money that belongs to that purpose. Every event gets its
 * own fund the first time money is posted to it, so a new event needs no
 * set-up in the books.
 *
 * @property string $id
 * @property string $name
 * @property FundKind $kind
 * @property ?string $event_id
 * @property ?string $description
 * @property ?CarbonImmutable $closed_at
 * @property ?int $closed_by
 * @property-read ?Event $event
 */
class Fund extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => FundKind::class,
            'closed_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $fund): void {
            $fund->name = trim((string) preg_replace('/\s+/', ' ', (string) $fund->name));
            if (($fund->kind === FundKind::Event) !== ($fund->event_id !== null)) {
                throw new \LogicException('Only an event fund belongs to an event, and it always does.');
            }
        });

        static::deleting(fn () => throw new \LogicException('Funds are closed, never deleted.'));
    }

    public static function general(): self
    {
        return self::query()->where('kind', FundKind::General)->firstOrFail();
    }

    /** The event's fund, made the first time money is posted to the event. */
    public static function forEvent(Event $event): self
    {
        $existing = self::query()->where('event_id', $event->id)->first();
        if ($existing !== null) {
            return $existing;
        }

        $name = $event->name.' ('.$event->starts_at->format('j M Y').')';
        if (self::query()->where('name', $name)->exists()) {
            $name .= ' '.substr($event->id, -4);
        }

        return self::query()->create(['name' => $name, 'kind' => FundKind::Event, 'event_id' => $event->id]);
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function isRestricted(): bool
    {
        return $this->kind === FundKind::Restricted;
    }

    public function isGeneral(): bool
    {
        return $this->kind === FundKind::General;
    }

    public function close(User $by, DateTimeInterface $now): void
    {
        $this->closed_at = CarbonImmutable::instance($now);
        $this->closed_by = $by->id;
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
