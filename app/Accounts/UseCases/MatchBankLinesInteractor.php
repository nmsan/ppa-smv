<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\UseCases\Concerns\FindsBank;
use App\Accounts\UseCases\Requests\MatchRequest;
use App\IAM\Entities\Models\User;

/** The treasurer matching by hand: one to one, one to many or many to one, adding up to the same amount. */
final readonly class MatchBankLinesInteractor
{
    use FindsBank;

    public function __construct(private AccountsAccess $access, private BankMatcher $matcher) {}

    public function execute(User $user, string $accountId, MatchRequest $request): BankMatch
    {
        $this->access->ensureCanKeepBooks($user);

        return $this->matcher->match($user, $this->bank($accountId), $request->statementLineIds, $request->journalLineIds);
    }
}
