<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Events\UseCases\Concerns\FindsEventSupport;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\EventContributionRequest;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Records a sponsorship or donation received for the event, from the event
 * page. It is an ordinary Fundraising contribution against the event's
 * fundraising event (created on first use), so the supporter's account and
 * the public boards show it too and nothing is counted twice. Whoever
 * manages the event can record one, as with ticket sales; voiding stays
 * with the treasurer. The supporter is thanked by email unless turned off.
 */
final readonly class RecordEventContributionInteractor
{
    use FindsEventSupport, FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventNotices $notices, private PlatformPostings $postings) {}

    public function execute(User $user, string $eventId, EventContributionRequest $request): Contribution
    {
        [$event, $contribution] = DB::transaction(function () use ($user, $eventId, $request): array {
            $event = $this->managedEvent($user, $eventId, lock: true);
            $fundraising = $this->fundraisingFor($event);
            $supporter = $this->chosenSupporter($request);
            $pledge = $request->pledgeId === null || $request->type !== ContributionType::Sponsorship ? null : $this->pledge($event, $request->pledgeId);
            if ($pledge?->isVoided()) {
                throw EventsException::pledgeNotFound();
            }

            $contribution = Contribution::record($supporter, $request->type, $fundraising, $request->amount(),
                $request->receivedOn(), $request->reference, $request->note, $user)
                ->toward($pledge, $request->anonymous);
            $contribution->save();
            $this->postings->contribution($contribution, $user, $request->moneyAccountId, $request->fundId);

            return [$event, $contribution];
        });

        if ($request->sendThanks) {
            $this->notices->thankSupporter($event, $contribution);
        }

        return $contribution;
    }
}
