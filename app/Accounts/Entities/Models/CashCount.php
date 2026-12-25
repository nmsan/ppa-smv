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
 * Cash counted against the books, with a witness. A difference is posted to
 * Cash over/short at once, and the finance reviewer signs it off.
 *
 * @property string $id
 * @property string $ledger_account_id
 * @property CarbonImmutable $counted_on
 * @property int $counted_cents
 * @property int $book_cents
 * @property int $difference_cents
 * @property string $witness
 * @property ?string $note
 * @property ?int $counted_by
 * @property ?string $journal_entry_id
 * @property ?CarbonImmutable $signed_off_at
 * @property ?int $signed_off_by
 * @property CarbonImmutable $created_at
 * @property-read LedgerAccount $account
 * @property-read ?User $counter
 * @property-read ?User $signer
 * @property-read ?JournalEntry $entry
 */
class CashCount extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'counted_on' => 'immutable_date',
            'counted_cents' => 'integer',
            'book_cents' => 'integer',
            'difference_cents' => 'integer',
            'signed_off_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('A cash count is kept, never deleted.'));
    }

    public function needsSignOff(): bool
    {
        return $this->difference_cents !== 0 && $this->signed_off_at === null;
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['counted_cents', 'book_cents', 'difference_cents', 'witness', 'signed_off_at'])->logOnlyDirty();
    }
}
