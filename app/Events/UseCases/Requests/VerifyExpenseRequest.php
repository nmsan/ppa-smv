<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The treasurer verifying an expense says what paid it, once the books are open. */
#[MapInputName(SnakeCaseMapper::class)]
final class VerifyExpenseRequest extends Data
{
    public function __construct(
        /** Empty means the bank. */
        public ?string $paidFromAccountId = null,
    ) {}

    public static function rules(): array
    {
        return ['paid_from_account_id' => ['nullable', 'string', 'max:40']];
    }
}
