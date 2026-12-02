<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The member a supporter is. No number unlinks them. */
#[MapInputName(SnakeCaseMapper::class)]
final class LinkSupporterRequest extends Data
{
    public function __construct(public ?string $membershipNumber = null) {}

    public static function rules(): array
    {
        return ['membership_number' => SupporterDetailsRequest::MEMBERSHIP_NUMBER];
    }

    public static function messages(): array
    {
        return ['membership_number.regex' => 'Enter a membership number such as M-123.'];
    }
}
