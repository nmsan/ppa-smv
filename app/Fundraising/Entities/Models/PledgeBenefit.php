<?php

declare(strict_types=1);

namespace App\Fundraising\Entities\Models;

use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One thing promised to a sponsor ("logo on the banner"), ticked when given.
 *
 * @property string $id
 * @property string $pledge_id
 * @property string $description
 * @property ?CarbonImmutable $delivered_at
 * @property ?int $delivered_by
 */
class PledgeBenefit extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['delivered_at' => 'immutable_datetime'];
    }

    public function markDelivered(bool $delivered, User $by, DateTimeInterface $now): void
    {
        $this->delivered_at = $delivered ? CarbonImmutable::instance($now) : null;
        $this->delivered_by = $delivered ? $by->id : null;
    }

    /** @return BelongsTo<SponsorshipPledge, $this> */
    public function pledge(): BelongsTo
    {
        return $this->belongsTo(SponsorshipPledge::class, 'pledge_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logOnlyDirty();
    }
}
