<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\PlatformPostings;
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
 * treasurer can void. Its entry in the books, if it has one, is reversed with
 * it, so the payment and the expense go together.
 */
final readonly class VoidEventExpenseInteractor
{
    use FindsEventMoney, FindsManagedEvent;

    public function __construct(private EventAccess $access, private PlatformPostings $postings) {}

    public function execute(User $user, string $eventId, string $expenseId, VoidExpenseRequest $request): EventExpense
    {
        return DB::transaction(function () use ($user, $eventId, $expenseId, $request): EventExpense {
            $expense = $this->expense($this->managedEvent($user, $eventId), $expenseId, lock: true);
            if ($expense->isVerified() && ! $this->access->canVerifyExpenses($user)) {
                throw EventsException::onlyTreasurerVoidsVerified();
            }
            $expense->void($request->reason, $user, CarbonImmutable::now());
            $expense->save();
            $this->postings->voided($expense, $user, $request->reason);

            return $expense;
        });
    }
}
