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
 * Cash a collector hands to the treasurer, to another holder, or into the bank.
 * Two-sided, so neither can later say it was more or less: the collector
 * starts it, the receiver confirms what they got, and only the confirmed
 * handover is posted to the books. Until then the cash is still the collector's.
 *
 * @property string $id
 * @property string $from_account_id
 * @property string $to_account_id
 * @property int $amount_cents
 * @property CarbonImmutable $handed_on
 * @property ?string $note
 * @property ?int $started_by
 * @property ?CarbonImmutable $confirmed_at
 * @property ?int $confirmed_by
 * @property ?CarbonImmutable $cancelled_at
 * @property ?int $cancelled_by
 * @property ?string $journal_entry_id
 * @property CarbonImmutable $created_at
 * @property-read LedgerAccount $from
 * @property-read LedgerAccount $to
 * @property-read ?User $starter
 * @property-read ?User $confirmer
 * @property-read ?JournalEntry $entry
 */
class CashHandover extends Model
{
    use HasUlids, LogsActivity;

    protected $table = 'cash_handovers';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'handed_on' => 'immutable_date',
            'confirmed_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('Handovers are cancelled, never deleted.'));
    }

    public function isPending(): bool
    {
        return $this->confirmed_at === null && $this->cancelled_at === null;
    }

    /** @param  Builder<self>  $query */
    public function scopePending(Builder $query): void
    {
        $query->whereNull('confirmed_at')->whereNull('cancelled_at');
    }

    public function from(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'from_account_id');
    }

    public function to(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'to_account_id');
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function confirmer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['amount_cents', 'confirmed_at', 'cancelled_at'])->logOnlyDirty();
    }
}
