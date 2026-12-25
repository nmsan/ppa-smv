<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerImport;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The finance reviewer signs off what was brought in from the spreadsheet,
 * as they do the opening position: the import and every entry it made.
 * Never the person who brought it in.
 */
final readonly class SignOffImportInteractor
{
    public function __construct(private AccountsAccess $access) {}

    public function execute(User $user, string $importId): LedgerImport
    {
        if (! $this->access->canSignOff($user)) {
            throw AccountsException::onlyReviewerSignsOff();
        }
        $import = LedgerImport::query()->find($importId) ?? throw AccountsException::importNotFound();
        if ($import->isSignedOff()) {
            throw AccountsException::importAlreadySignedOff();
        }
        if ($import->imported_by === $user->id) {
            throw AccountsException::cannotSignOwn();
        }
        $now = CarbonImmutable::now();

        return DB::transaction(function () use ($user, $import, $now): LedgerImport {
            $import->entries()->whereNull('signed_off_at')->get()->each(function (JournalEntry $entry) use ($user, $now): void {
                $entry->signOff($user, $now);
                $entry->save();
            });
            $import->forceFill(['signed_off_at' => $now, 'signed_off_by' => $user->id])->save();

            return $import;
        });
    }
}
