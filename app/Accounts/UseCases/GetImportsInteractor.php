<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\LedgerImport;
use App\IAM\Entities\Models\User;

/** The page for bringing in the spreadsheet: drafting a mapping, checking it, bringing it in, and the imports so far. */
final readonly class GetImportsInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user): array
    {
        $this->access->ensureCanSeeBooks($user);
        $opening = $this->books->opening();

        return [
            'can' => ['keep' => $this->access->canKeepBooks($user), 'sign_off' => $this->access->canSignOff($user)],
            'opens_on' => $opening?->entered_on->toDateString(),
            'money_accounts' => LedgerAccount::query()->inGroup(AccountGroup::Money)->active()->orderBy('position')->get()
                ->map(fn (LedgerAccount $a) => ['code' => $a->code, 'name' => $a->name, 'kind' => $a->kind?->value])->all(),
            'imports' => LedgerImport::query()->with(['importer:id,name', 'signer:id,name'])->latest('created_at')->get()
                ->map(fn (LedgerImport $i) => [
                    'id' => $i->id,
                    'file_name' => $i->file_name,
                    'entry_count' => $i->entry_count,
                    'first_date' => $i->first_date->toDateString(),
                    'last_date' => $i->last_date->toDateString(),
                    'imported_by' => $i->importer?->name,
                    'imported_at' => $i->created_at->toIso8601String(),
                    'signed_off_by' => $i->signer?->name,
                    'signed_off_at' => $i->signed_off_at?->toIso8601String(),
                    'can_sign_off' => $this->access->canSignOff($user) && ! $i->isSignedOff() && $i->imported_by !== $user->id,
                ])->all(),
            'check' => null,
        ];
    }
}
