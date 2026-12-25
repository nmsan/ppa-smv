<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A month of the books. The treasurer closes it once the bank is reconciled
 * and the cash counted; nothing can then be dated in it. The finance reviewer
 * signs the close off, and only the reviewer can reopen it, with a reason.
 *
 * @property string $id
 * @property CarbonImmutable $month
 * @property ?CarbonImmutable $closed_at
 * @property ?int $closed_by
 * @property ?CarbonImmutable $signed_off_at
 * @property ?int $signed_off_by
 * @property ?CarbonImmutable $reopened_at
 * @property ?int $reopened_by
 * @property ?string $reopen_reason
 * @property-read ?User $closer
 * @property-read ?User $signer
 * @property-read ?User $reopener
 */
class AccountingPeriod extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'closed_at' => 'immutable_datetime',
            'signed_off_at' => 'immutable_datetime',
            'reopened_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('A month is reopened, never deleted.'));
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    public function isSignedOff(): bool
    {
        return $this->signed_off_at !== null;
    }

    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function reopener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reopened_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['closed_at', 'signed_off_at', 'reopened_at', 'reopen_reason'])->logOnlyDirty();
    }
}
