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
 * The month's bank reconciliation statement as the treasurer prepared it:
 * the statement balance, less money paid out not yet presented, plus money
 * paid in not yet credited, comes to the book balance. Signed off by the
 * finance reviewer. Prepared again if the month is reopened and changed.
 *
 * @property string $id
 * @property string $ledger_account_id
 * @property CarbonImmutable $month
 * @property int $statement_balance_cents
 * @property int $book_balance_cents
 * @property int $not_presented_cents
 * @property int $not_credited_cents
 * @property array<string, mixed> $items
 * @property ?int $prepared_by
 * @property ?CarbonImmutable $signed_off_at
 * @property ?int $signed_off_by
 * @property CarbonImmutable $created_at
 * @property-read LedgerAccount $account
 * @property-read ?User $preparer
 * @property-read ?User $signer
 */
class BankReconciliation extends Model
{
    use HasUlids, LogsActivity;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'statement_balance_cents' => 'integer',
            'book_balance_cents' => 'integer',
            'not_presented_cents' => 'integer',
            'not_credited_cents' => 'integer',
            'items' => 'array',
            'signed_off_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('A reconciliation is kept, never deleted.'));
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }

    public function preparer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'prepared_by');
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signed_off_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('accounts')->logOnly(['statement_balance_cents', 'book_balance_cents', 'signed_off_at'])->logOnlyDirty();
    }
}
