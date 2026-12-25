<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases\Requests;

use App\Fundraising\Entities\ContributionType;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A payment from a supporter. The event is an existing one ($eventId), a new
 * one ($eventId "new" and $newEvent), or none (a general contribution).
 */
#[MapInputName(SnakeCaseMapper::class)]
final class RecordContributionRequest extends Data
{
    public function __construct(
        public ContributionType $type,
        /** As typed: "25,000", "Rs. 25000.50". */
        public string $amount,
        public string $receivedOn,
        public ?string $eventId = null,
        public ?string $newEvent = null,
        public ?string $reference = null,
        public ?string $note = null,
        /** Where the money went, once the books are open; empty takes the suggestion. */
        public ?string $moneyAccountId = null,
        /** Whose money it is; empty means its event's fund, or the general fund. */
        public ?string $fundId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ContributionType::class)],
            'amount' => ['required', 'string', 'regex:/^\s*(LKR|Rs\.?)?\s*\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*$/i'],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'event_id' => ['nullable', 'string'],
            'new_event' => ['nullable', 'required_if:event_id,new', 'string', 'max:150'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'money_account_id' => ['nullable', 'string', 'max:40'],
            'fund_id' => ['nullable', 'string', 'max:26'],
        ];
    }

    public static function messages(): array
    {
        return [
            'amount.regex' => 'Enter an amount such as 25,000 or 25000.50.',
            'new_event.required_if' => 'Give the new event or project a name.',
        ];
    }

    public function amountCents(): int
    {
        preg_match('/\d[\d,]*(\.\d{1,2})?/', $this->amount, $m);

        return (int) round(((float) str_replace(',', '', $m[0])) * 100);
    }

    public function existingEventId(): ?string
    {
        return $this->eventId !== null && $this->eventId !== '' && $this->eventId !== 'new' ? $this->eventId : null;
    }

    public function newEventName(): ?string
    {
        return $this->eventId === 'new' && trim((string) $this->newEvent) !== '' ? $this->newEvent : null;
    }
}
