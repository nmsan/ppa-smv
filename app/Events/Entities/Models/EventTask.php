<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\TaskPriority;
use App\Events\Entities\TaskStatus;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A piece of work for an event, given to someone on its committee (or nobody
 * yet): to do → doing → done. A done task is a record of who did what, so it
 * cannot be deleted; it can be reopened if it was ticked by mistake.
 *
 * @property string $id
 * @property string $event_id
 * @property string $title
 * @property ?string $details
 * @property ?string $assignee_id
 * @property ?CarbonImmutable $due_on
 * @property TaskPriority $priority
 * @property TaskStatus $status
 * @property ?CarbonImmutable $done_at
 * @property ?int $done_by
 * @property ?int $created_by
 * @property-read ?EventCommitteeMember $assignee
 * @property-read Event $event
 */
class EventTask extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected $attributes = ['priority' => 'normal', 'status' => 'to_do'];

    protected function casts(): array
    {
        return [
            'due_on' => 'immutable_date',
            'priority' => TaskPriority::class,
            'status' => TaskStatus::class,
            'done_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $task): void {
            $task->title = trim((string) preg_replace('/\s+/', ' ', (string) $task->title));
            if ($task->title === '') {
                throw EventsException::taskNeedsTitle();
            }
        });
    }

    public function isDone(): bool
    {
        return $this->status === TaskStatus::Done;
    }

    public function isOverdue(DateTimeInterface $today): bool
    {
        return ! $this->isDone() && $this->due_on !== null
            && $this->due_on->lt(CarbonImmutable::instance($today)->startOfDay());
    }

    public function moveTo(TaskStatus $status, User $by, DateTimeInterface $now): void
    {
        if ($status === $this->status) {
            return;
        }
        $this->status = $status;
        $this->done_at = $status === TaskStatus::Done ? CarbonImmutable::instance($now) : null;
        $this->done_by = $status === TaskStatus::Done ? $by->id : null;
    }

    /** @param  Builder<self>  $query */
    public function scopeOpen(Builder $query): void
    {
        $query->where('status', '!=', TaskStatus::Done->value);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<EventCommitteeMember, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(EventCommitteeMember::class, 'assignee_id');
    }

    /** @return BelongsTo<User, $this> */
    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
