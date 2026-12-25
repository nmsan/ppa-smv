<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Exceptions;

use App\Foundation\UseCases\Exceptions\ClientAwareException;

final class AccountsException extends ClientAwareException
{
    public static function onlyBookkeepers(): self
    {
        return self::forbidden('Only the treasurer can keep the books.');
    }

    public static function cannotSeeBooks(): self
    {
        return self::forbidden('Only the treasurer and the finance reviewer can see the books.');
    }

    public static function onlyReviewerSignsOff(): self
    {
        return self::forbidden('Only the finance reviewer can sign this off.');
    }

    public static function cannotSignOwnEntry(): self
    {
        return new self('Someone else must sign this off: nobody signs off their own entry.');
    }

    public static function alreadySignedOff(): self
    {
        return new self('This has already been signed off.');
    }

    public static function accountNotFound(): self
    {
        return self::notFound('Account not found.');
    }

    public static function entryNotFound(): self
    {
        return self::notFound('Entry not found.');
    }

    public static function fundNotFound(): self
    {
        return self::notFound('Fund not found.');
    }

    public static function eventNotFound(): self
    {
        return self::notFound('Event not found.');
    }

    public static function noEvidence(): self
    {
        return self::notFound('No bill or receipt is attached to this entry.');
    }

    public static function notAReceipt(): self
    {
        return self::notFound('Only receipts have an official receipt.');
    }

    public static function entryIsFixed(): self
    {
        return new self('A saved entry cannot be changed or deleted. Reverse it and enter it again.');
    }

    public static function unbalanced(): self
    {
        return new self('The entry does not balance: what comes in must equal what goes out.');
    }

    public static function needsLines(): self
    {
        return self::onField('lines', 'Add at least one line with an amount.');
    }

    public static function lineNeedsAmount(): self
    {
        return self::onField('lines', 'Every line needs an amount more than zero.');
    }

    public static function lineNeedsFund(string $account): self
    {
        return self::onField('lines', "Say which fund the {$account} line belongs to.");
    }

    public static function lineTakesNoFund(string $account): self
    {
        return self::onField('lines', "{$account} belongs to no one fund. Leave its fund empty.");
    }

    public static function accountNotAllowedHere(string $account): self
    {
        return self::onField('lines', "{$account} cannot be used on this form.");
    }

    public static function notMoneyAccount(string $field): self
    {
        return self::onField($field, 'Choose a bank or cash account.');
    }

    public static function accountInactive(string $field, string $account): self
    {
        return self::onField($field, "{$account} is no longer in use.");
    }

    public static function sameAccount(): self
    {
        return self::onField('to_account_id', 'Choose two different accounts.');
    }

    public static function sameFund(): self
    {
        return self::onField('to_fund_id', 'Choose two different funds.');
    }

    public static function inFuture(): self
    {
        return self::onField('entered_on', 'The date cannot be in the future.');
    }

    public static function needsOpening(): self
    {
        return new self('Record the opening position first: the books start from it.');
    }

    public static function beforeOpening(string $opensOn): self
    {
        return self::onField('entered_on', "The books start on {$opensOn}. Nothing can be entered before that.");
    }

    public static function openingExists(): self
    {
        return new self('The opening position is already recorded. Reverse it first to record it again.');
    }

    public static function cashWouldGoNegative(string $account): self
    {
        return new self("{$account} would go below zero. Record the money that came in first, or check the amount.");
    }

    public static function fundWouldGoNegative(string $fund): self
    {
        return new self("{$fund} would go below zero. A restricted fund can only spend what was given to it.");
    }

    public static function fundClosed(string $fund): self
    {
        return new self("{$fund} is closed. Nothing more can be posted to it.");
    }

    public static function fundNotEmpty(string $fund): self
    {
        return new self("{$fund} still has a balance. Move all of it before closing the fund.");
    }

    public static function openingFundsAreRestricted(): self
    {
        return self::onField('funds', 'Only restricted funds take an opening balance; the rest is the general fund.');
    }

    public static function alreadyReversed(): self
    {
        return new self('This entry has already been reversed.');
    }

    public static function cannotReverseReversal(): self
    {
        return new self('A reversal cannot itself be reversed. Enter the right entry instead.');
    }

    public static function openingInUse(): self
    {
        return new self('The opening position can only be reversed before anything else is entered. Correct it with an adjustment instead.');
    }

    public static function reversalNeedsReason(): self
    {
        return self::onField('reason', 'Say why it is being reversed.');
    }

    public static function paymentNeedsEvidence(): self
    {
        return self::onField('evidence', 'Attach the bill or receipt, or say why there is none.');
    }

    public static function needsName(): self
    {
        return self::onField('name', 'Give it a name.');
    }

    public static function nameTaken(string $name): self
    {
        return self::onField('name', "There is already one called \"{$name}\".");
    }

    public static function holderNotFound(): self
    {
        return self::onField('holder_id', 'Choose who holds this cash.');
    }

    public static function generalFundRequired(): self
    {
        return new self('The general fund is missing. Run the migrations again.');
    }

    public static function accountNotYours(string $field): self
    {
        return self::onField($field, 'Choose your own cash or the bank: only the treasurer records money into other accounts.');
    }

    public static function fundNotAllowed(): self
    {
        return self::onField('fund_id', 'Choose the general fund or a fund for a set purpose.');
    }

    public static function reverseAtSource(string $where): self
    {
        return new self("This entry came from {$where}. Void it there and its entry is reversed with it.");
    }

    public static function feeCannotBeUndone(): self
    {
        return new self('A membership fee is not undone. If it went to the wrong account, move the money with a transfer.');
    }

    public static function payoutFeeTooLarge(): self
    {
        return self::onField('fee', 'The fee must be less than the amount paid out.');
    }

    public static function handoverNotFound(): self
    {
        return self::notFound('That handover could not be found.');
    }

    public static function notYourCash(): self
    {
        return self::forbidden('Only the person holding this cash can hand it over.');
    }

    public static function notYoursToConfirm(): self
    {
        return self::forbidden('Only the person receiving the money confirms the handover.');
    }

    public static function handoverDone(): self
    {
        return new self('This handover has already been confirmed or cancelled.');
    }

    public static function handToSameAccount(): self
    {
        return self::onField('to_account_id', 'Hand it to someone else, or to the bank.');
    }

    public static function handoverMoreThanHeld(string $held): self
    {
        return self::onField('amount', "You hold {$held}, less any handover still waiting. Hand over no more than that.");
    }

    public static function confirmOwnHandover(): self
    {
        return new self('The person receiving the money confirms it, not the one handing it over.');
    }
}
