<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\EventExpense;
use App\Events\UseCases\Concerns\FindsEventMoney;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The treasurer confirms an expense against its receipt (BR-010). */
final readonly class VerifyEventExpenseInteractor
{
    use FindsEventMoney, FindsManagedEvent;

    public function __construct(private EventAccess $access) {}

    public function execute(User $user, string $eventId, string $expenseId): EventExpense
    {
        if (! $this->access->canVerifyExpenses($user)) {
            throw EventsException::onlyTreasurerVerifies();
        }

        return DB::transaction(function () use ($user, $eventId, $expenseId): EventExpense {
            $expense = $this->expense($this->managedEvent($user, $eventId), $expenseId, lock: true);
            $expense->verify($user, CarbonImmutable::now());
            $expense->save();

            return $expense;
        });
    }
}
