<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\Fund;
use App\Accounts\UseCases\Concerns\FindsEventFund;
use App\Events\UseCases\EventStatement;
use App\IAM\Entities\Models\User;

/**
 * An event's money as the books see it: every entry posted to its fund, with
 * the account it went through and a running balance (its surplus or deficit
 * so far), beside what the Events module's statement says, so any difference
 * shows: a sale not yet banked, or an expense entered on the event but not yet paid.
 */
final readonly class GetEventFundInteractor
{
    use FindsEventFund;

    public function __construct(private AccountsAccess $access, private CashBook $book, private EventStatement $statement) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->eventFor($user, $eventId);
        $fund = Fund::query()->where('event_id', $event->id)->first();
        $book = $fund === null ? null : $this->book->fund($fund);
        $statement = $this->statement->for($event);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'starts_at' => $event->starts_at->toIso8601String(),
                'status' => $event->status->value,
                'status_label' => $event->status->label(),
            ],
            'fund' => $fund === null ? null : ['id' => $fund->id, 'name' => $fund->name, 'closed' => $fund->isClosed()],
            'book' => $book ?? ['rows' => [], 'total_in_cents' => 0, 'total_out_cents' => 0, 'balance_cents' => 0, 'by_account' => []],
            'event_statement' => [
                'income_cents' => $statement['income']['actual_cents'],
                'expenses_cents' => $statement['expenses']['actual_cents'],
                'result_cents' => $statement['result']['actual_cents'],
            ],
            'can_see_books' => $this->access->canSeeBooks($user),
        ];
    }
}
