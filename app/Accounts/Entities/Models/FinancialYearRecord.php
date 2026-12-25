<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A financial year once it has been closed: who closed it, who signed it
 * off, and each fund's result for the year as it stood then.
 *
 * @property int $start_year
 * @property ?CarbonImmutable $closed_at
 * @property ?int $closed_by
 * @property ?CarbonImmutable $signed_off_at
 * @property ?int $signed_off_by
 * @property ?array<string, int> $results
 * @property-read ?User $closer
 * @property-read ?User $signer
 */
class FinancialYearRecord extends Model
{
    use LogsActivity;

    protected $table = 'financial_years';

    protected $primaryKey = 'start_year';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_year' => 'integer', 'closed_at' => 'immutable_datetime', 'signed_off_at' => 'immutable_datetime', 'results' => 'array'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('A closed year is kept, never deleted.'));
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['closed_at', 'closed_by', 'signed_off_at', 'signed_off_by'])->logOnlyDirty();
    }
}
