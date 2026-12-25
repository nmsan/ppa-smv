<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Events\Entities\Models\EventExpense;
use App\Events\UseCases\Concerns\FindsEventMoney;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Exceptions\EventsException;
use App\Events\UseCases\Requests\VerifyExpenseRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The treasurer confirms an expense against its receipt (BR-010). Once the books are open, verifying enters it in them, from the account that paid it. */
final readonly class VerifyEventExpenseInteractor
{
    use FindsEventMoney, FindsManagedEvent;

    public function __construct(private EventAccess $access, private PlatformPostings $postings) {}

    public function execute(User $user, string $eventId, string $expenseId, VerifyExpenseRequest $request): EventExpense
    {
        if (! $this->access->canVerifyExpenses($user)) {
            throw EventsException::onlyTreasurerVerifies();
        }

        return DB::transaction(function () use ($user, $eventId, $expenseId, $request): EventExpense {
            $event = $this->managedEvent($user, $eventId);
            $expense = $this->expense($event, $expenseId, lock: true);
            $expense->verify($user, CarbonImmutable::now());
            $expense->save();
            $this->postings->expense($expense->setRelation('event', $event), $user, $request->paidFromAccountId);

            return $expense;
        });
    }
}
