<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use App\IAM\Entities\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Statement lines and bank lines of the books that are the same money: one
 * deposit can carry four people's payments, or one payment be taken in two
 * debits. The two sides always add up to the same amount. Two kinds have one
 * side only: "opening", a statement line already counted in the opening
 * balance, and "cancelled", an entry and its reversal that never reached the bank.
 *
 * @property string $id
 * @property string $ledger_account_id
 * @property string $kind
 * @property ?int $matched_by
 * @property-read ?User $matcher
 */
class BankMatch extends Model
{
    use HasUlids, LogsActivity;

    public const AUTO = 'auto';

    public const MANUAL = 'manual';

    public const OPENING = 'opening';

    public const CANCELLED = 'cancelled';

    protected $guarded = [];

    /** @return HasMany<BankStatementLine, $this> */
    public function statementLines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class);
    }

    /** @return BelongsToMany<JournalLine, $this> */
    public function bookLines(): BelongsToMany
    {
        return $this->belongsToMany(JournalLine::class, 'bank_match_lines', 'bank_match_id', 'journal_line_id');
    }

    public function matcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['kind', 'matched_by']);
    }
}
