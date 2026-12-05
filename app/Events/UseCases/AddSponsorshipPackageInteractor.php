<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventSupport;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Requests\SponsorshipPackageRequest;
use App\Fundraising\Entities\Models\SponsorshipPackage;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Offers a level of sponsorship for the event (Gold, Silver), with its price and benefits. */
final readonly class AddSponsorshipPackageInteractor
{
    use FindsEventSupport, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, SponsorshipPackageRequest $request): SponsorshipPackage
    {
        return DB::transaction(function () use ($user, $eventId, $request): SponsorshipPackage {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $event->ensureNotOver();
            $fundraising = $this->fundraisingFor($event);
            if ($fundraising->packages()->whereRaw('lower(name) = ?', [mb_strtolower(trim($request->name))])->exists()) {
                throw FundraisingException::packageExists(trim($request->name));
            }

            $package = new SponsorshipPackage([
                'fundraising_event_id' => $fundraising->id,
                'name' => $request->name,
                'amount_cents' => $request->amount()->cents,
                'benefits' => $request->benefits,
            ]);
            $package->save();

            return $package;
        });
    }
}
