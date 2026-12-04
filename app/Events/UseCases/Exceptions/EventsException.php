<?php

declare(strict_types=1);

namespace App\Events\UseCases\Exceptions;

use App\Foundation\UseCases\Exceptions\ClientAwareException;

final class EventsException extends ClientAwareException
{
    public static function onlyTreasurer(): self
    {
        return self::forbidden('Only the treasurer can create events and appoint their admins.');
    }

    public static function notYourEvent(): self
    {
        return self::forbidden('You are not an admin of this event.');
    }

    public static function onlyTreasurerVoids(): self
    {
        return self::forbidden('Only the treasurer can void a sale.');
    }

    public static function eventNotFound(): self
    {
        return self::notFound('Event not found.');
    }

    public static function ticketTypeNotFound(): self
    {
        return self::notFound('Ticket type not found.');
    }

    public static function saleNotFound(): self
    {
        return self::notFound('Sale not found.');
    }

    public static function ticketNotFound(): self
    {
        return self::notFound('Ticket not found. Check the link you were sent.');
    }

    public static function orderNotFound(): self
    {
        return self::notFound('Order not found. Check the link you were sent.');
    }

    public static function needsName(): self
    {
        return self::onField('name', 'Give it a name.');
    }

    public static function needsPeople(): self
    {
        return self::onField('people', 'A ticket admits at least one person.');
    }

    public static function priceCannotBeNegative(): self
    {
        return self::onField('price', 'The price cannot be less than zero.');
    }

    public static function ticketTypeExists(string $name): self
    {
        return self::onField('name', "This event already has a ticket type called \"{$name}\".");
    }

    public static function capacityBelowSold(int $sold): self
    {
        return self::onField('capacity', "{$sold} people already have tickets, so the capacity cannot be less than that.");
    }

    public static function quantityBelowSold(int $sold): self
    {
        return self::onField('quantity', "{$sold} have already been sold, so the limit cannot be less than that.");
    }

    public static function peopleFixedOnceSold(): self
    {
        return self::onField('people', 'Tickets of this type have already been sold, so the number of people it admits cannot change. Add a new ticket type instead.');
    }

    public static function needsTicketTypeToOpen(): self
    {
        return new self('Add a ticket type that is on sale before opening sales.');
    }

    public static function needsVenueToOpen(): self
    {
        return new self('Add the venue before opening sales.');
    }

    public static function startedAlready(): self
    {
        return new self('The event has already started. Change its date before opening sales.');
    }

    public static function eventIsOver(string $status): self
    {
        return new self('This event is '.mb_strtolower($status).', so it can no longer be changed.');
    }

    public static function cancelNeedsReason(): self
    {
        return self::onField('reason', 'Say why the event is cancelled. Ticket holders are told.');
    }

    public static function onlyTreasurerCancels(): self
    {
        return self::forbidden('Only the treasurer can cancel an event.');
    }

    public static function cannotMarkHeld(string $status): self
    {
        return new self('A '.mb_strtolower($status).' event cannot be marked as held. Only an event that sold tickets can.');
    }

    public static function notStartedYet(): self
    {
        return new self('The event has not started yet.');
    }

    public static function eventCancelled(): self
    {
        return new self('This event was cancelled.');
    }

    public static function membersEvent(): self
    {
        return self::forbidden('This event is for members. Sign in with your member account to see it.');
    }

    public static function alreadyOnSale(): self
    {
        return new self('Tickets are already on sale.');
    }

    public static function notOnSale(): self
    {
        return new self('Tickets are not on sale for this event.');
    }

    public static function salesClosedOn(string $when): self
    {
        return new self("Ticket sales closed on {$when}.");
    }

    public static function typeNotOnSale(string $type): self
    {
        return new self("{$type} tickets are not on sale.");
    }

    public static function soldOut(string $type, int $left): self
    {
        return new self($left === 0 ? "{$type} is sold out." : "Only {$left} {$type} left.");
    }

    public static function overCapacity(int $left): self
    {
        return new self($left === 0 ? 'The event is full.' : "Only {$left} ".($left === 1 ? 'place' : 'places').' left at the event.');
    }

    public static function membersOnly(string $type): self
    {
        return self::onField('membership_number', "{$type} tickets are for members. Enter the buyer's membership number.");
    }

    public static function noMemberWithNumber(string $number): self
    {
        return self::onField('membership_number', "No current member has the number {$number}.");
    }

    public static function noLoginWithEmail(string $email): self
    {
        return self::onField('emails', "No one has signed up with {$email}. They need to create an account first.");
    }

    public static function salesAreFixed(): self
    {
        return new self('A sale cannot be changed or deleted. Void it with a reason instead.');
    }

    public static function ticketsAreFixed(): self
    {
        return new self('A ticket cannot be changed once issued.');
    }

    public static function alreadyVoided(): self
    {
        return new self('This sale is already voided.');
    }

    public static function voidNeedsReason(): self
    {
        return self::onField('reason', 'Give a reason for voiding the sale.');
    }

    public static function needsEmail(): self
    {
        return self::onField('email', 'Give an email to send the tickets to.');
    }

    public static function voidedSaleNotSent(): self
    {
        return new self('This sale is voided, so its tickets are cancelled.');
    }

    public static function emailNotSent(): self
    {
        return new self('The email could not be sent. Try again later, or share the tickets on WhatsApp.');
    }

    public static function cannotWorkGate(): self
    {
        return self::forbidden('You cannot work the gate of this event.');
    }

    public static function gateNotOpenYet(string $day): self
    {
        return new self("The gate opens on {$day}.");
    }

    public static function gateClosed(): self
    {
        return new self('The gate for this event has closed.');
    }

    public static function notATicket(): self
    {
        return new self('This is not one of our tickets.');
    }

    public static function wrongEvent(string $event): self
    {
        return new self("This ticket is for {$event}, not this event.");
    }

    public static function ticketCancelled(string $number): self
    {
        return new self("{$number} was cancelled. It does not let anyone in.");
    }

    public static function alreadyAdmitted(string $number, string $at, string $by): self
    {
        return new self("{$number} was already admitted at {$at} by {$by}.");
    }

    public static function onlyTreasurerRefunds(): self
    {
        return self::forbidden('Only the treasurer can see and record refunds.');
    }

    public static function notAwaitingRefund(): self
    {
        return new self('This order is not waiting for a refund.');
    }

    public static function refundNeedsReference(): self
    {
        return self::onField('reference', "Give the refund's reference from the gateway or the bank.");
    }

    public static function usedTicketKeepsName(string $number): self
    {
        return new self("{$number} has been used at the entrance, so its name cannot change.");
    }

    public static function cancelledTicketKeepsName(string $number): self
    {
        return new self("{$number} was cancelled, so its name cannot change.");
    }

    public static function memberNotFound(): self
    {
        return self::onField('member_id', 'Pick a current member from the list.');
    }

    public static function alreadyOnCommittee(string $name): self
    {
        return self::onField('member_id', "{$name} is already on this event's committee.");
    }

    public static function committeeMemberNotFound(): self
    {
        return self::notFound('That person is not on this event\'s committee.');
    }

    public static function notOnCommittee(): self
    {
        return self::onField('assignee_id', 'Give the task to someone on this event\'s committee.');
    }

    public static function taskNotFound(): self
    {
        return self::notFound('Task not found.');
    }

    public static function doneTaskStays(): self
    {
        return new self('This task is done, so it is kept as a record. Reopen it first if it was ticked by mistake.');
    }

    public static function notYourTask(): self
    {
        return self::forbidden('This task is not yours. Ask the event\'s admins to give it to you.');
    }

    public static function taskNeedsTitle(): self
    {
        return self::onField('title', 'Say what needs doing.');
    }

    public static function expenseNeedsPayee(): self
    {
        return self::onField('payee', 'Say who was paid.');
    }

    public static function expenseNeedsAmount(): self
    {
        return self::onField('amount', 'Give the amount paid.');
    }

    public static function expenseIsFixed(): self
    {
        return new self('A saved expense cannot be changed. Void it with a reason and enter it again.');
    }

    public static function expenseNotFound(): self
    {
        return self::notFound('Expense not found.');
    }

    public static function expenseVoided(): self
    {
        return new self('This expense was voided.');
    }

    public static function onlyTreasurerVerifies(): self
    {
        return self::forbidden('Only the treasurer can verify expenses.');
    }

    public static function onlyTreasurerVoidsVerified(): self
    {
        return self::forbidden('This expense is verified, so only the treasurer can void it.');
    }

    public static function budgetLineNotFound(): self
    {
        return self::notFound('Budget line not found.');
    }

    public static function noReceipt(): self
    {
        return self::notFound('No receipt was attached to this expense.');
    }

    public static function expenseVoidNeedsReason(): self
    {
        return self::onField('reason', 'Say why this expense is voided.');
    }
}
