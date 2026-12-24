<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use Illuminate\Database\Eloquent\Model;

/** One line of an entry before it is posted: positive cents are a debit, negative a credit. */
final readonly class DraftLine
{
    public function __construct(
        public LedgerAccount $account,
        public int $cents,
        public ?Fund $fund = null,
        public ?string $memo = null,
        public ?Model $source = null,
    ) {}

    public static function debit(LedgerAccount $account, int $cents, ?Fund $fund = null, ?string $memo = null, ?Model $source = null): self
    {
        return new self($account, $cents, $fund, $memo, $source);
    }

    public static function credit(LedgerAccount $account, int $cents, ?Fund $fund = null, ?string $memo = null, ?Model $source = null): self
    {
        return new self($account, -$cents, $fund, $memo, $source);
    }
}
