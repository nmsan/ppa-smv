<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use App\Membership\Entities\MembershipCategory;
use App\Membership\UseCases\Requests\Concerns\MemberRecordRules;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The secretary's "Add member" form: a batch year is required, and a number can be given at once. */
#[MapInputName(SnakeCaseMapper::class)]
final class AddMemberRequest extends Data
{
    use MemberRecordRules;

    public function __construct(
        public string $fullName,
        public MembershipCategory $category,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $whatsapp = null,
        public ?string $nic = null,
        public ?int $olYear = null,
        public ?int $alYear = null,
        public ?string $country = null,
        public ?string $gender = null,
        public ?string $admissionNumber = null,
        /** Approve at once with the next membership number. */
        public bool $giveNumber = false,
    ) {}

    public static function rules(): array
    {
        return [
            ...self::recordRules(),
            'ol_year' => ['nullable', 'required_without:al_year', 'integer', 'between:1940,2100'],
            'al_year' => ['nullable', 'required_without:ol_year', 'integer', 'between:1940,2100'],
            'give_number' => ['boolean'],
        ];
    }
}
