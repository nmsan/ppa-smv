<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\BudgetKind;
use App\Foundation\Entities\Money;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One line of an event's budget: money it expects to bring in or spend in a
 * category. A plan, not a record of money, so it can be changed; the
 * activity log keeps what it said before.
 *
 * @property string $id
 * @property string $event_id
 * @property BudgetKind $kind
 * @property string $category
 * @property ?string $description
 * @property int $estimated_cents
 * @property ?int $created_by
 */
class EventBudgetLine extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['kind' => BudgetKind::class, 'estimated_cents' => 'integer'];
    }

    public function estimated(): Money
    {
        return Money::fromCents($this->estimated_cents);
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
