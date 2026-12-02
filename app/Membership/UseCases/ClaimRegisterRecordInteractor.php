<?php

declare(strict_types=1);

namespace App\Membership\UseCases;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipNumber;
use App\Membership\Entities\Models\Member;
use App\Membership\UseCases\Exceptions\MembershipException;
use App\Membership\UseCases\Requests\ClaimRegisterRecordRequest;

/**
 * Someone already in the old register links their new account to their record,
 * proving it is theirs with the phone number or NIC on file. Every failure gives
 * the same answer, so the form cannot be used to discover who is a member.
 */
final readonly class ClaimRegisterRecordInteractor
{
    public function execute(User $user, ClaimRegisterRecordRequest $request): Member
    {
        if (Member::query()->where('user_id', $user->id)->exists()) {
            throw MembershipException::alreadyLinked();
        }

        try {
            $number = MembershipNumber::fromSequence((int) preg_replace('/\D/', '', $request->membershipNumber));
        } catch (MembershipException) {
            throw MembershipException::noMatchingRecord();
        }

        $record = Member::query()->where('membership_number', $number->value)->first();
        if (! $record || $record->user_id !== null || ! $record->matchesClaim($request->phone, $request->nic)) {
            throw MembershipException::noMatchingRecord();
        }

        $record->linkToAccount($user);
        $record->save();

        return $record;
    }
}
