<?php

declare(strict_types=1);

namespace App\Website\UseCases;

use App\IAM\Entities\Models\User;
use App\Website\UseCases\Concerns\EditsContent;

/** Takes an entry off the website. The activity log keeps what it said. */
final readonly class DeleteContentEntryInteractor
{
    use EditsContent;

    public function execute(User $user, string $type, string $entryId): void
    {
        $this->authorise($user);
        $this->collection($type);

        $this->entryOf($type, $entryId)->delete();
        SiteContent::flush();
    }
}
