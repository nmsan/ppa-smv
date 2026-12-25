<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\PlatformPostings;
use App\Events\Entities\Models\EventExpense;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\Events\UseCases\Contracts\ReceiptStore;
use App\Events\UseCases\Requests\EventExpenseRequest;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Records money an event spent, with its receipt. Anyone who manages the
 * event can, even after it is held or cancelled, because bills arrive after
 * the day. It counts straight away and waits for the treasurer to verify it.
 * An expense the treasurer enters is verified as it is entered, and once the
 * books are open it is entered in them then, from the account that paid it.
 */
final readonly class RecordEventExpenseInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private ReceiptStore $receipts, private EventNotices $notices, private PlatformPostings $postings) {}

    public function execute(User $user, string $eventId, EventExpenseRequest $request): EventExpense
    {
        $event = $this->managedEvent($user, $eventId);
        $now = CarbonImmutable::now();

        $expense = new EventExpense([
            'event_id' => $event->id,
            'category' => $request->category,
            'payee' => $request->payee,
            'description' => $request->description,
            'amount_cents' => $request->amount()->cents,
            'spent_on' => $request->spentOn(),
            'receipt_path' => $request->receipt === null ? null : $this->receipts->store($request->receipt, 'receipts/'.$event->id),
            'entered_by' => $user->id,
        ]);
        if ($this->access->canVerifyExpenses($user)) {
            $expense->verify($user, $now);
        }
        DB::transaction(function () use ($expense, $event, $user, $request): void {
            $expense->save();
            if ($expense->isVerified()) {
                $this->postings->expense($expense->setRelation('event', $event), $user, $request->paidFromAccountId);
            }
        });

        if (! $expense->isVerified()) {
            $this->notices->expenseToVerify($expense);
        }

        return $expense;
    }
}
