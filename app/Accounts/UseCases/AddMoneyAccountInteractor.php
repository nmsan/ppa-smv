<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\MoneyAccountRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Str;

/** Another place the money sits. A person holding the association's cash gets their own account, so what they hold is always known. */
final readonly class AddMoneyAccountInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, MoneyAccountRequest $request): LedgerAccount
    {
        $this->access->ensureCanKeepBooks($user);
        $name = trim($request->name);
        if ($name === '') {
            throw AccountsException::needsName();
        }
        if (LedgerAccount::query()->where('name', $name)->exists()) {
            throw AccountsException::nameTaken($name);
        }
        $holder = $request->kind === MoneyKind::Cash ? $this->holder($request->holderId) : null;

        return LedgerAccount::query()->create([
            'code' => 'money-'.Str::lower((string) Str::ulid()),
            'name' => $name,
            'group' => AccountGroup::Money,
            'kind' => $request->kind,
            'holder_id' => $holder?->id,
            'details' => $request->details,
            'active' => true,
            'position' => (int) LedgerAccount::query()->where('group', AccountGroup::Money)->max('position') + 1,
        ]);
    }

    private function holder(?int $id): ?User
    {
        return $id === null ? null : (User::query()->find($id) ?? throw AccountsException::holderNotFound());
    }
}
