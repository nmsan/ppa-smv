<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Concerns\FindsMemberByNumber;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\Requests\SupporterDetailsRequest;
use App\IAM\Entities\Models\User;

/** Opens an account for a sponsor or donor. Given a membership number, it is that member's account. */
final readonly class CreateSupporterInteractor
{
    use FindsMemberByNumber, RequiresTreasurer;

    public function execute(User $user, SupporterDetailsRequest $request): Supporter
    {
        $this->authorise($user);

        $member = null;
        if (trim((string) $request->membershipNumber) !== '') {
            $member = $this->memberNumbered((string) $request->membershipNumber);
            if ($existing = Supporter::query()->where('member_id', $member->id)->first()) {
                throw FundraisingException::memberHasAccount($member->full_name, $existing->name);
            }
        }

        $supporter = Supporter::open($request->name, $request->kind, $request->details(), $member);
        if (Supporter::query()->named($supporter->name)->exists()) {
            throw FundraisingException::supporterExists(trim($supporter->name));
        }
        $supporter->save();

        return $supporter;
    }
}
