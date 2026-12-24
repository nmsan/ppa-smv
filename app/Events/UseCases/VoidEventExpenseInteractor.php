<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\Entities\Models\JournalLine;
use App\Events\Entities\Models\EventExpense;
use App\Events\UseCases\Concerns\FindsEventMoney;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\VoidExpenseRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes a wrong expense out of the figures, with the reason, keeping the row
 * (BR-008). Whoever manages the event can void an expense the treasurer has
 * not verified yet, to correct their own mistake; a verified one only the
 * treasurer can void. An expense paid through the books is reversed there
 * instead, so the payment and the expense go together.
 */
final readonly class VoidEventExpenseInteractor
{
    use FindsEventMoney, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $expenseId, VoidExpenseRequest $request): EventExpense
    {
        return DB::transaction(function () use ($user, $eventId, $expenseId, $request): EventExpense {
            $expense = $this->expense($this->managedEvent($user, $eventId), $expenseId, lock: true);
            if ($expense->isVerified() && ! $this->access->canVerifyExpenses($user)) {
                throw EventsException::onlyTreasurerVoidsVerified();
            }
            $paidBy = JournalLine::query()->where(['source_type' => $expense->getMorphClass(), 'source_id' => $expense->id])->with('entry:id,number')->first();
            if ($paidBy !== null) {
                throw EventsException::expensePaidThroughBooks($paidBy->entry->number);
            }
            $expense->void($request->reason, $user, CarbonImmutable::now());
            $expense->save();

            return $expense;
        });
    }
}
