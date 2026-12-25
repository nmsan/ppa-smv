<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Foundation\Entities\Money;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\Entities\Models\FundraisingEvent;
use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\Requests\RecordContributionRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Adds a payment to a supporter's account. A new event can be created on the way.
 * Once the books are open it is entered in them too, in the fund chosen.
 */
final readonly class RecordContributionInteractor
{
    use RequiresTreasurer;

    public function __construct(private PlatformPostings $postings) {}

    public function execute(User $user, string $supporterId, RecordContributionRequest $request): Contribution
    {
        $this->authorise($user);

        return DB::transaction(function () use ($user, $supporterId, $request): Contribution {
            $supporter = Supporter::query()->find($supporterId) ?? throw FundraisingException::supporterNotFound();

            $event = match (true) {
                $request->existingEventId() !== null => FundraisingEvent::query()->find($request->existingEventId()) ?? throw FundraisingException::eventNotFound(),
                $request->newEventName() !== null => FundraisingEvent::called($request->newEventName()),
                default => null,
            };

            $contribution = Contribution::record(
                $supporter, $request->type, $event, Money::fromCents($request->amountCents()),
                CarbonImmutable::parse($request->receivedOn), $request->reference, $request->note, $user,
            );
            $contribution->save();
            $this->postings->contribution($contribution, $user, $request->moneyAccountId, $request->fundId);

            return $contribution;
        });
    }
}
