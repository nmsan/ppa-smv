<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\IAM\Entities\Models\User;

/** The treasurer brings into the books the platform's money records that are not in them yet (see PlatformBackfill). */
final readonly class BackfillPlatformRecordsInteractor
{
    public function __construct(private AccountsAccess $access, private PlatformBackfill $backfill) {}

    /** @return array{posted: int, skipped: list<string>} */
    public function execute(User $user): array
    {
        $this->access->ensureCanKeepBooks($user);

        return $this->backfill->run($user);
    }
}
