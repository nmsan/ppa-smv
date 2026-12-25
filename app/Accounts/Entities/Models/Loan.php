<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\Accounts\Entities\Models\Concerns\KeepsOwnBalance;
use App\Fundraising\Entities\Models\Supporter;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Money lent to the association, by a member or a supporter, interest-free
 * unless agreed in writing. What it was lent for is its fund, so a loan the
 * lender forgives becomes a donation to that purpose. What was received,
 * repaid and forgiven are the Loans received lines that name it.
 *
 * @property string $id
 * @property string $lender
 * @property ?string $supporter_id
 * @property ?string $fund_id
 * @property CarbonImmutable $received_on
 * @property int $in_opening_cents
 * @property ?string $terms
 * @property ?int $recorded_by
 * @property-read ?Supporter $supporter
 * @property-read ?Fund $fund
 */
class Loan extends Model implements KeepsOwnBalance
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['received_on' => 'immutable_date', 'in_opening_cents' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $loan): void {
            $loan->lender = trim((string) preg_replace('/\s+/', ' ', $loan->lender));
        });
        static::deleting(fn () => throw new \LogicException('A loan is kept, never deleted.'));
    }

    public static function accountCode(): string
    {
        return 'loans-received';
    }

    /** @return BelongsTo<Supporter, $this> */
    public function supporter(): BelongsTo
    {
        return $this->belongsTo(Supporter::class);
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** @return MorphMany<JournalLine, $this> */
    public function lines(): MorphMany
    {
        return $this->morphMany(JournalLine::class, 'source');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
