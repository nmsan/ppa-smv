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

    public static function cannotSignOwn(): self
    {
        return new self('Someone else must sign this off: nobody signs off their own work.');
    }

    // Months

    public static function monthClosed(string $month, string $field = 'entered_on'): self
    {
        return self::onField($field, "{$month} is closed, so nothing can be dated in it. Date it in an open month, or ask the finance reviewer to reopen {$month}.");
    }

    public static function monthNotEnded(string $month): self
    {
        return new self("{$month} has not ended yet.");
    }

    public static function monthBeforeBooks(): self
    {
        return new self('The books did not start until after that month.');
    }

    public static function monthAlreadyClosed(string $month): self
    {
        return new self("{$month} is already closed.");
    }

    public static function monthNotClosed(string $month): self
    {
        return new self("{$month} is not closed.");
    }

    public static function earlierMonthOpen(string $month): self
    {
        return new self("Close {$month} first: months are closed in order.");
    }

    public static function laterMonthClosed(string $month): self
    {
        return new self("Reopen {$month} first: a month is reopened only when no later month is closed.");
    }

    public static function bankNotReconciled(string $account): self
    {
        return new self("Reconcile {$account} for the month first.");
    }

    public static function reconcileAgain(string $account): self
    {
        return new self("The books for {$account} have changed since it was reconciled. Reconcile it again.");
    }

    public static function cashNotCounted(string $account): self
    {
        return new self("Count {$account} during the month first, with a witness.");
    }

    public static function paymentsAwaitingApproval(): self
    {
        return new self('A payment dated in the month is still waiting for approval. Have it approved, rejected or withdrawn first.');
    }

    public static function stillToSignOff(string $what): self
    {
        return new self("Sign off {$what} first.");
    }

    public static function reopenNeedsReason(): self
    {
        return self::onField('reason', 'Say why the month is being reopened.');
    }

    // Cash counts

    public static function countNotFound(): self
    {
        return self::notFound('Cash count not found.');
    }

    public static function countsOnlyCash(): self
    {
        return self::onField('account_id', 'Choose a cash account to count.');
    }

    public static function nothingToSignOff(): self
    {
        return new self('The count agreed with the books, so there is nothing to sign off.');
    }

    // Payment approval

    public static function approvalNotFound(): self
    {
        return self::notFound('Payment not found.');
    }

    public static function approvalDecided(): self
    {
        return new self('This payment has already been dealt with.');
    }

    public static function cannotApproveOwn(): self
    {
        return new self('Someone else must approve this payment: nobody approves their own.');
    }

    public static function rejectionNeedsReason(): self
    {
        return self::onField('reason', 'Say why the payment is not approved.');
    }

    public static function notYourPayment(): self
    {
        return self::forbidden('Only the person who entered the payment, or the treasurer, can withdraw it.');
    }

    // Bank statements and matching

    public static function statementsOnlyForBank(): self
    {
        return self::notFound('Statements are kept for bank accounts only.');
    }

    public static function unreadableStatement(string $why): self
    {
        return self::onField('file', "The statement could not be read: {$why}");
    }

    public static function statementLineNotFound(): self
    {
        return self::notFound('Statement line not found.');
    }

    public static function matchNotFound(): self
    {
        return self::notFound('Match not found.');
    }

    public static function alreadyMatched(): self
    {
        return new self('One of those lines is already matched. Refresh the page and try again.');
    }

    public static function matchNeedsBothSides(): self
    {
        return new self('Choose at least one statement line and one line in the books.');
    }

    public static function matchMustAgree(string $statement, string $books): self
    {
        return new self("The statement lines come to {$statement} and the lines in the books to {$books}. Matched lines must come to the same amount.");
    }

    public static function matchInClosedMonth(string $month): self
    {
        return new self("{$month} is closed, so its matches cannot change.");
    }

    public static function wrongWayForEntry(string $what): self
    {
        return new self("That line is the wrong way round for {$what}.");
    }

    // Reconciliation

    public static function reconciliationNotFound(): self
    {
        return self::notFound('Reconciliation not found.');
    }

    public static function statementLinesNotInBooks(int $count): self
    {
        return new self($count === 1
            ? 'One line on the statement is not in the books yet. Match it or enter it first.'
            : "{$count} lines on the statement are not in the books yet. Match them or enter them first.");
    }

    public static function reconciliationDiffers(string $difference): self
    {
        return self::onField('statement_balance', "The statement and the books differ by {$difference}. Check the statement balance, then look for what is missing on either side.");
    }

    // Loans, advances, gifts in kind and equipment

    public static function amountNeeded(string $field = 'amount'): self
    {
        return self::onField($field, 'Give an amount more than zero.');
    }

    public static function keptOnItsOwnPage(string $account, string $page): self
    {
        return self::onField('lines', "{$account} is kept on the {$page} page, so each one stays with who it belongs to. Enter it there.");
    }

    public static function openingNotThatMuch(string $account, string $left): self
    {
        return self::onField('in_opening', $left === 'Rs. 0.00'
            ? "All of the opening balance of {$account} has already been given out. Check the opening position."
            : "Only {$left} of the opening balance of {$account} is not yet given out.");
    }

    public static function loanNotFound(): self
    {
        return self::notFound('Loan not found.');
    }

    public static function repaysMoreThanOwed(string $owed): self
    {
        return self::onField('amount', "Only {$owed} is still owed on this loan.");
    }

    public static function loanNeedsLender(): self
    {
        return self::onField('lender', 'Say who lent the money.');
    }

    public static function advanceNotFound(): self
    {
        return self::notFound('Advance not found.');
    }

    public static function moreThanAdvanceHolds(string $left, string $field = 'amount'): self
    {
        return self::onField($field, "Only {$left} of this advance is left.");
    }

    public static function advanceForEvent(string $event): self
    {
        return new self("This advance is for {$event}. Enter the bill on the event, paid from this advance, so the event's accounts show it.");
    }

    public static function advanceNotForThisEvent(string $field): self
    {
        return self::onField($field, 'That advance is not for this event.');
    }

    public static function equipmentNotFound(): self
    {
        return self::notFound('Equipment not found.');
    }

    public static function belowEquipmentLimit(string $limit): self
    {
        return self::onField('cost', "Things costing less than {$limit} are spent when bought, not kept on the balance sheet. Pay for it on the Pay form and list it here as not on the balance sheet.");
    }

    public static function equipmentNeedsCost(): self
    {
        return self::onField('cost', 'Give what it cost.');
    }

    public static function alreadyDisposed(): self
    {
        return new self('That has already been disposed of.');
    }

    public static function giftNeedsGiver(): self
    {
        return self::onField('giver', 'Say who gave it.');
    }

    public static function supporterNotFound(): self
    {
        return self::onField('supporter_id', 'Supporter not found.');
    }

    public static function yearNotEnded(string $year): self
    {
        return new self("The {$year} financial year has not ended yet.");
    }

    public static function yearBeforeBooks(): self
    {
        return new self('The books did not start until after that year.');
    }

    public static function yearAlreadyClosed(string $year): self
    {
        return new self("The {$year} financial year is already closed.");
    }

    public static function yearNotClosed(string $year): self
    {
        return new self("The {$year} financial year has not been closed yet.");
    }

    public static function earlierYearOpen(string $year): self
    {
        return new self("Close the {$year} financial year first: years are closed in order.");
    }

    public static function monthsStillOpen(string $months): self
    {
        return new self("Close every month of the year first. Still open: {$months}.");
    }

    public static function unplacedAtYearEnd(): self
    {
        return new self('Money is still in To be placed at the year end. Move it to where it really is first.');
    }

    public static function monthInClosedYear(string $year): self
    {
        return new self("The {$year} financial year is closed, so its months stay closed. Correct it in the year that is open.");
    }

    public static function yearEndAdjustmentNotFound(): self
    {
        return self::notFound('That year-end adjustment is not in the books.');
    }

    public static function yearEndOnItsOwnPage(): self
    {
        return new self('A year-end adjustment is withdrawn on the Year end page, so it is cancelled within its own year.');
    }

    public static function yearEndAlreadyWithdrawn(): self
    {
        return new self('That year-end adjustment has already been withdrawn.');
    }

    public static function reportNotFound(): self
    {
        return self::notFound('There is no such report.');
    }

    public static function unreadableSheet(string $why): self
    {
        return self::onField('file', "The file could not be read: {$why}");
    }

    public static function notAMoneyAccount(string $code): self
    {
        return self::onField('account', "\"{$code}\" is not a bank or cash account.");
    }

    public static function importNotFound(): self
    {
        return self::notFound('That import is not in the books.');
    }

    public static function importAlreadySignedOff(): self
    {
        return new self('That import is already signed off.');
    }

    public static function importReversalFirst(string $ref): self
    {
        return new self("{$ref} must come before the line that reverses it.");
    }

    public static function importOverdrawsRecord(string $party): self
    {
        return new self("More is paid back to or set against {$party} than they lent or were paid.");
    }
}
