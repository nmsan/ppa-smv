<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases;

use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\UseCases\Concerns\FindsMemberByNumber;
use App\Fundraising\UseCases\Concerns\RequiresTreasurer;
use App\Fundraising\UseCases\Exceptions\FundraisingException;
use App\Fundraising\UseCases\Requests\LinkSupporterRequest;
use App\IAM\Entities\Models\User;

/** Links a supporter to the member they are (or unlinks, with no number). One account per member. */
final readonly class LinkSupporterToMemberInteractor
{
    use FindsMemberByNumber, RequiresTreasurer;

    public function execute(User $user, string $supporterId, LinkSupporterRequest $request): Supporter
    {
        $this->authorise($user);
        $supporter = Supporter::query()->find($supporterId) ?? throw FundraisingException::supporterNotFound();

        $member = null;
        if (trim((string) $request->membershipNumber) !== '') {
            $member = $this->memberNumbered((string) $request->membershipNumber);
            $other = Supporter::query()->where('member_id', $member->id)->whereKeyNot($supporter->id)->first();
            if ($other) {
                throw FundraisingException::memberLinkedElsewhere($member->full_name, $other->name);
            }
        }

        $supporter->linkTo($member);
        $supporter->save();

        return $supporter;
    }
}
