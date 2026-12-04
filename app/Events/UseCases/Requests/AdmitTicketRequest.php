<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A ticket at the gate: the code from its QR (the scanner may send the whole
 * link), or the ticket chosen from a search when the guest has no phone.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class AdmitTicketRequest extends Data
{
    public function __construct(
        public ?string $code = null,
        public ?string $ticketId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'code' => ['nullable', 'required_without:ticket_id', 'string', 'max:500'],
            'ticket_id' => ['nullable', 'string', 'max:30'],
        ];
    }

    public static function messages(): array
    {
        return ['code.required_without' => 'Scan a ticket, or find it by number or name.'];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (isset($properties['code']) && is_string($properties['code'])) {
            $code = trim($properties['code']);
            // The QR code holds the ticket's link, https://…/t/{code}; only the code matters.
            if (preg_match('~/t/([A-Za-z0-9]{32})(?:\.[a-z]+)?/?(?:[?#].*)?$~', $code, $m) === 1) {
                $code = $m[1];
            }
            $properties['code'] = $code === '' ? null : $code;
        }
        if (isset($properties['ticket_id']) && is_string($properties['ticket_id']) && trim($properties['ticket_id']) === '') {
            $properties['ticket_id'] = null;
        }

        return $properties;
    }
}
