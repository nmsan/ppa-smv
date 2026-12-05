<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases\Exceptions;

use App\Foundation\UseCases\Exceptions\ClientAwareException;

final class FundraisingException extends ClientAwareException
{
    public static function onlyTreasurer(): self
    {
        return self::forbidden('Only the treasurer can change supporter accounts.');
    }

    public static function supporterNotFound(): self
    {
        return self::notFound('Supporter not found.');
    }

    public static function eventNotFound(): self
    {
        return self::notFound('Event not found.');
    }

    public static function contributionNotFound(): self
    {
        return self::notFound('Contribution not found.');
    }

    public static function noMemberWithNumber(string $number): self
    {
        return new self("No member has the number {$number}. Check the number and try again.");
    }

    public static function memberLinkedElsewhere(string $member, string $supporter): self
    {
        return new self("{$member} is already linked to the supporter \"{$supporter}\".");
    }

    public static function memberHasAccount(string $member, string $supporter): self
    {
        return new self("{$member} already has a supporter account ({$supporter}). Add the contribution there.");
    }

    public static function supporterExists(string $name): self
    {
        return new self("A supporter called \"{$name}\" already exists. Add the contribution to their account instead.");
    }

    public static function nameTakenByAnother(string $name): self
    {
        return new self("Another supporter is already called \"{$name}\".");
    }

    public static function eventExists(string $name): self
    {
        return new self("There is already an event called \"{$name}\".");
    }

    public static function supporterNeedsName(): self
    {
        return new self('A supporter needs a name.');
    }

    public static function eventNeedsName(): self
    {
        return new self('An event needs a name.');
    }

    public static function onlyIndividualsLink(): self
    {
        return new self('Only an individual can be linked to a membership.');
    }

    public static function amountMustBePositive(): self
    {
        return new self('A contribution must be more than zero.');
    }

    public static function receivedInFuture(): self
    {
        return new self('The date received cannot be in the future.');
    }

    public static function alreadyVoided(): self
    {
        return new self('This contribution is already voided.');
    }

    public static function voidNeedsReason(): self
    {
        return new self('Say why the contribution is being voided.');
    }

    public static function ledgerIsAppendOnly(): self
    {
        return new self('A contribution is never edited. Void it and record the correct amount.');
    }

    public static function packageNeedsName(): self
    {
        return self::onField('name', 'Give the package a name, such as Gold.');
    }

    public static function packageExists(string $name): self
    {
        return self::onField('name', "There is already a {$name} package.");
    }

    public static function packageInUse(): self
    {
        return new self('Sponsors have pledged this package, so it stays. You can still change it.');
    }

    public static function packageNotFound(): self
    {
        return self::notFound('Package not found.');
    }

    public static function pledgeIsFixed(): self
    {
        return new self('A pledge is never edited. Void it and record the new one.');
    }

    public static function pledgeNotFound(): self
    {
        return self::notFound('Pledge not found.');
    }

    public static function pledgeOfAnother(): self
    {
        return self::onField('pledge_id', 'That pledge is from another sponsor.');
    }

    public static function benefitNotFound(): self
    {
        return self::notFound('Benefit not found.');
    }

    public static function amountNeeded(): self
    {
        return self::onField('amount', 'Give an amount more than zero.');
    }

    public static function pledgeVoided(): self
    {
        return new self('This pledge is already voided.');
    }
}
