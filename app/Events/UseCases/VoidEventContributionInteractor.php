<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;

/** Voids a sponsorship or donation of this event, with the reason, as Fundraising does. The treasurer's call. */
final readonly class VoidEventContributionInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $contributionId, VoidExpenseRequest $request): Contribution
    {
        if (! $this->access->canVoidSupport($user)) {
            throw EventsException::onlyTreasurerVoidsSupport();
        }
        $event = $this->managedEvent($user, $eventId);
        $contribution = Contribution::query()->where('event_id', $event->fundraising_event_id ?? '')->find($contributionId)
            ?? throw EventsException::contributionNotForEvent();

        $contribution->void($request->reason, $user);
        $contribution->save();

        return $contribution;
    }
}
