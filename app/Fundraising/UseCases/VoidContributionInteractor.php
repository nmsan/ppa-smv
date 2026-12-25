<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Fundraising\Entities\Models\Contribution;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\Requests\VoidContributionRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** Cancels a wrongly recorded payment. The line stays in the account history, marked as voided, and its entry in the books is reversed. */
final readonly class VoidContributionInteractor
{
    use RequiresTreasurer;

    public function __construct(private PlatformPostings $postings) {}

    public function execute(User $user, string $contributionId, VoidContributionRequest $request): Contribution
    {
        $this->authorise($user);

        return DB::transaction(function () use ($user, $contributionId, $request): Contribution {
            $contribution = Contribution::query()->lockForUpdate()->find($contributionId) ?? throw FundraisingException::contributionNotFound();
            $contribution->void($request->reason, $user);
            $contribution->save();
            $this->postings->voided($contribution, $user, $request->reason);

            return $contribution;
        });
    }
}
