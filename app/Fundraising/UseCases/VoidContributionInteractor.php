<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\Requests\VoidContributionRequest;
use App\IAM\Entities\Models\User;

/** Cancels a wrongly recorded payment. The line stays in the account history, marked as voided. */
final readonly class VoidContributionInteractor
{
    use RequiresTreasurer;

    public function execute(User $user, string $contributionId, VoidContributionRequest $request): Contribution
    {
        $this->authorise($user);
        $contribution = Contribution::query()->find($contributionId) ?? throw FundraisingException::contributionNotFound();

        $contribution->void($request->reason, $user);
        $contribution->save();

        return $contribution;
    }
}
