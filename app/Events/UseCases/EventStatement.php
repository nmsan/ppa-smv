<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\BudgetKind;
use App\Events\Entities\ExpenseCategory;
use App\Events\Entities\IncomeCategory;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventBudgetLine;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\Ticket;
use App\Events\Entities\Models\TicketOrder;
use Illuminate\Support\Collection;

/**
 * An event's money, worked out each time and never stored: for income and
 * for spending, the budget against what actually came in or went out, by
 * category, and the result (surplus or deficit).
 *
 * Actual ticket income is the price of tickets still valid, so voided and
 * refunded sales drop out. Sponsorships and donations will come from the
 * event's fundraising contributions once the two are linked (roadmap phase
 * 5); until then they show their budget only. Expenses count from the moment
 * they are entered; those the treasurer has not verified yet are shown apart.
 * Outstanding is what online buyers are still paying for.
 */
final class EventStatement
{
    /** @return array<string, mixed> */
    public function for(Event $event): array
    {
        /** @var Collection<int, EventBudgetLine> $budget */
        $budget = EventBudgetLine::query()->where('event_id', $event->id)->get();
        /** @var Collection<int, EventExpense> $expenses */
        $expenses = EventExpense::query()->where('event_id', $event->id)->counting()->get(['category', 'amount_cents', 'verified_at']);

        $incomeActual = [
            IncomeCategory::Tickets->value => (int) Ticket::query()->where('event_id', $event->id)->valid()->sum('price_cents'),
        ];
        $income = $this->side(BudgetKind::Income, IncomeCategory::cases(), $budget, $incomeActual, []);

        $spentActual = [];
        $unverified = [];
        foreach ($expenses as $e) {
            $spentActual[$e->category->value] = ($spentActual[$e->category->value] ?? 0) + $e->amount_cents;
            if ($e->verified_at === null) {
                $unverified[$e->category->value] = ($unverified[$e->category->value] ?? 0) + $e->amount_cents;
            }
        }
        $spending = $this->side(BudgetKind::Expense, ExpenseCategory::cases(), $budget, $spentActual, $unverified);

        $outstanding = (int) TicketOrder::query()->where('event_id', $event->id)->holding()->sum('total_cents');

        return [
            'income' => $income,
            'expenses' => $spending,
            'result' => [
                'budget_cents' => $income['budget_cents'] - $spending['budget_cents'],
                'actual_cents' => $income['actual_cents'] - $spending['actual_cents'],
            ],
            'outstanding_cents' => $outstanding,
        ];
    }

    /**
     * @param  list<IncomeCategory|ExpenseCategory>  $categories
     * @param  Collection<int, EventBudgetLine>  $budget
     * @param  array<string, int>  $actual
     * @param  array<string, int>  $unverified
     * @return array<string, mixed>
     */
    private function side(BudgetKind $kind, array $categories, Collection $budget, array $actual, array $unverified): array
    {
        $rows = [];
        foreach ($categories as $category) {
            $planned = (int) $budget->where('kind', $kind)->where('category', $category->value)->sum('estimated_cents');
            $real = $actual[$category->value] ?? 0;
            // Only categories with a budget or money in them, to keep the table short.
            if ($planned === 0 && $real === 0) {
                continue;
            }
            $rows[] = [
                'category' => $category->value,
                'label' => $category->label(),
                'budget_cents' => $planned,
                'actual_cents' => $real,
                'unverified_cents' => $unverified[$category->value] ?? 0,
            ];
        }

        return [
            'rows' => $rows,
            'budget_cents' => array_sum(array_column($rows, 'budget_cents')),
            'actual_cents' => array_sum(array_column($rows, 'actual_cents')),
            'unverified_cents' => array_sum(array_column($rows, 'unverified_cents')),
        ];
    }
}
