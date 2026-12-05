<?php

declare(strict_types=1);

namespace App\Fundraising\Entities\Models;

use App\Foundation\Entities\Money;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A sponsor's promise for a fundraising event: a package or an agreed
 * amount, and the benefits promised in return. Payments are contributions
 * that point at it, so what is still owed is the pledge less what came in.
 * Like the ledger, a pledge is voided with a reason, not edited or deleted.
 *
 * @property string $id
 * @property string $fundraising_event_id
 * @property string $supporter_id
 * @property ?string $package_id
 * @property int $amount_cents
 * @property CarbonImmutable $agreed_on
 * @property ?string $notes
 * @property ?CarbonImmutable $voided_at
 * @property ?string $void_reason
 * @property-read Supporter $supporter
 * @property-read ?SponsorshipPackage $package
 */
class SponsorshipPledge extends Model
{
    use HasUlids, LogsActivity;

    private const AFTER_SAVING = ['voided_at', 'voided_by', 'void_reason', 'updated_at'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'agreed_on' => 'immutable_date', 'voided_at' => 'immutable_datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $pledge): void {
            if ($pledge->amount_cents <= 0) {
                throw FundraisingException::amountNeeded();
            }
        });
        static::updating(function (self $pledge): void {
            if (array_diff(array_keys($pledge->getDirty()), self::AFTER_SAVING) !== []) {
                throw FundraisingException::pledgeIsFixed();
            }
        });
        static::deleting(fn () => throw FundraisingException::pledgeIsFixed());
    }

    /**
     * @param  list<string>  $benefits
     */
    public static function agree(FundraisingEvent $event, Supporter $supporter, ?SponsorshipPackage $package, Money $amount, DateTimeInterface $agreedOn, ?string $notes, User $by): self
    {
        return new self([
            'fundraising_event_id' => $event->id,
            'supporter_id' => $supporter->id,
            'package_id' => $package?->id,
            'amount_cents' => $amount->cents,
            'agreed_on' => CarbonImmutable::instance($agreedOn)->startOfDay(),
            'notes' => $notes === null || trim($notes) === '' ? null : trim($notes),
            'created_by' => $by->id,
        ]);
    }

    public function void(string $reason, User $by): void
    {
        if ($this->voided_at !== null) {
            throw FundraisingException::pledgeVoided();
        }
        if (trim($reason) === '') {
            throw FundraisingException::voidNeedsReason();
        }
        $this->voided_at = CarbonImmutable::now();
        $this->voided_by = $by->id;
        $this->void_reason = trim($reason);
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }

    public function received(): Money
    {
        return Money::fromCents((int) $this->payments()->counting()->sum('amount_cents'));
    }

    /** What is still owed; never below zero when a sponsor pays more than promised. */
    public function outstanding(): Money
    {
        return Money::fromCents(max(0, $this->amount_cents - $this->received()->cents));
    }

    /** @param  Builder<self>  $query */
    public function scopeCounting(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /** @return BelongsTo<Supporter, $this> */
    public function supporter(): BelongsTo
    {
        return $this->belongsTo(Supporter::class);
    }

    /** @return BelongsTo<SponsorshipPackage, $this> */
    public function package(): BelongsTo
    {
        return $this->belongsTo(SponsorshipPackage::class, 'package_id');
    }

    /** @return HasMany<PledgeBenefit, $this> */
    public function benefits(): HasMany
    {
        return $this->hasMany(PledgeBenefit::class, 'pledge_id');
    }

    /** @return HasMany<Contribution, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(Contribution::class, 'pledge_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logOnlyDirty();
    }
}
