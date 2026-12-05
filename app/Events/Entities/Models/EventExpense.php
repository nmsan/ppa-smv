<?php

declare(strict_types=1);

namespace App\Events\Entities\Models;

use App\Events\Entities\ExpenseCategory;
use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\Entities\Money;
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
 * Money an event spent: who was paid, how much, for what, with the receipt.
 * The treasurer verifies each one (BR-010). Once saved, what was paid never
 * changes: a mistake is voided with a reason and entered again, so the
 * history stays (BR-008). Only verifying and voiding are allowed after that.
 *
 * @property string $id
 * @property string $event_id
 * @property ExpenseCategory $category
 * @property string $payee
 * @property ?string $description
 * @property int $amount_cents
 * @property CarbonImmutable $spent_on
 * @property ?string $receipt_path
 * @property ?int $entered_by
 * @property ?CarbonImmutable $verified_at
 * @property ?int $verified_by
 * @property ?CarbonImmutable $voided_at
 * @property ?int $voided_by
 * @property ?string $void_reason
 * @property-read ?User $enteredBy
 * @property-read ?User $verifiedBy
 */
class EventExpense extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    /** What may change after an expense is saved: its verification and its voiding. */
    private const AFTER_SAVING = ['verified_at', 'verified_by', 'voided_at', 'voided_by', 'void_reason', 'updated_at'];

    protected function casts(): array
    {
        return [
            'category' => ExpenseCategory::class,
            'amount_cents' => 'integer',
            'spent_on' => 'immutable_date',
            'verified_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $expense): void {
            $expense->payee = trim((string) preg_replace('/\s+/', ' ', (string) $expense->payee));
            if ($expense->payee === '') {
                throw EventsException::expenseNeedsPayee();
            }
            if ($expense->amount_cents <= 0) {
                throw EventsException::expenseNeedsAmount();
            }
        });

        static::updating(function (self $expense): void {
            if (array_diff(array_keys($expense->getDirty()), self::AFTER_SAVING) !== []) {
                throw EventsException::expenseIsFixed();
            }
        });

        static::deleting(fn () => throw EventsException::expenseIsFixed());
    }

    public function amount(): Money
    {
        return Money::fromCents($this->amount_cents);
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function verify(User $by, DateTimeInterface $now): void
    {
        if ($this->isVoided()) {
            throw EventsException::expenseVoided();
        }
        if ($this->isVerified()) {
            return;
        }
        $this->verified_at = CarbonImmutable::instance($now);
        $this->verified_by = $by->id;
    }

    public function void(string $reason, User $by, DateTimeInterface $now): void
    {
        if ($this->isVoided()) {
            throw EventsException::expenseVoided();
        }
        $reason = trim($reason);
        if ($reason === '') {
            throw EventsException::expenseVoidNeedsReason();
        }
        $this->voided_at = CarbonImmutable::instance($now);
        $this->voided_by = $by->id;
        $this->void_reason = $reason;
    }

    /** @param  Builder<self>  $query */
    public function scopeCounting(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** @return BelongsTo<Event, $this> */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    /** @return BelongsTo<User, $this> */
    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    /** @return BelongsTo<User, $this> */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('events')->logAll()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
