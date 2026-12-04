<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Exceptions;

use App\Foundation\UseCases\Exceptions\ClientAwareException;

final class MembershipException extends ClientAwareException
{
    /** A business rule a value broke (a year out of range, an unknown number format...). */
    public static function invalid(string $message): self
    {
        return new self($message);
    }

    public static function memberNotFound(): self
    {
        return self::notFound('Member not found.');
    }

    public static function applicantNotFound(): self
    {
        return self::notFound('Applicant not found.');
    }

    public static function planNotFound(): self
    {
        return self::notFound('Membership plan not found.');
    }

    public static function noMembershipYet(): self
    {
        return self::notFound('You do not have a membership record yet.');
    }

    public static function cannotReviewApplicants(): self
    {
        return self::forbidden('You cannot review applicants.');
    }

    public static function cannotViewMembers(): self
    {
        return self::forbidden('You cannot view the member list.');
    }

    public static function notLinkedToABatch(): self
    {
        return self::forbidden('Your account is not linked to a batch yet.');
    }

    public static function notYourBatch(): self
    {
        return self::forbidden('You can only approve applicants from your own batch.');
    }

    public static function onlySecretaryAdds(): self
    {
        return self::forbidden('Only the membership secretary can add members.');
    }

    public static function onlySecretaryEdits(): self
    {
        return self::forbidden('Only the membership secretary can edit member records.');
    }

    public static function onlyTreasurer(): self
    {
        return self::forbidden('Only the treasurer can manage membership fees.');
    }

    public static function alreadyHasMembership(): self
    {
        return new self('You already have a membership record.');
    }

    public static function nicAlreadyApplied(): self
    {
        return new self('This NIC is already registered. If you are already a member, use "Find my record" instead.');
    }

    public static function nicBelongsToAnotherMember(string $then = ''): self
    {
        return new self(trim('This NIC is already registered to another member. '.$then));
    }

    public static function alreadyLinked(): self
    {
        return new self('Your account is already linked to a membership.');
    }

    /** The same answer for every failed claim, so the form cannot be used to find out who is a member. */
    public static function noMatchingRecord(): self
    {
        return new self('We could not match those details to a membership record. Check your membership number, or contact the secretary.');
    }

    public static function chooseAPlan(): self
    {
        return new self('Please choose annual or life membership.');
    }

    public static function planClosed(string $plan): self
    {
        return new self("{$plan} is not open for new requests at the moment.");
    }

    public static function nameRequired(): self
    {
        return new self('Full name is required.');
    }

    public static function lockedDetails(): self
    {
        return new self('Your name, NIC and batch years can only be changed by the membership secretary.');
    }

    public static function recordAlreadyLinked(): self
    {
        return new self('This membership is already linked to an account.');
    }

    public static function notApprovedYet(): self
    {
        return new self('This request has not been approved yet, so no fee can be recorded.');
    }

    public static function rejectionReasonRequired(): self
    {
        return new self('A rejection reason is required.');
    }

    public static function cannotMove(string $from, string $to): self
    {
        return new self("Cannot move a member from {$from} to {$to}.");
    }

    public static function honoraryIsGiven(): self
    {
        return new self('Honorary membership is given by the committee, not requested.');
    }

    public static function planNeedsName(): self
    {
        return new self('The plan needs a name.');
    }

    public static function amountMustBePositive(string $what = 'amount'): self
    {
        return new self("The {$what} must be more than zero.");
    }

    public static function receivedInFuture(): self
    {
        return new self('The date received cannot be in the future.');
    }
}
