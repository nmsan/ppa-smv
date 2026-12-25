<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\UseCases\Concerns\FindsBank;
use App\Accounts\UseCases\Requests\MatchRequest;
use App\IAM\Entities\Models\User;

/** Statement lines that were already counted in the opening balance: cheques written before the books started. */
final readonly class MarkInOpeningBalanceInteractor
{
    use FindsBank;

    public function __construct(private AccountsAccess $access, private BankMatcher $matcher) {}

    public function execute(User $user, string $accountId, MatchRequest $request): BankMatch
    {
        $this->access->ensureCanKeepBooks($user);

        return $this->matcher->inOpening($user, $this->bank($accountId), $request->statementLineIds);
    }
}
