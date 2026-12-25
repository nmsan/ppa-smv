<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What a statement line nobody entered is: the bank's charges, interest, or a deposit still to be explained. */
#[MapInputName(SnakeCaseMapper::class)]
final class StatementEntryRequest extends Data
{
    public const CHARGES = 'charges';

    public const INTEREST = 'interest';

    public const TO_IDENTIFY = 'to_identify';

    public function __construct(public string $as) {}

    public static function rules(): array
    {
        return ['as' => ['required', Rule::in([self::CHARGES, self::INTEREST, self::TO_IDENTIFY])]];
    }

    public static function messages(): array
    {
        return ['as.required' => 'Say what the line is.', 'as.in' => 'Say what the line is.'];
    }
}
