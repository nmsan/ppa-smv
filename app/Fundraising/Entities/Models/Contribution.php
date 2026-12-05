<?php

declare(strict_types=1);

namespace App\Fundraising\Entities\Models;

use App\Foundation\Entities\Money;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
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
 * One payment from a supporter: a ledger line. It is never edited or deleted.
 * A mistake is voided with a reason, and the correct amount recorded again.
 *
 * @property string $id
 * @property string $supporter_id
 * @property ContributionType $type
 * @property ?string $event_id
 * @property int $amount_cents
 * @property ?CarbonImmutable $received_on
 * @property ?CarbonImmutable $voided_at
 * @property ?string $void_reason
 * @property ?string $pledge_id
 * @property bool $anonymous
 */
class Contribution extends Model
{
    use HasUlids, LogsActivity;

    private const VOID_FIELDS = ['voided_at', 'voided_by', 'void_reason', 'updated_at'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'type' => ContributionType::class,
            'amount_cents' => 'integer',
            'received_on' => 'immutable_date',
            'voided_at' => 'immutable_datetime',
            'anonymous' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (self $line): void {
            if (array_diff(array_keys($line->getDirty()), self::VOID_FIELDS) !== [] || $line->getOriginal('voided_at') !== null) {
                throw FundraisingException::ledgerIsAppendOnly();
            }
        });
        static::deleting(fn () => throw FundraisingException::ledgerIsAppendOnly());
    }

    public static function record(
        Supporter $supporter,
        ContributionType $type,
        ?FundraisingEvent $event,
        Money $amount,
        ?DateTimeInterface $receivedOn,
        ?string $reference,
        ?string $note,
        ?User $recordedBy,
    ): self {
        if (! $amount->isPositive()) {
            throw FundraisingException::amountMustBePositive();
        }
        if ($receivedOn !== null && $receivedOn->format('Y-m-d') > CarbonImmutable::today()->format('Y-m-d')) {
            throw FundraisingException::receivedInFuture();
        }
        $blank = fn (?string $v) => $v === null || trim($v) === '' ? null : trim($v);

        return new self([
            'supporter_id' => $supporter->id,
            'type' => $type,
            'event_id' => $event?->id,
            'amount_cents' => $amount->cents,
            'received_on' => $receivedOn,
            'reference' => $blank($reference),
            'note' => $blank($note),
            'recorded_by' => $recordedBy?->id,
        ]);
    }

    public function void(string $reason, User $by): void
    {
        if ($this->isVoided()) {
            throw FundraisingException::alreadyVoided();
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

    public function amount(): Money
    {
        return Money::fromCents($this->amount_cents);
    }

    /** Only lines that count: voided ones stay in the history but add nothing. */
    public function scopeCounting(Builder $query): void
    {
        $query->whereNull('voided_at');
    }

    /**
     * Counts this payment against a sponsor's pledge, and hides the giver's
     * name in public when they asked. Only while the line is new: a saved
     * line is never changed.
     */
    public function toward(?SponsorshipPledge $pledge, bool $anonymous = false): self
    {
        if ($pledge !== null && $pledge->supporter_id !== $this->supporter_id) {
            throw FundraisingException::pledgeOfAnother();
        }
        $this->pledge_id = $pledge?->id;
        $this->anonymous = $anonymous;

        return $this;
    }

    public function pledge(): BelongsTo
    {
        return $this->belongsTo(SponsorshipPledge::class, 'pledge_id');
    }

    public function supporter(): BelongsTo
    {
        return $this->belongsTo(Supporter::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(FundraisingEvent::class, 'event_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('finance')->logAll()->logOnlyDirty();
    }
}
