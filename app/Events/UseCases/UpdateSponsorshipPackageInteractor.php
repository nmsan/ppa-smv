<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventSupport;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\SponsorshipPackageRequest;
use App\Fundraising\Entities\Models\SponsorshipPackage;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\IAM\Entities\Models\User;

/** Changes a package. Pledges already agreed keep the amount and benefits they were given. */
final readonly class UpdateSponsorshipPackageInteractor
{
    use FindsEventSupport, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $packageId, SponsorshipPackageRequest $request): SponsorshipPackage
    {
        $event = $this->managedEvent($user, $eventId);
        $event->ensureNotOver();
        $package = $this->package($this->fundraisingFor($event), $packageId);
        $clash = SponsorshipPackage::query()->where('fundraising_event_id', $package->fundraising_event_id)->whereKeyNot($package->id)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($request->name))])->exists();
        if ($clash) {
            throw FundraisingException::packageExists(trim($request->name));
        }

        $package->fill(['name' => $request->name, 'amount_cents' => $request->amount()->cents, 'benefits' => $request->benefits])->save();

        return $package;
    }
}
