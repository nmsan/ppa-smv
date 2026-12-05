<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Fundraising\Entities\SupporterKind;
use Illuminate\Validation\Rule;

/**
 * The sponsor or donor on a form from the event page: one picked from the
 * search ($supporterId), or a new one typed in on the spot.
 */
trait SupporterChoice
{
    /** @return array<string, list<mixed>> */
    private static function supporterRules(): array
    {
        return [
            'supporter_id' => ['nullable', 'required_without:new_supporter_name', 'string', 'max:26'],
            'new_supporter_name' => ['nullable', 'string', 'max:150'],
            'new_supporter_kind' => ['nullable', Rule::enum(SupporterKind::class)],
            'new_supporter_email' => ['nullable', 'email', 'max:150'],
            'new_supporter_phone' => ['nullable', 'string', 'max:30'],
        ];
    }

    /** @return array<string, string> */
    private static function supporterMessages(): array
    {
        return ['supporter_id.required_without' => 'Pick the supporter, or add a new one.'];
    }

    /**
     * @param  array<string, mixed>  $properties
     * @return array<string, mixed>
     */
    private static function blankSupporterFields(array $properties): array
    {
        foreach (['supporter_id', 'new_supporter_name', 'new_supporter_kind', 'new_supporter_email', 'new_supporter_phone'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }

        return $properties;
    }
}
