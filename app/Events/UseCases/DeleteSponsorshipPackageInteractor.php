<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventSupport;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\IAM\Entities\Models\User;

/** Takes away a package nobody has pledged. One with pledges stays, because they point at it. */
final readonly class DeleteSponsorshipPackageInteractor
{
    use FindsEventSupport, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $packageId): void
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();
        $package = $this->package($this->fundraisingFor($event), $packageId);
        if ($package->pledges()->exists()) {
            throw FundraisingException::packageInUse();
        }
        $package->delete();
    }
}
