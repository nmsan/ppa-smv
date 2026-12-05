<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One person told one thing about an event, or a failed attempt with the
 * reason, so someone can phone them instead.
 *
 * @property string $id
 * @property string $event_id
 * @property string $kind
 * @property string $batch
 * @property string $recipient_name
 * @property ?string $recipient_email
 * @property ?string $recipient_phone
 * @property ?CarbonImmutable $sent_at
 * @property ?string $failed_reason
 * @property CarbonImmutable $created_at
 */
class EventNotice extends Model
{
    use HasUlids;

    public const CANCELLED = 'cancelled';

    public const RESCHEDULED = 'rescheduled';

    public const TASK_ASSIGNED = 'task_assigned';

    public const TASK_DUE = 'task_due';

    public const TASK_OVERDUE = 'task_overdue';

    public const THANKS = 'thanks';

    public const EXPENSE_TO_VERIFY = 'expense_to_verify';

    public const ANNOUNCED = 'announced';

    public const REMINDER = 'reminder';

    /** Notices about the event itself, shown on its Overview; task notices belong to the Tasks tab. */
    public const EVENT_WIDE = [self::CANCELLED, self::RESCHEDULED];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sent_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }
}
