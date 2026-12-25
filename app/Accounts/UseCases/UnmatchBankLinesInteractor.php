<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;

/** Undoes a match made by mistake, while its months are open. */
final readonly class UnmatchBankLinesInteractor
{
    public function __construct(private AccountsAccess $access, private BankMatcher $matcher) {}

    public function execute(User $user, string $matchId): void
    {
        $this->access->ensureCanKeepBooks($user);
        $match = BankMatch::query()->find($matchId) ?? throw AccountsException::matchNotFound();
        $this->matcher->unmatch($match);
    }
}
