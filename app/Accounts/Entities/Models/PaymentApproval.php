<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A payment above the approval limit, waiting for the finance reviewer. It
 * is not in the books until approved; then it is posted as entered, by the
 * person who entered it.
 *
 * @property string $id
 * @property array<string, mixed> $payload
 * @property ?string $purpose
 * @property ?string $purpose_id
 * @property int $amount_cents
 * @property CarbonImmutable $entered_on
 * @property string $counterparty
 * @property string $description
 * @property ?string $evidence_path
 * @property ?int $requested_by
 * @property ?CarbonImmutable $decided_at
 * @property ?int $decided_by
 * @property ?string $decision
 * @property ?string $reason
 * @property ?string $journal_entry_id
 * @property CarbonImmutable $created_at
 * @property-read ?User $requester
 * @property-read ?User $decider
 * @property-read ?JournalEntry $entry
 */
class PaymentApproval extends Model
{
    use HasUlids, LogsActivity;

    /** What the payment is for, when it did not come from the Pay form. */
    public const FOR_ADVANCE = 'advance';

    public const FOR_LOAN = 'loan';

    public const FOR_EQUIPMENT = 'equipment';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'amount_cents' => 'integer',
            'entered_on' => 'immutable_date',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('A payment waiting for approval is withdrawn, never deleted.'));
    }

    public function isPending(): bool
    {
        return $this->decided_at === null;
    }

    /** @param  Builder<self>  $query */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('decided_at');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['amount_cents', 'decision', 'reason'])->logOnlyDirty();
    }
}
