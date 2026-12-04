<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Membership\Entities\Models\Member;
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
 * A member organising one event, with what they look after. Being on an
 * event's committee gives no admin portal access; it is how work is handed
 * out. Removing someone keeps the row, so the tasks they did keep their name.
 *
 * @property string $id
 * @property string $event_id
 * @property string $member_id
 * @property ?string $responsibility
 * @property bool $is_coordinator
 * @property ?int $added_by
 * @property ?CarbonImmutable $removed_at
 * @property-read Member $member
 * @property-read Event $event
 */
class EventCommitteeMember extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_coordinator' => 'boolean', 'removed_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $row): void {
            $responsibility = trim((string) preg_replace('/\s+/', ' ', (string) $row->responsibility));
            $row->responsibility = $responsibility === '' ? null : $responsibility;
        });
    }

    public function isCurrent(): bool
    {
        return $this->removed_at === null;
    }

    public function remove(DateTimeInterface $now): void
    {
        $this->removed_at = CarbonImmutable::instance($now);
        $this->is_coordinator = false;
    }

    /** @param  Builder<self>  $query */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<Member, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /** @return HasMany<EventTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(EventTask::class, 'assignee_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
