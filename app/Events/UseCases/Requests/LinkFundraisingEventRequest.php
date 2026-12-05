<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The fundraising event whose sponsorships and donations belong to this event. */
#[MapInputName(SnakeCaseMapper::class)]
final class LinkFundraisingEventRequest extends Data
{
    public function __construct(public string $fundraisingEventId) {}

    public static function rules(): array
    {
        return ['fundraising_event_id' => ['required', 'string', 'max:26']];
    }

    public static function messages(): array
    {
        return ['fundraising_event_id.required' => 'Choose the fundraising event.'];
    }
}
