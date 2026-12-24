<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\RestrictedFundRequest;
use App\IAM\Entities\Models\User;

/** A fund for money given for a stated purpose. The Ledger never lets it go below zero, so it is spent only on what was given. */
final readonly class AddRestrictedFundInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, RestrictedFundRequest $request): Fund
    {
        $this->access->ensureCanKeepBooks($user);
        $name = trim($request->name);
        if ($name === '') {
            throw AccountsException::needsName();
        }
        if (Fund::query()->where('name', $name)->exists()) {
            throw AccountsException::nameTaken($name);
        }

        return Fund::query()->create(['name' => $name, 'kind' => FundKind::Restricted, 'description' => $request->description]);
    }
}
