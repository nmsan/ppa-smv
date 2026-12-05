<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\UseCases\Exceptions\EventsException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One line of the run sheet: what happens at what time on the day, and who
 * on the event committee looks after it. Times are on the event's day; an
 * end time before the start runs past midnight.
 *
 * @property string $id
 * @property string $event_id
 * @property string $starts_at "18:30"
 * @property ?string $ends_at
 * @property string $title
 * @property ?string $notes
 * @property ?string $lead_id
 * @property ?int $created_by
 * @property CarbonImmutable $created_at
 * @property-read ?EventCommitteeMember $lead
 * @property-read Event $event
 */
class EventScheduleItem extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (self $item): void {
            $item->title = trim((string) preg_replace('/\s+/', ' ', $item->title));
            if ($item->title === '') {
                throw EventsException::scheduleNeedsTitle();
            }
        });
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<EventCommitteeMember, $this> */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(EventCommitteeMember::class, 'lead_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
