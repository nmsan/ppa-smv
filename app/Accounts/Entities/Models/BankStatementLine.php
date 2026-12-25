<?php

declare(strict_types=1);

namespace App\Accounts\Entities\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A line of the bank's statement, signed from our side: positive is money
 * into the account. Matched to the books through a BankMatch.
 *
 * @property string $id
 * @property string $bank_statement_id
 * @property string $ledger_account_id
 * @property CarbonImmutable $line_on
 * @property string $description
 * @property ?string $reference
 * @property int $amount_cents
 * @property ?int $balance_cents
 * @property string $fingerprint
 * @property ?string $bank_match_id
 * @property int $position
 * @property-read ?BankMatch $match
 */
class BankStatementLine extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'line_on' => 'immutable_date',
            'amount_cents' => 'integer',
            'balance_cents' => 'integer',
            'position' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new \LogicException('A statement line is kept, never deleted.'));
    }

    /** @param  Builder<self>  $query */
    public function scopeUnmatched(Builder $query): void
    {
        $query->whereNull('bank_match_id');
    }

    public function match(): BelongsTo
    {
        return $this->belongsTo(BankMatch::class, 'bank_match_id');
    }
}
