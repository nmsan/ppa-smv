<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Foundation\Entities\Money;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\SupporterKind;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A sponsorship or donation received for the event. A sponsor's payment can
 * count toward their pledge. A donor can ask to stay anonymous in public.
 * A thank-you email goes to the supporter unless it is turned off.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class EventContributionRequest extends Data
{
    use SupporterChoice;

    public function __construct(
        public ContributionType $type,
        public string $amount,
        public string $receivedOn,
        public ?string $supporterId = null,
        public ?string $newSupporterName = null,
        public ?SupporterKind $newSupporterKind = null,
        public ?string $newSupporterEmail = null,
        public ?string $newSupporterPhone = null,
        public ?string $pledgeId = null,
        public ?string $reference = null,
        public ?string $note = null,
        public bool $anonymous = false,
        public bool $sendThanks = true,
        /** Where the money went, once the books are open; empty takes the suggestion. */
        public ?string $moneyAccountId = null,
        /** Whose money it is; empty means the event's fund. */
        public ?string $fundId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ContributionType::class)],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            ...self::supporterRules(),
            'pledge_id' => ['nullable', 'string', 'max:26'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'anonymous' => ['sometimes', 'boolean'],
            'send_thanks' => ['sometimes', 'boolean'],
            'money_account_id' => ['nullable', 'string', 'max:40'],
            'fund_id' => ['nullable', 'string', 'max:26'],
        ];
    }

    public static function messages(): array
    {
        return [
            ...self::supporterMessages(),
            'amount.required' => 'Give the amount received.',
            'amount.regex' => 'Enter an amount such as 25,000.',
            'received_on.before_or_equal' => 'The date received cannot be in the future.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        $properties = self::blankSupporterFields($properties);
        foreach (['pledge_id', 'reference', 'note'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }

        return $properties;
    }

    public function amount(): Money
    {
        return MoneyInput::parse($this->amount);
    }

    public function receivedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->receivedOn)->startOfDay();
    }
}
