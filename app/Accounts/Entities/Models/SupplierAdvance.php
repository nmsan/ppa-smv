<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\Accounts\Entities\Models\Concerns\KeepsOwnBalance;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * What a supplier was agreed to be paid and paid ahead of the bill (the band
 * was paid in three advances and a balance). Money paid out waits in
 * Advances paid until the bill is entered against it; anything left over is
 * refunded. The agreed fee is a commitment: a memo for the committee, never
 * a debt in the books.
 *
 * @property string $id
 * @property string $supplier
 * @property string $description
 * @property ?string $fund_id
 * @property ?int $agreed_cents
 * @property ?CarbonImmutable $agreed_on
 * @property int $in_opening_cents
 * @property ?string $evidence_path
 * @property ?int $recorded_by
 * @property CarbonImmutable $created_at
 * @property-read ?Fund $fund
 */
class SupplierAdvance extends Model implements KeepsOwnBalance
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['agreed_on' => 'immutable_date', 'agreed_cents' => 'integer', 'in_opening_cents' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $advance): void {
            $advance->supplier = trim((string) preg_replace('/\s+/', ' ', $advance->supplier));
        });
        static::deleting(fn () => throw new \LogicException('An advance is kept, never deleted.'));
    }

    public static function accountCode(): string
    {
        return 'advances-paid';
    }

    public function label(): string
    {
        return "{$this->supplier} ({$this->description})";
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
