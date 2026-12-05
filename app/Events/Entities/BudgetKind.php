<?php

declare(strict_types=1);

namespace App\Events\Entities;

enum BudgetKind: string
{
    case Income = 'income';
    case Expense = 'expense';

    /** @return list<string> the categories this side of the budget uses */
    public function categories(): array
    {
        return array_map(fn ($c) => $c->value, $this === self::Income ? IncomeCategory::cases() : ExpenseCategory::cases());
    }

    public function categoryLabel(string $category): string
    {
        return $this === self::Income ? IncomeCategory::from($category)->label() : ExpenseCategory::from($category)->label();
    }
}
