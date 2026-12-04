<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** "Find my record": the membership number, and the phone number or NIC on file to prove it. */
#[MapInputName(SnakeCaseMapper::class)]
final class ClaimRegisterRecordRequest extends Data
{
    public function __construct(
        public string $membershipNumber,
        public ?string $phone = null,
        public ?string $nic = null,
    ) {}

    public static function rules(): array
    {
        return [
            'membership_number' => ['required', 'string', 'max:10', 'regex:/^\s*[Mm]?\s*-?\s*\d{1,6}\s*$/'],
            'phone' => ['nullable', 'required_without:nic', 'string', 'max:20'],
            'nic' => ['nullable', 'required_without:phone', 'string', 'max:20'],
        ];
    }

    public static function messages(): array
    {
        return [
            'membership_number.regex' => 'Enter your membership number, for example M-123.',
            'phone.required_without' => 'Enter the phone number or the NIC you gave the association.',
            'nic.required_without' => 'Enter the phone number or the NIC you gave the association.',
        ];
    }
}
