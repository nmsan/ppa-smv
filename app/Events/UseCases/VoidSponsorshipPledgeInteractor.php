<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsEventSupport;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\Fundraising\Entities\Models\SponsorshipPledge;
use App\IAM\Entities\Models\User;

/** Withdraws a pledge the sponsor will not keep, with the reason. Payments already made stay. */
final readonly class VoidSponsorshipPledgeInteractor
{
    use FindsEventSupport, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $pledgeId, VoidExpenseRequest $request): SponsorshipPledge
    {
        if (! $this->access->canVoidSupport($user)) {
            throw EventsException::onlyTreasurerVoidsSupport();
        }
        $pledge = $this->pledge($this->managedEvent($user, $eventId), $pledgeId);
        $pledge->void($request->reason, $user);
        $pledge->save();

        return $pledge;
    }
}
