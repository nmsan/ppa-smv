<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;

/** The split lines shared by the Receive and Pay forms: what each part was for, which fund or event, how much. */
final class EntryLines
{
    /** @return array<string, list<string>> */
    public static function rules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.account_id' => ['required', 'string'],
            'lines.*.fund_id' => ['nullable', 'string'],
            'lines.*.event_id' => ['nullable', 'string'],
            'lines.*.amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'lines.*.memo' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** @return array<string, string> */
    public static function messages(): array
    {
        return [
            'lines.required' => 'Add at least one line with an amount.',
            'lines.*.account_id.required' => 'Say what each line was for.',
            'lines.*.amount.required' => 'Give an amount on each line.',
            'lines.*.amount.regex' => 'Enter amounts such as 45,000.',
        ];
    }
}
