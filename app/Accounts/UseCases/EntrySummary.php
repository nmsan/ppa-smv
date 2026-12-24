<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\JournalEntry;

/** How an entry is shown in a list: its number, what it was, and its size (the total of one side). */
final class EntrySummary
{
    /** @return array<string, mixed> */
    public static function of(JournalEntry $entry): array
    {
        return [
            'id' => $entry->id,
            'number' => $entry->number,
            'kind' => $entry->kind->value,
            'kind_label' => $entry->kind->label(),
            'entered_on' => $entry->entered_on->toDateString(),
            'description' => $entry->description,
            'counterparty' => $entry->counterparty,
            'amount_cents' => (int) $entry->lines->where('amount_cents', '>', 0)->sum('amount_cents'),
            'reversed' => $entry->relationLoaded('reversal') ? $entry->reversal !== null : $entry->isReversed(),
            'is_reversal' => $entry->reverses_id !== null,
        ];
    }
}
