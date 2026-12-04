<?php

declare(strict_types=1);

namespace App\Events\UseCases\Concerns;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventBudgetLine;
use App\Events\Entities\Models\EventExpense;
use App\Events\UseCases\Exceptions\EventsException;

/** A budget line or expense, looked up within its event only. */
trait FindsEventMoney
{
    private function budgetLine(Event $event, string $id): EventBudgetLine
    {
        return EventBudgetLine::query()->where('event_id', $event->id)->find($id) ?? throw EventsException::budgetLineNotFound();
    }

    private function expense(Event $event, string $id, bool $lock = false): EventExpense
    {
        return EventExpense::query()->where('event_id', $event->id)->when($lock, fn ($q) => $q->lockForUpdate())->find($id)
            ?? throw EventsException::expenseNotFound();
    }
}
