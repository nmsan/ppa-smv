<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Accounts\UseCases\GetBooksChoicesInteractor;
use App\Events\Entities\BudgetKind;
use App\Events\Entities\Models\EventBudgetLine;
use App\Events\Entities\Models\EventExpense;
use App\Events\UseCases\Concerns\FindsManagedEvent;
use App\IAM\Entities\Models\User;

/**
 * The Money tab: the statement (budget against actual), the budget lines, and
 * every expense, newest first, with whether the treasurer has verified it.
 * Voided expenses stay listed, struck through, with their reason.
 */
final readonly class GetEventMoneyInteractor
{
    use FindsManagedEvent;

    public function __construct(private EventAccess $access, private EventHeader $header, private EventStatement $statement, private GetBooksChoicesInteractor $books) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $eventId): array
    {
        $event = $this->managedEvent($user, $eventId);

        return [
            ...$this->header->for($user, $event),
            // The account (and fund) pickers once the books are open; null until then.
            'books' => $this->books->execute($user, $event),
            'statement' => $this->statement->for($event),
            'budget' => EventBudgetLine::query()->where('event_id', $event->id)->orderBy('kind')->orderBy('category')->orderBy('created_at')->get()
                ->map(fn (EventBudgetLine $l) => [
                    'id' => $l->id,
                    'kind' => $l->kind->value,
                    'category' => $l->category,
                    'category_label' => $l->kind->categoryLabel($l->category),
                    'description' => $l->description,
                    'estimated_cents' => $l->estimated_cents,
                ])->values()->all(),
            'expenses' => EventExpense::query()->where('event_id', $event->id)->with(['enteredBy:id,name', 'verifiedBy:id,name'])
                ->orderByDesc('spent_on')->orderByDesc('created_at')->get()
                ->map(fn (EventExpense $e) => [
                    'id' => $e->id,
                    'category' => $e->category->value,
                    'category_label' => $e->category->label(),
                    'payee' => $e->payee,
                    'description' => $e->description,
                    'amount_cents' => $e->amount_cents,
                    'spent_on' => $e->spent_on->toDateString(),
                    'has_receipt' => $e->receipt_path !== null,
                    'entered_by' => $e->enteredBy?->name,
                    'verified' => $e->isVerified(),
                    'verified_by' => $e->verifiedBy?->name,
                    'voided' => $e->isVoided(),
                    'void_reason' => $e->void_reason,
                    // Who manages the event can correct their own mistake until the treasurer has verified it.
                    'can_void' => ! $e->isVoided() && (! $e->isVerified() || $this->access->canVerifyExpenses($user)),
                ])->values()->all(),
            'categories' => [
                BudgetKind::Income->value => $this->options(BudgetKind::Income),
                BudgetKind::Expense->value => $this->options(BudgetKind::Expense),
            ],
        ];
    }

    /** @return list<array{value: string, label: string}> */
    private function options(BudgetKind $kind): array
    {
        return array_map(fn (string $c) => ['value' => $c, 'label' => $kind->categoryLabel($c)], $kind->categories());
    }
}
