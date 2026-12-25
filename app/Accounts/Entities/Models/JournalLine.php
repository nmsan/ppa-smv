<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\Accounts\UseCases\Exceptions\AccountsException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * One side of a journal entry: an account, the fund it belongs to (for
 * income, expenditure and fund balances), and a signed amount in cents,
 * positive for a debit and negative for a credit. Never changed or deleted.
 *
 * @property string $id
 * @property string $journal_entry_id
 * @property string $ledger_account_id
 * @property ?string $fund_id
 * @property int $amount_cents
 * @property ?string $memo
 * @property ?string $source_type
 * @property ?string $source_id
 * @property int $position
 * @property-read JournalEntry $entry
 * @property-read LedgerAccount $account
 * @property-read ?Fund $fund
 * @property-read ?Model $source
 */
class JournalLine extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $line): void {
            if ($line->amount_cents === 0) {
                throw AccountsException::lineNeedsAmount();
            }
        });
        static::updating(fn () => throw AccountsException::entryIsFixed());
        static::deleting(fn () => throw AccountsException::entryIsFixed());
    }

    /** @return BelongsTo<JournalEntry, $this> */
    public function entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    /** @return BelongsTo<LedgerAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    /** @return BelongsTo<Fund, $this> */
    public function fund(): BelongsTo
    {
        return $this->belongsTo(Fund::class);
    }

    /** The bank statement match this bank line is in, if any (at most one; a list only because it runs through bank_match_lines). @return BelongsToMany<BankMatch, $this> */
    public function bankMatches(): BelongsToMany
    {
        return $this->belongsToMany(BankMatch::class, 'bank_match_lines', 'journal_line_id', 'bank_match_id');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logAll()->dontLogEmptyChanges();
    }
}
